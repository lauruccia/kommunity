<?php

namespace App\Services\KMatch;

/**
 * Abbina più persone possibile guardando tutte le coppie insieme.
 *
 * Scegliendo ogni volta la coppia migliore qualcuno resta fuori anche quando
 * basterebbe spostare un abbinamento. Qui si cerca il massimo numero di persone
 * abbinate (algoritmo di Edmonds), dando la precedenza a chi viene prima in $order,
 * e poi si scambiano le coppie finché la somma dei punteggi non migliora più.
 */
class PairPlanner
{
    /** @var array<int,array<int,float>> */
    private array $edges = [];

    /** @var array<int,int> persona => abbinata a */
    private array $mate = [];

    /** @var array<int,int> persona => posizione in ordine di urgenza */
    private array $rank = [];

    /** @var array<int,int> */
    private array $parent = [];

    /** @var array<int,int> */
    private array $base = [];

    /**
     * @param  array<int,int>  $order  persone, dalla più urgente
     * @param  array<int,array<int,float>>  $edges  [persona][altra] => punteggio, in entrambi i versi
     * @return array<int,array{0:int,1:int}>
     */
    public function plan(array $order, array $edges): array
    {
        foreach ($edges as &$list) {
            arsort($list); // a parità di persone abbinate si parte dalle coppie migliori
        }
        unset($list);
        $this->edges = $edges;
        $this->mate = [];
        $this->rank = array_flip($order);

        foreach ($order as $person) {
            if (! isset($this->mate[$person])) {
                $this->findPartner($person);
            }
        }

        return $this->improve();
    }

    /** Cammino aumentante da $root: chi è più urgente resta abbinato, magari con un'altra persona. */
    private function findPartner(int $root): void
    {
        $this->parent = [];
        $this->base = [];
        $used = [$root => true];
        $queue = [$root];

        for ($i = 0; $i < count($queue); $i++) {
            $v = $queue[$i];
            foreach ($this->edges[$v] ?? [] as $to => $_) {
                if ($this->baseOf($v) === $this->baseOf($to) || ($this->mate[$v] ?? null) === $to) {
                    continue;
                }
                $mateOfTo = $this->mate[$to] ?? null;
                if ($to === $root || ($mateOfTo !== null && isset($this->parent[$mateOfTo]))) {
                    // Ciclo dispari: si tratta come un'unica persona
                    $common = $this->commonBase($v, $to);
                    $blossom = [];
                    $this->markPath($v, $common, $to, $blossom);
                    $this->markPath($to, $common, $v, $blossom);
                    foreach (array_keys($used + $this->parent) as $x) {
                        if (isset($blossom[$this->baseOf($x)])) {
                            $this->base[$x] = $common;
                            if (! isset($used[$x])) {
                                $used[$x] = true;
                                $queue[] = $x;
                            }
                        }
                    }
                } elseif (! isset($this->parent[$to])) {
                    $this->parent[$to] = $v;
                    if ($mateOfTo === null) {
                        $this->augment($to);

                        return;
                    }
                    $used[$mateOfTo] = true;
                    $queue[] = $mateOfTo;
                }
            }
        }

        // Nessuno libero da raggiungere: il posto si prende da chi è meno urgente, se c'è.
        $last = $root;
        foreach ($queue as $person) {
            if ($this->rank[$person] > $this->rank[$last]) {
                $last = $person;
            }
        }
        if ($last !== $root) {
            $freed = $this->mate[$last];
            unset($this->mate[$last]);
            $this->augment($freed);
        }
    }

    private function augment(int $v): void
    {
        $current = $v;
        while ($current !== null) {
            $previous = $this->parent[$current];
            $next = $this->mate[$previous] ?? null;
            $this->mate[$current] = $previous;
            $this->mate[$previous] = $current;
            $current = $next;
        }
    }

    private function baseOf(int $v): int
    {
        return $this->base[$v] ?? $v;
    }

    private function commonBase(int $a, int $b): int
    {
        $seen = [];
        while (true) {
            $a = $this->baseOf($a);
            $seen[$a] = true;
            if (! isset($this->mate[$a])) {
                break; // arrivati alla radice
            }
            $a = $this->parent[$this->mate[$a]];
        }
        while (! isset($seen[$b = $this->baseOf($b)])) {
            $b = $this->parent[$this->mate[$b]];
        }

        return $b;
    }

    /** @param array<int,bool> $blossom */
    private function markPath(int $v, int $common, int $child, array &$blossom): void
    {
        while ($this->baseOf($v) !== $common) {
            $mate = $this->mate[$v];
            $blossom[$this->baseOf($v)] = $blossom[$this->baseOf($mate)] = true;
            $this->parent[$v] = $child;
            $child = $mate;
            $v = $this->parent[$mate];
        }
    }

    /** @return array<int,array{0:int,1:int}> */
    private function improve(): array
    {
        $pairs = [];
        foreach ($this->mate as $a => $b) {
            if ($a < $b) {
                $pairs[] = [$a, $b];
            }
        }

        $weight = fn (int $x, int $y): float => $this->edges[$x][$y] ?? -INF;
        $n = count($pairs);
        for ($pass = 0, $changed = true; $changed && $pass < 20; $pass++) {
            $changed = false;
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    [$a, $b] = $pairs[$i];
                    [$c, $d] = $pairs[$j];
                    $now = $weight($a, $b) + $weight($c, $d);
                    $first = $weight($a, $c) + $weight($b, $d);
                    $second = $weight($a, $d) + $weight($b, $c);
                    if (max($first, $second) > $now + 0.001) {
                        [$pairs[$i], $pairs[$j]] = $first >= $second ? [[$a, $c], [$b, $d]] : [[$a, $d], [$b, $c]];
                        $changed = true;
                    }
                }
            }
        }

        return $pairs;
    }
}
