<?php

namespace App\Models;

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

    public function canGiveFeedback(): bool
    {
        return in_array($this->status, self::ENGAGED_STATUSES, true)
            || $this->status === self::STATUS_EXPIRED;
    }

    public function statusLabel(): string
    {
        return __('kmatch.status_' . $this->status);
    }
}
