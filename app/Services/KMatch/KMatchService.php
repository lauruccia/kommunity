<?php

namespace App\Services\KMatch;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Enums\SubscriptionStatus;
use App\Models\MemberMatch;
use App\Models\MemberMatchRun;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\KMatchProposedNotification;
use App\Notifications\KMatchReminderNotification;
use App\Services\Features;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * K-Match: genera i match automatici, li notifica e ne gestisce il ciclo
 * di vita (promemoria, scadenza, sostituzione).
 *
 * Impostazioni dal feature flag `ai_matching` (Admin › Feature flags):
 *   min_score, per_run, max_open, expire_days, reminder_days ("7,14"),
 *   require_subscription (1/0), exclude_recent_days.
 */
class KMatchService
{
    public const FREQUENCY_DAYS = ['weekly' => 6, 'biweekly' => 13, 'monthly' => 27];

    public function __construct(private readonly KMatchScorer $scorer) {}

    public static function enabled(): bool
    {
        return Features::enabled('ai_matching');
    }

    /** @return array<string,mixed> */
    public function settings(): array
    {
        $s = Features::settings('ai_matching') ?? [];

        return [
            'min_score'            => (int) ($s['min_score'] ?? 50),
            'per_run'              => max(1, (int) ($s['per_run'] ?? 1)),
            'max_open'             => max(1, (int) ($s['max_open'] ?? 3)),
            'expire_days'          => max(1, (int) ($s['expire_days'] ?? 21)),
            'reminder_days'        => array_values(array_filter(array_map('intval', explode(',', (string) ($s['reminder_days'] ?? '7,14'))))),
            'require_subscription' => (bool) (int) ($s['require_subscription'] ?? 1),
            'exclude_recent_days'  => (int) ($s['exclude_recent_days'] ?? 180),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Calcolo settimanale
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Esegue un giro completo. Con $onlyUserId calcola solo per quell'utente
     * (usato per proporre subito un sostituto dopo un "non fa per me").
     */
    public function run(?int $onlyUserId = null, bool $respectFrequency = true): MemberMatchRun
    {
        $settings = $this->settings();
        $run = MemberMatchRun::query()->create(['started_at' => now()]);

        $snapshots = $this->snapshots($settings);
        $openCount = $this->openCounts();
        $lastProposed = $this->lastProposedAt();
        $excluded = $this->excludedPairs($settings);
        $createdThisRun = [];
        $pairs = 0;

        $seekers = $onlyUserId !== null
            ? array_filter($snapshots, fn ($s) => $s['user_id'] === $onlyUserId)
            : $snapshots;

        // Chi ha meno match aperti va servito per primo.
        uasort($seekers, fn ($x, $y) => ($openCount[$x['user_id']] ?? 0) <=> ($openCount[$y['user_id']] ?? 0));

        foreach ($seekers as $a) {
            $aId = $a['user_id'];

            if (($createdThisRun[$aId] ?? 0) >= $settings['per_run'] || ($openCount[$aId] ?? 0) >= $settings['max_open']) {
                continue;
            }
            if ($respectFrequency && ! $this->dueByFrequency($a, $lastProposed[$aId] ?? null)) {
                continue;
            }

            $best = null;
            foreach ($snapshots as $b) {
                $bId = $b['user_id'];
                if ($bId === $aId || isset($excluded[MemberMatch::pairKey($aId, $bId)])) {
                    continue;
                }
                if (($openCount[$bId] ?? 0) >= $settings['max_open']) {
                    continue;
                }
                if (! $this->compatibleScope($a, $b) || ! $this->compatibleScope($b, $a)) {
                    continue;
                }
                if ($a['main_profession_id'] && $a['main_profession_id'] === $b['main_profession_id']) {
                    continue; // stessa professione principale = concorrenti
                }

                $result = $this->scorer->score($a, $b);
                if ($result['score'] < $settings['min_score']) {
                    continue;
                }
                if ($best === null || $result['score'] > $best['result']['score']) {
                    $best = ['b' => $b, 'result' => $result];
                }
            }

            if ($best === null) {
                continue;
            }

            $bId = $best['b']['user_id'];
            $this->createPair($aId, $bId, $best['result'], 'auto');
            $excluded[MemberMatch::pairKey($aId, $bId)] = true;
            $openCount[$aId] = ($openCount[$aId] ?? 0) + 1;
            $openCount[$bId] = ($openCount[$bId] ?? 0) + 1;
            $createdThisRun[$aId] = ($createdThisRun[$aId] ?? 0) + 1;
            $createdThisRun[$bId] = ($createdThisRun[$bId] ?? 0) + 1;
            $pairs++;
        }

        $run->update([
            'finished_at'      => now(),
            'users_considered' => count($seekers),
            'pairs_created'    => $pairs,
            'notes'            => $onlyUserId ? 'Sostituto per utente #' . $onlyUserId : null,
        ]);

        return $run;
    }

    /**
     * Crea le due righe della coppia e notifica entrambi.
     *
     * @param  array{score:int, breakdown:array, reasons_a:array, reasons_b:array}  $result
     * @return array{0:MemberMatch,1:MemberMatch}
     */
    public function createPair(int $aId, int $bId, array $result, string $source = 'auto', ?int $createdBy = null): array
    {
        $expires = now()->addDays($this->settings()['expire_days']);
        $pairKey = MemberMatch::pairKey($aId, $bId);

        [$forA, $forB] = DB::transaction(function () use ($aId, $bId, $result, $source, $createdBy, $expires, $pairKey) {
            $common = [
                'pair_key' => $pairKey, 'score' => $result['score'], 'breakdown' => $result['breakdown'],
                'source' => $source, 'status' => MemberMatch::STATUS_PROPOSED, 'created_by' => $createdBy,
                'expires_at' => $expires,
            ];

            $forA = MemberMatch::query()->updateOrCreate(
                ['user_id' => $aId, 'matched_user_id' => $bId],
                $common + ['reasons' => $result['reasons_a']]
            );
            $forB = MemberMatch::query()->updateOrCreate(
                ['user_id' => $bId, 'matched_user_id' => $aId],
                $common + ['reasons' => $result['reasons_b']]
            );

            return [$forA, $forB];
        });

        foreach ([$forA, $forB] as $match) {
            $this->notify($match, new KMatchProposedNotification($match));
            $match->forceFill(['notified_at' => now()])->save();
        }

        return [$forA, $forB];
    }

    /** Match creato a mano dall'admin ("Match del concierge"). */
    public function createConciergePair(User $a, User $b, ?int $adminId): array
    {
        $settings = $this->settings();
        $snaps = $this->snapshots($settings, [$a->id, $b->id], ignoreEligibility: true);
        $result = (isset($snaps[$a->id], $snaps[$b->id]))
            ? $this->scorer->score($snaps[$a->id], $snaps[$b->id])
            : ['score' => 0, 'breakdown' => [], 'reasons_a' => [], 'reasons_b' => []];

        $concierge = ['key' => 'concierge', 'params' => []];
        array_unshift($result['reasons_a'], $concierge);
        array_unshift($result['reasons_b'], $concierge);

        return $this->createPair($a->id, $b->id, $result, 'concierge', $adminId);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Ciclo di vita: promemoria, scadenze, 1:1 completati
    // ─────────────────────────────────────────────────────────────────────

    /** @return array{reminded:int, expired:int, completed:int, replaced:int} */
    public function maintenance(): array
    {
        $settings = $this->settings();
        $stats = ['reminded' => 0, 'expired' => 0, 'completed' => 0, 'replaced' => 0];

        // 1. 1:1 collegati e completati → match completato + richiesta feedback
        MemberMatch::query()
            ->where('status', MemberMatch::STATUS_BOOKED)
            ->whereNotNull('one_to_one_request_id')
            ->whereHas('oneToOneRequest', fn ($q) => $q->where('status', OneToOneStatus::Completed->value))
            ->get()
            ->each(function (MemberMatch $m) use (&$stats): void {
                $m->update(['status' => MemberMatch::STATUS_COMPLETED]);
                if ($m->feedback_at === null) {
                    $this->notify($m, new KMatchReminderNotification($m, 'feedback'));
                }
                $stats['completed']++;
            });

        // 2. Promemoria ai giorni configurati (default 7 e 14) se nessuna azione
        foreach ($settings['reminder_days'] as $i => $day) {
            MemberMatch::query()
                ->open()
                ->where('reminder_count', $i)
                ->where('created_at', '<=', now()->subDays($day))
                ->with('matchedUser')
                ->get()
                ->each(function (MemberMatch $m) use (&$stats): void {
                    $this->notify($m, new KMatchReminderNotification($m, 'reminder'));
                    $m->forceFill(['reminded_at' => now(), 'reminder_count' => $m->reminder_count + 1])->save();
                    $stats['reminded']++;
                });
        }

        // 3. Scadenza: aperti oltre expires_at → scaduti, e subito un sostituto
        $expiredUsers = [];
        MemberMatch::query()
            ->open()
            ->where('expires_at', '<=', now())
            ->get()
            ->each(function (MemberMatch $m) use (&$stats, &$expiredUsers): void {
                $m->update(['status' => MemberMatch::STATUS_EXPIRED]);
                $expiredUsers[$m->user_id] = true;
                $stats['expired']++;
            });

        foreach (array_keys($expiredUsers) as $userId) {
            $stats['replaced'] += $this->run($userId, respectFrequency: false)->pairs_created;
        }

        return $stats;
    }

    /** Azioni dell'utente sul match: aggiorna anche la riga gemella. */
    public function markSeen(MemberMatch $match): void
    {
        if ($match->status === MemberMatch::STATUS_PROPOSED) {
            $match->update(['status' => MemberMatch::STATUS_SEEN, 'seen_at' => now()]);
        }
    }

    public function markContacted(MemberMatch $match): void
    {
        foreach ([$match, $match->twin()] as $m) {
            if ($m && in_array($m->status, MemberMatch::OPEN_STATUSES, true)) {
                $m->update(['status' => MemberMatch::STATUS_CONTACTED, 'responded_at' => $m->responded_at ?? now()]);
            }
        }
    }

    public function linkOneToOne(MemberMatch $match, int $oneToOneRequestId): void
    {
        foreach ([$match, $match->twin()] as $m) {
            if ($m && ! in_array($m->status, [MemberMatch::STATUS_COMPLETED, MemberMatch::STATUS_DECLINED], true)) {
                $m->update([
                    'status' => MemberMatch::STATUS_BOOKED,
                    'one_to_one_request_id' => $oneToOneRequestId,
                    'responded_at' => $m->responded_at ?? now(),
                ]);
            }
        }
    }

    /** "Non fa per me": chiude il match per chi rifiuta e propone subito un altro. */
    public function decline(MemberMatch $match, string $reason): int
    {
        $match->update([
            'status' => MemberMatch::STATUS_DECLINED,
            'decline_reason' => $reason,
            'responded_at' => now(),
        ]);

        // L'altra persona non riceve notifiche di rifiuto: il suo match resta
        // aperto finché scade, ma non viene conteggiato come "contattato".
        return $this->run($match->user_id, respectFrequency: false)->pairs_created;
    }

    /** @param array{rating:int, opportunity:?bool, note:?string, another:bool} $data */
    public function saveFeedback(MemberMatch $match, array $data): int
    {
        $match->update([
            'feedback_rating'      => $data['rating'],
            'feedback_opportunity' => $data['opportunity'],
            'feedback_note'        => $data['note'],
            'feedback_at'          => now(),
        ]);

        return $data['another'] ? $this->run($match->user_id, respectFrequency: false)->pairs_created : 0;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Dati
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Snapshot dei profili idonei, indicizzati per user_id.
     *
     * @param  array<int>|null  $onlyUserIds
     * @return array<int,array<string,mixed>>
     */
    public function snapshots(array $settings, ?array $onlyUserIds = null, bool $ignoreEligibility = false): array
    {
        $query = MemberProfile::query()
            ->with([
                'user:id,name,email_verified_at,last_seen_at',
                'professions:id,name',
                'professionsOfInterest:id',
                'companyInterestTypes:id,name',
                'categories:id',
                'sector:id,name',
                'city:id,name',
                'region:id,name',
            ]);

        if ($onlyUserIds !== null) {
            $query->whereIn('user_id', $onlyUserIds);
        }

        if (! $ignoreEligibility) {
            $query->where('is_active', true)
                ->where('is_visible_in_directory', true)
                ->where('onboarding_completed', true)
                ->where('match_enabled', true)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', MemberProfileStatus::Active->value))
                ->whereHas('user', fn ($q) => $q->whereNotNull('email_verified_at'));

            if ($settings['require_subscription']) {
                $query->whereHas('user.subscriptions', fn ($q) => $q
                    ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Trial->value])
                    ->where(fn ($q2) => $q2->whereNull('ends_at')->orWhere('ends_at', '>=', now())));
            }
        }

        $profiles = $query->get();
        $userIds = $profiles->pluck('user_id')->all();

        $chapters = DB::table('chapter_members')
            ->whereIn('user_id', $userIds)
            ->where('status', 'active')
            ->get(['user_id', 'chapter_id'])
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->pluck('chapter_id')->map(fn ($v) => (int) $v)->all());

        $completed = DB::table('one_to_one_requests')
            ->where('status', OneToOneStatus::Completed->value)
            ->where(fn ($q) => $q->whereIn('requester_id', $userIds)->orWhereIn('recipient_id', $userIds))
            ->get(['requester_id', 'recipient_id'])
            ->flatMap(fn ($r) => [(int) $r->requester_id, (int) $r->recipient_id])
            ->countBy()
            ->all();

        $ratings = ! Schema::hasTable('one_to_one_references') ? [] : DB::table('one_to_one_references')
            ->whereIn('recipient_id', $userIds)
            ->whereNotNull('rating')
            ->groupBy('recipient_id')
            ->selectRaw('recipient_id, AVG(rating) as avg_rating')
            ->pluck('avg_rating', 'recipient_id')
            ->all();

        $out = [];
        foreach ($profiles as $p) {
            $uid = (int) $p->user_id;
            $filled = array_filter([
                $p->avatar, $p->bio ?: $p->short_bio, $p->services, $p->city_id,
                $p->professions->isNotEmpty() ? 1 : null, $p->professionsOfInterest->isNotEmpty() ? 1 : null,
            ]);

            $out[$uid] = [
                'user_id'              => $uid,
                'main_profession_id'   => $p->profession_id ? (int) $p->profession_id : null,
                'profession_ids'       => $p->professions->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'profession_names'     => $p->professions->pluck('name', 'id')->all(),
                'interest_ids'         => $p->professionsOfInterest->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'client_type_ids'      => $p->companyInterestTypes->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'client_type_names'    => $p->companyInterestTypes->pluck('name', 'id')->all(),
                'category_ids'         => $p->categories->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'sector_id'            => $p->sector_id ? (int) $p->sector_id : null,
                'sector_name'          => $p->sector?->name,
                'city_id'              => $p->city_id ? (int) $p->city_id : null,
                'city_name'            => $p->city?->name,
                'region_id'            => $p->region_id ? (int) $p->region_id : null,
                'region_name'          => $p->region?->name,
                'chapter_ids'          => $chapters[$uid] ?? array_filter([(int) $p->active_chapter_id]),
                'scope'                => $p->match_scope ?: 'italy',
                'frequency'            => $p->match_frequency ?: 'weekly',
                'goals'                => (string) $p->networking_goals,
                'offer'                => trim(implode(' ', [(string) $p->services, (string) $p->skills, (string) $p->short_bio, (string) $p->company_name])),
                'completeness'         => count($filled) / 6,
                'active_recently'      => $p->user?->last_seen_at !== null && $p->user->last_seen_at->gte(now()->subDays(30)),
                'completed_one_to_ones'=> $completed[$uid] ?? 0,
                'avg_rating'           => isset($ratings[$uid]) ? (float) $ratings[$uid] : null,
            ];
        }

        return $out;
    }

    /** @return array<int,int> user_id => match aperti */
    private function openCounts(): array
    {
        return MemberMatch::query()->open()
            ->selectRaw('user_id, COUNT(*) as c')->groupBy('user_id')
            ->pluck('c', 'user_id')->map(fn ($v) => (int) $v)->all();
    }

    /** @return array<int,Carbon> */
    private function lastProposedAt(): array
    {
        return MemberMatch::query()
            ->selectRaw('user_id, MAX(created_at) as last_at')->groupBy('user_id')
            ->pluck('last_at', 'user_id')->map(fn ($v) => Carbon::parse($v))->all();
    }

    /** Coppie da non riproporre: già abbinate o con un 1:1 recente. */
    private function excludedPairs(array $settings): array
    {
        $excluded = [];
        MemberMatch::query()->distinct()->pluck('pair_key')->each(function ($k) use (&$excluded): void {
            $excluded[$k] = true;
        });

        DB::table('one_to_one_requests')
            ->where('created_at', '>=', now()->subDays($settings['exclude_recent_days']))
            ->get(['requester_id', 'recipient_id'])
            ->each(function ($r) use (&$excluded): void {
                $excluded[MemberMatch::pairKey((int) $r->requester_id, (int) $r->recipient_id)] = true;
            });

        return $excluded;
    }

    private function dueByFrequency(array $snap, ?Carbon $last): bool
    {
        if ($last === null) {
            return true;
        }
        $days = self::FREQUENCY_DAYS[$snap['frequency']] ?? 6;

        return $last->lte(now()->subDays($days));
    }

    private function compatibleScope(array $a, array $b): bool
    {
        return match ($a['scope']) {
            'planet' => (bool) array_intersect($a['chapter_ids'], $b['chapter_ids']),
            'region' => $a['region_id'] !== null && $a['region_id'] === $b['region_id'],
            default  => true,
        };
    }

    private function notify(MemberMatch $match, $notification): void
    {
        try {
            $user = $match->user ?? User::find($match->user_id);
            if ($user) {
                if ($user->locale) {
                    $notification->locale($user->locale);
                }
                $user->notify($notification);
            }
        } catch (\Throwable $e) {
            Log::warning('K-Match: notifica non inviata', ['match' => $match->id, 'error' => $e->getMessage()]);
        }
    }
}
