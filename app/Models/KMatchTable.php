<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tavolo da 4: videocall di gruppo mensile tra 3-4 persone complementari. */
class KMatchTable extends Model
{
    protected $table = 'kmatch_tables';

    protected $fillable = ['scheduled_at', 'meeting_link', 'status'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(KMatchTableMember::class, 'kmatch_table_id');
    }
}
