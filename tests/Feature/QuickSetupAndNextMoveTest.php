<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Models\AvailabilitySlot;
use App\Models\CompanyInterestType;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\EventAcquaintance;
use App\Models\FeatureFlag;
use App\Models\KMatchHelpRequest;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\OneToOneCommitment;
use App\Models\OneToOneReference;
use App\Models\OneToOneRequest;
use App\Models\Profession;
use App\Models\User;
use App\Services\KMatch\QuickSetup;
use App\Services\NextMove;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** "K-Match in un minuto" e "La tua prossima mossa". */
class QuickSetupAndNextMoveTest extends TestCase
{
    use RefreshDatabase;

    private Profession $lawyer;

    private CompanyInterestType $hotel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->lawyer = Profession::query()->create(['name' => 'Avvocato', 'slug' => 'avvocato', 'is_active' => true]);
        $this->hotel = CompanyInterestType::query()->create(['name' => 'Hotel', 'slug' => 'hotel', 'is_active' => true]);
        $this->flag('ai_matching');
    }

    private function flag(string $key, bool $on = true): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'is_enabled' => $on]);
        Cache::flush();
    }

    private function member(string $name, array $profile = []): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->memberProfile->forceFill($profile + ['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => MemberProfileStatus::Active, 'phone' => '333 1234567'])->saveQuietly();

        return $user->fresh();
    }

    private function complete(User $user): User
    {
        $user->memberProfile->professionsOfInterest()->sync([$this->lawyer->id]);
        $user->memberProfile->companyInterestTypes()->sync([$this->hotel->id]);
        AvailabilitySlot::query()->create(['user_id' => $user->id, 'weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '11:00',
            'timezone' => 'Europe/Rome', 'meeting_mode' => 'online', 'is_active' => true]);

        return $user;
    }

    private function answers(array $extra = []): array
    {
        return $extra + ['professions' => [$this->lawyer->id], 'clients' => [$this->hotel->id], 'days' => ['2', '4'], 'hours' => ['09:00', '18:00'], 'meeting_mode' => 'online'];
    }

    private function oneToOne(User $from, User $to, array $extra = []): OneToOneRequest
    {
        return OneToOneRequest::query()->create($extra + ['requester_id' => $from->id, 'recipient_id' => $to->id, 'goal' => 'Conoscerci',
            'meeting_mode' => 'online', 'status' => OneToOneStatus::Pending, 'requested_at' => now()->addDays(3)]);
    }

    /** La mossa mostrata in dashboard, riconosciuta dal titolo. */
    private function assertMove(User $user, string $key, array $params = [], int $n = 1): void
    {
        Cache::flush();
        $response = $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk()->assertSee(__('next_move.eyebrow'));
        $this->assertSame($key, $response->viewData('nextMove')['key']);
        $response->assertSee(trans_choice("next_move.{$key}_title", $n, $params + ['n' => $n]));
        $this->get($response->viewData('nextMove')['url'])->assertOk();
    }

    public function test_both_features_start_switched_off(): void
    {
        $user = $this->member('Anna Conti');
        $this->assertSame([false, false], FeatureFlag::query()->whereIn('key', [QuickSetup::FLAG, NextMove::FLAG])->pluck('is_enabled')->all());

        $this->actingAs($user)->get(route('kmatch.quick-setup'))->assertNotFound();
        $this->post(route('kmatch.quick-setup.update'), $this->answers())->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee(__('next_move.eyebrow'))->assertDontSee(__('quick_setup.eyebrow'));
        $this->get(route('kmatch.index'))->assertOk()->assertDontSee(__('quick_setup.box_text'));
        $this->assertSame(0, AvailabilitySlot::query()->count());
    }

    public function test_the_three_questions_are_saved_together(): void
    {
        $this->flag(QuickSetup::FLAG);
        $user = $this->member('Anna Conti');

        $this->actingAs($user)->get(route('dashboard'))->assertSee(__('quick_setup.box_text'));
        $this->get(route('kmatch.index'))->assertSee(__('quick_setup.box_text'));
        $this->get(route('kmatch.quick-setup'))->assertOk()
            ->assertSee(__('quick_setup.professions_title'))->assertSee(__('quick_setup.clients_title'))->assertSee(__('quick_setup.times_title'));

        $this->post(route('kmatch.quick-setup.update'), $this->answers())->assertRedirect(route('dashboard'))->assertSessionHas('success', __('quick_setup.saved'));

        $profile = $user->memberProfile()->first();
        $this->assertSame([$this->lawyer->id], $profile->professionsOfInterest()->pluck('professions.id')->all());
        $this->assertSame([$this->hotel->id], $profile->companyInterestTypes()->pluck('company_interest_types.id')->all());
        $this->assertSame(['2 09:00 10:00', '2 18:00 19:00', '4 09:00 10:00', '4 18:00 19:00'], AvailabilitySlot::query()->where('user_id', $user->id)
            ->orderBy('weekday')->orderBy('starts_at')->get()
            ->map(fn ($s) => $s->weekday . ' ' . substr($s->starts_at, 0, 5) . ' ' . substr($s->ends_at, 0, 5))->all());
        $this->assertNull($profile->quick_setup_snoozed_until);

        $this->get(route('dashboard'))->assertDontSee(__('quick_setup.box_text'));
        $this->get(route('kmatch.quick-setup'))->assertRedirect(route('dashboard'));
    }

    public function test_only_missing_answers_are_asked_and_the_others_are_never_overwritten(): void
    {
        $this->flag(QuickSetup::FLAG);
        $user = $this->complete($this->member('Anna Conti'));
        $user->memberProfile->companyInterestTypes()->detach();
        $other = Profession::query()->create(['name' => 'Notaio', 'slug' => 'notaio', 'is_active' => true]);

        $this->actingAs($user)->get(route('kmatch.quick-setup'))->assertOk()->assertSee(__('quick_setup.clients_title'))
            ->assertDontSee(__('quick_setup.professions_title'))->assertDontSee(__('quick_setup.times_title'));
        // Modulo vecchio rimasto aperto in un'altra scheda
        $this->post(route('kmatch.quick-setup.update'), $this->answers(['professions' => [$other->id]]))->assertRedirect(route('dashboard'));

        $this->assertSame([$this->lawyer->id], $user->memberProfile->professionsOfInterest()->pluck('professions.id')->all());
        $this->assertSame([$this->hotel->id], $user->memberProfile->companyInterestTypes()->pluck('company_interest_types.id')->all());
        $this->assertSame(1, AvailabilitySlot::query()->where('user_id', $user->id)->count());
    }

    public function test_later_and_partial_answers_wait_two_weeks(): void
    {
        $this->flag(QuickSetup::FLAG);
        $later = $this->member('Anna Conti');
        $this->actingAs($later)->post(route('kmatch.quick-setup.update'), ['action' => 'later'])->assertSessionHas('success', __('quick_setup.snoozed'));
        $this->get(route('dashboard'))->assertDontSee(__('quick_setup.box_text'));
        // Chi ci ripensa può comunque aprire la pagina
        $this->get(route('kmatch.quick-setup'))->assertOk();
        $this->travel(QuickSetup::SNOOZE_DAYS + 1)->days();
        $this->get(route('dashboard'))->assertSee(__('quick_setup.box_text'));

        $partial = $this->member('Bruno Leggi');
        $this->actingAs($partial)->post(route('kmatch.quick-setup.update'), ['clients' => [$this->hotel->id], 'meeting_mode' => 'online'])->assertSessionHasNoErrors();
        $this->assertSame([], app(QuickSetup::class)->toAsk($partial->fresh()));
        $this->assertCount(2, app(QuickSetup::class)->missing($partial->memberProfile()->first()));
    }

    public function test_wrong_answers_are_refused(): void
    {
        $this->flag(QuickSetup::FLAG);
        $user = $this->member('Anna Conti');
        $send = fn (array $data) => $this->actingAs($user)->from(route('kmatch.quick-setup'))->post(route('kmatch.quick-setup.update'), $data);

        $send(['meeting_mode' => 'online'])->assertSessionHasErrors('empty');
        $send(['days' => ['1']])->assertSessionHasErrors('hours');
        $send(['hours' => ['09:00']])->assertSessionHasErrors('days');
        $send($this->answers(['hours' => ['09:00', '10:00', '11:00', '12:00']]))->assertSessionHasErrors('hours');
        $send($this->answers(['hours' => ['03:17']]))->assertSessionHasErrors('hours.0');
        $send($this->answers(['days' => ['9']]))->assertSessionHasErrors('days.0');
        $this->lawyer->update(['is_active' => false]);
        $send($this->answers())->assertSessionHasErrors('professions.0');
        $this->assertSame(0, AvailabilitySlot::query()->count());
    }

    public function test_new_members_get_the_questions_after_their_first_profile_and_then_go_where_they_wanted(): void
    {
        $city = DB::table('cities')->insertGetId(['name' => 'Bergamo', 'slug' => 'bergamo', 'region_id' => DB::table('regions')->insertGetId(
            ['name' => 'Lombardia', 'slug' => 'lombardia', 'created_at' => now(), 'updated_at' => now()]), 'created_at' => now(), 'updated_at' => now()]);
        $essentials = ['profession_id' => $this->lawyer->id, 'city_id' => $city, 'phone' => '333 1234567'];

        $off = $this->member('Bruno Leggi', ['onboarding_completed' => false]);
        $this->actingAs($off)->patch(route('profile.essentials.update'), $essentials)->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $this->flag(QuickSetup::FLAG);
        $user = $this->member('Anna Conti', ['onboarding_completed' => false]);
        $this->assertSame([], app(QuickSetup::class)->toAsk($user));
        $this->actingAs($user)->get(route('directory.index'))->assertRedirect(route('profile.essentials'));
        $this->patch(route('profile.essentials.update'), $essentials)->assertRedirect(route('kmatch.quick-setup'));
        $this->post(route('kmatch.quick-setup.update'), $this->answers())->assertRedirect(route('directory.index'));
    }

    public function test_the_next_move_shows_one_thing_and_people_waiting_come_first(): void
    {
        foreach ([NextMove::FLAG, QuickSetup::FLAG, 'kmatch_present', 'kmatch_need', 'kmatch_help', 'one_to_one_commitments', 'kmatch_event_network'] as $flag) {
            $this->flag($flag);
        }
        $me = $this->complete($this->member('Anna Conti'));
        [$b, $c] = [$this->member('Bruno Leggi'), $this->member('Carla Neri')];

        // Dal meno urgente al più urgente: ogni nuova cosa passa davanti
        $this->assertMove($me, 'done');

        $conversation = Conversation::query()->create(['created_by' => $b->id, 'type' => 'direct']);
        $conversation->participants()->attach([$me->id, $b->id]);
        $conversation->messages()->create(['user_id' => $b->id, 'body' => 'Ciao']);
        $this->assertMove($me, 'unread');

        $match = MemberMatch::query()->create(['user_id' => $me->id, 'matched_user_id' => $b->id, 'pair_key' => MemberMatch::pairKey($me->id, $b->id),
            'score' => 77, 'status' => 'proposed', 'source' => 'auto', 'expires_at' => now()->addDays(10)]);
        $this->assertMove($me, 'match', ['name' => 'Bruno Leggi']);

        $me->memberProfile->companyInterestTypes()->detach();
        $this->assertMove($me, 'quick_setup');

        $event = Event::query()->create(['title' => 'Aperitivo', 'slug' => 'aperitivo-' . Str::random(5), 'type' => 'online', 'organizer_id' => $b->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHours(2), 'status' => 'published', 'is_published' => true, 'audience_type' => 'all']);
        foreach ([$me, $c] as $u) {
            $event->registrations()->create(['user_id' => $u->id, 'status' => 'attending', 'registered_at' => now()->subDays(2)]);
        }
        $this->assertMove($me, 'quick_setup'); // nessuno ha ancora detto di avermi incontrato
        EventAcquaintance::query()->create(['event_id' => $event->id, 'user_id' => $c->id, 'other_id' => $me->id, 'met' => true]);
        $this->assertMove($me, 'event_met', ['name' => 'Carla Neri']);

        $past = $this->oneToOne($me, $b, ['status' => OneToOneStatus::Completed, 'requested_at' => now()->subDays(12)]);
        foreach ([[$me, $b], [$b, $me]] as [$from, $to]) {
            OneToOneReference::query()->create(['one_to_one_request_id' => $past->id, 'author_id' => $from->id, 'recipient_id' => $to->id, 'rating' => 5]);
        }
        $step = OneToOneCommitment::query()->create(['one_to_one_request_id' => $past->id, 'author_id' => $me->id, 'recipient_id' => $b->id,
            'text' => 'Presentare un cliente', 'due_on' => today()->addDays(5)]);
        $this->assertMove($me, 'event_met', ['name' => 'Carla Neri']); // manca ancora molto
        $step->update(['due_on' => today()->addDay()]);
        $this->assertMove($me, 'step_due', ['name' => 'Bruno Leggi']);
        OneToOneCommitment::query()->create(['one_to_one_request_id' => $past->id, 'author_id' => $b->id, 'recipient_id' => $me->id,
            'text' => 'Mandare un preventivo', 'due_on' => today()->subDay()]);
        $this->assertMove($me, 'step_check', ['name' => 'Bruno Leggi']);

        $this->oneToOne($c, $me, ['status' => OneToOneStatus::Accepted, 'requested_at' => now()->subHours(2)]);
        $this->assertMove($me, 'oto_confirm', ['name' => 'Carla Neri']);

        KMatchHelpRequest::query()->create(['user_id' => $b->id, 'need' => 'Un preventivo', 'mode' => 'solve'])->replies()->create(['user_id' => $me->id]);
        $this->assertMove($me, 'help', ['name' => 'Bruno Leggi']);

        $request = MemberIntroduction::query()->create(['requester_id' => $b->id, 'target_id' => $c->id, 'introducer_id' => $me->id, 'status' => MemberIntroduction::PENDING]);
        $this->assertMove($me, 'introduce', ['name' => 'Bruno Leggi', 'other' => 'Carla Neri']);
        MemberIntroduction::query()->create(['requester_id' => $c->id, 'target_id' => $me->id, 'introducer_id' => $b->id,
            'status' => MemberIntroduction::OFFERED, 'origin' => MemberIntroduction::ORIGIN_OFFER]);
        $this->assertMove($me, 'presentation', ['name' => 'Bruno Leggi', 'other' => 'Carla Neri']);

        $this->oneToOne($b, $me);
        $this->assertMove($me, 'oto_answer', ['name' => 'Bruno Leggi']);
        $this->assertNotNull($match->fresh());
        $this->assertNotNull($request->fresh());
    }

    public function test_the_next_move_ignores_functions_that_are_off_and_incomplete_profiles(): void
    {
        $this->flag(NextMove::FLAG);
        [$me, $b, $c] = [$this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri')];
        KMatchHelpRequest::query()->create(['user_id' => $b->id, 'need' => 'Un preventivo', 'mode' => 'solve'])->replies()->create(['user_id' => $me->id]);
        MemberIntroduction::query()->create(['requester_id' => $c->id, 'target_id' => $me->id, 'introducer_id' => $b->id,
            'status' => MemberIntroduction::OFFERED, 'origin' => MemberIntroduction::ORIGIN_OFFER]);
        $this->assertMove($me, 'done');

        $this->flag('ai_matching', false);
        $this->assertMove($me, 'done_members');

        $new = $this->member('Dario Blu', ['onboarding_completed' => false, 'phone' => null]);
        $this->actingAs($new)->get(route('dashboard'))->assertOk()->assertSee(__('profile_essentials.banner_cta'))->assertDontSee(__('next_move.eyebrow'));
    }

    public function test_a_match_with_a_meeting_already_asked_is_not_the_next_move(): void
    {
        $this->flag(NextMove::FLAG);
        [$me, $b] = [$this->member('Anna Conti'), $this->member('Bruno Leggi')];
        $oto = $this->oneToOne($me, $b);
        MemberMatch::query()->create(['user_id' => $me->id, 'matched_user_id' => $b->id, 'pair_key' => MemberMatch::pairKey($me->id, $b->id),
            'score' => 77, 'status' => 'proposed', 'source' => 'auto', 'expires_at' => now()->addDays(10), 'one_to_one_request_id' => $oto->id]);
        $this->assertMove($me, 'done');
    }

    public function test_texts_exist_in_both_languages(): void
    {
        foreach (['quick_setup', 'next_move'] as $file) {
            $this->assertSame(array_keys(require lang_path("it/$file.php")), array_keys(require lang_path("en/$file.php")));
        }
    }
}
