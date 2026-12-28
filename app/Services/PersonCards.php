<?php

namespace App\Services;

use App\Enums\OneToOneStatus;
use App\Models\AvailabilitySlot;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Services\KMatch\KMatchReliability;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use App\Services\OneToOne\OneToOneBooking;
use Illuminate\Support\Facades\Cache;

/**
 * Dati della "scheda persona" unica (componente x-person-card), calcolati in blocco
 * per tutte le persone di una pagina: directory, K-Match, Scopri, evento.
 *
 * Per ogni persona:
 * - score / reason: affinità K-Match con chi guarda e il primo motivo (chiave + parametri);
 * - next_free: il prossimo orario libero prenotabile (Carbon) se ha orari pubblicati;
 * - relation: ['state' => 'open'|'met', 'at' => ?Carbon, 'id' => int] rispetto a chi guarda;
 * - level: affidabilità pubblica (solo 'good' o 'high', come sul profilo).
 */
class PersonCards
{
    private const REASON_CACHE_MINUTES = 30;

    private const LEVEL_CACHE_HOURS = 6;

    public function __construct(
        private readonly OneToOneBooking $booking,
        private readonly KMatchReliability $reliability,
    ) {}

    /**
     * @param  iterable<User>  $users
     * @return array<int, array{score:?int, reason:?array, next_free:?\Carbon\CarbonInterface, relation:?array, level:?string}>
     */
    public function build(User $viewer, iterable $users, bool $withReasons = true): array
    {
        $users = collect($users)->filter()->keyBy(fn (User $u) => (int) $u->id);
        $users->forget((int) $viewer->id);
        $ids = $users->keys()->all();
        if ($ids === []) {
            return [];
        }

        $reasons = $withReasons ? $this->reasons((int) $viewer->id, $ids) : [];

        $withSlots = AvailabilitySlot::query()
            ->whereIn('user_id', $ids)
            ->where('is_active', true)
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $relations = $this->relations((int) $viewer->id, $ids);

        $out = [];
        foreach ($users as $id => $user) {
            $next = in_array($id, $withSlots, true) ? $this->booking->nextFree($user, $viewer) : null;
            $out[$id] = [
                'score'     => $reasons[$id]['score'] ?? null,
                'reason'    => $reasons[$id]['reason'] ?? null,
                'next_free' => $next['at'] ?? null,
                'relation'  => $relations[$id] ?? null,
                'level'     => $this->level($id),
            ];
        }

        return $out;
    }

    /** @return array<int, array{state:string, at:?\Carbon\CarbonInterface, id:int}> */
    private function relations(int $viewerId, array $ids): array
    {
        $rows = OneToOneRequest::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('requester_id', $viewerId)->whereIn('recipient_id', $ids))
                ->orWhere(fn ($q) => $q->where('recipient_id', $viewerId)->whereIn('requester_id', $ids)))
            ->whereIn('status', [
                OneToOneStatus::Pending->value, OneToOneStatus::Rescheduled->value,
                OneToOneStatus::Accepted->value, OneToOneStatus::Completed->value,
            ])
            ->get(['id', 'requester_id', 'recipient_id', 'status', 'requested_at', 'created_at']);

        $out = [];
        foreach ($rows as $r) {
            $other = (int) ($r->requester_id === $viewerId ? $r->recipient_id : $r->requester_id);
            $isOpen = $r->status !== OneToOneStatus::Completed
                && ($r->requested_at === null || $r->requested_at->isFuture());
            $candidate = ['state' => $isOpen ? 'open' : 'met', 'at' => $r->requested_at, 'id' => (int) $r->id];

            $current = $out[$other] ?? null;
            if ($current === null
                || ($candidate['state'] === 'open' && $current['state'] !== 'open')
                || ($candidate['state'] === $current['state'] && $candidate['state'] === 'met'
                    && optional($candidate['at'])->timestamp > optional($current['at'])->timestamp)) {
                $out[$other] = $candidate;
            }
        }

        return $out;
    }

    /** Solo affinità e primo motivo. @return array<int, array{score:int, reason:?array}> */
    public function reasons(int $viewerId, array $ids): array
    {
        sort($ids);
        $key = 'person-cards.reasons.' . $viewerId . '.' . md5(implode(',', $ids) . '|' . app(KMatchScorer::class)->signature());

        return Cache::remember($key, now()->addMinutes(self::REASON_CACHE_MINUTES), function () use ($viewerId, $ids): array {
            try {
                $service = app(KMatchService::class);
                $scorer = app(KMatchScorer::class);
                $snapshots = $service->snapshots($service->settings(), array_values(array_unique(array_merge([$viewerId], $ids))), true);
            } catch (\Throwable) {
                return [];
            }
            $me = $snapshots[$viewerId] ?? null;
            if (! $me) {
                return [];
            }

            $out = [];
            foreach ($ids as $id) {
                if (! isset($snapshots[$id])) {
                    continue;
                }
                $result = $service->applyGoal($me, $snapshots[$id], $scorer->score($me, $snapshots[$id]));
                $first = collect($result['reasons_a'] ?? [])->first(fn ($r) => ! empty($r['key']));
                $out[$id] = [
                    'score'  => (int) ($result['score'] ?? 0),
                    'reason' => $first ? ['key' => (string) $first['key'], 'params' => (array) ($first['params'] ?? [])] : null,
                ];
            }

            return $out;
        });
    }

    private function level(int $userId): ?string
    {
        $level = Cache::remember('person-cards.level.' . $userId, now()->addHours(self::LEVEL_CACHE_HOURS),
            fn () => $this->reliability->publicLevel($userId) ?? 'none');

        return in_array($level, ['good', 'high'], true) ? $level : null;
    }
}
