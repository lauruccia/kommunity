<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Enums\ReferralStatus;
use App\Filament\Resources\KMatchFavors\Pages\ListKMatchFavors;
use App\Models\Event;
use App\Models\FeatureFlag;
use App\Models\GiftInvite;
use App\Models\KMatchFavor;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\MemberMatchSuggestion;
use App\Models\OneToOneRequest;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\GiftMeetingNotification;
use App\Notifications\KMatchIntroductionNotification;
use App\Notifications\KMatchNextDateNotification;
use App\Services\KMatch\GiftMeetings;
use App\Services\KMatch\MatchRhythm;
use App\Services\KMatch\ReturnFavor;
use App\Services\MonthlyMeeting;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Ricambia il favore, Regala un incontro, Il tuo prossimo match, incontro online del mese. */
class FavorsGiftsAndRhythmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->flag('ai_matching');
        $this->flag('kmatch_present');
    }

    private function flag(string $key, bool $on = true, ?array $settings = null): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'is_enabled' => $on] + ($settings === null ? [] : ['settings' => $settings]));
        Cache::flush();
    }

    private function member(string $name, array $profile = []): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->memberProfile->forceFill($profile + ['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'match_enabled' => true, 'status' => MemberProfileStatus::Active, 'phone' => '333 1234567'])->saveQuietly();

        return $user->fresh();
    }

    /** Si conoscono: un 1:1 concluso. */
    private function met(User $a, User $b): void
    {
        OneToOneRequest::query()->create(['requester_id' => $a->id, 'recipient_id' => $b->id, 'goal' => 'Conoscerci', 'meeting_mode' => 'online',
            'status' => OneToOneStatus::Completed, 'requested_at' => now()->subDays(40)]);
        app()->forgetInstance(\App\Services\KMatch\MemberNetwork::class);
    }

    private function referral(User $from, User $to, ReferralStatus $status = ReferralStatus::Confirmed): Referral
    {
        return Referral::query()->create(['sender_id' => $from->id, 'recipient_id' => $to->id, 'title' => 'Impianto elettrico', 'status' => $status]);
    }

    private function proposed(User $a, User $b, $at): void
    {
        foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
            MemberMatch::query()->create(['user_id' => $x->id, 'matched_user_id' => $y->id, 'pair_key' => MemberMatch::pairKey($a->id, $b->id), 'score' => 70,
                'source' => 'auto', 'status' => MemberMatch::STATUS_PROPOSED, 'expires_at' => now()->addDays(20)])->forceFill(['created_at' => $at])->save();
        }
    }

    public function test_everything_is_hidden_while_the_flags_are_off(): void
    {
        [$a, $b] = [$this->member('Anna Conti'), $this->member('Bruno Leggi')];
        $this->referral($b, $a);
        $this->met($a, $b);
        $this->proposed($a, $b, now()->subDay());

        $this->actingAs($a);
        foreach (['kmatch.favors', 'kmatch.rhythm', 'gift-meetings.index'] as $route) {
            $this->get(route($route))->assertNotFound();
        }
        $this->post(route('kmatch.favors.store', $b), ['action' => 'skip'])->assertNotFound();
        $this->post(route('kmatch.rhythm.update'), ['action' => 'more'])->assertNotFound();
        $this->post(route('gift-meetings.store'), [])->assertNotFound();
        $this->get(route('kmatch.index'))->assertOk()->assertDontSee(__('kmatch_favor.title'))->assertDontSee(__('gift_meeting.title'));
        $this->assertSame(0, app(MatchRhythm::class)->notifyNext());
        $this->artisan('kommunity:monthly-meeting')->assertSuccessful();
        $this->assertSame(0, Event::query()->count());
    }

    public function test_a_confirmed_referral_is_returned_with_an_introduction(): void
    {
        $this->flag('kmatch_favors');
        $this->flag('dashboard_next_move');
        [$a, $b, $c] = [$this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri')];
        $this->met($a, $c);
        $open = $this->referral($b, $a, ReferralStatus::InProgress);
        $this->actingAs($a)->get(route('kmatch.favors'))->assertOk()->assertSee(__('kmatch_favor.empty'));

        $open->update(['status' => ReferralStatus::Confirmed]);
        $this->get(route('kmatch.favors'))->assertOk()->assertSee('Bruno Leggi')->assertSee('Carla Neri')->assertSee('Impianto elettrico');
        $this->get(route('dashboard'))->assertOk()->assertSee(__('next_move.favor_referral_title', ['name' => 'Bruno Leggi']));

        $this->post(route('kmatch.favors.store', $b), ['action' => 'present', 'note' => 'Lavorate con gli stessi clienti'])->assertSessionHasErrorsIn('favor' . $b->id, 'person_id');
        $this->post(route('kmatch.favors.store', $b), ['action' => 'present', 'person_id' => $c->id, 'note' => 'Lavorate con gli stessi clienti'])
            ->assertRedirect(route('kmatch.favors'))->assertSessionHas('success');

        $intro = MemberIntroduction::query()->sole();
        $this->assertSame([$b->id, $c->id, $a->id, 'offered'], [$intro->requester_id, $intro->target_id, $intro->introducer_id, $intro->status]);
        Notification::assertSentTo([$b, $c], KMatchIntroductionNotification::class);
        $this->get(route('kmatch.favors'))->assertSee(__('kmatch_favor.empty'));

        // Un favore nuovo riapre la proposta
        $this->travel(5)->days();
        $this->referral($b, $a);
        $this->get(route('kmatch.favors'))->assertSee('Bruno Leggi');
    }

    public function test_an_introduction_counts_only_when_it_worked_and_does_not_bounce_back(): void
    {
        $this->flag('kmatch_favors');
        [$a, $b, $c] = [$this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri')];
        $intro = MemberIntroduction::query()->create(['requester_id' => $a->id, 'target_id' => $c->id, 'introducer_id' => $b->id, 'status' => MemberIntroduction::ACCEPTED, 'origin' => 'offer']);
        $favors = app(ReturnFavor::class);
        $this->assertCount(0, $favors->owed($a->id));

        $intro->forceFill(['met_at' => now()])->save();
        $this->assertSame([$b->id], $favors->owed($a->id)->pluck('user.id')->all());
        $this->assertCount(0, $favors->owed($b->id));

        // Anna ricambia con una referenza: Bruno aveva cominciato, quindi sono pari e il giro finisce
        $this->referral($a, $b);
        $this->assertCount(0, $favors->owed($b->id));

        // Chi ha spento K-Match non viene proposto
        $b->memberProfile->forceFill(['match_enabled' => false])->saveQuietly();
        $this->assertCount(0, $favors->owed($a->id));
    }

    public function test_the_team_gets_the_request_when_nobody_fits(): void
    {
        $this->flag('kmatch_favors');
        [$a, $b] = [$this->member('Anna Conti'), $this->member('Bruno Leggi')];
        $this->referral($b, $a);
        $this->actingAs($a)->get(route('kmatch.favors'))->assertSee(__('kmatch_favor.nobody', ['name' => 'Bruno']));
        $this->post(route('kmatch.favors.store', $b), ['action' => 'team', 'request' => 'Un contatto negli hotel'])->assertSessionHas('success');
        $this->post(route('kmatch.favors.store', $b), ['action' => 'skip'])->assertSessionHas('error');
        $row = KMatchFavor::query()->sole();
        $this->assertSame(['team', 'Un contatto negli hotel'], [$row->outcome, $row->note]);

        Role::findOrCreate('super-admin', 'web');
        $admin = $this->member('Admin Prova');
        $admin->assignRole('super-admin');
        $this->get('/admin/favors')->assertForbidden();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)->test(ListKMatchFavors::class)->assertCanSeeTableRecords([$row])
            ->callTableAction('handled', $row)->assertCanNotSeeTableRecords([$row->fresh()]);
    }

    public function test_the_member_is_named_only_after_saying_yes(): void
    {
        $this->flag('gift_meeting');
        $this->flag('dashboard_next_move');
        [$a, $b, $c] = [$this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri')];
        $this->met($a, $b);
        $data = ['member_id' => $b->id, 'guest_name' => 'Elena', 'guest_job' => 'arredatrice', 'reason' => 'Lavorano tutti e due con gli hotel'];

        $this->actingAs($a)->get(route('gift-meetings.index'))->assertOk()->assertSee('Bruno Leggi')->assertDontSee('Carla Neri');
        $this->post(route('gift-meetings.store'), ['member_id' => $c->id] + $data)->assertSessionHasErrors('member_id');
        $this->post(route('gift-meetings.store'), ['reason' => 'Chiamala al 333 123 4567 domani'] + $data)->assertSessionHasErrors('reason');
        $this->post(route('gift-meetings.store'), $data)->assertSessionHas('success');
        $invite = GiftInvite::query()->sole();
        Notification::assertSentTo($b, GiftMeetingNotification::class, fn ($n) => $n->kind === 'asked');

        $gifts = app(GiftMeetings::class);
        $this->assertStringNotContainsString('Bruno', $gifts->message($invite));
        $this->post(route('gift-meetings.answer', $invite), ['action' => 'accept'])->assertForbidden();

        $this->actingAs($b)->get(route('dashboard'))->assertSee(__('next_move.gift_ask_title', ['name' => 'Anna Conti']));
        $this->get(route('gift-meetings.index'))->assertSee('arredatrice');
        $this->post(route('gift-meetings.answer', $invite), ['action' => 'accept'])->assertSessionHas('success');
        Notification::assertSentTo($a, GiftMeetingNotification::class, fn ($n) => $n->kind === 'accepted');

        $message = $gifts->message($invite->fresh());
        $this->assertStringContainsString('Bruno Leggi', $message);
        $this->assertStringContainsString('ref=' . $a->ensureReferralCode(), $message);
        $this->assertStringNotContainsString('333', $message);
        $this->actingAs($a)->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_named'))->assertSee('https://wa.me/?text=', false);
    }

    public function test_a_no_is_never_revealed_and_expires_without_a_name(): void
    {
        $this->flag('gift_meeting');
        [$a, $b] = [$this->member('Anna Conti'), $this->member('Bruno Leggi')];
        $this->met($a, $b);
        $gifts = app(GiftMeetings::class);
        $invite = $gifts->ask($a, $b->id, 'Elena', 'arredatrice', 'Lavorano con gli hotel');
        $this->actingAs($b)->post(route('gift-meetings.answer', $invite), ['action' => 'decline'])->assertSessionHas('success');
        $this->assertSame('waiting', $invite->fresh()->stateForInviter());
        Notification::assertNothingSentTo($a);
        $this->actingAs($a)->get(route('gift-meetings.index'))->assertSee(__('gift_meeting.state_waiting'));

        $this->travel(15)->days();
        $this->assertSame('nameless', $invite->fresh()->stateForInviter());
        $this->assertStringNotContainsString('Bruno', $gifts->message($invite->fresh()));

        $this->travel(80)->days();
        $this->artisan('kommunity:kmatch-maintenance')->assertSuccessful();
        $this->assertSame(0, GiftInvite::query()->count());
    }

    public function test_the_guest_joins_and_can_be_introduced_once_the_profile_is_ready(): void
    {
        $this->flag('gift_meeting');
        [$a, $b] = [$this->member('Anna Conti'), $this->member('Bruno Leggi')];
        $this->met($a, $b);
        Role::findOrCreate('membro', 'web');
        $gifts = app(GiftMeetings::class);
        $invite = $gifts->ask($a, $b->id, 'Elena', 'arredatrice', 'Lavorano con gli hotel');
        $gifts->answer($invite, true);

        $this->get($gifts->link($invite->fresh()))->assertOk()->assertSee('Anna Conti')->assertDontSee('Bruno Leggi');
        $this->post(route('register'), ['name' => 'Elena Verdi', 'email' => 'elena@example.test', 'phone' => '333 7654321', 'password' => 'Password-123!',
            'password_confirmation' => 'Password-123!', 'invited_by_name' => 'Anna Conti', 'referral_code' => $a->fresh()->referral_code, 'statute_accepted' => 1])->assertSessionHasNoErrors();
        $guest = User::query()->where('email', 'elena@example.test')->sole();
        $this->assertSame($guest->id, $invite->fresh()->guest_user_id);
        Notification::assertSentTo($a, GiftMeetingNotification::class, fn ($n) => $n->kind === 'joined');

        $this->actingAs($a);
        $this->assertNull($gifts->readyToPresent($a->id), 'Profilo ancora vuoto');
        $guest->memberProfile->forceFill(['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true, 'match_enabled' => true])->saveQuietly();
        app()->forgetInstance(\App\Services\KMatch\MemberNetwork::class);
        $this->assertSame($invite->id, app(GiftMeetings::class)->readyToPresent($a->id)?->id);
        $this->get(route('kmatch.introductions', ['prima' => $guest->id, 'seconda' => $b->id]))->assertOk()
            ->assertSeeInOrder(['value="' . $guest->id . '" selected', 'value="' . $b->id . '" selected'], false);
    }

    public function test_registration_ignores_a_wrong_gift_code(): void
    {
        $this->flag('gift_meeting');
        $a = $this->member('Anna Conti');
        Role::findOrCreate('membro', 'web');
        $this->get(route('register', ['ref' => $a->ensureReferralCode(), 'regalo' => 'inventato']))->assertOk();
        $this->post(route('register'), ['name' => 'Elena Verdi', 'email' => 'elena@example.test', 'phone' => '333 7654321', 'password' => 'Password-123!',
            'password_confirmation' => 'Password-123!', 'invited_by_name' => 'Anna Conti', 'referral_code' => $a->referral_code, 'statute_accepted' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'elena@example.test', 'invited_by_user_id' => $a->id]);
    }

    public function test_the_next_date_follows_the_chosen_frequency_and_is_not_repeated(): void
    {
        $this->flag('kmatch_next_date', true, ['giorni_tra_email' => '28']);
        $this->travelTo('2027-01-12 09:00'); // martedì
        [$a, $b] = [$this->member('Anna Conti', ['match_frequency' => 'weekly']), $this->member('Bruno Leggi', ['match_frequency' => 'monthly'])];
        $this->proposed($a, $b, now()->subDay()->setTime(8, 0));

        $this->assertSame(2, app(MatchRhythm::class)->notifyNext());
        Notification::assertSentTo($a, KMatchNextDateNotification::class, fn ($n) => $n->from->format('Y-m-d') === '2027-01-18');
        Notification::assertSentTo($b, KMatchNextDateNotification::class, fn ($n) => $n->from->format('Y-m-d') === '2027-02-08');
        $this->assertSame(0, app(MatchRhythm::class)->notifyNext());

        $html = (string) (new KMatchNextDateNotification(now()->addWeek()))->toMail($a)->render();
        $this->assertStringContainsString('scelta=di-piu', $html);
        $this->assertStringContainsString('scelta=pausa', $html);
        $this->assertStringContainsString(__('kmatch_rhythm.pause'), $html);
    }

    public function test_no_next_date_when_it_would_not_be_true(): void
    {
        $this->flag('kmatch_next_date');
        $this->travelTo('2027-01-12 09:00');
        [$paused, $waiting, $full, $old] = [$this->member('Uno', ['match_paused_until' => '2027-02-01']), $this->member('Due'), $this->member('Tre'), $this->member('Quattro')];
        $others = collect(range(1, 5))->map(fn ($i) => $this->member('Altro ' . $i, ['match_enabled' => false]));
        $at = now()->subDay();
        $this->proposed($paused, $others[0], $at);
        $this->proposed($waiting, $others[0], $at);
        MemberMatchSuggestion::query()->create(['user_a_id' => $waiting->id, 'user_b_id' => $others[1]->id, 'pair_key' => 'x', 'score' => 60, 'result' => [], 'source' => 'auto', 'status' => 'pending']);
        foreach ([0, 1, 2] as $i) {
            $this->proposed($full, $others[$i], $at);
        }
        $this->proposed($old, $others[0], now()->subDays(10));

        $this->assertSame(0, app(MatchRhythm::class)->notifyNext());
        Notification::assertNothingSent();
    }

    public function test_more_and_pause_need_a_confirmation(): void
    {
        $this->flag('kmatch_next_date');
        $a = $this->member('Anna Conti', ['match_frequency' => 'monthly']);
        $this->actingAs($a)->get(route('kmatch.rhythm', ['scelta' => 'di-piu']))->assertOk()->assertSee(__('kmatch_rhythm.biweekly'));
        $this->assertSame('monthly', $a->memberProfile->fresh()->match_frequency);

        $seen = [];
        foreach (range(1, 4) as $_) {
            $this->post(route('kmatch.rhythm.update'), ['action' => 'more'])->assertSessionHas('success');
            $p = $a->memberProfile->fresh();
            $seen[] = $p->match_frequency . $p->match_per_week;
        }
        $this->assertSame(['biweekly1', 'weekly1', 'weekly2', 'weekly3'], $seen);
        $this->post(route('kmatch.rhythm.update'), ['action' => 'more'])->assertSessionHas('error');
        $this->get(route('kmatch.rhythm'))->assertOk()->assertSee(__('kmatch_rhythm.at_max'));

        $this->post(route('kmatch.rhythm.update'), ['action' => 'pause', 'weeks' => 3])->assertSessionHasErrors('weeks');
        $this->post(route('kmatch.rhythm.update'), ['action' => 'pause', 'weeks' => 2])->assertSessionHas('success');
        $this->assertSame(today()->addWeeks(2)->toDateString(), $a->memberProfile->fresh()->match_paused_until->toDateString());
        $this->get(route('kmatch.rhythm', ['scelta' => 'pausa']))->assertSee(__('kmatch_network.pause_resume'));
        $this->post(route('kmatch.rhythm.update'), ['action' => 'resume']);
        $this->assertNull($a->memberProfile->fresh()->match_paused_until);
    }

    public function test_the_monthly_meeting_is_created_once_for_everybody(): void
    {
        $this->flag('dashboard_next_move');
        $this->flag('monthly_meeting', true, ['settimana' => '2', 'giorno' => '3', 'ora' => '18:30', 'durata' => '60', 'link' => 'https://zoom.example.test/j/1', 'giorni_prima' => '14']);
        $this->travelTo('2026-12-28 07:30');
        $this->assertNull(app(MonthlyMeeting::class)->ensure(), 'Mancano più di due settimane');

        $this->travelTo('2027-01-08 07:30');
        $this->artisan('kommunity:monthly-meeting')->assertSuccessful();
        $this->artisan('kommunity:monthly-meeting')->assertSuccessful();
        $event = Event::query()->sole();
        $this->assertSame(['2027-01-13 18:30', '2027-01-13 19:30', 'all', true, 'https://zoom.example.test/j/1'],
            [$event->starts_at->format('Y-m-d H:i'), $event->ends_at->format('Y-m-d H:i'), $event->audience_type, $event->is_published, $event->meeting_url]);
        $this->assertStringContainsString('gennaio', $event->title);

        $a = $this->member('Anna Conti');
        $this->actingAs($a)->get(route('events.show', $event))->assertOk()->assertSee($event->title);
        $this->assertSame($event->id, app(MonthlyMeeting::class)->toAnswer($a)?->id);
        $event->registrations()->create(['user_id' => $a->id, 'status' => 'attending', 'registered_at' => now()]);
        $this->assertNull(app(MonthlyMeeting::class)->toAnswer($a));

        // Annullato o spostato: non viene rifatto. Il mese dopo sì.
        $event->update(['status' => 'cancelled']);
        $this->assertNull(app(MonthlyMeeting::class)->ensure());
        $this->travelTo('2027-02-01 07:30');
        $this->assertSame('2027-02-10', app(MonthlyMeeting::class)->ensure()?->starts_at->format('Y-m-d'));
    }

    public function test_the_monthly_meeting_understands_last_week_sunday_and_reserved_use(): void
    {
        $this->travelTo('2027-01-25 07:30');
        $this->flag('monthly_meeting', true, ['settimana' => 'ultima', 'giorno' => '7', 'ora' => 'sera', 'link' => 'non un link', 'pubblico' => 'admin']);
        $event = app(MonthlyMeeting::class)->ensure();
        $this->assertSame('2027-01-31 18:30', $event->starts_at->format('Y-m-d H:i'));
        $this->assertStringStartsWith('https://', $event->meeting_url);
        $this->assertFalse($event->is_published);
    }

    public function test_texts_exist_in_both_languages(): void
    {
        foreach (['kmatch_favor', 'gift_meeting', 'kmatch_rhythm', 'monthly_meeting', 'next_move'] as $file) {
            $this->assertSame(array_keys(require lang_path("it/{$file}.php")), array_keys(require lang_path("en/{$file}.php")), $file);
        }
    }
}
