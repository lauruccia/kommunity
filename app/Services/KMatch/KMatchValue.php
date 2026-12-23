<?php

namespace App\Services\KMatch;

use App\Enums\ReferralStatus;
use App\Models\MemberMatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Valore generato da K-Match: referenze nate tra due persone abbinate,
 * registrate dopo il match (in qualunque direzione), sia che uno segnali l'altro
 * come professionista sia che lo segnali come cliente. Valore = confermato,
 * altrimenti dichiarato, altrimenti stimato.
 * Non contano le referenze annullate o rifiutate.
 */
class KMatchValue
{
    public const EXCLUDED = [ReferralStatus::Cancelled->value, ReferralStatus::Rejected->value];

    /** @return array{value:float, count:int, matches:int} */
    public function forUser(int $userId): array
    {
        return $this->sum(MemberMatch::query()->where('user_id', $userId)->get(['user_id', 'matched_user_id', 'created_at']));
    }

    /** Tutte le coppie (una riga per coppia). @return array{value:float, count:int, matches:int} */
    public function global(): array
    {
        $rows = MemberMatch::query()->whereColumn('user_id', '<', 'matched_user_id')->get(['user_id', 'matched_user_id', 'created_at']);

        return $this->sum($rows);
    }

    /** Esiste già una referenza tra le due persone dopo $since? */
    public function hasReferral(int $a, int $b, $since): bool
    {
        return $this->referralsBetween($a, $b, $since)->isNotEmpty();
    }

    /** @param Collection<int,MemberMatch> $matches */
    private function sum(Collection $matches): array
    {
        $value = 0.0;
        $count = 0;
        $withValue = 0;

        foreach ($matches as $m) {
            $refs = $this->referralsBetween((int) $m->user_id, (int) $m->matched_user_id, $m->created_at);
            if ($refs->isEmpty()) {
                continue;
            }
            $withValue++;
            $count += $refs->count();
            $value += (float) $refs->sum(fn ($r) => (float) ($r->approved_value ?? $r->declared_value ?? $r->estimated_value ?? 0));
        }

        return ['value' => $value, 'count' => $count, 'matches' => $withValue];
    }

    private function referralsBetween(int $a, int $b, $since): Collection
    {
        if (! Schema::hasTable('referrals')) {
            return collect();
        }

        return DB::table('referrals')
            ->where(fn ($q) => $q->where(fn ($q2) => $q2->where('sender_id', $a)->where(fn ($q3) => $q3->where('recipient_id', $b)->orWhere('client_user_id', $b)))
                ->orWhere(fn ($q2) => $q2->where('sender_id', $b)->where(fn ($q3) => $q3->where('recipient_id', $a)->orWhere('client_user_id', $a))))
            ->where('created_at', '>=', $since)
            ->whereNotIn('status', self::EXCLUDED)
            ->get(['approved_value', 'declared_value', 'estimated_value']);
    }
}
