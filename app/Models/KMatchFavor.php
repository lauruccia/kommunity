<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Com'è finito un "Ricambia il favore": ha presentato qualcuno, ha chiesto al team, oppure non ora. */
class KMatchFavor extends Model
{
    public const PRESENTED = 'presented';
    public const TEAM = 'team';
    public const SKIPPED = 'skipped';

    protected $table = 'kmatch_favors';

    protected $fillable = ['user_id', 'other_id', 'outcome', 'note', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function other(): BelongsTo
    {
        return $this->belongsTo(User::class, 'other_id');
    }
}
