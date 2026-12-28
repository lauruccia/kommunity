<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventGuest;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Notifications\ActivityNotification;
use App\Notifications\EventGuestNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Ospiti agli eventi (flag event_guests): chi non è iscritto partecipa lasciando nome, email e
 * professione. Il link dell'incontro arriva solo per email. Dopo l'evento una sola email con la
 * candidatura già compilata; chi non si candida viene cancellato dopo KEEP_DAYS giorni.
 */
class EventGuests
{
    public const FLAG = 'event_guests';

    private const KEEP_DAYS = 90;

    /** Per i membri: riquadro nella pagina evento. */
    public static function enabled(): bool
    {
        return Features::enabled(self::FLAG);
    }

    public static function isOn(): bool
    {
        return Features::isOn(self::FLAG);
    }

    /** L'evento accetta ospiti? Vale anche per chi non è collegato. */
    public static function isOpen(Event $event): bool
    {
        return Features::isOn(self::FLAG) && $event->guests_open && self::isUpcoming($event);
    }

    public static function isUpcoming(Event $event): bool
    {
        return $event->is_published && $event->status !== 'cancelled' && (bool) $event->starts_at?->isFuture();
    }

    public static function limit(): int
    {
        return max(1, (int) (Features::settings(self::FLAG)['massimo'] ?? 30));
    }

    public static function isFull(Event $event): bool
    {
        return $event->guests()->count() >= self::limit()
            || ($event->capacity !== null && $event->takenSpots() >= $event->capacity);
    }

    /** Il collegamento da mandare a un ospite, con chi lo invita. */
    public static function link(Event $event, ?User $inviter = null): string
    {
        return route('event-guests.show', ['event' => $event->slug] + ($inviter ? ['da' => $inviter->ensureReferralCode()] : []));
    }

    /**
     * Iscrive l'ospite e gli scrive. Restituisce false se non c'è posto.
     *
     * @param  array{name:string,email:string,profession:string}  $data
     */
    public function join(Event $event, array $data, ?User $inviter, string $locale): bool
    {
        // Chi ha già un account non diventa ospite: glielo diciamo per email, non sulla pagina pubblica
        if ($member = User::query()->where('email', $data['email'])->first()) {
            $guest = new EventGuest($data + ['locale' => $member->locale ?: $locale]);
            $guest->setRelation('event', $event);
            $this->notify($guest, EventGuestNotification::MEMBER);

            return true;
        }

        $guest = DB::transaction(function () use ($event, $data, $inviter, $locale): ?EventGuest {
            // Stesso blocco dell'iscrizione dei membri: i posti si contano una volta sola
            $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($guest = $locked->guests()->where('email', $data['email'])->first()) {
                return $guest; // era già iscritto: gli rimandiamo solo l'email
            }

            return self::isFull($locked) ? null : $locked->guests()->create($data + [
                'inviter_id' => $inviter?->id, 'locale' => $locale, 'token' => Str::random(32),
            ]);
        });
        if (! $guest) {
            return false;
        }
        $this->notify($guest, EventGuestNotification::CONFIRMED);
        if ($guest->wasRecentlyCreated) {
            Activity::tell($inviter, new ActivityNotification('event_guest_joined', ['name' => $guest->name, 'event' => $event->title], route('events.show', $event), 'events', '🎟️'));
        }

        return true;
    }

    /** Data, luogo o collegamento sono cambiati. */
    public function notifyChanged(Event $event): void
    {
        foreach ($event->guests()->with('event')->get() as $guest) {
            if ($event->wasChanged('starts_at')) {
                $guest->update(['reminder_sent_at' => null]);
            }
            $this->notify($guest, EventGuestNotification::CHANGED);
        }
    }

    public function notifyCancelled(Event $event): void
    {
        foreach ($event->guests()->with('event')->get() as $guest) {
            $this->notify($guest, EventGuestNotification::CANCELLED);
        }
    }

    /** Promemoria del giorno prima. Chi si è iscritto da poco ha appena ricevuto la conferma. */
    public function sendReminders(): int
    {
        $guests = $this->guests()->whereNull('reminder_sent_at')->where('created_at', '<=', now()->subHours(6))
            ->whereHas('event', fn ($q) => $q->where('is_published', true)->where('status', '!=', 'cancelled')
                ->whereBetween('starts_at', [now()->addHour(), now()->addHours(25)]))->get();
        foreach ($guests as $guest) {
            $guest->update(['reminder_sent_at' => now()]);
            $this->notify($guest, EventGuestNotification::REMINDER);
        }

        return $guests->count();
    }

    /** Dopo l'evento: la candidatura già compilata. Se le presenze sono state segnate, solo a chi è venuto. */
    public function sendFollowups(): int
    {
        $sent = 0;
        $events = $this->guests()->whereNull('after_sent_at')
            ->whereHas('event', fn ($q) => $q->where('is_published', true)->where('status', '!=', 'cancelled')
                ->whereBetween('starts_at', [now()->subDays(6), now()->subHours(12)]))->get()->groupBy('event_id');
        foreach ($events as $guests) {
            $event = $guests->first()->event;
            if ($event->ends_at && $event->ends_at->gt(now()->subHours(8))) {
                continue; // più giorni: non è ancora finito
            }
            $marked = $event->guests()->whereNotNull('attended_at')->exists()
                || $event->registrations()->whereNotNull('checked_in_at')->exists();
            foreach ($guests as $guest) {
                $guest->update(['after_sent_at' => now()]);
                if (($marked && ! $guest->attended_at) || ! $this->canApply($guest)) {
                    continue;
                }
                $this->notify($guest, EventGuestNotification::AFTER);
                $sent++;
            }
        }

        return $sent;
    }

    /** Non è già iscritto e non si è già candidato. */
    public function canApply(EventGuest $guest): bool
    {
        return $guest->membership_application_id === null
            && ! User::query()->where('email', $guest->email)->exists()
            && ! MembershipApplication::query()->pending()->where('email', $guest->email)->exists();
    }

    /** Anche a funzione spenta: sono dati di persone non iscritte. */
    public function prune(): int
    {
        return EventGuest::query()->whereHas('event', fn ($q) => $q->where('starts_at', '<', now()->subDays(self::KEEP_DAYS)))->delete();
    }

    private function guests()
    {
        return EventGuest::query()->with(['event', 'inviter']);
    }

    private function notify(EventGuest $guest, string $kind): void
    {
        try {
            Notification::route('mail', [$guest->email => $guest->name])
                ->notify((new EventGuestNotification($guest, $guest->event, $kind))->locale($guest->locale));
        } catch (\Throwable $e) {
            Log::warning('Email all\'ospite non inviata: ' . $e->getMessage(), ['event_id' => $guest->event?->id, 'kind' => $kind]);
        }
    }
}
