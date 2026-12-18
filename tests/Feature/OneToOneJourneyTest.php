<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Models\AvailabilitySlot;
use App\Models\Chapter;
use App\Models\FeatureFlag;
use App\Models\MemberMatch;
use App\Models\OneToOneReference;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\OneToOneFollowupNotification;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Percorso 1:1: prenotazione unica, pagina del singolo 1:1 con le tappe,
 * feedback unico, promemoria dopo l'incontro, referenza precompilata.
 */
class OneToOneJourneyTest extends TestCase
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

    // ── 1. Prenota unico ─────────────────────────────────────────────────────

    public function test_book_page_shows_real_dates_and_marks_taken_ones(): void
    {
        [$a, $b, $c] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi'), $this->member('Carla Neri')];
        $slot = $this->slot($b);
        $wed = $this->nextWednesdayAt10();
        // Bruno ha già un 1:1 confermato il primo mercoledì
        $this->oto($c, $b, ['requested_at' => $wed, 'status' => OneToOneStatus::Accepted]);

        $res = $this->actingAs($a)->get(route('one-to-ones.book', ['user' => $b->id, 'da' => 'directory']))->assertOk();
        $res->assertSee('Bruno');
        $res->assertSee($slot->id . '|' . $wed->copy()->addWeek()->format('Y-m-d H:i'));
        // l'orario occupato non è selezionabile
        $res->assertDontSee('value="' . $slot->id . '|' . $wed->format('Y-m-d H:i') . '"', false);

        $occ = app(\App\Services\OneToOne\OneToOneBooking::class)->occurrences($b, $a);
        $this->assertTrue($occ->firstWhere('value', $slot->id . '|' . $wed->format('Y-m-d H:i'))['taken']);
    }

    public function test_book_page_is_not_available_for_myself(): void
    {
        $a = $this->member('Anna Rossi');
        $this->actingAs($a)->get(route('one-to-ones.book', $a->id))->assertNotFound();
    }

    public function test_picking_a_free_date_confirms_immediately_and_opens_the_page(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $slot = $this->slot($b);
        $wed = $this->nextWednesdayAt10();

        $res = $this->actingAs($a)->post(route('one-to-ones.store'), [
            'recipient_id' => $b->id, 'slot_pick' => $slot->id . '|' . $wed->format('Y-m-d H:i'),
            'goal' => 'Conoscerci', 'redirect_to' => 'show',
        ]);

        $oto = OneToOneRequest::query()->firstOrFail();
        $res->assertRedirect(route('one-to-ones.show', $oto));
        $this->assertSame(OneToOneStatus::Accepted, $oto->status);
        $this->assertSame($wed->format('Y-m-d H:i'), $oto->requested_at->format('Y-m-d H:i'));
        $this->assertSame('online', $oto->meeting_mode);
    }

    public function test_picking_a_taken_or_fake_date_is_refused(): void
    {
        [$a, $b, $c] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi'), $this->member('Carla Neri')];
        $slot = $this->slot($b);
        $wed = $this->nextWednesdayAt10();
        $this->oto($c, $b, ['requested_at' => $wed]);

        $this->actingAs($a)->post(route('one-to-ones.store'), [
            'recipient_id' => $b->id, 'slot_pick' => $slot->id . '|' . $wed->format('Y-m-d H:i'), 'goal' => 'x',
        ])->assertSessionHas('error', __('oto.error_slot_taken'));

        // slot di un'altra persona / orario che non coincide
        $other = $this->slot($c);
        $this->actingAs($a)->post(route('one-to-ones.store'), [
            'recipient_id' => $b->id, 'slot_pick' => $other->id . '|' . $wed->copy()->addWeek()->format('Y-m-d H:i'), 'goal' => 'x',
        ])->assertSessionHas('error', __('oto.error_slot_invalid'));

        $this->assertSame(1, OneToOneRequest::query()->count());
    }

    // ── 2. Pagina del singolo 1:1 ────────────────────────────────────────────

    public function test_show_page_is_for_participants_only(): void
    {
        [$a, $b, $c] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi'), $this->member('Carla Neri')];
        $oto = $this->oto($a, $b, ['requested_at' => now()->addDays(2)]);

        $this->actingAs($a)->get(route('one-to-ones.show', $oto))->assertOk()->assertSee('Bruno');
        $this->actingAs($b)->get(route('one-to-ones.show', $oto))->assertOk()->assertSee('Anna');
        $this->actingAs($c)->get(route('one-to-ones.show', $oto))->assertForbidden();
    }

    public function test_old_agenda_links_redirect_to_the_new_pages(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b);

        $this->actingAs($a)->get(route('one-to-ones.index', ['request' => $oto->id]))
            ->assertRedirect(route('one-to-ones.show', $oto->id));
        $this->actingAs($a)->get(route('one-to-ones.index', ['compose' => 1, 'member' => $b->id]))
            ->assertRedirect();
        $this->actingAs($a)->get(route('one-to-ones.index'))->assertOk();
    }

    public function test_journey_steps_follow_the_status(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $journey = app(\App\Services\OneToOne\OneToOneJourney::class);

        $pending = $this->oto($a, $b, ['status' => OneToOneStatus::Pending, 'requested_at' => now()->addDay()]);
        $this->assertSame('respond', $journey->for($pending, $b->id)['next']);
        $this->assertSame('waiting', $journey->for($pending, $a->id)['next']);

        $past = $this->oto($a, $b);
        $this->assertSame('feedback', $journey->for($past, $a->id)['next']);
    }

    public function test_accepting_without_a_date_requires_choosing_one(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b, ['status' => OneToOneStatus::Pending, 'requested_at' => null]);

        $this->actingAs($b)->patch(route('one-to-ones.status', $oto), ['status' => 'accepted'])
            ->assertRedirect(route('one-to-ones.show', $oto));
        $this->assertSame(OneToOneStatus::Pending, $oto->fresh()->status);

        $when = now()->addDays(4)->setTime(15, 0);
        $this->actingAs($b)->patch(route('one-to-ones.status', $oto), [
            'status' => 'accepted', 'accept_at_custom' => $when->format('Y-m-d\TH:i'),
        ]);
        $oto->refresh();
        $this->assertSame(OneToOneStatus::Accepted, $oto->status);
        $this->assertSame($when->format('Y-m-d H:i'), $oto->requested_at->format('Y-m-d H:i'));
    }

    // ── 3. Feedback unico ────────────────────────────────────────────────────

    public function test_feedback_confirms_meeting_saves_opportunity_and_syncs_kmatch(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b);
        $match = MemberMatch::query()->create([
            'user_id' => $a->id, 'matched_user_id' => $b->id, 'pair_key' => MemberMatch::pairKey($a->id, $b->id),
            'status' => MemberMatch::STATUS_BOOKED, 'one_to_one_request_id' => $oto->id,
        ]);

        $this->actingAs($a)->post(route('one-to-ones.feedback', $oto), [
            'rating' => 5, 'opportunity' => 1, 'content' => 'Persona molto preparata',
        ])->assertRedirect(route('one-to-ones.show', $oto));

        $ref = OneToOneReference::query()->where('author_id', $a->id)->firstOrFail();
        $this->assertTrue($ref->opportunity);
        $this->assertTrue($ref->is_recommended);
        $this->assertNotNull($oto->fresh()->requester_completed_at);
        $this->assertNotNull($match->fresh()->feedback_rating ?? $match->fresh()->rating ?? $match->fresh()->feedback_at);
    }

    public function test_low_rating_needs_a_reason(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b);

        $this->actingAs($a)->post(route('one-to-ones.feedback', $oto), ['rating' => 2, 'opportunity' => 0])
            ->assertSessionHasErrors('reason');

        $this->actingAs($a)->post(route('one-to-ones.feedback', $oto), [
            'rating' => 2, 'opportunity' => 0, 'reason' => str_repeat('Non eravamo in target. ', 3),
        ])->assertSessionHasNoErrors();
        $this->assertFalse(OneToOneReference::query()->firstOrFail()->is_recommended);
    }

    public function test_feedback_is_refused_before_the_meeting(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b, ['requested_at' => now()->addDays(2)]);

        $this->actingAs($a)->post(route('one-to-ones.feedback', $oto), ['rating' => 5, 'opportunity' => 1]);
        $this->assertSame(0, OneToOneReference::query()->count());
    }

    public function test_public_reviews_only_for_completed_meetings(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $done = $this->oto($a, $b, ['status' => OneToOneStatus::Completed]);
        $open = $this->oto($a, $b);
        foreach ([$done, $open] as $o) {
            OneToOneReference::query()->create([
                'one_to_one_request_id' => $o->id, 'author_id' => $a->id, 'recipient_id' => $b->id,
                'rating' => 5, 'is_recommended' => true,
            ]);
        }
        $this->assertSame([$done->id], OneToOneReference::query()->published()->pluck('one_to_one_request_id')->all());
    }

    // ── 4. Promemoria dopo l'incontro ────────────────────────────────────────

    public function test_followup_is_sent_after_two_hours_and_after_three_days_once(): void
    {
        Notification::fake();
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b, ['requested_at' => now()->subHours(3)]);

        $this->artisan('kommunity:one-to-one-followup')->assertSuccessful();
        Notification::assertSentToTimes($a, OneToOneFollowupNotification::class, 1);
        Notification::assertSentToTimes($b, OneToOneFollowupNotification::class, 1);

        $this->artisan('kommunity:one-to-one-followup');
        Notification::assertSentToTimes($a, OneToOneFollowupNotification::class, 1);

        // Anna lascia il feedback: al secondo giro avvisato solo Bruno
        OneToOneReference::query()->create([
            'one_to_one_request_id' => $oto->id, 'author_id' => $a->id, 'recipient_id' => $b->id,
            'rating' => 5, 'is_recommended' => true,
        ]);
        $this->travel(4)->days();
        $this->artisan('kommunity:one-to-one-followup');
        Notification::assertSentToTimes($a, OneToOneFollowupNotification::class, 1);
        Notification::assertSentToTimes($b, OneToOneFollowupNotification::class, 2);

        $this->travel(1)->days();
        $this->artisan('kommunity:one-to-one-followup');
        Notification::assertSentToTimes($b, OneToOneFollowupNotification::class, 2);
    }

    public function test_followup_can_be_switched_off(): void
    {
        Notification::fake();
        $this->flag('one_to_one_followup', false);
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $this->oto($a, $b);

        $this->artisan('kommunity:one-to-one-followup');
        Notification::assertNothingSent();
    }

    // ── 5. Dal feedback alla referenza ───────────────────────────────────────

    public function test_referral_form_is_prefilled_from_the_meeting(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b, ['status' => OneToOneStatus::Completed]);

        $this->actingAs($a)->get(route('referrals.index', ['da_1to1' => $oto->id]))
            ->assertOk()
            ->assertViewHas('prefill', fn ($p) => (int) ($p['recipient_id'] ?? 0) === $b->id);

        // chi non partecipa al 1:1 non ottiene il precompilato
        $c = $this->member('Carla Neri');
        $this->actingAs($c)->get(route('referrals.index', ['da_1to1' => $oto->id]))
            ->assertOk()->assertViewHas('prefill', fn ($p) => empty($p));
    }

    // ── Grafica: Agenda a schede, colori di stato, scheda persona ───────────

    public function test_agenda_tabs_split_todo_upcoming_and_archive(): void
    {
        [$a, $b, $c] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi'), $this->member('Carla Neri')];
        $this->oto($c, $a, ['status' => OneToOneStatus::Pending, 'requested_at' => null, 'goal' => 'Da rispondere X']);
        $this->oto($a, $b, ['goal' => 'Feedback Y']); // passato, senza feedback
        $this->oto($a, $c, ['requested_at' => now()->addDays(3), 'goal' => 'Futuro Z']);
        $this->oto($b, $a, ['status' => OneToOneStatus::Declined, 'goal' => 'Chiuso W']);

        $res = $this->actingAs($a)->get(route('one-to-ones.index'))->assertOk();
        $res->assertViewHas('tab', 'todo')->assertViewHas('counts', ['todo' => 2, 'upcoming' => 1, 'archive' => 1]);
        $res->assertSee('Da rispondere X')->assertSee('Feedback Y')->assertDontSee('Futuro Z')->assertDontSee('Chiuso W');

        $this->actingAs($a)->get(route('one-to-ones.index', ['tab' => 'upcoming']))->assertSee('Futuro Z')->assertDontSee('Feedback Y');
        $this->actingAs($a)->get(route('one-to-ones.index', ['tab' => 'archive']))->assertSee('Chiuso W')->assertDontSee('Futuro Z');
    }

    public function test_status_colours_are_the_same_everywhere(): void
    {
        $this->assertStringContainsString('#FCD34D', OneToOneStatus::Pending->pillStyle());
        $this->assertSame(OneToOneStatus::Pending->tone(), OneToOneStatus::Rescheduled->tone());
        $this->assertStringContainsString('#93C5FD', OneToOneStatus::Completed->pillStyle());
        $this->assertSame(OneToOneStatus::Declined->tone(), OneToOneStatus::Expired->tone());
    }

    public function test_person_card_shows_next_free_time_and_relation_in_directory(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $this->slot($b);
        $this->oto($a, $b, ['status' => OneToOneStatus::Completed, 'requested_at' => now()->subDays(10)]);

        $cards = app(\App\Services\PersonCards::class)->build($a, [$b], false);
        $this->assertNotNull($cards[$b->id]['next_free']);
        $this->assertSame('met', $cards[$b->id]['relation']['state']);

        $this->actingAs($a)->get(route('directory.index'))->assertOk()
            ->assertSee(route('one-to-ones.book', ['user' => $b->id, 'da' => 'directory']), false)
            ->assertSee(__('person_card.book'));
    }
}
