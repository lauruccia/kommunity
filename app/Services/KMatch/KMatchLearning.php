<?php

namespace App\Services\KMatch;

use App\Models\FeatureFlag;
use App\Models\MemberMatch;
use App\Models\MemberMatchSuggestion;
use App\Models\MemberProfile;
use App\Models\OneToOneReference;
use App\Models\Profession;
use App\Services\Features;

/**
 * Cosa K-Match impara da voti, rifiuti e scarti (flag ai_matching, impara_dai_voti = 1).
 * Solo regole, sugli ultimi 12 mesi:
 *
 * Per la singola persona
 * - "È un concorrente": quella professione non le viene più proposta;
 * - "Non è rilevante" o voto fino a 3: −8 a quella professione (−4 a quelle dello stesso ambito);
 * - voto 4 o 5: +5 (+2 a quelle dello stesso ambito).
 *
 * Per tutti
 * - il team scarta una coppia perché "Sono concorrenti", oppure 3 persone diverse lo dicono:
 *   le due professioni non si abbinano più (gli admin possono riammetterle);
 * - 3 persone diverse d'accordo su due professioni (in bene o in male): ±5.
 *
 * L'effetto totale su una coppia resta tra −20 e +10.
 */
class KMatchLearning
{
    public const SETTING = 'impara_dai_voti';
    /** Coppie di professioni riammesse dagli admin: "12-30,4-9" */
    public const READMITTED = 'abbinamenti_riammessi';

    private const DAYS = 365;
    private const LIKE = 5;
    private const DISLIKE = -8;
    private const COMMUNITY = 5;
    private const COMMUNITY_MIN_PEOPLE = 3;
    private const MIN = -20;
    private const MAX = 10;

    /** @var array<int,array<int,bool>> persona => professioni da non proporle */
    private array $avoid = [];

    /** @var array<int,array<int,int>> persona => professione => punti */
    private array $points = [];

    /** @var array<int,array<string,int>> persona => ambito => punti */
    private array $topicPoints = [];

    /** @var array<string,string> coppia di professioni => 'team' | 'members' */
    private array $blocked = [];

    /** @var array<string,int> coppia di professioni => ±5 */
    private array $community = [];

    private function __construct(private readonly ProfileTopics $topics) {}

    public static function enabled(): bool
    {
        return (bool) (int) (Features::settings('ai_matching')[self::SETTING] ?? 0);
    }

    /** Spento = nessun effetto. */
    public static function load(): self
    {
        $learning = new self(new ProfileTopics());
        if (self::enabled()) {
            $learning->build();
        }

        return $learning;
    }

    public static function professionKey(int $a, int $b): string
    {
        return min($a, $b) . '-' . max($a, $b);
    }

    /** Le due persone non vanno abbinate? */
    public function blocks(array $a, array $b): bool
    {
        [$profA, $profB] = [self::mainProfession($a), self::mainProfession($b)];
        if ($profA === null || $profB === null) {
            return false;
        }

        return isset($this->avoid[$a['user_id']][$profB])
            || isset($this->avoid[$b['user_id']][$profA])
            || isset($this->blocked[self::professionKey($profA, $profB)]);
    }

    /** Corregge il punteggio della coppia; nel dettaglio punti compare come "learning". */
    public function adjust(array $a, array $b, array $result): array
    {
        [$profA, $profB] = [self::mainProfession($a), self::mainProfession($b)];
        if ($profA === null || $profB === null) {
            return $result;
        }

        $delta = $this->personal($a['user_id'], $profB, $b)
            + $this->personal($b['user_id'], $profA, $a)
            + ($this->community[self::professionKey($profA, $profB)] ?? 0);
        $delta = max(self::MIN, min(self::MAX, $delta));
        $score = max(0, min(100, $result['score'] + $delta));
        if ($score !== $result['score']) {
            $result['breakdown']['learning'] = $score - $result['score'];
            $result['score'] = $score;
        }

        return $result;
    }

    /**
     * Professioni che non si abbinano per nessuno, con chi l'ha deciso.
     *
     * @return array<string,string>  "12-30" => "Avvocato e Consulente legale (scelta del team)"
     */
    public function blockedLabels(): array
    {
        $ids = array_unique(array_merge([], ...array_map(fn ($k) => explode('-', $k), array_keys($this->blocked))));
        $names = Profession::query()->whereIn('id', $ids)->pluck('name', 'id');

        return collect($this->blocked)->map(function (string $by, string $key) use ($names): string {
            [$x, $y] = explode('-', $key);

            return ($names[$x] ?? '?') . ' e ' . ($names[$y] ?? '?') . ($by === 'team' ? ' (scelta del team)' : ' (segnalate dai membri)');
        })->sort()->all();
    }

    /** @param array<int,string> $pairs chiavi di blockedLabels() */
    public static function readmit(array $pairs): void
    {
        $flag = FeatureFlag::query()->where('key', 'ai_matching')->firstOrFail();
        $settings = $flag->settings ?? [];
        $settings[self::READMITTED] = implode(',', array_unique([...self::readmitted(), ...$pairs]));
        $flag->update(['settings' => $settings]);
        Features::forget('ai_matching');
    }

    /** @return array<int,string> */
    private static function readmitted(): array
    {
        return preg_split('/[\s,;]+/', (string) (Features::settings('ai_matching')[self::READMITTED] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private function personal(int $userId, int $profession, array $other): int
    {
        if (isset($this->points[$userId][$profession])) {
            return $this->points[$userId][$profession];
        }
        if (empty($this->topicPoints[$userId])) {
            return 0;
        }
        $near = array_intersect_key($this->topicPoints[$userId], $this->topics->in((string) ($other['profession_names'][$profession] ?? '')));

        // Più ambiti in comune: vale il segnale più forte, non la somma
        return $near === [] ? 0 : (int) array_reduce($near, fn (int $carry, int $v) => abs($v) > abs($carry) ? $v : $carry, 0);
    }

    private static function mainProfession(array $snapshot): ?int
    {
        return $snapshot['main_profession_id'] ?? (array_values($snapshot['profession_ids'] ?? [])[0] ?? null);
    }

    private function build(): void
    {
        $since = now()->subDays(self::DAYS);
        /** @var array<int,array<int,string>> $signals persona => altra persona => competitor | bad | good */
        $signals = [];

        MemberMatch::query()->where('updated_at', '>=', $since)
            ->where(fn ($q) => $q->whereNotNull('feedback_rating')
                ->orWhere(fn ($q) => $q->where('status', MemberMatch::STATUS_DECLINED)->whereIn('decline_reason', ['competitor', 'not_relevant'])))
            ->get(['user_id', 'matched_user_id', 'status', 'decline_reason', 'feedback_rating'])
            ->each(function (MemberMatch $m) use (&$signals): void {
                $signals[(int) $m->user_id][(int) $m->matched_user_id] = $m->feedback_rating !== null
                    ? self::fromRating((int) $m->feedback_rating)
                    : ($m->decline_reason === 'competitor' ? 'competitor' : 'bad');
            });

        // Anche i 1:1 nati fuori da K-Match dicono chi serve a chi
        OneToOneReference::query()->whereNotNull('rating')->where('updated_at', '>=', $since)->orderBy('id')
            ->get(['author_id', 'recipient_id', 'rating'])
            ->each(function (OneToOneReference $r) use (&$signals): void {
                $signals[(int) $r->author_id][(int) $r->recipient_id] = self::fromRating((int) $r->rating);
            });

        $rejected = MemberMatchSuggestion::query()->where('reject_reason', 'competitors')
            ->whereIn('status', [MemberMatchSuggestion::REJECTED, MemberMatchSuggestion::TRIAL_BAD])
            ->get(['user_a_id', 'user_b_id']);

        $userIds = array_unique(array_merge(
            array_keys($signals),
            ...array_map('array_keys', array_values($signals)),
            ...$rejected->map(fn ($s) => [(int) $s->user_a_id, (int) $s->user_b_id])->all(),
        ));
        if ($userIds === []) {
            return;
        }

        $professions = MemberProfile::query()->with(['professions:id,name', 'profession:id,name'])
            ->whereIn('user_id', $userIds)->get(['id', 'user_id', 'profession_id'])
            ->mapWithKeys(fn (MemberProfile $p) => [(int) $p->user_id => $p->profession ?? $p->professions->first()])
            ->filter();

        $votes = [];
        foreach ($signals as $userId => $others) {
            foreach ($others as $otherId => $signal) {
                if (! $profession = $professions->get($otherId)) {
                    continue;
                }
                $pid = (int) $profession->id;
                if ($own = $professions->get($userId)) {
                    $votes[self::professionKey((int) $own->id, $pid)][$userId][] = $signal;
                }
                if ($signal === 'competitor') {
                    $this->avoid[$userId][$pid] = true;
                    continue;
                }
                $value = $signal === 'good' ? self::LIKE : self::DISLIKE;
                $this->points[$userId][$pid] = $this->clamp(($this->points[$userId][$pid] ?? 0) + $value);
                foreach (array_keys($this->topics->in((string) $profession->name)) as $topic) {
                    $this->topicPoints[$userId][$topic] = $this->clamp(($this->topicPoints[$userId][$topic] ?? 0) + intdiv($value, 2));
                }
            }
        }

        foreach ($votes as $key => $byUser) {
            $say = ['competitor' => 0, 'bad' => 0, 'good' => 0];
            foreach ($byUser as $list) { // una persona conta una volta sola, e solo se è coerente
                if (count(array_unique($list)) === 1) {
                    $say[$list[0]]++;
                }
            }
            if ($say['competitor'] >= self::COMMUNITY_MIN_PEOPLE) {
                $this->blocked[$key] = 'members';
            } elseif ($say['bad'] >= self::COMMUNITY_MIN_PEOPLE && $say['bad'] > 2 * $say['good']) {
                $this->community[$key] = -self::COMMUNITY;
            } elseif ($say['good'] >= self::COMMUNITY_MIN_PEOPLE && $say['good'] > 2 * $say['bad']) {
                $this->community[$key] = self::COMMUNITY;
            }
        }

        foreach ($rejected as $s) {
            [$a, $b] = [$professions->get((int) $s->user_a_id), $professions->get((int) $s->user_b_id)];
            if ($a && $b && $a->id !== $b->id) {
                $this->blocked[self::professionKey((int) $a->id, (int) $b->id)] = 'team';
            }
        }

        $this->blocked = array_diff_key($this->blocked, array_flip(self::readmitted()));
    }

    private function clamp(int $value): int
    {
        return max(self::MIN, min(self::MAX, $value));
    }

    private static function fromRating(int $rating): string
    {
        return $rating >= 4 ? 'good' : 'bad';
    }
}
