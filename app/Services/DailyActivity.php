<?php

namespace App\Services;

use App\Enums\EventAttendanceStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\ForumThread;
use App\Models\OpportunityPost;
use App\Models\PlanetChatMessage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Contenuti del riepilogo del giorno (flag daily_digest): le attività di gruppo che da sole
 * farebbero troppe email. Solo ciò che è successo dopo l'ultima visita della persona.
 */
class DailyActivity
{
    public const FLAG = 'daily_digest';

    private const LIMIT = 5;

    public function __construct(private readonly PlanetDigest $digest) {}

    /** @return array<string,mixed> dati semplici, pronti per la coda */
    public function forUser(User $user, CarbonInterface $since): array
    {
        if ($user->last_seen_at?->gt($since)) {
            $since = $user->last_seen_at;
        }
        $planetId = $user->memberProfile?->active_chapter_id;
        // Il Pianeta attivo può essere rimasto salvato anche dopo l'uscita
        if ($planetId && ! DB::table('chapter_members')->where('chapter_id', $planetId)->where('user_id', $user->id)->where('status', 'active')->exists()) {
            $planetId = null;
        }

        return [
            'planet'        => $planetId ? DB::table('chapters')->where('id', $planetId)->value('name') : null,
            'chat'          => $planetId ? $this->chat($user, $planetId, $since) : null,
            'threads'       => $planetId ? $this->threads($user, $planetId, $since) : [],
            'board'         => $planetId ? $this->board($user, $planetId, $since) : [],
            'events'        => $this->events($user, $since),
            'registrations' => $this->registrations($user, $since),
            'members'       => $planetId ? $this->digest->newMembers($user, $planetId, $since, self::LIMIT)
                ->map(fn ($m) => ['title' => $m->name . ($m->profession ? ' (' . $m->profession . ')' : ''), 'url' => $m->url])->all() : [],
        ];
    }

    public function isEmpty(array $data): bool
    {
        return array_filter(array_diff_key($data, ['planet' => null])) === [];
    }

    private function chat(User $user, int $planetId, CarbonInterface $since): ?array
    {
        $messages = PlanetChatMessage::query()->where('chapter_id', $planetId)->where('user_id', '!=', $user->id)
            ->where('created_at', '>', $since)->with('user:id,name')->latest('id')->get(['id', 'user_id']);

        return $messages->isEmpty() ? null : [
            'count' => $messages->count(), 'names' => $this->names($messages->pluck('user.name')), 'url' => route('planet.chat.show', $planetId),
        ];
    }

    private function threads(User $user, int $planetId, CarbonInterface $since): array
    {
        return ForumThread::query()->with('user:id,name')->where('user_id', '!=', $user->id)
            ->where(fn ($q) => $q->where('chapter_id', $planetId)->orWhereNull('chapter_id'))
            ->where('created_at', '>', $since)->latest()->limit(self::LIMIT)->get()
            ->map(fn (ForumThread $t) => ['title' => $t->title, 'by' => $t->user?->name, 'url' => route('forum.show', $t)])->all();
    }

    private function board(User $user, int $planetId, CarbonInterface $since): array
    {
        if (! Features::isOn('opportunity_board') || ! Features::allows('opportunity_board', $user)) {
            return [];
        }

        return OpportunityPost::query()->open()->with('user:id,name')->where('chapter_id', $planetId)->where('user_id', '!=', $user->id)
            ->where('created_at', '>', $since)->latest()->limit(self::LIMIT)->get()
            ->map(fn (OpportunityPost $p) => ['title' => __('digest.board_' . $p->type) . ': ' . $p->title, 'by' => $p->user?->name, 'url' => route('board.index')])->all();
    }

    /** Eventi appena pubblicati che può vedere e di cui non sa ancora nulla. */
    private function events(User $user, CarbonInterface $since): array
    {
        $profile = $user->memberProfile;
        $professions = $profile?->professions()->pluck('professions.id')->all() ?? [];
        $roles = $user->roles()->pluck('roles.id')->all();

        return Event::query()->with(['targetPlanets', 'targetProfessions', 'targetRoles'])
            ->where('is_published', true)->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->where('starts_at', '>', now())->where('created_at', '>', $since)
            ->where(fn ($q) => $q->whereNull('organizer_id')->orWhere('organizer_id', '!=', $user->id))
            ->whereDoesntHave('registrations', fn ($q) => $q->where('user_id', $user->id))
            ->whereDoesntHave('invitations', fn ($q) => $q->where('user_id', $user->id))
            ->orderBy('starts_at')->get()
            ->filter(fn (Event $e) => $e->isVisibleTo($user, $profile?->active_chapter_id, $professions, $roles))
            ->take(self::LIMIT)
            ->map(fn (Event $e) => ['title' => $e->title, 'by' => $e->starts_at->translatedFormat('D j M, H:i'), 'url' => route('events.show', $e)])->values()->all();
    }

    /** Chi si è iscritto agli eventi organizzati da questa persona. */
    private function registrations(User $user, CarbonInterface $since): array
    {
        return EventRegistration::query()->with(['user:id,name', 'event'])->where('user_id', '!=', $user->id)
            ->where('registered_at', '>', $since)->whereIn('status', EventAttendanceStatus::attendingValues())
            ->whereHas('event', fn ($q) => $q->where('organizer_id', $user->id)->where('starts_at', '>', now()))
            ->get()->groupBy('event_id')
            ->map(fn (Collection $rows) => [
                'title' => $rows->first()->event->title, 'count' => $rows->count(),
                'names' => $this->names($rows->pluck('user.name')), 'url' => route('events.show', $rows->first()->event),
            ])->values()->all();
    }

    private function names(Collection $names): string
    {
        $names = $names->filter()->unique()->values();
        $text = $names->take(3)->join(', ');

        return $names->count() > 3 ? __('activity.and_others', ['names' => $text]) : $text;
    }
}
