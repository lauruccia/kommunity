<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Regala un incontro": user_id invita una persona non iscritta e vorrebbe farle conoscere member_id.
 * Il nome del membro si può scrivere nel messaggio solo con status = accepted.
 */
class GiftInvite extends Model
{
    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';

    /** Dopo due settimane senza risposta la richiesta al membro si chiude. */
    public const OPEN_DAYS = 14;

    protected $fillable = ['user_id', 'member_id', 'guest_name', 'guest_job', 'reason', 'token', 'status', 'answered_at', 'guest_user_id', 'joined_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'joined_at' => 'datetime'];
    }

    /** Richieste che aspettano la risposta di questo membro. */
    public function scopeWaitingFor(Builder $query, int $memberId): Builder
    {
        return $query->where('member_id', $memberId)->where('status', self::PENDING)
            ->where('created_at', '>=', now()->subDays(self::OPEN_DAYS));
    }

    /**
     * Stato visto da chi invita: named | waiting | nameless.
     * Un no resta "in attesa" fino alla scadenza, così non si capisce chi ha rifiutato.
     */
    public function stateForInviter(): string
    {
        return match (true) {
            $this->status === self::ACCEPTED => 'named',
            $this->created_at->gte(now()->subDays(self::OPEN_DAYS)) => 'waiting',
            default => 'nameless',
        };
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
}
