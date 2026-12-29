<?php

namespace App\Http\Controllers;

use App\Enums\OneToOneStatus;
use App\Models\MemberMatch;
use App\Models\OneToOneCommitment;
use App\Models\OneToOneNote;
use App\Models\OneToOneReference;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\OneToOneCommitmentNotification;
use App\Notifications\OneToOneStatusChangedNotification;
use App\Services\Calendar\IcsCalendar;
use App\Services\Features;
use App\Services\KMatch\KMatchPresentations;
use App\Services\KMatch\KMatchService;
use App\Services\KMatch\MemberNetwork;
use App\Services\OneToOne\OneToOneBooking;
use App\Services\OneToOne\OneToOneCommitments;
use App\Services\OneToOne\OneToOneGuide;
use App\Services\OneToOne\OneToOneJourney;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Le tre pagine del percorso 1:1:
 * - book():     "Prenota con …" (calendario unico, da ogni punto del sito)
 * - show():     la pagina del singolo 1:1 con le 5 tappe e la prossima azione
 * - feedback(): "Com'è andata?" — conferma l'incontro, recensione, opportunità,
 *               e aggiorna anche il feedback K-Meet se il 1:1 nasce da un match.
 */
class OneToOnePageController extends Controller
{
    use AuthorizesRequests;

    /** Persone mostrate in "La tua rete è cresciuta". */
    private const GROWN_SHOWN = 4;

    public function __construct(
        private readonly OneToOneBooking $booking,
        private readonly OneToOneJourney $journey,
        private readonly OneToOneCommitments $commitments,
    ) {}

    /** "I miei primi passi": tutti gli impegni presi dopo gli incontri. */
    public function commitments(Request $request): View
    {
        abort_unless(OneToOneCommitments::enabled(), 404);
        $me = (int) $request->user()->id;
        $with = ['author.memberProfile', 'recipient.memberProfile'];
        $mine = OneToOneCommitment::query()->with($with)->where('author_id', $me)->orderBy('due_on')->get();
        $theirs = OneToOneCommitment::query()->with($with)->where('recipient_id', $me)->orderBy('due_on')->get();

        $kept = $mine->filter->isKept();
        // "Non ho saputo più nulla" non si dice all'autore: per lui resta in attesa di conferma
        $waiting = $mine->reject(fn (OneToOneCommitment $c) => $c->isKept() || $c->due_on->gte(today()));

        return view('one-to-ones.commitments', [
            'me'        => $me,
            'groups'    => [
                'todo'    => $mine->filter(fn (OneToOneCommitment $c) => ! $c->isKept() && $c->due_on->gte(today())),
                'answer'  => $theirs->filter(fn (OneToOneCommitment $c) => $c->outcome === null),
                'waiting' => $waiting->sortByDesc('due_on'),
                'kept'    => $kept->sortByDesc('answered_at')->take(20),
            ],
            'kept'      => $kept->count(),
            'due'       => $kept->count() + $waiting->count(),
            'community' => $this->commitments->communityRate(),
        ]);
    }

    public function book(Request $request, User $user): View|RedirectResponse
    {
        $me = $request->user();
        abort_if((int) $user->id === (int) $me->id, 404);
        $user->loadMissing(['memberProfile.city', 'memberProfile.profession', 'memberOnepage']);
        abort_unless($user->memberProfile?->is_active, 404);
        if (! \App\Support\PlanAbilities::can($user, 'one_to_one')) {
            return back()->with('error', __('subscription.other_without', ['ability' => __('subscription.ability_one_to_one')]));
        }

        $ctx = $this->booking->context(
            $request->query('da'),
            ((int) $request->query('ref')) ?: null,
            $me,
            $user,
        );

        $occurrences = $this->booking->occurrences($user, $me);

        $pending = OneToOneRequest::query()
            ->where('requester_id', $me->id)
            ->where('recipient_id', $user->id)
            ->whereIn('status', [OneToOneStatus::Pending->value, OneToOneStatus::Rescheduled->value])
            ->latest()
            ->first();

        $upcoming = OneToOneRequest::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('requester_id', $me->id)->where('recipient_id', $user->id))
                ->orWhere(fn ($q) => $q->where('requester_id', $user->id)->where('recipient_id', $me->id)))
            ->where('status', OneToOneStatus::Accepted->value)
            ->where('requested_at', '>', now())
            ->orderBy('requested_at')
            ->first();

        $lastMet = OneToOneRequest::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('requester_id', $me->id)->where('recipient_id', $user->id))
                ->orWhere(fn ($q) => $q->where('requester_id', $user->id)->where('recipient_id', $me->id)))
            ->where('status', OneToOneStatus::Completed->value)
            ->latest('requested_at')
            ->first();

        return view('one-to-ones.book', [
            'host'        => $user,
            'ctx'         => $ctx,
            'weeks'       => $occurrences->groupBy(fn ($o) => $o['at']->copy()->startOfWeek()->format('Y-m-d')),
            'hasSlots'    => $occurrences->isNotEmpty(),
            'freeCount'   => $occurrences->where('taken', false)->count(),
            'pending'     => $pending,
            'upcoming'    => $upcoming,
            'lastMet'     => $lastMet,
        ]);
    }

    /** @return array{total:int, people:\Illuminate\Support\Collection<int,\App\Models\User>}|null */
    private function grown(int $me, int $other): ?array
    {
        $ids = app(KMatchService::class)->reachableThrough($me, $other);

        return $ids ? ['total' => count($ids), 'people' => app(MemberNetwork::class)->people(array_slice($ids, 0, self::GROWN_SHOWN))] : null;
    }

    public function show(Request $request, OneToOneRequest $oneToOneRequest): View
    {
        $this->authorize('view', $oneToOneRequest);

        // Scadenza delle richieste senza risposta (anche senza cron)
        app(\App\Services\OneToOne\OneToOneExpiry::class)->run($request->user()->id);
        $oneToOneRequest->refresh();

        $me = (int) $request->user()->id;
        $oto = $oneToOneRequest->load([
            'requester.memberProfile.city', 'requester.memberProfile.profession', 'requester.memberOnepage',
            'recipient.memberProfile.city', 'recipient.memberProfile.profession', 'recipient.memberOnepage',
            'notes'     => fn ($q) => $q->where('user_id', $me)->where('type', 'private'),
            'followUps' => fn ($q) => $q->latest('id'),
            'references',
        ]);

        $isRequester = (int) $oto->requester_id === $me;
        $other = $isRequester ? $oto->recipient : $oto->requester;
        $journey = $this->journey->for($oto, $me);

        $match = MemberMatch::query()
            ->where('user_id', $me)
            ->where('one_to_one_request_id', $oto->id)
            ->first();

        $calendar = in_array($oto->status, [OneToOneStatus::Accepted, OneToOneStatus::Rescheduled], true)
            ? IcsCalendar::forOneToOne($oto, $me)
            : null;

        // Chi accetta una richiesta senza data sceglie il giorno dai propri orari
        $acceptSlots = ($journey['next'] === 'respond' && $oto->requested_at === null && $other)
            ? $this->booking->occurrences($request->user(), $other)->where('taken', false)->take(12)->values()
            : collect();

        return view('one-to-ones.show', [
            'oto'          => $oto,
            'me'           => $me,
            'isRequester'  => $isRequester,
            'isRecipient'  => ! $isRequester,
            'other'        => $other,
            'otherFirst'   => $this->booking->firstName($other),
            'journey'      => $journey,
            'match'        => $match,
            'commitments'  => $this->commitments->for($oto, $me),
            'guide'        => OneToOneGuide::visible($oto, $me) ? app(OneToOneGuide::class)->for($oto, $me, $match) : null,
            // "Vi presento": dopo il proprio feedback, chi conosco che potrebbe servire a questa persona
            'presentTo'    => $other && in_array($journey['next'], ['referral', 'done'], true) && KMatchPresentations::enabled()
                ? app(KMatchPresentations::class)->candidates($me, (int) $other->id)
                : collect(),
            // "La tua rete è cresciuta": chi mi può presentare la persona incontrata
            'grown'        => $other && $oto->status === OneToOneStatus::Completed && KMatchService::enabled() && Features::enabled(MemberNetwork::GROWTH_FLAG)
                ? $this->grown($me, (int) $other->id)
                : null,
            'calendar'     => $calendar,
            'acceptSlots'  => $acceptSlots,
            'privateNote'  => $oto->notes->first()?->note,
            'sharedFollowUp' => $oto->followUps->first()?->content ?: $oto->follow_up_notes,
            'canFeedback'  => $this->journey->canGiveFeedback($oto, $me),
            'referenceTags'=> OneToOneReference::availableTags(),
            'feedbackReason' => OneToOneNote::query()
                ->where('one_to_one_request_id', $oto->id)->where('user_id', $me)->where('type', 'feedback_reason')
                ->value('note'),
        ]);
    }

    public function feedback(Request $request, OneToOneRequest $oneToOneRequest): RedirectResponse
    {
        $this->authorize('update', $oneToOneRequest);
        $oto = $oneToOneRequest;
        $user = $request->user();
        $me = (int) $user->id;

        if (! $this->journey->canGiveFeedback($oto, $me)) {
            return back()->with('error', __('oto.feedback_not_yet'));
        }

        $current = $this->commitments->for($oto, $me)['mine'];
        $low = (int) $request->input('rating') <= MemberMatch::REPLACEMENT_MAX_RATING;
        $data = $request->validate([
            'rating'      => ['required', 'integer', 'between:1,5'],
            'tags'        => ['nullable', 'array'],
            'tags.*'      => ['string', 'in:' . implode(',', OneToOneReference::availableTags())],
            'content'     => ['nullable', 'string', 'max:1000'],
            'opportunity' => ['required', 'boolean'],
            'reason'      => $low
                ? ['required', 'string', 'min:' . MemberMatch::REPLACEMENT_MIN_REASON, 'max:1000']
                : ['nullable', 'string', 'max:1000'],
            'another'     => ['nullable', 'boolean'],
        ] + $this->commitments->rules($request, $current, ! $oto->references()->where('author_id', $me)->exists()), [
            'reason.required' => __('oto.reason_required', ['min' => MemberMatch::REPLACEMENT_MIN_REASON]),
            'reason.min'      => __('oto.reason_required', ['min' => MemberMatch::REPLACEMENT_MIN_REASON]),
            'opportunity.required' => __('oto.opportunity_required'),
        ] + $this->commitments->messages());

        $otherId = (int) $oto->requester_id === $me ? (int) $oto->recipient_id : (int) $oto->requester_id;
        $closed = false;
        $newStep = null;

        DB::transaction(function () use ($oto, $me, $otherId, $data, &$closed, &$newStep): void {
            // 1. "Ci siamo visti": il feedback vale anche come conferma dell'incontro
            if ($oto->status === OneToOneStatus::Accepted && ! $oto->completionConfirmedBy($me)) {
                if ((int) $oto->requester_id === $me) {
                    $oto->requester_completed_at = now();
                } else {
                    $oto->recipient_completed_at = now();
                }
                if ($oto->isFullyConfirmed()) {
                    $oto->status = OneToOneStatus::Completed;
                    $oto->completed_at ??= now();
                    $closed = true;
                }
                $oto->save();
            }

            // 2. Recensione (una per partecipante, modificabile)
            OneToOneReference::query()->updateOrCreate(
                ['one_to_one_request_id' => $oto->id, 'author_id' => $me],
                [
                    'recipient_id'   => $otherId,
                    'content'        => trim((string) ($data['content'] ?? '')),
                    'rating'         => (int) $data['rating'],
                    'tags'           => $data['tags'] ?? [],
                    'is_recommended' => (int) $data['rating'] >= 4,
                    'opportunity'    => (bool) $data['opportunity'],
                ]
            );

            // 3. Motivo privato del voto basso
            $reason = trim((string) ($data['reason'] ?? ''));
            $noteKey = ['one_to_one_request_id' => $oto->id, 'user_id' => $me, 'type' => 'feedback_reason'];
            if ($reason === '') {
                OneToOneNote::query()->where($noteKey)->delete();
            } else {
                OneToOneNote::query()->updateOrCreate($noteKey, ['note' => $reason]);
            }

            // 4. Primo passo: cosa farò per l'altra persona, entro quando
            $newStep = $this->commitments->save($oto, $me, $otherId, (int) $data['rating'], $data['step_text'] ?? null, $data['step_due'] ?? null);
        });

        if ($closed) {
            User::find($otherId)?->notify(new OneToOneStatusChangedNotification($oto, OneToOneStatus::Completed, $user->name));
        }

        if ($newStep) {
            $this->commitments->notify($newStep, OneToOneCommitmentNotification::CREATED);
        }

        // 5. K-Meet: niente doppio voto, il feedback del 1:1 aggiorna il match
        $match = MemberMatch::query()
            ->where('user_id', $me)
            ->where(fn ($q) => $q
                ->where('one_to_one_request_id', $oto->id)
                ->orWhere(fn ($q) => $q->where('matched_user_id', $otherId)->where('status', MemberMatch::STATUS_BOOKED)->whereNull('one_to_one_request_id')))
            ->latest('id')
            ->first();
        if ($match) {
            app(KMatchService::class)->saveFeedback($match, [
                'rating'      => (int) $data['rating'],
                'opportunity' => (bool) $data['opportunity'],
                'note'        => trim((string) ($data['reason'] ?? '')) ?: (trim((string) ($data['content'] ?? '')) ?: null),
                'another'     => $low && $request->boolean('another'),
            ]);
        }

        return redirect()
            ->route('one-to-ones.show', $oto)
            ->with('success', $data['opportunity'] ? __('oto.feedback_saved_opportunity') : __('oto.feedback_saved'));
    }

    /** Chi riceve il primo passo dice com'è andata. */
    public function commitment(Request $request, OneToOneRequest $oneToOneRequest, OneToOneCommitment $commitment): RedirectResponse
    {
        abort_unless(OneToOneCommitments::enabled() && (int) $commitment->one_to_one_request_id === (int) $oneToOneRequest->id, 404);
        abort_unless((int) $commitment->recipient_id === (int) $request->user()->id, 403);

        $data = $request->validate(['outcome' => ['required', Rule::in($commitment->allowedOutcomes())]]);
        $this->commitments->answer($commitment, $data['outcome']);

        return redirect()->to($request->boolean('from_list')
            ? route('one-to-ones.commitments')
            : route('one-to-ones.show', $oneToOneRequest) . '#primi-passi')
            ->with('success', __('oto.step_answer_saved'));
    }
}
