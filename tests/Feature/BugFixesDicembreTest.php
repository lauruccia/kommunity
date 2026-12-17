<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Models\AvailabilitySlot;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\OneToOneStatusChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $html = $this->actingAs($b)->get(route('one-to-ones.index', ['request' => $oto->id]))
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
}
