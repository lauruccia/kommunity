<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una delle persone a cui è arrivata la richiesta. offered: null = non ha risposto,
 * true = si offre, false = non questa volta (a chi cerca non si dice).
 */
class KMatchHelpReply extends Model
{
    protected $table = 'kmatch_help_replies';

    protected $fillable = ['kmatch_help_request_id', 'user_id', 'offered', 'note', 'answered_at'];

    protected function casts(): array
    {
        return ['offered' => 'boolean', 'answered_at' => 'datetime'];
    }

    /** Richieste ancora aperte che aspettano questa persona. */
    public function scopeWaitingFor(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId)->whereNull('offered')
            ->whereHas('request', fn (Builder $q) => $q->open());
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(KMatchHelpRequest::class, 'kmatch_help_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
