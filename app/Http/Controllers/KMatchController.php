<?php

namespace App\Http\Controllers;

use App\Models\AvailabilitySlot;
use App\Models\KMatchHelpReply;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\MemberMatchInterest;
use App\Models\User;
use App\Services\KMatch\IntroductionOutcomes;
use App\Services\KMatch\KMatchHelp;
use App\Services\KMatch\KMatchPresentations;
use App\Services\KMatch\KMatchProfileApplier;
use App\Services\KMatch\KMatchProfileCoach;
use App\Services\KMatch\KMatchReliability;
use App\Services\KMatch\KMatchService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KMatchController extends Controller
{
    public function __construct(private readonly KMatchService $kmatch) {}

    public function index(Request $request): View
    {
        $matches = MemberMatch::query()
            ->where('user_id', $request->user()->id)
            ->with(['matchedUser.memberProfile.professions', 'matchedUser.memberProfile.city', 'matchedUser.memberOnepage', 'oneToOneRequest'])
            ->latest()
            ->get();

        $open = $matches->filter(fn (MemberMatch $m) => $m->isOpen());

        return view('kmatch.index', [
            'cards'   => app(\App\Services\PersonCards::class)->build($request->user(), $open->pluck('matchedUser'), false),
            'open'    => $matches->filter(fn (MemberMatch $m) => $m->isOpen()),
            'past'    => $matches->reject(fn (MemberMatch $m) => $m->isOpen()),
            'doors'   => $this->kmatch->doorsFor((int) $request->user()->id, $open->pluck('matched_user_id')->all()),
            'enabled' => KMatchService::enabled(),
            'goalOn'     => \App\Services\Features::enabled('kmatch_weekly_goal'),
            'profile'    => $request->user()->memberProfile,
            'professions' => \App\Services\Features::enabled('kmatch_weekly_goal')
                ? \App\Models\Profession::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'quickQuestions' => count(app(\App\Services\KMatch\QuickSetup::class)->toAsk($request->user())),
            'helpToDo'   => KMatchHelp::enabled() ? KMatchHelpReply::query()->waitingFor((int) $request->user()->id)->count() : 0,
            'introsToDo' => MemberIntroduction::query()->where('introducer_id', $request->user()->id)
                ->where('status', MemberIntroduction::PENDING)->count()
                + (KMatchPresentations::enabled() ? MemberIntroduction::query()->waitingFor((int) $request->user()->id)->count() : 0),
        ]);
    }

    /** "In ferie o troppi match?": pausa, ripresa e frequenza dalla pagina K-Match. */
    public function pause(Request $request): RedirectResponse
    {
        abort_unless(KMatchService::enabled() && \App\Services\Features::enabled('kmatch_pause_box'), 404);
        $profile = $request->user()->memberProfile;
        abort_unless($profile, 422);

        $data = $request->validate([
            'action'    => ['required', Rule::in(['pause', 'resume', 'frequency'])],
            'weeks'     => ['required_if:action,pause', 'nullable', Rule::in(['1', '2', '4', '8'])],
            'frequency' => ['required_if:action,frequency', 'nullable', Rule::in(array_keys(KMatchService::FREQUENCY_DAYS))],
        ]);

        if ($data['action'] === 'frequency') {
            $profile->update(['match_frequency' => $data['frequency']]);

            return back()->with('success', __('kmatch_network.pause_frequency_saved'));
        }
        $until = $data['action'] === 'pause' ? today()->addWeeks((int) $data['weeks']) : null;
        $profile->update(['match_paused_until' => $until?->toDateString()]);

        return back()->with('success', $until
            ? __('kmatch_network.pause_saved', ['date' => $until->translatedFormat('j F')])
            : __('kmatch_network.pause_resumed'));
    }

    /** Obiettivo della settimana: salva, cancella o salta questa settimana. */
    public function goal(Request $request): RedirectResponse
    {
        abort_unless(\App\Services\Features::enabled('kmatch_weekly_goal'), 404);
        $profile = $request->user()->memberProfile;
        abort_unless($profile, 422);

        $data = $request->validate([
            'action'        => ['required', Rule::in(['save', 'clear', 'skip'])],
            'goal'          => ['nullable', 'string', 'max:200'],
            'profession_id' => ['nullable', 'integer', 'exists:professions,id'],
        ]);

        if ($data['action'] === 'skip') {
            // Nessun match lunedì prossimo: pausa fino al lunedì successivo compreso.
            $profile->update(['match_paused_until' => now()->next(\Carbon\CarbonInterface::MONDAY)->toDateString()]);

            return back()->with('success', __('kmatch_extra.goal_skipped'));
        }

        if ($data['action'] === 'clear' || (blank($data['goal'] ?? null) && empty($data['profession_id']))) {
            $profile->update(['match_goal' => null, 'match_goal_profession_id' => null, 'match_goal_set_at' => null]);

            return back()->with('success', __('kmatch_extra.goal_cleared'));
        }

        $profile->update([
            'match_goal'               => $data['goal'] ?? null,
            'match_goal_profession_id' => $data['profession_id'] ?? null,
            'match_goal_set_at'        => now(),
        ]);

        return back()->with('success', __('kmatch_extra.goal_saved'));
    }

    /** "Chi incontrare all'evento": prenota 15 minuti con un altro iscritto. */
    public function eventMeet(Request $request, \App\Models\Event $event, User $user, \App\Services\KMatch\EventMatchmaking $em): RedirectResponse
    {
        abort_unless(\App\Services\KMatch\EventMatchmaking::enabled(), 404);
        $me = $request->user();
        abort_if($user->id === $me->id, 422);
        abort_unless($event->starts_at && $event->starts_at->isFuture(), 422);
        abort_unless($em->isAttending($event, $me->id) && $em->isAttending($event, $user->id), 403);

        $allowed = collect($em->slots($event))->map(fn ($t) => $t->format('Y-m-d H:i'))->all();
        $data = $request->validate(['at' => ['required', 'string', Rule::in($allowed)]]);
        abort_if($em->alreadyBooked($event, $me->id, $user->id), 422);

        $oto = \App\Models\OneToOneRequest::query()->create([
            'requester_id'     => $me->id,
            'recipient_id'     => $user->id,
            'requested_at'     => \Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i', $data['at'], $event->starts_at->getTimezone()),
            'meeting_mode'     => 'in_person',
            'meeting_location' => \Illuminate\Support\Str::limit((string) ($event->location ?: $event->title), 250, ''),
            'goal'             => __('kmatch_extra.event_goal', ['event' => $event->title, 'minutes' => \App\Services\KMatch\EventMatchmaking::SLOT_MINUTES]),
            'status'           => \App\Enums\OneToOneStatus::Pending,
        ]);
        $oto->load('requester');
        $user->notify(new \App\Notifications\OneToOneReceivedNotification($oto));

        return back()->with('success', __('kmatch_extra.event_booked_done', ['name' => $user->name]));
    }

    /** Tavolo da 4: i miei tavoli (prossimi e passati). */
    public function tables(Request $request): View
    {
        abort_unless(\App\Services\KMatch\KMatchTables::enabled(), 404);
        $uid = $request->user()->id;

        $tables = \App\Models\KMatchTable::query()
            ->whereHas('members', fn ($q) => $q->where('user_id', $uid))
            ->with(['members.user.memberProfile.professions'])
            ->orderByDesc('scheduled_at')->limit(12)->get();

        return view('kmatch.tables', [
            'upcoming' => $tables->filter(fn ($t) => $t->scheduled_at->gte(now()->subHours(2)))->sortBy('scheduled_at'),
            'past'     => $tables->filter(fn ($t) => $t->scheduled_at->lt(now()->subHours(2))),
            'uid'      => $uid,
        ]);
    }

    public function tableRespond(Request $request, \App\Models\KMatchTable $table): RedirectResponse
    {
        abort_unless(\App\Services\KMatch\KMatchTables::enabled(), 404);
        $member = $table->members()->where('user_id', $request->user()->id)->firstOrFail();
        $data = $request->validate(['status' => ['required', Rule::in([\App\Models\KMatchTableMember::CONFIRMED, \App\Models\KMatchTableMember::DECLINED])]]);
        $member->update(['status' => $data['status']]);

        return back()->with('success', __('kmatch_extra.table_' . $data['status'] . '_done'));
    }

    /** Massimo di "Mi interessa / Salta" al giorno. */
    public const DAILY_DECISIONS = 20;

    /** "Scopri": profili suggeriti con "Mi interessa / Salta". */
    public function discover(Request $request): View
    {
        abort_unless(KMatchService::enabled(), 404);
        $viewer = $request->user();

        $decidedToday = MemberMatchInterest::query()
            ->where('user_id', $viewer->id)->where('updated_at', '>=', now()->startOfDay())->count();
        $limitReached = $decidedToday >= self::DAILY_DECISIONS;

        $suggestions = $limitReached ? [] : $this->kmatch->discover($viewer->id, 6);
        $users = collect();
        if ($suggestions) {
            $users = User::query()
                ->whereIn('id', array_column($suggestions, 'user_id'))
                ->with(['memberProfile.professions', 'memberProfile.city', 'memberOnepage'])
                ->get()->keyBy('id');
        }

        return view('kmatch.discover', [
            'cards'        => app(\App\Services\PersonCards::class)->build($viewer, $users->values(), false),
            'eligible'     => $suggestions !== null,
            'issues'       => $suggestions === null ? $this->kmatch->eligibilityIssues($viewer) : [],
            'suggestions'  => $suggestions ?? [],
            'users'        => $users,
            'limitReached' => $limitReached,
        ]);
    }

    public function decide(Request $request, User $user): RedirectResponse
    {
        abort_unless(KMatchService::enabled(), 404);
        abort_if($user->id === $request->user()->id, 422);

        $data = $request->validate([
            'decision' => ['required', Rule::in([MemberMatchInterest::LIKE, MemberMatchInterest::SKIP])],
        ]);

        $match = $this->kmatch->decide($request->user()->id, $user->id, $data['decision']);

        if ($match) {
            return redirect()->route('kmatch.show', $match)->with('success', __('kmatch_discover.mutual_done', ['name' => $user->name]));
        }

        return redirect()->route('kmatch.discover')->with('success', $data['decision'] === MemberMatchInterest::LIKE
            ? __('kmatch_discover.like_done', ['name' => explode(' ', trim($user->name))[0]])
            : __('kmatch_discover.skip_done'));
    }

    /** Presentazioni: quelle chieste a me (da fare) e quelle che ho chiesto io. */
    public function introductions(Request $request): View
    {
        abort_unless(KMatchService::enabled(), 404);
        $uid = $request->user()->id;
        $with = ['requester.memberProfile.professions', 'target.memberProfile.professions', 'requester.memberProfile.city', 'target.memberProfile.city',
            'requester.memberOnepage', 'target.memberOnepage', 'introducer'];

        // Senza le colonne nuove (SQL non ancora lanciato) la funzione è spenta e la pagina resta quella di prima
        $presentations = KMatchPresentations::enabled();

        $done = MemberIntroduction::query()->where('introducer_id', $uid)->where('status', '!=', MemberIntroduction::PENDING)->withoutHiddenGifts()->with($with)->latest()->limit(20)->get();
        $tellsOutcome = IntroductionOutcomes::enabled();

        return view('kmatch.introductions', [
            'tellsOutcome' => $tellsOutcome,
            'outcomes'     => $tellsOutcome ? app(IntroductionOutcomes::class)->for($done) : [],
            'offers'     => $presentations ? MemberIntroduction::query()->waitingFor($uid)->with($with)->latest()->get() : collect(),
            'canPresent' => $presentations,
            'candidates' => $presentations ? app(KMatchPresentations::class)->candidates($uid) : collect(),
            'toDo' => MemberIntroduction::query()->where('introducer_id', $uid)->where('status', MemberIntroduction::PENDING)->with($with)->latest()->get(),
            'done' => $done,
            'sent' => MemberIntroduction::query()->where('requester_id', $uid)
                ->when(MemberIntroduction::hasOrigin(), fn ($q) => $q->where('origin', MemberIntroduction::ORIGIN_REQUEST))
                ->with($with)->latest()->limit(20)->get(),
        ]);
    }

    public function requestIntroduction(Request $request): RedirectResponse
    {
        abort_unless(KMatchService::enabled(), 404);
        $uid = $request->user()->id;

        $data = $request->validate([
            'target_id'     => ['required', 'integer', 'exists:users,id'],
            'introducer_id' => ['required', 'integer', 'exists:users,id'],
            'message'       => ['nullable', 'string', 'max:1000'],
        ]);
        $target = (int) $data['target_id'];
        $introducer = (int) $data['introducer_id'];

        abort_unless($this->kmatch->canRequestIntroduction($uid, $target), 422);
        abort_unless($this->kmatch->mutualConnections($uid, $target, 50)->contains('id', $introducer), 422);

        $this->kmatch->requestIntroduction($uid, $target, $introducer, $data['message'] ?? null);

        return back()->with('success', __('kmatch_intro.requested', ['name' => User::find($introducer)?->name]));
    }

    public function respondIntroduction(Request $request, MemberIntroduction $memberIntroduction): RedirectResponse
    {
        abort_unless(KMatchService::enabled(), 404);
        abort_unless($memberIntroduction->introducer_id === $request->user()->id, 403);
        abort_unless($memberIntroduction->status === MemberIntroduction::PENDING, 422);

        $data = $request->validate([
            'action' => ['required', Rule::in(['accept', 'decline'])],
            'note'   => ['nullable', 'string', 'max:300'],
        ]);

        if ($data['action'] === 'accept') {
            $this->kmatch->acceptIntroduction($memberIntroduction, $data['note'] ?? null);

            return back()->with('success', __('kmatch_intro.accepted_done'));
        }

        $this->kmatch->declineIntroduction($memberIntroduction);

        return back()->with('success', __('kmatch_intro.declined_done'));
    }

    /** Guida "Come ottenere il massimo da K-Match" con controllo del profilo. */
    public function guide(Request $request, KMatchProfileCoach $coach, KMatchReliability $reliability): View
    {
        $user = $request->user();
        $profile = $user->memberProfile;

        return view('kmatch.guide', [
            'enabled'     => KMatchService::enabled(),
            'profile'     => $profile,
            'check'       => $profile ? $coach->checklist($profile) : null,
            'review'      => $profile ? $coach->cachedReview($profile) : null,
            'aiAvailable' => $coach->aiConfigured(),
            'reliability' => $reliability->forUser($user->id),
            'canRestore'  => (bool) app(KMatchProfileApplier::class)->backup($user->id),
        ]);
    }

    /** Chiede all'AI consigli sul profilo (risultato in cache per 24 ore). */
    public function coach(Request $request, KMatchProfileCoach $coach): RedirectResponse
    {
        $profile = $request->user()->memberProfile;
        abort_unless($profile && $coach->aiConfigured(), 422);

        $review = $coach->aiReview($profile, app()->getLocale());

        $message = __($review ? 'kmatch_guide.ai_done' : 'kmatch_guide.ai_failed');
        // Agli amministratori mostriamo anche il motivo tecnico, utile senza accesso ai log.
        if (! $review && $coach->lastError && $request->user()->hasAnyRole(['super-admin', 'admin-community'])) {
            $message .= ' [' . __('kmatch_guide.ai_admin_detail') . ': ' . str_replace(config('services.openai.api_key') ?: '§', '***', $coach->lastError) . ']';
        }

        return redirect()->to(route('kmatch.guide') . '#ai')
            ->with($review ? 'success' : 'error', $message);
    }

    /** "Applica i consigli": l'AI prepara i nuovi testi, poi anteprima prima/dopo. */
    public function applyPropose(Request $request, KMatchProfileCoach $coach, KMatchProfileApplier $applier): RedirectResponse
    {
        $profile = $request->user()->memberProfile;
        abort_unless($profile && $coach->aiConfigured(), 422);

        $review = $coach->cachedReview($profile);
        if (! $review) {
            return redirect()->to(route('kmatch.guide') . '#ai')->with('error', __('kmatch_guide.apply_no_tips'));
        }

        if (! $applier->propose($profile, $review, app()->getLocale())) {
            $message = __('kmatch_guide.ai_failed');
            if ($applier->lastError && $request->user()->hasAnyRole(['super-admin', 'admin-community'])) {
                $message .= ' [' . __('kmatch_guide.ai_admin_detail') . ': ' . $applier->lastError . ']';
            }

            return redirect()->to(route('kmatch.guide') . '#ai')->with('error', $message);
        }

        return redirect()->route('kmatch.apply.preview');
    }

    public function applyPreview(Request $request, KMatchProfileApplier $applier): View|RedirectResponse
    {
        $profile = $request->user()->memberProfile;
        $proposal = $profile ? $applier->proposal($request->user()->id) : null;
        if (! $proposal) {
            return redirect()->to(route('kmatch.guide') . '#ai')->with('error', __('kmatch_guide.apply_expired'));
        }

        return view('kmatch.apply', [
            'profile'     => $profile,
            'proposal'    => $proposal,
            'professions' => \App\Models\Profession::query()->whereIn('id', $proposal['seeking'])->pluck('name', 'id'),
            'clientTypes' => \App\Models\CompanyInterestType::query()->whereIn('id', $proposal['clients'])->pluck('name', 'id'),
        ]);
    }

    public function applySave(Request $request, KMatchProfileApplier $applier): RedirectResponse
    {
        $data = $request->validate([
            'texts'     => ['nullable', 'array'],
            'texts.*'   => ['string', 'in:' . implode(',', array_keys(KMatchProfileApplier::FIELDS))],
            'seeking'   => ['nullable', 'array'],
            'seeking.*' => ['integer'],
            'clients'   => ['nullable', 'array'],
            'clients.*' => ['integer'],
        ]);

        $profile = $request->user()->memberProfile;
        abort_unless($profile, 404);

        if (! $applier->apply($profile, $data['texts'] ?? [], $data['seeking'] ?? [], $data['clients'] ?? [])) {
            return redirect()->route('kmatch.apply.preview')->with('error', __('kmatch_guide.apply_nothing'));
        }

        return redirect()->to(route('kmatch.guide') . '#ai')->with('success', __('kmatch_guide.apply_done'));
    }

    public function applyRestore(Request $request, KMatchProfileApplier $applier): RedirectResponse
    {
        $profile = $request->user()->memberProfile;
        abort_unless($profile, 404);

        $ok = $applier->restore($profile);

        return redirect()->to(route('kmatch.guide') . '#ai')
            ->with($ok ? 'success' : 'error', __($ok ? 'kmatch_guide.restore_done' : 'kmatch_guide.restore_none'));
    }

    public function show(Request $request, MemberMatch $memberMatch): View
    {
        $this->authorizeMatch($request, $memberMatch);
        $this->kmatch->markSeen($memberMatch);

        $memberMatch->load([
            'matchedUser.memberProfile.professions',
            'matchedUser.memberProfile.city',
            'matchedUser.memberProfile.region',
            'matchedUser.memberProfile.companyInterestTypes',
            'oneToOneRequest',
        ]);

        $slots = AvailabilitySlot::query()
            ->where('user_id', $memberMatch->matched_user_id)
            ->where('is_active', true)
            ->orderBy('weekday')->orderBy('starts_at')
            ->get();

        return view('kmatch.show', [
            'match'           => $memberMatch,
            'other'           => $memberMatch->matchedUser,
            'slots'           => $slots,
            'canReportNoResp' => $this->kmatch->canReportNoResponse($memberMatch),
            'iWrote'          => $this->kmatch->hasWritten($memberMatch->user_id, $memberMatch->matched_user_id, $memberMatch->created_at),
            'mutual'          => $this->kmatch->mutualConnections($memberMatch->user_id, $memberMatch->matched_user_id),
            'doors'           => $this->kmatch->doorsFor($memberMatch->user_id, [$memberMatch->matched_user_id])[$memberMatch->matched_user_id] ?? 0,
            'introduces'      => \App\Services\KMatch\KMatchScorer::introduces($memberMatch->matchedUser?->memberProfile),
            'otherLevel'      => app(KMatchReliability::class)->publicLevel($memberMatch->matched_user_id),
        ]);
    }

    public function decline(Request $request, MemberMatch $memberMatch): RedirectResponse
    {
        $this->authorizeMatch($request, $memberMatch);
        abort_unless($memberMatch->isOpen(), 422);

        $data = $request->validate([
            'decline_reason' => ['required', Rule::in(MemberMatch::DECLINE_REASONS)],
        ]);

        $created = $this->kmatch->decline($memberMatch, $data['decline_reason']);

        return redirect()->route('kmatch.index')->with('success', __('kmatch.declined_done', [
            'more' => $created > 0
                ? __($this->kmatch->needsApproval() ? 'kmatch.declined_review' : 'kmatch.declined_more')
                : __('kmatch.declined_nomore'),
        ]));
    }

    public function postpone(Request $request, MemberMatch $memberMatch): RedirectResponse
    {
        $this->authorizeMatch($request, $memberMatch);
        $left = $memberMatch->postponeWeeksLeft();
        abort_unless($left > 0, 422);

        $data = $request->validate([
            'weeks' => ['required', 'integer', 'between:1,' . $left],
        ]);

        $this->kmatch->postpone($memberMatch, (int) $data['weeks']);

        return back()->with('success', __('kmatch.postpone_done', [
            'date' => $memberMatch->fresh()->expires_at->translatedFormat('j F Y'),
        ]));
    }

    public function noResponse(Request $request, MemberMatch $memberMatch): RedirectResponse
    {
        $this->authorizeMatch($request, $memberMatch);
        abort_unless($this->kmatch->canReportNoResponse($memberMatch), 422);

        $created = $this->kmatch->reportNoResponse($memberMatch);

        return redirect()->route('kmatch.index')->with('success', __('kmatch.no_response_done', [
            'more' => $created > 0
                ? __($this->kmatch->needsApproval() ? 'kmatch.declined_review' : 'kmatch.declined_more')
                : __('kmatch.declined_nomore'),
        ]));
    }

    public function feedback(Request $request, MemberMatch $memberMatch): RedirectResponse
    {
        $this->authorizeMatch($request, $memberMatch);
        abort_unless($memberMatch->canGiveFeedback(), 422);

        $lowRating = (int) $request->input('feedback_rating') <= MemberMatch::REPLACEMENT_MAX_RATING;
        $wantsReplacement = $lowRating && $request->boolean('another');

        $data = $request->validate([
            'feedback_rating'      => ['required', 'integer', 'between:1,5'],
            'feedback_opportunity' => ['nullable', 'boolean'],
            'feedback_note'        => $wantsReplacement
                ? ['required', 'string', 'min:' . MemberMatch::REPLACEMENT_MIN_REASON, 'max:1000']
                : ['nullable', 'string', 'max:1000'],
            'another'              => ['nullable', 'boolean'],
        ], [
            'feedback_note.required' => __('kmatch.replacement_reason_required', ['min' => MemberMatch::REPLACEMENT_MIN_REASON]),
            'feedback_note.min'      => __('kmatch.replacement_reason_required', ['min' => MemberMatch::REPLACEMENT_MIN_REASON]),
        ]);

        $this->kmatch->saveFeedback($memberMatch, [
            'rating'      => (int) $data['feedback_rating'],
            'opportunity' => array_key_exists('feedback_opportunity', $data) && $data['feedback_opportunity'] !== null
                ? (bool) $data['feedback_opportunity'] : null,
            'note'        => $data['feedback_note'] ?? null,
            'another'     => $request->boolean('another'),
        ]);

        return back()->with('success', __('kmatch.feedback_done'));
    }

    private function authorizeMatch(Request $request, MemberMatch $match): void
    {
        abort_unless($match->user_id === $request->user()->id, 403);
    }
}
