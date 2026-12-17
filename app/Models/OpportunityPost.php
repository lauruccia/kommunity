<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Annuncio della bacheca opportunità del Pianeta: "cerco" o "offro".
 */
class OpportunityPost extends Model
{
    public const SEEK = 'seek';
    public const OFFER = 'offer';
    public const TYPES = [self::SEEK, self::OFFER];

    protected $fillable = [
        'chapter_id',
        'user_id',
        'type',
        'title',
        'body',
        'replies_count',
        'expires_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
            'replies_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    /** Annunci aperti: non chiusi e non scaduti. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
