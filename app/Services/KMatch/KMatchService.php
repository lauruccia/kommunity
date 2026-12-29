<?php

namespace App\Services\KMatch;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Enums\SubscriptionStatus;
use App\Models\MemberMatch;
use App\Models\MemberIntroduction;
use App\Models\MemberMatchInterest;
use App\Notifications\KMatchIntroductionNotification;
use App\Models\MemberMatchRun;
use App\Models\MemberMatchSuggestion;
use App\Models\MemberProfile;
use App\Models\Profession;
use App\Models\User;
use App\Notifications\KMatchProposedNotification;
use App\Notifications\KMatchReminderNotification;
use App\Services\Features;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * K-Meet: genera i match automatici, li notifica e ne gestisce il ciclo
 * di vita (promemoria, scadenza, sostituzione).
 *
 * Impostazioni dal feature flag `ai_matching` (Admin › Feature flags):
 *   min_score, per_run, max_open, expire_days, reminder_days ("7,14"),
 *   require_subscription (1/0, default 0 = K-Meet per tutti i membri), exclude_recent_days,
 *   peso_professione/peso_clienti/peso_territorio/peso_settore/peso_obiettivi/peso_affidabilita
 *   (pesi dell'affinità, vedi KMatchScorer),
 *   calcolo_migliorato (1/0, default 0: parole simili, sigle, chi si cerca a vicenda, vedi KMatchScorer),
 *   leggi_profili (1/0, default 0: legge anche la bio, ambiti simili e professioni complementari, vedi ProfileTopics),
 *   calcolo_reciproco (0 / confronto / 1: nuovo calcolo, vedi KMatchScorer::reciprocalMode()),
 *   pubblico (tutti/admin/volontari) e volontari (email o ID): chi vede e riceve K-Meet,
 *   approvazione_admin (1/0: i match calcolati aspettano l'ok in Admin › Match da approvare).
 */
class KMatchService
{
    public const FREQUENCY_DAYS = ['weekly' => 6, 'biweekly' => 13, 'monthly' => 27];

    /**
     * Criterio di scelta, a turno per ogni utente:
     * top = massima affinità, variety = settore/professione diversi dagli ultimi 2 match,
     * active = membri attivi e affidabili.
     */
    public const CRITERIA = ['top', 'variety', 'active'];

    /** L'obiettivo della settimana vale per 8 giorni (copre il lunedì successivo). */
    public const GOAL_DAYS = 8;

    /** Match a settimana che l'utente può chiedere. */
    public const MAX_PER_WEEK = 3;

    private ?KMatchLearning $learning = null;

    /** Chi conosce chi, letto una volta sola per ogni calcolo. */
    private ?MemberNetwork $network = null;

    public function __construct(private readonly KMatchScorer $scorer) {}

    private function network(): MemberNetwork
    {
        return $this->network ??= app(MemberNetwork::class);
    }

    /** Persone nuove che l'incontro avvicina ai due, insieme (0 se la funzione è spenta). */
    private function doors(int $a, int $b): int
    {
        return Features::isOn(MemberNetwork::DOORS_FLAG) ? $this->network()->opens($a, $b) + $this->network()->opens($b, $a) : 0;
    }

    /** Cosa si è imparato da voti, rifiuti e scarti (nessun effetto se è spento). */
    private function learning(): KMatchLearning
    {
        return $this->learning ??= KMatchLearning::load();
    }

    /** K-Meet è acceso per $user (default: chi è collegato)? */
    public static function enabled(?User $user = null): bool
    {
        $user ??= auth()->user();

        // Senza utente (cron) conta solo l'interruttore: snapshots() lascia comunque
        // fuori chi non è tra gli admin o i volontari, se K-Meet è riservato a loro.
        return Features::isOn('ai_matching') && ($user === null || Features::allows('ai_matching', $user));
    }

    /** @return array<string,mixed> */
    public function settings(): array
    {
        $s = Features::settings('ai_matching') ?? [];

        return [
            'min_score'            => (int) ($s['min_score'] ?? 50),
            'per_run'              => max(1, (int) ($s['per_run'] ?? 1)),
            'max_open'             => max(1, (int) ($s['max_open'] ?? 3)),
            'expire_days'          => max(1, (int) ($s['expire_days'] ?? 21)),
            'reminder_days'        => array_values(array_filter(array_map('intval', explode(',', (string) ($s['reminder_days'] ?? '7,14'))))),
            'require_subscription' => (bool) (int) ($s['require_subscription'] ?? 0),
            'exclude_recent_days'  => (int) ($s['exclude_recent_days'] ?? 180),
            'contact_nudge_hours'  => max(1, (int) ($s['contact_nudge_hours'] ?? 48)),
            'penalty_days'         => max(1, (int) ($s['penalty_days'] ?? 180)),
            // 1 = il calcolo prepara suggerimenti che un admin approva prima dell'invio
            // off | compare (gira accanto a quello attuale, senza invii) | on
            'reciprocal'           => KMatchScorer::reciprocalMode(),
            'admin_review'         => (bool) (int) ($s['approvazione_admin'] ?? 0),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Calcolo settimanale
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Esegue un giro completo. Con $onlyUserId calcola solo per quell'utente
     * (usato per proporre subito un sostituto dopo un "non fa per me").
     */
    public function run(?int $onlyUserId = null, bool $respectFrequency = true): MemberMatchRun
    {
        $settings = $this->settings();
        $this->network = null;
        $this->learning = null; // i voti arrivati nel frattempo contano da subito
        $run = MemberMatchRun::query()->create(['started_at' => now()]);

        $snapshots = $this->snapshots($settings);
        $openCount = $this->openCounts();
        $lastProposed = $this->lastProposedAt();
        $excluded = $this->excludedPairs($settings);
        $createdThisRun = [];
        $currentKeys = [];
        $pairs = 0;

        $seekers = $onlyUserId !== null
            ? array_filter($snapshots, fn ($s) => $s['user_id'] === $onlyUserId)
            : $snapshots;

        // Chi ha meno match aperti va servito per primo.
        uasort($seekers, fn ($x, $y) => ($openCount[$x['user_id']] ?? 0) <=> ($openCount[$y['user_id']] ?? 0));

        $history = $this->recentHistory(array_keys($seekers));
        $interests = $this->interestMap();

        // Confronto: il calcolo reciproco prepara il suo piano dalla stessa situazione di partenza.
        // Serve il giudizio degli admin, quindi gira solo con l'approvazione accesa.
        $comparison = $settings['reciprocal'] === 'compare' && $settings['admin_review'] && $onlyUserId === null
            ? $this->comparisonPlan($snapshots, $openCount, $lastProposed, $excluded, $interests, $settings)
            : null;

        if ($settings['reciprocal'] === 'on') {
            $plan = $this->planReciprocal($snapshots, $openCount, $lastProposed, $excluded, $interests, $settings, $onlyUserId, $respectFrequency);
            foreach ($plan as [$aId, $bId, $result]) {
                $settings['admin_review']
                    ? $this->createSuggestion($aId, $bId, $result, $onlyUserId !== null ? 'replacement' : 'auto')
                    : $this->createPair($aId, $bId, $result, 'auto');
                $pairs++;
            }
            $seekers = $onlyUserId !== null ? $seekers : $snapshots;
        }

        // Un match a testa per giro; altri giri solo per chi ha chiesto 2 o 3 match a settimana.
        $turns = [];
        $maxTurns = $onlyUserId !== null ? 1 : max([1, ...array_map(fn ($s) => $this->perRun($s, $settings), array_values($seekers))]);
        for ($turn = 1; $turn <= $maxTurns; $turn++) {
            foreach ($seekers as $s) {
                $turns[] = [$turn, $s];
            }
        }

        foreach ($settings['reciprocal'] === 'on' ? [] : $turns as [$turn, $a]) {
            if (($createdThisRun[$a['user_id']] ?? 0) >= $turn) {
                continue; // in questo giro ha già la sua persona
            }
            $aId = $a['user_id'];

            if (($createdThisRun[$aId] ?? 0) >= $this->perRun($a, $settings) || ($openCount[$aId] ?? 0) >= $this->maxOpen($a, $settings)) {
                continue;
            }
            if ($respectFrequency && ! $this->dueByFrequency($a, $lastProposed[$aId] ?? null)) {
                continue;
            }

            $candidates = [];
            foreach ($snapshots as $b) {
                $bId = $b['user_id'];
                if (! $this->canMeet($a, $b, $excluded, $interests)) {
                    continue;
                }
                if (($openCount[$bId] ?? 0) >= $this->maxOpen($b, $settings)) {
                    continue;
                }
                // Anche chi viene scelto ha diritto al suo ritmo: non più match di quanti ne
                // vuole nello stesso lunedì, né prima del tempo se ha chiesto "uno al mese".
                if (($createdThisRun[$bId] ?? 0) >= $this->perRun($b, $settings)) {
                    continue;
                }
                if (($respectFrequency || $b['frequency'] !== 'weekly') && ! $this->dueByFrequency($b, $lastProposed[$bId] ?? null)) {
                    continue;
                }
                $result = $this->learning()->adjust($a, $b, $this->applyGoal($a, $b, $this->scorer->score($a, $b)));
                // "Mi interessa" insegna all'algoritmo: +10 a chi è stato scelto
                if (($interests[$aId][$bId] ?? null) === MemberMatchInterest::LIKE) {
                    $result['score'] = min(100, $result['score'] + 10);
                }
                if ($result['score'] < $settings['min_score']) {
                    continue;
                }
                $candidates[] = ['b' => $b, 'result' => $result, 'doors' => $this->doors($aId, $bId)];
            }

            if ($candidates === []) {
                continue;
            }

            $h = $history[$aId] ?? ['count' => 0, 'categories' => [], 'professions' => []];
            $criterion = self::CRITERIA[($h['count'] + ($createdThisRun[$aId] ?? 0)) % count(self::CRITERIA)];
            [$best, $criterion] = $this->pick($candidates, $criterion, $h);
            $best['result']['breakdown']['criterion'] = $criterion;
            $history[$aId] = ['count' => $h['count'] + 1] + $h;

            $bId = $best['b']['user_id'];
            if ($settings['admin_review']) {
                $pairKey = MemberMatch::pairKey($aId, $bId);
                if ($comparison !== null) {
                    $new = $this->scorer->reciprocal($a, $best['b']);
                    $best['result']['confronto'] = ['score' => $new['score'], 'sides' => $new['sides'], 'professional' => $new['professional'], 'selected' => isset($comparison[$pairKey])];
                    $currentKeys[$pairKey] = [$aId, $bId];
                }
                $this->createSuggestion($aId, $bId, $best['result'], $onlyUserId !== null ? 'replacement' : 'auto');
            } else {
                $this->createPair($aId, $bId, $best['result'], 'auto');
            }
            $excluded[MemberMatch::pairKey($aId, $bId)] = true;
            $openCount[$aId] = ($openCount[$aId] ?? 0) + 1;
            $openCount[$bId] = ($openCount[$bId] ?? 0) + 1;
            $createdThisRun[$aId] = ($createdThisRun[$aId] ?? 0) + 1;
            $createdThisRun[$bId] = ($createdThisRun[$bId] ?? 0) + 1;
            $pairs++;
        }

        $compared = $comparison !== null ? $this->saveComparison($comparison, $currentKeys) : '';

        $run->update([
            'finished_at'      => now(),
            'users_considered' => count($seekers),
            'pairs_created'    => $pairs,
            'notes'            => trim(($onlyUserId ? 'Sostituto per utente #' . $onlyUserId . ' ' : '') . ($settings['admin_review'] && $pairs ? 'In attesa di approvazione admin ' : '') . $compared) ?: null,
        ]);

        return $run;
    }

    /** Le due persone possono incontrarsi? (a prescindere da punteggio, frequenza e match aperti) */
    private function canMeet(array $a, array $b, array $excluded, array $interests): bool
    {
        [$aId, $bId] = [$a['user_id'], $b['user_id']];
        if ($aId === $bId || isset($excluded[MemberMatch::pairKey($aId, $bId)])) {
            return false;
        }
        if (! $this->compatibleScope($a, $b) || ! $this->compatibleScope($b, $a)) {
            return false;
        }
        if ($a['main_profession_id'] && $a['main_profession_id'] === $b['main_profession_id']) {
            return false; // stessa professione principale = concorrenti
        }
        if ($this->learning()->blocks($a, $b)) {
            return false;
        }

        // "Salta" da una delle due parti = non proporre questa coppia
        return ($interests[$aId][$bId] ?? null) !== MemberMatchInterest::SKIP
            && ($interests[$bId][$aId] ?? null) !== MemberMatchInterest::SKIP;
    }

    /**
     * Piano del calcolo reciproco: solo coppie con un motivo professionale e sopra la soglia,
     * abbinando più persone possibile. Chi aspetta da più tempo ha la precedenza.
     *
     * @return array<string,array{0:int,1:int,2:array}>  chiave della coppia => [a, b, risultato]
     */
    private function planReciprocal(array $snapshots, array $openCount, array $lastProposed, array $excluded, array $interests, array $settings, ?int $onlyUserId = null, bool $respectFrequency = true): array
    {
        $available = array_filter($snapshots, fn (array $s) => ($openCount[$s['user_id']] ?? 0) < $this->maxOpen($s, $settings)
            && ((! $respectFrequency && ($s['user_id'] === $onlyUserId || $s['frequency'] === 'weekly'))
                || $this->dueByFrequency($s, $lastProposed[$s['user_id']] ?? null)));
        if ($onlyUserId !== null && ! isset($available[$onlyUserId])) {
            return [];
        }

        $results = [];
        $edges = [];
        $people = array_values($available);
        foreach ($people as $i => $first) {
            for ($j = $i + 1, $n = count($people); $j < $n; $j++) {
                [$a, $b] = [$first, $people[$j]];
                if ($onlyUserId !== null) {
                    if ($a['user_id'] !== $onlyUserId && $b['user_id'] !== $onlyUserId) {
                        continue;
                    }
                    if ($b['user_id'] === $onlyUserId) {
                        [$a, $b] = [$b, $a];
                    }
                }
                if (! $this->canMeet($a, $b, $excluded, $interests)) {
                    continue;
                }
                [$aId, $bId] = [$a['user_id'], $b['user_id']];
                $result = $this->scorer->reciprocal($a, $b);
                if (! $result['professional']) {
                    continue;
                }
                $result = $this->learning()->adjust($a, $b, $result);
                if (in_array(MemberMatchInterest::LIKE, [$interests[$aId][$bId] ?? null, $interests[$bId][$aId] ?? null], true)) {
                    $result['score'] = min(100, $result['score'] + 10);
                }
                if ($result['score'] < $settings['min_score']) {
                    continue;
                }
                $results[MemberMatch::pairKey($aId, $bId)] = [$aId, $bId, $result];
                // A parità di affinità, meglio chi è più affidabile e chi avvicina più persone nuove.
                $edges[$aId][$bId] = $edges[$bId][$aId] = $result['score']
                    + ($this->scorer->reliability($a) + $this->scorer->reliability($b)) / 100
                    + min($this->doors($aId, $bId), 50) / 500;
            }
        }

        if ($onlyUserId !== null) {
            if (empty($edges[$onlyUserId])) {
                return [];
            }
            arsort($edges[$onlyUserId]);
            $key = MemberMatch::pairKey($onlyUserId, (int) array_key_first($edges[$onlyUserId]));

            return [$key => $results[$key]];
        }

        // Prima chi non ha mai avuto un match o aspetta da più tempo, poi chi ne ha meno aperti.
        $order = array_keys($edges);
        $waiting = fn (int $id): array => [isset($lastProposed[$id]) ? $lastProposed[$id]->format('Ymd') : '0', $openCount[$id] ?? 0, count($edges[$id]), $id];
        usort($order, fn (int $x, int $y) => $waiting($x) <=> $waiting($y));

        // Un match a testa; altri giri solo per chi ne ha chiesti 2 o 3 a settimana.
        $plan = [];
        $given = [];
        for ($turn = 1; $turn <= max($settings['per_run'], self::MAX_PER_WEEK); $turn++) {
            $still = array_values(array_filter($order, fn (int $id) => ($given[$id] ?? 0) < $this->perRun($snapshots[$id], $settings)
                && ($openCount[$id] ?? 0) + ($given[$id] ?? 0) < $this->maxOpen($snapshots[$id], $settings)));
            $allowed = array_fill_keys($still, true);
            $left = [];
            foreach ($still as $id) {
                $left[$id] = array_intersect_key($edges[$id], $allowed);
            }
            $pairs = (new PairPlanner())->plan($still, $left);
            if ($pairs === []) {
                break;
            }
            foreach ($pairs as [$x, $y]) {
                $key = MemberMatch::pairKey($x, $y);
                $plan[$key] = $results[$key];
                $given[$x] = ($given[$x] ?? 0) + 1;
                $given[$y] = ($given[$y] ?? 0) + 1;
                unset($edges[$x][$y], $edges[$y][$x]);
            }
        }

        return $plan;
    }

    /**
     * Piano del calcolo reciproco per il confronto. Un suo errore non deve mai fermare
     * il giro vero: in quel caso si registra nel log e il confronto salta (null).
     *
     * @return array<string,array{0:int,1:int,2:array}>|null
     */
    private function comparisonPlan(array $snapshots, array $openCount, array $lastProposed, array $excluded, array $interests, array $settings): ?array
    {
        try {
            // Chi ha già una coppia di prova di questa settimana non ne riceve un'altra.
            MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::TRIAL)->where('created_at', '>=', now()->subDays(6))
                ->get(['user_a_id', 'user_b_id', 'created_at'])
                ->each(function ($s) use (&$lastProposed): void {
                    $lastProposed[$s->user_a_id] = $lastProposed[$s->user_b_id] = $s->created_at;
                });

            return $this->planReciprocal($snapshots, $openCount, $lastProposed, $excluded, $interests, $settings);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Salva le coppie scelte solo dal calcolo reciproco: le vedono solo gli admin,
     * in "Confronto calcoli". Nessun match e nessuna notifica.
     *
     * @param  array<string,array{0:int,1:int,2:array}>  $plan
     * @param  array<string,array{0:int,1:int}>  $current  coppie scelte dal calcolo attuale
     */
    private function saveComparison(array $plan, array $current): string
    {
        try {
            // Le prove della settimana prima non giudicate escono dall'elenco.
            MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::TRIAL)->where('created_at', '<', now()->subDays(6))
                ->update(['status' => MemberMatchSuggestion::TRIAL_OLD]);
            $judged = MemberMatchSuggestion::query()->whereIn('status', [MemberMatchSuggestion::TRIAL, MemberMatchSuggestion::TRIAL_GOOD, MemberMatchSuggestion::TRIAL_BAD])
                ->pluck('pair_key')->flip();

            foreach (array_diff_key($plan, $current) as $key => [$aId, $bId, $result]) {
                if (! $judged->has($key)) {
                    $this->createSuggestion($aId, $bId, $result, 'confronto')->update(['status' => MemberMatchSuggestion::TRIAL]);
                }
            }

            $people = fn (array $pairs) => count(array_unique(array_merge([], ...array_map(fn ($p) => [$p[0], $p[1]], array_values($pairs)))));

            return sprintf('Confronto: calcolo attuale %d persone abbinate, calcolo reciproco %d, coppie uguali %d',
                $people($current), $people($plan), count(array_intersect_key($plan, $current)));
        } catch (\Throwable $e) {
            report($e);

            return '';
        }
    }

    /**
     * Giudizi degli admin sui due calcoli. Le coppie scelte da entrambi contano per tutti e due.
     *
     * @return array{current:array{good:int,total:int}, reciprocal:array{good:int,total:int}, to_judge:int, last_run:?string}
     */
    public function comparisonStats(): array
    {
        $out = ['current' => ['good' => 0, 'total' => 0], 'reciprocal' => ['good' => 0, 'total' => 0]];
        $count = function (string $engine, bool $good) use (&$out): void {
            $out[$engine]['total']++;
            $out[$engine]['good'] += $good ? 1 : 0;
        };

        MemberMatchSuggestion::query()
            ->whereIn('status', [MemberMatchSuggestion::APPROVED, MemberMatchSuggestion::REJECTED, MemberMatchSuggestion::TRIAL_GOOD, MemberMatchSuggestion::TRIAL_BAD])
            ->get(['id', 'status', 'result'])
            ->each(function (MemberMatchSuggestion $s) use ($count): void {
                $good = in_array($s->status, [MemberMatchSuggestion::APPROVED, MemberMatchSuggestion::TRIAL_GOOD], true);
                if (in_array($s->status, [MemberMatchSuggestion::TRIAL_GOOD, MemberMatchSuggestion::TRIAL_BAD], true)) {
                    $count('reciprocal', $good);
                } elseif (isset($s->result['confronto'])) {
                    $count('current', $good);
                    if ($s->result['confronto']['selected'] ?? false) {
                        $count('reciprocal', $good);
                    }
                }
            });

        return $out + [
            'to_judge' => MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::TRIAL)->count(),
            'last_run' => MemberMatchRun::query()->where('notes', 'like', '%Confronto:%')->latest('id')->value('notes'),
        ];
    }

    /** Giudizio di un admin su una coppia di prova: non crea match e non avvisa nessuno. */
    public function judgeTrial(MemberMatchSuggestion $s, ?int $adminId, bool $good, ?string $reason = null, ?string $note = null): bool
    {
        return MemberMatchSuggestion::query()->whereKey($s->id)->where('status', MemberMatchSuggestion::TRIAL)->update([
            'status' => $good ? MemberMatchSuggestion::TRIAL_GOOD : MemberMatchSuggestion::TRIAL_BAD,
            'reject_reason' => $good ? null : $reason, 'admin_note' => $note ?: null,
            'reviewed_by' => $adminId, 'reviewed_at' => now(),
        ]) > 0;
    }

    /**
     * Crea le due righe della coppia e notifica entrambi.
     *
     * @param  array{score:int, breakdown:array, reasons_a:array, reasons_b:array}  $result
     * @return array{0:MemberMatch,1:MemberMatch}
     */
    public function createPair(int $aId, int $bId, array $result, string $source = 'auto', ?int $createdBy = null): array
    {
        $expires = now()->addDays($this->settings()['expire_days']);
        $pairKey = MemberMatch::pairKey($aId, $bId);

        [$forA, $forB] = DB::transaction(function () use ($aId, $bId, $result, $source, $createdBy, $expires, $pairKey) {
            $common = [
                'pair_key' => $pairKey, 'score' => $result['score'], 'breakdown' => $result['breakdown'],
                'source' => $source, 'status' => MemberMatch::STATUS_PROPOSED, 'created_by' => $createdBy,
                'expires_at' => $expires,
            ];

            $forA = MemberMatch::query()->updateOrCreate(
                ['user_id' => $aId, 'matched_user_id' => $bId],
                $common + ['reasons' => $result['reasons_a']]
            );
            $forB = MemberMatch::query()->updateOrCreate(
                ['user_id' => $bId, 'matched_user_id' => $aId],
                $common + ['reasons' => $result['reasons_b']]
            );

            return [$forA, $forB];
        });

        foreach ([$forA, $forB] as $match) {
            $this->notify($match, new KMatchProposedNotification($match));
            $match->forceFill(['notified_at' => now()])->save();
        }

        return [$forA, $forB];
    }

    public function needsApproval(): bool
    {
        return $this->settings()['admin_review'];
    }

    /** Coppia calcolata in attesa dell'ok di un admin: nessuna notifica ai membri. */
    public function createSuggestion(int $aId, int $bId, array $result, string $source = 'auto'): MemberMatchSuggestion
    {
        return MemberMatchSuggestion::query()->create([
            'user_a_id' => $aId, 'user_b_id' => $bId, 'pair_key' => MemberMatch::pairKey($aId, $bId),
            'score' => $result['score'], 'result' => $result, 'source' => $source,
            'status' => MemberMatchSuggestion::PENDING,
        ]);
    }

    /**
     * Perché una coppia calcolata non si può più inviare (vuoto = tutto a posto):
     * tra il calcolo e l'approvazione le persone possono aver cambiato idea.
     *
     * @return array<int,string> frasi per l'admin
     */
    public function suggestionProblems(MemberMatchSuggestion $s): array
    {
        $labels = [
            'no_profile' => 'non ha più un profilo', 'email' => 'non ha l\'email verificata', 'onboarding' => 'non ha completato il profilo',
            'inactive' => 'non è più attivo', 'hidden' => 'non è più visibile nella directory', 'disabled' => 'ha disattivato K-Meet',
            'paused' => 'ha messo K-Meet in pausa', 'subscription' => 'non ha un abbonamento attivo',
        ];
        $audience = Features::audienceUserIds('ai_matching');
        $problems = [];
        foreach ([$s->user_a_id, $s->user_b_id] as $id) {
            $user = User::query()->find($id);
            if (! $user) {
                $problems[] = 'Uno dei due account non esiste più.';
                continue;
            }
            if ($issues = $this->eligibilityIssues($user)) {
                $problems[] = $user->name . ' ' . ($labels[$issues[0]] ?? 'non è idoneo') . '.';
            } elseif ($audience !== null && ! in_array((int) $id, $audience, true)) {
                $problems[] = $user->name . ' non è tra le persone che possono usare K-Meet in questa fase.';
            }
        }
        if (MemberMatch::query()->where('pair_key', $s->pair_key)->exists()) {
            $problems[] = 'Queste due persone hanno già avuto un K-Meet.';
        }
        $skipped = MemberMatchInterest::query()->where('decision', MemberMatchInterest::SKIP)
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('user_id', $s->user_a_id)->where('target_user_id', $s->user_b_id))
                ->orWhere(fn ($w) => $w->where('user_id', $s->user_b_id)->where('target_user_id', $s->user_a_id)))
            ->exists();
        if ($skipped) {
            $problems[] = 'Una delle due persone ha già scelto di saltare l\'altra.';
        }

        return $problems;
    }

    /**
     * L'admin approva: nasce il match vero e i due membri ricevono la notifica.
     * Se nel frattempo la coppia non è più valida il suggerimento diventa "annullato"
     * (nessun invio; la coppia potrà essere riproposta) e si restituisce null.
     */
    public function approveSuggestion(MemberMatchSuggestion $s, ?int $adminId, ?string $note = null): ?MemberMatch
    {
        if ($s->status !== MemberMatchSuggestion::PENDING) {
            return null;
        }
        if ($problems = $this->suggestionProblems($s)) {
            // Solo se è ancora in attesa: un altro admin può averlo approvato nel frattempo.
            MemberMatchSuggestion::query()->whereKey($s->id)->where('status', MemberMatchSuggestion::PENDING)->update([
                'status' => MemberMatchSuggestion::CANCELLED, 'reviewed_by' => $adminId, 'reviewed_at' => now(),
                'admin_note' => implode(' ', $problems),
            ]);
            $s->refresh();

            return null;
        }

        // Prima si "prende" il suggerimento: due clic o due admin insieme inviano una volta sola.
        $taken = MemberMatchSuggestion::query()->whereKey($s->id)->where('status', MemberMatchSuggestion::PENDING)->update([
            'status' => MemberMatchSuggestion::APPROVED, 'reviewed_by' => $adminId, 'reviewed_at' => now(), 'admin_note' => $note ?: null,
        ]);
        if ($taken === 0) {
            $s->refresh();

            return null;
        }

        try {
            [$forA] = $this->createPair($s->user_a_id, $s->user_b_id, $this->withTeamNote($s->result ?? [], $note), 'auto', $adminId);
        } catch (\Throwable $e) {
            MemberMatchSuggestion::query()->whereKey($s->id)->update(['status' => MemberMatchSuggestion::PENDING, 'reviewed_by' => null, 'reviewed_at' => null]);

            throw $e;
        }
        $s->refresh()->update(['member_match_id' => $forA->id]);

        return $forA;
    }

    /**
     * L'admin scarta: la coppia non verrà più proposta. Con $alternative il
     * calcolo cerca subito un'altra persona per il primo membro (anche questa da approvare).
     */
    public function rejectSuggestion(MemberMatchSuggestion $s, ?int $adminId, string $reason, ?string $note = null, bool $alternative = false): int
    {
        if ($s->status !== MemberMatchSuggestion::PENDING) {
            return 0;
        }
        $s->update([
            'status' => MemberMatchSuggestion::REJECTED, 'reject_reason' => $reason,
            'admin_note' => $note ?: null, 'reviewed_by' => $adminId, 'reviewed_at' => now(),
        ]);

        return $alternative ? $this->run($s->user_a_id, respectFrequency: false)->pairs_created : 0;
    }

    /** Aggiunge in testa ai motivi una frase scritta dal team. */
    private function withTeamNote(array $result, ?string $note): array
    {
        $result += ['score' => 0, 'breakdown' => [], 'reasons_a' => [], 'reasons_b' => []];
        $note = trim((string) $note);
        if ($note !== '') {
            $r = ['key' => 'team_note', 'params' => ['note' => mb_substr($note, 0, 300)]];
            array_unshift($result['reasons_a'], $r);
            array_unshift($result['reasons_b'], $r);
        }

        return $result;
    }

    /** Match creato a mano dall'admin ("Presenta due persone"). */
    public function createConciergePair(User $a, User $b, ?int $adminId, ?string $note = null): array
    {
        $settings = $this->settings();
        $snaps = $this->snapshots($settings, [$a->id, $b->id], ignoreEligibility: true);
        $result = (isset($snaps[$a->id], $snaps[$b->id]))
            ? $this->scorer->score($snaps[$a->id], $snaps[$b->id])
            : ['score' => 0, 'breakdown' => [], 'reasons_a' => [], 'reasons_b' => []];

        $concierge = ['key' => 'concierge', 'params' => []];
        array_unshift($result['reasons_a'], $concierge);
        array_unshift($result['reasons_b'], $concierge);

        return $this->createPair($a->id, $b->id, $this->withTeamNote($result, $note), 'concierge', $adminId);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Ciclo di vita: promemoria, scadenze, 1:1 completati
    // ─────────────────────────────────────────────────────────────────────

    /** @return array{reminded:int, expired:int, completed:int, replaced:int, nudged:int, penalties:int} */
    public function maintenance(): array
    {
        $settings = $this->settings();
        $stats = ['reminded' => 0, 'expired' => 0, 'completed' => 0, 'replaced' => 0, 'nudged' => 0, 'penalties' => 0, 'value_asked' => 0];

        // 0. Valore generato: a 30, 60 e 90 giorni chiede "è nata una referenza?"
        if (Features::enabled('kmatch_value')) {
            $value = app(KMatchValue::class);
            MemberMatch::query()
                ->whereIn('status', MemberMatch::ENGAGED_STATUSES)
                ->where('value_asked_count', '<', 3)
                ->with('matchedUser')
                ->get()
                ->each(function (MemberMatch $m) use (&$stats, $value): void {
                    $step = (int) $m->value_asked_count + 1; // 1, 2, 3 → 30, 60, 90 giorni
                    if ($m->created_at->gt(now()->subDays(30 * $step))) {
                        return;
                    }
                    if ($value->hasReferral((int) $m->user_id, (int) $m->matched_user_id, $m->created_at)) {
                        $m->forceFill(['value_asked_count' => 3, 'value_asked_at' => now()])->save();

                        return;
                    }
                    $m->forceFill(['value_asked_count' => $step, 'value_asked_at' => now()])->save();
                    $this->notify($m, new KMatchReminderNotification($m, 'value'));
                    $stats['value_asked']++;
                });
        }

        // 1. 1:1 collegati e completati → match completato + richiesta feedback
        MemberMatch::query()
            ->where('status', MemberMatch::STATUS_BOOKED)
            ->whereNotNull('one_to_one_request_id')
            ->whereHas('oneToOneRequest', fn ($q) => $q->where('status', OneToOneStatus::Completed->value))
            ->get()
            ->each(function (MemberMatch $m) use (&$stats): void {
                $m->update(['status' => MemberMatch::STATUS_COMPLETED]);
                // Con i promemoria dopo il 1:1 attivi il feedback lo chiede la pagina del 1:1 (niente doppione)
                if ($m->feedback_at === null && ! Features::enabled('one_to_one_followup', true)) {
                    $this->notify($m, new KMatchReminderNotification($m, 'feedback'));
                }
                $stats['completed']++;
            });

        // 1b. Dopo 48 ore nessuno dei due ha scritto → "scrivigli tu" (una volta sola)
        MemberMatch::query()
            ->open()
            ->whereNull('contact_nudged_at')
            ->where('created_at', '<=', now()->subHours($settings['contact_nudge_hours']))
            ->with('matchedUser')
            ->get()
            ->each(function (MemberMatch $m) use (&$stats): void {
                $m->forceFill(['contact_nudged_at' => now()])->save();
                if ($this->hasWritten($m->user_id, $m->matched_user_id, $m->created_at)
                    || $this->hasWritten($m->matched_user_id, $m->user_id, $m->created_at)) {
                    return;
                }
                $this->notify($m, new KMatchReminderNotification($m, 'contact'));
                $stats['nudged']++;
            });

        // 1c. "Non mi ha risposto": passati 7 giorni senza risposta → penalità all'altra persona
        MemberMatch::query()
            ->where('status', MemberMatch::STATUS_NO_RESPONSE)
            ->whereNull('penalty_at')
            ->where('no_response_at', '<=', now()->subDays(MemberMatch::NO_RESPONSE_GRACE_DAYS))
            ->get()
            ->each(function (MemberMatch $m) use (&$stats): void {
                if ($this->hasResponded($m->matched_user_id, $m->user_id, $m->created_at)) {
                    // Ha risposto in tempo: nessuna penalità, il caso si chiude.
                    $twin = $m->twin();
                    $m->update(['status' => MemberMatch::STATUS_CONTACTED]);
                    if ($twin && $twin->isOpen()) {
                        $twin->update(['status' => MemberMatch::STATUS_CONTACTED]);
                    }

                    return;
                }
                $m->forceFill(['penalty_at' => now()])->save();
                $twin = $m->twin();
                if ($twin && ! in_array($twin->status, [MemberMatch::STATUS_COMPLETED, MemberMatch::STATUS_DECLINED], true)) {
                    $twin->update(['status' => MemberMatch::STATUS_EXPIRED]);
                }
                $stats['penalties']++;
            });

        // 2. Promemoria ai giorni configurati (default 7 e 14) se nessuna azione
        foreach ($settings['reminder_days'] as $i => $day) {
            MemberMatch::query()
                ->open()
                ->where('reminder_count', $i)
                ->where('created_at', '<=', now()->subDays($day))
                ->with('matchedUser')
                ->get()
                ->each(function (MemberMatch $m) use (&$stats): void {
                    $this->notify($m, new KMatchReminderNotification($m, 'reminder'));
                    $m->forceFill(['reminded_at' => now(), 'reminder_count' => $m->reminder_count + 1])->save();
                    $stats['reminded']++;
                });
        }

        // 3. Scadenza: aperti oltre expires_at → scaduti, e subito un sostituto
        $expiredUsers = [];
        MemberMatch::query()
            ->open()
            ->where('expires_at', '<=', now())
            ->get()
            ->each(function (MemberMatch $m) use (&$stats, &$expiredUsers): void {
                $m->update(['status' => MemberMatch::STATUS_EXPIRED]);
                $expiredUsers[$m->user_id] = true;
                $stats['expired']++;
            });

        foreach (array_keys($expiredUsers) as $userId) {
            $stats['replaced'] += $this->run($userId, respectFrequency: false)->pairs_created;
        }

        return $stats;
    }

    /** Azioni dell'utente sul match: aggiorna anche la riga gemella. */
    public function markSeen(MemberMatch $match): void
    {
        if ($match->status === MemberMatch::STATUS_PROPOSED) {
            $match->update(['status' => MemberMatch::STATUS_SEEN, 'seen_at' => now()]);
        }
    }

    public function markContacted(MemberMatch $match): void
    {
        foreach ([$match, $match->twin()] as $m) {
            if ($m && in_array($m->status, MemberMatch::OPEN_STATUSES, true)) {
                $m->update(['status' => MemberMatch::STATUS_CONTACTED, 'responded_at' => $m->responded_at ?? now()]);
            }
        }
    }

    public function linkOneToOne(MemberMatch $match, int $oneToOneRequestId): void
    {
        foreach ([$match, $match->twin()] as $m) {
            if ($m && ! in_array($m->status, [MemberMatch::STATUS_COMPLETED, MemberMatch::STATUS_DECLINED], true)) {
                $m->update([
                    'status' => MemberMatch::STATUS_BOOKED,
                    'one_to_one_request_id' => $oneToOneRequestId,
                    'responded_at' => $m->responded_at ?? now(),
                ]);
            }
        }
    }

    /** "Non fa per me": chiude il match per chi rifiuta e propone subito un altro. */
    public function decline(MemberMatch $match, string $reason): int
    {
        $match->update([
            'status' => MemberMatch::STATUS_DECLINED,
            'decline_reason' => $reason,
            'responded_at' => now(),
        ]);

        // L'altra persona non riceve notifiche di rifiuto: il suo match resta
        // aperto finché scade, ma non viene conteggiato come "contattato".
        return $this->run($match->user_id, respectFrequency: false)->pairs_created;
    }

    /** "Posticipa": sposta la scadenza di 1-4 settimane (in tutto), per entrambi. */
    public function postpone(MemberMatch $match, int $weeks): void
    {
        $weeks = max(1, min($weeks, $match->postponeWeeksLeft()));

        foreach ([$match, $match->twin()] as $m) {
            if ($m && $m->isOpen() && $m->expires_at) {
                $m->update([
                    'expires_at'      => $m->expires_at->copy()->addWeeks($weeks),
                    'postponed_weeks' => (int) $m->postponed_weeks + $weeks,
                ]);
            }
        }
    }

    /**
     * Ha senso mostrare "Non ti ha risposto?": io ho scritto o chiesto un 1:1,
     * l'altra persona no, e il match non è chiuso.
     */
    public function canReportNoResponse(MemberMatch $match): bool
    {
        if (in_array($match->status, [MemberMatch::STATUS_COMPLETED, MemberMatch::STATUS_DECLINED, MemberMatch::STATUS_NO_RESPONSE], true)
            || $match->feedback_at !== null) {
            return false;
        }
        if ($match->status === MemberMatch::STATUS_BOOKED && ! in_array($match->oneToOneState(), ['pending', 'cancelled'], true)) {
            return false;
        }

        return $this->hasWritten($match->user_id, $match->matched_user_id, $match->created_at)
            && ! $this->hasResponded($match->matched_user_id, $match->user_id, $match->created_at);
    }

    /**
     * "Non mi ha risposto": chiude il match per chi segnala, propone subito un sostituto
     * e avvisa l'altra persona, che ha 7 giorni per rispondere prima della penalità.
     */
    public function reportNoResponse(MemberMatch $match): int
    {
        $match->update([
            'status'         => MemberMatch::STATUS_NO_RESPONSE,
            'no_response_at' => now(),
            'responded_at'   => $match->responded_at ?? now(),
        ]);

        $twin = $match->twin();
        if ($twin) {
            $this->notify($twin, new KMatchReminderNotification($twin, 'no_response'));
        }

        return $this->run($match->user_id, respectFrequency: false)->pairs_created;
    }

    /** $from ha scritto un messaggio o chiesto un 1:1 a $to dopo $since. */
    public function hasWritten(int $from, int $to, $since): bool
    {
        $since ??= now()->subYears(10);

        return $this->sentMessage($from, $to, $since)
            || DB::table('one_to_one_requests')
                ->where('requester_id', $from)->where('recipient_id', $to)
                ->where('created_at', '>=', $since)->exists();
    }

    /** $from ha risposto a $to: messaggio, 1:1 chiesto, oppure 1:1 di $to accettato/rifiutato. */
    public function hasResponded(int $from, int $to, $since): bool
    {
        $since ??= now()->subYears(10);

        if ($this->hasWritten($from, $to, $since)) {
            return true;
        }

        return DB::table('one_to_one_requests')
            ->where('requester_id', $to)->where('recipient_id', $from)
            ->where('created_at', '>=', $since)
            ->whereIn('status', [
                OneToOneStatus::Accepted->value, OneToOneStatus::Rescheduled->value,
                OneToOneStatus::Completed->value, OneToOneStatus::Declined->value,
            ])->exists();
    }

    private function sentMessage(int $from, int $to, $since): bool
    {
        if (! Schema::hasTable('messages') || ! Schema::hasTable('conversation_participants')) {
            return false;
        }

        return DB::table('messages')
            ->where('user_id', $from)
            ->where('created_at', '>=', $since)
            ->whereIn('conversation_id', DB::table('conversation_participants')->where('user_id', $to)->select('conversation_id'))
            ->exists();
    }

    /** @param array{rating:int, opportunity:?bool, note:?string, another:bool} $data */
    public function saveFeedback(MemberMatch $match, array $data): int
    {
        $match->update([
            'feedback_rating'      => $data['rating'],
            'feedback_opportunity' => $data['opportunity'],
            'feedback_note'        => $data['note'],
            'feedback_at'          => now(),
        ]);

        return $data['another'] ? $this->run($match->user_id, respectFrequency: false)->pairs_created : 0;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Dati
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Perché un utente non entra in K-Meet: stesse condizioni di snapshots().
     * Restituisce le chiavi delle condizioni non soddisfatte (vuoto = idoneo).
     *
     * @return array<int,string>
     */
    public function eligibilityIssues(User $user): array
    {
        $p = $user->memberProfile;
        if (! $p) {
            return ['no_profile'];
        }

        $issues = [];
        if (! $user->email_verified_at) {
            $issues[] = 'email';
        }
        if (! $p->onboarding_completed) {
            $issues[] = 'onboarding';
        }
        $status = $p->status instanceof \BackedEnum ? $p->status->value : $p->status;
        if (! $p->is_active || ($status !== null && $status !== MemberProfileStatus::Active->value)) {
            $issues[] = 'inactive';
        }
        if (! $p->is_visible_in_directory) {
            $issues[] = 'hidden';
        }
        if (! $p->match_enabled) {
            $issues[] = 'disabled';
        }
        if ($p->match_paused_until && Carbon::parse($p->match_paused_until)->toDateString() >= now()->toDateString()) {
            $issues[] = 'paused';
        }
        if ($this->settings()['require_subscription']) {
            $hasSub = $user->subscriptions()
                ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value])
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->exists();
            if (! $hasSub) {
                $issues[] = 'subscription';
            }
        }

        return $issues;
    }

    /**
     * Snapshot dei profili idonei, indicizzati per user_id.
     *
     * @param  array<int>|null  $onlyUserIds
     * @return array<int,array<string,mixed>>
     */
    public function snapshots(array $settings, ?array $onlyUserIds = null, bool $ignoreEligibility = false): array
    {
        $introOn = Features::isOn(KMatchScorer::INTRO_FLAG);
        $query = MemberProfile::query()
            ->with([
                'user:id,name,email_verified_at,last_seen_at',
                'professions:id,name',
                'professionsOfInterest:id,name',
                'companyInterestTypes:id,name',
                ...($introOn ? ['introProfessions:id,name', 'introClientTypes:id,name'] : []),
                'categories:id,name',
                'sector:id,name',
                'city:id,name,province_id,region_id',
                'city.province:id,name',
                'city.region:id,name,slug',
                'region:id,name,slug',
            ]);

        if ($onlyUserIds !== null) {
            $query->whereIn('user_id', $onlyUserIds);
        }

        if (! $ignoreEligibility) {
            if (($audience = Features::audienceUserIds('ai_matching')) !== null) {
                $query->whereIn('user_id', $audience);
            }
            // Chi non ha K-Meet nel suo abbonamento non riceve e non compare negli abbinamenti
            if ($excluded = \App\Support\PlanAbilities::blockedUserIds('kmatch')) {
                $query->whereNotIn('user_id', $excluded);
            }
            $query->where('is_active', true)
                ->where('is_visible_in_directory', true)
                ->where('onboarding_completed', true)
                ->where('match_enabled', true)
                ->where(fn ($q) => $q->whereNull('match_paused_until')->orWhereDate('match_paused_until', '<', now()->toDateString()))
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', MemberProfileStatus::Active->value))
                ->whereHas('user', fn ($q) => $q->whereNotNull('email_verified_at'));

            if ($settings['require_subscription']) {
                $query->whereHas('user.subscriptions', fn ($q) => $q
                    ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value])
                    ->where(fn ($q2) => $q2->whereNull('ends_at')->orWhere('ends_at', '>=', now())));
            }
        }

        $profiles = $query->get();
        $userIds = $profiles->pluck('user_id')->all();

        $chapters = DB::table('chapter_members')
            ->whereIn('user_id', $userIds)
            ->where('status', 'active')
            ->get(['user_id', 'chapter_id'])
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->pluck('chapter_id')->map(fn ($v) => (int) $v)->all());

        $completed = DB::table('one_to_one_requests')
            ->where('status', OneToOneStatus::Completed->value)
            ->where(fn ($q) => $q->whereIn('requester_id', $userIds)->orWhereIn('recipient_id', $userIds))
            ->get(['requester_id', 'recipient_id'])
            ->flatMap(fn ($r) => [(int) $r->requester_id, (int) $r->recipient_id])
            ->countBy()
            ->all();

        $ratings = ! Schema::hasTable('one_to_one_references') ? [] : DB::table('one_to_one_references')
            ->whereIn('recipient_id', $userIds)
            ->whereNotNull('rating')
            ->groupBy('recipient_id')
            ->selectRaw('recipient_id, AVG(rating) as avg_rating')
            ->pluck('avg_rating', 'recipient_id')
            ->all();

        // "Non ha risposto" confermati negli ultimi mesi: tolgono affidabilità.
        $penalties = MemberMatch::query()
            ->whereIn('matched_user_id', $userIds)
            ->whereNotNull('penalty_at')
            ->where('penalty_at', '>=', now()->subDays($settings['penalty_days'] ?? 180))
            ->selectRaw('matched_user_id, COUNT(*) as c')->groupBy('matched_user_id')
            ->pluck('c', 'matched_user_id')->map(fn ($v) => (int) $v)->all();

        // Chi seleziona (quasi) tutte le professioni non ne cerca una in particolare: senza
        // questo prenderebbe i punti "professione cercata" con chiunque.
        $activeProfessions = Profession::query()->active()->pluck('id')->map(fn ($v) => (int) $v)->all();
        $openThreshold = Profession::openToAllThreshold(count($activeProfessions));

        $goalOn = Features::enabled('kmatch_weekly_goal');
        $out = [];
        foreach ($profiles as $p) {
            $uid = (int) $p->user_id;
            $interestIds = $p->professionsOfInterest->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($openThreshold !== null && count(array_intersect($interestIds, $activeProfessions)) >= $openThreshold) {
                $interestIds = [];
            }
            $filled = array_filter([
                $p->avatar, $p->bio ?: $p->short_bio, $p->services, $p->city_id,
                $p->professions->isNotEmpty() ? 1 : null, $p->professionsOfInterest->isNotEmpty() ? 1 : null,
            ]);

            $out[$uid] = [
                'user_id'              => $uid,
                'main_profession_id'   => $p->profession_id ? (int) $p->profession_id : null,
                'profession_ids'       => $p->professions->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'profession_names'     => $p->professions->pluck('name', 'id')->all(),
                'interest_ids'         => $interestIds,
                'interest_names'       => $interestIds ? $p->professionsOfInterest->pluck('name', 'id')->all() : [],
                'client_type_ids'      => $p->companyInterestTypes->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'client_type_names'    => $p->companyInterestTypes->pluck('name', 'id')->all(),
                'intro_profession_names' => $introOn ? $p->introProfessions->pluck('name', 'id')->all() : [],
                'intro_client_names'   => $introOn ? $p->introClientTypes->pluck('name', 'id')->all() : [],
                'category_ids'         => $p->categories->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'category_names'       => $p->categories->pluck('name', 'id')->all(),
                'sector_id'            => $p->sector_id ? (int) $p->sector_id : null,
                'sector_name'          => $p->sector?->name,
                'city_id'              => $p->city_id ? (int) $p->city_id : null,
                'city_name'            => $p->city?->name,
                // Provincia e regione prese dal comune quando c'è (più affidabile del campo regione del profilo).
                'province_id'          => $p->city?->province_id ? (int) $p->city->province_id : null,
                'province_name'        => $p->city?->province?->name,
                'region_id'            => ($rid = $p->city?->region_id ?: $p->region_id) ? (int) $rid : null,
                'region_name'          => $p->city?->region_id ? $p->city->region?->name : $p->region?->name,
                'area'                 => \App\Services\KMatch\KMatchScorer::areaOf($p->city?->region_id ? $p->city->region?->slug : $p->region?->slug),
                'chapter_ids'          => $chapters[$uid] ?? array_filter([(int) $p->active_chapter_id]),
                'scope'                => $p->match_scope ?: 'italy',
                'frequency'            => $p->match_frequency ?: 'weekly',
                'per_week'             => max(1, (int) ($p->match_per_week ?: 1)),
                'tables'               => $p->match_tables === null ? true : (bool) $p->match_tables,
                'goal_text'            => $goalOn && $p->match_goal_set_at && $p->match_goal_set_at->gte(now()->subDays(self::GOAL_DAYS)) ? (string) $p->match_goal : '',
                'goal_profession_id'   => $goalOn && $p->match_goal_set_at && $p->match_goal_set_at->gte(now()->subDays(self::GOAL_DAYS)) && $p->match_goal_profession_id ? (int) $p->match_goal_profession_id : null,
                'goals'                => (string) $p->networking_goals,
                'offer'                => trim(implode(' ', [(string) $p->services, (string) $p->skills, (string) $p->short_bio, (string) $p->company_name])),
                'offer_empty'          => trim(strip_tags($p->services . $p->skills)) === '',
                'bio'                  => (string) $p->bio,
                'completeness'         => count($filled) / 6,
                'active_recently'      => $p->user?->last_seen_at !== null && $p->user->last_seen_at->gte(now()->subDays(30)),
                'completed_one_to_ones'=> $completed[$uid] ?? 0,
                'avg_rating'           => isset($ratings[$uid]) ? (float) $ratings[$uid] : null,
                'no_response_penalties'=> $penalties[$uid] ?? 0,
            ];
        }

        return $out;
    }

    /** @return array<int,int> user_id => match aperti */
    private function openCounts(): array
    {
        $counts = MemberMatch::query()->open()
            ->selectRaw('user_id, COUNT(*) as c')->groupBy('user_id')
            ->pluck('c', 'user_id')->map(fn ($v) => (int) $v)->all();

        // I suggerimenti in attesa di approvazione contano come match aperti.
        MemberMatchSuggestion::query()->pending()->get(['user_a_id', 'user_b_id'])
            ->each(function ($s) use (&$counts): void {
                $counts[$s->user_a_id] = ($counts[$s->user_a_id] ?? 0) + 1;
                $counts[$s->user_b_id] = ($counts[$s->user_b_id] ?? 0) + 1;
            });

        return $counts;
    }

    /** @return array<int,Carbon> */
    private function lastProposedAt(): array
    {
        $last = MemberMatch::query()
            ->selectRaw('user_id, MAX(created_at) as last_at')->groupBy('user_id')
            ->pluck('last_at', 'user_id')->map(fn ($v) => Carbon::parse($v))->all();

        // Anche un suggerimento in attesa vale come "proposto" per la frequenza.
        MemberMatchSuggestion::query()->pending()->get(['user_a_id', 'user_b_id', 'created_at'])
            ->each(function ($s) use (&$last): void {
                foreach ([$s->user_a_id, $s->user_b_id] as $id) {
                    if (! isset($last[$id]) || $s->created_at->gt($last[$id])) {
                        $last[$id] = $s->created_at;
                    }
                }
            });

        return $last;
    }

    /**
     * Sceglie il candidato secondo il criterio; se "variety" non trova nessuno
     * di diverso, ripiega sulla massima affinità.
     *
     * @param  array<int,array{b:array,result:array,doors?:int}>  $candidates
     * @param  array{count:int,categories:array,professions:array}  $history
     * @return array{0:array{b:array,result:array},1:string}
     */
    public function pick(array $candidates, string $criterion, array $history): array
    {
        // A parità di affinità viene prima chi avvicina più persone nuove
        $byScore = fn ($x, $y) => [$y['result']['score'], $y['doors'] ?? 0] <=> [$x['result']['score'], $x['doors'] ?? 0];

        if ($criterion === 'variety') {
            $different = array_values(array_filter($candidates, fn ($c) => ! array_intersect($c['b']['category_ids'], $history['categories'])
                && ! in_array($c['b']['main_profession_id'], array_filter($history['professions']), true)));
            if ($different !== []) {
                usort($different, $byScore);

                return [$different[0], 'variety'];
            }
            $criterion = 'top';
        }

        if ($criterion === 'active') {
            usort($candidates, fn ($x, $y) => [(int) $y['b']['active_recently'], $this->scorer->reliability($y['b']), $y['result']['score'], $y['doors'] ?? 0]
                <=> [(int) $x['b']['active_recently'], $this->scorer->reliability($x['b']), $x['result']['score'], $x['doors'] ?? 0]);

            return [$candidates[0], 'active'];
        }

        usort($candidates, $byScore);

        return [$candidates[0], 'top'];
    }

    /**
     * Obiettivo della settimana di $a: +15 se $b ha la professione cercata,
     * +10 se le parole dell'obiettivo compaiono in quello che $b offre.
     */
    public function applyGoal(array $a, array $b, array $result): array
    {
        if (isset($result['sides'])) {
            return $result; // il calcolo reciproco conta già l'obiettivo della settimana
        }

        $goal = trim((string) ($a['goal_text'] ?? ''));
        $bonus = 0;

        if (! empty($a['goal_profession_id']) && in_array($a['goal_profession_id'], $b['profession_ids'] ?? [], true)) {
            $bonus = 15;
        } elseif ($goal !== '') {
            $bonus = $this->scorer->goalMatches($goal, $b) ? 10 : 0;
        }

        if ($bonus > 0) {
            $result['score'] = min(100, $result['score'] + $bonus);
            $result['breakdown']['goal'] = $bonus;
            array_unshift($result['reasons_a'], ['key' => 'weekly_goal', 'params' => ['goal' => $goal !== '' ? $goal : ($b['profession_names'][$a['goal_profession_id']] ?? '')]]);
            $result['reasons_a'] = array_slice($result['reasons_a'], 0, 4);
        }

        return $result;
    }

    /** Match a settimana: il massimo tra l'impostazione admin e la scelta dell'utente. */
    private function perRun(array $snap, array $settings): int
    {
        return max($settings['per_run'], min(self::MAX_PER_WEEK, (int) ($snap['per_week'] ?? 1)));
    }

    private function maxOpen(array $snap, array $settings): int
    {
        return max($settings['max_open'], $this->perRun($snap, $settings) + 2);
    }

    /**
     * Per ogni utente: quanti match ha ricevuto e categorie/professione degli ultimi 2.
     *
     * @param  array<int>  $userIds
     * @return array<int,array{count:int,categories:array,professions:array}>
     */
    private function recentHistory(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = MemberMatch::query()
            ->whereIn('user_id', $userIds)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get(['user_id', 'matched_user_id']);

        $lastTwo = [];
        $out = [];
        foreach ($rows->groupBy('user_id') as $uid => $list) {
            $out[$uid] = ['count' => $list->count(), 'categories' => [], 'professions' => []];
            $lastTwo[$uid] = $list->take(2)->pluck('matched_user_id')->map(fn ($v) => (int) $v)->all();
        }

        $ids = array_unique(array_merge([], ...array_values($lastTwo)));
        $profiles = $ids === [] ? collect() : MemberProfile::query()
            ->with('categories:id')->whereIn('user_id', $ids)->get(['id', 'user_id', 'profession_id'])->keyBy('user_id');

        foreach ($lastTwo as $uid => $matchedIds) {
            foreach ($matchedIds as $mid) {
                if (! $profile = $profiles->get($mid)) {
                    continue;
                }
                array_push($out[$uid]['categories'], ...$profile->categories->pluck('id')->map(fn ($v) => (int) $v)->all());
                $out[$uid]['professions'][] = $profile->profession_id ? (int) $profile->profession_id : null;
            }
        }

        return $out;
    }

    /**
     * "Incontrare Carla ti avvicina a 9 persone nuove": da mostrare nei match ancora aperti.
     *
     * @param  array<int,int>  $otherIds
     * @return array<int,int> persona => quante persone nuove
     */
    public function doorsFor(int $viewerId, array $otherIds): array
    {
        if (! Features::enabled(MemberNetwork::DOORS_FLAG)) {
            return [];
        }
        $out = [];
        foreach ($otherIds as $id) {
            $out[(int) $id] = $this->network()->opens($viewerId, (int) $id);
        }

        return array_filter($out);
    }

    /**
     * Conoscenze in comune: persone con cui entrambi avete fatto (o fissato) un 1:1.
     * Con "La tua rete" accesa contano anche referenze, inviti e "Ci conosciamo già".
     *
     * @return \Illuminate\Support\Collection<int,User>
     */
    public function mutualConnections(int $a, int $b, int $limit = 6): Collection
    {
        $partners = function (int $uid): array {
            return DB::table('one_to_one_requests')
                ->whereIn('status', [OneToOneStatus::Accepted->value, OneToOneStatus::Completed->value])
                ->where(fn ($q) => $q->where('requester_id', $uid)->orWhere('recipient_id', $uid))
                ->get(['requester_id', 'recipient_id'])
                ->map(fn ($r) => (int) ($r->requester_id == $uid ? $r->recipient_id : $r->requester_id))
                ->unique()->values()->all();
        };

        $common = array_diff(array_intersect($partners($a), $partners($b)), [$a, $b]);
        if (MemberNetwork::findsMutual()) {
            $common = array_unique([...$common, ...$this->network()->mutual($a, $b)]);
        }
        if (MemberNetwork::bridgeChoiceOn()) {
            $common = array_filter($common, $this->network()->isBridge(...));
        }
        if ($common === []) {
            return collect();
        }

        return User::query()->whereIn('id', $common)->with('memberProfile')->orderBy('name')->limit($limit)->get();
    }

    // ─────────────────────────────────────────────────────────────────────
    //  "Mi interessa / Salta": match a richiesta con doppio consenso
    // ─────────────────────────────────────────────────────────────────────

    /** @return array<int,array<int,string>> user_id => [target_id => like|skip] */
    private function interestMap(): array
    {
        if (! Schema::hasTable('member_match_interests')) {
            return [];
        }
        $map = [];
        foreach (MemberMatchInterest::query()->get(['user_id', 'target_user_id', 'decision']) as $i) {
            $map[(int) $i->user_id][(int) $i->target_user_id] = $i->decision;
        }

        return $map;
    }

    /**
     * Profili da proporre in "Scopri": compatibili, non ancora valutati né abbinati.
     * Prima chi ha già detto "Mi interessa" a te, poi per affinità.
     *
     * @return array<int,array{user_id:int, score:int, reasons:array, likes_you:bool}>|null  null = utente non idoneo
     */
    public function discover(int $viewerId, int $limit = 6): ?array
    {
        $settings = $this->settings();
        $snapshots = $this->snapshots($settings);
        if (! isset($snapshots[$viewerId])) {
            return null;
        }

        $a = $snapshots[$viewerId];
        $excluded = $this->excludedPairs($settings);
        $interests = $this->interestMap();
        $minScore = max(30, $settings['min_score'] - 10);
        $out = [];

        foreach ($snapshots as $bId => $b) {
            if ($bId === $viewerId || isset($excluded[MemberMatch::pairKey($viewerId, $bId)])
                || isset($interests[$viewerId][$bId])
                || ($interests[$bId][$viewerId] ?? null) === MemberMatchInterest::SKIP) {
                continue;
            }
            if (! $this->compatibleScope($a, $b) || ! $this->compatibleScope($b, $a)) {
                continue;
            }
            if (($a['main_profession_id'] && $a['main_profession_id'] === $b['main_profession_id']) || $this->learning()->blocks($a, $b)) {
                continue;
            }
            $result = $this->learning()->adjust($a, $b, $this->applyGoal($a, $b, $this->scorer->score($a, $b)));
            if ($result['score'] < $minScore) {
                continue;
            }
            $out[] = [
                'user_id'   => $bId,
                'score'     => $result['score'],
                'reasons'   => $result['reasons_a'],
                'likes_you' => ($interests[$bId][$viewerId] ?? null) === MemberMatchInterest::LIKE,
            ];
        }

        usort($out, fn ($x, $y) => [(int) $y['likes_you'], $y['score']] <=> [(int) $x['likes_you'], $x['score']]);

        return array_slice($out, 0, $limit);
    }

    /**
     * Salva la scelta. Se è "Mi interessa" e l'altra persona aveva già scelto te,
     * nasce subito il match (per entrambi, con notifica). Restituisce il match di $viewerId.
     */
    public function decide(int $viewerId, int $targetId, string $decision): ?MemberMatch
    {
        MemberMatchInterest::query()->updateOrCreate(
            ['user_id' => $viewerId, 'target_user_id' => $targetId],
            ['decision' => $decision]
        );

        if ($decision !== MemberMatchInterest::LIKE) {
            return null;
        }

        $mutual = MemberMatchInterest::query()
            ->where('user_id', $targetId)->where('target_user_id', $viewerId)
            ->where('decision', MemberMatchInterest::LIKE)->exists();
        if (! $mutual || MemberMatch::query()->where('pair_key', MemberMatch::pairKey($viewerId, $targetId))->exists()) {
            return null;
        }

        return $this->createReasonedPair($viewerId, $targetId, 'mutual', ['key' => 'mutual', 'params' => []]);
    }

    /**
     * Crea una coppia calcolando punteggio e motivi, con un motivo speciale in testa
     * (match reciproco, presentazione di un contatto).
     */
    public function createReasonedPair(int $aId, int $bId, string $source, array $leadReason): MemberMatch
    {
        $snaps = $this->snapshots($this->settings(), [$aId, $bId], ignoreEligibility: true);
        $result = isset($snaps[$aId], $snaps[$bId])
            ? $this->scorer->score($snaps[$aId], $snaps[$bId])
            : ['score' => 0, 'breakdown' => [], 'reasons_a' => [], 'reasons_b' => []];
        array_unshift($result['reasons_a'], $leadReason);
        array_unshift($result['reasons_b'], $leadReason);

        return $this->createPair($aId, $bId, $result, $source)[0];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Presentazione calda tramite un contatto in comune
    // ─────────────────────────────────────────────────────────────────────

    /** Si può chiedere: esiste un contatto in comune, non siete già abbinati, nessuna richiesta in corso. */
    public function canRequestIntroduction(int $requesterId, int $targetId): bool
    {
        if ($requesterId === $targetId
            || MemberMatch::query()->where('pair_key', MemberMatch::pairKey($requesterId, $targetId))->exists()
            || MemberIntroduction::query()->where('requester_id', $requesterId)->where('target_id', $targetId)
                ->where('status', MemberIntroduction::PENDING)->exists()) {
            return false;
        }

        return true;
    }

    /** @return array<int,int> persone che $other può presentare a $viewer e che si possono ancora chiedere */
    public function reachableThrough(int $viewer, int $other): array
    {
        return array_values(array_filter($this->network()->through($viewer, $other), fn (int $id) => $this->canRequestIntroduction($viewer, $id)));
    }

    public function requestIntroduction(int $requesterId, int $targetId, int $introducerId, ?string $message): MemberIntroduction
    {
        $intro = MemberIntroduction::query()->create([
            'requester_id'  => $requesterId,
            'target_id'     => $targetId,
            'introducer_id' => $introducerId,
            'message'       => $message,
            'status'        => MemberIntroduction::PENDING,
        ]);

        $this->notifyUser($introducerId, new KMatchIntroductionNotification($intro, 'request'));

        return $intro;
    }

    /** L'intermediario accetta: nasce il match tra le due persone, con la sua nota. */
    public function acceptIntroduction(MemberIntroduction $intro, ?string $note): ?MemberMatch
    {
        $intro->update(['status' => MemberIntroduction::ACCEPTED, 'introducer_note' => $note, 'responded_at' => now()]);

        if (MemberMatch::query()->where('pair_key', MemberMatch::pairKey($intro->requester_id, $intro->target_id))->exists()) {
            return null;
        }

        $introducer = User::find($intro->introducer_id);
        $reason = $note
            ? ['key' => 'intro_note', 'params' => ['introducer' => $introducer?->name, 'note' => $note]]
            : ['key' => 'intro', 'params' => ['introducer' => $introducer?->name]];

        return $this->createReasonedPair($intro->requester_id, $intro->target_id, 'intro', $reason);
    }

    /**
     * Affinità di una persona con altre, senza proporre nulla.
     *
     * @param  array<int,int>  $otherIds
     * @return array<int,int> persona => punteggio
     */
    public function affinityWith(int $personId, array $otherIds): array
    {
        $snaps = $this->snapshots($this->settings(), [$personId, ...$otherIds], ignoreEligibility: true);
        $person = $snaps[$personId] ?? null;
        unset($snaps[$personId]);

        return $person ? array_map(fn (array $other) => (int) $this->scorer->score($person, $other)['score'], $snaps) : [];
    }

    /**
     * Chi ha ricevuto un match negli ultimi giorni e da quale lunedì il calcolo può
     * proporgliene un altro. Restano fuori le persone in pausa e quelle con troppi match
     * aperti o con uno in attesa di approvazione: per loro la data non sarebbe vera.
     *
     * @return array<int,Carbon>
     */
    public function nextDates(): array
    {
        $recent = MemberMatch::query()->selectRaw('user_id, MAX(created_at) as last_at')->groupBy('user_id')->get()
            ->mapWithKeys(fn ($row) => [(int) $row->user_id => Carbon::parse($row->last_at)])
            // Non lo stesso giorno del match, e nemmeno quando ormai è passato
            ->filter(fn (Carbon $at) => $at->between(now()->subDays(4), now()->subHours(18)));
        if ($recent->isEmpty()) {
            return [];
        }

        $settings = $this->settings();
        $open = $this->openCounts();
        $waiting = MemberMatchSuggestion::query()->pending()->get(['user_a_id', 'user_b_id'])
            ->flatMap(fn ($s) => [(int) $s->user_a_id, (int) $s->user_b_id])->flip()->all();
        $out = [];
        foreach ($this->snapshots($settings, $recent->keys()->all()) as $id => $snap) {
            if (isset($waiting[$id]) || ($open[$id] ?? 0) >= $this->maxOpen($snap, $settings)) {
                continue;
            }
            // Il calcolo gira il lunedì alle 8:00
            $monday = now()->next(\Carbon\CarbonInterface::MONDAY)->setTime(8, 0);
            while ($recent[$id]->gt($monday->copy()->subDays(self::FREQUENCY_DAYS[$snap['frequency']] ?? 6))) {
                $monday = $monday->copy()->addWeek();
            }
            $out[$id] = $monday;
        }

        return $out;
    }

    public function declineIntroduction(MemberIntroduction $intro): void
    {
        $intro->update(['status' => MemberIntroduction::DECLINED, 'responded_at' => now()]);
        $this->notifyUser($intro->requester_id, new KMatchIntroductionNotification($intro, 'declined'));
    }

    public function notifyUser(int $userId, $notification): void
    {
        try {
            $user = User::find($userId);
            if ($user) {
                if ($user->locale) {
                    $notification->locale($user->locale);
                }
                $user->notify($notification);
            }
        } catch (\Throwable $e) {
            Log::warning('K-Meet: notifica non inviata', ['user' => $userId, 'error' => $e->getMessage()]);
        }
    }

    /** Coppie da non riproporre: già abbinate o con un 1:1 recente. */
    private function excludedPairs(array $settings): array
    {
        $excluded = [];
        MemberMatch::query()->distinct()->pluck('pair_key')->each(function ($k) use (&$excluded): void {
            $excluded[$k] = true;
        });

        // Coppie già suggerite (in attesa) o scartate dal team: non riproporle.
        MemberMatchSuggestion::query()->whereIn('status', [MemberMatchSuggestion::PENDING, MemberMatchSuggestion::REJECTED, MemberMatchSuggestion::TRIAL_BAD])
            ->distinct()->pluck('pair_key')->each(function ($k) use (&$excluded): void {
                $excluded[$k] = true;
            });

        DB::table('one_to_one_requests')
            ->where('created_at', '>=', now()->subDays($settings['exclude_recent_days']))
            ->get(['requester_id', 'recipient_id'])
            ->each(function ($r) use (&$excluded): void {
                $excluded[MemberMatch::pairKey((int) $r->requester_id, (int) $r->recipient_id)] = true;
            });

        return $excluded;
    }

    private function dueByFrequency(array $snap, ?Carbon $last): bool
    {
        if ($last === null) {
            return true;
        }
        $days = self::FREQUENCY_DAYS[$snap['frequency']] ?? 6;

        return $last->lte(now()->subDays($days));
    }

    /** $b rientra nella zona in cui $a vuole ricevere match? */
    public function compatibleScope(array $a, array $b): bool
    {
        return match ($a['scope']) {
            'planet' => (bool) array_intersect($a['chapter_ids'], $b['chapter_ids']),
            'region' => $a['region_id'] !== null && $a['region_id'] === $b['region_id'],
            default  => true,
        };
    }

    private function notify(MemberMatch $match, $notification): void
    {
        try {
            $user = $match->user ?? User::find($match->user_id);
            if ($user && Features::allows('ai_matching', $user)) {
                if ($user->locale) {
                    $notification->locale($user->locale);
                }
                $user->notify($notification);
            }
        } catch (\Throwable $e) {
            Log::warning('K-Meet: notifica non inviata', ['match' => $match->id, 'error' => $e->getMessage()]);
        }
    }
}
