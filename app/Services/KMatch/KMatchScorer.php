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

    /** "Chi posso presentare": punti se uno può presentare chi l'altro cerca, e se vale per entrambi. */
    public const INTRO_FLAG = 'kmatch_can_introduce';
    private const INTRO_ONE_SIDE = 8;
    private const INTRO_BOTH_SIDES = 12;

    /** Calcolo migliorato: punti in più a chi si cerca a vicenda. */
    public const MUTUAL_BONUS = 15;

    /** Parole corte che contano (le altre sotto le 5 lettere sono quasi sempre articoli e preposizioni). */
    private const SHORT_WORDS = [
        'seo', 'sem', 'web', 'app', 'crm', 'erp', 'hr', 'pmi', 'b2b', 'b2c', 'iso', 'gdpr', 'pr', 'adv', 'ads', 'cad', 'bim',
        'sito', 'siti', 'casa', 'case', 'foto', 'logo', 'moda', 'vino', 'vini', 'food', 'auto', 'arte', 'bar',
    ];

    /** Sigle uguali a parole italiane comuni: contano solo se scritte in maiuscolo. */
    private const UPPERCASE_WORDS = ['AI', 'IA', 'IT', 'PA'];

    /** @var array<string,float>|null */
    private ?array $weights = null;

    private ?bool $improved = null;

    private ?bool $reciprocal = null;

    private ?bool $readsProfiles = null;

    private ?ProfileTopics $topics = null;

    /** @var array<string,array{main:array<string,string>, offers:array<string,string>, wants:array<string,string>, seeks:array<string,string>, offer:string, goals:string}> */
    private array $readCache = [];

    /** Punti massimi del calcolo reciproco: quanto uno serve all'altro conta più di tutto il resto insieme. */
    private const RECIPROCAL_MAX = ['need' => 60, 'clients' => 20, 'territory' => 12, 'sector' => 8];

    private const PROFESSION_REASONS = ['you_seek', 'seeks_you', 'you_seek_near', 'seeks_near', 'complementary'];

    /** Il lato più debole della coppia pesa il 70%: un match deve servire a entrambi. */
    private const WEAK_SIDE = 0.7;

    /** @var array<string,array<string,string>> radici già calcolate */
    private array $rootsCache = [];

    private ?self $plain = null;

    /**
     * Calcolo reciproco (flag ai_matching, chiave calcolo_reciproco):
     * 'off' (default), 'confronto' = gira accanto a quello attuale senza inviare nulla,
     * 'on' (valore 1) = sostituisce quello attuale, anche nelle percentuali della directory.
     */
    public static function reciprocalMode(): string
    {
        $value = mb_strtolower(trim((string) (\App\Services\Features::settings('ai_matching')['calcolo_reciproco'] ?? '')));

        return match ($value) {
            '1' => 'on',
            'confronto' => 'compare',
            default => 'off',
        };
    }

    public function usesReciprocal(): bool
    {
        return $this->reciprocal ??= self::reciprocalMode() === 'on';
    }

    /** Calcolo migliorato, acceso da Admin › Feature flags › ai_matching con calcolo_migliorato = 1. */
    public function improved(): bool
    {
        return $this->improved ??= (bool) (int) (\App\Services\Features::settings('ai_matching')['calcolo_migliorato'] ?? 0)
            || $this->readsProfiles();
    }

    /**
     * Lettura dei testi del profilo (bio compresa), ambiti simili e professioni complementari.
     * Accesa da Admin › Feature flags › ai_matching con leggi_profili = 1 (accende anche il
     * calcolo migliorato). Tutto a regole: nessun testo esce dal sito.
     */
    public function readsProfiles(): bool
    {
        return $this->readsProfiles ??= (bool) (int) (\App\Services\Features::settings('ai_matching')['leggi_profili'] ?? 0);
    }

    /**
     * Cosa si capisce dai testi di una persona: ambito principale (dalle professioni o, se non
     * dicono nulla, dai testi), ambiti offerti, ambiti che vuole incontrare e professioni cercate.
     *
     * @return array{main:array<string,string>, offers:array<string,string>, wants:array<string,string>, seeks:array<string,string>, offer:string, goals:string}
     */
    private function read(array $p): array
    {
        $key = md5(serialize([$p['offer'], $p['bio'] ?? '', $p['goals'], $p['profession_names'] ?? [], $p['interest_names'] ?? []]));
        if (isset($this->readCache[$key])) {
            return $this->readCache[$key];
        }
        $t = $this->topics ??= new ProfileTopics();

        [$bioOffers, $bioWants] = $t->split($p['bio'] ?? '');
        [$offers, $served] = $t->split($p['offer']);
        $byProfession = $t->in(implode("\n", $p['profession_names'] ?? []));
        $byText = $t->in($offers) + $t->in($bioOffers);
        $main = $byProfession ?: $byText;

        return $this->readCache[$key] = [
            'main'   => $main,
            'offers' => $main + $byText,
            // Il proprio ambito negli obiettivi ("farmi conoscere come fotografo") non è una ricerca.
            'wants'  => array_diff_key($t->in($p['goals']) + $t->in($bioWants) + $t->in($served), $main),
            'seeks'  => $t->in(implode("\n", $p['interest_names'] ?? [])),
            // Per le parole in comune la bio serve solo a chi ha lasciato vuoti gli altri campi.
            'offer'  => ($p['offer_empty'] ?? false) ? trim($p['offer'] . "\n" . $bioOffers) : (string) $p['offer'],
            'goals'  => trim(strip_tags((string) $p['goals'])) === '' ? $bioWants : (string) $p['goals'],
        ];
    }

    /** Stesso mestiere e nessuno dei due cerca l'altro: sono concorrenti, non un buon match. */
    private function competitors(array $a, array $b): bool
    {
        $common = array_intersect($a['profession_ids'], $b['profession_ids']);

        return $common !== []
            && (count($common) === count($a['profession_ids']) || count($common) === count($b['profession_ids']))
            && ! array_intersect($a['interest_ids'], $b['profession_ids'])
            && ! array_intersect($b['interest_ids'], $a['profession_ids']);
    }

    /** L'obiettivo della settimana trova risposta in quello che $b offre? */
    public function goalMatches(string $goal, array $b): bool
    {
        $offer = ($b['offer'] ?? '') . ' ' . implode(' ', $b['profession_names'] ?? []) . ' ' . implode(' ', $b['client_type_names'] ?? []);
        if ($this->sharedWords($goal, $offer)) {
            return true;
        }

        return $this->readsProfiles()
            && array_intersect_key(($this->topics ??= new ProfileTopics())->in($goal), $this->read($b)['main']) !== [];
    }

    /** Per i test o per confrontare i due calcoli. */
    public function withImproved(bool $improved): static
    {
        $clone = clone $this;
        $clone->improved = $improved;
        $clone->plain = null;

        return $clone;
    }

    /** Impronta delle impostazioni, per le chiavi di cache dei punteggi. */
    public function signature(): string
    {
        return json_encode([$this->weights(), $this->improved(), $this->usesReciprocal(), $this->readsProfiles(), \App\Services\Features::isOn(self::INTRO_FLAG)]);
    }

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
        $clone->plain = null;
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
        return $this->usesReciprocal() ? $this->reciprocal($a, $b) : $this->withIntroductions($a, $b, $this->classic($a, $b));
    }

    /**
     * "Chi posso presentare": i contatti di uno incrociati con le professioni e i clienti che cerca
     * l'altro. Senza scelte nel profilo (o con la funzione spenta) il risultato non cambia.
     */
    private function withIntroductions(array $a, array $b, array $result): array
    {
        $aHelpsB = $this->introducible($a, $b);
        $bHelpsA = $this->introducible($b, $a);
        if ((! $aHelpsB && ! $bHelpsA) || $this->competitors($a, $b)) {
            return $result;
        }

        $bonus = $aHelpsB && $bHelpsA ? self::INTRO_BOTH_SIDES : self::INTRO_ONE_SIDE;
        $before = $result['score'];
        $result['score'] = min(100, $before + $bonus);
        $result['breakdown']['introductions'] = $result['score'] - $before;
        if (isset($result['sides'])) {
            $result['sides'] = array_map(fn (int $side) => min(100, $side + $bonus), $result['sides']);
            $result['professional'] = true;
        }

        // Subito dopo il primo motivo; prima quello che si riceve, poi quello che si dà
        foreach (['reasons_a' => [$bHelpsA, $aHelpsB], 'reasons_b' => [$aHelpsB, $bHelpsA]] as $side => [$gets, $gives]) {
            $new = [];
            foreach (['can_introduce' => $gets, 'you_introduce' => $gives] as $key => $names) {
                if ($names) {
                    $new[] = ['key' => $key, 'params' => ['names' => implode(', ', array_slice($names, 0, 3))]];
                }
            }
            array_splice($result[$side], 1, 0, $new);
            $result[$side] = array_slice($result[$side], 0, 4);
        }

        return $result;
    }

    /**
     * Chi può presentare una persona, per mostrarlo nelle pagine (vuoto se la funzione è spenta).
     *
     * @return array<int,string>
     */
    public static function introduces(?\App\Models\MemberProfile $profile, int $limit = 8): array
    {
        if (! $profile || ! \App\Services\Features::enabled(self::INTRO_FLAG)) {
            return [];
        }

        return $profile->introClientTypes->pluck('name')->merge($profile->introProfessions->pluck('name'))->take($limit)->values()->all();
    }

    /** Nomi di chi $x può presentare a $y, tra professioni e clienti che $y cerca. */
    private function introducible(array $x, array $y): array
    {
        $seeks = array_flip([...$y['interest_ids'], ...array_filter([$y['goal_profession_id'] ?? null])]);
        // Se è $x stesso a fare quel mestiere conta già come professione cercata
        $professions = array_diff_key(array_intersect_key($x['intro_profession_names'] ?? [], $seeks), array_flip($x['profession_ids']));
        $clients = array_intersect_key($x['intro_client_names'] ?? [], array_flip($y['client_type_ids']));

        return array_values([...array_values($clients), ...array_values($professions)]);
    }

    /**
     * Calcolo reciproco: quanto B serve ad A e quanto A serve a B, più il contesto in comune
     * (clienti, territorio, settore). L'affidabilità non entra nella percentuale: misura il
     * comportamento di una persona, non quanto due persone sono adatte.
     *
     * `professional` = c'è un motivo professionale; senza, la coppia non va proposta.
     * `sides` = punteggio visto da A e da B.
     *
     * @return array{score:int, breakdown:array<string,int>, reasons_a:array<int,array>, reasons_b:array<int,array>, sides:array{0:int,1:int}, professional:bool}
     */
    public function reciprocal(array $a, array $b): array
    {
        // Contesto e relativi motivi dal calcolo attuale, a pesi standard e con le parole migliorate.
        if ($this->plain === null) {
            $this->plain = $this->withImproved(true)->withWeights([]);
            $this->plain->reciprocal = false;
        }
        $context = $this->plain->classic($a, $b, 10);

        $w = $this->weights();
        $factor = [
            'need'      => ($w['profession'] + $w['goals']) / 45,
            'clients'   => $w['clients'] / 20,
            'territory' => $w['territory'] / 15,
            'sector'    => $w['sector'] / 10,
        ];
        $total = 0.0;
        foreach (self::RECIPROCAL_MAX as $part => $max) {
            $total += $max * $factor[$part];
        }
        if ($total <= 0) {
            $factor = array_fill_keys(array_keys(self::RECIPROCAL_MAX), 1.0);
            $total = 100.0;
        }

        $points = [];
        foreach (['clients', 'territory', 'sector'] as $part) {
            $share = $context['breakdown'][$part] / self::CRITERIA[$part][0];
            $points[$part] = (int) round(100 * $share * self::RECIPROCAL_MAX[$part] * $factor[$part] / $total);
        }

        $aNeedsB = $this->need($a, $b, $w);
        $bNeedsA = $this->need($b, $a, $w);
        $scale = 100 * $factor['need'] / $total;
        $common = array_sum($points);
        $sideA = min(100, (int) round($this->usefulness($aNeedsB['points'], $bNeedsA['points']) * $scale) + $common);
        $sideB = min(100, (int) round($this->usefulness($bNeedsA['points'], $aNeedsB['points']) * $scale) + $common);
        $score = (int) round(self::WEAK_SIDE * min($sideA, $sideB) + (1 - self::WEAK_SIDE) * max($sideA, $sideB));

        $byProfession = $aNeedsB['profession'] || $bNeedsA['profession'];
        $breakdown = [
            'profession'  => $byProfession ? max(0, $score - $common) : 0,
            'clients'     => $points['clients'],
            'territory'   => $points['territory'],
            'sector'      => $points['sector'],
            'goals'       => $byProfession ? 0 : max(0, $score - $common),
            'reliability' => 0,
        ];

        return $this->withIntroductions($a, $b, [
            'score'        => $score,
            'breakdown'    => $breakdown,
            'reasons_a'    => $this->reciprocalReasons($context['reasons_a'], $aNeedsB, $bNeedsA, $w),
            'reasons_b'    => $this->reciprocalReasons($context['reasons_b'], $bNeedsA, $aNeedsB, $w),
            'sides'        => [$sideA, $sideB],
            'professional' => $aNeedsB['points'] > 0 || $bNeedsA['points'] > 0,
        ]);
    }

    /** Quanto l'incontro serve a una persona (0-60): trovare chi cerca vale più che essere cercati. */
    private function usefulness(int $seeks, int $isSought): float
    {
        return max($seeks, 0.6 * $isSought) + ($seeks > 0 && $isSought > 0 ? 10 : 0);
    }

    /**
     * Quanto $x cerca quello che $y offre: professione cercata (anche nell'obiettivo della
     * settimana) 50, parole degli obiettivi nella professione o almeno due nell'offerta 40, una 25.
     * Leggendo i profili: ambito cercato negli obiettivi o nella bio 40 (25 se $y lo cita soltanto),
     * professione vicina a quella cercata 35, professioni che si completano 20.
     *
     * @return array{points:int, profession:bool, words:array<int,string>, weekly:?string, near:bool, partners:bool}
     */
    private function need(array $x, array $y, array $weights): array
    {
        $points = 0;
        $weekly = null;
        $words = [];
        $goal = trim((string) ($x['goal_text'] ?? ''));
        $goalProfession = $x['goal_profession_id'] ?? null;

        $profession = $weights['profession'] > 0 && array_intersect($x['interest_ids'], $y['profession_ids']) !== [];
        if ($profession) {
            $points = 50;
        }
        if ($goalProfession && in_array($goalProfession, $y['profession_ids'], true)) {
            $points = 50;
            $weekly = $goal !== '' ? $goal : ($y['profession_names'][$goalProfession] ?? '');
        }

        $reads = $this->readsProfiles();
        $competitors = $reads && $this->competitors($x, $y);
        $readX = $reads ? $this->read($x) : null;
        $readY = $reads ? $this->read($y) : null;

        if ($weights['goals'] > 0 && ! $competitors) {
            $names = implode(' ', $y['profession_names'] ?? []);
            $offer = ($readY['offer'] ?? $y['offer']) . ' ' . $names;
            foreach (['goals' => $readX['goals'] ?? (string) $x['goals'], 'weekly' => $goal] as $kind => $wanted) {
                $hits = $this->plain->sharedWords($wanted, $offer);
                if ($hits === []) {
                    continue;
                }
                $strong = count($hits) > 1 || $this->plain->sharedWords($wanted, $names) !== [];
                $points = max($points, $strong ? 40 : 25);
                if ($kind === 'goals') {
                    $words = array_slice($hits, 0, 3);
                } else {
                    $weekly ??= $goal;
                }
            }

            if ($reads) {
                $asPro = array_intersect_key($readX['wants'], $readY['main']);
                $mentioned = array_intersect_key($readX['wants'], $readY['offers']);
                if ($mentioned) {
                    $points = max($points, $asPro ? 40 : 25);
                    $words = $words ?: array_slice(array_values(array_unique($asPro ?: $mentioned)), 0, 3);
                }
                if ($weekly === null && $goal !== '' && $this->plain->goalMatches($goal, ['client_type_names' => []] + $y)) {
                    $points = max($points, 40);
                    $weekly = $goal;
                }
            }
        }

        $near = $partners = false;
        if ($reads && ! $competitors && ! $profession && $weights['profession'] > 0) {
            $near = array_intersect_key($readX['seeks'], $readY['main']) !== [];
            $partners = $this->topics->complementary($readX['main'], $readY['main']);
            $points = max($points, $near ? 35 : 0, $partners ? 20 : 0);
        }

        return ['points' => $points, 'profession' => $profession || $near || $partners || ($weekly !== null && $points === 50),
            'words' => $words, 'weekly' => $weekly, 'near' => $near, 'partners' => $partners];
    }

    /**
     * Prima i motivi professionali, poi il contesto. L'obiettivo della settimana
     * dell'altra persona non viene rivelato.
     *
     * @return array<int,array>
     */
    private function reciprocalReasons(array $context, array $mine, array $theirs, array $weights): array
    {
        $reasons = [];
        if ($mine['weekly'] !== null && $mine['weekly'] !== '') {
            $reasons[] = ['key' => 'weekly_goal', 'params' => ['goal' => $mine['weekly']]];
        }
        foreach ($context as $reason) {
            if (in_array($reason['key'], self::PROFESSION_REASONS, true)) {
                $reasons[] = $reason;
            }
        }
        if ($mine['words']) {
            $reasons[] = ['key' => 'goals', 'params' => ['words' => implode(', ', $mine['words'])]];
        }
        if ($theirs['words']) {
            $reasons[] = ['key' => 'seeks_offer', 'params' => ['words' => implode(', ', $theirs['words'])]];
        }
        foreach ($context as $reason) {
            if (! in_array($reason['key'], [...self::PROFESSION_REASONS, 'goals'], true)) {
                $reasons[] = $reason;
            }
        }

        return array_slice($this->withoutIgnored($reasons, $weights), 0, 4);
    }

    /** Un criterio con peso 0 non viene nemmeno citato tra i motivi. */
    private function withoutIgnored(array $reasons, array $weights): array
    {
        $criterion = ['you_seek' => 'profession', 'seeks_you' => 'profession',
            'you_seek_near' => 'profession', 'seeks_near' => 'profession', 'complementary' => 'profession', 'shared_clients' => 'clients',
            'same_city' => 'territory', 'same_province' => 'territory', 'same_region' => 'territory', 'same_sector' => 'sector',
            'goals' => 'goals', 'seeks_offer' => 'goals'];

        return array_values(array_filter($reasons, fn (array $r) => ($weights[$criterion[$r['key']] ?? ''] ?? 1) > 0));
    }

    /**
     * Calcolo attuale: un solo punteggio per la coppia.
     *
     * @return array{score:int, breakdown:array<string,int>, reasons_a:array<int,array>, reasons_b:array<int,array>}
     */
    public function classic(array $a, array $b, int $maxReasons = 4): array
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

        // Leggendo i profili: professione vicina a quella cercata (18, 25 se vale per entrambi) o
        // professioni che si completano (12). Chi è già cercato da un lato arriva a 30.
        $reads = $this->readsProfiles();
        $competitors = $reads && $this->competitors($a, $b);
        $readA = $reads ? $this->read($a) : null;
        $readB = $reads ? $this->read($b) : null;
        if ($reads && ! $competitors) {
            $aNear = ! $aWantsB && array_intersect_key($readA['seeks'], $readB['main']);
            $bNear = ! $bWantsA && array_intersect_key($readB['seeks'], $readA['main']);
            $partners = $this->topics->complementary($readA['main'], $readB['main']);
            $nameA = (string) (array_values($a['profession_names'] ?? [])[0] ?? '');
            $nameB = (string) (array_values($b['profession_names'] ?? [])[0] ?? '');
            if ($aWantsB || $bWantsA) {
                $breakdown['profession'] = $aNear || $bNear || $partners ? max(30, $breakdown['profession']) : $breakdown['profession'];
            } elseif ($aNear || $bNear) {
                $breakdown['profession'] = $aNear && $bNear ? 25 : 18;
            } elseif ($partners) {
                $breakdown['profession'] = 12;
            }
            if ($aNear && $nameB !== '') {
                $reasonsA[] = ['key' => 'you_seek_near', 'params' => ['profession' => $nameB]];
                $reasonsB[] = ['key' => 'seeks_near', 'params' => ['profession' => $nameB]];
            }
            if ($bNear && $nameA !== '') {
                $reasonsB[] = ['key' => 'you_seek_near', 'params' => ['profession' => $nameA]];
                $reasonsA[] = ['key' => 'seeks_near', 'params' => ['profession' => $nameA]];
            }
            if ($partners && ! $reasonsA && $nameA !== '' && $nameB !== '') {
                $reasonsA[] = $reasonsB[] = ['key' => 'complementary', 'params' => ['first' => $nameA, 'second' => $nameB]];
            }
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
        } elseif ($commonCategories = array_values(array_intersect($a['category_ids'], $b['category_ids']))) {
            // Il campo "settore" non è più nel profilo: nel calcolo migliorato la categoria
            // in comune vale tutti i punti del criterio.
            $breakdown['sector'] = $this->improved() ? 10 : 5;
            $category = $a['category_names'][$commonCategories[0]] ?? '';
            if ($this->improved() && $category !== '') {
                $reason = ['key' => 'same_sector', 'params' => ['sector' => $category]];
                $reasonsA[] = $reason;
                $reasonsB[] = $reason;
            }
        }

        // ── 5. Obiettivi ↔ offerta (10) ──────────────────────────────────────
        $aGoalHits = $this->sharedWords($readA['goals'] ?? $a['goals'], $readB['offer'] ?? $b['offer']);
        $bGoalHits = $this->sharedWords($readB['goals'] ?? $b['goals'], $readA['offer'] ?? $a['offer']);
        $hits = max(count($aGoalHits), count($bGoalHits));
        $breakdown['goals'] = min(10, $hits * 3);
        if ($reads) {
            // Stesso ambito detto con parole diverse: 7 se è il mestiere dell'altro, 3 se lo cita soltanto.
            foreach ([[$readA, $readB, &$aGoalHits], [$readB, $readA, &$bGoalHits]] as [$x, $y, &$found]) {
                $asPro = array_intersect_key($x['wants'], $y['main']);
                $mentioned = array_intersect_key($x['wants'], $y['offers']);
                $breakdown['goals'] = max($breakdown['goals'], $asPro ? 7 : ($mentioned ? 3 : 0));
                $found = $found ?: array_values(array_unique($asPro ?: $mentioned));
            }
            unset($found);
        }
        if ($competitors) { // stesso mestiere: parole e categorie uguali non sono un motivo per incontrarsi
            $aGoalHits = $bGoalHits = [];
            $breakdown['goals'] = $breakdown['sector'] = 0;
        }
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

        // Chi si cerca a vicenda è già un buon match: senza questo, due persone di zone
        // lontane si fermavano a 45 punti e restavano sotto la soglia.
        if ($this->improved() && $aWantsB && $bWantsA && $weights['profession'] > 0) {
            $breakdown['mutual'] = self::MUTUAL_BONUS;
        }

        $score = (int) min(100, array_sum($breakdown));

        $reasonsA = $this->withoutIgnored($reasonsA, $weights);
        $reasonsB = $this->withoutIgnored($reasonsB, $weights);

        return [
            'score'     => $score,
            'breakdown' => $breakdown,
            'reasons_a' => array_slice($reasonsA, 0, $maxReasons),
            'reasons_b' => array_slice($reasonsB, 0, $maxReasons),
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

    /**
     * Parole di $wanted che si ritrovano in $offered.
     *
     * @return array<int,string>
     */
    public function sharedWords(?string $wanted, ?string $offered): array
    {
        if (! $this->improved()) {
            return array_values(array_intersect($this->tokens($wanted), $this->tokens($offered)));
        }

        return array_values(array_intersect_key($this->roots($wanted), $this->roots($offered)));
    }

    /**
     * Radice => parola come è scritta: "fotografo" e "fotografi" hanno la stessa radice.
     * Tiene anche le sigle utili (SEO, HR, AI...).
     *
     * @return array<string,string>
     */
    public function roots(?string $text): array
    {
        $text = strip_tags((string) $text);
        if (isset($this->rootsCache[$text])) {
            return $this->rootsCache[$text];
        }
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // In un testo scritto tutto in maiuscolo "AI" è una preposizione.
        $allCaps = $text === mb_strtoupper($text);

        static $stopRoots = null;
        $stopRoots ??= array_fill_keys(array_map([self::class, 'root'], self::STOPWORDS), true);

        $out = [];
        foreach ($words as $word) {
            $lower = mb_strtolower($word);
            if (in_array($word, self::UPPERCASE_WORDS, true)) {
                if (! $allCaps || count($words) === 1) {
                    $out[$word === 'IA' ? 'ai' : $lower] ??= $word;
                }
                continue;
            }
            $root = self::root($lower);
            if ($root === 'consulent' && $this->readsProfiles()) {
                continue; // "consulenti" da solo non dice di cosa: lo riconosce ProfileTopics
            }
            if (in_array($lower, self::SHORT_WORDS, true)) {
                $out[$root] ??= mb_strlen($lower) <= 3 ? mb_strtoupper($lower) : $lower;
            } elseif (mb_strlen($lower) >= 5 && ! ctype_digit($lower) && ! isset($stopRoots[$root])) {
                $out[$root] ??= $lower;
            }
        }

        return $this->rootsCache[$text] = $out;
    }

    /** Toglie la desinenza: "turistico", "turistici" e "turistiche" → "turistic". */
    private static function root(string $word): string
    {
        if (mb_strlen($word) < 4) {
            return $word;
        }
        $root = preg_replace('/(?<=\p{L}{3})(?:i[aeo]|[aeiouàèéìòù])$/u', '', $word) ?? $word;

        return preg_replace('/(?<=[cg])h$/u', '', $root) ?? $root;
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
