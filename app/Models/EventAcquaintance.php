<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Ci siamo conosciuti a questo evento": una riga per chi lo dice. Vale solo se lo dicono entrambi. */
class EventAcquaintance extends Model
{
    protected $fillable = ['event_id', 'user_id', 'other_id', 'met'];

    protected function casts(): array
    {
        return ['met' => 'boolean'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
