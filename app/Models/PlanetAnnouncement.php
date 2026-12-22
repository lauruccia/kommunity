<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Comunicazione del leader ai membri del Pianeta. */
class PlanetAnnouncement extends Model
{
    protected $fillable = ['chapter_id', 'user_id', 'title', 'body', 'sent_by_email', 'recipients_count'];

    protected function casts(): array
    {
        return ['sent_by_email' => 'boolean', 'recipients_count' => 'integer'];
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
