<?php

namespace App\Services\KMatch;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Disegno di "La tua rete": tu al centro e intorno tutta la rete, perché si veda quanto si
 * moltiplica. Ogni persona sta nello spicchio di chi la può presentare. Chi conosci ha sempre
 * la foto grande; le altre foto entrano finché c'è posto, poi ogni persona è un punto.
 */
class NetworkMap
{
    /** Metà lato del disegno: è anche il centro. */
    public const CENTER = 320;

    /** Raggio dei cerchi con le foto. */
    private const RADIUS = ['first' => 118, 'second' => 212];

    /** Raggio delle foto e spazio minimo (radianti) per ognuna. */
    private const FACE = ['first' => 28, 'second' => 20];
    private const SLOT = ['first' => .55, 'second' => .205];

    /** Persone disegnate intorno a te: oltre, l'ultimo posto diventa "+N". */
    public const FRIENDS = 10;

    /** File di punti: raggio di ogni fila e distanza tra i punti (radianti). */
    private const SECOND_ROWS = [242, 252, 262];
    private const SECOND_GAP = .042;
    private const THIRD_ROWS = [282, 291, 300, 309];

    /** Sotto questo numero le persone a due passaggi sono punti più grandi. */
    private const FEW = 40;

    /**
     * @param array{first:array<int,string>, second:array<int,array<int,int>>, third:array<int,array{0:int,1:int}>} $circles "second" dalla persona più utile
     * @param array<int,int> $opens chi conosci => quante persone può presentarti
     * @param Collection<int,User> $people
     * @return array{nodes:array<int,array<string,mixed>>, more:?array<string,mixed>, rings:array<int,array{0:string,1:int}>, view:string}
     */
    public static function build(array $circles, array $opens, Collection $people): array
    {
        // Prima chi apre più porte
        $first = array_keys($circles['first']);
        usort($first, fn (int $a, int $b) => ($opens[$b] ?? 0) <=> ($opens[$a] ?? 0));
        $extra = count($first) > self::FRIENDS ? count($first) - self::FRIENDS + 1 : 0;
        $drawn = $extra ? array_slice($first, 0, self::FRIENDS - 1) : $first;

        // Ognuno sta con un solo amico, quello che finora ne ha meno. Lo 0 è il posto "+N"
        $groups = array_fill_keys($drawn, []) + ($extra ? [0 => []] : []);
        foreach ($circles['second'] as $id => $friends) {
            $friends = array_values(array_intersect($friends, $drawn)) ?: ($extra ? [0] : []);
            if ($friends) {
                usort($friends, fn (int $a, int $b) => count($groups[$a]) <=> count($groups[$b]));
                $groups[$friends[0]][] = $id;
            }
        }

        // A tutti lo spazio per la foto, il resto in proporzione alle persone che aprono
        $base = min(self::SLOT['first'], 2 * M_PI / max(1, count($groups)));
        $free = 2 * M_PI - $base * count($groups);
        $total = array_sum(array_map('count', $groups));
        $nodes = [];
        $more = null;
        $at = -M_PI / 2;
        foreach ($groups as $friend => $group) {
            $width = $base + $free * ($total ? count($group) / $total : 1 / count($groups));
            $middle = $at + $width / 2;
            if ($friend) {
                $nodes[$friend] = self::person('first', $people[$friend], $middle, self::RADIUS['first'], self::FACE['first'])
                    + ['via' => null, 'friends' => [], 'opens' => $opens[$friend] ?? 0];
            } else {
                $more = self::place($middle, self::RADIUS['first']) + ['r' => self::FACE['first'], 'n' => $extra];
            }
            foreach (self::fan($group, $middle, $width) as $id => [$angle, $radius, $r]) {
                $nodes[$id] = self::person('second', $people[$id], $angle, $radius, $r)
                    + ['via' => $friend ?: null, 'friends' => $circles['second'][$id], 'opens' => 0];
            }
            $at += $width;
        }

        $nodes += self::third($circles['third'], $nodes, $people);

        // I cerchi vuoti non si disegnano e si inquadra più da vicino
        $reach = max([self::RADIUS['first'] + self::FACE['first'] + 14, ...array_map(fn (array $n) => $n['radius'] + $n['r'], $nodes)]) + 5;
        $seen = array_flip(array_column($nodes, 'circle'));
        $rings = array_values(array_filter([
            isset($seen['third']) ? ['third', self::THIRD_ROWS[1]] : null,
            isset($seen['second']) ? ['second', self::RADIUS['second']] : null,
            ['first', self::RADIUS['first']],
        ]));

        return ['nodes' => $nodes, 'more' => $more, 'rings' => $rings,
            'view' => implode(' ', [self::CENTER - $reach, self::CENTER - $reach, 2 * $reach, 2 * $reach])];
    }

    /**
     * Le persone di uno spicchio: prima le foto, poi file di punti verso l'esterno.
     *
     * @param array<int,int> $ids
     * @return array<int,array{0:float,1:int,2:int}> persona => [angolo, distanza dal centro, raggio]
     */
    private static function fan(array $ids, float $middle, float $width): array
    {
        $out = [];
        $rows = [[self::RADIUS['second'], self::FACE['second'], self::SLOT['second']]];
        foreach (self::SECOND_ROWS as $radius) {
            $rows[] = [$radius, 4, self::SECOND_GAP];
        }
        foreach ($rows as [$radius, $r, $gap]) {
            $row = array_splice($ids, 0, max(1, (int) floor($width / $gap)));
            if ($r >= self::FACE['second'] && $row) { // in pochi, foto più grandi e distanziate
                $gap = min(.3, max($gap, $width / count($row)));
                $r = (int) min($ids ? 22 : 26, max($r, $radius * $gap * .46));
            }
            foreach ($row as $i => $id) {
                $out[$id] = [$middle + ($i - (count($row) - 1) / 2) * $gap, $radius, $r];
            }
        }

        return $out;
    }

    /** A due passaggi: punti dietro la persona che li conosce, nel primo posto libero. */
    private static function third(array $third, array $nodes, Collection $people): array
    {
        $third = array_filter($third, fn (array $path) => isset($nodes[$path[1]]));
        $few = count($third) <= self::FEW;
        $slots = $few ? 104 : 208;
        $rows = $few ? [self::THIRD_ROWS[1], self::THIRD_ROWS[3]] : self::THIRD_ROWS;
        $out = $taken = [];
        foreach ($third as $id => [, $middle]) {
            $wanted = (int) round($nodes[$middle]['angle'] / (2 * M_PI) * $slots);
            // Prima vicino, poi nella fila dopo, poi più di lato
            foreach ([4, 16, $slots] as $reach) {
                foreach ($rows as $row => $radius) {
                    for ($i = 0; $i <= $reach; $i++) {
                        $slot = ($wanted + ($i % 2 ? 1 : -1) * intdiv($i + 1, 2) + 2 * $slots) % $slots;
                        if (! isset($taken[$row][$slot])) {
                            $taken[$row][$slot] = true;
                            $out[$id] = self::person('third', $people[$id], ($slot + ($row % 2) / 2) / $slots * 2 * M_PI, $radius, $few ? 7 : 3)
                                + ['via' => $middle, 'friends' => [], 'opens' => 0];
                            continue 4;
                        }
                    }
                }
            }
        }

        return $out;
    }

    /** @return array{angle:float, radius:int, x:float, y:float} */
    private static function place(float $angle, int $radius): array
    {
        return [
            'angle'  => round($angle, 4),
            'radius' => $radius,
            'x'      => round(self::CENTER + $radius * cos($angle), 1),
            'y'      => round(self::CENTER + $radius * sin($angle), 1),
        ];
    }

    private static function person(string $circle, User $person, float $angle, int $radius, int $r): array
    {
        $profile = $person->memberProfile;
        $face = $r >= self::FACE['second'];

        return self::place($angle, $radius) + [
            'circle'   => $circle,
            'r'        => $r,
            'id'       => (int) $person->id,
            'name'     => $person->name,
            'about'    => collect([$profile?->professions->first()?->name ?? $profile?->profession_other, $profile?->city?->name])->filter()->join(' · '),
            'photo'    => ! $face ? null : $profile?->displayImageUrl(),
            'initials' => $face ? self::initials($person->name) : '',
        ];
    }

    private static function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY))->take(2)
            ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))->join('');
    }
}
