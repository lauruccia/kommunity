<?php

namespace App\Services;

use App\Enums\OneToOneStatus;
use App\Models\Event;
use App\Models\EventAcquaintance;
use App\Models\GiftInvite;
use App\Models\KMatchHelpReply;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\OneToOneCommitment;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Services\KMatch\EventAcquaintances;
use App\Services\KMatch\GiftGuests;
use App\Services\KMatch\GiftMeetings;
use App\Services\KMatch\KMatchHelp;
use App\Services\KMatch\KMatchPresentations;
use App\Services\KMatch\KMatchService;
use App\Services\KMatch\QuickSetup;
use App\Services\KMatch\ReturnFavor;
use App\Services\OneToOne\OneToOneCommitments;
use App\Support\PlanAbilities;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * "La tua prossima mossa" in dashboard (flag dashboard_next_move): una sola cosa da fare.
 * Prima le persone che aspettano una risposta, poi gli impegni presi, poi il resto.
 * Ogni voce esiste solo se la sua funzione è accesa.
 */
class NextMove
{
    public const FLAG = 'dashboard_next_move';

    /** Oltre questi giorni una richiesta senza risposta non è più "la prossima mossa". */
    private const FRESH_DAYS = 30;

    public function __construct(
        private readonly QuickSetup $setup,
        private readonly EventAcquaintances $acquaintances,
        private readonly ReturnFavor $favors,
        private readonly GiftMeetings $gifts,
        private readonly GiftGuests $giftGuests,
        private readonly MonthlyMeeting $meeting,
    ) {}

    public static function enabled(): bool
    {
        return Features::enabled(self::FLAG);
    }

    /**
     * @param Collection<int,OneToOneRequest> $toAnswer 1:1 a cui questa persona deve rispondere
     * @return array{key:string, icon:string, title:string, text:string, cta:string, url:string}
     */
    public function for(User $user, Collection $toAnswer, int $unreadMessages): array
    {
        $me = (int) $user->id;

        // Una alla volta: la successiva si calcola solo se questa non c'è, o se il piano non la include
        $steps = [
            fn () => $this->oneToOneToAnswer($me, $toAnswer),
            fn () => $this->presentation($me),
            fn () => $this->introductionRequest($me),
            fn () => $this->helpRequest($me),
            fn () => $this->giftRequest($me),
            fn () => $this->giftTimes($me),
            fn () => $this->oneToOneToConfirm($me),
            fn () => $this->commitmentToCheck($me),
            fn () => $this->commitmentDue($me),
            fn () => $this->eventAcquaintance($me),
            fn () => $this->giftToPresent($me),
            fn () => $this->favor($me),
            fn () => $this->quickSetup($user),
            fn () => $this->monthlyMeeting($user),
            fn () => $this->openMatch($me),
            fn () => $this->unread($unreadMessages),
        ];
        foreach ($steps as $step) {
            $move = $step();
            if ($move && ! PlanAbilities::blockedByPath($user, $move['url'])) {
                return $move;
            }
        }

        return $this->allDone();
    }

    private function oneToOneToAnswer(int $me, Collection $toAnswer): ?array
    {
        // Prima chi aspetta da più tempo
        $oto = $toAnswer->sortBy('created_at')->first();

        return $oto ? $this->move('oto_answer', '🤝', route('one-to-ones.show', $oto->id), [
            'name' => $this->name($oto->counterpartFor($me)),
            'when' => $oto->requested_at?->translatedFormat('l j F, H:i') ?? __('dashboard.date_tbd'),
        ]) : null;
    }

    private function presentation(int $me): ?array
    {
        $intro = KMatchPresentations::enabled()
            ? MemberIntroduction::query()->waitingFor($me)->with(['requester', 'target', 'introducer'])->oldest()->first()
            : null;

        return $intro ? $this->move('presentation', '👋', route('kmatch.introductions'), [
            'name' => $this->name($intro->introducer), 'other' => $this->name($intro->otherFor($me)),
        ]) : null;
    }

    private function introductionRequest(int $me): ?array
    {
        $intro = KMatchService::enabled()
            ? MemberIntroduction::query()->where('introducer_id', $me)->where('status', MemberIntroduction::PENDING)
                ->where('created_at', '>=', now()->subDays(self::FRESH_DAYS))->with(['requester', 'target'])->oldest()->first()
            : null;

        return $intro ? $this->move('introduce', '👋', route('kmatch.introductions'), [
            'name' => $this->name($intro->requester), 'other' => $this->name($intro->target),
        ]) : null;
    }

    private function helpRequest(int $me): ?array
    {
        $reply = KMatchHelp::enabled()
            ? KMatchHelpReply::query()->waitingFor($me)->with('request.user')->oldest()->first()
            : null;

        return $reply ? $this->move('help', '💡', route('kmatch.help'), [
            'name' => $this->name($reply->request->user), 'need' => $reply->request->need,
        ]) : null;
    }

    private function oneToOneToConfirm(int $me): ?array
    {
        $oto = OneToOneRequest::query()->with(['requester', 'recipient'])
            ->where(fn ($q) => $q->where('requester_id', $me)->orWhere('recipient_id', $me))
            ->whereIn('status', [OneToOneStatus::Accepted->value, OneToOneStatus::Completed->value])
            // Un'ora dopo l'inizio: l'incontro è finito
            ->whereBetween('requested_at', [now()->subDays(self::FRESH_DAYS), now()->subHour()])
            ->whereDoesntHave('references', fn ($q) => $q->where('author_id', $me))
            ->latest('requested_at')->first();

        return $oto ? $this->move('oto_confirm', '✅', route('one-to-ones.show', $oto->id) . '#feedback', [
            'name' => $this->name($oto->counterpartFor($me)), 'when' => $oto->requested_at->translatedFormat('j F'),
        ]) : null;
    }

    /** Il primo passo che qualcuno aveva promesso a me: è successo? */
    private function commitmentToCheck(int $me): ?array
    {
        $step = OneToOneCommitments::enabled()
            ? OneToOneCommitment::query()->with('author')->where('recipient_id', $me)->whereNull('outcome')
                ->whereBetween('due_on', [today()->subDays(self::FRESH_DAYS), today()->subDay()->endOfDay()])->oldest('due_on')->first()
            : null;

        return $step ? $this->move('step_check', '🔎', route('one-to-ones.commitments'), [
            'name' => $this->name($step->author), 'step' => $step->text,
        ]) : null;
    }

    /** Il primo passo che ho promesso io, quando scade oggi o domani. */
    private function commitmentDue(int $me): ?array
    {
        $step = OneToOneCommitments::enabled()
            ? OneToOneCommitment::query()->with('recipient')->where('author_id', $me)->whereNull('outcome')
                ->whereBetween('due_on', [today(), today()->addDay()->endOfDay()])->oldest('due_on')->first()
            : null;

        return $step ? $this->move('step_due', '⏰', route('one-to-ones.commitments'), [
            'name' => $this->name($step->recipient), 'step' => $step->text, 'when' => $step->due_on->translatedFormat('l j F'),
        ]) : null;
    }

    private function eventAcquaintance(int $me): ?array
    {
        if (! EventAcquaintances::enabled()) {
            return null;
        }
        $asked = EventAcquaintance::query()->where('other_id', $me)->where('met', true)
            ->where('created_at', '>=', now()->subDays(EventAcquaintances::OPEN_DAYS + 7))->oldest()->pluck('event_id')->unique();
        foreach (Event::query()->whereKey($asked)->get() as $event) {
            $row = $this->acquaintances->list($event, $me)->firstWhere('state', 'asked');
            if ($row) {
                return $this->move('event_met', '🎟️', route('events.show', $event) . '#conosciuti', [
                    'name' => $this->name($row['user']), 'event' => $event->title,
                ]);
            }
        }

        return null;
    }

    /** Qualcuno chiede se può fare il mio nome a una persona non iscritta. */
    private function giftRequest(int $me): ?array
    {
        $invite = GiftMeetings::enabled() ? GiftInvite::query()->waitingFor($me)->with('user')->oldest()->first() : null;

        return $invite ? $this->move('gift_ask', '🎁', route('gift-meetings.index'), [
            'name' => $this->name($invite->user), 'guest' => $invite->guest_name, 'job' => $invite->guest_job,
        ]) : null;
    }

    /** Una persona invitata ha proposto degli orari per incontrarmi. */
    private function giftTimes(int $me): ?array
    {
        $invite = GiftMeetings::enabled() ? $this->giftGuests->forMember($me)->first(fn (GiftInvite $i) => GiftGuests::proposals($i)->isNotEmpty()) : null;

        return $invite ? $this->move('gift_times', '🎁', route('gift-meetings.index'), [
            'guest' => $invite->firstName(), 'job' => $invite->guest_job, 'name' => $this->name($invite->user),
        ]) : null;
    }

    /** La persona che avevo invitato si è iscritta: adesso la presentazione si può fare. */
    private function giftToPresent(int $me): ?array
    {
        $invite = GiftMeetings::enabled() ? $this->gifts->readyToPresent($me) : null;

        return $invite ? $this->move('gift_present', '🎁', route('kmatch.introductions', ['prima' => $invite->guest_user_id, 'seconda' => $invite->member_id]), [
            'name' => $this->name($invite->guest), 'other' => $this->name($invite->member),
        ]) : null;
    }

    private function favor(int $me): ?array
    {
        $favor = ReturnFavor::enabled() ? $this->favors->owed($me)->first() : null;

        return $favor ? $this->move('favor_' . $favor['kind'], '🔄', route('kmatch.favors'), [
            'name' => $this->name($favor['user']), 'about' => $favor['about'],
        ]) : null;
    }

    private function monthlyMeeting(User $user): ?array
    {
        $event = $this->meeting->toAnswer($user);

        return $event ? $this->move('monthly_meeting', '🗓️', route('events.show', $event), [
            'event' => $event->title, 'when' => $event->starts_at->translatedFormat('l j F, H:i'),
        ]) : null;
    }

    private function quickSetup(User $user): ?array
    {
        $count = count($this->setup->toAsk($user));

        return $count ? $this->move('quick_setup', '⚡', route('kmatch.quick-setup'), [], $count) : null;
    }

    private function openMatch(int $me): ?array
    {
        // Con un 1:1 già chiesto non c'è più niente da decidere sul match
        $match = KMatchService::enabled()
            ? MemberMatch::query()->where('user_id', $me)->open()->whereNull('one_to_one_request_id')
                ->whereHas('matchedUser')->with('matchedUser')->latest()->first()
            : null;

        return $match ? $this->move('match', '✨', route('kmatch.show', $match), [
            'name' => $this->name($match->matchedUser), 'score' => $match->score,
        ]) : null;
    }

    private function unread(int $count): ?array
    {
        return $count > 0 ? $this->move('unread', '💬', route('conversations.index', ['filter' => 'unread']), [], $count) : null;
    }

    private function allDone(): array
    {
        return KMatchService::enabled()
            ? $this->move('done', '🌿', route('kmatch.discover'))
            : $this->move('done_members', '🌿', route('directory.index'));
    }

    private function move(string $key, string $icon, string $url, array $params = [], int $count = 1): array
    {
        $params = array_map(fn ($value) => is_string($value) ? Str::limit($value, 140) : $value, $params) + ['n' => $count];

        return [
            'key'   => $key,
            'icon'  => $icon,
            'url'   => $url,
            'title' => trans_choice("next_move.{$key}_title", $count, $params),
            'text'  => trans_choice("next_move.{$key}_text", $count, $params),
            'cta'   => __("next_move.{$key}_cta"),
        ];
    }

    private function name(?User $user): string
    {
        return $user?->name ?? '—';
    }
}
