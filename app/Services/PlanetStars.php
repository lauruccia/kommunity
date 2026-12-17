<?php

namespace App\Services;

use App\Enums\OneToOneStatus;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\PlanetStar;
use App\Models\User;
use App\Notifications\PlanetStarNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Riconoscimento mensile per Pianeta (feature flag `planet_star`).
 * Punti nel mese: referenza data 5, One-to-One fatto 3, presentazione fatta 3, feedback K-Match 1.
 */
class PlanetStars
{
    public const POINTS = ['referrals' => 5, 'one_to_ones' => 3, 'introductions' => 3, 'feedbacks' => 1];

    public static function enabled(): bool
    {
        return Features::enabled('planet_star');
    }

    /** Assegna le stelle del mese di $month (una per Pianeta). @return int stelle assegnate */
    public function award(CarbonInterface $month): int
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $key = $from->format('Y-m');
        $awarded = 0;

        $members = DB::table('chapter_members')->where('status', 'active')->get(['chapter_id', 'user_id'])->groupBy('chapter_id');

        foreach ($members as $chapterId => $rows) {
            if (PlanetStar::query()->where('chapter_id', $chapterId)->where('month', $key)->exists()) {
                continue;
            }

            $best = null;
            foreach ($rows->pluck('user_id')->unique() as $uid) {
                $b = $this->breakdown((int) $uid, $from, $to);
                $points = 0;
                foreach (self::POINTS as $k => $w) {
                    $points += $b[$k] * $w;
                }
                if ($points > 0 && ($best === null || [$points, $b['referrals']] > [$best['points'], $best['breakdown']['referrals']])) {
                    $best = ['user_id' => (int) $uid, 'points' => $points, 'breakdown' => $b];
                }
            }

            if ($best === null) {
                continue;
            }

            $star = PlanetStar::query()->create(['chapter_id' => $chapterId, 'month' => $key] + $best);
            $awarded++;

            try {
                $user = User::find($best['user_id']);
                $notification = new PlanetStarNotification($star);
                if ($user?->locale) {
                    $notification->locale($user->locale);
                }
                $user?->notify($notification);
            } catch (\Throwable $e) {
                Log::warning('Stella del Pianeta: notifica non inviata', ['user' => $best['user_id'], 'error' => $e->getMessage()]);
            }
        }

        return $awarded;
    }

    /** @return array{referrals:int, one_to_ones:int, introductions:int, feedbacks:int} */
    public function breakdown(int $uid, CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'referrals' => Schema::hasTable('referrals') ? DB::table('referrals')->where('sender_id', $uid)
                ->whereBetween('created_at', [$from, $to])->whereNotIn('status', ['cancelled', 'rejected'])->count() : 0,
            'one_to_ones' => DB::table('one_to_one_requests')->where('status', OneToOneStatus::Completed->value)
                ->where(fn ($q) => $q->where('requester_id', $uid)->orWhere('recipient_id', $uid))
                ->whereBetween(DB::raw('COALESCE(requested_at, updated_at)'), [$from, $to])->count(),
            'introductions' => MemberIntroduction::query()->where('introducer_id', $uid)->where('status', MemberIntroduction::ACCEPTED)
                ->whereBetween('responded_at', [$from, $to])->count(),
            'feedbacks' => MemberMatch::query()->where('user_id', $uid)->whereBetween('feedback_at', [$from, $to])->count(),
        ];
    }

    /** Ultima stella (degli ultimi 2 mesi) di un utente, per il badge sul profilo. */
    public function recentFor(int $userId): ?PlanetStar
    {
        return PlanetStar::query()->where('user_id', $userId)
            ->where('month', '>=', now()->subMonthsNoOverflow(2)->format('Y-m'))
            ->with('chapter')->orderByDesc('month')->first();
    }

    public function latestForChapter(int $chapterId): ?PlanetStar
    {
        return PlanetStar::query()->where('chapter_id', $chapterId)
            ->where('month', '>=', now()->subMonthsNoOverflow(2)->format('Y-m'))
            ->with('user.memberProfile')->orderByDesc('month')->first();
    }
}
