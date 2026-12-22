<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Comunicazione del leader ai membri del Pianeta.
 * profession_ids NULL = tutti i membri; sent_at NULL = programmata per send_at.
 */
class PlanetAnnouncement extends Model
{
    protected $fillable = ['chapter_id', 'user_id', 'title', 'body', 'sent_by_email', 'recipients_count', 'profession_ids', 'send_at', 'sent_at'];

    protected function casts(): array
    {
        return [
            'sent_by_email' => 'boolean',
            'recipients_count' => 'integer',
            'profession_ids' => 'array',
            'send_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'planet_announcement_reads');
    }

    public function scopeSent(Builder $query): void
    {
        $query->whereNotNull('sent_at');
    }

    /** Solo le comunicazioni rivolte a questa persona: a tutti o a una delle sue professioni. */
    public function scopeFor(Builder $query, User $user): void
    {
        $query->where(function (Builder $q) use ($user): void {
            $q->whereNull('profession_ids');
            foreach ($user->memberProfile?->allProfessionIds() ?? [] as $id) {
                $q->orWhereJsonContains('profession_ids', $id);
            }
        });
    }
}
