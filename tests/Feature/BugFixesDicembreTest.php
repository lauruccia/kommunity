<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Enums\ReferralStatus;
use App\Models\AvailabilitySlot;
use App\Models\Event;
use App\Models\OneToOneRequest;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\EventCancelledNotification;
use App\Notifications\EventReminderNotification;
use App\Notifications\OneToOneStatusChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regressioni dei bug trovati nella revisione funzionale del 17/12/2026.
 */
class BugFixesDicembreTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $name = null): User
    {
        $u = User::factory()->create(['name' => $name ?? 'Membro '.Str::random(4), 'email_verified_at' => now()]);
        $u->memberProfile()->update(['onboarding_completed' => true, 'is_active' => true, 'status' => 'active']);

        return $u->fresh();
    }

    private function admin(string $role): User
    {
        $u = $this->member();
        $u->assignRole(Role::findOrCreate($role));

        return $u;
    }

    private function event(array $attrs = []): Event
    {
        return Event::query()->create(array_merge([
            'title' => 'Aperitivo di rete',
            'slug' => 'aperitivo-'.Str::random(6),
            'type' => EventType::Networking,
            'starts_at' => now()->addDays(3)->setTime(18, 0),
            'ends_at' => now()->addDays(3)->setTime(20, 0),
            'status' => 'published',
            'is_published' => true,
        ], $attrs));
    }

    // ── Admin ────────────────────────────────────────────────────────────────

    public function test_admin_subscriptions_list_opens(): void
    {
        $this->actingAs($this->admin('super-admin'))
            ->get('/admin/member-subscriptions')
            ->assertOk();
    }

    public function test_planet_leader_cannot_open_private_admin_sections(): void
    {
        $leader = $this->admin('leader-capitolo');

        foreach (['conversations', 'referrals', 'one-to-one-requests', 'availability-slots', 'member-onepages'] as $path) {
            $this->actingAs($leader)->get('/admin/'.$path)->assertForbidden();
        }

        $this->actingAs($this->admin('admin-community'))->get('/admin/conversations')->assertOk();
    }

    // ── One-to-One ───────────────────────────────────────────────────────────

    public function test_recipient_can_cancel_a_meeting_booked_on_a_slot(): void
    {
        Notification::fake();
        $a = $this->member('Anna Conti');
        $b = $this->member('Bruno Leggi');
        $when = now()->next('Wednesday')->setTime(10, 0);
        AvailabilitySlot::query()->create([
            'user_id' => $b->id, 'weekday' => 3, 'starts_at' => '09:00', 'ends_at' => '12:00',
            'timezone' => 'Europe/Rome', 'meeting_mode' => 'online', 'is_active' => true,
        ]);

        $this->actingAs($a)->post(route('one-to-ones.store'), [
            'recipient_id' => $b->id, 'requested_at' => $when->format('Y-m-d H:i'),
            'meeting_mode' => 'online', 'goal' => 'Conosciamoci',
        ])->assertRedirect();

        $oto = OneToOneRequest::query()->latest('id')->firstOrFail();
        $this->assertSame(OneToOneStatus::Accepted, $oto->status);

        $this->actingAs($b)
            ->patch(route('one-to-ones.status', $oto), ['status' => 'cancelled'])
            ->assertSessionHas('success');

        $this->assertSame(OneToOneStatus::Cancelled, $oto->fresh()->status);
        Notification::assertSentTo($a, OneToOneStatusChangedNotification::class);
    }

    public function test_recipient_cannot_cancel_a_pending_request_but_declines_it(): void
    {
        $a = $this->member();
        $b = $this->member();
        $oto = OneToOneRequest::query()->create([
            'requester_id' => $a->id, 'recipient_id' => $b->id, 'meeting_mode' => 'online',
            'goal' => 'Ciao', 'status' => OneToOneStatus::Pending, 'requested_at' => now()->addDays(2),
        ]);

        $this->actingAs($b)->patch(route('one-to-ones.status', $oto), ['status' => 'cancelled'])
            ->assertSessionHas('error');
        $this->assertSame(OneToOneStatus::Pending, $oto->fresh()->status);
    }

    public function test_one_to_one_cannot_be_booked_in_the_past_or_twice(): void
    {
        Notification::fake();
        $a = $this->member();
        $b = $this->member();

        $this->actingAs($a)->post(route('one-to-ones.store'), [
            'recipient_id' => $b->id, 'requested_at' => now()->subDay()->format('Y-m-d H:i'),
            'meeting_mode' => 'online', 'goal' => 'Ieri',
        ])->assertSessionHas('error');
        $this->assertSame(0, OneToOneRequest::query()->count());

        $payload = ['recipient_id' => $b->id, 'meeting_mode' => 'online', 'goal' => 'Senza data'];
        $this->actingAs($a)->post(route('one-to-ones.store'), $payload)->assertSessionHas('success');
        $this->actingAs($a)->post(route('one-to-ones.store'), $payload)->assertSessionHas('error');
        $this->assertSame(1, OneToOneRequest::query()->count());
    }

    public function test_agenda_page_renders_cancel_form_outside_the_notes_form(): void
    {
        $this->withoutVite();
        $a = $this->member();
        $b = $this->member();
        $oto = OneToOneRequest::query()->create([
            'requester_id' => $a->id, 'recipient_id' => $b->id, 'meeting_mode' => 'online',
            'goal' => 'Ciao', 'status' => OneToOneStatus::Accepted, 'requested_at' => now()->addDays(2),
        ]);

        // Il dettaglio del 1:1 ora ha una pagina sua (/one-to-one/{id})
        $this->actingAs($b)->get(route('one-to-ones.index', ['request' => $oto->id]))
            ->assertRedirect(route('one-to-ones.show', $oto->id));
        $html = $this->actingAs($b)->get(route('one-to-ones.show', $oto))
            ->assertOk()->getContent();

        $this->assertStringContainsString(__('one_to_one.cancel_title'), $html);

        // Nessun <form> aperto dentro un altro <form>
        $depth = 0;
        preg_match_all('#<form\b|</form>#', $html, $m);
        foreach ($m[0] as $tag) {
            $depth += $tag === '</form>' ? -1 : 1;
            $this->assertLessThanOrEqual(1, $depth, 'Form annidato nella pagina One-to-One');
        }
    }

    // ── Membri sospesi ───────────────────────────────────────────────────────

    public function test_suspended_member_is_logged_out(): void
    {
        $this->withoutVite();
        $u = $this->member();
        $u->memberProfile()->update(['status' => MemberProfileStatus::Suspended->value, 'is_active' => false]);

        $this->actingAs($u->fresh())->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', __('auth.account_suspended'));
        $this->assertGuest();
    }

    public function test_suspended_member_is_not_reactivated_by_email_verification(): void
    {
        $u = $this->member();
        $u->memberProfile()->update(['status' => MemberProfileStatus::Suspended->value, 'is_active' => false]);
        $u->forceFill(['email_verified_at' => null])->save();

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $u->id, 'hash' => sha1($u->getEmailForVerification()),
        ]);
        $this->get($url);

        $profile = $u->fresh()->memberProfile;
        $this->assertSame(MemberProfileStatus::Suspended, $profile->status);
        $this->assertFalse((bool) $profile->is_active);
    }

    // ── Eventi annullati ─────────────────────────────────────────────────────

    public function test_cancelling_an_event_warns_attendees_and_closes_it(): void
    {
        Notification::fake();
        $this->withoutVite();
        $admin = $this->admin('super-admin');
        $guest = $this->member();
        $event = $this->event(['organizer_id' => $admin->id]);
        $event->attendees()->attach($guest->id, ['status' => 'attending', 'registered_at' => now()]);

        $this->actingAs($admin)->patch(route('events.cancel', $event))->assertRedirect();
        Notification::assertSentTo($guest, EventCancelledNotification::class);

        // Niente nuove iscrizioni
        $late = $this->member();
        $this->actingAs($late)->post(route('events.register', $event), ['status' => 'attending'])
            ->assertSessionHas('error');
        $this->assertFalse($event->attendees()->whereKey($late->id)->exists());

        // Niente in dashboard
        $this->actingAs($guest)->get(route('dashboard'))->assertOk()->assertDontSee('Aperitivo di rete');
    }

    public function test_no_reminder_for_cancelled_events(): void
    {
        Notification::fake();
        $guest = $this->member();
        $event = $this->event(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2), 'status' => 'cancelled']);
        $event->attendees()->attach($guest->id, ['status' => 'attending', 'registered_at' => now()]);

        $this->artisan('kommunity:send-event-reminders')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_dashboard_hides_events_for_other_planets(): void
    {
        $this->withoutVite();
        $u = $this->member();
        $other = \App\Models\Chapter::query()->create(['name' => 'Altro', 'slug' => 'altro', 'is_active' => true]);
        $e = $this->event(['title' => 'Cena riservata', 'audience_type' => 'by_planet']);
        $e->targetPlanets()->attach($other->id);

        $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertDontSee('Cena riservata');
    }

    // ── Referenze pubbliche ──────────────────────────────────────────────────

    public function test_public_referrals_show_only_confirmed_ones_without_client_details(): void
    {
        $this->withoutVite();
        $sender = $this->member('Sara Invia');
        $pro = $this->member('Paolo Pro');
        $client = $this->member('Carla Cliente');
        $base = ['sender_id' => $sender->id, 'recipient_id' => $pro->id, 'client_user_id' => $client->id, 'priority' => '3', 'is_public' => true];

        Referral::query()->create($base + ['title' => 'Segnalazione per Carla Cliente', 'description' => 'Bisogno riservato del cliente', 'status' => ReferralStatus::Confirmed]);
        Referral::query()->create($base + ['title' => 'Referenza annullata', 'description' => 'Altro', 'status' => ReferralStatus::Cancelled]);

        $slug = $pro->memberOnepage->slug;

        $this->get(route('members.referrals', $slug))->assertOk()
            ->assertSee('Sara Invia')
            ->assertDontSee('Bisogno riservato del cliente')
            ->assertDontSee('Segnalazione per Carla Cliente')
            ->assertDontSee('Referenza annullata');
    }
}
