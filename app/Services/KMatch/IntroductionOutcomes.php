<?php

namespace App\Services\KMatch;

use App\Enums\OneToOneStatus;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Notifications\KMatchIntroductionNotification;
use App\Services\Features;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Che fine ha fatto la presentazione (flag kmatch_intro_outcome): dopo il sì, le due persone
 * si sono incontrate? È nata una referenza? Chi presenta sa solo questo, mai voti, note o importi.
 */
class IntroductionOutcomes
{
    public const FLAG = 'kmatch_intro_outcome';

    /** Un fatto più vecchio si registra senza avvisare: all'accensione non partono avvisi arretrati. */
    private const NOTIFY_DAYS = 14;

    public function __construct(private readonly KMatchService $kmatch) {}

    public static function enabled(): bool
    {
        return KMatchService::enabled() && Features::enabled(self::FLAG);
    }

    /**
     * @param  Collection<int,MemberIntroduction>  $intros
     * @return array<int,array{met:?CarbonInterface, referral:?CarbonInterface}> id della presentazione => primo incontro e prima referenza dopo il sì
     */
    public function for(Collection $intros): array
    {
        $intros = $intros->where('status', MemberIntroduction::ACCEPTED);
        if ($intros->isEmpty()) {
            return [];
        }
        $people = $intros->flatMap(fn (MemberIntroduction $i) => [$i->requester_id, $i->target_id])->unique()->values()->all();

        $meetings = DB::table('one_to_one_requests')
            ->whereIn('requester_id', $people)->whereIn('recipient_id', $people)
            ->where('status', OneToOneStatus::Completed->value)
            ->get(['requester_id as a', 'recipient_id as b', 'created_at', DB::raw('COALESCE(completed_at, updated_at) as at')]);

        $referrals = collect();
        foreach (['recipient_id', 'client_user_id'] as $column) {
            $referrals = $referrals->concat(DB::table('referrals')
                ->whereIn('sender_id', $people)->whereIn($column, $people)
                ->whereNotIn('status', KMatchValue::EXCLUDED)
                ->get(['sender_id as a', "{$column} as b", 'created_at', 'created_at as at']));
        }

        $byPair = fn (Collection $rows) => $rows->groupBy(fn ($r) => MemberMatch::pairKey((int) $r->a, (int) $r->b));
        [$meetings, $referrals] = [$byPair($meetings), $byPair($referrals)];

        $out = [];
        foreach ($intros as $intro) {
            $pair = MemberMatch::pairKey($intro->requester_id, $intro->target_id);
            $since = $intro->responded_at ?? $intro->created_at;
            $first = function (Collection $rows) use ($pair, $since): ?CarbonInterface {
                $at = $rows->get($pair, collect())->filter(fn ($r) => Carbon::parse($r->created_at)->gte($since))->min('at');

                return $at ? Carbon::parse($at) : null;
            };
            $out[$intro->id] = ['met' => $first($meetings), 'referral' => $first($referrals)];
        }

        return $out;
    }

    /** Ogni giorno: segna le novità e avvisa chi ha presentato. @return int avvisi inviati */
    public function track(): int
    {
        if (! Features::isOn(self::FLAG)) {
            return 0;
        }
        $audience = Features::audienceUserIds(self::FLAG);
        $intros = MemberIntroduction::query()->where('status', MemberIntroduction::ACCEPTED)
            ->where(fn ($q) => $q->whereNull('met_at')->orWhereNull('referral_at'))
            ->where('responded_at', '>=', now()->subYear())
            ->with(['requester', 'target', 'introducer'])->get();

        $sent = 0;
        foreach ($this->for($intros) as $id => $facts) {
            $intro = $intros->firstWhere('id', $id);
            $news = [];
            foreach (['met' => 'met_at', 'referral' => 'referral_at'] as $kind => $column) {
                if ($facts[$kind] && $intro->{$column} === null) {
                    $intro->forceFill([$column => $facts[$kind]]);
                    if ($facts[$kind]->gte(now()->subDays(self::NOTIFY_DAYS))) {
                        $news[] = $kind;
                    }
                }
            }
            if (! $intro->isDirty()) {
                continue;
            }
            $intro->save();
            // Se arrivano insieme basta la notizia più bella
            if ($news && ($audience === null || in_array((int) $intro->introducer_id, $audience, true))) {
                $this->kmatch->notifyUser($intro->introducer_id, new KMatchIntroductionNotification($intro, end($news)));
                $sent++;
            }
        }

        return $sent;
    }

    /** Presentazioni di questa persona che nell'ultimo anno hanno portato a un incontro. */
    public static function madeBy(int $userId): int
    {
        return Features::isOn(self::FLAG)
            ? MemberIntroduction::query()->where('introducer_id', $userId)->where('met_at', '>=', now()->subYear())->count()
            : 0;
    }

    /** I quattro numeri per l'admin. @return array{proposed:int, accepted:int, met:int, referral:int} */
    public function count(?CarbonInterface $since = null): array
    {
        $intros = MemberIntroduction::query()->when($since, fn ($q) => $q->where('created_at', '>=', $since))->get();
        $facts = collect($this->for($intros));

        return [
            'proposed' => $intros->count(),
            'accepted' => $intros->where('status', MemberIntroduction::ACCEPTED)->count(),
            'met'      => $facts->filter(fn (array $f) => $f['met'] !== null)->count(),
            'referral' => $facts->filter(fn (array $f) => $f['referral'] !== null)->count(),
        ];
    }
}
