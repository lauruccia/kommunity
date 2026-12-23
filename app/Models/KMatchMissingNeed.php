<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ricerca di "Di cosa hai bisogno?" rimasta senza risposta. Non contiene chi l'ha fatta. */
class KMatchMissingNeed extends Model
{
    protected $table = 'kmatch_missing_needs';

    protected $fillable = ['need_key', 'need', 'mode', 'region_id', 'times', 'last_searched_at', 'handled_at'];

    protected function casts(): array
    {
        return ['last_searched_at' => 'datetime', 'handled_at' => 'datetime'];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
