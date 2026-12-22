<?php

namespace App\Services\KMatch;

/**
 * Calcolo dell'affinità K-Match tra due profili (0-100), simmetrico.
 *
 * Lavora su "snapshot" in array (vedi KMatchService::snapshots()) per non
 * fare query dentro il doppio ciclo. Ogni criterio produce punti e, quando
 * conta, una motivazione leggibile per ciascuno dei due destinatari.
 *
 * Pesi di default (max): professione cercata 35, clienti in comune 20, territorio 15,
 * settore 10, obiettivi 10, affidabilità 10. Si cambiano da Admin › Feature flags ›
 * ai_matching con le chiavi peso_professione, peso_clienti, peso_territorio,
 * peso_settore, peso_obiettivi, peso_affidabilita (0 = criterio ignorato). Il totale
 * viene sempre riportato a 100, quindi i pesi contano solo in proporzione tra loro.
 */
class KMatchScorer
{
    /** criterio => [punti massimi del calcolo base, chiave del peso nelle impostazioni] */
    public const CRITERIA = [
        'profession'  => [35, 'peso_professione'],
        'clients'     => [20, 'peso_clienti'],
        'territory'   => [15, 'peso_territorio'],
        'sector'      => [10, 'peso_settore'],
        'goals'       => [10, 'peso_obiettivi'],
        'reliability' => [10, 'peso_affidabilita'],
    ];

    /** @var array<string,float>|null */
    private ?array $weights = null;

    /**
     * Pesi in uso, letti dal flag ai_matching (valori mancanti o non validi = default).
     *
     * @return array<string,float>
     */
    public function weights(): array
    {
        if ($this->weights !== null) {
            return $this->weights;
        }

        $settings = \App\Services\Features::settings('ai_matching');
        $weights = [];
        foreach (self::CRITERIA as $criterion => [$max, $key]) {
            $raw = $settings[$key] ?? null;
            $weights[$criterion] = is_numeric($raw) && (float) $raw >= 0 ? (float) $raw : (float) $max;
        }
        if (array_sum($weights) <= 0) { // tutti a zero: si torna ai default
            $weights = array_map(fn (array $c) => (float) $c[0], self::CRITERIA);
        }

        return $this->weights = $weights;
    }

    /** Per i test o per simulare pesi diversi. */
    public function withWeights(array $weights): static
    {
        $clone = clone $this;
        $clone->weights = array_merge(array_map(fn (array $c) => (float) $c[0], self::CRITERIA), array_map('floatval', $weights));

        return $clone;
    }

    private const STOPWORDS = [
        'della', 'delle', 'degli', 'dello', 'nella', 'nelle', 'negli', 'nello', 'sono', 'siamo',
        'anche', 'come', 'questo', 'questa', 'quello', 'quella', 'nostro', 'nostra', 'nostri',
        'vostro', 'vostra', 'tutti', 'tutte', 'ogni', 'molto', 'proprio', 'propri', 'propria',
        'essere', 'avere', 'fare', 'dalla', 'dalle', 'dagli', 'sulla', 'sulle', 'sugli', 'verso',
        'oltre', 'altri', 'altre', 'altro', 'altra', 'clienti', 'cliente', 'servizi', 'servizio',
        'aziende', 'azienda', 'persone', 'lavoro', 'with', 'from', 'that', 'this', 'their', 'about',
        // Parole generiche da profilo professionale: le usano quasi tutti, quindi
        // farle combaciare tra due profili non dice nulla sull'affinità.
        'business', 'networking', 'professionisti', 'professionista', 'professionali', 'professionale',
        'imprenditori', 'imprenditore', 'imprese', 'impresa', 'progetti', 'progetto', 'sviluppo',
        'crescita', 'crescere', 'collaborazioni', 'collaborazione', 'collaborare', 'contatti', 'nuove',
        'nuovi', 'nuova', 'nuovo', 'mercato', 'settore', 'attività', 'consulenza', 'soluzioni',
        'qualità', 'esperienza', 'obiettivi', 'obiettivo', 'opportunità', 'relazioni', 'conoscere',
        'italia', 'italiane', 'italiani', 'territorio', 'realtà', 'gestione', 'supporto', 'offrire',
        'offriamo', 'trovare', 'cerco', 'cerchiamo', 'partner', 'valore', 'insieme', 'sempre', 'grazie',
        'company', 'companies', 'clients', 'client', 'services', 'service', 'growth', 'people', 'projects',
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
        // Proporzionale a quanto si sovrappongono i due elenchi (in comune / totale
        // delle tipologie scelte dai due): una sola tipologia generica in comune su
        // tante non vale più il massimo come prima.
        $commonClients = array_values(array_intersect($a['client_type_ids'], $b['client_type_ids']));
        if ($commonClients) {
            $union = max(1, count(array_unique(array_merge($a['client_type_ids'], $b['client_type_ids']))));
            $breakdown['clients'] = (int) max(4, round(20 * count($commonClients) / $union));
            $names = array_slice(array_map(fn ($id) => $a['client_type_names'][$id] ?? '', $commonClients), 0, 2);
            $reason = ['key' => 'shared_clients', 'params' => ['types' => implode(', ', array_filter($names))]];
            $reasonsA[] = $reason;
            $reasonsB[] = $reason;
        }

        // ── 3. Territorio (15) ───────────────────────────────────────────────
        // Stesso comune 15, stessa provincia 12, stessa regione 9,
        // stessa area (Nord / Centro / Sud e isole) 4, altrimenti 0.
        if ($a['city_id'] && $a['city_id'] === $b['city_id']) {
            $breakdown['territory'] = 15;
            $reason = ['key' => 'same_city', 'params' => ['city' => $a['city_name']]];
        } elseif (! empty($a['province_id']) && $a['province_id'] === ($b['province_id'] ?? null)) {
            $breakdown['territory'] = 12;
            $reason = ['key' => 'same_province', 'params' => ['province' => $a['province_name'] ?? '']];
        } elseif ($a['region_id'] && $a['region_id'] === $b['region_id']) {
            $breakdown['territory'] = 9;
            $reason = ['key' => 'same_region', 'params' => ['region' => $a['region_name']]];
        } elseif (! empty($a['area']) && $a['area'] === ($b['area'] ?? null)) {
            $breakdown['territory'] = 4;
            $reason = null; // troppo generico per essere citato come motivo
        } else {
            $reason = null;
        }
        if ($reason) {
            $reasonsA[] = $reason;
            $reasonsB[] = $reason;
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
        $breakdown['goals'] = min(10, $hits * 3);
        if ($aGoalHits) {
            $reasonsA[] = ['key' => 'goals', 'params' => ['words' => implode(', ', array_slice($aGoalHits, 0, 3))]];
        }
        if ($bGoalHits) {
            $reasonsB[] = ['key' => 'goals', 'params' => ['words' => implode(', ', array_slice($bGoalHits, 0, 3))]];
        }

        // ── 6. Affidabilità (10) ─────────────────────────────────────────────
        $breakdown['reliability'] = (int) round(($this->reliability($a) + $this->reliability($b)) / 2);

        // Pesi: ogni criterio vale (punti ottenuti / punti massimi) × peso, poi tutto
        // viene riportato a 100. Con i pesi di default il risultato non cambia.
        $weights = $this->weights();
        $totalWeight = array_sum($weights);
        foreach (self::CRITERIA as $criterion => [$max]) {
            $breakdown[$criterion] = (int) round(100 * ($breakdown[$criterion] / $max) * $weights[$criterion] / $totalWeight);
        }

        $score = (int) min(100, array_sum($breakdown));

        // Un criterio con peso 0 non viene nemmeno citato tra i motivi.
        $reasonCriterion = ['you_seek' => 'profession', 'seeks_you' => 'profession', 'shared_clients' => 'clients',
            'same_city' => 'territory', 'same_province' => 'territory', 'same_region' => 'territory', 'same_sector' => 'sector', 'goals' => 'goals'];
        $keep = fn (array $r) => ($weights[$reasonCriterion[$r['key']] ?? ''] ?? 1) > 0;
        $reasonsA = array_values(array_filter($reasonsA, $keep));
        $reasonsB = array_values(array_filter($reasonsB, $keep));

        return [
            'score'     => $score,
            'breakdown' => $breakdown,
            'reasons_a' => array_slice($reasonsA, 0, 4),
            'reasons_b' => array_slice($reasonsB, 0, 4),
        ];
    }

    /** Area geografica della regione (dallo slug): nord, centro, sud oppure null. */
    public static function areaOf(?string $regionSlug): ?string
    {
        if (! $regionSlug) {
            return null;
        }
        $areas = [
            'nord'   => ['valle', 'aosta', 'piemonte', 'liguria', 'lombardia', 'trentino', 'alto-adige', 'veneto', 'friuli', 'emilia'],
            'centro' => ['toscana', 'umbria', 'marche', 'lazio'],
            'sud'    => ['abruzzo', 'molise', 'campania', 'puglia', 'basilicata', 'calabria', 'sicilia', 'sardegna'],
        ];
        foreach ($areas as $area => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($regionSlug, $needle)) {
                    return $area;
                }
            }
        }

        return null;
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
