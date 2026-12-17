<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MemberMatchRun extends Model
{
    protected $fillable = ['started_at', 'finished_at', 'users_considered', 'pairs_created', 'notes'];

    protected function casts(): array
    {
        return [
            'started_at'  => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
