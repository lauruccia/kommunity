<?php

namespace App\Services\KMatch;

use App\Models\Event;
use App\Models\EventAcquaintance;
use App\Models\User;
use App\Enums\EventAttendanceStatus;
use App\Notifications\EventAcquaintanceNotification;
use App\Services\EventCheckin;
use App\Services\Features;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Ci siamo conosciuti" (flag kmatch_event_network): dopo un evento i partecipanti indicano chi
 * hanno conosciuto. Il legame entra nella rete solo se lo dicono entrambi.
 */
class EventAcquaintances
{
    public const FLAG = 'kmatch_event_network';

    /** Giorni dopo la fine dell'evento in cui si può rispondere. */
    public const OPEN_DAYS = 30;

    public function __construct(private readonly KMatchService $kmatch) {}

    public static function enabled(): bool
    {
        return KMatchService::enabled() && Features::enabled(self::FLAG);
    }

    public function isOpen(Event $event): bool
    {
        return $event->is_published && $event->status !== 'cancelled' && $event->starts_at?->isPast()
            && $this->end($event)->addDays(self::OPEN_DAYS)->isFuture();
    }

    /** @return array<int,int> chi c'era: con il check-in usato solo i presenti, altrimenti chi partecipava */
    public function present(Event $event): array
    {
        $rows = DB::table('event_registrations')->where('event_id', $event->id);
        $checkedIn = (clone $rows)->whereNotNull('checked_in_at')->pluck('user_id');
        $ids = $checkedIn->isNotEmpty() ? $checkedIn : $rows->whereIn('status', EventAttendanceStatus::attendingValues())->pluck('user_id');

        return $ids->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Le altre persone presenti, prima chi aspetta una risposta. Chi ha detto di non ricordare
     * non lo si dice all'altra persona: per lei la risposta resta in attesa.
     *
     * @return Collection<int,array{user:User, state:string}> state: asked | none | waiting | confirmed
     */
    public function list(Event $event, int $viewerId): Collection
    {
        $present = $this->present($event);
        if (! $this->isOpen($event) || ! in_array($viewerId, $present, true)) {
            return collect();
        }
        if (($audience = Features::audienceUserIds(self::FLAG)) !== null) {
            $present = array_intersect($present, $audience);
        }
        $mine = EventAcquaintance::query()->where('event_id', $event->id)->where('user_id', $viewerId)->pluck('met', 'other_id');
        $theirs = EventAcquaintance::query()->where('event_id', $event->id)->where('other_id', $viewerId)->where('met', true)->pluck('met', 'user_id');

        return User::query()->whereIn('id', $present)->whereKeyNot($viewerId)
            ->whereHas('memberProfile', fn ($q) => $q->where('is_active', true)->where('is_visible_in_directory', true)->where('onboarding_completed', true))
            ->with(['memberProfile.professions', 'memberProfile.city', 'memberProfile.region', 'memberOnepage'])->orderBy('name')->get()
            ->map(fn (User $user) => ['user' => $user, 'state' => match (true) {
                $mine->get($user->id) === true => $theirs->has($user->id) ? 'confirmed' : 'waiting',
                $mine->get($user->id) === null && $theirs->has($user->id) => 'asked',
                default => 'none',
            }])
            ->sortBy(fn (array $row) => ['asked' => 0, 'none' => 1, 'waiting' => 2, 'confirmed' => 3][$row['state']])->values();
    }

    /** @return bool true se ora lo hanno detto entrambi */
    public function answer(Event $event, int $userId, int $otherId, bool $met): bool
    {
        $row = EventAcquaintance::query()->updateOrCreate(['event_id' => $event->id, 'user_id' => $userId, 'other_id' => $otherId], ['met' => $met]);
        $other = EventAcquaintance::query()->where(['event_id' => $event->id, 'user_id' => $otherId, 'other_id' => $userId])->first();

        // Un solo avviso, e solo se l'altra persona non ha ancora risposto
        if ($met && $row->wasRecentlyCreated && ! $other) {
            $first = EventAcquaintance::query()->where(['event_id' => $event->id, 'other_id' => $otherId, 'met' => true])->count() === 1;
            $this->kmatch->notifyUser($otherId, new EventAcquaintanceNotification($event, User::find($userId), $first));
        }

        return $met && $other?->met === true;
    }

    /** Eventi recenti in cui questa persona può ancora dire chi ha conosciuto. @return Collection<int,Event> */
    public function recentFor(int $userId, int $limit = 3): Collection
    {
        return Event::query()->whereHas('registrations', fn ($q) => $q->where('user_id', $userId))
            ->whereBetween('starts_at', [now()->subDays(self::OPEN_DAYS + 7), now()])
            ->latest('starts_at')->limit(10)->get()
            ->filter(fn (Event $event) => $this->list($event, $userId)->contains(fn (array $row) => in_array($row['state'], ['asked', 'none'], true)))
            ->take($limit)->values();
    }

    private function end(Event $event): CarbonInterface
    {
        return $event->ends_at && $event->ends_at->gt($event->starts_at)
            ? $event->ends_at->copy()
            : $event->starts_at->copy()->addMinutes(EventCheckin::DEFAULT_LENGTH_MINUTES);
    }
}
