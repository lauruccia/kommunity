<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Primo passo scritto dopo un 1:1: cosa author farà per recipient, entro quando.
 * L'esito lo indica recipient. "silent" (non ha saputo più nulla) lo vedono solo
 * chi ha risposto e gli admin.
 */
class OneToOneCommitment extends Model
{
    public const DONE = 'done';
    public const TRIED = 'tried';
    public const SILENT = 'silent';
    public const OUTCOMES = [self::DONE, self::TRIED, self::SILENT];

    /** Esiti che valgono come impegno mantenuto. */
    public const KEPT = [self::DONE, self::TRIED];

    /** Giorni dopo la scadenza prima di chiedere all'altra persona com'è andata. */
    public const ASK_AFTER_DAYS = 7;

    public const MAX_MONTHS = 6;

    protected $fillable = [
        'one_to_one_request_id', 'author_id', 'recipient_id', 'text', 'due_on',
        'reminded_at', 'asked_at', 'outcome', 'answered_at',
    ];

    protected function casts(): array
    {
        return [
            'due_on'      => 'date',
            'reminded_at' => 'datetime',
            'asked_at'    => 'datetime',
            'answered_at' => 'datetime',
        ];
    }

    public function isKept(): bool
    {
        return in_array($this->outcome, self::KEPT, true);
    }

    /** Prima della scadenza si può solo dire "fatto": è presto per dire che non è successo. */
    public function allowedOutcomes(): array
    {
        return $this->due_on->isFuture() ? [self::DONE] : self::OUTCOMES;
    }

    public function oneToOneRequest(): BelongsTo
    {
        return $this->belongsTo(OneToOneRequest::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
