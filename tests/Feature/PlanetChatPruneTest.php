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
}
