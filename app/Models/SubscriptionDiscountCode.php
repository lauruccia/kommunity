<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Codice sconto mensile per l'abbonamento annuale. Si crea da App\Services\DiscountCodes. */
class SubscriptionDiscountCode extends Model
{
    protected $fillable = ['chapter_id', 'percent', 'period', 'code', 'slot', 'created_by'];

    protected function casts(): array
    {
        return ['percent' => 'integer', 'chapter_id' => 'integer'];
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    /** Richieste che lo usano, tolte quelle annullate o rifiutate. */
    public function uses(): HasMany
    {
        return $this->hasMany(MemberSubscription::class, 'discount_code_id')
            ->whereNotIn('status', [SubscriptionStatus::Cancelled->value, SubscriptionStatus::Rejected->value]);
    }

    /** Codici utilizzabili adesso: del mese in corso e non sostituiti. */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNotNull('slot')->where('period', now()->format('Y-m'));
    }

    public function expiresAt(): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $this->period)->endOfMonth();
    }
}
