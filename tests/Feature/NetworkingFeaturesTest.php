<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Enums\ReferralStatus;
use App\Models\AvailabilitySlot;
use App\Models\Chapter;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\FeatureFlag;
use App\Models\MemberContact;
use App\Models\OneToOneRequest;
use App\Models\OpportunityPost;
use App\Models\Profession;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\ContactReminderNotification;
use App\Notifications\LeaderInactiveMemberNotification;
use App\Notifications\NewMessageNotification;
use App\Notifications\ReactivationNudgeNotification;
use App\Notifications\WeeklyDigestNotification;
use App\Services\DirectorySearch;
use App\Services\ShareSuccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Ricerca "Chi può aiutarmi?", riepilogo settimanale, riattivazione silenziosi,
 * I miei contatti, Condividi su LinkedIn, calendario personale sincronizzato.
 */
class NetworkingFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected Chapter $planet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->planet = Chapter::query()->create(['name' => 'Pianeta Milano', 'slug' => 'milano', 'is_active' => true]);
    }

    protected function flag(string $key, bool $on = true, array $settings = []): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], [
            'name' => $key, 'group' => 'networking', 'is_enabled' => $on, 'settings' => $settings ?: null,
        ]);
        Cache::flush();
    }

    protected function member(string $name, array $profile = [], ?Chapter $planet = null, $joined = null): User
    {
        $planet ??= $this->planet;
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now(), 'last_seen_at' => now()]);
        $user->memberProfile->forceFill(array_merge([
            'is_active' => true, 'onboarding_completed' => true, 'status' => MemberProfileStatus::Active,
            'is_visible_in_directory' => true, 'active_chapter_id' => $planet->id,
        ], $profile))->saveQuietly();
        DB::table('chapter_members')->insert([
            'chapter_id' => $planet->id, 'user_id' => $user->id, 'status' => 'active',
            'joined_at' => $joined ?? now()->subMonths(6), 'created_at' => now()->subMonths(6), 'updated_at' => now(),
        ]);
        Cache::flush(); // ordine random della directory

        return $user->fresh();
    }

    // ── 3. Ricerca "Chi può aiutarmi?" ──────────────────────────────────────

    public function test_search_terms_ignore_short_words_and_use_a_simple_stem(): void
    {
        $this->assertSame(['siti', 'ristorant'], DirectorySearch::terms('Chi fa siti per ristoranti?'));
        $this->assertSame([], DirectorySearch::terms('   '));
        $this->assertSame(['it'], DirectorySearch::terms('IT'));
    }

    public function test_directory_heading_names_the_active_planet(): void
    {
        $me = $this->member('Laura Cerca');
        $this->actingAs($me)->get(route('directory.index'))->assertOk()
            ->assertSee('I professionisti del Pianeta Milano')
            ->assertDontSee('business interna');

        $kosmos = Chapter::query()->create(['name' => 'Kosmos', 'slug' => 'kosmos', 'is_active' => true]);
        $this->actingAs($this->member('Marco Kosmos', [], $kosmos))->get(route('directory.index'))->assertOk()
            ->assertSee('I professionisti del Pianeta Kosmos');

        $me->memberProfile->forceFill(['active_chapter_id' => null])->saveQuietly();
        $this->actingAs($me->fresh())->get(route('directory.index'))->assertOk()
            ->assertSee('I professionisti di Kommunity');

        app()->setLocale('en');
        $this->assertSame('The professionals of Planet Kosmos', __('directory.heading_planet', ['planet' => 'Kosmos']));
    }

    public function test_directory_search_looks_in_services_skills_goals_and_board_posts(): void
    {
        $this->flag('opportunity_board');
        $me = $this->member('Laura Cerca');
        $this->member('Marco Web', ['services' => 'Realizzo siti web per ristoranti e bar']);
        $this->member('Anna Grafica', ['skills' => 'Grafica, loghi']);
        $giulia = $this->member('Giulia Social');
        OpportunityPost::query()->create([
            'chapter_id' => $this->planet->id, 'user_id' => $giulia->id, 'type' => 'offer',
            'title' => 'Offro gestione social per ristorante', 'body' => 'Pacchetto per locali e siti vetrina', 'expires_at' => now()->addDays(10),
        ]);

        $this->actingAs($me)->get(route('directory.index', ['search' => 'chi fa siti per ristoranti']))
            ->assertOk()
            ->assertSee('Marco Web')
            ->assertSee('Giulia Social')
            ->assertDontSee('Anna Grafica')
            ->assertSee('Offro gestione social per ristorante'); // box annunci in bacheca
    }

    public function test_directory_falls_back_to_any_word_and_offers_the_board_when_empty(): void
    {
        $this->flag('opportunity_board');
        $me = $this->member('Laura Cerca');
        $this->member('Marco Web', ['services' => 'Siti web']);

        // "siti" c'è, "giardinaggio" no: nessuno le ha tutte → risultati parziali
        $this->actingAs($me)->get(route('directory.index', ['search' => 'siti giardinaggio']))
            ->assertOk()->assertSee('Marco Web')->assertSee(__('directory.partial_results', ['words' => 'siti, giardinaggi']));

        $this->actingAs($me)->get(route('directory.index', ['search' => 'idraulico']))
            ->assertOk()
            ->assertSee(__('directory.empty_board_cta'))
            ->assertSee(e(route('board.index', ['titolo' => 'Cerco: idraulico'])), false);
    }

    public function test_directory_filters_bookable_and_new_members_and_sorts_by_affinity(): void
    {
        $me = $this->member('Laura Cerca', ['city_id' => null]);
        $slot = $this->member('Paolo Slot');
        AvailabilitySlot::query()->create(['user_id' => $slot->id, 'weekday' => 2, 'starts_at' => '09:00', 'ends_at' => '12:00', 'is_active' => true]);
        $this->member('Nina Nuova', [], null, now()->subDays(5));
        $this->member('Oscar Vecchio');
        $this->member('Otto Giorni', [], null, now()->subDays(8)); // "nuovo" dura una settimana

        $this->actingAs($me)->get(route('directory.index', ['available' => 1]))
            ->assertOk()->assertSee('Paolo Slot')->assertDontSee('Oscar Vecchio');

        $this->actingAs($me)->get(route('directory.index', ['new' => 1]))
            ->assertOk()->assertSee('Nina Nuova')->assertDontSee('Oscar Vecchio')->assertDontSee('Otto Giorni');

        $this->actingAs($me)->get(route('directory.index', ['sort' => 'affinity']))
            ->assertOk()->assertSee('Oscar Vecchio');
    }

    /** @return array<int,int> ID dei profili di una pagina, nell'ordine mostrato */
    private function directoryPage(User $viewer, array $params = []): array
    {
        return $this->actingAs($viewer)->get(route('directory.index', $params))->assertOk()
            ->viewData('members')->getCollection()->pluck('id')->all();
    }

    public function test_profession_filter_finds_everyone_whose_card_shows_that_profession(): void
    {
        $new = fn (string $name, string $slug, bool $on = true) => Profession::query()->create(['name' => $name, 'slug' => $slug, 'is_active' => $on]);
        $training = $new('Formazione', 'formazione');
        $double = $new('formazione ', 'formazione-2', false);
        $radio = $new('Radio', 'radio');
        $new('Architettura', 'architettura');

        $me = $this->member('Laura Cerca');
        $this->member('Stefano Elenco')->memberProfile->professions()->sync([$training->id]);
        $this->member('Linda Principale', ['profession_id' => $training->id]);
        $this->member('Dora Doppia')->memberProfile->professions()->sync([$double->id]);
        $this->member('Mario Amano', ['profession_other' => ' Formazione']);
        $this->member('Rita Radio', ['profession_id' => $radio->id, 'profession_other' => 'Formazione']);

        $response = $this->actingAs($me)->get(route('directory.index', ['profession' => $training->id]))->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Stefano Elenco', 'Linda Principale', 'Dora Doppia', 'Mario Amano'],
            $response->viewData('members')->map(fn ($m) => $m->user->name)->all()
        );
        $this->assertSame(['Formazione', 'Radio'], $response->viewData('professions')->pluck('name')->all());
    }

    public function test_directory_default_order_is_random_hidden_and_stable_across_pages(): void
    {
        $me = $this->member('Laura Cerca');
        foreach (range(1, 95) as $i) {
            $this->member('Membro ' . $i);
        }

        $first = $this->directoryPage($me);
        // L'ora scade mentre si sfoglia: le pagine successive restano nello stesso ordine.
        $this->travel(61)->minutes();
        $all = array_merge($first, $this->directoryPage($me, ['page' => 2]), $this->directoryPage($me, ['page' => 3]));

        $this->assertCount(96, $all);
        $this->assertCount(96, array_unique($all), 'Nessuno deve ripetersi o mancare tra le pagine');
        $sorted = $all;
        sort($sorted);
        $this->assertNotSame($sorted, $all);

        // Riaprendo la prima pagina dopo un'ora l'ordine cambia.
        $this->assertNotSame($first, $this->directoryPage($me));

        $this->actingAs($me)->get(route('directory.index'))->assertDontSee('Casuale')->assertSee('Cognome A-Z')->assertSee('Cognome Z-A');
    }

    public function test_directory_sorts_by_surname_both_ways_across_pages(): void
    {
        $me = $this->member('zoe abate');
        foreach (range(1, 45) as $i) {
            $this->member('Marco Neri'); // omonimi: nessuno deve ripetersi o sparire
        }
        $this->member('Andrea Emilio Falcetta');
        $this->member('Anna De Luca');
        $this->member('Luca Àgosti');
        $this->member("Aldo D'Angelo");
        $this->member('Bruno Neri');
        $this->member('Adriano Zeni');

        $read = function (string $sort) use ($me) {
            $page1 = $this->actingAs($me)->get(route('directory.index', ['sort' => $sort]))->assertOk()->viewData('members');
            $page2 = $this->actingAs($me)->get($page1->nextPageUrl())->assertOk()->viewData('members');

            return $page1->getCollection()->concat($page2->getCollection());
        };

        $az = $read('az');
        $this->assertCount(52, $az->pluck('id')->unique());
        $names = $az->map(fn ($m) => $m->user->name);
        $this->assertSame(
            ['zoe abate', 'Luca Àgosti', "Aldo D'Angelo", 'Anna De Luca', 'Andrea Emilio Falcetta', 'Bruno Neri', 'Marco Neri'],
            $names->take(7)->all()
        );
        $this->assertSame('Adriano Zeni', $names->last());

        $this->assertSame($az->pluck('id')->reverse()->values()->all(), $read('za')->pluck('id')->all());
    }

    public function test_directory_affinity_badge_explains_where_the_percentage_comes_from(): void
    {
        $me = $this->member('Laura Cerca');
        $this->member('Oscar Vicino');

        $this->actingAs($me)->get(route('directory.index', ['sort' => 'affinity']))
            ->assertOk()->assertSee('Questa persona:', false)->assertSee('affidabilità +', false);
    }

    // ── 6. Riepilogo settimanale ───────────────────────────────────────────

    public function test_weekly_digest_groups_unread_messages_new_members_and_board(): void
    {
        Notification::fake();
        $this->flag('weekly_digest');
        $this->flag('opportunity_board');
        $me = $this->member('Laura Digest', ['services' => 'Consulenza fiscale e contabilità']);
        $other = $this->member('Marco Scrive');
        $this->member('Nina Nuova', [], null, now()->subDays(2));
        OpportunityPost::query()->create([
            'chapter_id' => $this->planet->id, 'user_id' => $other->id, 'type' => 'seek',
            'title' => 'Cerco consulenza fiscale', 'body' => 'Per una startup', 'expires_at' => now()->addDays(10),
        ]);
        $conv = Conversation::query()->create(['subject' => 'x']);
        $conv->participants()->sync([$me->id => ['last_read_at' => now()->subDay()], $other->id => ['last_read_at' => now()]]);
        $conv->messages()->create(['user_id' => $other->id, 'body' => 'Ciao!']);
        $conv->messages()->create(['user_id' => $other->id, 'body' => 'Ci sentiamo?']);

        $this->artisan('kommunity:weekly-digest', ['--user' => $me->id])->assertSuccessful();

        Notification::assertSentTo($me, WeeklyDigestNotification::class, function ($n) {
            return $n->data['unread_total'] === 2
                && $n->data['unread'][0]['name'] === 'Marco Scrive'
                && collect($n->data['new_members'])->pluck('name')->contains('Nina Nuova')
                && $n->data['board'][0]['title'] === 'Cerco consulenza fiscale';
        });

        // Una volta a settimana
        $this->artisan('kommunity:weekly-digest', ['--user' => $me->id])->assertSuccessful();
        Notification::assertSentToTimes($me, WeeklyDigestNotification::class, 1);
    }

    public function test_weekly_digest_is_off_by_default_and_skips_empty_weeks(): void
    {
        Notification::fake();
        $me = $this->member('Laura Digest');
        $this->artisan('kommunity:weekly-digest')->assertSuccessful();
        Notification::assertNothingSent();

        $this->flag('weekly_digest');
        $this->artisan('kommunity:weekly-digest')->assertSuccessful();
        Notification::assertNotSentTo($me, WeeklyDigestNotification::class);
    }

    public function test_one_email_per_conversation_until_it_is_read_unless_user_wants_them_all(): void
    {
        Notification::fake();
        $this->flag('weekly_digest');
        $user = $this->member('Laura');
        $sender = $this->member('Marco');
        $emails = fn () => Notification::sent($user, NewMessageNotification::class, fn ($n, $channels) => in_array('mail', $channels, true))->count();

        $this->actingAs($sender)->post(route('conversations.start'), ['recipient_id' => $user->id, 'message' => 'Ciao!'])->assertRedirect();
        $this->assertSame(1, $emails());
        $conv = Conversation::query()->firstOrFail();
        $write = fn () => $this->actingAs($sender)->post(route('conversations.messages.store', $conv), ['body' => 'Ancora io'])->assertRedirect();
        $write();
        $this->assertSame(1, $emails(), 'Il secondo messaggio non letto non manda un\'altra email');
        Notification::assertSentToTimes($user, NewMessageNotification::class, 2);

        $this->travel(5)->minutes();
        $this->actingAs($user)->get(route('conversations.show', $conv))->assertOk();
        $this->travel(5)->minutes();
        $write();
        $this->assertSame(2, $emails(), 'Dopo la lettura si riparte');

        $this->travel(25)->hours();
        $write();
        $this->assertSame(3, $emails(), 'Dopo un giorno senza lettura, un\'altra email');

        $this->actingAs($user)->patch(route('profile.notifications.update'), ['email' => ['messages' => 1], 'messages_instant' => 1])->assertRedirect();
        $write();
        $this->assertSame(4, $emails());
    }

    // ── 7. Riattivazione silenziosi ────────────────────────────────────────

    public function test_reactivation_nudges_member_at_30_days_and_alerts_leader_at_60_once(): void
    {
        Notification::fake();
        $this->flag('member_reactivation', true, ['member_days' => '30', 'leader_days' => '60']);
        $leader = $this->member('Lea Leader');
        $this->planet->forceFill(['leader_id' => $leader->id])->save();
        $quiet = $this->member('Quinto Quieto');
        $quiet->forceFill(['last_seen_at' => now()->subDays(35)])->saveQuietly();
        $gone = $this->member('Guido Fermo');
        $gone->forceFill(['last_seen_at' => now()->subDays(70)])->saveQuietly();

        $this->artisan('kommunity:member-reactivation')->assertSuccessful();

        Notification::assertSentTo($quiet, ReactivationNudgeNotification::class);
        Notification::assertSentTo($gone, ReactivationNudgeNotification::class);
        Notification::assertNotSentTo($leader, ReactivationNudgeNotification::class);
        Notification::assertSentTo($leader, LeaderInactiveMemberNotification::class, fn ($n) => array_column($n->members, 'id') === [$gone->id]);
        Notification::assertSentToTimes($leader, LeaderInactiveMemberNotification::class, 1);

        // Il giorno dopo non riparte nulla
        $this->artisan('kommunity:member-reactivation')->assertSuccessful();
        Notification::assertSentToTimes($quiet, ReactivationNudgeNotification::class, 1);

        // Torna e poi sparisce di nuovo: nuovo messaggio
        $quiet->forceFill(['last_seen_at' => now()->subDays(31)])->saveQuietly();
        $quiet->memberProfile->forceFill(['reactivation_nudged_at' => now()->subDays(40)])->saveQuietly();
        $this->artisan('kommunity:member-reactivation')->assertSuccessful();
        Notification::assertSentToTimes($quiet, ReactivationNudgeNotification::class, 2);

        // Il link "Scrivigli" apre i messaggi con il membro
        $mail = (new LeaderInactiveMemberNotification([['id' => $gone->id, 'name' => $gone->name, 'days' => 70]], 'Milano'))->toMail($leader);
        $this->assertSame(route('conversations.index', ['to' => $gone->id]), $mail->actionUrl);

        // Tanti membri fermi: un solo avviso al leader, con un link per ognuno
        $many = (new LeaderInactiveMemberNotification([
            ['id' => $gone->id, 'name' => 'Guido', 'days' => 70], ['id' => $quiet->id, 'name' => 'Quinto', 'days' => 65],
        ], 'Milano'))->toMail($leader);
        $this->assertStringContainsString(route('conversations.index', ['to' => $quiet->id]), implode(' ', $many->introLines));
    }

    // ── 9. I miei contatti ─────────────────────────────────────────────────

    public function test_contacts_list_members_i_interacted_with_and_saves_private_notes(): void
    {
        $this->flag('my_contacts');
        $me = $this->member('Laura Rubrica');
        $met = $this->member('Mario Incontrato');
        $stranger = $this->member('Sara Sconosciuta');
        OneToOneRequest::query()->create([
            'requester_id' => $me->id, 'recipient_id' => $met->id, 'status' => OneToOneStatus::Completed,
            'requested_at' => now()->subDays(3), 'meeting_mode' => 'online', 'goal' => 'Conoscerci',
        ]);

        $this->actingAs($me)->get(route('contacts.index'))
            ->assertOk()->assertSee('Mario Incontrato')->assertDontSee('Sara Sconosciuta');

        $this->actingAs($me)->post(route('contacts.member.save', $met), [
            'notes' => 'Cerca un commercialista', 'tags' => 'Partner, partner, Potenziale cliente', 'remind_at' => today()->toDateString(),
        ])->assertRedirect();

        $contact = MemberContact::query()->where('owner_id', $me->id)->where('contact_user_id', $met->id)->firstOrFail();
        $this->assertSame(['Partner', 'Potenziale cliente'], $contact->tags);

        // Altri non la vedono e non la modificano
        $this->actingAs($stranger)->get(route('contacts.index'))->assertDontSee('Cerca un commercialista');
        $this->actingAs($stranger)->patch(route('contacts.update', $contact), ['notes' => 'x'])->assertNotFound();

        // Contatto esterno
        $this->actingAs($me)->post(route('contacts.store'), ['name' => 'Piero Esterno', 'met_at' => 'Aperitivo di dicembre'])->assertRedirect();
        $this->actingAs($me)->get(route('contacts.index', ['solo' => 'esterni']))
            ->assertSee('Piero Esterno')->assertDontSee('Mario Incontrato');

        // Dal profilo di un membro mai incontrato: compare comunque in evidenza
        $this->actingAs($me)->get(route('contacts.index', ['persona' => $stranger->id]))->assertSee('Sara Sconosciuta');
    }

    public function test_contact_reminders_are_sent_once_on_the_day(): void
    {
        Notification::fake();
        $this->flag('my_contacts');
        $me = $this->member('Laura Rubrica');
        $other = $this->member('Mario');
        MemberContact::query()->create(['owner_id' => $me->id, 'contact_user_id' => $other->id, 'remind_at' => today(), 'remind_note' => 'Mandare preventivo']);
        MemberContact::query()->create(['owner_id' => $me->id, 'name' => 'Futuro', 'remind_at' => today()->addDays(3)]);

        $this->artisan('kommunity:contact-reminders')->assertSuccessful();
        $this->artisan('kommunity:contact-reminders')->assertSuccessful();

        Notification::assertSentToTimes($me, ContactReminderNotification::class, 1);
        Notification::assertSentTo($me, ContactReminderNotification::class, fn ($n) => $n->contactName === 'Mario' && $n->note === 'Mandare preventivo');
    }

    public function test_contacts_are_hidden_when_flag_is_off(): void
    {
        $me = $this->member('Laura');
        $this->actingAs($me)->get(route('contacts.index'))->assertNotFound();
    }

    // ── 10. Condividi su LinkedIn ──────────────────────────────────────────

    public function test_share_page_for_confirmed_referral_is_public_signed_and_hides_client(): void
    {
        $this->flag('share_success');
        $sender = $this->member('Sandro Segnala');
        $recipient = $this->member('Rita Riceve');
        $ref = Referral::query()->create([
            'sender_id' => $sender->id, 'recipient_id' => $recipient->id, 'title' => 'Cliente Segreto SRL',
            'company_name' => 'Segreto SRL', 'description' => 'Valore 10.000', 'status' => ReferralStatus::Confirmed,
        ]);

        $url = ShareSuccess::url('referral', $ref->id, $recipient->id);
        $this->get($url)->assertOk()
            ->assertSee('og:image', false)
            ->assertSee(__('share.referral_got_title', ['name' => 'Rita']))
            ->assertDontSee('Segreto');

        $this->assertStringStartsWith('https://www.linkedin.com/feed/?shareActive=true&text=', ShareSuccess::linkedinUrl('referral', $ref->id, $recipient->id));

        // Firma sbagliata o persona estranea → 404
        $this->get(str_replace(ShareSuccess::signature('referral', $ref->id, $recipient->id), str_repeat('0', 20), $url))->assertNotFound();
        $outsider = $this->member('Otto');
        $this->get(ShareSuccess::url('referral', $ref->id, $outsider->id))->assertNotFound();

        // Referenza non ancora confermata → niente condivisione
        $ref->update(['status' => ReferralStatus::Sent]);
        $this->get($url)->assertNotFound();
    }

    public function test_share_image_is_a_png(): void
    {
        $this->flag('share_success');
        $user = $this->member('Ezio Evento');
        $event = Event::query()->create([
            'chapter_id' => $this->planet->id, 'organizer_id' => $user->id, 'title' => 'Aperitivo di Natale', 'slug' => 'aperitivo',
            'description' => 'x', 'type' => EventType::Networking, 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHours(2),
            'status' => 'published', 'is_published' => true,
        ]);
        DB::table('event_registrations')->insert(['event_id' => $event->id, 'user_id' => $user->id, 'status' => 'attending', 'created_at' => now(), 'updated_at' => now()]);

        $res = $this->get(ShareSuccess::imageUrl('event', $event->id, $user->id))->assertOk();
        $file = $res->baseResponse->getFile()->getPathname();
        $this->assertSame([1200, 627], array_slice(getimagesize($file), 0, 2));

        $this->flag('share_success', false);
        $this->get(ShareSuccess::url('event', $event->id, $user->id))->assertNotFound();
    }

    // ── 11. Calendario personale sincronizzato ─────────────────────────────

    public function test_personal_calendar_feed_lists_one_to_ones_and_events(): void
    {
        $this->flag('calendar_feed');
        $me = $this->member('Laura Calendario');
        $other = $this->member('Marco');
        OneToOneRequest::query()->create([
            'requester_id' => $me->id, 'recipient_id' => $other->id, 'status' => OneToOneStatus::Accepted,
            'requested_at' => now()->addDays(2), 'meeting_mode' => 'online', 'goal' => 'Conoscerci',
        ]);
        OneToOneRequest::query()->create([
            'requester_id' => $other->id, 'recipient_id' => $me->id, 'status' => OneToOneStatus::Pending,
            'requested_at' => now()->addDays(4), 'meeting_mode' => 'online', 'goal' => 'Proposta',
        ]);
        $event = Event::query()->create([
            'chapter_id' => $this->planet->id, 'organizer_id' => $other->id, 'title' => 'Colazione del Pianeta', 'slug' => 'colazione',
            'description' => 'x', 'type' => EventType::Networking, 'starts_at' => now()->addWeek(), 'status' => 'published', 'is_published' => true,
        ]);
        DB::table('event_registrations')->insert(['event_id' => $event->id, 'user_id' => $me->id, 'status' => 'attending', 'created_at' => now(), 'updated_at' => now()]);

        $page = $this->actingAs($me)->get(route('profile.notifications.edit'))->assertOk();
        $token = $me->fresh()->calendar_token;
        $this->assertNotEmpty($token);
        $page->assertSee(route('calendar.feed', ['token' => $token]));

        $ics = $this->get(route('calendar.feed', ['token' => $token]))->assertOk()->getContent();
        $this->assertSame(3, substr_count($ics, 'BEGIN:VEVENT'));
        $this->assertStringContainsString('SUMMARY:One-to-One Kommunity — Marco', $ics);
        $this->assertStringContainsString('STATUS:TENTATIVE', $ics);
        $this->assertStringContainsString('SUMMARY:Colazione del Pianeta', $ics);

        // Nuovo link: il vecchio non funziona più
        $this->actingAs($me)->post(route('calendar.feed.regenerate'))->assertRedirect();
        $this->get(route('calendar.feed', ['token' => $token]))->assertNotFound();
        $this->get(route('calendar.feed', ['token' => $me->fresh()->calendar_token]))->assertOk();
    }

    public function test_directory_shows_the_logo_when_the_profile_photo_is_missing(): void
    {
        $me = $this->member('Laura Elenco');
        $this->member('Linda Logo', ['avatar' => null, 'logo' => 'members/logos/linda.jpg']);
        $this->member('Marco Foto', ['avatar' => 'members/avatars/marco.jpg', 'logo' => 'members/logos/marco.jpg']);

        $this->actingAs($me)->get(route('directory.index'))
            ->assertOk()
            ->assertSee('/media/members/logos/linda.jpg')
            ->assertSee('/media/members/avatars/marco.jpg')
            ->assertDontSee('/media/members/logos/marco.jpg');
    }

    /** Alcune pagine leggono solo certe colonne del profilo: senza "logo" tornerebbe l'iniziale. */
    public function test_logo_replaces_the_missing_photo_wherever_a_member_is_shown(): void
    {
        foreach (['my_contacts', 'opportunity_board', 'ai_matching', 'kmatch_network'] as $f) {
            $this->flag($f);
        }
        $logo = '/media/members/logos/linda.jpg';
        $me = $this->member('Laura Elenco');
        $linda = $this->member('Linda Logo', ['avatar' => null, 'logo' => 'members/logos/linda.jpg']);
        OneToOneRequest::query()->create([
            'requester_id' => $me->id, 'recipient_id' => $linda->id, 'goal' => 'x', 'meeting_mode' => 'online',
            'status' => OneToOneStatus::Completed, 'requested_at' => now()->subDay(), 'completed_at' => now(),
            'requester_completed_at' => now(), 'recipient_completed_at' => now(),
        ]);
        OpportunityPost::query()->create([
            'chapter_id' => $this->planet->id, 'user_id' => $linda->id, 'type' => 'offer',
            'title' => 'Offro formazione', 'body' => 'Corsi per piccole aziende', 'expires_at' => now()->addDays(10),
        ]);

        foreach (['kmatch.network', 'contacts.index', 'board.index', 'one-to-ones.index'] as $route) {
            $this->actingAs($me)->get(route($route))->assertOk()->assertSee($logo);
        }

        $this->actingAs($linda)->postJson(route('planet.chat.store', $this->planet), ['body' => 'Ciao a tutti'])
            ->assertSuccessful()->assertSee('linda.jpg');
        $this->actingAs($me)->getJson(route('planet.chat.poll', $this->planet))
            ->assertOk()->assertSee('linda.jpg');
    }

    public function test_pages_render_with_all_new_flags_on(): void
    {
        foreach (['weekly_digest', 'member_reactivation', 'my_contacts', 'share_success', 'calendar_feed', 'opportunity_board'] as $f) {
            $this->flag($f);
        }
        $me = $this->member('Laura Tutto');
        $other = $this->member('Marco Altro');
        $ref = Referral::query()->create([
            'sender_id' => $other->id, 'recipient_id' => $me->id, 'title' => 'Cliente', 'status' => ReferralStatus::Confirmed,
        ]);

        $this->actingAs($me)->get(route('profile.notifications.edit'))->assertOk()
            ->assertSee(__('email_prefs.messages_instant'))->assertSee(__('email_prefs.cat_contacts'));
        $this->actingAs($me)->get(route('contacts.index'))->assertOk()->assertSee('Marco Altro');
        $this->actingAs($me)->get(route('referrals.index', ['tab' => 'archivio']))->assertOk()->assertSee(__('share.button'));
        $this->actingAs($me)->get(route('dashboard'))->assertOk()->assertSee(__('nav.contacts'));
        $this->actingAs($me)->get(route('directory.index', ['sort' => 'affinity', 'available' => 1, 'new' => 1, 'search' => 'marco']))->assertOk();
    }
}
