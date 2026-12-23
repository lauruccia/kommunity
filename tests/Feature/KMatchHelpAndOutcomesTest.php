<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Filament\Resources\MemberMatches\Pages\ListMemberMatches;
use App\Filament\Resources\MissingNeeds\Pages\ListMissingNeeds;
use App\Models\Event;
use App\Models\EventAcquaintance;
use App\Models\FeatureFlag;
use App\Models\KMatchHelpReply;
use App\Models\KMatchHelpRequest;
use App\Models\KMatchMissingNeed;
use App\Models\MemberIntroduction;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\EventAcquaintanceNotification;
use App\Notifications\KMatchHelpNotification;
use App\Notifications\KMatchIntroductionNotification;
use App\Notifications\WeeklyDigestNotification;
use App\Services\KMatch\IntroductionOutcomes;
use App\Services\KMatch\KMatchReliability;
use App\Services\KMatch\MemberNetwork;
use App\Services\PlanetDigest;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Chi manca, seguito delle presentazioni, rete cresciuta, richieste di aiuto, conosciuti a un evento. */
class KMatchHelpAndOutcomesTest extends TestCase
{
    use RefreshDatabase;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->flag('ai_matching', ['min_score' => '10']);
    }

    private function flag(string $key, array $settings = []): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'is_enabled' => true, 'settings' => $settings ?: null]);
        Cache::flush();
    }

    private function member(string $name, string $profession = 'Designer', array $extra = []): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $id = $this->ids[$profession] ??= DB::table('professions')->insertGetId(['name' => $profession, 'slug' => Str::slug($profession), 'created_at' => now(), 'updated_at' => now()]);
        $user->memberProfile->forceFill($extra + ['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => MemberProfileStatus::Active, 'profession_id' => $id, 'phone' => '333 1234567'])->saveQuietly();
        $user->memberProfile->professions()->sync([$id]);

        return $user->fresh();
    }

    private function met(User $a, User $b): OneToOneRequest
    {
        return OneToOneRequest::query()->create(['requester_id' => $a->id, 'recipient_id' => $b->id, 'goal' => 'x', 'meeting_mode' => 'online',
            'status' => OneToOneStatus::Completed, 'requested_at' => now()->subDay(),
            'requester_completed_at' => now(), 'recipient_completed_at' => now(), 'completed_at' => now()]);
    }

    private function introduced(User $a, User $b, User $by, array $extra = []): MemberIntroduction
    {
        return MemberIntroduction::query()->create($extra + ['requester_id' => $a->id, 'target_id' => $b->id, 'introducer_id' => $by->id,
            'status' => MemberIntroduction::ACCEPTED, 'responded_at' => now()->subHour()]);
    }

    private function event(array $people, array $extra = []): Event
    {
        $event = Event::query()->create($extra + ['title' => 'Aperitivo di rete', 'slug' => 'aperitivo-' . Str::random(6), 'type' => 'online', 'organizer_id' => $people[0]->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHours(2), 'status' => 'published', 'is_published' => true, 'audience_type' => 'all']);
        foreach ($people as $u) {
            $event->registrations()->create(['user_id' => $u->id, 'status' => 'attending', 'registered_at' => now()->subDays(2)]);
        }

        return $event;
    }

    private function search(User $user, string $need, string $mode = 'solve', string $zone = 'all')
    {
        return $this->actingAs($user)->followingRedirects()->post(route('kmatch.need.search'), compact('need', 'mode', 'zone'))->assertOk();
    }

    public function test_everything_is_hidden_while_the_flags_are_off(): void
    {
        $this->flag('kmatch_need');
        [$a, $b] = [$this->member('Anna Conti'), $this->member('Bruno Leggi', 'Avvocato')];
        $event = $this->event([$a, $b]);
        $oto = $this->met($a, $b);
        $this->met($b, $this->member('Carla Neri'));

        $this->search($a, 'un astronauta')->assertDontSee(__('kmatch_network.missing_title'));
        $this->assertSame(0, KMatchMissingNeed::query()->count());
        $this->search($a, 'avvocato')->assertSee('Bruno Leggi')->assertDontSee(__('kmatch_help.ask_title'));
        $this->get(route('kmatch.help'))->assertNotFound();
        $this->post(route('kmatch.help.store'), ['consent' => 1])->assertNotFound();
        $this->post(route('kmatch.event-met', $event), ['other_id' => $b->id, 'met' => 1])->assertNotFound();
        $this->get(route('events.show', $event))->assertOk()->assertDontSee(__('kmatch_events.title'));
        $this->get(route('one-to-ones.show', $oto))->assertOk()->assertDontSee(__('kmatch_network.grown_title'));
        $this->get(route('kmatch.index'))->assertOk()->assertDontSee(__('kmatch_help.title'));
        $this->assertSame(0, app(IntroductionOutcomes::class)->track());
    }

    public function test_unanswered_searches_reach_the_team_without_a_name(): void
    {
        $this->flag('kmatch_need');
        $this->flag('kmatch_missing');
        [$a, $b] = [$this->member('Anna Conti'), $this->member('Bruno Leggi', 'Avvocato')];

        $this->search($a, 'un astronauta')->assertSee(__('kmatch_network.missing_title'))->assertSee(route('my.invites'));
        $this->get(route('kmatch.need'))->assertOk();
        $this->assertSame(1, KMatchMissingNeed::query()->sole()->times, 'Ricaricare la pagina non conta');

        KMatchMissingNeed::query()->update(['handled_at' => now()]);
        $this->search($b, 'Un  Astronauta');
        $row = KMatchMissingNeed::query()->sole();
        $this->assertSame([2, null], [$row->times, $row->handled_at]);
        $this->assertStringNotContainsString('Anna', json_encode($row->getAttributes()));

        $this->search($b, 'astronauta, scrivere a mario@example.test o 333 123 4567');
        $this->assertSame('astronauta, scrivere a … o …', KMatchMissingNeed::query()->latest('id')->first()->need);

        // Chi trova qualcuno non finisce nell'elenco
        $this->search($a, 'avvocato');
        $this->assertSame(2, KMatchMissingNeed::query()->count());
    }

    public function test_team_sees_missing_needs_and_introduction_numbers(): void
    {
        $this->flag('kmatch_missing');
        Role::findOrCreate('super-admin', 'web');
        $admin = $this->member('Admin Prova');
        $admin->assignRole('super-admin');
        $need = KMatchMissingNeed::query()->create(['need_key' => 'x', 'need' => 'un astronauta', 'mode' => 'solve', 'last_searched_at' => now()]);
        [$a, $b, $c] = [$this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri')];
        $this->introduced($a, $b, $c);
        $this->introduced($a, $c, $b, ['status' => MemberIntroduction::DECLINED]);
        $this->met($a, $b);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)->test(ListMissingNeeds::class)->assertCanSeeTableRecords([$need])
            ->callTableAction('handled', $need)->assertCanNotSeeTableRecords([$need->fresh()]);
        Livewire::actingAs($admin)->test(ListMemberMatches::class)->assertOk();
        $this->assertSame(['proposed' => 2, 'accepted' => 1, 'met' => 1, 'referral' => 0], app(IntroductionOutcomes::class)->count());
        $this->actingAs($a)->get('/admin/missing-needs')->assertForbidden();
    }

    public function test_introducer_learns_only_that_they_met_and_a_referral_was_made(): void
    {
        $this->flag('kmatch_intro_outcome');
        [$me, $a, $b] = [$this->member('Marco Ponte'), $this->member('Anna Conti'), $this->member('Bruno Leggi')];

        // Un incontro precedente alla presentazione non conta
        $old = $this->met($a, $b);
        $old->forceFill(['created_at' => now()->subMonth()])->saveQuietly();
        $intro = $this->introduced($a, $b, $me);
        $outcomes = app(IntroductionOutcomes::class);
        $this->assertSame(0, $outcomes->track());

        $this->actingAs($me)->get(route('kmatch.introductions'))->assertOk()->assertDontSee(__('kmatch_intro.outcome_met'));
        $before = (new KMatchReliability())->forUser($me->id)['score'];
        $this->met($a, $b);
        $this->artisan('kommunity:kmatch-maintenance')->assertSuccessful();
        $this->assertSame(0, $outcomes->track(), 'Un solo avviso');
        Notification::assertSentToTimes($me, KMatchIntroductionNotification::class, 1);
        Notification::assertSentTo($me, KMatchIntroductionNotification::class, fn ($n) => $n->kind === 'met');
        $this->assertSame($before + 5, (new KMatchReliability())->forUser($me->id)['score']);

        DB::table('referrals')->insert(['sender_id' => $b->id, 'recipient_id' => $a->id, 'title' => 'x', 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(1, $outcomes->track());
        Notification::assertSentTo($me, KMatchIntroductionNotification::class, fn ($n) => $n->kind === 'referral');
        $this->get(route('kmatch.introductions'))->assertSee(__('kmatch_intro.outcome_met'))->assertSee(__('kmatch_intro.outcome_referral'));
        $this->get(route('kmatch.guide'))->assertOk()->assertSee(trans_choice('kmatch_guide.rel_intros', 1, ['n' => 1]));

        // Gli altri due non vengono avvisati, e i testi ci sono in entrambe le lingue
        Notification::assertNothingSentTo($a);
        foreach (['it', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (['met', 'referral'] as $kind) {
                $this->assertStringNotContainsString('kmatch_intro.', (string) (new KMatchIntroductionNotification($intro, $kind))->toMail($me)->render());
            }
        }
    }

    public function test_old_outcomes_are_recorded_without_notifying(): void
    {
        $this->flag('kmatch_intro_outcome');
        [$me, $a, $b] = [$this->member('Marco Ponte'), $this->member('Anna Conti'), $this->member('Bruno Leggi')];
        $intro = $this->introduced($a, $b, $me, ['responded_at' => now()->subMonths(3)]);
        $this->met($a, $b)->forceFill(['created_at' => now()->subMonths(2), 'completed_at' => now()->subMonths(2)])->saveQuietly();

        $this->assertSame(0, app(IntroductionOutcomes::class)->track());
        $this->assertNotNull($intro->fresh()->met_at);
        Notification::assertNothingSent();
    }

    public function test_network_growth_after_a_meeting_and_in_the_weekly_digest(): void
    {
        $this->flag('kmatch_network_growth');
        [$me, $carla, $dario] = [$this->member('Marco Ponte'), $this->member('Carla Neri'), $this->member('Dario Blu', 'Avvocato')];
        $this->introduced($carla, $dario, $this->member('Elena Viola'));
        $oto = $this->met($me, $carla);

        // Elena e Dario sono conosciuti da Carla (presentazione): Marco può chiedere entrambi
        $this->actingAs($me)->get(route('one-to-ones.show', $oto))->assertOk()
            ->assertSee(__('kmatch_network.grown_title'))->assertSee('Dario Blu')->assertSee('2 persone nuove');
        $this->post(route('kmatch.introductions.store'), ['target_id' => $dario->id, 'introducer_id' => $carla->id, 'message' => 'Ciao'])->assertSessionHas('success');
        $this->get(route('one-to-ones.show', $oto))->assertSee('una persona nuova')->assertDontSee('Dario Blu');

        $digest = app(PlanetDigest::class);
        $data = $digest->forUser($me);
        $this->assertFalse($digest->isEmpty($data));
        $this->assertSame(['Carla Neri', 1], [$data['network'][0]->name, $data['network'][0]->count]);
        $html = (string) (new WeeklyDigestNotification(\App\Console\Commands\SendWeeklyDigest::serialize($data, 'it')))->toMail($me)->render();
        $this->assertStringContainsString('#rete', $html);

        // Chi non vuole fare da ponte non viene proposto
        $carla->memberProfile->forceFill(['match_bridge' => false])->saveQuietly();
        $this->app->forgetInstance(\App\Services\KMatch\KMatchService::class);
        $this->get(route('one-to-ones.show', $oto))->assertDontSee(__('kmatch_network.grown_title'));
        $this->assertTrue((new PlanetDigest())->networkGrowth($me, now()->subWeek())->isEmpty());
    }

    public function test_help_is_asked_only_with_consent_and_a_no_stays_private(): void
    {
        $this->flag('kmatch_need');
        $this->flag('kmatch_help');
        $me = $this->member('Marco Ponte');
        $lawyers = collect(range(1, 6))->map(fn (int $i) => $this->member("Avvocato Numero{$i}", 'Avvocato'));
        $outsider = $this->member('Carla Neri');

        $this->search($me, 'avvocato')->assertSee(__('kmatch_help.ask_title'))->assertSee('5 persone');
        $this->post(route('kmatch.help.store'))->assertSessionHasErrors('consent');
        $this->assertSame(0, KMatchHelpRequest::query()->count());
        Notification::assertNothingSent();

        $this->post(route('kmatch.help.store'), ['consent' => 1])->assertRedirect(route('kmatch.help'));
        $this->post(route('kmatch.help.store'), ['consent' => 1]);
        $this->assertSame(1, KMatchHelpRequest::query()->count());
        $replies = KMatchHelpReply::query()->with('user')->get();
        $this->assertCount(5, $replies);
        Notification::assertNotSentTo($outsider, KMatchHelpNotification::class);
        [$yes, $no] = [$replies[0], $replies[1]];

        $this->actingAs($no->user)->get(route('kmatch.index'))->assertSee(__('kmatch_help.title'));
        $this->get(route('kmatch.help'))->assertSee('Marco Ponte')->assertSee('avvocato');
        $this->post(route('kmatch.help.answer', $yes), ['action' => 'offer'])->assertForbidden();
        $this->post(route('kmatch.help.answer', $no), ['action' => 'pass', 'note' => 'nota segreta'])->assertSessionHas('success');
        $this->assertNull($no->fresh()->note);
        Notification::assertNothingSentTo($me);

        $this->actingAs($yes->user)->post(route('kmatch.help.answer', $yes), ['action' => 'offer', 'note' => 'Sentiamoci domani']);
        $this->post(route('kmatch.help.answer', $yes), ['action' => 'pass'])->assertSessionHas('error');
        Notification::assertSentTo($me, KMatchHelpNotification::class, fn ($n) => $n->kind === 'offered');
        $this->actingAs($me)->get(route('kmatch.help'))->assertSee($yes->user->name)->assertSee('Sentiamoci domani')->assertDontSee($no->user->name);

        // Chiusa: chi non ha risposto non la vede più
        $request = KMatchHelpRequest::query()->sole();
        $this->actingAs($outsider)->post(route('kmatch.help.close', $request))->assertForbidden();
        $this->actingAs($me)->post(route('kmatch.help.close', $request))->assertSessionHas('success');
        $this->actingAs($replies[2]->user)->get(route('kmatch.help'))->assertDontSee('Marco Ponte');
        $this->post(route('kmatch.help.answer', $replies[2]), ['action' => 'offer'])->assertSessionHas('error');

        foreach (['it', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach ([['asked', null], ['offered', $yes->fresh()]] as [$kind, $reply]) {
                $this->assertStringNotContainsString('kmatch_help.', (string) (new KMatchHelpNotification($request, $kind, $reply))->toMail($me)->render());
            }
        }
    }

    public function test_event_acquaintance_counts_only_when_both_confirm(): void
    {
        $this->flag('kmatch_event_network');
        $this->flag('kmatch_network');
        [$a, $b, $c, $away] = [$this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri'), $this->member('Dario Blu')];
        $event = $this->event([$a, $b, $c]);
        $url = route('kmatch.event-met', $event);

        $this->actingAs($a)->get(route('kmatch.network'))->assertOk()->assertSee(__('kmatch_events.recent_title'));
        $this->get(route('events.show', $event))->assertOk()->assertSee(__('kmatch_events.title'));
        $this->post($url, ['other_id' => $away->id, 'met' => 1])->assertStatus(422);
        $this->post($url, ['other_id' => $b->id, 'met' => 1])->assertSessionHas('success');
        $this->post($url, ['other_id' => $b->id, 'met' => 1]);
        Notification::assertSentToTimes($b, EventAcquaintanceNotification::class, 1);
        $this->assertFalse((new MemberNetwork())->connected($a->id, $b->id));

        $this->actingAs($b)->get(route('events.show', $event))->assertSee('Anna dice che vi siete conosciuti.');
        $this->post($url, ['other_id' => $a->id, 'met' => 1]);
        $this->assertSame('event', (new MemberNetwork())->known($a->id)[$b->id]);
        Notification::assertNothingSentTo($a);

        // "Non ricordo" non si dice a chi aspetta
        $this->actingAs($a)->post($url, ['other_id' => $c->id, 'met' => 1]);
        $this->actingAs($c)->post($url, ['other_id' => $a->id, 'met' => 0]);
        $this->actingAs($a)->get(route('events.show', $event))->assertSee('In attesa che anche Carla confermi.');
        $this->assertFalse((new MemberNetwork())->connected($a->id, $c->id));
        $this->actingAs($away)->get(route('events.show', $event))->assertDontSee(__('kmatch_events.title'));

        // Spegnendo la funzione il legame non conta più
        FeatureFlag::query()->where('key', 'kmatch_event_network')->update(['is_enabled' => false]);
        Cache::flush();
        $this->assertFalse((new MemberNetwork())->connected($a->id, $b->id));
    }

    public function test_event_list_uses_checkin_and_a_time_window(): void
    {
        $this->flag('kmatch_event_network');
        [$a, $b, $c] = [$this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri')];
        $event = $this->event([$a, $b, $c]);
        $event->registrations()->whereIn('user_id', [$a->id, $b->id])->update(['checked_in_at' => now()->subDay()]);
        $this->actingAs($a)->post(route('kmatch.event-met', $event), ['other_id' => $c->id, 'met' => 1])->assertStatus(422);
        $this->post(route('kmatch.event-met', $event), ['other_id' => $b->id, 'met' => 1])->assertSessionHas('success');

        foreach ([['starts_at' => now()->addDay(), 'ends_at' => null], ['starts_at' => now()->subDays(40), 'ends_at' => null], ['status' => 'cancelled']] as $extra) {
            $this->post(route('kmatch.event-met', $this->event([$a, $b], $extra)), ['other_id' => $b->id, 'met' => 1])->assertStatus(422);
        }
        $this->assertSame(1, EventAcquaintance::query()->count());
    }
}
