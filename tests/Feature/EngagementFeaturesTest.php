<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\MemberProfileStatus;
use App\Models\Chapter;
use App\Models\Event;
use App\Models\FeatureFlag;
use App\Models\Message;
use App\Models\OpportunityPost;
use App\Models\User;
use App\Services\EventCheckin;
use App\Services\KMatch\KMatchReliability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PWA, biglietto QR, check-in eventi, bacheca opportunità, statistiche leader.
 */
class EngagementFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected Chapter $planet;
    protected Chapter $otherPlanet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->planet = Chapter::query()->create(['name' => 'Pianeta Milano', 'slug' => 'milano', 'is_active' => true]);
        $this->otherPlanet = Chapter::query()->create(['name' => 'Pianeta Roma', 'slug' => 'roma', 'is_active' => true]);
    }

    protected function flag(string $key, bool $on = true, array $settings = []): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], [
            'name' => $key, 'group' => 'engagement', 'is_enabled' => $on, 'settings' => $settings ?: null,
        ]);
        Cache::flush();
    }

    protected function member(string $name, ?Chapter $planet = null): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $user->memberProfile->forceFill([
            'is_active' => true, 'onboarding_completed' => true, 'status' => MemberProfileStatus::Active,
            'active_chapter_id' => $planet?->id,
        ])->saveQuietly();
        if ($planet) {
            DB::table('chapter_members')->insert([
                'chapter_id' => $planet->id, 'user_id' => $user->id, 'status' => 'active',
                'joined_at' => now()->subMonths(6), 'created_at' => now()->subMonths(6), 'updated_at' => now(),
            ]);
        }

        return $user->fresh();
    }

    protected function event(User $organizer, array $extra = []): Event
    {
        return Event::query()->create(array_merge([
            'chapter_id' => $this->planet->id,
            'organizer_id' => $organizer->id,
            'title' => 'Colazione del Pianeta',
            'slug' => 'colazione-' . uniqid(),
            'description' => 'Evento in presenza',
            'type' => EventType::Networking,
            'starts_at' => now()->subMinutes(30),
            'ends_at' => now()->addHours(2),
            'location' => 'Milano',
            'status' => 'published',
            'is_published' => true,
        ], $extra));
    }

    // ── 1. PWA ──────────────────────────────────────────────────────────────

    public function test_pwa_manifest_service_worker_icons_and_offline_page(): void
    {
        $this->get('/app.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('icons.2.purpose', 'maskable');

        $sw = $this->get('/app-sw.js')->assertOk()->assertHeader('Service-Worker-Allowed', '/');
        $this->assertStringContainsString("addEventListener('push'", $sw->getContent());
        $this->assertStringNotContainsString('__OFFLINE_URL__', $sw->getContent());

        $this->get('/pwa/icon-512.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/pwa/../.env')->assertNotFound();
        $this->get('/pwa/secret.png')->assertNotFound();
        $this->get('/offline')->assertOk()->assertSee('Riprova');
    }

    public function test_layout_uses_new_manifest_only_when_flag_is_on(): void
    {
        $user = $this->member('Anna Bianchi', $this->planet);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('/manifest.json', false)->assertDontSee('app-sw.js', false);

        $this->flag('pwa_app');
        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee(route('pwa.manifest'), false)->assertSee('/app-sw.js', false)->assertSee('km-pwa-bar', false);
    }

    // ── 2. Biglietto da visita QR ───────────────────────────────────────────

    public function test_qr_card_page_points_to_public_card(): void
    {
        $user = $this->member('Anna Bianchi', $this->planet);
        $user->memberOnepage()->update(['is_active' => true]);
        $slug = $user->memberOnepage()->value('slug');

        $this->actingAs($user)->get(route('qrcard.show'))->assertNotFound();

        $this->flag('qr_business_card');
        $this->actingAs($user)->get(route('qrcard.show'))->assertOk()
            ->assertSee('<svg', false)
            ->assertSee(route('card.show', $slug))
            ->assertSee(route('members.show', $slug));

        $this->get(route('card.show', $slug))->assertOk()->assertSee('kc-qr-overlay', false);

        $this->actingAs($user)->get(route('qrcard.download'))->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
    }

    // ── 3. Check-in eventi ──────────────────────────────────────────────────

    public function test_checkin_by_rotating_code_and_manager_only_page(): void
    {
        $this->flag('event_checkin');
        $organizer = $this->member('Olga Organizza', $this->planet);
        $guest = $this->member('Gino Ospite', $this->planet);
        $event = $this->event($organizer);

        $this->actingAs($guest)->get(route('events.checkin', $event))->assertForbidden();
        $this->actingAs($organizer)->get(route('events.checkin', $event))->assertOk()->assertSee('<svg', false);
        $this->actingAs($organizer)->get(route('events.show', $event))->assertOk()->assertSee(route('events.checkin', $event));
        $this->actingAs($guest)->get(route('events.show', $event))->assertOk()->assertDontSee(route('events.checkin', $event));
        $this->actingAs($organizer)->getJson(route('events.checkin.qr', $event))->assertOk()->assertJsonPath('open', true);

        // codice sbagliato
        $this->actingAs($guest)->get(route('events.checkin.self', [$event, 'abcdef123456']))
            ->assertRedirect(route('events.show', $event))->assertSessionHas('error');
        $this->assertDatabaseMissing('event_registrations', ['event_id' => $event->id, 'user_id' => $guest->id]);

        // codice valido: iscritto e presente
        $this->actingAs($guest)->get(route('events.checkin.self', [$event, EventCheckin::code($event)]))
            ->assertRedirect(route('events.show', $event))->assertSessionHas('success');
        $this->actingAs($organizer)->get(route('events.checkin', $event))->assertOk()->assertSee('Gino Ospite');
        $this->actingAs($guest)->get(route('events.show', $event))->assertOk();
        $reg = DB::table('event_registrations')->where('event_id', $event->id)->where('user_id', $guest->id)->first();
        $this->assertNotNull($reg->checked_in_at);
        $this->assertSame('attending', $reg->status);

        // codice di 12 minuti fa: scaduto
        $old = EventCheckin::code($event, EventCheckin::currentSlot() - 6);
        $this->assertFalse(EventCheckin::isValidCode($event, $old));
        $this->assertTrue(EventCheckin::isValidCode($event, EventCheckin::code($event, EventCheckin::currentSlot() - 4)));
    }

    public function test_checkin_closed_for_future_or_cancelled_events(): void
    {
        $this->flag('event_checkin');
        $organizer = $this->member('Olga Organizza', $this->planet);
        $future = $this->event($organizer, ['starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHours(2)]);
        $cancelled = $this->event($organizer, ['status' => 'cancelled']);

        $this->assertFalse(EventCheckin::isOpen($future));
        $this->assertFalse(EventCheckin::isOpen($cancelled));
        $this->actingAs($organizer)->get(route('events.checkin.self', [$future, EventCheckin::code($future)]))
            ->assertSessionHas('error');
    }

    public function test_attendance_raises_reliability_and_no_show_lowers_it(): void
    {
        $this->flag('event_checkin', true, ['points' => '5', 'max_points' => '15', 'no_show_penalty' => '5']);
        $organizer = $this->member('Olga Organizza', $this->planet);
        $present = $this->member('Paola Presente', $this->planet);
        $absent = $this->member('Aldo Assente', $this->planet);

        $past = $this->event($organizer, ['starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHours(2)]);
        DB::table('event_registrations')->insert([
            ['event_id' => $past->id, 'user_id' => $present->id, 'status' => 'attending', 'checked_in_at' => now()->subDays(3), 'created_at' => now(), 'updated_at' => now()],
            ['event_id' => $past->id, 'user_id' => $absent->id, 'status' => 'attending', 'checked_in_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $rel = new KMatchReliability();
        $this->assertSame(65, $rel->forUser($present->id)['score']);
        $this->assertSame(1, $rel->forUser($present->id)['checkins']);
        $this->assertSame(55, $rel->forUser($absent->id)['score']);
        $this->assertSame(1, $rel->forUser($absent->id)['no_shows']);

        // flag spento: nessun effetto
        $this->flag('event_checkin', false);
        $this->assertSame(60, (new KMatchReliability())->forUser($present->id)['score']);
    }

    // ── 4. Bacheca opportunità ──────────────────────────────────────────────

    public function test_board_is_planet_only_and_reply_opens_private_conversation(): void
    {
        $this->flag('opportunity_board');
        $author = $this->member('Marta Cerca', $this->planet);
        $reader = $this->member('Luca Offre', $this->planet);
        $outsider = $this->member('Rita Roma', $this->otherPlanet);

        $this->actingAs($author)->post(route('board.store'), [
            'type' => 'seek', 'title' => 'Cerco videomaker drone', 'body' => 'Per un evento aziendale a marzo a Milano.',
        ])->assertRedirect(route('board.index'));
        $post = OpportunityPost::query()->firstOrFail();
        $this->assertSame($this->planet->id, $post->chapter_id);

        $this->actingAs($reader)->get(route('board.index'))->assertOk()->assertSee('Cerco videomaker drone');
        $this->actingAs($outsider)->get(route('board.index'))->assertOk()->assertDontSee('Cerco videomaker drone');
        $this->actingAs($outsider)->post(route('board.reply', $post), ['message' => 'Ciao!'])->assertForbidden();

        $this->actingAs($reader)->post(route('board.reply', $post), ['message' => 'Conosco un ottimo fotografo.'])
            ->assertRedirect();
        $msg = Message::query()->latest('id')->firstOrFail();
        $this->assertSame($reader->id, $msg->user_id);
        $this->assertStringContainsString('Cerco videomaker drone', $msg->body);
        $this->assertStringContainsString('Conosco un ottimo fotografo.', $msg->body);
        $this->assertTrue($msg->conversation->participants()->where('users.id', $author->id)->exists());
        $this->assertSame(1, $post->fresh()->replies_count);

        // solo autore o leader possono chiudere
        $this->actingAs($reader)->post(route('board.close', $post))->assertForbidden();
        $this->actingAs($author)->post(route('board.close', $post))->assertRedirect();
        $this->assertNotNull($post->fresh()->closed_at);
        $this->actingAs($reader)->get(route('board.index'))->assertDontSee('Cerco videomaker drone');
    }

    public function test_board_disabled_returns_404(): void
    {
        $user = $this->member('Marta Cerca', $this->planet);
        $this->actingAs($user)->get(route('board.index'))->assertNotFound();
    }

    // ── 5. Statistiche leader ───────────────────────────────────────────────

    public function test_leader_sees_only_own_planet_and_who_to_recontact(): void
    {
        $this->flag('leader_stats');
        $leader = $this->member('Leo Leader', $this->planet);
        $this->planet->update(['leader_id' => $leader->id]);
        $active = $this->member('Attilio Attivo', $this->planet);
        $quiet = $this->member('Fermo Fermi', $this->planet);
        $roman = $this->member('Romano Roma', $this->otherPlanet);
        $plain = $this->member('Semplice Membro', $this->planet);

        DB::table('one_to_one_requests')->insert([
            'requester_id' => $active->id, 'recipient_id' => $leader->id, 'status' => 'completed',
            'requested_at' => now()->subDays(5), 'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
        ]);

        $this->actingAs($plain)->get(route('leader-stats.index'))->assertForbidden();

        $res = $this->actingAs($leader)->get(route('leader-stats.index', ['vista' => 'tutti']))->assertOk();
        $res->assertSee('Attilio Attivo')->assertSee('Fermo Fermi')->assertDontSee('Romano Roma');

        $res = $this->actingAs($leader)->get(route('leader-stats.index'))->assertOk();
        $res->assertSee('Fermo Fermi')->assertDontSee('Attilio Attivo');

        // un leader non può aprire un altro Pianeta passando l'id
        $this->actingAs($leader)->get(route('leader-stats.index', ['pianeta' => $this->otherPlanet->id, 'vista' => 'tutti']))
            ->assertOk()->assertDontSee('Romano Roma');
    }

    public function test_leader_stats_follow_active_planet_for_every_led_planet(): void
    {
        $this->flag('leader_stats');
        $third = Chapter::query()->create(['name' => 'Pianeta Calabria', 'slug' => 'calabria', 'is_active' => true]);
        $leader = $this->member('Leo Leader', $this->planet);
        $this->planet->update(['leader_id' => $leader->id]);
        // Leader di Roma con il ruolo "Leader" nel Pianeta
        DB::table('chapter_members')->insert(['chapter_id' => $this->otherPlanet->id, 'user_id' => $leader->id, 'status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $roleId = DB::table('planet_roles')->insertGetId(['name' => 'Leader', 'slug' => 'leader', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('chapter_member_roles')->insert(['chapter_id' => $this->otherPlanet->id, 'user_id' => $leader->id, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
        // Membro (non leader) della Calabria
        DB::table('chapter_members')->insert(['chapter_id' => $third->id, 'user_id' => $leader->id, 'status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->member('Romano Roma', $this->otherPlanet);
        $this->member('Carla Calabra', $third);

        // Pianeta attivo Roma → statistiche di Roma
        $leader->memberProfile->forceFill(['active_chapter_id' => $this->otherPlanet->id])->saveQuietly();
        $this->actingAs($leader->fresh())->get(route('leader-stats.index', ['vista' => 'tutti']))->assertOk()
            ->assertSee('Statistiche del Pianeta Pianeta Roma')->assertSee('Romano Roma');

        // Pianeta attivo Calabria (non guidato) → avviso, nessun dato, link ai Pianeti guidati
        $leader->memberProfile->forceFill(['active_chapter_id' => $third->id])->saveQuietly();
        $this->actingAs($leader->fresh())->get(route('leader-stats.index', ['vista' => 'tutti']))->assertOk()
            ->assertSee('Non sei leader del Pianeta Pianeta Calabria')->assertDontSee('Carla Calabra')
            ->assertSee(route('leader-stats.index', ['pianeta' => $this->otherPlanet->id]), false);

        // Anche passando l'id a mano non si vede un Pianeta non guidato
        $this->actingAs($leader->fresh())->get(route('leader-stats.index', ['pianeta' => $third->id, 'vista' => 'tutti']))
            ->assertOk()->assertDontSee('Carla Calabra');
    }

    public function test_sidebar_shows_new_items_only_when_enabled(): void
    {
        $leader = $this->member('Leo Leader', $this->planet);
        $this->planet->update(['leader_id' => $leader->id]);
        $plain = $this->member('Semplice Membro', $this->planet);

        $this->actingAs($leader)->get(route('dashboard'))->assertDontSee(route('board.index'))->assertDontSee(route('leader-stats.index'));

        foreach (['opportunity_board', 'qr_business_card', 'leader_stats'] as $k) {
            $this->flag($k);
        }
        $this->actingAs($leader)->get(route('dashboard'))
            ->assertSee(route('board.index'))->assertSee(route('qrcard.show'))->assertSee(route('leader-stats.index'));
        $this->actingAs($plain)->get(route('dashboard'))
            ->assertSee(route('board.index'))->assertDontSee(route('leader-stats.index'));
    }
}
