<?php

namespace App\Services\KMatch;

use App\Models\GiftInvite;
use App\Models\MemberIntroduction;
use App\Models\User;
use App\Notifications\GiftMeetingNotification;
use App\Services\Features;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * "Regala un incontro" (flag gift_meeting): un invito a chi non è iscritto, con il nome di un
 * membro che potrebbe conoscere. Il membro decide prima se si può fare il suo nome.
 * Il sito non scrive mai alla persona invitata.
 */
class GiftMeetings
{
    public const FLAG = 'gift_meeting';

    /** Richieste in corso per chi invita e per chi deve rispondere. */
    private const MAX_OPEN = 5;
    private const MAX_WAITING = 3;

    /** Chi non si iscrive entro questi giorni viene cancellato dall'elenco. */
    private const KEEP_DAYS = 90;

    public function __construct(
        private readonly KMatchPresentations $presentations,
        private readonly KMatchService $kmatch,
    ) {}

    public static function enabled(): bool
    {
        return KMatchService::enabled() && Features::enabled(self::FLAG);
    }

    /** @return Collection<int,User> i miei contatti a cui posso chiederlo */
    public function members(int $me): Collection
    {
        $people = $this->presentations->candidates($me);
        $audience = Features::audienceUserIds(self::FLAG);

        return $audience === null ? $people : $people->whereIn('id', $audience)->values();
    }

    /** Perché non si può chiedere (chiave di traduzione), null = si può. */
    public function problem(int $me, int $memberId): ?string
    {
        $recent = now()->subDays(GiftInvite::OPEN_DAYS);

        return match (true) {
            ! $this->members($me)->contains('id', $memberId) => 'unknown',
            // I no contano come le attese, altrimenti si capirebbe chi ha rifiutato
            GiftInvite::query()->where('user_id', $me)->where('status', '!=', GiftInvite::ACCEPTED)
                ->where('created_at', '>=', $recent)->count() >= self::MAX_OPEN => 'too_many',
            GiftInvite::query()->waitingFor($memberId)->count() >= self::MAX_WAITING => 'busy',
            default => null,
        };
    }

    public function ask(User $me, int $memberId, string $guestName, string $guestJob, string $reason): GiftInvite
    {
        $invite = GiftInvite::query()->create([
            'user_id' => $me->id, 'member_id' => $memberId, 'guest_name' => $guestName, 'guest_job' => $guestJob,
            'reason' => $reason, 'token' => Str::random(24), 'status' => GiftInvite::PENDING,
        ]);
        $this->kmatch->notifyUser($memberId, new GiftMeetingNotification($invite, GiftMeetingNotification::ASKED));

        return $invite;
    }

    public function answer(GiftInvite $invite, bool $accept): void
    {
        $invite->update(['status' => $accept ? GiftInvite::ACCEPTED : GiftInvite::DECLINED, 'answered_at' => now()]);
        if ($accept) {
            $this->kmatch->notifyUser((int) $invite->user_id, new GiftMeetingNotification($invite, GiftMeetingNotification::ACCEPTED));
        }
    }

    /** Il messaggio pronto: con il nome del membro solo dopo il suo sì. */
    public function message(GiftInvite $invite): string
    {
        $member = $invite->member;
        $named = $invite->status === GiftInvite::ACCEPTED && $member;

        return __($named ? 'gift_meeting.message_named' : 'gift_meeting.message', [
            'guest'  => $invite->guest_name,
            'member' => $named ? $member->name : '',
            'job'    => $named ? (($job = $member->memberProfile?->professions->first()?->name) ? ' (' . $job . ')' : '') : '',
            'link'   => $this->link($invite),
            'name'   => Str::before(trim((string) $invite->user?->name), ' '),
        ]);
    }

    public function link(GiftInvite $invite): string
    {
        return route('register', ['ref' => $invite->user->ensureReferralCode(), 'regalo' => $invite->token]);
    }

    /** La persona invitata si è iscritta dal link. Non dipende da auth(): chi si registra non è ancora collegato. */
    public function joined(User $guest, User $inviter, string $token): void
    {
        if (! Features::isOn(self::FLAG)) {
            return;
        }
        $invite = GiftInvite::query()->where('token', $token)->where('user_id', $inviter->id)->whereNull('joined_at')->first();
        if (! $invite) {
            return;
        }
        $invite->update(['guest_user_id' => $guest->id, 'joined_at' => now()]);
        if ($invite->status === GiftInvite::ACCEPTED) {
            $this->kmatch->notifyUser((int) $inviter->id, new GiftMeetingNotification($invite, GiftMeetingNotification::JOINED));
        }
    }

    /** L'iscritto che adesso posso davvero presentare al membro che aveva detto sì, se c'è. */
    public function readyToPresent(int $me): ?GiftInvite
    {
        if (! KMatchPresentations::enabled()) {
            return null;
        }

        return GiftInvite::query()->with(['guest', 'member'])->where('user_id', $me)->where('status', GiftInvite::ACCEPTED)
            ->whereNotNull('guest_user_id')->where('joined_at', '>=', now()->subDays(60))->oldest('joined_at')->get()
            ->first(fn (GiftInvite $i) => $this->canPresent($i));
    }

    public function canPresent(GiftInvite $invite): bool
    {
        return KMatchPresentations::enabled() && $invite->status === GiftInvite::ACCEPTED && $invite->guest_user_id !== null
            && ! MemberIntroduction::query()->where('introducer_id', $invite->user_id)
                ->whereIn('requester_id', [$invite->guest_user_id, $invite->member_id])
                ->whereIn('target_id', [$invite->guest_user_id, $invite->member_id])->exists()
            && $this->presentations->problem((int) $invite->user_id, (int) $invite->guest_user_id, (int) $invite->member_id) === null;
    }

    /** Ogni giorno: i dati di chi non si è iscritto non restano oltre tre mesi. */
    public function prune(): int
    {
        return GiftInvite::query()->whereNull('joined_at')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }
}
