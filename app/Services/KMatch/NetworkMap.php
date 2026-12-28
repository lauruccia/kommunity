<?php

namespace App\Services\KMatch;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Disegno di "La tua rete": chi guarda al centro e intorno solo le persone che conosce,
 * ognuna con il numero di persone che può presentare. Quelle da presentare compaiono
 * toccando chi le conosce, così le foto restano grandi anche con centinaia di membri.
 */
class NetworkMap
{
    /** Lato del disegno e raggio dei due cerchi. */
    public const SIZE = 640;
    public const RADIUS = ['first' => 150, 'second' => 268];

    /** Raggio massimo della foto di chi conosci: si riduce poco, perché le persone sono poche. */
    private const NODE = 38;

    /** Persone disegnate intorno a te e, per ognuna, quante ne compaiono al tocco. */
    public const FRIENDS = 10;
    public const OPENS = 18;

    /** Spazio intorno al primo cerchio, per il numero e il nome. */
    private const MARGIN = 26;

    /**
     * @param array<int,int> $first persone che conosci
     * @param array<int,array<int,int>> $opens chi conosci => persone che può presentarti, dalla più utile
     * @param Collection<int,User> $people
     * @return array{nodes:array<int,array<string,mixed>>, opens:array<int,array<int,int>>, others:array<int,array<string,mixed>>, more:?array<string,mixed>, view:string}
     */
    public static function build(array $first, array $opens, Collection $people): array
    {
        // Prima chi apre più porte
        $first = array_values(array_filter($first, fn (int $id) => $people->has($id)));
        usort($first, fn (int $a, int $b) => count($opens[$b] ?? []) <=> count($opens[$a] ?? []));

        $extra = count($first) > self::FRIENDS ? count($first) - self::FRIENDS + 1 : 0;
        $drawn = $extra ? array_slice($first, 0, self::FRIENDS - 1) : $first;
        $step = 2 * M_PI / max(1, count($drawn) + ($extra ? 1 : 0));
        $r = (int) round(min(self::NODE, self::RADIUS['first'] * $step * .3));

        $nodes = $shown = $others = [];
        foreach ($drawn as $i => $id) {
            $nodes[$id] = self::person($people[$id]) + self::place($i, $step) + ['r' => $r, 'opens' => count($opens[$id] ?? [])];
            $shown[$id] = array_slice($opens[$id] ?? [], 0, self::OPENS);
            foreach ($shown[$id] as $other) {
                $others[$other] ??= self::person($people[$other]);
            }
        }
        $edge = self::SIZE / 2 - self::RADIUS['first'] - self::NODE - self::MARGIN;
        $side = self::SIZE - 2 * $edge;

        return [
            'nodes'  => $nodes,
            'opens'  => $shown,
            'others' => $others,
            'more'   => $extra ? self::place(count($drawn), $step) + ['r' => $r, 'n' => $extra] : null,
            'view'   => "$edge $edge $side $side",
        ];
    }

    /** @return array{angle:float, x:float, y:float} */
    private static function place(int $i, float $step): array
    {
        $angle = $i * $step - M_PI / 2;

        return [
            'angle' => round($angle, 4),
            'x'     => round(self::SIZE / 2 + self::RADIUS['first'] * cos($angle), 1),
            'y'     => round(self::SIZE / 2 + self::RADIUS['first'] * sin($angle), 1),
        ];
    }

    /** @return array{id:int, name:string, about:string, photo:?string, initials:string} */
    private static function person(User $person): array
    {
        $profile = $person->memberProfile;

        return [
            'id'       => (int) $person->id,
            'name'     => $person->name,
            'about'    => collect([$profile?->professions->first()?->name ?? $profile?->profession_other, $profile?->city?->name])->filter()->join(' · '),
            'photo'    => $profile?->displayImageUrl(),
            'initials' => self::initials($person->name),
        ];
    }

    private static function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY))->take(2)
            ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))->join('');
    }
}
