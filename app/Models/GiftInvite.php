<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * "Regala un incontro": user_id invita una persona non iscritta (guest_*) a incontrare member_id.
 * Dopo il sì del membro la persona riceve un link personale a tempo (token), valido solo per quell'incontro.
 * introduction_id: l'email era già di un membro, quindi l'invito è diventato un "Vi presento".
 */
class GiftInvite extends Model
{
    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';

    /** Chi ha chiuso l'invito prima della scadenza. */
    public const BY_INVITER = 'inviter';
    public const BY_MEMBER = 'member';
    public const BY_GUEST = 'guest';

    /** Dopo due settimane senza risposta la richiesta al membro si chiude. */
    public const OPEN_DAYS = 14;

    /** Il link resta aperto ancora qualche giorno dopo l'incontro, per potersi iscrivere. */
    public const DAYS_AFTER_MEETING = 3;

    protected $fillable = ['user_id', 'member_id', 'guest_name', 'guest_email', 'email_hash', 'guest_job', 'reason', 'locale', 'token', 'status',
        'answered_at', 'invited_at', 'expires_at', 'opened_at', 'closed_at', 'closed_by', 'meeting_at', 'meeting_link', 'note', 'proposals',
        'meeting_reminder_at', 'expiry_reminder_at', 'introduction_id', 'one_to_one_request_id', 'guest_user_id', 'joined_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'invited_at' => 'datetime', 'expires_at' => 'datetime', 'opened_at' => 'datetime',
            'closed_at' => 'datetime', 'meeting_at' => 'datetime', 'meeting_reminder_at' => 'datetime', 'expiry_reminder_at' => 'datetime',
            'joined_at' => 'datetime', 'proposals' => 'array'];
    }

    /** Richieste che aspettano la risposta di questo membro. Quelle senza email vengono dalla versione precedente. */
    public function scopeWaitingFor(Builder $query, int $memberId): Builder
    {
        return $query->where('member_id', $memberId)->where('status', self::PENDING)->whereNull('closed_at')
            ->whereNotNull('guest_email')->where('created_at', '>=', now()->subDays(self::OPEN_DAYS));
    }

    /** Inviti mandati con il link ancora valido. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotNull('invited_at')->whereNull('closed_at')->whereNull('joined_at')
            ->where(fn (Builder $q) => $q->where('expires_at', '>', now())
                ->orWhere('meeting_at', '>', now()->subDays(self::DAYS_AFTER_MEETING)));
    }

    public function isOpen(): bool
    {
        return $this->invited_at && ! $this->closed_at && ! $this->joined_at && $this->closesAt()->isFuture();
    }

    /** Quando smette di valere il link. */
    public function closesAt(): Carbon
    {
        $afterMeeting = $this->meeting_at?->copy()->addDays(self::DAYS_AFTER_MEETING);

        return $afterMeeting?->gt($this->expires_at) ? $afterMeeting : $this->expires_at;
    }

    public function hasUpcomingMeeting(): bool
    {
        return (bool) $this->meeting_at?->isFuture();
    }

    /** Creato prima degli inviti per email: non si può mandare. */
    public function isOldVersion(): bool
    {
        return $this->email_hash === null;
    }

    /**
     * Stato visto da chi invita. Un no resta "in attesa" fino alla scadenza e "closed" non dice
     * chi ha chiuso, così non si capisce chi ha rifiutato.
     */
    public function stateForInviter(): string
    {
        return match (true) {
            $this->joined_at !== null => 'joined',
            $this->isOldVersion() => 'old',
            $this->introduction?->status === MemberIntroduction::ACCEPTED => 'presented',
            $this->closed_at !== null => 'closed',
            $this->isOpen() => $this->meeting_at ? 'booked' : 'sent',
            $this->invited_at !== null => 'expired',
            $this->created_at->gte(now()->subDays(self::OPEN_DAYS)) => 'waiting',
            default => 'no_yes',
        };
    }

    public function firstName(): string
    {
        return Str::before(trim((string) $this->guest_name), ' ');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guest_user_id');
    }

    public function introduction(): BelongsTo
    {
        return $this->belongsTo(MemberIntroduction::class, 'introduction_id');
    }
}
