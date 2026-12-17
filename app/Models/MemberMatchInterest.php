<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Mi interessa / Salta" di un utente su un profilo suggerito da K-Match. */
class MemberMatchInterest extends Model
{
    public const LIKE = 'like';
    public const SKIP = 'skip';

    protected $fillable = ['user_id', 'target_user_id', 'decision'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
