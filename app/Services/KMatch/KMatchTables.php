<?php

namespace App\Services\KMatch;

use App\Models\KMatchTable;
use App\Models\KMatchTableMember;
use App\Notifications\KMatchTableNotification;
use App\Services\Features;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Tavolo da 4: una volta al mese forma gruppi di 3-4 persone complementari
 * (senza concorrenti diretti) e li invita a una videocall Jitsi.
 * Impostazioni nel flag `kmatch_tables`: week (1-4, default 2), weekday (1-7, default 4 = giovedì), time ("18:30").
 */
class KMatchTables
{
    public const SIZE = 4;

    public function __construct(private readonly KMatchService $kmatch, private readonly KMatchScorer $scorer) {}

    public static function enabled(): bool
    {
        return Features::enabled('kmatch_tables');
    }

    /** Data del tavolo nel mese di $month: N-esimo giorno della settimana, all'ora indicata. */
    public function dateFor(CarbonInterface $month): Carbon
    {
        $s = Features::settings('kmatch_tables');
        $week = max(1, min(4, (int) ($s['week'] ?? 2)));
        $weekday = max(1, min(7, (int) ($s['weekday'] ?? 4)));
        [$h, $m] = array_map('intval', explode(':', (string) ($s['time'] ?? '18:30')) + [1 => 0]);

        $d = Carbon::parse($month)->startOfMonth();
        while ($d->dayOfWeekIso !== $weekday) {
            $d->addDay();
        }

        return $d->addWeeks($week - 1)->setTime($h, $m);
    }

    /** Crea i tavoli del mese (una volta sola). @return int tavoli creati */
    public function plan(?CarbonInterface $month = null): int
    {
        $month ??= now();
        $when = $this->dateFor($month);
        if ($when->isPast()) {
            return 0;
        }
        $already = KMatchTable::query()->whereBetween('scheduled_at', [$when->copy()->startOfMonth(), $when->copy()->endOfMonth()])->exists();
        if ($already) {
            return 0;
        }

        $snaps = array_filter($this->kmatch->snapshots($this->kmatch->settings()), fn ($s) => $s['tables'] ?? true);
        $groups = $this->group($snaps);

        $created = 0;
        foreach ($groups as $userIds) {
            $table = DB::transaction(function () use ($when, $userIds) {
                $table = KMatchTable::query()->create([
                    'scheduled_at' => $when,
                    'meeting_link' => 'https://' . trim((string) config('services.jitsi.domain', 'meet.jit.si'), '/ ') . '/Kommunity-Tavolo-' . Str::lower(Str::random(10)),
                    'status'       => 'planned',
                ]);
                foreach ($userIds as $uid) {
                    KMatchTableMember::query()->create(['kmatch_table_id' => $table->id, 'user_id' => $uid, 'status' => KMatchTableMember::INVITED]);
                }

                return $table;
            });

            foreach ($table->members()->with('user')->get() as $member) {
                try {
                    $member->user?->notify(new KMatchTableNotification($table));
                } catch (\Throwable $e) {
                    Log::warning('Tavolo da 4: invito non inviato', ['user' => $member->user_id, 'error' => $e->getMessage()]);
                }
            }
            $created++;
        }

        return $created;
    }

    /**
     * Gruppi di 4 (o 3) persone: si parte da chi ha meno affinità con gli altri
     * e si aggiunge ogni volta chi ha la somma di affinità più alta con il gruppo.
     *
     * @param  array<int,array>  $snaps
     * @return array<int,array<int,int>>
     */
    public function group(array $snaps): array
    {
        $ids = array_keys($snaps);
        shuffle($ids);
        $free = array_flip($ids);
        $groups = [];

        while (count($free) >= 3) {
            $seed = array_key_first($free);
            unset($free[$seed]);
            $group = [$seed];

            while (count($group) < self::SIZE && $free !== []) {
                $best = null;
                $bestScore = -1;
                foreach (array_keys($free) as $cand) {
                    $prof = $snaps[$cand]['main_profession_id'];
                    $clash = $prof && collect($group)->contains(fn ($g) => $snaps[$g]['main_profession_id'] === $prof);
                    if ($clash) {
                        continue;
                    }
                    $sum = 0;
                    foreach ($group as $g) {
                        $sum += $this->scorer->score($snaps[$g], $snaps[$cand])['score'];
                    }
                    if ($sum > $bestScore) {
                        $bestScore = $sum;
                        $best = $cand;
                    }
                }
                if ($best === null) {
                    break;
                }
                $group[] = $best;
                unset($free[$best]);
            }

            if (count($group) >= 3) {
                $groups[] = $group;
            }
        }

        // Chi resta (1-2 persone) entra nei tavoli da 4 meno affollati, fino a 5.
        foreach (array_keys($free) as $left) {
            foreach (array_keys($groups) as $i) {
                if (count($groups[$i]) < self::SIZE + 1) {
                    $groups[$i][] = $left;
                    break;
                }
            }
        }

        return $groups;
    }
}
