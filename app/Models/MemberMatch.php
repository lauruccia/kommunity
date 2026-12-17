<?php

namespace App\Models;

use App\Enums\OneToOneStatus;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * K-Match: una proposta di conoscenza per un utente (user_id) verso
 * un altro (matched_user_id). Ogni coppia ha due righe con lo stesso pair_key.
 */
class MemberMatch extends Model
{
    public const STATUS_PROPOSED  = 'proposed';
    public const STATUS_SEEN      = 'seen';
    public const STATUS_CONTACTED = 'contacted';
    public const STATUS_BOOKED    = 'booked';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_DECLINED  = 'declined';
    public const STATUS_EXPIRED   = 'expired';
    public const STATUS_NO_RESPONSE = 'no_response';

    /** "Posticipa": massimo 4 settimane di proroga in tutto. */
    public const MAX_POSTPONE_WEEKS = 4;

    /** Giorni concessi all'altra persona per rispondere prima della penalità. */
    public const NO_RESPONSE_GRACE_DAYS = 7;

    /** Punti di affidabilità (su 10) tolti per ogni "non ha risposto" confermato. */
    public const NO_RESPONSE_PENALTY = 5;

    /** Sotto questo voto si può chiedere un match sostitutivo, spiegando il motivo. */
    public const REPLACEMENT_MAX_RATING = 3;
    public const REPLACEMENT_MIN_REASON = 30;

    /** Stati "aperti": il match aspetta ancora un'azione. */
    public const OPEN_STATUSES = [self::STATUS_PROPOSED, self::STATUS_SEEN];

    /** Stati in cui le due persone si sono già parlate. */
    public const ENGAGED_STATUSES = [self::STATUS_CONTACTED, self::STATUS_BOOKED, self::STATUS_COMPLETED];

    public const DECLINE_REASONS = ['not_relevant', 'already_know', 'no_time', 'competitor', 'other'];

    protected $fillable = [
        'user_id', 'matched_user_id', 'pair_key', 'score', 'breakdown', 'reasons', 'source', 'status',
        'decline_reason', 'feedback_rating', 'feedback_opportunity', 'feedback_note',
        'one_to_one_request_id', 'created_by', 'notified_at', 'seen_at', 'responded_at',
        'reminded_at', 'reminder_count', 'feedback_at', 'expires_at',
        'contact_nudged_at', 'postponed_weeks', 'no_response_at', 'penalty_at',
        'value_asked_count', 'value_asked_at',
    ];

    protected function casts(): array
    {
        return [
            'breakdown'            => 'array',
            'reasons'              => 'array',
            'score'                => 'integer',
            'feedback_rating'      => 'integer',
            'feedback_opportunity' => 'boolean',
            'reminder_count'       => 'integer',
            'notified_at'          => 'datetime',
            'seen_at'              => 'datetime',
            'responded_at'         => 'datetime',
            'reminded_at'          => 'datetime',
            'feedback_at'          => 'datetime',
            'expires_at'           => 'datetime',
            'contact_nudged_at'    => 'datetime',
            'postponed_weeks'      => 'integer',
            'no_response_at'       => 'datetime',
            'penalty_at'           => 'datetime',
            'value_asked_count'    => 'integer',
            'value_asked_at'       => 'datetime',
        ];
    }

    public static function pairKey(int $a, int $b): string
    {
        return min($a, $b) . '-' . max($a, $b);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }

    public function oneToOneRequest(): BelongsTo
    {
        return $this->belongsTo(OneToOneRequest::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** La riga gemella (stessa coppia, punto di vista dell'altro). */
    public function twin(): ?self
    {
        return self::query()
            ->where('pair_key', $this->pair_key)
            ->where('id', '!=', $this->id)
            ->first();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /** Settimane di proroga ancora disponibili con "Posticipa". */
    public function postponeWeeksLeft(): int
    {
        if (! $this->isOpen() || $this->expires_at === null) {
            return 0;
        }

        return max(0, self::MAX_POSTPONE_WEEKS - (int) $this->postponed_weeks);
    }

    /**
     * Il feedback si lascia solo a incontro avvenuto: match completato o scaduto,
     * oppure 1:1 fissato la cui data è già passata (o segnato come fatto).
     * Prima del 1:1 il modulo non compare.
     */
    public function canGiveFeedback(): bool
    {
        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_EXPIRED, self::STATUS_CONTACTED], true)) {
            return true;
        }

        if ($this->status !== self::STATUS_BOOKED) {
            return false;
        }

        $oto = $this->oneToOneRequest;
        if (! $oto) {
            return false;
        }

        if ($oto->completed_at || $oto->requester_completed_at || $oto->recipient_completed_at
            || $oto->status === OneToOneStatus::Completed) {
            return true;
        }

        // Solo un 1:1 confermato dall'altra persona, con la data ormai passata
        return $oto->status === OneToOneStatus::Accepted
            && $oto->requested_at !== null
            && $oto->requested_at->isPast();
    }

    /**
     * Stato reale del 1:1 collegato, per non dire "fissato" quando è solo proposto:
     * pending | confirmed | rescheduled | completed | cancelled | null (nessun 1:1).
     */
    public function oneToOneState(): ?string
    {
        $oto = $this->oneToOneRequest;
        if (! $oto) {
            return null;
        }

        return match ($oto->status) {
            OneToOneStatus::Pending => 'pending',
            OneToOneStatus::Accepted => 'confirmed',
            OneToOneStatus::Rescheduled => 'rescheduled',
            OneToOneStatus::Completed => 'completed',
            default => 'cancelled',
        };
    }

    /** 1:1 fissato ma non ancora avvenuto: il feedback arriverà dopo. */
    public function feedbackPendingUntil(): ?\Carbon\CarbonInterface
    {
        if ($this->status !== self::STATUS_BOOKED || $this->canGiveFeedback()
            || $this->oneToOneState() !== 'confirmed') {
            return null;
        }

        return $this->oneToOneRequest?->requested_at;
    }

    /** Etichetta di stato da mostrare: per i match con 1:1 usa lo stato vero del 1:1. */
    public function displayStatusLabel(): string
    {
        if ($this->status === self::STATUS_BOOKED && ($state = $this->oneToOneState())) {
            return __('kmatch.oto_' . $state);
        }

        return $this->statusLabel();
    }

    public function statusLabel(): string
    {
        return __('kmatch.status_' . $this->status);
    }
}
