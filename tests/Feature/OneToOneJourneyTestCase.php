<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Models\AvailabilitySlot;
use App\Models\Chapter;
use App\Models\FeatureFlag;
use App\Models\OneToOneRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Membri, 1:1 e interruttori per i test del percorso 1:1. */
abstract class OneToOneJourneyTestCase extends TestCase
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
            'name' => $key, 'group' => 'reminders', 'is_enabled' => $on, 'settings' => $settings ?: null,
        ]);
        Cache::flush();
    }

    protected function member(string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now(), 'last_seen_at' => now()]);
        $user->memberProfile->forceFill([
            'is_active' => true, 'onboarding_completed' => true, 'status' => MemberProfileStatus::Active,
            'is_visible_in_directory' => true, 'active_chapter_id' => $this->planet->id,
        ])->saveQuietly();
        DB::table('chapter_members')->insert([
            'chapter_id' => $this->planet->id, 'user_id' => $user->id, 'status' => 'active',
            'joined_at' => now()->subMonths(6), 'created_at' => now()->subMonths(6), 'updated_at' => now(),
        ]);
        Cache::flush();

        return $user->fresh();
    }

    protected function slot(User $host, int $weekday = 3, string $start = '10:00', string $end = '11:00'): AvailabilitySlot
    {
        return AvailabilitySlot::query()->create([
            'user_id' => $host->id, 'weekday' => $weekday, 'starts_at' => $start, 'ends_at' => $end,
            'timezone' => 'Europe/Rome', 'meeting_mode' => 'online', 'is_active' => true,
        ]);
    }

    protected function oto(User $a, User $b, array $attrs = []): OneToOneRequest
    {
        return OneToOneRequest::query()->create(array_merge([
            'requester_id' => $a->id, 'recipient_id' => $b->id, 'status' => OneToOneStatus::Accepted,
            'requested_at' => now()->subHours(3), 'meeting_mode' => 'online', 'goal' => 'Conoscersi',
        ], $attrs));
    }

    protected function nextWednesdayAt10()
    {
        return now()->next(CarbonInterface::WEDNESDAY)->setTime(10, 0);
    }
}
