<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KMatchTableMember extends Model
{
    public const INVITED = 'invited';
    public const CONFIRMED = 'confirmed';
    public const DECLINED = 'declined';

    protected $table = 'kmatch_table_members';

    protected $fillable = ['kmatch_table_id', 'user_id', 'status'];

    public function table(): BelongsTo
    {
        return $this->belongsTo(KMatchTable::class, 'kmatch_table_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
