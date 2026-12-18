<?php

namespace Tests\Feature;

use App\Enums\OneToOneStatus;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\OneToOneExpiredNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OneToOneExpiryTest extends TestCase
{
    use RefreshDatabase;

    private function req(User $a, User $b, array $attrs): OneToOneRequest
    {
        $r = OneToOneRequest::query()->create(array_merge([
            'requester_id' => $a->id, 'recipient_id' => $b->id, 'meeting_mode' => 'online',
            'goal' => 'Conosciamoci', 'status' => OneToOneStatus::Pending,
        ], $attrs));

        return $r;
    }

    public function test_pending_requests_expire_and_recent_ones_notify_the_requester(): void
    {
        Notification::fake();
        $a = User::factory()->create(['name' => 'Anna Conti']);
        $b = User::factory()->create(['name' => 'Bruno Leggi']);

        $pastRecent = $this->req($a, $b, ['requested_at' => now()->subDays(2)]);
        $pastOld    = $this->req($a, $b, ['requested_at' => now()->subMonths(6)]);
        $future     = $this->req($a, $b, ['requested_at' => now()->addDays(3)]);
        $noDateOld  = $this->req($a, $b, ['requested_at' => null]);
        $noDateOld->forceFill(['updated_at' => now()->subDays(40)])->saveQuietly();
        $noDateNew  = $this->req($a, $b, ['requested_at' => null]);
        $accepted   = $this->req($a, $b, ['requested_at' => now()->subDays(2), 'status' => OneToOneStatus::Accepted]);

        $this->artisan('kommunity:one-to-one-expire')->assertSuccessful();

        $this->assertSame(OneToOneStatus::Expired, $pastRecent->fresh()->status);
        $this->assertSame(OneToOneStatus::Expired, $pastOld->fresh()->status);
        $this->assertSame(OneToOneStatus::Expired, $noDateOld->fresh()->status);
        $this->assertSame(OneToOneStatus::Pending, $future->fresh()->status);
        $this->assertSame(OneToOneStatus::Pending, $noDateNew->fresh()->status);
        $this->assertSame(OneToOneStatus::Accepted, $accepted->fresh()->status);

        // Avviso solo per la scadenza recente; quelle vecchie si chiudono in silenzio
        Notification::assertSentToTimes($a, OneToOneExpiredNotification::class, 1);
        Notification::assertNothingSentTo($b);
    }

    public function test_dashboard_expires_old_requests_without_cron(): void
    {
        Notification::fake();
        $this->withoutVite();
        $a = User::factory()->create(['name' => 'Anna Conti']);
        $b = User::factory()->create(['name' => 'Bruno Leggi', 'email_verified_at' => now()]);
        $b->memberProfile->forceFill(['onboarding_completed' => true, 'is_active' => true])->saveQuietly();
        $old = $this->req($a, $b, ['requested_at' => now()->subMonths(7), 'goal' => 'Richiesta di aprile']);

        $this->actingAs($b)->get(route('dashboard'))->assertOk()->assertDontSee('ti ha chiesto un One-to-One')->assertSee(OneToOneStatus::Expired->label());
        $this->assertSame(OneToOneStatus::Expired, $old->fresh()->status);
        Notification::assertNothingSent();
    }
}
