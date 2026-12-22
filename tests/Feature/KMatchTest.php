<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Models\FeatureFlag;
use App\Models\MemberMatch;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\KMatchProposedNotification;
use App\Notifications\KMatchReminderNotification;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class KMatchTest extends TestCase
{
    use RefreshDatabase;

    protected int $accountant;
    protected int $lawyer;
    protected int $designer;
    protected int $smallBiz;
    protected int $milano;
    protected int $lombardia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        FeatureFlag::query()->updateOrCreate(['key' => 'ai_matching'], [
            'name' => 'K-Match', 'is_enabled' => true,
            'settings' => ['min_score' => '40', 'require_subscription' => '0', 'per_run' => '1', 'max_open' => '3'],
        ]);
        Cache::flush();

        $this->accountant = DB::table('professions')->insertGetId(['name' => 'Commercialista', 'slug' => 'commercialista', 'created_at' => now(), 'updated_at' => now()]);
        $this->lawyer = DB::table('professions')->insertGetId(['name' => 'Avvocato', 'slug' => 'avvocato', 'created_at' => now(), 'updated_at' => now()]);
        $this->designer = DB::table('professions')->insertGetId(['name' => 'Designer', 'slug' => 'designer', 'created_at' => now(), 'updated_at' => now()]);
        $this->smallBiz = DB::table('company_interest_types')->insertGetId(['name' => 'PMI manifatturiere', 'slug' => 'pmi', 'created_at' => now(), 'updated_at' => now()]);
        $this->lombardia = DB::table('regions')->insertGetId(['name' => 'Lombardia', 'slug' => 'lombardia', 'created_at' => now(), 'updated_at' => now()]);
        $this->milano = DB::table('cities')->insertGetId(['name' => 'Milano', 'slug' => 'milano', 'region_id' => $this->lombardia, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function member(string $name, int $profession, array $interests = [], array $clients = [], array $extra = []): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $profile = $user->memberProfile;
        $profile->forceFill(array_merge([
            'is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => MemberProfileStatus::Active, 'profession_id' => $profession,
            'city_id' => $this->milano, 'region_id' => $this->lombardia,
        ], $extra))->saveQuietly();
        $profile->professions()->sync([$profession]);
        $profile->professionsOfInterest()->sync($interests);
        $profile->companyInterestTypes()->sync($clients);

        return $user->fresh();
    }

    public function test_scorer_rewards_mutual_interest_and_explains_why(): void
    {
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);

        $snaps = app(KMatchService::class)->snapshots(app(KMatchService::class)->settings());
        $result = app(KMatchScorer::class)->score($snaps[$a->id], $snaps[$b->id]);

        $this->assertSame(35, $result['breakdown']['profession']);
        $this->assertSame(20, $result['breakdown']['clients']);
        $this->assertSame(15, $result['breakdown']['territory']);
        $this->assertGreaterThanOrEqual(70, $result['score']);
        $this->assertContains('you_seek', array_column($result['reasons_a'], 'key'));
        $this->assertContains('shared_clients', array_column($result['reasons_a'], 'key'));
    }

    public function test_run_creates_one_pair_notifies_both_and_skips_competitors(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $c = $this->member('Carla Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]); // concorrente di Anna

        app(KMatchService::class)->run();

        $this->assertDatabaseHas('member_matches', ['user_id' => $a->id, 'matched_user_id' => $b->id]);
        $this->assertDatabaseHas('member_matches', ['user_id' => $b->id, 'matched_user_id' => $a->id]);
        $this->assertDatabaseMissing('member_matches', ['user_id' => $a->id, 'matched_user_id' => $c->id]);
        Notification::assertSentTo([$a, $b], KMatchProposedNotification::class);
    }

    public function test_run_does_nothing_below_threshold_or_when_opted_out(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz], ['match_enabled' => false]);
        $this->member('Dario Design', $this->designer); // nessun interesse comune

        app(KMatchService::class)->run();

        $this->assertSame(0, MemberMatch::query()->count());
        Notification::assertNothingSent();
    }

    public function test_match_page_decline_and_feedback(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();

        // Solo il destinatario vede il suo match
        $this->actingAs($b)->get(route('kmatch.show', $match))->assertForbidden();

        $this->actingAs($a)->get(route('kmatch.show', $match))
            ->assertOk()
            ->assertSee('Bruno Leggi')
            ->assertSee('Cerchi Avvocato, e Bruno Leggi lo è.');
        $this->assertSame(MemberMatch::STATUS_SEEN, $match->fresh()->status);

        $this->actingAs($a)->get(route('kmatch.index'))->assertOk()->assertSee('Bruno Leggi');

        $this->actingAs($a)->post(route('kmatch.decline', $match), ['decline_reason' => 'already_know'])
            ->assertRedirect(route('kmatch.index'));
        $this->assertSame(MemberMatch::STATUS_DECLINED, $match->fresh()->status);

        $this->actingAs($a)->post(route('kmatch.feedback', $match), ['feedback_rating' => 4])->assertStatus(422);
    }

    public function test_booking_a_one_to_one_links_the_match_for_both(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();

        $this->actingAs($a)->post(route('one-to-ones.store'), [
            'recipient_id' => $b->id, 'meeting_mode' => 'online', 'goal' => 'Conosciamoci', 'redirect_to' => 'kmatch',
        ])->assertRedirect(route('kmatch.show', $match));

        $oto = OneToOneRequest::query()->firstOrFail();
        $this->assertStringContainsString('meet.jit.si/Kommunity-', (string) $oto->meeting_link);

        // Senza conferma dell'altra persona la pagina dice "proposto", non "fissato"
        $this->assertSame(OneToOneStatus::Pending, $oto->status);
        $this->actingAs($a)->get(route('kmatch.show', $match))
            ->assertOk()->assertSee('One-to-One proposto')->assertDontSee('One-to-One fissato');
        $oto->forceFill(['status' => OneToOneStatus::Accepted])->save();
        $this->assertSame(MemberMatch::STATUS_BOOKED, $match->fresh()->status);
        $this->assertSame(MemberMatch::STATUS_BOOKED, $match->twin()->status);

        // 1:1 fissato nel futuro → niente feedback finché non è avvenuto
        $oto->forceFill(['requested_at' => now()->addDays(4)])->save();
        $this->assertFalse($match->fresh()->canGiveFeedback());
        $this->actingAs($a)->get(route('kmatch.show', $match))
            ->assertOk()->assertDontSee('Invia feedback')->assertSee('Potrai lasciare il feedback');
        $this->actingAs($a)->post(route('kmatch.feedback', $match), ['feedback_rating' => 4])->assertStatus(422);

        // data passata → il feedback si può lasciare
        $oto->forceFill(['requested_at' => now()->subHour()])->save();
        $this->assertTrue($match->fresh()->canGiveFeedback());

        // 1:1 completato → con i promemoria dopo il 1:1 attivi (default) niente doppione K-Match
        $oto->forceFill(['status' => OneToOneStatus::Completed])->save();
        app(KMatchService::class)->maintenance();
        $this->assertSame(MemberMatch::STATUS_COMPLETED, $match->fresh()->status);
        Notification::assertNotSentTo($a, KMatchReminderNotification::class, fn ($n) => $n->kind === 'feedback');

        // promemoria dopo il 1:1 spenti → la manutenzione K-Match chiede il feedback
        $match->forceFill(['status' => MemberMatch::STATUS_BOOKED])->save();
        $this->flag('one_to_one_followup', false);
        app(KMatchService::class)->maintenance();
        Notification::assertSentTo($a, KMatchReminderNotification::class, fn ($n) => $n->kind === 'feedback');

        $this->actingAs($a)->post(route('kmatch.feedback', $match), [
            'feedback_rating' => 5, 'feedback_opportunity' => '1', 'feedback_note' => 'Ottimo',
        ])->assertRedirect();
        $this->assertSame(5, $match->fresh()->feedback_rating);
        $this->assertTrue($match->fresh()->feedback_opportunity);
    }

    public function test_time_outside_availability_stays_pending_and_slot_time_is_confirmed(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        \App\Models\AvailabilitySlot::query()->create([
            'user_id' => $b->id, 'weekday' => 1, 'starts_at' => '12:00', 'ends_at' => '13:00',
            'timezone' => 'Europe/Rome', 'meeting_mode' => 'online', 'is_active' => true,
        ]);
        $monday = now()->next(\Carbon\CarbonInterface::MONDAY);

        $this->actingAs($a)->post(route('one-to-ones.store'), [
            'recipient_id' => $b->id, 'meeting_mode' => 'online', 'goal' => 'Ciao',
            'requested_at' => $monday->copy()->setTime(10, 0)->format('Y-m-d\\TH:i'),
        ]);
        $this->assertSame(OneToOneStatus::Pending, OneToOneRequest::query()->latest('id')->first()->status);

        $this->actingAs($a)->post(route('one-to-ones.store'), [
            'recipient_id' => $b->id, 'meeting_mode' => 'online', 'goal' => 'Ciao',
            'requested_at' => $monday->copy()->setTime(12, 0)->format('Y-m-d\\TH:i'),
        ]);
        $this->assertSame(OneToOneStatus::Accepted, OneToOneRequest::query()->latest('id')->first()->status);
    }

    public function test_maintenance_reminds_then_expires_and_replaces(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        app(KMatchService::class)->run();
        $this->member('Bianca Legale', $this->lawyer, [$this->accountant], [$this->smallBiz]);

        $this->travel(8)->days();
        app(KMatchService::class)->maintenance();
        Notification::assertSentTo($a, KMatchReminderNotification::class, fn ($n) => $n->kind === 'reminder');

        $this->travel(14)->days();
        $stats = app(KMatchService::class)->maintenance();
        $this->assertSame(2, $stats['expired']);
        $this->assertGreaterThanOrEqual(1, $stats['replaced']);
        $this->assertSame(2, MemberMatch::query()->open()->count()); // Anna + Bianca, nuova coppia
    }

    public function test_feature_flag_off_hides_and_disables(): void
    {
        FeatureFlag::query()->where('key', 'ai_matching')->update(['is_enabled' => false]);
        Cache::flush();
        Notification::fake();
        $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);

        $this->artisan('kommunity:kmatch-run')->assertSuccessful();
        $this->assertSame(0, MemberMatch::query()->count());
    }

    public function test_real_email_uses_brand_template_with_unsubscribe_link(): void
    {
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);

        app(KMatchService::class)->run();

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(2, $messages);
        $sent = collect($messages)->first(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress() === $a->email);
        $html = $sent->getOriginalMessage()->getHtmlBody();

        $this->assertStringContainsString('Hai un nuovo K-Match', $sent->getOriginalMessage()->getSubject());
        $this->assertStringContainsString('brand/kommunity-logo.png', $html);
        $this->assertStringContainsString('Bruno Leggi', $html);
        $this->assertStringContainsString('email/disiscrizione/' . $a->id . '/matches', $html);
        $this->assertStringContainsString('Gestisci le email', $html);
        $this->assertTrue($sent->getOriginalMessage()->getHeaders()->has('List-Unsubscribe'));
    }

    public function test_opted_out_user_gets_no_kmatch_email_but_gets_bell_notification(): void
    {
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        \App\Services\EmailPreferences::update($a, ['matches' => false]);

        app(KMatchService::class)->run();

        $recipients = collect(app('mailer')->getSymfonyTransport()->messages())
            ->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertNotContains($a->email, $recipients->all());
        $this->assertCount(1, $recipients);
        $this->assertSame(1, $a->fresh()->notifications()->count());
    }

    public function test_admin_page_lists_matches_and_concierge_creates_a_pair(): void
    {
        Notification::fake();
        \Spatie\Permission\Models\Role::findOrCreate('super-admin');
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('super-admin');
        $a = $this->member('Anna Conti', $this->accountant);
        $b = $this->member('Dario Design', $this->designer);

        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Filament\Resources\MemberMatches\Pages\ListMemberMatches::class)
            ->callAction('concierge', ['user_a' => $a->id, 'user_b' => $b->id])
            ->assertHasNoActionErrors();

        $this->assertSame(2, MemberMatch::query()->where('source', 'concierge')->count());
        $this->actingAs($admin)->get('/admin/member-matches')->assertOk()->assertSee('Anna Conti');
    }

    public function test_contacts_on_card_and_48h_nudge(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz], [
            'show_whatsapp' => true, 'allow_whatsapp_contact' => true, 'whatsapp_number' => '+39 333 1234567',
            'show_phone' => false, 'phone' => '0212345',
        ]);
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();

        $this->actingAs($a)->get(route('kmatch.show', $match))
            ->assertOk()
            ->assertSee('Scrivigli entro 24 ore')
            ->assertSee('https://wa.me/393331234567?text=', false)
            ->assertDontSee('0212345');

        $this->travel(49)->hours();
        $stats = app(KMatchService::class)->maintenance();
        $this->assertSame(2, $stats['nudged']);
        Notification::assertSentTo($a, KMatchReminderNotification::class, fn ($n) => $n->kind === 'contact');

        // una volta sola
        $this->assertSame(0, app(KMatchService::class)->maintenance()['nudged']);
    }

    public function test_postpone_moves_deadline_up_to_four_weeks(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();
        $before = $match->expires_at->copy();

        $this->actingAs($a)->post(route('kmatch.postpone', $match), ['weeks' => 3])->assertRedirect();
        $match->refresh();
        $this->assertTrue($match->expires_at->equalTo($before->copy()->addWeeks(3)));
        $this->assertTrue($match->twin()->expires_at->equalTo($before->copy()->addWeeks(3)));
        $this->assertSame(1, $match->postponeWeeksLeft());

        $this->actingAs($a)->post(route('kmatch.postpone', $match), ['weeks' => 2])->assertSessionHasErrors('weeks');
        $this->actingAs($a)->post(route('kmatch.postpone', $match), ['weeks' => 1])->assertRedirect();
        $this->assertSame(0, $match->fresh()->postponeWeeksLeft());
        $this->actingAs($a)->post(route('kmatch.postpone', $match), ['weeks' => 1])->assertStatus(422);
    }

    public function test_low_rating_replacement_needs_a_reason(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();
        $match->update(['status' => MemberMatch::STATUS_COMPLETED]);

        $this->actingAs($a)->get(route('kmatch.show', $match))->assertOk()->assertSee('primo passo concreto e una data');

        $this->actingAs($a)->post(route('kmatch.feedback', $match), [
            'feedback_rating' => 2, 'another' => '1', 'feedback_note' => 'troppo corto',
        ])->assertSessionHasErrors('feedback_note');
        $this->assertNull($match->fresh()->feedback_at);

        $this->actingAs($a)->post(route('kmatch.feedback', $match), [
            'feedback_rating' => 2, 'another' => '1', 'feedback_note' => 'Non lavora con il tipo di clienti che seguo io.',
        ])->assertRedirect();
        $this->assertSame(2, $match->fresh()->feedback_rating);
    }

    public function test_no_response_gives_replacement_and_penalty_after_seven_days(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        app(KMatchService::class)->run();
        $this->member('Bianca Legale', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();

        // Prima di aver scritto non si può segnalare
        $this->actingAs($a)->get(route('kmatch.show', $match))->assertOk()->assertDontSee('Non ti ha risposto?');
        $this->actingAs($a)->post(route('kmatch.no-response', $match))->assertStatus(422);

        $this->actingAs($a)->post(route('conversations.start'), ['recipient_id' => $b->id, 'message' => 'Ciao Bruno!']);
        $this->actingAs($a)->get(route('kmatch.show', $match))->assertOk()->assertSee('Non ti ha risposto?');

        $this->actingAs($a)->post(route('kmatch.no-response', $match))->assertRedirect(route('kmatch.index'));
        $this->assertSame(MemberMatch::STATUS_NO_RESPONSE, $match->fresh()->status);
        Notification::assertSentTo($b, KMatchReminderNotification::class, fn ($n) => $n->kind === 'no_response');
        $this->assertDatabaseHas('member_matches', ['user_id' => $a->id, 'status' => MemberMatch::STATUS_PROPOSED]); // sostitutivo

        // Entro 7 giorni nessuna penalità
        $this->travel(3)->days();
        $this->assertSame(0, app(KMatchService::class)->maintenance()['penalties']);

        $this->travel(5)->days();
        $this->assertSame(1, app(KMatchService::class)->maintenance()['penalties']);
        $this->assertNotNull($match->fresh()->penalty_at);

        $snaps = app(KMatchService::class)->snapshots(app(KMatchService::class)->settings(), [$b->id], true);
        $this->assertSame(1, $snaps[$b->id]['no_response_penalties']);
    }

    public function test_no_penalty_if_the_other_replies_within_seven_days(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();

        $this->actingAs($a)->post(route('conversations.start'), ['recipient_id' => $b->id, 'message' => 'Ciao Bruno!']);
        $this->actingAs($a)->post(route('kmatch.no-response', $match))->assertRedirect();

        $this->travel(2)->days();
        $this->actingAs($b)->post(route('conversations.start'), ['recipient_id' => $a->id, 'message' => 'Scusa, eccomi!']);

        $this->travel(6)->days();
        $this->assertSame(0, app(KMatchService::class)->maintenance()['penalties']);
        $this->assertNull($match->fresh()->penalty_at);
    }

    public function test_guide_page_shows_checklist_and_ai_tips(): void
    {
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);

        $this->actingAs($a)->get(route('kmatch.guide'))
            ->assertOk()
            ->assertSee('Come ottenere il massimo da K-Match')
            ->assertSee('Chi vuoi incontrare')
            ->assertSee('Scegli almeno 2 professioni');

        config(['services.openai.api_key' => 'test-key']);
        \Illuminate\Support\Facades\Http::fake([
            'generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'tips' => ['Scrivi per quali PMI lavori e che problema risolvi.'],
                    'intro' => 'Aiuto le PMI manifatturiere a pagare meno tasse.',
                ])]]]]],
            ]),
        ]);

        $this->actingAs($a)->post(route('kmatch.coach'))->assertRedirect();
        $this->actingAs($a)->get(route('kmatch.guide'))
            ->assertOk()
            ->assertSee('Scrivi per quali PMI lavori')
            ->assertSee('Aiuto le PMI manifatturiere');

        // Seconda richiesta: dalla cache, nessuna nuova chiamata
        $this->actingAs($a)->post(route('kmatch.coach'))->assertRedirect();
        \Illuminate\Support\Facades\Http::assertSentCount(1);
    }

    public function test_criterion_rotates_top_variety_active(): void
    {
        $service = app(KMatchService::class);
        $mk = fn (int $uid, int $score, int $category, bool $active, int $prof) => [
            'b' => ['user_id' => $uid, 'category_ids' => [$category], 'main_profession_id' => $prof, 'active_recently' => $active,
                'completeness' => 1, 'completed_one_to_ones' => 0, 'avg_rating' => null, 'no_response_penalties' => 0],
            'result' => ['score' => $score, 'breakdown' => [], 'reasons_a' => [], 'reasons_b' => []],
        ];
        $candidates = [$mk(1, 90, 5, false, 10), $mk(2, 70, 6, false, 11), $mk(3, 60, 5, true, 12)];
        $history = ['count' => 1, 'categories' => [5], 'professions' => [10]];

        [$top] = $service->pick($candidates, 'top', $history);
        $this->assertSame(1, $top['b']['user_id']);

        [$variety, $crit] = $service->pick($candidates, 'variety', $history);
        $this->assertSame([2, 'variety'], [$variety['b']['user_id'], $crit]);

        [$active] = $service->pick($candidates, 'active', $history);
        $this->assertSame(3, $active['b']['user_id']);

        // Nessuno di diverso → ripiega sulla massima affinità
        [, $fallback] = $service->pick([$mk(1, 90, 5, false, 10)], 'variety', $history);
        $this->assertSame('top', $fallback);
    }

    public function test_run_stores_criterion_and_respects_pause_and_per_week(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer, $this->designer], [$this->smallBiz], ['match_per_week' => 2]);
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $this->member('Dora Design', $this->designer, [$this->accountant], [$this->smallBiz]);
        $paused = $this->member('Paolo Pausa', $this->lawyer, [$this->accountant], [$this->smallBiz], ['match_paused_until' => now()->addWeek()->toDateString()]);

        app(KMatchService::class)->run();

        $this->assertSame(2, MemberMatch::query()->where('user_id', $a->id)->count());
        $this->assertSame(0, MemberMatch::query()->where('user_id', $paused->id)->count());
        $this->assertNotNull(MemberMatch::query()->where('user_id', $a->id)->first()->breakdown['criterion'] ?? null);

        $this->actingAs($a)->patch(route('profile.notifications.update'), [
            'match_enabled' => '1', 'match_frequency' => 'weekly', 'match_scope' => 'italy',
            'match_per_week' => '3', 'match_paused_until' => now()->addDays(10)->toDateString(),
        ])->assertRedirect();
        $this->assertSame(3, $a->memberProfile->fresh()->match_per_week);
        $this->assertNotNull($a->memberProfile->fresh()->match_paused_until);
    }

    public function test_reliability_badge_and_mutual_connections(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $friend = $this->member('Franco Amico', $this->designer);
        foreach ([$a, $b] as $u) {
            OneToOneRequest::query()->create([
                'requester_id' => $u->id, 'recipient_id' => $friend->id, 'goal' => 'x',
                'meeting_mode' => 'online', 'status' => OneToOneStatus::Completed,
            ]);
        }
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();

        $rel = app(\App\Services\KMatch\KMatchReliability::class)->forUser($b->id);
        $this->assertSame(65, $rel['score']);
        $this->assertSame('good', $rel['level']);

        $this->actingAs($a)->get(route('kmatch.show', $match))
            ->assertOk()
            ->assertSee('Conoscenze in comune')
            ->assertSee('Franco Amico')
            ->assertSee('Affidabile');

        // Penalità → livello basso, badge nascosto agli altri
        MemberMatch::query()->create([
            'user_id' => $friend->id, 'matched_user_id' => $b->id, 'pair_key' => MemberMatch::pairKey($friend->id, $b->id),
            'status' => MemberMatch::STATUS_NO_RESPONSE, 'penalty_at' => now(),
        ]);
        $this->assertNull((new \App\Services\KMatch\KMatchReliability)->publicLevel($b->id));
    }

    public function test_discover_like_skip_and_mutual_match(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $c = $this->member('Bianca Legale', $this->lawyer, [$this->accountant], [$this->smallBiz]);

        $this->actingAs($a)->get(route('kmatch.discover'))->assertOk()->assertSee('Bruno Leggi')->assertSee('Bianca Legale');

        // Anna salta Bianca: sparisce dai suggerimenti e dai match automatici
        $this->actingAs($a)->post(route('kmatch.decide', $c), ['decision' => 'skip'])->assertRedirect(route('kmatch.discover'));
        $this->actingAs($a)->get(route('kmatch.discover'))->assertDontSee('Bianca Legale');

        // Anna sceglie Bruno: nessun match finché Bruno non sceglie lei
        $this->actingAs($a)->post(route('kmatch.decide', $b), ['decision' => 'like']);
        $this->assertSame(0, MemberMatch::query()->count());

        $match = null;
        $this->actingAs($b)->post(route('kmatch.decide', $a), ['decision' => 'like'])->assertRedirect();
        $this->assertSame(2, MemberMatch::query()->where('source', 'mutual')->count());
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();
        $this->assertSame('mutual', $match->reasons[0]['key']);
        Notification::assertSentTo([$a, $b], KMatchProposedNotification::class);

        app(KMatchService::class)->run();
        $this->assertDatabaseMissing('member_matches', ['user_id' => $a->id, 'matched_user_id' => $c->id]);
    }

    public function test_warm_introduction_through_a_mutual_contact(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $friend = $this->member('Franco Amico', $this->designer);
        $stranger = $this->member('Sara Estranea', $this->designer);
        foreach ([$a, $b] as $u) {
            OneToOneRequest::query()->create([
                'requester_id' => $u->id, 'recipient_id' => $friend->id, 'goal' => 'x',
                'meeting_mode' => 'online', 'status' => OneToOneStatus::Completed,
            ]);
        }

        // Solo un contatto in comune può presentare
        $this->actingAs($a)->post(route('kmatch.introductions.store'), [
            'target_id' => $b->id, 'introducer_id' => $stranger->id, 'message' => 'Ciao',
        ])->assertStatus(422);

        $this->actingAs($a)->post(route('kmatch.introductions.store'), [
            'target_id' => $b->id, 'introducer_id' => $friend->id, 'message' => 'Mi presenti Bruno?',
        ])->assertRedirect();
        Notification::assertSentTo($friend, \App\Notifications\KMatchIntroductionNotification::class, fn ($n) => $n->kind === 'request');

        $intro = \App\Models\MemberIntroduction::query()->firstOrFail();
        $this->actingAs($b)->post(route('kmatch.introductions.respond', $intro), ['action' => 'accept'])->assertForbidden();

        $this->actingAs($friend)->get(route('kmatch.introductions'))->assertOk()->assertSee('Mi presenti Bruno?');
        $this->actingAs($friend)->post(route('kmatch.introductions.respond', $intro), [
            'action' => 'accept', 'note' => 'Lavorate con le stesse PMI.',
        ])->assertRedirect();

        $match = MemberMatch::query()->where('user_id', $b->id)->where('matched_user_id', $a->id)->firstOrFail();
        $this->assertSame('intro', $match->source);
        $this->actingAs($b)->get(route('kmatch.show', $match))->assertOk()
            ->assertSee('Franco Amico vi ha presentati')->assertSee('Lavorate con le stesse PMI.');

        // Già abbinati: niente nuova richiesta
        $this->assertFalse(app(KMatchService::class)->canRequestIntroduction($a->id, $b->id));
    }

    public function test_monthly_recap_is_sent_once_per_month(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer);
        OneToOneRequest::query()->create([
            'requester_id' => $a->id, 'recipient_id' => $b->id, 'goal' => 'x', 'meeting_mode' => 'online',
            'status' => OneToOneStatus::Completed, 'requested_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(3),
        ]);

        $this->artisan('kommunity:monthly-recap')->assertSuccessful();
        Notification::assertSentTo($a, \App\Notifications\MonthlyRecapNotification::class,
            fn ($n) => $n->stats['one_to_ones'] === 1 && $n->stats['reliability'] !== null);

        $mail = (new \App\Notifications\MonthlyRecapNotification(['one_to_ones' => 1, 'referrals_given' => 0, 'referrals_recv' => 0,
            'matches' => 2, 'open_matches' => 0, 'reliability' => 65, 'to_answer' => 0], 'novembre 2026', 'tip_referral'))->toMail($a);
        $this->assertStringContainsString('novembre 2026', $mail->subject);
        $this->assertContains('• 1 One-to-One fatto', $mail->introLines);

        Notification::fake();
        $this->artisan('kommunity:monthly-recap')->assertSuccessful();
        Notification::assertNotSentTo($a, \App\Notifications\MonthlyRecapNotification::class);
    }

    protected function flag(string $key, bool $on = true, array $settings = []): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'is_enabled' => $on, 'settings' => $settings ?: null]);
        Cache::flush();
    }

    public function test_weekly_goal_guides_the_next_match_and_skip_week(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer, $this->designer], [$this->smallBiz]);
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $d = $this->member('Dora Design', $this->designer, [$this->accountant], [$this->smallBiz]);

        $this->actingAs($a)->post(route('kmatch.goal'), ['action' => 'save', 'goal' => 'Un designer'])->assertNotFound();

        $this->flag('kmatch_weekly_goal');
        $this->actingAs($a)->get(route('kmatch.index'))->assertOk()->assertSee('Il tuo obiettivo della settimana');
        $this->actingAs($a)->post(route('kmatch.goal'), [
            'action' => 'save', 'goal' => 'Un designer per il nuovo sito', 'profession_id' => $this->designer,
        ])->assertRedirect();

        app(KMatchService::class)->run($a->id);
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();
        $this->assertSame($d->id, $match->matched_user_id);
        $this->assertSame('weekly_goal', $match->reasons[0]['key']);

        $this->actingAs($a)->post(route('kmatch.goal'), ['action' => 'skip'])->assertRedirect();
        $this->assertTrue($a->memberProfile->fresh()->match_paused_until->isMonday());
    }

    public function test_value_question_at_30_days_and_value_totals(): void
    {
        Notification::fake();
        $this->flag('kmatch_value');
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->firstOrFail();
        $match->update(['status' => MemberMatch::STATUS_CONTACTED]);

        $this->travel(31)->days();
        app(KMatchService::class)->maintenance();
        Notification::assertSentTo($a, KMatchReminderNotification::class, fn ($n) => $n->kind === 'value');
        $this->assertSame(1, $match->fresh()->value_asked_count);

        \App\Models\Referral::query()->create([
            'sender_id' => $b->id, 'recipient_id' => $a->id, 'title' => 'Cliente PMI',
            'status' => \App\Enums\ReferralStatus::Confirmed, 'estimated_value' => 1000, 'approved_value' => 2500,
        ]);
        $v = app(\App\Services\KMatch\KMatchValue::class)->forUser($a->id);
        $this->assertSame(1, $v['count']);
        $this->assertEquals(2500.0, $v['value']);
        $this->assertEquals(2500.0, app(\App\Services\KMatch\KMatchValue::class)->global()['value']);

        // Referenza registrata → niente altre domande
        $this->travel(30)->days();
        app(KMatchService::class)->maintenance();
        $this->assertSame(3, $match->fresh()->value_asked_count);

        $this->actingAs($a)->get(route('dashboard'))->assertOk()->assertSee('Valore generato dai tuoi K-Match');
    }

    public function test_event_matchmaking_suggests_and_books_15_minutes(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $event = \App\Models\Event::query()->create([
            'title' => 'Aperitivo', 'slug' => 'aperitivo-km', 'type' => \App\Enums\EventType::Networking,
            'starts_at' => now()->addDays(3)->setTime(18, 0), 'ends_at' => now()->addDays(3)->setTime(20, 0),
            'status' => 'published', 'is_published' => true, 'location' => 'Milano',
        ]);
        foreach ([$a, $b] as $u) {
            \App\Models\EventRegistration::query()->create(['event_id' => $event->id, 'user_id' => $u->id, 'status' => 'attending', 'registered_at' => now()]);
        }
        $em = app(\App\Services\KMatch\EventMatchmaking::class);
        $this->assertSame($b->id, $em->suggestions($event, $a)[0]['user']->id);

        $at = now()->addDays(3)->setTime(18, 30)->format('Y-m-d H:i');
        $this->actingAs($a)->post(route('kmatch.event-meet', [$event, $b]), ['at' => $at])->assertNotFound();

        $this->flag('event_matchmaking');
        $this->actingAs($a)->get(route('events.show', $event))->assertOk()->assertSee('Chi incontrare all')->assertSee('Bruno Leggi');
        $this->actingAs($a)->post(route('kmatch.event-meet', [$event, $b]), ['at' => $at])->assertRedirect();
        $oto = OneToOneRequest::query()->firstOrFail();
        $this->assertSame($b->id, $oto->recipient_id);
        $this->assertSame('18:30', $oto->requested_at->format('H:i'));
        $this->assertTrue($em->suggestions($event, $a)[0]['booked']);
        $this->actingAs($a)->post(route('kmatch.event-meet', [$event, $b]), ['at' => $at])->assertStatus(422);
    }

    public function test_tables_for_four_are_planned_once_a_month(): void
    {
        Notification::fake();
        $this->flag('kmatch_tables', true, ['week' => '2', 'weekday' => '4', 'time' => '18:30']);
        $this->travelTo(now()->startOfMonth()->setTime(10, 0));
        $people = [
            $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]),
            $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]),
            $this->member('Dora Design', $this->designer, [$this->accountant], [$this->smallBiz]),
            $this->member('Carla Conti', $this->accountant, [$this->designer], [$this->smallBiz]),
            $this->member('Luca Legge', $this->lawyer, [$this->designer], [$this->smallBiz]),
        ];

        $this->artisan('kommunity:kmatch-tables')->assertSuccessful();
        $this->assertSame(1, \App\Models\KMatchTable::query()->count());
        $table = \App\Models\KMatchTable::query()->firstOrFail();
        $this->assertSame(5, $table->members()->count());
        $this->assertSame(4, $table->scheduled_at->dayOfWeekIso);
        Notification::assertSentTo($people[0], \App\Notifications\KMatchTableNotification::class);

        $this->artisan('kommunity:kmatch-tables')->assertSuccessful();
        $this->assertSame(1, \App\Models\KMatchTable::query()->count());

        $this->actingAs($people[0])->get(route('kmatch.tables'))->assertOk()->assertSee('Bruno Leggi');
        $this->actingAs($people[0])->post(route('kmatch.tables.respond', $table), ['status' => 'confirmed'])->assertRedirect();
        $this->assertSame('confirmed', $table->members()->where('user_id', $people[0]->id)->value('status'));
    }

    public function test_planet_star_awards_the_most_valuable_member(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);
        $chapter = \App\Models\Chapter::query()->create(['name' => 'Milano Nord', 'slug' => 'milano-nord', 'leader_id' => $a->id, 'is_active' => true]);
        foreach ([$a, $b] as $u) {
            DB::table('chapter_members')->insert(['chapter_id' => $chapter->id, 'user_id' => $u->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
        $last = now()->subMonthNoOverflow()->startOfMonth()->addDays(5);
        \App\Models\Referral::query()->create(['sender_id' => $b->id, 'recipient_id' => $a->id, 'title' => 'x', 'status' => \App\Enums\ReferralStatus::Sent])
            ->forceFill(['created_at' => $last])->save();

        $this->artisan('kommunity:planet-star')->assertSuccessful();
        $this->assertSame(0, \App\Models\PlanetStar::query()->count()); // flag spento

        $this->flag('planet_star');
        $this->artisan('kommunity:planet-star')->assertSuccessful();
        $star = \App\Models\PlanetStar::query()->firstOrFail();
        $this->assertSame($b->id, $star->user_id);
        Notification::assertSentTo($b, \App\Notifications\PlanetStarNotification::class);
        $this->artisan('kommunity:planet-star')->assertSuccessful();
        $this->assertSame(1, \App\Models\PlanetStar::query()->count());
    }

    public function test_members_without_subscription_are_eligible_by_default(): void
    {
        $this->flag('ai_matching', true, ['min_score' => '40', 'per_run' => '1']);
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);

        $service = app(KMatchService::class);
        $this->assertNotContains('subscription', $service->eligibilityIssues($a));
        $service->run($a->id);
        $this->assertTrue(MemberMatch::query()->where('user_id', $a->id)->where('matched_user_id', $b->id)->exists());

        $this->flag('ai_matching', true, ['min_score' => '40', 'require_subscription' => '1']);
        $this->assertContains('subscription', app(KMatchService::class)->eligibilityIssues($a));
    }

    public function test_admin_review_holds_matches_until_approved(): void
    {
        Notification::fake();
        $this->flag('ai_matching', true, ['min_score' => '40', 'per_run' => '1', 'approvazione_admin' => '1']);
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $b = $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);

        $service = app(KMatchService::class);
        $service->run();

        $this->assertSame(0, MemberMatch::query()->count());
        Notification::assertNothingSent();
        $suggestion = \App\Models\MemberMatchSuggestion::query()->sole();
        $this->assertSame(\App\Models\MemberMatchSuggestion::PENDING, $suggestion->status);
        $this->actingAs($a)->get(route('kmatch.index'))->assertOk()->assertDontSee('Bruno Leggi');

        // Un secondo giro non duplica la coppia in attesa.
        $service->run(null, false);
        $this->assertSame(1, \App\Models\MemberMatchSuggestion::query()->count());

        $match = $service->approveSuggestion($suggestion, null, 'Lavorate entrambi con le PMI');
        $this->assertNotNull($match);
        $this->assertSame(2, MemberMatch::query()->count());
        $this->assertSame('team_note', $match->reasons[0]['key']);
        Notification::assertSentTo($a, \App\Notifications\KMatchProposedNotification::class);
        Notification::assertSentTo($b, \App\Notifications\KMatchProposedNotification::class);
        $this->assertSame(\App\Models\MemberMatchSuggestion::APPROVED, $suggestion->fresh()->status);
        $this->assertNull($service->approveSuggestion($suggestion->fresh(), null));
    }

    public function test_rejected_suggestion_is_never_proposed_again(): void
    {
        Notification::fake();
        $this->flag('ai_matching', true, ['min_score' => '40', 'per_run' => '1', 'approvazione_admin' => '1']);
        $a = $this->member('Anna Conti', $this->accountant, [$this->lawyer], [$this->smallBiz]);
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant], [$this->smallBiz]);

        $service = app(KMatchService::class);
        $service->run();
        $suggestion = \App\Models\MemberMatchSuggestion::query()->sole();

        $this->assertSame(0, $service->rejectSuggestion($suggestion, null, 'not_relevant', null, true));
        $service->run(null, false);

        $this->assertSame(1, \App\Models\MemberMatchSuggestion::query()->count());
        $this->assertSame('not_relevant', $suggestion->fresh()->reject_reason);
        $this->assertSame(0, MemberMatch::query()->count());
        Notification::assertNothingSent();
    }

    public function test_admin_pages_for_review_load(): void
    {
        $this->flag('ai_matching', true, ['min_score' => '40', 'approvazione_admin' => '1']);
        $admin = $this->member('Admin Uno', $this->accountant);
        \Spatie\Permission\Models\Role::findOrCreate('super-admin');
        $admin->assignRole('super-admin');
        $this->member('Bruno Leggi', $this->lawyer, [$this->accountant]);
        app(KMatchService::class)->run();

        $this->actingAs($admin)->get('/admin/member-match-suggestions')->assertOk()->assertSee('Approva e invia');
        $this->actingAs($admin)->get('/admin/member-matches')->assertOk();
    }
}
