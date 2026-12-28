<?php

namespace App\Services;

use App\Enums\OneToOneStatus;
use App\Models\ChapterMember;
use App\Models\Event;
use App\Models\MemberMatch;
use App\Models\OneToOneRequest;
use App\Models\OpportunityPost;
use App\Models\User;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use App\Services\KMatch\MemberNetwork;
use App\Services\KMatch\ReturnFavor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contenuti per il riepilogo settimanale del Pianeta (flag weekly_digest)
 * e per il messaggio di riattivazione dei membri silenziosi (flag member_reactivation).
 *
 * Tutto è calcolato per un singolo utente, sul suo Pianeta attivo.
 */
class PlanetDigest
{
    public const DAYS = 7;
    public const EVENT_DAYS = 21;

    /** Un'istanza sola per tutti i riepiloghi: chi conosce chi si calcola una volta. */
    private ?KMatchService $kmatch = null;

    /**
     * @return array{planet: ?string, new_members: Collection, board: Collection, events: Collection, unread: Collection, unread_total: int, open_matches: int, network: Collection, favors: int}
     */
    public function forUser(User $user, int $days = self::DAYS): array
    {
        $since = now()->subDays($days);
        $planetId = $user->memberProfile?->active_chapter_id;

        return [
            'planet'       => $planetId ? DB::table('chapters')->where('id', $planetId)->value('name') : null,
            'new_members'  => $planetId ? $this->newMembers($user, $planetId, $since) : collect(),
            'board'        => $planetId ? $this->boardForUser($user, $planetId, $since) : collect(),
            'events'       => $this->upcomingEvents($user),
            'unread'       => $unread = $this->unreadBySender($user),
            'unread_total' => (int) $unread->sum('count'),
            'open_matches' => $this->openMatches($user),
            'favors'       => $this->openFavors($user),
            'network'      => $this->networkGrowth($user, $since),
        ];
    }

    public function isEmpty(array $digest): bool
    {
        return $digest['new_members']->isEmpty()
            && $digest['board']->isEmpty()
            && $digest['events']->isEmpty()
            && $digest['network']->isEmpty()
            && $digest['unread_total'] === 0;
    }

    /** Nuovi membri del Pianeta (entrati nel periodo), escluso l'utente. */
    public function newMembers(User $user, int $planetId, $since, int $limit = 6): Collection
    {
        return ChapterMember::query()
            ->where('chapter_id', $planetId)
            ->where('status', 'active')
            ->where('user_id', '!=', $user->id)
            ->where(fn ($q) => $q->where('joined_at', '>=', $since)
                ->orWhere(fn ($q2) => $q2->whereNull('joined_at')->where('created_at', '>=', $since)))
            ->with('user:id,name', 'user.memberProfile:id,user_id,company_name,profession_other', 'user.memberProfile.professions:id,name', 'user.memberOnepage:id,user_id,slug')
            ->latest('joined_at')
            ->limit($limit)
            ->get()
            ->filter(fn ($m) => $m->user !== null)
            ->map(fn ($m) => (object) [
                'name'       => $m->user->name,
                'profession' => $m->user->memberProfile?->professions->first()?->name ?? $m->user->memberProfile?->profession_other,
                'company'    => $m->user->memberProfile?->company_name,
                'url'        => $m->user->memberOnepage?->slug ? route('members.show', $m->user->memberOnepage->slug) : route('directory.index'),
            ])
            ->values();
    }

    /**
     * Annunci aperti della bacheca pubblicati nel periodo, dai più adatti all'utente:
     * "Cerco" che citano la sua professione o i suoi servizi, "Offro" che toccano i suoi obiettivi.
     */
    public function boardForUser(User $user, int $planetId, $since, int $limit = 4): Collection
    {
        if (! Features::enabled('opportunity_board') || ! Schema::hasTable('opportunity_posts')) {
            return collect();
        }

        $posts = OpportunityPost::query()
            ->open()
            ->where('chapter_id', $planetId)
            ->where('user_id', '!=', $user->id)
            ->where('created_at', '>=', $since)
            ->with('user:id,name')
            ->latest()
            ->limit(40)
            ->get();

        if ($posts->isEmpty()) {
            return collect();
        }

        $profile = $user->memberProfile;
        $scorer = app(KMatchScorer::class);
        $offerWords = $scorer->tokens(trim(implode(' ', [
            $profile?->professions()->pluck('name')->implode(' '),
            (string) $profile?->services, (string) $profile?->skills, (string) $profile?->profession_other,
        ])));
        $goalWords = $scorer->tokens((string) $profile?->networking_goals . ' ' . (string) $profile?->match_goal);

        return $posts
            ->map(function (OpportunityPost $p) use ($scorer, $offerWords, $goalWords) {
                $words = $scorer->tokens($p->title . ' ' . $p->body);
                $hits = $p->type === OpportunityPost::SEEK
                    ? count(array_intersect($words, $offerWords))
                    : count(array_intersect($words, $goalWords));
                $p->setAttribute('fit', $hits);

                return $p;
            })
            ->sortByDesc(fn ($p) => [$p->fit, $p->created_at->timestamp])
            ->take($limit)
            ->values();
    }

    /** Prossimi eventi visibili all'utente (non annullati), entro 3 settimane. */
    public function upcomingEvents(User $user, int $limit = 3): Collection
    {
        $planetId = $user->memberProfile?->active_chapter_id;
        $professionIds = $user->memberProfile?->professions()->pluck('professions.id')->all() ?? [];
        $roleIds = $user->roles()->pluck('roles.id')->all();
        $isAdmin = $user->hasAnyRole(['super-admin', 'admin-community']);

        return Event::query()
            ->with(['targetPlanets', 'targetProfessions', 'targetRoles'])
            ->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->whereBetween('starts_at', [now(), now()->addDays(self::EVENT_DAYS)])
            ->orderBy('starts_at')
            ->limit(30)
            ->get()
            ->filter(fn (Event $e) => $isAdmin || $e->isVisibleTo($user, $planetId, $professionIds, $roleIds))
            ->take($limit)
            ->values();
    }

    /**
     * Messaggi privati non letti, raggruppati per mittente.
     *
     * @return Collection<int, object{name:string, count:int, url:string}>
     */
    public function unreadBySender(User $user): Collection
    {
        return DB::table('messages as m')
            ->join('conversation_participants as cp', function ($j) use ($user) {
                $j->on('cp.conversation_id', '=', 'm.conversation_id')->where('cp.user_id', '=', $user->id);
            })
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.user_id', '!=', $user->id)
            ->where(fn ($q) => $q->whereNull('cp.last_read_at')->orWhereColumn('m.created_at', '>', 'cp.last_read_at'))
            ->groupBy('m.conversation_id', 'u.name')
            ->selectRaw('m.conversation_id, u.name, COUNT(*) as c, MAX(m.created_at) as last_at')
            ->orderByDesc('last_at')
            ->limit(10)
            ->get()
            ->map(fn ($r) => (object) [
                'name'  => $r->name,
                'count' => (int) $r->c,
                'url'   => route('conversations.show', $r->conversation_id),
            ]);
    }

    /**
     * "La tua rete è cresciuta": chi ho incontrato nel periodo e quante persone può presentarmi.
     *
     * @return Collection<int, object{name:string, count:int, url:string}>
     */
    public function networkGrowth(User $user, $since, int $limit = 3): Collection
    {
        if (! KMatchService::enabled($user) || ! Features::isOn(MemberNetwork::GROWTH_FLAG) || ! Features::allows(MemberNetwork::GROWTH_FLAG, $user)) {
            return collect();
        }
        $this->kmatch ??= app(KMatchService::class);

        return OneToOneRequest::query()->where('status', OneToOneStatus::Completed->value)->where('completed_at', '>=', $since)
            ->where(fn ($q) => $q->where('requester_id', $user->id)->orWhere('recipient_id', $user->id))
            ->with(['requester:id,name', 'recipient:id,name'])->latest('completed_at')->get()
            ->map(function (OneToOneRequest $oto) use ($user): ?object {
                $other = (int) $oto->requester_id === (int) $user->id ? $oto->recipient : $oto->requester;
                $count = $other ? count($this->kmatch->reachableThrough((int) $user->id, (int) $other->id)) : 0;

                return $count > 0 ? (object) ['name' => $other->name, 'count' => $count, 'url' => route('one-to-ones.show', $oto) . '#rete'] : null;
            })
            ->filter()->unique('name')->take($limit)->values();
    }

    /** Favori da ricambiare (flag kmatch_favors). */
    public function openFavors(User $user): int
    {
        if (! KMatchService::enabled($user) || ! ReturnFavor::enabled() || ! Features::allows(ReturnFavor::FLAG, $user)) {
            return 0;
        }

        return app(ReturnFavor::class)->owed((int) $user->id)->count();
    }

    /** Match K-Match ancora da vedere o da contattare. */
    public function openMatches(User $user): int
    {
        if (! KMatchService::enabled($user) || ! Schema::hasTable('member_matches')) {
            return 0;
        }

        return MemberMatch::query()->where('user_id', $user->id)->open()->count();
    }
}
