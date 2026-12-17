<?php

namespace App\Services\OneToOne;

use App\Enums\OneToOneStatus;
use App\Models\OneToOneReference;
use App\Models\OneToOneRequest;
use App\Models\Referral;

/**
 * Il percorso di un 1:1 visto da un partecipante:
 * Richiesta → Confermato → Incontro fatto → Feedback → Referenza,
 * più la "prossima azione" da mettere in evidenza.
 */
class OneToOneJourney
{
    public const STEPS = ['request', 'confirmed', 'met', 'feedback', 'referral'];

    /**
     * @return array{
     *   steps: array<int, array{key:string, state:string}>,
     *   next: string,
     *   stopped: ?string,
     *   my_ref: ?OneToOneReference,
     *   their_ref: ?OneToOneReference,
     *   referral_done: bool
     * }
     */
    public function for(OneToOneRequest $oto, int $userId): array
    {
        $oto->loadMissing('references');
        $status = $oto->status;
        $otherId = (int) $oto->requester_id === $userId ? (int) $oto->recipient_id : (int) $oto->requester_id;

        $myRef = $oto->references->firstWhere('author_id', $userId);
        $theirRef = $oto->references->firstWhere('author_id', $otherId);
        $referralDone = $myRef !== null && $this->referralAfter($oto, $userId, $otherId);

        $stopped = in_array($status, [OneToOneStatus::Declined, OneToOneStatus::Cancelled, OneToOneStatus::Expired], true)
            ? $status->value
            : null;

        $confirmed = in_array($status, [OneToOneStatus::Accepted, OneToOneStatus::Completed], true) || $oto->completionStarted();
        $met = $status === OneToOneStatus::Completed || $oto->completionConfirmedBy($userId);

        $done = [
            'request'   => $status !== OneToOneStatus::Pending,
            'confirmed' => $confirmed && $status !== OneToOneStatus::Rescheduled,
            'met'       => $met,
            'feedback'  => $myRef !== null,
            'referral'  => $referralDone,
        ];
        $skipped = ['referral' => $myRef !== null && $myRef->opportunity === false && ! $referralDone];

        $next = $this->nextAction($oto, $userId, $stopped, $myRef, $referralDone);

        $steps = [];
        $currentSet = false;
        foreach (self::STEPS as $key) {
            if ($done[$key]) {
                $state = 'done';
            } elseif ($skipped[$key] ?? false) {
                $state = 'skipped';
            } elseif ($stopped === null && ! $currentSet) {
                $state = 'current';
                $currentSet = true;
            } else {
                $state = 'todo';
            }
            $steps[] = ['key' => $key, 'state' => $state];
        }

        return [
            'steps'         => $steps,
            'next'          => $next,
            'stopped'       => $stopped,
            'my_ref'        => $myRef,
            'their_ref'     => $theirRef,
            'referral_done' => $referralDone,
        ];
    }

    /** Si può lasciare il feedback (che conferma anche l'incontro)? */
    public function canGiveFeedback(OneToOneRequest $oto, int $userId): bool
    {
        if (! in_array($userId, [(int) $oto->requester_id, (int) $oto->recipient_id], true)) {
            return false;
        }

        return $oto->status === OneToOneStatus::Completed
            || ($oto->status === OneToOneStatus::Accepted && $oto->meetingTimeReached());
    }

    /** Ha ancora qualcosa da fare dopo l'incontro (conferma o feedback)? */
    public function needsFollowup(OneToOneRequest $oto, int $userId): bool
    {
        if (! $this->canGiveFeedback($oto, $userId)) {
            return false;
        }
        $oto->loadMissing('references');

        return $oto->references->firstWhere('author_id', $userId) === null;
    }

    private function nextAction(OneToOneRequest $oto, int $userId, ?string $stopped, ?OneToOneReference $myRef, bool $referralDone): string
    {
        if ($stopped !== null) {
            return 'closed';
        }

        return match (true) {
            in_array($oto->status, [OneToOneStatus::Pending, OneToOneStatus::Rescheduled], true)
                => $oto->canRespondTo($userId) ? 'respond' : 'waiting',
            $oto->status === OneToOneStatus::Accepted && ! $oto->meetingTimeReached()
                => $oto->meeting_mode === 'online' ? 'join' : 'meet',
            $myRef === null => 'feedback',
            $myRef->opportunity === true && ! $referralDone => 'referral',
            default => 'done',
        };
    }

    private function referralAfter(OneToOneRequest $oto, int $userId, int $otherId): bool
    {
        $since = ($oto->requested_at ?? $oto->created_at)?->copy()->subDay();

        return Referral::query()
            ->where('sender_id', $userId)
            ->where(fn ($q) => $q->where('recipient_id', $otherId)->orWhere('client_user_id', $otherId))
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->exists();
    }
}
