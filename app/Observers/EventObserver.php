<?php

namespace App\Observers;

use App\Models\Event;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\EventCancelledNotification;
use App\Services\Activity;
use App\Services\EventGuests;
use Illuminate\Support\Collection;

/** Avvisa iscritti e ospiti quando un evento cambia o viene annullato, dal sito o da /admin. */
class EventObserver
{
    public function updated(Event $event): void
    {
        if (! $event->starts_at?->isFuture()) {
            return;
        }

        if ($event->status === 'cancelled') {
            if ($event->wasChanged('status')) {
                $this->attendees($event)->each(fn (User $u) => Activity::tell($u, new EventCancelledNotification($event)));
                if ($event->guests_open) {
                    app(EventGuests::class)->notifyCancelled($event);
                }
            }

            return;
        }

        if (! $event->is_published || ! $event->wasChanged(['starts_at', 'location', 'meeting_url'])) {
            return;
        }

        if ($event->wasChanged('starts_at')) {
            // Il promemoria va mandato di nuovo, il giorno prima della nuova data
            $event->registrations()->update(['reminder_sent_at' => null]);
        }
        $this->attendees($event)->each(fn (User $u) => Activity::tell($u, new ActivityNotification(
            'event_changed', [], route('events.show', $event), 'events', '📅', $event
        )));
        if ($event->guests_open) {
            app(EventGuests::class)->notifyChanged($event);
        }
    }

    /** @return Collection<int,User> chi partecipa, tranne chi sta facendo la modifica */
    private function attendees(Event $event): Collection
    {
        return $event->attendingRegistrations()->with('user')->get()->pluck('user')->filter()
            ->reject(fn (User $u) => $u->id === auth()->id());
    }
}
