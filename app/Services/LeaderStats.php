<?php

namespace App\Services;

use App\Enums\EventAttendanceStatus;
use App\Models\ChapterMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Statistiche per i leader di Pianeta (flag leader_stats).
 *
 * Per ogni membro attivo del Pianeta: ultimo accesso, One-to-One, referenze date,
 * presenze agli eventi, messaggi in chat Pianeta, annunci in bacheca (ultimi 90 giorni)
 * e data dell'ultima azione. Stato:
 *  - new:     entrato da meno di 30 giorni
 *  - active:  ultima azione entro "quiet_days" (30)
 *  - slowing: ultima azione tra quiet_days e stopped_days (30-60 giorni)
 *  - stopped: nessuna azione da più di stopped_days (60) giorni, o mai
 * "Da ricontattare" = slowing + stopped + nuovi ancora senza nessuna azione dopo 14 giorni.
 */
class LeaderStats
{
    public const WINDOW_DAYS = 90;
    public const NEW_DAYS = 30;

    public function quietDays(): int
    {
        return max(7, (int) (Features::settings('leader_stats')['quiet_days'] ?? 30));
    }

    public function stoppedDays(): int
    {
        return max($this->quietDays() + 1, (int) (Features::settings('leader_stats')['stopped_days'] ?? 60));
    }

    /**
     * @return array{members: Collection, kpis: array<string,int>}
     */
    public function forChapter(int $chapterId): array
    {
        $since = now()->subDays(self::WINDOW_DAYS);
        $month = now()->subDays(30);

        $memberships = ChapterMember::query()
            ->where('chapter_id', $chapterId)
            ->where('status', 'active')
            ->with('user:id,name,email,last_seen_at,created_at', 'memberProfile:id,user_id,avatar,logo,company_name,whatsapp_number,allow_whatsapp_contact')
            ->get()
            ->filter(fn ($m) => $m->user !== null);

        $ids = $memberships->pluck('user_id')->all();
        if (empty($ids)) {
            return ['members' => collect(), 'kpis' => $this->emptyKpis()];
        }

        // One-to-One (come richiedente o destinatario)
        $oto = DB::table('one_to_one_requests')
            ->where('created_at', '>=', $since)
            ->where(fn ($q) => $q->whereIn('requester_id', $ids)->orWhereIn('recipient_id', $ids))
            ->get(['requester_id', 'recipient_id', 'status', 'created_at']);
        $otoCount = [];
        $otoDone = [];
        $otoLast = [];
        $otoMonth = 0;
        foreach ($oto as $r) {
            if (Carbon::parse($r->created_at)->gte($month)) {
                $otoMonth++;
            }
            foreach ([$r->requester_id, $r->recipient_id] as $uid) {
                if (! in_array($uid, $ids)) {
                    continue;
                }
                $otoCount[$uid] = ($otoCount[$uid] ?? 0) + 1;
                if ($r->status === 'completed') {
                    $otoDone[$uid] = ($otoDone[$uid] ?? 0) + 1;
                }
                $otoLast[$uid] = max($otoLast[$uid] ?? '', (string) $r->created_at);
            }
        }

        // Referenze date
        $refs = DB::table('referrals')->whereIn('sender_id', $ids)->where('created_at', '>=', $since)
            ->groupBy('sender_id')
            ->selectRaw('sender_id as uid, COUNT(*) as n, MAX(created_at) as last_at, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as month_n', [$month])
            ->get()->keyBy('uid');

        // Presenze agli eventi passati (check-in, oppure "Parteciperò" se il check-in non è in uso)
        $hasCheckin = Schema::hasColumn('event_registrations', 'checked_in_at');
        $events = DB::table('event_registrations as r')
            ->join('events as e', 'e.id', '=', 'r.event_id')
            ->whereIn('r.user_id', $ids)
            ->where('e.status', '!=', 'cancelled')
            ->whereBetween('e.starts_at', [$since, now()])
            ->where(function ($q) use ($hasCheckin) {
                $q->whereIn('r.status', EventAttendanceStatus::attendingValues());
                if ($hasCheckin) {
                    $q->orWhereNotNull('r.checked_in_at');
                }
            })
            ->groupBy('r.user_id')
            ->selectRaw('r.user_id as uid, COUNT(*) as n, MAX(e.starts_at) as last_at'
                . ($hasCheckin ? ', SUM(CASE WHEN r.checked_in_at IS NOT NULL THEN 1 ELSE 0 END) as checked' : ', 0 as checked'))
            ->get()->keyBy('uid');

        // Chat del Pianeta
        $chat = Schema::hasTable('planet_chat_messages')
            ? DB::table('planet_chat_messages')->where('chapter_id', $chapterId)->whereIn('user_id', $ids)->where('created_at', '>=', $since)
                ->groupBy('user_id')->selectRaw('user_id as uid, COUNT(*) as n, MAX(created_at) as last_at')->get()->keyBy('uid')
            : collect();

        // Bacheca opportunità
        $board = Schema::hasTable('opportunity_posts')
            ? DB::table('opportunity_posts')->where('chapter_id', $chapterId)->whereIn('user_id', $ids)->where('created_at', '>=', $since)
                ->groupBy('user_id')->selectRaw('user_id as uid, COUNT(*) as n, MAX(created_at) as last_at')->get()->keyBy('uid')
            : collect();

        // Messaggi privati inviati (solo la data, mai il contenuto)
        $msgs = DB::table('messages')->whereIn('user_id', $ids)->where('created_at', '>=', $since)
            ->groupBy('user_id')->selectRaw('user_id as uid, MAX(created_at) as last_at')->get()->keyBy('uid');

        $quiet = $this->quietDays();
        $stopped = $this->stoppedDays();

        $members = $memberships->map(function ($m) use ($otoCount, $otoDone, $otoLast, $refs, $events, $chat, $board, $msgs, $quiet, $stopped) {
            $uid = $m->user_id;
            $dates = array_filter([
                $otoLast[$uid] ?? null,
                $refs[$uid]->last_at ?? null,
                $events[$uid]->last_at ?? null,
                $chat[$uid]->last_at ?? null,
                $board[$uid]->last_at ?? null,
                $msgs[$uid]->last_at ?? null,
            ]);
            $lastAction = $dates ? Carbon::parse(max($dates)) : null;
            $joined = $m->joined_at ?? $m->created_at ?? $m->user->created_at;
            $daysIdle = $lastAction ? (int) $lastAction->diffInDays(now()) : null;
            $isNew = $joined && $joined->gte(now()->subDays(self::NEW_DAYS));

            $status = match (true) {
                $isNew => 'new',
                $daysIdle !== null && $daysIdle <= $quiet => 'active',
                $daysIdle !== null && $daysIdle <= $stopped => 'slowing',
                default => 'stopped',
            };

            $recontact = in_array($status, ['slowing', 'stopped'], true)
                || ($status === 'new' && $lastAction === null && $joined && $joined->lte(now()->subDays(14)));

            return (object) [
                'user' => $m->user,
                'profile' => $m->memberProfile,
                'joined_at' => $joined,
                'last_seen_at' => $m->user->last_seen_at,
                'last_action_at' => $lastAction,
                'days_idle' => $daysIdle,
                'one_to_ones' => $otoCount[$uid] ?? 0,
                'one_to_ones_done' => $otoDone[$uid] ?? 0,
                'referrals' => (int) ($refs[$uid]->n ?? 0),
                'events' => (int) ($events[$uid]->n ?? 0),
                'chat' => (int) ($chat[$uid]->n ?? 0),
                'board' => (int) ($board[$uid]->n ?? 0),
                'status' => $status,
                'recontact' => $recontact,
                'reason' => $this->reason($status, $lastAction, $daysIdle, $m->user->last_seen_at, $otoCount[$uid] ?? 0),
            ];
        })->sortBy(fn ($x) => [
            ['stopped' => 0, 'slowing' => 1, 'new' => 2, 'active' => 3][$x->status],
            -($x->days_idle ?? 9999),
            mb_strtolower($x->user->name),
        ])->values();

        $total = $members->count();
        $active = $members->whereIn('status', ['active'])->count()
            + $members->where('status', 'new')->whereNotNull('last_action_at')->count();

        return [
            'members' => $members,
            'kpis' => [
                'members' => $total,
                'active' => $active,
                'active_pct' => $total ? (int) round($active / $total * 100) : 0,
                'recontact' => $members->where('recontact', true)->count(),
                'oto_month' => $otoMonth,
                'refs_month' => (int) $refs->sum('month_n'),
                'event_presences' => (int) $events->sum('n'),
                'checked' => (int) $events->sum('checked'),
            ],
        ];
    }

    private function reason(string $status, ?Carbon $lastAction, ?int $daysIdle, $lastSeen, int $oto): ?string
    {
        if ($status === 'active' || ($status === 'new' && $lastAction !== null)) {
            return null;
        }
        if ($lastAction === null) {
            return $lastSeen
                ? __('leader_stats.reason_never_seen', ['date' => Carbon::parse($lastSeen)->diffForHumans()])
                : __('leader_stats.reason_never');
        }
        if ($oto === 0) {
            return __('leader_stats.reason_no_oto', ['days' => $daysIdle]);
        }

        return __('leader_stats.reason_idle', ['days' => $daysIdle]);
    }

    private function emptyKpis(): array
    {
        return ['members' => 0, 'active' => 0, 'active_pct' => 0, 'recontact' => 0, 'oto_month' => 0, 'refs_month' => 0, 'event_presences' => 0, 'checked' => 0];
    }
}
