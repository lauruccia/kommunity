<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Punteggio dei segnalatori della Kommunity.
 *
 * I punti vanno al SEGNALATORE (sender): 50 per ogni referenza confermata dal cliente
 * (o da un admin). L'importo non conta: la classifica premia chi porta contatti utili,
 * non chi lavora con cifre più alte. Il valore generato resta solo come statistica.
 */
class ReferralScoreService
{
    public const PUNTI_BASE = 50;

    /**
     * Classifica dei segnalatori per referenze confermate. A pari punti viene prima chi ci è arrivato prima.
     *
     * @return Collection<int, array{user: User, confirmed_count: int, total_value: float, points: int, reached_at: string}>
     */
    public function leaderboard(int $limit = 20, ?Carbon $from = null, ?Carbon $to = null): Collection
    {
        $rows = Referral::query()
            ->confirmed()
            ->when($from, fn ($q) => $q->whereRaw('COALESCE(approved_at, client_confirmed_at, updated_at) >= ?', [$from]))
            ->when($to, fn ($q) => $q->whereRaw('COALESCE(approved_at, client_confirmed_at, updated_at) <= ?', [$to]))
            ->selectRaw('sender_id, COUNT(*) as confirmed_count, MAX(COALESCE(approved_at, client_confirmed_at, updated_at)) as reached_at, COALESCE(SUM(COALESCE(approved_value, declared_value, 0)), 0) as total_value')
            ->groupBy('sender_id')
            ->get();

        $users = User::query()
            ->with('memberProfile')
            ->whereIn('id', $rows->pluck('sender_id')->all())
            ->get()
            ->keyBy('id');

        return $rows
            ->map(function ($row) use ($users) {
                $value = (float) $row->total_value;

                return [
                    'user'            => $users->get($row->sender_id),
                    'confirmed_count' => (int) $row->confirmed_count,
                    'total_value'     => $value,
                    'points'          => $this->points((int) $row->confirmed_count),
                    'reached_at'      => (string) $row->reached_at,
                ];
            })
            ->filter(fn ($r) => $r['user'] !== null)
            ->sortBy([['points', 'desc'], ['reached_at', 'asc']])
            ->values()
            ->take($limit);
    }

    /**
     * Punteggio di un singolo segnalatore.
     */
    public function points(int $confirmedCount): int
    {
        return $confirmedCount * self::PUNTI_BASE;
    }

    /**
     * Riepilogo punteggio per un dato utente.
     *
     * @return array{confirmed_count: int, total_value: float, points: int}
     */
    public function summaryFor(int $userId): array
    {
        $row = Referral::query()
            ->confirmed()
            ->where('sender_id', $userId)
            ->selectRaw('COUNT(*) as confirmed_count, COALESCE(SUM(COALESCE(approved_value, declared_value, 0)), 0) as total_value')
            ->first();

        $count = (int) ($row->confirmed_count ?? 0);
        $value = (float) ($row->total_value ?? 0);

        return [
            'confirmed_count' => $count,
            'total_value'     => $value,
            'points'          => $this->points($count),
        ];
    }
}
