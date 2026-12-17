<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\PlanetChatMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanetChatPruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_messages_older_than_30_days_are_deleted(): void
    {
        $user = User::factory()->create();
        $chapter = Chapter::query()->create(['name' => 'Pianeta Test', 'slug' => 'pianeta-test', 'leader_id' => $user->id, 'is_active' => true]);

        $old = PlanetChatMessage::query()->create(['chapter_id' => $chapter->id, 'user_id' => $user->id, 'body' => 'vecchio']);
        $old->forceFill(['created_at' => now()->subDays(31)])->saveQuietly();
        $recent = PlanetChatMessage::query()->create(['chapter_id' => $chapter->id, 'user_id' => $user->id, 'body' => 'recente']);
        $recent->forceFill(['created_at' => now()->subDays(29)])->saveQuietly();

        $this->artisan('kommunity:planet-chat-prune')->assertSuccessful();

        $this->assertDatabaseMissing('planet_chat_messages', ['id' => $old->id]);
        $this->assertDatabaseHas('planet_chat_messages', ['id' => $recent->id]);
    }

    public function test_opening_the_chat_removes_old_messages_even_without_cron(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->memberProfile->forceFill(['onboarding_completed' => true, 'is_active' => true])->saveQuietly();
        $chapter = Chapter::query()->create(['name' => 'Kosmos', 'slug' => 'kosmos', 'leader_id' => $user->id, 'is_active' => true]);
        \App\Models\ChapterMember::query()->create(['chapter_id' => $chapter->id, 'user_id' => $user->id, 'status' => 'active']);

        $old = PlanetChatMessage::query()->create(['chapter_id' => $chapter->id, 'user_id' => $user->id, 'body' => 'vecchio']);
        $old->forceFill(['created_at' => now()->subDays(40)])->saveQuietly();
        PlanetChatMessage::query()->create(['chapter_id' => $chapter->id, 'user_id' => $user->id, 'body' => 'nuovo']);

        $this->withoutVite();
        $this->actingAs($user)->getJson(route('planet.chat.poll', $chapter).'?since=0&limit=15')
            ->assertOk()->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.body', 'nuovo');
        $this->assertDatabaseMissing('planet_chat_messages', ['id' => $old->id]);

        // la pagina con il popup della chat si genera senza errori
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('dayLabel', false);
    }
}
