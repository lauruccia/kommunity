<?php

namespace Tests\Feature;

use App\Enums\OneToOneStatus;
use App\Models\OneToOneRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarIcsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_participants_can_download_the_ics_and_others_cannot(): void
    {
        $a = User::factory()->create(['email_verified_at' => now()]);
        $b = User::factory()->create(['email_verified_at' => now(), 'name' => 'Bruno Leggi']);
        $other = User::factory()->create(['email_verified_at' => now()]);
        foreach ([$a, $b, $other] as $u) {
            $u->memberProfile->forceFill(['onboarding_completed' => true, 'is_active' => true])->saveQuietly();
        }

        $oto = OneToOneRequest::query()->create([
            'requester_id' => $a->id, 'recipient_id' => $b->id, 'requested_at' => now()->addDays(3)->setTime(10, 0),
            'meeting_mode' => 'online', 'goal' => 'Conosciamoci', 'status' => OneToOneStatus::Accepted,
        ]);

        $this->assertNotEmpty($oto->meeting_link);

        $res = $this->actingAs($a)->get(route('one-to-ones.ics', $oto))->assertOk();
        $this->assertStringContainsString('text/calendar', $res->headers->get('Content-Type'));
        $body = $res->getContent();
        $this->assertStringContainsString('BEGIN:VEVENT', $body);
        $this->assertStringContainsString('Bruno Leggi', $body);

        $this->actingAs($other)->get(route('one-to-ones.ics', $oto))->assertForbidden();
    }
}
