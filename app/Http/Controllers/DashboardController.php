<?php

namespace App\Http\Controllers;

use App\Enums\OneToOneStatus;
use App\Models\ChapterMember;
use App\Models\Conversation;
use App\Models\PlanetChatMessage;
use App\Models\Event;
use App\Models\OneToOneRequest;
use App\Models\Referral;
use App\Services\Features;
use App\Services\KMatch\QuickSetup;
use App\Services\MemberAnalyticsService;
use App\Services\NextMove;
use App\Services\ProfileCompletionService;
use App\Services\ProfileEssentials;
use App\Support\PlanAbilities;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user()->load([
            'memberProfile.city',
            'memberProfile.region',
            'memberProfile.chapter',
            'memberProfile.category',
            'memberProfile.professions',
            'memberOnepage',
        ]);

        $conversationIds = Conversation::query()
            ->whereHas('participants', fn ($query) => $query->where('users.id', $user->id))
            ->pluck('id');

        // ── Wizard onboarding ────────────────────────────────────────────────
        // Il wizard NON va mostrato se:
        //   a) onboarding_completed è già true, OPPURE
        //   b) il profilo ha già i 3 campi obbligatori (professione + città + telefono)
        //      → capita per utenti attivati dall'admin o che hanno già compilato il profilo
        //      → in quel caso salviamo subito onboarding_completed=true per non ripeterlo
        $mp = $user->memberProfile;
        $alreadyComplete = ProfileEssentials::isComplete($mp);

        if ($alreadyComplete && $mp && ! $mp->onboarding_completed) {
            $mp->onboarding_completed = true;
            if (in_array($mp->status?->value, ['draft', null], true)) {
                $mp->status = 'pending_approval';
            }
            $mp->save();
        }

        // Il vecchio wizard fullscreen dipendeva da Alpine.js e, se gli asset
        // produzione erano stale o incompleti, poteva bloccare l'intera dashboard
        // mostrando solo il pannello vuoto. La dashboard deve restare sempre
        // usabile: guidiamo il completamento profilo con CTA inline.
        $showOnboarding    = false;
        $needsOnboarding   = ! optional($mp)->onboarding_completed && ! $alreadyComplete;
        $profileCompletion = (new ProfileCompletionService())->calculate($user);

        // ── Feature: dashboard analytics personale (gated) ───────────────────
        $analytics = Features::enabled('analytics_personal')
            ? (new MemberAnalyticsService())->calculate($user)
            : null;

        // K-Meet: il match aperto più recente, se la funzione è accesa.
        $kmatchOpen = \App\Services\KMatch\KMatchService::enabled()
            ? \App\Models\MemberMatch::query()->where('user_id', $user->id)->open()
                ->with('matchedUser.memberProfile')->latest()->first()
            : null;

        // Scadenza delle richieste senza risposta (anche senza cron)
        app(\App\Services\OneToOne\OneToOneExpiry::class)->run($user->id);

        // ── Da fare: richieste 1:1 a cui devo rispondere ──────────────────────
        $toAnswer = OneToOneRequest::query()
            ->with('requester.memberProfile')
            ->where(fn ($q) => $q->where('recipient_id', $user->id)->orWhere('requester_id', $user->id))
            ->whereIn('status', [OneToOneStatus::Pending->value, OneToOneStatus::Rescheduled->value])
            ->latest()
            ->limit(20)
            ->get()
            ->filter(fn (OneToOneRequest $r) => $r->canRespondTo($user->id))
            ->take(5)
            ->values();

        // ── Agenda: 1:1 confermati in arrivo ────────────────────────────────
        $upcomingMeetings = OneToOneRequest::query()
            ->with(['requester.memberProfile', 'recipient.memberProfile'])
            ->where(fn ($q) => $q->where('recipient_id', $user->id)->orWhere('requester_id', $user->id))
            ->where('status', OneToOneStatus::Accepted->value)
            ->where('requested_at', '>=', now()->subHour())
            ->orderBy('requested_at')
            ->limit(5)
            ->get();

        // ── Messaggi non letti ──────────────────────────────────────────────
        $unreadMessages = $conversationIds->isEmpty() ? 0 : (int) DB::table('messages as m')
            ->join('conversation_participants as cp', function ($join) use ($user) {
                $join->on('cp.conversation_id', '=', 'm.conversation_id')->where('cp.user_id', '=', $user->id);
            })
            ->whereIn('m.conversation_id', $conversationIds)
            ->where('m.user_id', '!=', $user->id)
            ->whereRaw('(cp.last_read_at IS NULL OR m.created_at > cp.last_read_at)')
            ->count();

        // ── Pianeta attivo: membri e ultimi messaggi della chat ─────────────
        $planetMembership = ChapterMember::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->when($mp?->active_chapter_id, fn ($q) => $q->where('chapter_id', $mp->active_chapter_id))
            ->with('chapter:id,name')
            ->first();
        $planet = null;
        if ($planetMembership?->chapter) {
            $planet = [
                'id'       => $planetMembership->chapter_id,
                'name'     => $planetMembership->chapter->name,
                'members'  => ChapterMember::query()->where('chapter_id', $planetMembership->chapter_id)->where('status', 'active')->count(),
                'messages' => PlanetChatMessage::query()->with('user:id,name')
                    ->where('chapter_id', $planetMembership->chapter_id)->latest('id')->limit(3)->get()->reverse()->values(),
                'unread'   => PlanetChatMessage::query()->where('chapter_id', $planetMembership->chapter_id)
                    ->where('user_id', '!=', $user->id)
                    ->when($planetMembership->chat_last_read_at, fn ($q) => $q->where('created_at', '>', $planetMembership->chat_last_read_at))
                    ->count(),
            ];
        }

        // Funzioni non incluse nell'abbonamento: niente da fare e niente in agenda che poi non si apre
        $can = fn (string $ability): bool => PlanAbilities::can($user, $ability);
        if (! $can('one_to_one')) {
            [$toAnswer, $upcomingMeetings] = [collect(), collect()];
        }
        $unreadMessages = $can('messages') ? $unreadMessages : 0;

        // Con il profilo ancora da completare la mossa è una sola, e ha già il suo riquadro
        $nextMove = NextMove::enabled() && ! $needsOnboarding
            ? app(NextMove::class)->for($user, $toAnswer, $unreadMessages)
            : null;

        return view('dashboard', [
            'nextMove'          => $nextMove,
            'quickQuestions'    => $nextMove ? 0 : count(app(QuickSetup::class)->toAsk($user)),
            'waitingPlanet'     => app(\App\Services\PlanetMembership::class)->waitingFor($user),
            'toAnswer'          => $toAnswer,
            'upcomingMeetings'  => $upcomingMeetings,
            'unreadMessages'    => $unreadMessages,
            'planet'            => $planet,
            'kmatchEnabled'     => \App\Services\KMatch\KMatchService::enabled(),
            'kmatchOpen'        => $kmatchOpen,
            'user'              => $user,
            'showOnboarding'    => $showOnboarding,
            'needsOnboarding'   => $needsOnboarding,
            'missingEssentials' => ProfileEssentials::missing($mp),
            'profileCompletion' => $profileCompletion,
            'analytics'         => $analytics,
            'upcomingEvents' => $can('events') ? $this->upcomingEventsFor($user) : collect(),
            'receivedOneToOnes' => OneToOneRequest::query()
                ->with(['requester.memberProfile.city', 'recipient.memberProfile'])
                ->where('recipient_id', $user->id)
                ->latest()
                ->limit(4)
                ->get(),
            'sentReferrals' => Referral::query()
                ->with('recipient.memberProfile')
                ->where('sender_id', $user->id)
                ->latest()
                ->limit(4)
                ->get(),
        ]);
    }

    /**
     * Prossimi eventi che l'utente può davvero vedere: pubblicati, non annullati
     * e rivolti al suo Pianeta / professione / ruolo (stessa regola della pagina Eventi).
     */
    private function upcomingEventsFor($user)
    {
        $isAdmin = $user->hasAnyRole(['super-admin', 'admin-community']);
        $planetId = $user->memberProfile?->active_chapter_id ? (int) $user->memberProfile->active_chapter_id : null;
        $professionIds = $isAdmin ? [] : ($user->memberProfile?->professions->pluck('id')->all() ?? []);
        $roleIds = $isAdmin ? [] : $user->roles()->pluck('roles.id')->all();

        return Event::query()
            ->with(['targetPlanets', 'targetProfessions', 'targetRoles'])
            ->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(30)
            ->get()
            ->filter(fn (Event $e) => $isAdmin || $e->isVisibleTo($user, $planetId, $professionIds, $roleIds))
            ->take(3)
            ->values();
    }
}
