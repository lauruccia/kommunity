<?php

namespace App\Models;

use App\Services\KMatch\GiftMeetings;
use App\Services\KMatch\KMatchPresentations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * Presentazione calda. origin = request: requester chiede a introducer di presentarlo a target.
 * origin = offer ("Vi presento"): introducer propone la presentazione a requester e target,
 * che rispondono ognuno per conto suo.
 */
class MemberIntroduction extends Model
{
    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const DECLINED = 'declined';

    /** "Vi presento" in attesa delle due risposte. */
    public const OFFERED = 'offered';

    public const ORIGIN_REQUEST = 'request';
    public const ORIGIN_OFFER = 'offer';

    protected $fillable = ['requester_id', 'target_id', 'introducer_id', 'message', 'introducer_note', 'status', 'responded_at',
        'origin', 'requester_ok_at', 'target_ok_at'];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime', 'requester_ok_at' => 'datetime', 'target_ok_at' => 'datetime',
            'met_at' => 'datetime', 'referral_at' => 'datetime'];
    }

    /** La colonna arriva con vi_presento_e_rete.sql: prima di allora esistono solo le richieste. */
    public static function hasOrigin(): bool
    {
        return Schema::hasColumn('member_introductions', 'origin');
    }

    /** "Vi presento" ancora attive. */
    public function scopeOpenOffers(Builder $query): Builder
    {
        return $query->where('status', self::OFFERED)
            ->where('created_at', '>=', now()->subDays(KMatchPresentations::OPEN_DAYS));
    }

    /** "Vi presento" che aspettano la risposta di questa persona. */
    public function scopeWaitingFor(Builder $query, int $userId): Builder
    {
        return $query->openOffers()->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where('requester_id', $userId)->whereNull('requester_ok_at'))
            ->orWhere(fn (Builder $q) => $q->where('target_id', $userId)->whereNull('target_ok_at')));
    }

    /**
     * Senza i "Vi presento" nati da "Regala un incontro" che non sono andati a buon fine: chi ha scritto
     * quell'email non deve scoprire così che la persona è già in Kommunity.
     */
    public function scopeWithoutHiddenGifts(Builder $query): Builder
    {
        return GiftMeetings::enabled() ? $query->where(fn (Builder $q) => $q->where('status', self::ACCEPTED)
            ->orWhereNotIn('id', GiftInvite::query()->whereNotNull('introduction_id')->select('introduction_id'))) : $query;
    }

    public function isHiddenGift(): bool
    {
        return $this->status !== self::ACCEPTED && GiftMeetings::enabled()
            && GiftInvite::query()->where('introduction_id', $this->id)->exists();
    }

    /** L'altra persona, per una delle due che vengono presentate. */
    public function otherFor(int $userId): ?User
    {
        return $this->requester_id === $userId ? $this->target : $this->requester;
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_id');
    }

    public function introducer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'introducer_id');
    }
}
