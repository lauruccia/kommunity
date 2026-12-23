<?php

namespace App\Services\KMatch;

use App\Models\MemberMatch;
use App\Models\MemberProfile;
use App\Services\DirectorySearch;
use App\Services\Features;

/**
 * "Di cosa hai bisogno?" (flag kmatch_need): da una frase ai tre membri più adatti, a regole.
 * Contano il mestiere, l'ambito riconosciuto nei testi del profilo, le parole in comune (quelle
 * che usano in pochi valgono di più) e chi può presentare un professionista così.
 */
class NeedFinder
{
    public const FLAG = 'kmatch_need';

    private const LIMIT = 3;
    private const INTRODUCERS = 6;
    private const MIN_POINTS = 25;

    public function __construct(
        private readonly KMatchService $kmatch,
        private readonly KMatchScorer $scorer,
        private readonly MemberNetwork $network,
    ) {}

    public static function enabled(): bool
    {
        return KMatchService::enabled() && Features::enabled(self::FLAG);
    }

    /**
     * "Chi risolve un problema": i membri più adatti.
     *
     * @return array<int,array{user_id:int, reason:array{key:string, params:array<string,string>}, via:array<int,string>, known:bool, match_id:?int}>
     */
    public function find(int $viewerId, string $need, string $zone = 'all'): array
    {
        [$me, $people] = $this->people($viewerId);
        if ($me === null) {
            return [];
        }
        $found = array_slice($this->rank($me, $this->inZone($me, $people, $zone), $need, $this->rarity($people, $need)), 0, self::LIMIT);
        $matches = $this->matches($viewerId, array_column($found, 'user_id'));

        return array_map(fn (array $f) => [
            'user_id'  => $f['user_id'],
            'reason'   => $f['reason'],
            'known'    => $this->network->connected($viewerId, $f['user_id']),
            'match_id' => $matches[$f['user_id']] ?? null,
            'via'      => $this->introducers($viewerId, $f['user_id']),
        ], $found);
    }

    /**
     * "Chi può presentarmi qualcuno": prima chi conosco e conosce la persona giusta,
     * poi chi ha dichiarato di poterne presentare.
     *
     * @return array<int,array{user_id:int, target_id:?int, names:array<int,string>, known:bool, match_id:?int}>
     */
    public function findIntroducers(int $viewerId, string $need, string $zone = 'all'): array
    {
        [$me, $people] = $this->people($viewerId);
        if ($me === null) {
            return [];
        }
        $near = $this->inZone($me, $people, $zone);

        $found = [];
        foreach ($this->rank($me, $near, $need, $this->rarity($people, $need)) as $target) {
            if ($target['reason']['key'] === 'introduces') {
                continue;
            }
            foreach ($this->introducers($viewerId, $target['user_id']) as $friendId => $_) {
                $found[$friendId] ??= ['user_id' => $friendId, 'target_id' => $target['user_id'], 'names' => []];
            }
        }

        [$wanted, $terms] = [(new ProfileTopics())->in($need), DirectorySearch::terms($need)];
        foreach ($near as $id => $p) {
            $names = array_values(array_filter(
                [...array_values($p['intro_client_names'] ?? []), ...array_values($p['intro_profession_names'] ?? [])],
                fn (string $name) => $this->isAbout($name, $wanted, $terms),
            ));
            if ($names) {
                $found[$id] ??= ['user_id' => $id, 'target_id' => null, 'names' => []];
                $found[$id]['names'] = array_slice($names, 0, 3);
            }
        }
        $found = array_slice(array_values($found), 0, self::INTRODUCERS);
        $matches = $this->matches($viewerId, array_column($found, 'user_id'));

        return array_map(fn (array $f) => $f + [
            'known'    => $this->network->connected($viewerId, $f['user_id']),
            'match_id' => $matches[$f['user_id']] ?? null,
        ], $found);
    }

    /**
     * Le persone a cui può essere utile girare la richiesta, dalla più adatta.
     *
     * @return array<int,int>
     */
    public function suitable(int $viewerId, string $need, string $mode, string $zone): array
    {
        if ($mode === 'introduce') {
            return array_column($this->findIntroducers($viewerId, $need, $zone), 'user_id');
        }
        [$me, $people] = $this->people($viewerId);

        return $me === null ? [] : array_column($this->rank($me, $this->inZone($me, $people, $zone), $need, $this->rarity($people, $need)), 'user_id');
    }

    /** Le zone che questa persona può scegliere, in base al suo profilo. @return array<int,string> */
    public function zones(?MemberProfile $profile): array
    {
        return array_values(array_filter([
            'all',
            $profile?->city?->region_id || $profile?->region_id ? 'region' : null,
            $profile?->city?->province_id ? 'province' : null,
        ]));
    }

    /** @return array{0:?array, 1:array<int,array>} chi cerca e le persone che può incontrare */
    private function people(int $viewerId): array
    {
        $settings = $this->kmatch->settings();
        $people = $this->kmatch->snapshots($settings);
        $me = $people[$viewerId] ?? $this->kmatch->snapshots($settings, [$viewerId], true)[$viewerId] ?? null;
        unset($people[$viewerId]);

        return [$me, $me === null ? [] : array_filter($people, fn (array $p) => $this->kmatch->compatibleScope($me, $p) && $this->kmatch->compatibleScope($p, $me))];
    }

    private function inZone(array $me, array $people, string $zone): array
    {
        $field = ['region' => 'region_id', 'province' => 'province_id'][$zone] ?? null;

        return $field === null || $me[$field] === null ? $people : array_filter($people, fn (array $p) => $p[$field] === $me[$field]);
    }

    /** Parole usate da pochi in tutta la community: valgono di più. @return array<string,bool> */
    private function rarity(array $people, string $need): array
    {
        $texts = array_map($this->text(...), $people);
        $rareUpTo = max(2, (int) floor(count($people) * 0.2));
        $rare = [];
        foreach (DirectorySearch::terms($need) as $term) {
            $rare[$term] = count(array_filter($texts, fn (string $t) => $this->contains($t, $term))) <= $rareUpTo;
        }

        return $rare;
    }

    /** @param array<string,bool> $rare @return array<int,array{user_id:int, reason:array, rank:array}> dal più adatto */
    private function rank(array $me, array $people, string $need, array $rare): array
    {
        $topics = new ProfileTopics();
        $wanted = $topics->in($need);
        $terms = array_keys($rare);

        $found = [];
        foreach ($people as $id => $p) {
            $points = 0;
            $reason = null;
            $words = [];
            $text = $this->text($p);
            foreach ($rare as $term => $isRare) {
                if ($this->contains($text, (string) $term)) {
                    $words[] = $this->fullWord($text, (string) $term);
                    $points += $isRare ? 25 : 8;
                }
            }
            if ($words) {
                $reason = ['key' => 'words', 'params' => ['words' => implode(', ', array_unique($words))]];
            }

            foreach ($p['profession_names'] as $name) {
                if ($this->isAbout($name, $wanted, $terms)) {
                    $points += $this->isAbout($name, [], $terms) ? 60 : 50;
                    $reason = ['key' => 'profession', 'params' => ['profession' => $name]];
                    break;
                }
            }
            if (($reason['key'] ?? null) !== 'profession' && ($hit = array_intersect_key($topics->in($p['offer'] . "\n" . $p['bio']), $wanted))) {
                $points += 25;
                $reason ??= ['key' => 'words', 'params' => ['words' => implode(', ', array_unique($hit))]];
            }

            if ($points < self::MIN_POINTS) {
                foreach ($p['intro_profession_names'] ?? [] as $name) {
                    if ($this->isAbout($name, $wanted, $terms)) {
                        $points = self::MIN_POINTS;
                        $reason = ['key' => 'introduces', 'params' => ['profession' => $name]];
                        break;
                    }
                }
            }
            if ($points >= self::MIN_POINTS && $reason) {
                $near = $me['region_id'] !== null && $me['region_id'] === $p['region_id'] ? 1 : 0;
                $found[] = ['user_id' => $id, 'reason' => $reason, 'rank' => [$points, $near, $this->scorer->reliability($p)]];
            }
        }
        usort($found, fn (array $x, array $y) => $y['rank'] <=> $x['rank']);

        return $found;
    }

    /** Chi può presentare questa persona a chi cerca (nessuno se si conoscono già). @return array<int,string> */
    private function introducers(int $viewerId, int $targetId): array
    {
        return $this->network->connected($viewerId, $targetId) || ! $this->kmatch->canRequestIntroduction($viewerId, $targetId)
            ? [] : $this->kmatch->mutualConnections($viewerId, $targetId, 5)->pluck('name', 'id')->all();
    }

    /** @param array<int,int> $ids @return array<int,int> persona => id del K-Match con lei */
    private function matches(int $viewerId, array $ids): array
    {
        return MemberMatch::query()->where('user_id', $viewerId)->whereIn('matched_user_id', $ids)->pluck('id', 'matched_user_id')->all();
    }

    private function text(array $p): string
    {
        return mb_strtolower(strip_tags($p['offer'] . ' ' . $p['bio']));
    }

    /** Il nome di un mestiere o di un tipo di cliente risponde alla richiesta? */
    private function isAbout(string $name, array $wanted, array $terms): bool
    {
        return array_filter($terms, fn ($t) => $this->contains(mb_strtolower($name), (string) $t)) !== []
            || ($wanted && array_intersect_key($wanted, (new ProfileTopics())->in($name)));
    }

    /** La parola deve iniziare così: "cas" non trova "incasso". */
    private function contains(string $text, string $term): bool
    {
        return preg_match('/(?<!\p{L})' . preg_quote($term, '/') . '/u', $text) === 1;
    }

    private function fullWord(string $text, string $term): string
    {
        return preg_match('/(?<!\p{L})' . preg_quote($term, '/') . '\p{L}*/u', $text, $m) ? $m[0] : $term;
    }
}
