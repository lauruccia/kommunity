<?php

namespace App\Services\KMatch;

use App\Enums\OneToOneStatus;
use App\Models\GiftEmailBlock;
use App\Models\GiftInvite;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\GiftGuestNotification;
use App\Notifications\GiftMeetingNotification;
use App\Services\Features;
use App\Services\OneToOne\OneToOneBooking;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * "Regala un incontro", parte della persona invitata: un link personale a tempo con cui fissa,
 * sposta o annulla un solo incontro, senza account. Il link della videochiamata va solo per email,
 * così non serve a chi riceve il link inoltrato. Alla scadenza i dati si cancellano.
 */
class GiftGuests
{
    /** Dopo la scadenza i dati della persona restano ancora questi giorni. */
    public const KEEP_DAYS = 30;

    /** Le righe senza dati personali servono ai limiti per indirizzo (sei mesi). */
    private const KEEP_ROW_DAYS = 200;

    /** Durata delle richieste della prima versione, senza email. */
    private const KEEP_OLD_DAYS = 90;

    private const REMIND_BEFORE_EXPIRY_DAYS = 7;

    public function __construct(
        private readonly KMatchService $kmatch,
        private readonly OneToOneBooking $booking,
    ) {}

    // ── La persona invitata ──────────────────────────────────────────────────

    /** Il link funziona ancora? Se la funzione viene spenta le pagine risultano chiuse. */
    public static function usable(GiftInvite $invite): bool
    {
        return Features::isOn(GiftMeetings::FLAG) && $invite->isOpen();
    }

    /** Può ancora scegliere, spostare o annullare: non dopo che l'incontro è passato. */
    public static function canSchedule(GiftInvite $invite): bool
    {
        return self::usable($invite) && ($invite->hasUpcomingMeeting() || ($invite->meeting_at === null && $invite->expires_at->isFuture()));
    }

    /** Orari online liberi del membro entro la scadenza del link. */
    public function slots(GiftInvite $invite): Collection
    {
        $days = (int) ceil(max(0, now()->startOfDay()->diffInDays($invite->expires_at))) + 1;

        return $this->booking->occurrences($invite->member, null, $days)
            ->filter(fn (array $o) => ! $o['taken'] && $o['mode'] === 'online' && $o['at']->lte($invite->expires_at))->values();
    }

    /** Sceglie un orario. False se nel frattempo non è più libero. */
    public function book(GiftInvite $invite, string $pick, ?string $note): bool
    {
        $slot = $this->slots($invite)->firstWhere('value', $pick);

        return $slot !== null && $this->fix($invite, $slot['at'], ['note' => $note]);
    }

    /** @param array<int,string> $times orari proposti (Y-m-d H:i) quando il membro non ha orari liberi */
    public function propose(GiftInvite $invite, array $times, ?string $note): void
    {
        $invite->update(['proposals' => $times, 'note' => $note]);
        $this->tellMember($invite, GiftMeetingNotification::PROPOSED);
    }

    public function cancelByGuest(GiftInvite $invite): void
    {
        $was = $invite->meeting_at;
        $invite->update(['meeting_at' => null, 'meeting_link' => null, 'meeting_reminder_at' => null, 'proposals' => null]);
        $this->tellMember($invite, GiftMeetingNotification::CANCELLED, $was);
    }

    /** "Non mi interessa": link chiuso e dati cancellati subito. */
    public function decline(GiftInvite $invite): void
    {
        if ($invite->hasUpcomingMeeting()) {
            $this->tellMember($invite, GiftMeetingNotification::CANCELLED, $invite->meeting_at);
        }
        $this->close($invite, GiftInvite::BY_GUEST);
    }

    /** "Non scrivermi più": vale per tutti gli inviti futuri, anche se questo è già scaduto. */
    public function stop(GiftInvite $invite): void
    {
        if (! $invite->email_hash) {
            return;
        }
        GiftEmailBlock::query()->firstOrCreate(['email_hash' => $invite->email_hash]);
        if ($invite->isOpen()) {
            $this->decline($invite);
        }
    }

    // ── Il membro ────────────────────────────────────────────────────────────

    /** Gli ospiti che hanno il link per incontrare questo membro. */
    public function forMember(int $memberId): Collection
    {
        return GiftInvite::query()->where('member_id', $memberId)->open()->with('user')->get()
            ->sortBy(fn (GiftInvite $i) => [$i->proposals ? 0 : 1, $i->meeting_at?->timestamp ?? PHP_INT_MAX])->values();
    }

    /** Orari proposti ancora validi. @return Collection<int,Carbon> */
    public static function proposals(GiftInvite $invite): Collection
    {
        return collect($invite->proposals)->map(fn (string $at) => Carbon::parse($at))->filter->isFuture()->values();
    }

    public function acceptProposal(GiftInvite $invite, string $time): bool
    {
        $at = self::proposals($invite)->first(fn (Carbon $at) => $at->format('Y-m-d H:i') === $time);

        return $at !== null && $this->fix($invite, $at, [], false);
    }

    /** Nessuno degli orari va bene: la persona può proporne altri. */
    public function refuseProposals(GiftInvite $invite): void
    {
        $invite->update(['proposals' => null]);
        $this->trySend($invite, GiftGuestNotification::OTHER_TIMES);
    }

    public function cancelByMember(GiftInvite $invite): void
    {
        $was = $invite->meeting_at;
        $invite->update(['meeting_at' => null, 'meeting_link' => null, 'meeting_reminder_at' => null]);
        $this->trySend($invite, GiftGuestNotification::CANCELLED, $was);
    }

    /** Il membro ritira il suo sì. La persona riceve un avviso solo se si aspettava un incontro. */
    public function withdrawByMember(GiftInvite $invite): void
    {
        if ($invite->hasUpcomingMeeting() || $invite->proposals) {
            $this->trySend($invite, GiftGuestNotification::CLOSED, $invite->meeting_at);
        }
        $this->close($invite, GiftInvite::BY_MEMBER);
    }

    // ── Chi invita ───────────────────────────────────────────────────────────

    public static function canWithdraw(GiftInvite $invite): bool
    {
        return ! $invite->closed_at && ! $invite->joined_at && ! ($invite->isOpen() && $invite->meeting_at);
    }

    public function withdrawByInviter(GiftInvite $invite): void
    {
        $this->close($invite, GiftInvite::BY_INVITER);
    }

    // ── Iscrizione ───────────────────────────────────────────────────────────

    public static function find(mixed $token): ?GiftInvite
    {
        return is_string($token) && $token !== '' ? GiftInvite::query()->with('user')->where('token', $token)->first() : null;
    }

    /**
     * La persona invitata ha un account: il link non serve più e l'incontro fissato diventa un 1:1 normale.
     * Non dipende da auth(): chi si registra non è ancora collegato.
     */
    public function joined(GiftInvite $invite, User $guest): void
    {
        if (! Features::isOn(GiftMeetings::FLAG) || $invite->joined_at || $invite->closed_at
            || $invite->member_id === $guest->id || (! $invite->isOldVersion() && ! $invite->isOpen())) {
            return;
        }
        DB::transaction(function () use ($invite, $guest): void {
            $meeting = $invite->meeting_at ? OneToOneRequest::query()->create([
                'requester_id' => $guest->id, 'recipient_id' => $invite->member_id, 'requested_at' => $invite->meeting_at,
                'meeting_mode' => 'online', 'meeting_link' => $invite->meeting_link, 'pre_notes' => $invite->note,
                'goal' => __('gift_meeting.goal', ['name' => $invite->user?->name], $invite->locale), 'status' => OneToOneStatus::Accepted,
            ]) : null;
            $invite->update(['guest_user_id' => $guest->id, 'joined_at' => now(), 'one_to_one_request_id' => $meeting?->id,
                'guest_email' => null, 'proposals' => null, 'note' => null]);
        });
        if ($invite->status === GiftInvite::ACCEPTED) {
            $this->kmatch->notifyUser((int) $invite->user_id, new GiftMeetingNotification($invite, GiftMeetingNotification::JOINED));
        }
    }

    // ── Ogni ora ─────────────────────────────────────────────────────────────

    /** Il giorno prima, a tutti e due. Chi ha appena fissato ha già ricevuto la conferma. */
    public function sendMeetingReminders(): int
    {
        $invites = $this->guestQuery()->whereNull('meeting_reminder_at')->where('updated_at', '<=', now()->subHours(6))
            ->whereBetween('meeting_at', [now()->addHour(), now()->addHours(25)])->get();
        foreach ($invites as $invite) {
            $invite->update(['meeting_reminder_at' => now()]);
            $this->trySend($invite, GiftGuestNotification::REMINDER);
            $this->tellMember($invite, GiftMeetingNotification::REMINDER);
        }

        return $invites->count();
    }

    /** Un solo promemoria prima della scadenza, a chi non ha ancora scelto. */
    public function sendExpiryReminders(): int
    {
        $invites = $this->guestQuery()->whereNull('expiry_reminder_at')->whereNull('meeting_at')->whereNull('proposals')
            ->whereBetween('expires_at', [now()->addDay(), now()->addDays(self::REMIND_BEFORE_EXPIRY_DAYS)])
            ->where('invited_at', '<=', now()->subDays(3))->get()
            ->reject(fn (GiftInvite $i) => User::query()->where('email', $i->guest_email)->exists());
        foreach ($invites as $invite) {
            $invite->update(['expiry_reminder_at' => now()]);
            $this->trySend($invite, GiftGuestNotification::EXPIRING);
        }

        return $invites->count();
    }

    /** Anche a funzione spenta: sono dati di persone non iscritte. */
    public function prune(): int
    {
        $rows = fn () => GiftInvite::query()->whereNull('joined_at');
        $rows()->whereNull('email_hash')->where('created_at', '<', now()->subDays(self::KEEP_OLD_DAYS))->delete();
        $rows()->whereNotNull('email_hash')->where('created_at', '<', now()->subDays(self::KEEP_ROW_DAYS))->delete();

        $limit = now()->subDays(self::KEEP_DAYS);

        return $rows()->whereNotNull('email_hash')->where('guest_name', '!=', '')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNull('invited_at')->where('created_at', '<', $limit->copy()->subDays(GiftInvite::OPEN_DAYS)))
                ->orWhere(fn ($q) => $q->where('expires_at', '<', $limit)
                    ->where(fn ($q) => $q->whereNull('meeting_at')->orWhere('meeting_at', '<', $limit->copy()->subDays(GiftInvite::DAYS_AFTER_MEETING)))))
            ->update(self::blank());
    }

    /** Numeri per l'admin. @return array<string,int> */
    public static function numbers(): array
    {
        $sent = fn () => GiftInvite::query()->whereNotNull('invited_at');

        return [
            'Inviti mandati'     => $sent()->count(),
            'Aperti'             => $sent()->whereNotNull('opened_at')->count(),
            'Incontri fissati'   => $sent()->whereNotNull('meeting_at')->count(),
            'Registrazioni'      => $sent()->whereNotNull('joined_at')->count(),
            'Non scrivermi più'  => GiftEmailBlock::query()->count(),
        ];
    }

    /** Email alla persona invitata, subito e senza coda: se non parte, l'errore arriva a chi chiama. */
    public function send(GiftInvite $invite, string $kind, ?CarbonInterface $when = null): void
    {
        if (! $invite->guest_email) {
            return;
        }
        Notification::route('mail', [$invite->guest_email => $invite->guest_name])
            ->notify((new GiftGuestNotification($invite, $kind, $when ?? $invite->meeting_at))->locale($invite->locale));
    }

    private function trySend(GiftInvite $invite, string $kind, ?CarbonInterface $when = null): void
    {
        try {
            $this->send($invite, $kind, $when);
        } catch (\Throwable $e) {
            Log::warning('Regala un incontro: email non inviata', ['invite' => $invite->id, 'kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    private function tellMember(GiftInvite $invite, string $kind, ?CarbonInterface $when = null): void
    {
        $this->kmatch->notifyUser((int) $invite->member_id, new GiftMeetingNotification($invite, $kind, ($when ?? $invite->meeting_at)?->toDateTimeString()));
    }

    /** Fissa o sposta l'incontro, se l'orario è ancora libero per il membro. */
    private function fix(GiftInvite $invite, Carbon $at, array $more, bool $tellMember = true): bool
    {
        $moved = $invite->meeting_at !== null;
        $done = DB::transaction(function () use ($invite, $at, $more): bool {
            // Due ospiti sullo stesso orario: passa uno solo
            User::query()->whereKey($invite->member_id)->lockForUpdate()->first();
            if ($this->booking->hasConflict((int) $invite->member_id, (int) $invite->member_id, $at, null, (int) $invite->id)) {
                return false;
            }

            return $invite->update($more + ['meeting_at' => $at, 'meeting_link' => $invite->meeting_link ?: OneToOneRequest::newVideoLink(),
                'meeting_reminder_at' => null, 'proposals' => null]);
        });
        if ($done) {
            $this->trySend($invite, GiftGuestNotification::BOOKED);
            if ($tellMember) {
                $this->tellMember($invite, $moved ? GiftMeetingNotification::MOVED : GiftMeetingNotification::BOOKED);
            }
        }

        return $done;
    }

    private function close(GiftInvite $invite, string $by): void
    {
        $invite->update(['closed_at' => now(), 'closed_by' => $by] + self::blank());
    }

    /** Toglie i dati della persona: resta solo l'impronta dell'indirizzo. */
    private static function blank(): array
    {
        return ['guest_name' => '', 'guest_email' => null, 'guest_job' => '', 'reason' => '', 'note' => null, 'proposals' => null, 'meeting_link' => null];
    }

    private function guestQuery()
    {
        return GiftInvite::query()->open()->whereNotNull('guest_email')->with(['user', 'member']);
    }
}
