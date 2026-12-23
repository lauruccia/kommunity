<?php

namespace App\Services;

use App\Enums\MemberProfileStatus;
use App\Models\Chapter;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\LeaderInactiveMemberNotification;
use App\Notifications\ReactivationNudgeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Riattivazione dei membri silenziosi (flag member_reactivation).
 *
 * - Dopo "member_days" (30) giorni senza accessi il membro riceve un messaggio gentile
 *   con 3 cose concrete che lo aspettano (match, annunci per lui, prossimo evento).
 * - Dopo "leader_days" (60) giorni i leader del suo Pianeta ricevono un avviso con
 *   il pulsante "Scrivigli".
 * Ognuno dei due messaggi parte una sola volta per periodo di silenzio: se il membro
 * torna e poi sparisce di nuovo, si riparte da capo.
 */
class MemberReactivation
{
    public function __construct(private readonly PlanetDigest $digest) {}

    public static function enabled(): bool
    {
        return Features::enabled('member_reactivation');
    }

    public function memberDays(): int
    {
        return max(7, (int) (Features::settings('member_reactivation')['member_days'] ?? 30));
    }

    public function leaderDays(): int
    {
        return max($this->memberDays() + 1, (int) (Features::settings('member_reactivation')['leader_days'] ?? 60));
    }

    /** @return array{members:int, leaders:int} */
    public function run(?int $onlyUserId = null): array
    {
        $stats = ['members' => 0, 'leaders' => 0];
        $forLeaders = []; // chapter_id => [ [id, name, days], ... ]
        if (! Schema::hasColumn('member_profiles', 'reactivation_nudged_at')) {
            return $stats;
        }

        $memberLimit = now()->subDays($this->memberDays());
        $leaderLimit = now()->subDays($this->leaderDays());
        // Profilo da completare: ci pensano i promemoria dedicati, niente doppio messaggio.
        $skipIncomplete = ProfileReminders::enabled();

        MemberProfile::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', MemberProfileStatus::Active->value))
            ->whereHas('user', fn ($q) => $q->whereNotNull('email_verified_at')
                ->whereRaw('COALESCE(last_seen_at, created_at) < ?', [$memberLimit]))
            ->when($onlyUserId, fn ($q) => $q->where('user_id', $onlyUserId))
            ->with('user')
            ->chunkById(100, function ($profiles) use (&$stats, &$forLeaders, $leaderLimit, $skipIncomplete): void {
                foreach ($profiles as $profile) {
                    $user = $profile->user;
                    $lastSeen = $user->last_seen_at ?? $user->created_at;

                    try {
                        // 1. Messaggio al membro (una volta per periodo di silenzio)
                        if (! ($skipIncomplete && ! $profile->onboarding_completed)
                            && (! $profile->reactivation_nudged_at || $profile->reactivation_nudged_at->lt($lastSeen))) {
                            $this->nudgeMember($user, (int) $lastSeen->diffInDays(now()));
                            $profile->forceFill(['reactivation_nudged_at' => now()])->saveQuietly();
                            $stats['members']++;
                        }

                        // 2. Avviso ai leader del Pianeta (raccolto e mandato in un'unica email per leader)
                        if ($lastSeen->lt($leaderLimit)
                            && (! $profile->leader_alerted_at || $profile->leader_alerted_at->lt($lastSeen))
                            && $profile->active_chapter_id) {
                            $forLeaders[(int) $profile->active_chapter_id][] = [
                                'id' => $user->id, 'name' => $user->name, 'days' => (int) $lastSeen->diffInDays(now()),
                            ];
                            $profile->forceFill(['leader_alerted_at' => now()])->saveQuietly();
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Riattivazione: invio non riuscito', ['user' => $user->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        // Un solo avviso per leader e per Pianeta, con tutti i membri fermi.
        foreach ($forLeaders as $chapterId => $members) {
            try {
                usort($members, fn ($a, $b) => $b['days'] <=> $a['days']);
                $stats['leaders'] += $this->alertLeaders($chapterId, $members);
            } catch (\Throwable $e) {
                Log::warning('Riattivazione: avviso leader non inviato', ['chapter' => $chapterId, 'error' => $e->getMessage()]);
            }
        }

        return $stats;
    }

    /** Le 3 cose concrete che aspettano il membro. */
    public function highlights(User $user): array
    {
        $planetId = $user->memberProfile?->active_chapter_id;
        $board = $planetId ? $this->digest->boardForUser($user, $planetId, now()->subDays(30), 1) : collect();
        $event = $this->digest->upcomingEvents($user, 1)->first();
        $locale = $user->locale ?: config('app.locale');

        return [
            'open_matches' => $this->digest->openMatches($user),
            'unread'       => (int) $this->digest->unreadBySender($user)->sum('count'),
            'board_title'  => $board->first()?->title,
            'board_count'  => $planetId && Features::enabled('opportunity_board') && Schema::hasTable('opportunity_posts')
                ? DB::table('opportunity_posts')->where('chapter_id', $planetId)->whereNull('closed_at')
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->where('user_id', '!=', $user->id)->count()
                : 0,
            'event_title'  => $event?->title,
            'event_date'   => $event?->starts_at->copy()->locale($locale)->translatedFormat('j F'),
            'event_url'    => $event ? route('events.show', $event) : null,
        ];
    }

    private function nudgeMember(User $user, int $days): void
    {
        $locale = $user->locale ?: config('app.locale');
        $user->notify((new ReactivationNudgeNotification($this->highlights($user), $days))->locale($locale));
    }

    /** @param array<int, array{id:int, name:string, days:int}> $members */
    private function alertLeaders(int $chapterId, array $members): int
    {
        $chapter = Chapter::query()->find($chapterId);
        if (! $chapter) {
            return 0;
        }

        $leaderIds = array_filter([(int) $chapter->leader_id]);
        if (Schema::hasTable('chapter_leaders')) {
            $leaderIds = array_merge($leaderIds, DB::table('chapter_leaders')->where('chapter_id', $chapterId)->pluck('user_id')->map(fn ($v) => (int) $v)->all());
        }

        $sent = 0;
        foreach (User::query()->whereIn('id', array_unique($leaderIds))->get() as $leader) {
            $list = array_values(array_filter($members, fn ($m) => $m['id'] !== $leader->id));
            if ($list === []) {
                continue;
            }
            $locale = $leader->locale ?: config('app.locale');
            $leader->notify((new LeaderInactiveMemberNotification($list, $chapter->name))->locale($locale));
            $sent++;
        }

        return $sent;
    }
}
