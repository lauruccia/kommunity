<?php

namespace App\Http\Controllers;

use App\Enums\OneToOneStatus;
use App\Models\AvailabilitySlot;
use App\Models\MemberMatch;
use App\Services\KMatch\GiftGuests;
use App\Services\KMatch\GiftMeetings;
use App\Services\KMatch\KMatchService;
use App\Services\OneToOne\OneToOneBooking;
use App\Models\OneToOneFollowup;
use App\Models\OneToOneNote;
use App\Models\OneToOneReference;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\OneToOneReceivedNotification;
use App\Notifications\OneToOneStatusChangedNotification;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OneToOneController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): View|RedirectResponse
    {
        // Scadenza delle richieste senza risposta (anche senza cron)
        app(\App\Services\OneToOne\OneToOneExpiry::class)->run($request->user()->id);

        $filters = $request->validate([
            'member'       => ['nullable', 'exists:users,id'],
            'request'      => ['nullable', 'exists:one_to_one_requests,id'],
            'search'       => ['nullable', 'string', 'max:255'],
            'type'         => ['nullable', Rule::in(['sent', 'received'])],
            'status'       => ['nullable', Rule::in(array_column(OneToOneStatus::cases(), 'value'))],
            'meeting_mode' => ['nullable', Rule::in(['online', 'in_person'])],
            'date_from'    => ['nullable', 'date'],
            'date_to'      => ['nullable', 'date'],
            'compose'      => ['nullable', 'boolean'],
        ]);

        // Il dettaglio di un 1:1 ha ora una pagina sua
        if (! empty($filters['request'])) {
            return redirect()->route('one-to-ones.show', (int) $filters['request']);
        }
        // "Nuova richiesta" verso un membro → pannello unico "Prenota con …"
        if (! empty($filters['compose']) && ! empty($filters['member']) && (int) $filters['member'] !== (int) $request->user()->id) {
            return redirect()->route('one-to-ones.book', ['user' => (int) $filters['member'], 'da' => 'agenda']);
        }

        $userId = (int) $request->user()->id;
        $selectedMemberId = $filters['member'] ?? null;

        // Base: i miei 1:1 (+ filtri facoltativi)
        $base = OneToOneRequest::query()
            ->where(fn ($q) => $q->where('requester_id', $userId)->orWhere('recipient_id', $userId));

        if ($selectedMemberId) {
            $base->where(function ($q) use ($userId, $selectedMemberId): void {
                $q->where(fn ($n) => $n->where('requester_id', $userId)->where('recipient_id', $selectedMemberId))
                  ->orWhere(fn ($n) => $n->where('requester_id', $selectedMemberId)->where('recipient_id', $userId));
            });
        }
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $base->where(function ($q) use ($search): void {
                $q->whereHas('requester', fn ($u) => $u->where('name', 'like', '%'.$search.'%'))
                  ->orWhereHas('recipient', fn ($u) => $u->where('name', 'like', '%'.$search.'%'))
                  ->orWhere('goal', 'like', '%'.$search.'%');
            });
        }
        if (($filters['type'] ?? null) === 'sent')     { $base->where('requester_id', $userId); }
        if (($filters['type'] ?? null) === 'received') { $base->where('recipient_id', $userId); }
        if (! empty($filters['status']))       { $base->where('status', $filters['status']); }
        if (! empty($filters['meeting_mode'])) { $base->where('meeting_mode', $filters['meeting_mode']); }
        if (! empty($filters['date_from']))    { $base->whereDate('requested_at', '>=', $filters['date_from']); }
        if (! empty($filters['date_to']))      { $base->whereDate('requested_at', '<=', $filters['date_to']); }

        // Le tre schede: Da fare · In programma · Archivio
        $todoIds = $this->agendaTodoIds($userId, clone $base);
        $upcomingIds = (clone $base)
            ->whereNotIn('id', $todoIds ?: [0])
            ->whereIn('status', [OneToOneStatus::Pending->value, OneToOneStatus::Rescheduled->value, OneToOneStatus::Accepted->value])
            ->where(fn ($q) => $q->whereNull('requested_at')->orWhere('requested_at', '>', now()))
            ->pluck('id')->all();

        $counts = [
            'todo'     => count($todoIds),
            'upcoming' => count($upcomingIds),
        ];
        $counts['archive'] = (clone $base)->count() - $counts['todo'] - $counts['upcoming'];

        $tab = $request->query('tab');
        if (! in_array($tab, ['todo', 'upcoming', 'archive'], true)) {
            $tab = $counts['todo'] > 0 ? 'todo' : ($counts['upcoming'] > 0 ? 'upcoming' : 'archive');
        }

        $listQuery = (clone $base)->with([
            'requester.memberProfile.city', 'requester.memberProfile.profession',
            'recipient.memberProfile.city', 'recipient.memberProfile.profession',
            'references',
        ]);
        match ($tab) {
            'todo'     => $listQuery->whereIn('id', $todoIds ?: [0])
                ->orderByRaw('requested_at IS NULL')->orderBy('requested_at'),
            'upcoming' => $listQuery->whereIn('id', $upcomingIds ?: [0])
                ->orderByRaw('requested_at IS NULL')->orderBy('requested_at'),
            default    => $listQuery->whereNotIn('id', array_merge($todoIds, $upcomingIds) ?: [0])
                ->orderByDesc(\Illuminate\Support\Facades\DB::raw('COALESCE(requested_at, created_at)')),
        };
        $paginatedRequests = $listQuery->paginate(12)->withQueryString();

        // Persone con cui ho dei 1:1 — solo per il filtro
        $relatedUserIds = OneToOneRequest::query()
            ->where(fn ($q) => $q->where('requester_id', $userId)->orWhere('recipient_id', $userId))
            ->get(['requester_id', 'recipient_id'])
            ->flatMap(fn ($r) => [$r->requester_id, $r->recipient_id])
            ->unique()
            ->filter(fn ($id) => (int) $id !== $userId)
            ->values();

        $filterMembers = User::query()
            ->select(['id', 'name'])
            ->whereKey($relatedUserIds)
            ->orderBy('name')
            ->get();

        return view('one-to-ones.index', [
            'requests'          => $paginatedRequests,
            'tab'               => $tab,
            'counts'            => $counts,
            'todoIds'           => $todoIds,
            'members'           => $filterMembers,
            'selectedMember'    => $selectedMemberId ? User::query()->find($selectedMemberId) : null,
            'filters'           => $filters,
            'hasFilters'        => (bool) collect($filters)->except(['compose'])->filter()->count(),
            'statusOptions'     => OneToOneStatus::options(),
            'availabilitySlots' => AvailabilitySlot::query()
                ->where('user_id', $userId)
                ->orderBy('weekday')->orderBy('starts_at')
                ->get(),
            'weekdayOptions'    => __('oto.weekdays'),
            'guestMeetings'     => GiftMeetings::enabled() ? app(GiftGuests::class)->forMember($userId)->filter->hasUpcomingMeeting() : collect(),
        ]);
    }

    /**
     * Id dei 1:1 che aspettano una mia azione:
     * - richieste a cui devo rispondere (o nuovo orario proposto dall'altra persona);
     * - incontri passati (ultimi 30 giorni) su cui non ho ancora lasciato il feedback.
     *
     * @return array<int, int>
     */
    private function agendaTodoIds(int $userId, \Illuminate\Database\Eloquent\Builder $base): array
    {
        return $base
            ->where(function ($q) use ($userId): void {
                $q->where(fn ($q) => $q->where('status', OneToOneStatus::Pending->value)->where('recipient_id', $userId))
                  ->orWhere(fn ($q) => $q->where('status', OneToOneStatus::Rescheduled->value)
                      ->where(fn ($q) => $q
                          ->where(fn ($q) => $q->whereNotNull('rescheduled_by')->where('rescheduled_by', '<>', $userId))
                          ->orWhere(fn ($q) => $q->whereNull('rescheduled_by')->where('recipient_id', $userId))))
                  ->orWhere(fn ($q) => $q
                      ->whereIn('status', [OneToOneStatus::Accepted->value, OneToOneStatus::Completed->value])
                      ->whereNotNull('requested_at')
                      ->where('requested_at', '<=', now())
                      ->where('requested_at', '>=', now()->subDays(30))
                      ->whereDoesntHave('references', fn ($r) => $r->where('author_id', $userId)));
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Crea nuova richiesta one-to-one.
     * FIX #2: dopo l'invio chiude il modale → redirect al pannello dettaglio.
     * FIX #3: requested_at è opzionale — se mancante rimane NULL (non forziamo now()+2d).
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'recipient_id'     => ['required', 'exists:users,id', 'different:'.$request->user()->id],
            'slot_pick'        => ['nullable', 'string', 'max:40'],
            'requested_at'     => ['nullable', 'date'],
            'meeting_mode'     => ['required_without:slot_pick', 'nullable', Rule::in(['online', 'in_person'])],
            'meeting_link'     => ['nullable', 'url', 'max:500'],
            'meeting_location' => ['nullable', 'string', 'max:255'],
            'goal'             => ['required', 'string', 'max:1000'],
            'pre_notes'        => ['nullable', 'string', 'max:2000'],
        ]);

        if (! \App\Support\PlanAbilities::can(User::find($data['recipient_id']), 'one_to_one')) {
            return back()->withInput()->with('error', __('subscription.other_without', ['ability' => __('subscription.ability_one_to_one')]));
        }

        $booking = app(OneToOneBooking::class);

        // Data scelta dal calendario "Prenota con …": slot dell'ospite + data vera
        $picked = null;
        if (filled($data['slot_pick'] ?? null)) {
            $picked = $booking->parsePick($data['slot_pick'], (int) $data['recipient_id']);
            if (! $picked) {
                return back()->withInput()->with('error', __('oto.error_slot_invalid'));
            }
            $data['meeting_mode'] = $picked['slot']->meeting_mode;
            if ($data['meeting_mode'] === 'in_person' && blank($data['meeting_location'] ?? null)) {
                $data['meeting_location'] = $picked['slot']->location;
            }
        }

        // FIX #3: data/ora facoltativa — null è valido, non sostituire con now()+2d
        $requestedAt  = $picked
            ? $picked['at']
            : (filled($data['requested_at'] ?? null) ? Carbon::parse($data['requested_at']) : null);

        // Niente appuntamenti nel passato (con uno slot verrebbero "confermati" subito)
        if ($requestedAt && $requestedAt->isPast()) {
            return back()->withInput()->with('error', __('one_to_one.error_past_date'));
        }

        $matchingSlot = null;
        $isBookable   = false;

        if ($requestedAt) {
            $matchingSlot = $picked['slot'] ?? $booking->matchingSlot((int) $data['recipient_id'], $data['meeting_mode'], $requestedAt);

            // Gli slot durano un'ora: conflitto se gli incontri si sovrappongono
            $hasConflict = $booking->hasConflict((int) $data['recipient_id'], (int) $request->user()->id, $requestedAt);

            // Un orario scelto dal calendario nel frattempo occupato: non lo trasformiamo
            // in silenzio in una richiesta da confermare, lo diciamo.
            if ($picked && $hasConflict) {
                return back()->withInput()->with('error', __('oto.error_slot_taken'));
            }

            $isBookable = $matchingSlot !== null && ! $hasConflict;
        }

        // Una sola richiesta in attesa per volta verso la stessa persona
        // (la prenotazione diretta su uno slot libero resta sempre possibile)
        $alreadyPending = OneToOneRequest::query()
            ->where('requester_id', $request->user()->id)
            ->where('recipient_id', $data['recipient_id'])
            ->whereIn('status', [OneToOneStatus::Pending->value, OneToOneStatus::Rescheduled->value])
            ->exists();
        if (! $isBookable && $alreadyPending) {
            return back()->withInput()->with('error', __('one_to_one.error_duplicate'));
        }

        $oneToOneRequest = OneToOneRequest::query()->create([
            'requester_id'       => $request->user()->id,
            'recipient_id'       => $data['recipient_id'],
            'availability_slot_id' => $matchingSlot?->id,
            'requested_at'       => $requestedAt,          // FIX #3: null è valido
            'meeting_mode'       => $data['meeting_mode'],
            'meeting_link'       => $data['meeting_link'] ?? null,
            'meeting_location'   => $data['meeting_location'] ?? null,
            'goal'               => $data['goal'],
            'pre_notes'          => $data['pre_notes'] ?? null,
            'status'             => $isBookable ? OneToOneStatus::Accepted : OneToOneStatus::Pending,
        ]);

        $recipient = User::find($data['recipient_id']);
        $oneToOneRequest->load('requester');
        $recipient?->notify(new OneToOneReceivedNotification($oneToOneRequest));

        // K-Meet: se tra i due c'è un match aperto, lo collega a questo 1:1.
        $kmatch = MemberMatch::query()
            ->where('user_id', $request->user()->id)
            ->where('matched_user_id', $data['recipient_id'])
            ->whereNotIn('status', [MemberMatch::STATUS_COMPLETED, MemberMatch::STATUS_DECLINED])
            ->first();
        if ($kmatch) {
            app(KMatchService::class)->linkOneToOne($kmatch, $oneToOneRequest->id);
            if ($request->input('redirect_to') === 'kmatch') {
                return redirect()->route('kmatch.show', $kmatch)->with('success', __('kmatch.booked_done'));
            }
        }

        // Pannello "Prenota con …" → pagina del nuovo 1:1
        if ($request->input('redirect_to') === 'show') {
            return redirect()->route('one-to-ones.show', $oneToOneRequest)
                ->with('success', $isBookable ? __('oto.booked_now') : __('oto.request_sent'));
        }

        // Redirect directory
        if ($request->input('redirect_to') === 'directory') {
            return redirect()->route('directory.index')->with('success',
                $isBookable ? __('one_to_one.booked_directory') : __('one_to_one.sent_directory'));
        }

        // Redirect alla lista: il modale si chiude, il toast mostra il messaggio di conferma.
        $successMessage = $isBookable
            ? __('one_to_one.booked')
            : __('one_to_one.sent');

        return redirect()
            ->route('one-to-ones.index')
            ->with('success', $successMessage);
    }

    /**
     * Aggiorna stato / note / link / proposta variazione orario.
     * FIX #5: stati corretti — solo il destinatario accetta/rifiuta/riprogramma.
     * FIX #6: chiunque dei due può proporre un nuovo orario → stato Rescheduled.
     */
    public function updateStatus(Request $request, OneToOneRequest $oneToOneRequest): RedirectResponse
    {
        $this->authorize('update', $oneToOneRequest);

        $data = $request->validate([
            'status'               => ['nullable', Rule::in(array_column(OneToOneStatus::cases(), 'value'))],
            'confirm_completed'    => ['nullable', 'boolean'],
            'post_notes'           => ['nullable', 'string', 'max:2000'],
            'follow_up_notes'      => ['nullable', 'string', 'max:2000'],
            'private_note'         => ['nullable', 'string', 'max:2000'],
            'meeting_link'         => ['nullable', 'url', 'max:500'],
            'meeting_location'     => ['nullable', 'string', 'max:255'],
            'propose_new_datetime' => ['nullable', 'date'],
            'accept_at'            => ['nullable', 'string', 'max:40'],
            'accept_at_custom'     => ['nullable', 'date'],
            // Referenza
            'ref_content'          => ['nullable', 'string', 'max:2000'],
            'ref_rating'           => ['nullable', 'integer', 'between:1,5'],
            'ref_tags'             => ['nullable', 'array'],
            'ref_tags.*'           => ['string', 'in:'.implode(',', OneToOneReference::availableTags())],
            'ref_is_recommended'   => ['nullable', 'boolean'],
        ]);

        $user        = $request->user();
        $isRecipient = $oneToOneRequest->recipient_id === $user->id;
        $isRequester = $oneToOneRequest->requester_id === $user->id;
        $statusMsg   = 'one-to-one-updated';

        // ── Conferma completamento ────────────────────────────────────────────
        if ($request->boolean('confirm_completed')) {
            if (! $oneToOneRequest->canBeConfirmedBy($user->id)) {
                $reason = $oneToOneRequest->completionConfirmedBy($user->id)
                    ? __('oto.error_already_confirmed')
                    : __('oto.error_confirm_not_accepted');
                return back()->with('error', $reason);
            }
            if ($isRequester) { $oneToOneRequest->requester_completed_at = now(); }
            if ($isRecipient) { $oneToOneRequest->recipient_completed_at = now(); }
            if ($oneToOneRequest->isFullyConfirmed()) {
                $oneToOneRequest->status = OneToOneStatus::Completed;
                $oneToOneRequest->completed_at ??= now();
                $statusMsg = 'one-to-one-completed';
                $oneToOneRequest->save();
                // Notifica l'altra parte: il primo che aveva confermato
                // non saprebbe altrimenti che l'incontro è stato chiuso.
                $otherUserId = $isRequester ? $oneToOneRequest->recipient_id : $oneToOneRequest->requester_id;
                $otherUser   = User::find($otherUserId);
                $otherUser?->notify(new OneToOneStatusChangedNotification($oneToOneRequest, OneToOneStatus::Completed, $user->name));
            } else {
                $statusMsg = 'one-to-one-completion-confirmed';
                $oneToOneRequest->save();
            }
        }

        // ── Accetta / Rifiuta ────────────────────────────────────────────────
        // Pending      → risponde il destinatario.
        // Rescheduled  → risponde la CONTROPARTE di chi ha proposto la variazione.
        //                Se l'altro conferma, l'incontro è subito Accettato: non si
        //                attende un'ulteriore conferma di chi ha proposto l'orario.
        if (isset($data['status']) && in_array($data['status'], [
            OneToOneStatus::Accepted->value,
            OneToOneStatus::Declined->value,
        ], true)) {
            if (! $oneToOneRequest->canRespondTo($user->id)) {
                return back()->with('error', __('oto.error_cannot_respond'));
            }
            // Accettare una richiesta senza data vuol dire scegliere il giorno
            if ($data['status'] === OneToOneStatus::Accepted->value && $oneToOneRequest->requested_at === null) {
                $booking = app(OneToOneBooking::class);
                $at = null;
                if (blank($data['accept_at'] ?? null) && filled($data['accept_at_custom'] ?? null)) {
                    $data['accept_at'] = $data['accept_at_custom'];
                }
                if (filled($data['accept_at'] ?? null)) {
                    $picked = $booking->parsePick($data['accept_at'], (int) $user->id);
                    $at = $picked['at'] ?? null;
                    if (! $at) {
                        try {
                            $at = Carbon::parse($data['accept_at']);
                        } catch (\Throwable) {
                            $at = null;
                        }
                    }
                }
                if (! $at) {
                    return redirect()->route('one-to-ones.show', $oneToOneRequest)->with('error', __('oto.error_choose_day'));
                }
                if ($at->isPast()) {
                    return redirect()->route('one-to-ones.show', $oneToOneRequest)->with('error', __('one_to_one.error_past_date'));
                }
                if ($booking->hasConflict((int) $oneToOneRequest->requester_id, (int) $oneToOneRequest->recipient_id, $at, $oneToOneRequest->id)) {
                    return redirect()->route('one-to-ones.show', $oneToOneRequest)->with('error', __('oto.error_slot_taken'));
                }
                $oneToOneRequest->requested_at = $at;
            }
            $oneToOneRequest->status = OneToOneStatus::from($data['status']);
            // Variazione orario chiusa: azzera il proponente.
            $oneToOneRequest->rescheduled_by = null;
            $oneToOneRequest->save();

            // Notifica l'altra parte (può essere il mittente o il destinatario).
            $otherUserId = $isRecipient ? $oneToOneRequest->requester_id : $oneToOneRequest->recipient_id;
            $otherUser   = User::find($otherUserId);
            $otherUser?->notify(new OneToOneStatusChangedNotification($oneToOneRequest, $oneToOneRequest->status, $user->name));
        }

        // ── Note post-incontro (solo destinatario) ───────────────────────────
        if ($isRecipient && array_key_exists('post_notes', $data)) {
            $oneToOneRequest->post_notes = $data['post_notes'];
            $oneToOneRequest->save();
        }

        // ── Il mittente annulla ───────────────────────────────────────────────
        // Annullamento: lo possono fare entrambi (anche chi riceve un incontro
        // confermato in automatico su uno slot); la richiesta ancora in attesa
        // il destinatario la rifiuta invece di annullarla.
        if (($data['status'] ?? null) === OneToOneStatus::Cancelled->value) {
            if ($oneToOneRequest->status === OneToOneStatus::Completed) {
                return back()->with('error', __('one_to_one.error_completed'));
            }
            if (! $oneToOneRequest->canBeCancelledBy($user->id)) {
                return back()->with('error', __('one_to_one.error_cannot_cancel'));
            }
            $oneToOneRequest->fill(['status' => OneToOneStatus::Cancelled])->save();
            $otherUser = User::find($isRequester ? $oneToOneRequest->recipient_id : $oneToOneRequest->requester_id);
            $otherUser?->notify(new OneToOneStatusChangedNotification($oneToOneRequest, OneToOneStatus::Cancelled, $user->name));

            return back()->with('status', 'one-to-one-cancelled')->with('success', __('one_to_one.cancelled'));
        }

        // ── Aggiorna link/luogo meeting (mittente) ───────────────────────────
        if ($isRequester) {
            if ($oneToOneRequest->meeting_mode === 'online' && array_key_exists('meeting_link', $data)) {
                $oneToOneRequest->meeting_link = $data['meeting_link'] ?: null;
                $oneToOneRequest->save();
            }
            if ($oneToOneRequest->meeting_mode === 'in_person' && array_key_exists('meeting_location', $data)) {
                $oneToOneRequest->meeting_location = $data['meeting_location'] ?: null;
                $oneToOneRequest->save();
            }
        }

        // ── FIX #6: proposta variazione orario (entrambe le parti) ──────────
        // Chiunque dei due può proporre un nuovo datetime → stato diventa Rescheduled
        // e l'altro riceve notifica per confermare/rifiutare.
        if (filled($data['propose_new_datetime'] ?? null) && Carbon::parse($data['propose_new_datetime'])->isPast()) {
            return back()->with('error', __('one_to_one.error_past_date'));
        }

        if (filled($data['propose_new_datetime'] ?? null)
            && ! in_array($oneToOneRequest->status, [OneToOneStatus::Completed, OneToOneStatus::Cancelled], true)
            && ! $oneToOneRequest->completionStarted()
        ) {
            $newDt = Carbon::parse($data['propose_new_datetime']);
            $oneToOneRequest->requested_at  = $newDt;
            $oneToOneRequest->status        = OneToOneStatus::Rescheduled;
            $oneToOneRequest->rescheduled_by = $user->id; // chi propone; confermerà la controparte
            $oneToOneRequest->save();
            $statusMsg = 'one-to-one-rescheduled';

            // Notifica la controparte
            $otherUserId = $isRequester ? $oneToOneRequest->recipient_id : $oneToOneRequest->requester_id;
            $otherUser   = User::find($otherUserId);
            $otherUser?->notify(new OneToOneStatusChangedNotification($oneToOneRequest, OneToOneStatus::Rescheduled, $user->name));
        }

        // ── Follow-up notes (mittente) ────────────────────────────────────────
        if ($isRequester && array_key_exists('follow_up_notes', $data)) {
            $content = trim((string) ($data['follow_up_notes'] ?? ''));
            if ($content === '') {
                $oneToOneRequest->followUps()->delete();
            } else {
                OneToOneFollowup::query()->updateOrCreate(
                    ['one_to_one_request_id' => $oneToOneRequest->id],
                    ['content' => $content, 'follow_up_at' => now()]
                );
            }
        }

        // ── Nota privata (entrambi) ───────────────────────────────────────────
        if (array_key_exists('private_note', $data)) {
            $note = trim((string) ($data['private_note'] ?? ''));
            if ($note === '') {
                OneToOneNote::query()
                    ->where('one_to_one_request_id', $oneToOneRequest->id)
                    ->where('user_id', $user->id)
                    ->where('type', 'private')
                    ->delete();
            } else {
                OneToOneNote::query()->updateOrCreate(
                    ['one_to_one_request_id' => $oneToOneRequest->id, 'user_id' => $user->id, 'type' => 'private'],
                    ['note' => $note]
                );
            }
        }

        // ── Referenza (solo quando completato, una per partecipante) ─────────
        if ($oneToOneRequest->status === OneToOneStatus::Completed
            && (filled($data['ref_content'] ?? null)
                || filled($data['ref_rating'] ?? null)
                || ! empty($data['ref_tags'])
                || isset($data['ref_is_recommended']))
        ) {
            $recipientId = $isRequester ? $oneToOneRequest->recipient_id : $oneToOneRequest->requester_id;
            OneToOneReference::updateOrCreate(
                [
                    'one_to_one_request_id' => $oneToOneRequest->id,
                    'author_id'             => $user->id,
                ],
                [
                    'recipient_id'   => $recipientId,
                    'content'        => trim((string) ($data['ref_content'] ?? '')),
                    'rating'         => $data['ref_rating'] ?? null,
                    'tags'           => $data['ref_tags'] ?? [],
                    'is_recommended' => isset($data['ref_is_recommended']) ? (bool) $data['ref_is_recommended'] : null,
                ]
            );
            $statusMsg = 'one-to-one-reference-saved';
        }

        return back()->with('status', $statusMsg)->with('success',
            match ($statusMsg) {
                'one-to-one-completed'            => __('oto.flash_completed'),
                'one-to-one-completion-confirmed' => __('oto.flash_completion_confirmed'),
                'one-to-one-rescheduled'          => __('oto.flash_rescheduled'),
                'one-to-one-reference-saved'      => __('oto.feedback_saved'),
                default => __('oto.flash_saved'),
            }
        );
    }

    /**
     * Salva uno slot di disponibilità settimanale.
     * FIX #4: slot di esattamente 1 ora — ends_at calcolato automaticamente.
     */
    public function storeAvailability(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'weekday'      => ['required', 'integer', 'between:1,7'],
            'starts_at'    => ['required', 'date_format:H:i'],
            'meeting_mode' => ['required', Rule::in(['online', 'in_person'])],
            'location'     => ['nullable', 'string', 'max:255'],
        ]);

        // FIX #4: lo slot dura sempre esattamente 1 ora
        $endsAt = Carbon::createFromFormat('H:i', $data['starts_at'])->addHour()->format('H:i');

        AvailabilitySlot::query()->create([
            'user_id'      => $request->user()->id,
            'weekday'      => $data['weekday'],
            'starts_at'    => $data['starts_at'],
            'ends_at'      => $endsAt,
            'timezone'     => config('app.timezone', 'Europe/Rome'),
            'meeting_mode' => $data['meeting_mode'],
            'location'     => $data['location'] ?? null,
            'is_active'    => true,
        ]);

        return back()->with('status', 'availability-created')->with('success', __('oto.flash_slot_added'));
    }

    public function destroyAvailability(Request $request, AvailabilitySlot $availabilitySlot): RedirectResponse
    {
        $this->authorize('deleteSlot', $availabilitySlot);
        $availabilitySlot->delete();
        return back()->with('status', 'availability-deleted')->with('success', __('oto.flash_slot_removed'));
    }

    /**
     * Ricerca AJAX membri del pianeta attivo — max 20 risultati, senza availability slots.
     */
    public function searchMembers(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '';
        $activePlanetId = $request->user()->memberProfile?->active_chapter_id;

        if (! $activePlanetId && app(\App\Services\PlanetMembership::class)->isLeftOut($request->user())) {
            return response()->json([]);
        }

        $users = User::query()
            ->select(['id', 'name', 'email'])
            ->with([
                'memberProfile:user_id,city_id,company_name',
                'memberProfile.city:id,name',
            ])
            ->whereKeyNot($request->user()->id)
            ->whereHas('memberProfile', fn ($mq) => $mq->where('is_active', true))
            ->when($activePlanetId, fn ($mq) =>
                $mq->whereHas('planets', fn ($p) => $p->where('chapters.id', $activePlanetId))
            )
            ->when($q, fn ($mq) =>
                $mq->where(fn ($n) => $n
                    ->where('name', 'like', '%'.$q.'%')
                    ->orWhereHas('memberProfile', fn ($p) => $p->where('company_name', 'like', '%'.$q.'%'))
                )
            )
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn ($user) => [
                'id'      => $user->id,
                'name'    => $user->name,
                'url'     => route('one-to-ones.book', ['user' => $user->id, 'da' => 'agenda']),
                'company' => $user->memberProfile?->company_name,
                'city'    => $user->memberProfile?->city?->name,
            ]);

        return response()->json($users);
    }

    /**
     * Restituisce gli availability slots attivi di un membro — chiamata AJAX alla selezione.
     */
    public function memberSlots(Request $request, User $user): JsonResponse
    {
        $slots = AvailabilitySlot::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('weekday')
            ->orderBy('starts_at')
            ->get(['id', 'weekday', 'starts_at', 'ends_at', 'meeting_mode', 'location'])
            ->map(fn ($slot) => [
                'id'           => $slot->id,
                'weekday'      => $slot->weekday,
                'starts_at'    => substr($slot->starts_at, 0, 5),
                'ends_at'      => substr($slot->ends_at, 0, 5),
                'meeting_mode' => $slot->meeting_mode,
                'location'     => $slot->location,
            ]);

        return response()->json($slots);
    }
}
