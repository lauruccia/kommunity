<?php

namespace App\Services;

use App\Enums\OneToOneStatus;
use App\Models\MemberMatch;
use App\Models\User;
use App\Services\KMatch\KMatchReliability;
use App\Services\KMatch\KMatchService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Numeri del mese per l'email "Il tuo mese". */
class MonthlyRecap
{
    /** @return array<string,int|null> */
    public function stats(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        $uid = $user->id;
        $kmatch = KMatchService::enabled($user);

        $oneToOnes = DB::table('one_to_one_requests')
            ->where('status', OneToOneStatus::Completed->value)
            ->where(fn ($q) => $q->where('requester_id', $uid)->orWhere('recipient_id', $uid))
            ->whereBetween(DB::raw('COALESCE(requested_at, updated_at)'), [$from, $to])
            ->count();

        $given = $received = 0;
        if (Schema::hasTable('referrals')) {
            $given = DB::table('referrals')->where('sender_id', $uid)->whereBetween('created_at', [$from, $to])->count();
            $received = DB::table('referrals')->where('recipient_id', $uid)->whereBetween('created_at', [$from, $to])->count();
        }

        $toAnswer = DB::table('one_to_one_requests')
            ->where('recipient_id', $uid)
            ->whereIn('status', [OneToOneStatus::Pending->value, OneToOneStatus::Rescheduled->value])
            ->count();

        return [
            'one_to_ones'     => $oneToOnes,
            'referrals_given' => $given,
            'referrals_recv'  => $received,
            'matches'         => $kmatch ? MemberMatch::query()->where('user_id', $uid)->whereBetween('created_at', [$from, $to])->count() : null,
            'open_matches'    => $kmatch ? MemberMatch::query()->where('user_id', $uid)->open()->count() : null,
            'reliability'     => $kmatch ? app(KMatchReliability::class)->forUser($uid)['score'] : null,
            'to_answer'       => $toAnswer,
        ];
    }

    /** Il consiglio principale del mese, in base a cosa manca. */
    public function tip(array $stats): string
    {
        return match (true) {
            ($stats['to_answer'] ?? 0) > 0 => 'tip_answer',
            ($stats['open_matches'] ?? 0) > 0 => 'tip_matches',
            $stats['one_to_ones'] === 0 => 'tip_one_to_one',
            $stats['referrals_given'] === 0 => 'tip_referral',
            default => 'tip_great',
        };
    }
}
