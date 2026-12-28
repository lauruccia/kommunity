<?php

namespace App\Services\KMatch;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Disegno di "La tua rete": ogni persona sta nello spicchio di chi la può presentare,
 * così le linee mostrano la strada per raggiungerla.
 */
class NetworkMap
{
    /** Lato del disegno e raggio dei tre cerchi. */
    public const SIZE = 640;
    private const RADIUS = ['first' => 118, 'second' => 214, 'third' => 292];

    /** Raggio di ogni persona: si riduce quando sono tante. */
    private const NODE = ['first' => [12, 30], 'second' => [8, 21], 'third' => [6, 13]];

    /** Persone disegnate su ogni cerchio. */
    private const LIMIT = 40;

    /** Sotto questo raggio foto e iniziali non si leggono: resta il colore. */
    private const FACE_MIN = 12;

    /**
     * @param array{first:array<int,string>, second:array<int,array<int,int>>, third:array<int,array{0:int,1:int}>} $circles
     * @param Collection<int,User> $people
     * @return array{nodes:array<int,array<string,mixed>>, lines:array<int,array<string,mixed>>, radius:array<string,int>, rings:array<int,string>, view:string}
     */
    public static function build(array $circles, Collection $people): array
    {
        $known = fn (array $circle) => array_filter($circle, fn (int $id) => $people->has($id), ARRAY_FILTER_USE_KEY);

        // Prima chi apre più porte: se sono troppi, restano fuori quelli senza collegamenti
        $opens = array_count_values(array_merge([], ...array_values($circles['second'])));
        $first = array_keys($known($circles['first']));
        usort($first, fn (int $a, int $b) => ($opens[$b] ?? 0) <=> ($opens[$a] ?? 0));
        $first = array_slice($first, 0, self::LIMIT);

        // Ognuno sta con un solo amico, quello che finora ne ha meno: spicchi equilibrati
        $groups = array_fill_keys($first, []);
        foreach (array_slice($known($circles['second']), 0, self::LIMIT, true) as $id => $friends) {
            $friends = array_values(array_intersect($friends, $first));
            if ($friends) {
                usort($friends, fn (int $a, int $b) => count($groups[$a]) <=> count($groups[$b]));
                $groups[$friends[0]][] = $id;
            }
        }

        $slots = array_sum(array_map(fn (array $group) => max(1, count($group)), $groups));
        $step = 2 * M_PI / max(1, $slots);
        $nodes = $lines = [];
        $at = -M_PI / 2;
        foreach ($groups as $friend => $group) {
            $width = max(1, count($group)) * $step;
            $nodes[$friend] = self::node('first', $people[$friend], $at + $width / 2, $step * max(1, min(array_map(fn ($g) => max(1, count($g)), $groups))));
            foreach ($group as $i => $id) {
                $nodes[$id] = self::node('second', $people[$id], $at + ($i + .5) * $step, $step, $friend);
                $lines[] = self::line($nodes[$friend], $nodes[$id]);
            }
            $at += $width;
        }

        // Il terzo cerchio sta dietro la persona che la conosce
        $behind = [];
        foreach (array_slice($known($circles['third']), 0, self::LIMIT, true) as $id => [, $second]) {
            if (isset($nodes[$second])) {
                $behind[$second][] = $id;
            }
        }
        foreach ($behind as $second => $ids) {
            $gap = min($step, .2) / count($ids);
            foreach ($ids as $i => $id) {
                $angle = $nodes[$second]['angle'] + ($i - (count($ids) - 1) / 2) * $gap;
                $nodes[$id] = self::node('third', $people[$id], $angle, $gap, $second);
                $lines[] = self::line($nodes[$second], $nodes[$id]);
            }
        }

        // Senza persone a due passaggi il cerchio esterno sarebbe vuoto: si inquadra più da vicino
        $rings = $behind ? ['third', 'second', 'first'] : ['second', 'first'];
        $edge = self::SIZE / 2 - self::RADIUS[$rings[0]] - self::NODE[$rings[0]][1] - 4;
        $side = self::SIZE - 2 * $edge;

        return ['nodes' => $nodes, 'lines' => $lines, 'radius' => self::RADIUS, 'rings' => $rings, 'view' => "$edge $edge $side $side"];
    }

    private static function node(string $circle, User $person, float $angle, float $space, ?int $via = null): array
    {
        [$min, $max] = self::NODE[$circle];
        $radius = self::RADIUS[$circle];
        $r = (int) round(max($min, min($max, $radius * $space * .44)));
        $profile = $person->memberProfile;
        $face = $r >= self::FACE_MIN;

        return [
            'id'       => (int) $person->id,
            'circle'   => $circle,
            'via'      => $via,
            'angle'    => $angle,
            'x'        => round(self::SIZE / 2 + $radius * cos($angle), 1),
            'y'        => round(self::SIZE / 2 + $radius * sin($angle), 1),
            'r'        => $r,
            'name'     => $person->name,
            'about'    => collect([$profile?->professions->first()?->name ?? $profile?->profession_other, $profile?->city?->name])->filter()->join(' · '),
            'photo'    => $face ? $profile?->displayImageUrl() : null,
            'initials' => $face ? self::initials($person->name) : '',
        ];
    }

    private static function line(array $from, array $to): array
    {
        return ['from' => $from['id'], 'to' => $to['id'], 'circle' => $to['circle'],
            'x1' => $from['x'], 'y1' => $from['y'], 'x2' => $to['x'], 'y2' => $to['y']];
    }

    private static function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY))->take(2)
            ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))->join('');
    }
}
