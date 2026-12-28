<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Models\AvailabilitySlot;
use App\Models\FeatureFlag;
use App\Models\GiftEmailBlock;
use App\Models\GiftInvite;
use App\Models\MemberIntroduction;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\GiftGuestNotification;
use App\Notifications\GiftMeetingNotification;
use App\Notifications\KMatchIntroductionNotification;
use App\Services\KMatch\GiftGuests;
use App\Services\KMatch\GiftMeetings;
use App\Services\KMatch\MemberNetwork;
use App\Services\OneToOne\OneToOneBooking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Regala un incontro: richiesta, sì del membro, link a tempo della persona invitata, iscrizione. */
class GiftMeetingTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;
    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->travelTo('2027-01-11 09:00'); // lunedì
        foreach (['ai_matching', 'kmatch_present', 'gift_meeting', 'dashboard_next_move'] as $flag) {
            $this->flag($flag);
        }
        Role::findOrCreate('membro', 'web');
        $this->anna = $this->member('Anna Conti');
        $this->bruno = $this->member('Bruno Leggi');
        $this->met($this->anna, $this->bruno);
        AvailabilitySlot::query()->create(['user_id' => $this->bruno->id, 'weekday' => 3, 'starts_at' => '15:00', 'ends_at' => '16:00',
            'timezone' => 'Europe/Rome', 'meeting_mode' => 'online', 'is_active' => true]);
        AvailabilitySlot::query()->create(['user_id' => $this->bruno->id, 'weekday' => 4, 'starts_at' => '10:00', 'ends_at' => '11:00',
            'timezone' => 'Europe/Rome', 'meeting_mode' => 'in_person', 'is_active' => true]);
    }

    private function flag(string $key, bool $on = true, ?array $settings = null): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'is_enabled' => $on] + ($settings === null ? [] : ['settings' => $settings]));
        Cache::flush();
    }

    private function member(string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->memberProfile->forceFill(['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'match_enabled' => true, 'status' => MemberProfileStatus::Active, 'phone' => '333 1234567', 'short_bio' => 'Progetto alberghi'])->saveQuietly();

        return $user->fresh();
    }

    private function met(User $a, User $b): void
    {
        OneToOneRequest::query()->create(['requester_id' => $a->id, 'recipient_id' => $b->id, 'goal' => 'Conoscerci', 'meeting_mode' => 'online',
            'status' => OneToOneStatus::Completed, 'requested_at' => now()->subDays(40)]);
        app()->forgetInstance(MemberNetwork::class);
    }

    private function data(array $more = []): array
    {
        return $more + ['member_id' => $this->bruno->id, 'guest_name' => 'Elena Verdi', 'guest_email' => 'elena@example.test', 'guest_job' => 'arredatrice',
            'reason' => 'Lavorano tutti e due con gli hotel', 'agreed' => 1];
    }

    /** Un invito già mandato: Bruno ha detto sì. */
    private function invited(array $more = []): GiftInvite
    {
        $gifts = app(GiftMeetings::class);
        $data = array_intersect_key($this->data($more), array_flip(['guest_name', 'guest_email', 'guest_job', 'reason']));
        $invite = $gifts->ask($this->anna, $this->bruno->id, $data, 'it');
        $this->assertTrue($gifts->answer($invite, true));

        return $invite->fresh();
    }

    private function booked(): GiftInvite
    {
        $invite = $this->invited();
        $this->post(route('gift-guest.book', $invite->token), ['slot_pick' => $this->pick()])->assertSessionHas('success');

        return $invite->fresh();
    }

    private function pick(string $at = '2027-01-13 15:00'): string
    {
        return AvailabilitySlot::query()->where('meeting_mode', 'online')->value('id') . '|' . $at;
    }

    private function assertGuestMail(string $kind, int $times = 1): void
    {
        $sent = 0;
        Notification::assertSentOnDemand(GiftGuestNotification::class, function ($n, $channels, $to) use ($kind, &$sent): bool {
            $sent += $n->kind === $kind && $to->routes['mail'] === ['elena@example.test' => 'Elena Verdi'] ? 1 : 0;

            return true;
        });
        $this->assertSame($times, $sent, "Email {$kind}");
    }

    private function register(GiftInvite $invite, array $more = [])
    {
        return $this->post(route('register'), $more + ['name' => 'Elena Verdi', 'email' => 'elena@example.test', 'phone' => '333 7654321', 'password' => 'Password-123!',
            'password_confirmation' => 'Password-123!', 'invited_by_name' => 'Anna Conti', 'referral_code' => $this->anna->fresh()->referral_code, 'statute_accepted' => 1]);
    }

    public function test_the_email_leaves_only_after_the_member_says_yes(): void
    {
        $carla = $this->member('Carla Neri');
        $this->actingAs($this->anna)->get(route('gift-meetings.index'))->assertOk()->assertSee('Bruno Leggi')->assertDontSee('Carla Neri');
        $this->post(route('gift-meetings.store'), $this->data(['member_id' => $carla->id]))->assertSessionHasErrors('member_id');
        foreach (['Chiamala al 333 123 4567 domani', 'Guarda il sito esempio.it che bello', 'Leggi [qui](//x)'] as $reason) {
            $this->post(route('gift-meetings.store'), $this->data(['reason' => $reason]))->assertSessionHasErrors('reason');
        }
        $this->post(route('gift-meetings.store'), $this->data(['guest_email' => 'non-valida']))->assertSessionHasErrors('guest_email');
        $this->post(route('gift-meetings.store'), $this->data(['guest_email' => strtoupper($this->anna->email)]))->assertSessionHasErrors('guest_email');
        $this->post(route('gift-meetings.store'), $this->data(['agreed' => null]))->assertSessionHasErrors('agreed');
        $this->post(route('gift-meetings.store'), $this->data(['guest_email' => ' Elena@Example.test ']))->assertSessionHas('success');

        $invite = GiftInvite::query()->sole();
        $this->assertSame('elena@example.test', $invite->guest_email);
        Notification::assertSentTo($this->bruno, GiftMeetingNotification::class, fn ($n) => $n->kind === 'asked'
            && ! str_contains((string) $n->toMail($this->bruno)->render(), 'elena@example.test'));
        Notification::assertSentOnDemandTimes(GiftGuestNotification::class, 0);
        $this->post(route('gift-meetings.answer', $invite), ['action' => 'accept'])->assertForbidden();
        $this->get(route('gift-guest.show', $invite->token))->assertOk()->assertSee(__('gift_guest.closed_title'))->assertDontSee('Bruno');

        $this->actingAs($this->bruno)->get(route('dashboard'))->assertSee(__('next_move.gift_ask_title', ['name' => 'Anna Conti']));
        $this->get(route('gift-meetings.index'))->assertSee('arredatrice')->assertDontSee('elena@example.test');
        $this->post(route('gift-meetings.answer', $invite), ['action' => 'accept'])->assertSessionHas('success');

        $this->assertGuestMail('invite');
        $this->assertSame('2027-02-10', $invite->fresh()->expires_at->toDateString());
        Notification::assertSentTo($this->anna, GiftMeetingNotification::class, fn ($n) => $n->kind === 'accepted');
        $html = (string) (new GiftGuestNotification($invite->fresh(), 'invite'))->toMail((object) [])->render();
        foreach (['Anna Conti', 'Bruno Leggi', 'gli hotel', route('gift-guest.show', $invite->token), route('gift-guest.stop', $invite->token)] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('333', $html);
    }

    public function test_a_no_is_never_revealed_and_nothing_is_sent(): void
    {
        $this->actingAs($this->anna)->post(route('gift-meetings.store'), $this->data());
        $invite = GiftInvite::query()->sole();
        $this->actingAs($this->bruno)->post(route('gift-meetings.answer', $invite), ['action' => 'decline'])->assertSessionHas('success');
        Notification::assertNothingSentTo($this->anna);
        Notification::assertSentOnDemandTimes(GiftGuestNotification::class, 0);

        $this->actingAs($this->anna)->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_waiting'));
        // Un nuovo tentativo riceve la stessa risposta che avrebbe con la richiesta ancora aperta
        $this->post(route('gift-meetings.store'), $this->data())->assertSessionHasErrors(['guest_email' => __('gift_meeting.problem_address')]);
        $this->travel(15)->days();
        $this->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_no_yes'));
        $this->assertTrue(app(GiftMeetings::class)->canWriteTo('elena@example.test'));
    }

    public function test_the_yes_is_not_saved_if_the_email_cannot_leave(): void
    {
        $this->actingAs($this->anna)->post(route('gift-meetings.store'), $this->data());
        $invite = GiftInvite::query()->sole();
        $this->partialMock(GiftGuests::class, fn ($mock) => $mock->shouldReceive('send')->andThrow(new \RuntimeException('posta non raggiungibile')));
        $this->actingAs($this->bruno)->post(route('gift-meetings.answer', $invite), ['action' => 'accept'])->assertSessionHas('error');
        $this->assertSame('pending', $invite->fresh()->status);
        $this->assertNull($invite->fresh()->invited_at);
    }

    public function test_the_guest_sees_only_that_member_and_books_a_free_slot(): void
    {
        $invite = $this->invited();
        $taken = $this->member('Dario Poli');
        OneToOneRequest::query()->create(['requester_id' => $taken->id, 'recipient_id' => $this->bruno->id, 'goal' => 'x', 'meeting_mode' => 'online',
            'status' => OneToOneStatus::Accepted, 'requested_at' => '2027-01-20 15:00']);

        $page = $this->get(route('gift-guest.show', $invite->token))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Bruno Leggi')->assertSee('Progetto alberghi')->assertSee($this->pick())->assertDontSee('333 1234567')->assertDontSee($this->bruno->email);
        $page->assertDontSee($this->pick('2027-01-20 15:00'))->assertDontSee('2027-01-14 10:00')->assertDontSee('2027-02-17');
        $this->assertNotNull($invite->fresh()->opened_at);

        $book = route('gift-guest.book', $invite->token);
        $this->post($book, ['slot_pick' => $this->pick('2027-01-20 15:00')])->assertSessionHas('error');
        $this->post($book, ['slot_pick' => $this->pick(), 'note' => 'Vedi https://x.test'])->assertSessionHasErrors('note');
        $this->post($book, ['slot_pick' => $this->pick(), 'note' => 'Parliamo di hotel'])->assertSessionHas('success');
        $invite->refresh();
        $this->assertSame('2027-01-13 15:00', $invite->meeting_at->format('Y-m-d H:i'));
        $this->assertGuestMail('booked');
        Notification::assertSentTo($this->bruno, GiftMeetingNotification::class, fn ($n) => $n->kind === 'booked'
            && str_contains((string) $n->toMail($this->bruno)->render(), $invite->meeting_link));

        // Il link della videochiamata sta solo nell'email: la pagina può essere stata inoltrata
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.meeting_title'))->assertDontSee($invite->meeting_link);
        // L'orario è occupato anche per gli altri membri e per gli altri ospiti
        $this->assertTrue(app(OneToOneBooking::class)->hasConflict($taken->id, $this->bruno->id, now()->parse('2027-01-13 15:00')));
        $this->assertTrue(app(OneToOneBooking::class)->occurrences($this->bruno, $taken)->firstWhere('value', $this->pick())['taken']);
        $other = $this->invited(['guest_email' => 'altra@example.test']);
        $this->post(route('gift-guest.book', $other->token), ['slot_pick' => $this->pick()])->assertSessionHas('error');

        $this->actingAs($this->bruno)->get(route('gift-meetings.index'))->assertSee('Parliamo di hotel')->assertSee($invite->meeting_link);
        $this->get(route('one-to-ones.index'))->assertOk()->assertSee('Elena Verdi');
        $this->actingAs($this->anna)->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_booked'))->assertDontSee($invite->meeting_link);
        $this->delete(route('gift-meetings.destroy', $invite))->assertSessionHas('error');
    }

    public function test_the_meeting_can_be_moved_and_cancelled_by_both(): void
    {
        $invite = $this->booked();
        $link = $invite->meeting_link;
        $this->post(route('gift-guest.book', $invite->token), ['slot_pick' => $this->pick('2027-01-20 15:00')])->assertSessionHas('success');
        $this->assertSame([$link, '2027-01-20'], [$invite->fresh()->meeting_link, $invite->fresh()->meeting_at->toDateString()]);
        Notification::assertSentTo($this->bruno, GiftMeetingNotification::class, fn ($n) => $n->kind === 'moved');
        $this->post(route('gift-guest.cancel', $invite->token))->assertSessionHas('success');
        Notification::assertSentTo($this->bruno, GiftMeetingNotification::class, fn ($n) => $n->kind === 'cancelled'
            && str_contains($n->toArray($this->bruno)['body'], '20 gennaio'));
        $this->assertNull($invite->fresh()->meeting_at);

        $this->post(route('gift-guest.book', $invite->token), ['slot_pick' => $this->pick()]);
        $this->actingAs($this->anna)->post(route('gift-meetings.meeting', $invite), ['action' => 'cancel'])->assertForbidden();
        $this->actingAs($this->bruno)->post(route('gift-meetings.meeting', $invite), ['action' => 'cancel'])->assertSessionHas('success');
        $this->assertGuestMail('cancelled');
        $this->assertTrue($invite->fresh()->isOpen());

        $this->post(route('gift-guest.book', $invite->token), ['slot_pick' => $this->pick()]);
        $this->post(route('gift-meetings.meeting', $invite), ['action' => 'withdraw'])->assertSessionHas('success');
        $this->assertGuestMail('closed');
        $this->assertSame(['', null], [$invite->fresh()->guest_name, $invite->fresh()->guest_email]);
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.closed_title'));
        $this->actingAs($this->anna)->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_closed'));
    }

    public function test_without_free_slots_the_guest_proposes_and_the_member_chooses(): void
    {
        AvailabilitySlot::query()->delete();
        $invite = $this->invited();
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.propose_title', ['member' => 'Bruno']));
        $url = route('gift-guest.propose', $invite->token);
        $this->post($url, ['times' => ['2027-01-11T09:30']])->assertSessionHasErrors();
        $this->post($url, ['times' => ['2027-03-11T09:30']])->assertSessionHasErrors();
        $this->post($url, ['times' => ['', '']])->assertSessionHasErrors('times');
        $this->post($url, ['times' => ['2027-01-14T18:00', '2027-01-15T09:30', '']])->assertSessionHas('success');
        Notification::assertSentTo($this->bruno, GiftMeetingNotification::class, fn ($n) => $n->kind === 'proposed');

        $this->actingAs($this->bruno)->get(route('dashboard'))->assertSee(__('next_move.gift_times_title', ['guest' => 'Elena']));
        $answer = route('gift-meetings.meeting', $invite);
        $this->post($answer, ['action' => 'other_times'])->assertSessionHas('success');
        $this->assertGuestMail('other_times');
        $this->post($url, ['times' => ['2027-01-14T18:00']]);
        $this->post($answer, ['action' => 'choose', 'time' => '2027-01-16 18:00'])->assertSessionHas('error');
        $this->post($answer, ['action' => 'choose', 'time' => '2027-01-14 18:00'])->assertSessionHas('success');
        $this->assertSame('2027-01-14 18:00', $invite->fresh()->meeting_at->format('Y-m-d H:i'));
        $this->assertGuestMail('booked');
    }

    public function test_the_link_expires_and_the_data_disappear(): void
    {
        $invite = $this->invited();
        $this->travelTo('2027-02-04 10:00');
        $this->artisan('kommunity:gift-meetings')->assertSuccessful();
        $this->artisan('kommunity:gift-meetings')->assertSuccessful();
        $this->assertGuestMail('expiring');

        $this->travelTo('2027-02-10 10:00');
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.closed_title'))->assertDontSee('Bruno');
        $this->post(route('gift-guest.book', $invite->token), ['slot_pick' => $this->pick('2027-02-17 15:00')]);
        $this->assertNull($invite->fresh()->meeting_at);
        $this->get(route('register', ['regalo' => $invite->token]))->assertRedirect(route('gift-guest.show', $invite->token));
        $this->actingAs($this->anna)->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_expired'));

        $this->travelTo('2027-03-14 10:00');
        $this->flag('gift_meeting', false);
        $this->artisan('kommunity:gift-meetings')->assertSuccessful();
        $this->assertSame(['', null, ''], [$invite->fresh()->guest_name, $invite->fresh()->guest_email, $invite->fresh()->reason]);
        $this->travelTo('2027-09-01 10:00');
        $this->artisan('kommunity:gift-meetings');
        $this->assertSame(0, GiftInvite::query()->count());
    }

    public function test_a_late_meeting_keeps_the_link_open_three_more_days(): void
    {
        $this->flag('gift_meeting', true, ['giorni' => '10']);
        $invite = $this->invited();
        $this->assertSame('2027-01-21', $invite->expires_at->toDateString());
        $this->post(route('gift-guest.book', $invite->token), ['slot_pick' => $this->pick('2027-01-27 15:00')])->assertSessionHas('error');
        $this->post(route('gift-guest.book', $invite->token), ['slot_pick' => $this->pick('2027-01-20 15:00')])->assertSessionHas('success');

        $this->travelTo('2027-01-19 16:00');
        $this->artisan('kommunity:gift-meetings');
        $this->artisan('kommunity:gift-meetings');
        $this->assertGuestMail('reminder');
        Notification::assertSentTo($this->bruno, GiftMeetingNotification::class, fn ($n) => $n->kind === 'reminder');
        $this->travelTo('2027-01-22 12:00');
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.meeting_past'))->assertSee(__('gift_guest.register_cta'))->assertDontSee('name="slot_pick"', false);
        $this->travelTo('2027-01-23 16:00');
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.closed_title'));
    }

    public function test_not_interested_and_never_again(): void
    {
        $invite = $this->invited();
        $this->post(route('gift-guest.decline', $invite->token))->assertRedirect(route('gift-guest.show', $invite->token));
        $this->assertSame(['guest', '', null], [$invite->fresh()->closed_by, $invite->fresh()->guest_name, $invite->fresh()->guest_email]);
        $gifts = app(GiftMeetings::class);
        $this->assertFalse($gifts->canWriteTo('elena@example.test'));
        $this->travel(7)->months();
        $this->assertTrue($gifts->canWriteTo('elena@example.test'));

        $again = $this->invited();
        $this->get(route('gift-guest.stop', $again->token))->assertOk()->assertSee(__('gift_guest.stop_title'));
        $this->assertSame(0, GiftEmailBlock::query()->count(), 'Aprire la pagina non basta: alcuni programmi di posta aprono i link da soli');
        $this->post(route('gift-guest.stop.store', $again->token))->assertRedirect();
        $this->travel(12)->months();
        $this->artisan('kommunity:gift-meetings');
        $this->assertFalse($gifts->canWriteTo('ELENA@example.test'));
        $this->assertStringNotContainsString('elena', (string) GiftEmailBlock::query()->sole()->email_hash);
    }

    public function test_limits_per_address_and_per_inviter(): void
    {
        $gifts = app(GiftMeetings::class);
        $first = $this->invited();
        $this->assertFalse($gifts->canWriteTo('elena@example.test'), 'Un solo invito aperto per indirizzo');
        $this->travelTo($first->expires_at->copy()->addDay());
        $this->assertTrue($gifts->canWriteTo('elena@example.test'));
        $second = $this->invited();
        $this->travelTo($second->expires_at->copy()->addDay());
        $this->assertFalse($gifts->canWriteTo('elena@example.test'), 'Due inviti senza risposta');
        $this->travel(5)->months();
        $this->assertTrue($gifts->canWriteTo('elena@example.test'));

        foreach (range(1, 5) as $i) {
            $this->assertNull($gifts->problem($this->anna->id, $this->bruno->id));
            $this->invited(['guest_email' => "ospite{$i}@example.test"]);
        }
        $this->assertSame('too_many', $gifts->problem($this->anna->id, $this->bruno->id));
    }

    public function test_the_guest_registers_and_the_meeting_moves_to_both_agendas(): void
    {
        $invite = $this->booked();
        $this->get(route('register', ['regalo' => $invite->token]))->assertOk()->assertSee('Anna Conti')->assertSee('elena@example.test')->assertSee('Elena Verdi');
        $this->register($invite, ['email' => 'altra@example.test'])->assertSessionHasErrors('email');
        $this->register($invite)->assertSessionHasNoErrors();

        $guest = User::query()->where('email', 'elena@example.test')->sole();
        $this->assertSame($this->anna->id, (int) $guest->invited_by_user_id);
        $meeting = OneToOneRequest::query()->where('requester_id', $guest->id)->sole();
        $this->assertSame([$this->bruno->id, '2027-01-13 15:00', $invite->meeting_link, OneToOneStatus::Accepted],
            [(int) $meeting->recipient_id, $meeting->requested_at->format('Y-m-d H:i'), $meeting->meeting_link, $meeting->status]);
        Notification::assertSentTo($this->anna, GiftMeetingNotification::class, fn ($n) => $n->kind === 'joined'
            && str_contains($n->toArray($this->anna)['body'], 'agenda'));
        $this->assertNull($invite->fresh()->guest_email);
        $this->assertNull(app(GiftMeetings::class)->readyToPresent($this->anna->id), 'Il 1:1 c\'è già');
        auth()->logout();
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.joined_title'))->assertDontSee('Bruno');
    }

    public function test_registering_without_a_meeting_lets_the_inviter_introduce_them(): void
    {
        $invite = $this->invited();
        $this->get(route('register', ['regalo' => $invite->token]))->assertOk();
        $this->register($invite)->assertSessionHasNoErrors();
        $guest = User::query()->where('email', 'elena@example.test')->sole();
        $this->actingAs($this->anna);
        $this->assertNull(app(GiftMeetings::class)->readyToPresent($this->anna->id), 'Profilo ancora vuoto');
        $guest->memberProfile->forceFill(['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true, 'match_enabled' => true])->saveQuietly();
        app()->forgetInstance(MemberNetwork::class);
        $this->assertSame($invite->id, app(GiftMeetings::class)->readyToPresent($this->anna->id)?->id);
        $this->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.present'));
    }

    public function test_someone_who_joined_another_way_keeps_the_meeting(): void
    {
        $invite = $this->booked();
        $guest = User::factory()->create(['name' => 'Elena Verdi', 'email' => 'elena@example.test']);
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.joined_title'));
        $this->assertTrue(OneToOneRequest::query()->where('requester_id', $guest->id)->where('recipient_id', $this->bruno->id)->exists());
    }

    public function test_an_address_that_belongs_to_a_member_becomes_an_introduction(): void
    {
        $elena = $this->member('Elena Verdi');
        $elena->forceFill(['email' => 'elena@example.test'])->saveQuietly();
        $this->actingAs($this->anna)->post(route('gift-meetings.store'), $this->data())->assertSessionHas('success');
        $intro = MemberIntroduction::query()->sole();
        $invite = GiftInvite::query()->sole();
        $this->assertSame([$intro->id, null], [(int) $invite->introduction_id, $invite->guest_email]);
        Notification::assertSentTo([$elena, $this->bruno], KMatchIntroductionNotification::class);
        Notification::assertSentOnDemandTimes(GiftGuestNotification::class, 0);

        // Chi invita non lo scopre finché non accettano entrambi
        $this->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_waiting'));
        $this->get(route('kmatch.introductions'))->assertViewHas('done', fn ($done) => $done->isEmpty());
        $this->actingAs($elena)->post(route('kmatch.presentations.answer', $intro), ['action' => 'accept']);
        $this->actingAs($this->bruno)->post(route('kmatch.presentations.answer', $intro), ['action' => 'accept']);
        $this->assertSame('accepted', $intro->fresh()->status);
        $this->actingAs($this->anna)->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_presented'));
        $this->get(route('kmatch.introductions'))->assertViewHas('done', fn ($done) => $done->count() === 1);
    }

    public function test_a_declined_hidden_introduction_is_not_told_to_the_inviter(): void
    {
        $elena = $this->member('Elena Verdi');
        $elena->forceFill(['email' => 'elena@example.test'])->saveQuietly();
        $this->actingAs($this->anna)->post(route('gift-meetings.store'), $this->data());
        $this->actingAs($elena)->post(route('kmatch.presentations.answer', MemberIntroduction::query()->sole()), ['action' => 'decline']);
        Notification::assertNothingSentTo($this->anna);
        $this->actingAs($this->anna)->get(route('kmatch.introductions'))->assertViewHas('done', fn ($done) => $done->isEmpty());
        $this->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_waiting'));
    }

    public function test_the_page_is_closed_when_the_feature_is_off_and_old_requests_stay_harmless(): void
    {
        $invite = $this->invited();
        $old = GiftInvite::query()->create(['user_id' => $this->anna->id, 'member_id' => $this->bruno->id, 'guest_name' => 'Vera', 'guest_job' => 'grafica',
            'reason' => 'Vecchia versione', 'token' => str_repeat('a', 24), 'status' => 'pending']);
        $this->actingAs($this->bruno)->get(route('gift-meetings.index'))->assertDontSee('Vecchia versione');
        $this->actingAs($this->anna)->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_old'));
        auth()->logout();
        $this->get(route('gift-guest.show', $old->token))->assertSee(__('gift_guest.closed_title'));
        $this->get(route('register', ['ref' => $this->anna->ensureReferralCode(), 'regalo' => $old->token]))->assertOk()->assertSee('Anna Conti');

        $this->flag('gift_meeting', false);
        $this->get(route('gift-guest.show', $invite->token))->assertSee(__('gift_guest.closed_title'));
        $this->actingAs($this->anna)->get(route('gift-meetings.index'))->assertNotFound();
    }

    public function test_admin_numbers_and_english_texts(): void
    {
        $this->booked();
        $this->assertSame([1, 0, 1, 0, 0], array_values(GiftGuests::numbers()));
        $admin = $this->member('Super Admin');
        $admin->assignRole(Role::findOrCreate('super-admin', 'web'));
        $this->actingAs($admin)->get('/admin/cosa-funziona')->assertOk()->assertSee('Incontri fissati');
        foreach (['gift_guest', 'gift_meeting', 'next_move'] as $file) {
            $this->assertSame(array_keys(require lang_path("it/{$file}.php")), array_keys(require lang_path("en/{$file}.php")));
        }
    }
}
