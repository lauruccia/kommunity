<?php

namespace App\Models;

use App\Services\KMatch\KMatchHelp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Richiesta di aiuto mandata alle persone adatte, con il consenso di chi cerca. */
class KMatchHelpRequest extends Model
{
    protected $table = 'kmatch_help_requests';

    protected $fillable = ['user_id', 'need', 'mode', 'closed_at'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at')->where('created_at', '>=', now()->subDays(KMatchHelp::OPEN_DAYS));
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null && $this->created_at->gte(now()->subDays(KMatchHelp::OPEN_DAYS));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(KMatchHelpReply::class, 'kmatch_help_request_id');
    }
}
