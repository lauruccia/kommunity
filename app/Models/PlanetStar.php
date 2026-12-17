<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riconoscimento mensile del Pianeta: il membro che ha creato più valore nel mese. */
class PlanetStar extends Model
{
    protected $fillable = ['chapter_id', 'user_id', 'month', 'points', 'breakdown'];

    protected function casts(): array
    {
        return ['breakdown' => 'array', 'points' => 'integer'];
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function monthLabel(): string
    {
        return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $this->month . '-01')->translatedFormat('F Y');
    }
}
