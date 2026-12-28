<?php

namespace App\Services\KMatch;

use App\Models\GiftEmailBlock;
use App\Models\GiftInvite;
use App\Models\MemberIntroduction;
use App\Models\User;
use App\Notifications\GiftGuestNotification;
use App\Notifications\GiftMeetingNotification;
use App\Services\Features;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * "Regala un incontro" (flag gift_meeting), parte dei membri: la richiesta, il sì del membro e l'invio.
 * La persona non iscritta riceve un'email solo dopo quel sì. La sua pagina è in GiftGuests.
 */
class GiftMeetings
{
    public const FLAG = 'gift_meeting';

    /** Richieste in corso per chi invita e per chi deve rispondere. */
    private const MAX_OPEN = 5;
    private const MAX_WAITING = 3;

    /** Dopo questi inviti senza risposta, o un "non mi interessa", lo stesso indirizzo resta fermo. */
    private const MAX_UNANSWERED = 2;
    private const REST_MONTHS = 6;

    public function __construct(
        private readonly KMatchPresentations $presentations,
        private readonly KMatchService $kmatch,
        private readonly GiftGuests $guests,
    ) {}

    public static function enabled(): bool
    {
        return KMatchService::enabled() && Features::enabled(self::FLAG);
    }

    /** Quanti giorni vale il link della persona invitata. */
    public static function days(): int
    {
        return min(90, max(8, (int) (Features::settings(self::FLAG)['giorni'] ?? 30)));
    }

    /** Impronta dell'indirizzo: basta per i limiti anche dopo aver cancellato l'email. */
    public static function hash(string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'));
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
        // I no contano come le attese, altrimenti si capirebbe chi ha rifiutato
        $asked = GiftInvite::query()->where('user_id', $me)->where('status', '!=', GiftInvite::ACCEPTED)
            ->where('created_at', '>=', now()->subDays(GiftInvite::OPEN_DAYS))->count();

        return match (true) {
            ! $this->members($me)->contains('id', $memberId) => 'unknown',
            $asked + GiftInvite::query()->where('user_id', $me)->open()->count() >= self::MAX_OPEN => 'too_many',
            GiftInvite::query()->waitingFor($memberId)->count() >= self::MAX_WAITING => 'busy',
            default => null,
        };
    }

    /**
     * A questo indirizzo si può scrivere? Il motivo del no non si dice a chi invita:
     * direbbe che un altro membro l'ha già invitata o che la persona non vuole email.
     */
    public function canWriteTo(string $email): bool
    {
        $hash = self::hash($email);
        $same = fn () => GiftInvite::query()->where('email_hash', $hash);
        $since = now()->subMonths(self::REST_MONTHS);

        return ! GiftEmailBlock::query()->where('email_hash', $hash)->exists()
            && ! $same()->open()->exists()
            && ! $same()->where('status', '!=', GiftInvite::ACCEPTED)->whereNull('closed_at')
                ->where('created_at', '>=', now()->subDays(GiftInvite::OPEN_DAYS))->exists()
            && ! $same()->where('closed_by', GiftInvite::BY_GUEST)->where('closed_at', '>=', $since)->exists()
            && $same()->whereNull('meeting_at')->whereNull('joined_at')->where('invited_at', '>=', $since)->count() < self::MAX_UNANSWERED;
    }

    /** @param array{guest_name:string,guest_email:string,guest_job:string,reason:string} $data */
    public function ask(User $me, int $memberId, array $data, string $locale): GiftInvite
    {
        $invite = new GiftInvite($data + [
            'user_id' => $me->id, 'member_id' => $memberId, 'email_hash' => self::hash($data['guest_email']), 'locale' => $locale,
            'token' => Str::random(32), 'status' => GiftInvite::PENDING,
        ]);
        // È già in Kommunity: diventa un "Vi presento". Chi invita lo scopre solo se accettano entrambi
        if ($already = User::query()->where('email', $data['guest_email'])->first()) {
            $this->present($invite, $already);
            $invite->save();

            return $invite;
        }
        $invite->save();
        $this->kmatch->notifyUser($memberId, new GiftMeetingNotification($invite, GiftMeetingNotification::ASKED));

        return $invite;
    }

    /** Risposta del membro. False se l'email alla persona non è partita: il sì non viene salvato e si può riprovare. */
    public function answer(GiftInvite $invite, bool $accept): bool
    {
        if (! $accept) {
            $invite->update(['status' => GiftInvite::DECLINED, 'answered_at' => now()]);

            return true;
        }
        try {
            $sent = DB::transaction(function () use ($invite): bool {
                $locked = GiftInvite::query()->lockForUpdate()->findOrFail($invite->id);
                if ($locked->status !== GiftInvite::PENDING || $locked->closed_at) {
                    return false;
                }
                $locked->fill(['status' => GiftInvite::ACCEPTED, 'answered_at' => now()]);
                // Nel frattempo si è iscritta per conto suo, oppure ha scelto "Non scrivermi più"
                if ($already = User::query()->where('email', $locked->guest_email)->first()) {
                    $this->present($locked, $already, true);
                    $locked->save();

                    return false;
                }
                if (GiftEmailBlock::query()->where('email_hash', $locked->email_hash)->exists()) {
                    $locked->fill(['guest_email' => null])->save();

                    return false;
                }
                $locked->fill(['invited_at' => now(), 'expires_at' => now()->addDays(self::days())])->save();
                $this->guests->send($locked, GiftGuestNotification::INVITE);

                return true;
            });
        } catch (\Throwable $e) {
            Log::warning('Regala un incontro: invito non inviato', ['invite' => $invite->id, 'error' => $e->getMessage()]);

            return false;
        }
        $invite->refresh();
        if ($sent) {
            $this->kmatch->notifyUser((int) $invite->user_id, new GiftMeetingNotification($invite, GiftMeetingNotification::ACCEPTED));
        }

        return true;
    }

    /** Presentazione normale tra due membri, se si può fare. Nell'invito non resta l'email. */
    private function present(GiftInvite $invite, User $already, bool $memberAgrees = false): void
    {
        $invite->guest_email = null;
        if (! $this->presentations->canIntroduce((int) $already->id, (int) $invite->member_id)) {
            return;
        }
        $intro = $this->presentations->offer((int) $invite->user_id, (int) $already->id, (int) $invite->member_id, $invite->reason, $memberAgrees);
        $invite->introduction_id = $intro->id;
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

    /** Se l'incontro era già fissato, il 1:1 c'è e non serve presentarli. */
    public function canPresent(GiftInvite $invite): bool
    {
        return KMatchPresentations::enabled() && $invite->status === GiftInvite::ACCEPTED && $invite->guest_user_id !== null
            && ! $invite->one_to_one_request_id
            && ! MemberIntroduction::query()->where('introducer_id', $invite->user_id)
                ->whereIn('requester_id', [$invite->guest_user_id, $invite->member_id])
                ->whereIn('target_id', [$invite->guest_user_id, $invite->member_id])->exists()
            && $this->presentations->problem((int) $invite->user_id, (int) $invite->guest_user_id, (int) $invite->member_id) === null;
    }

    /** Gli inviti che chi invita vede ancora: non quelli ritirati, né quelli chiusi da oltre un mese. */
    public function listFor(int $me): Collection
    {
        return GiftInvite::query()->where('user_id', $me)
            ->where(fn ($q) => $q->whereNull('closed_by')->orWhere('closed_by', '!=', GiftInvite::BY_INVITER))
            ->where(fn ($q) => $q->where('guest_name', '!=', '')->orWhere('closed_at', '>=', now()->subDays(GiftGuests::KEEP_DAYS)))
            ->with(['user', 'member.memberProfile.professions', 'guest', 'introduction'])->latest()->limit(20)->get();
    }
}
