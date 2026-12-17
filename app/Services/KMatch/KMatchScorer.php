<?php

namespace App\Services\KMatch;

/**
 * Calcolo dell'affinità K-Match tra due profili (0-100), simmetrico.
 *
 * Lavora su "snapshot" in array (vedi KMatchService::snapshots()) per non
 * fare query dentro il doppio ciclo. Ogni criterio produce punti e, quando
 * conta, una motivazione leggibile per ciascuno dei due destinatari.
 *
 * Pesi (max): professione cercata 35, clienti in comune 20, territorio 15,
 * settore 10, obiettivi 10, affidabilità 10.
 */
class KMatchScorer
{
    private const STOPWORDS = [
        'della', 'delle', 'degli', 'dello', 'nella', 'nelle', 'negli', 'nello', 'sono', 'siamo',
        'anche', 'come', 'questo', 'questa', 'quello', 'quella', 'nostro', 'nostra', 'nostri',
        'vostro', 'vostra', 'tutti', 'tutte', 'ogni', 'molto', 'proprio', 'propri', 'propria',
        'essere', 'avere', 'fare', 'dalla', 'dalle', 'dagli', 'sulla', 'sulle', 'sugli', 'verso',
        'oltre', 'altri', 'altre', 'altro', 'altra', 'clienti', 'cliente', 'servizi', 'servizio',
        'aziende', 'azienda', 'persone', 'lavoro', 'with', 'from', 'that', 'this', 'their', 'about',
    ];

    /**
     * @param  array<string,mixed>  $a
     * @param  array<string,mixed>  $b
     * @return array{score:int, breakdown:array<string,int>, reasons_a:array<int,array>, reasons_b:array<int,array>}
     */
    public function score(array $a, array $b): array
    {
        $breakdown = ['profession' => 0, 'clients' => 0, 'territory' => 0, 'sector' => 0, 'goals' => 0, 'reliability' => 0];
        $reasonsA = []; // motivazioni mostrate ad A (che riceve B)
        $reasonsB = []; // motivazioni mostrate a B (che riceve A)

        // ── 1. Professione cercata (35) ──────────────────────────────────────
        $aWantsB = array_values(array_intersect($a['interest_ids'], $b['profession_ids']));
        $bWantsA = array_values(array_intersect($b['interest_ids'], $a['profession_ids']));

        if ($aWantsB && $bWantsA) {
            $breakdown['profession'] = 35;
        } elseif ($aWantsB || $bWantsA) {
            $breakdown['profession'] = 25;
        }
        if ($aWantsB) {
            $prof = $b['profession_names'][$aWantsB[0]] ?? '';
            $reasonsA[] = ['key' => 'you_seek', 'params' => ['profession' => $prof]];
            $reasonsB[] = ['key' => 'seeks_you', 'params' => ['profession' => $prof]];
        }
        if ($bWantsA) {
            $prof = $a['profession_names'][$bWantsA[0]] ?? '';
            $reasonsB[] = ['key' => 'you_seek', 'params' => ['profession' => $prof]];
            $reasonsA[] = ['key' => 'seeks_you', 'params' => ['profession' => $prof]];
        }

        // ── 2. Clienti in comune (20) ────────────────────────────────────────
        $commonClients = array_values(array_intersect($a['client_type_ids'], $b['client_type_ids']));
        if ($commonClients) {
            $den = max(1, min(count($a['client_type_ids']), count($b['client_type_ids'])));
            $breakdown['clients'] = (int) max(10, round(20 * count($commonClients) / $den));
            $names = array_slice(array_map(fn ($id) => $a['client_type_names'][$id] ?? '', $commonClients), 0, 2);
            $reason = ['key' => 'shared_clients', 'params' => ['types' => implode(', ', array_filter($names))]];
            $reasonsA[] = $reason;
            $reasonsB[] = $reason;
        }

        // ── 3. Territorio (15) ───────────────────────────────────────────────
        if ($a['city_id'] && $a['city_id'] === $b['city_id']) {
            $breakdown['territory'] = 15;
            $reason = ['key' => 'same_city', 'params' => ['city' => $a['city_name']]];
            $reasonsA[] = $reason;
            $reasonsB[] = $reason;
        } elseif ($a['region_id'] && $a['region_id'] === $b['region_id']) {
            $breakdown['territory'] = 10;
            $reason = ['key' => 'same_region', 'params' => ['region' => $a['region_name']]];
            $reasonsA[] = $reason;
            $reasonsB[] = $reason;
        } else {
            $breakdown['territory'] = 3; // incontro online sempre possibile
        }

        // ── 4. Settore (10) ──────────────────────────────────────────────────
        if ($a['sector_id'] && $a['sector_id'] === $b['sector_id']) {
            $breakdown['sector'] = 10;
            $reason = ['key' => 'same_sector', 'params' => ['sector' => $a['sector_name']]];
            $reasonsA[] = $reason;
            $reasonsB[] = $reason;
        } elseif (array_intersect($a['category_ids'], $b['category_ids'])) {
            $breakdown['sector'] = 5;
        }

        // ── 5. Obiettivi ↔ offerta (10) ──────────────────────────────────────
        $aGoalHits = array_values(array_intersect($this->tokens($a['goals']), $this->tokens($b['offer'])));
        $bGoalHits = array_values(array_intersect($this->tokens($b['goals']), $this->tokens($a['offer'])));
        $hits = max(count($aGoalHits), count($bGoalHits));
        $breakdown['goals'] = min(10, $hits * 4);
        if ($aGoalHits) {
            $reasonsA[] = ['key' => 'goals', 'params' => ['words' => implode(', ', array_slice($aGoalHits, 0, 3))]];
        }
        if ($bGoalHits) {
            $reasonsB[] = ['key' => 'goals', 'params' => ['words' => implode(', ', array_slice($bGoalHits, 0, 3))]];
        }

        // ── 6. Affidabilità (10) ─────────────────────────────────────────────
        $breakdown['reliability'] = (int) round(($this->reliability($a) + $this->reliability($b)) / 2);

        $score = (int) min(100, array_sum($breakdown));

        return [
            'score'     => $score,
            'breakdown' => $breakdown,
            'reasons_a' => array_slice($reasonsA, 0, 4),
            'reasons_b' => array_slice($reasonsB, 0, 4),
        ];
    }

    /** 0-10: profilo completo, attivo di recente, ha già fatto 1:1, buone recensioni, meno le penalità. */
    public function reliability(array $p): int
    {
        $points = (int) round(4 * $p['completeness']);           // 0-4
        $points += $p['active_recently'] ? 3 : 0;                 // 3
        $points += $p['completed_one_to_ones'] > 0 ? 2 : 0;       // 2
        $points += ($p['avg_rating'] ?? 0) >= 4 ? 1 : 0;          // 1
        // −5 per ogni "non ha risposto" confermato (dopo 7 giorni di tempo per rispondere)
        $points -= \App\Models\MemberMatch::NO_RESPONSE_PENALTY * (int) ($p['no_response_penalties'] ?? 0);

        return max(0, min(10, $points));
    }

    /** @return array<int,string> parole significative (>= 5 lettere, senza stopword) */
    public function tokens(?string $text): array
    {
        if (! $text) {
            return [];
        }
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower(strip_tags($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn ($w) => mb_strlen($w) >= 5 && ! in_array($w, self::STOPWORDS, true));

        return array_values(array_unique($words));
    }
}
