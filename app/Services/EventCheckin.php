<?php

namespace App\Services;

use App\Enums\EventAttendanceStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Check-in agli eventi con QR (flag event_checkin).
 *
 * L'organizzatore apre /events/{id}/check-in e mostra un QR che cambia ogni 2 minuti.
 * Chi lo inquadra apre /events/{id}/presenza/{codice} e risulta presente.
 * Il codice è una firma HMAC (chiave dell'app) di evento + fascia di 2 minuti:
 * vale 10 minuti, quindi una foto del QR girata su WhatsApp scade presto.
 * L'organizzatore può anche segnare le presenze a mano.
 */
class EventCheckin
{
    public const SLOT_SECONDS = 120;
    public const VALID_SLOTS = 5;      // codice valido per 5 fasce = 10 minuti
    public const OPEN_BEFORE_MINUTES = 120;
    public const CLOSE_AFTER_MINUTES = 180;
    public const DEFAULT_LENGTH_MINUTES = 240;

    public static function enabled(): bool
    {
        return Features::enabled('event_checkin');
    }

    /** Il check-in è aperto da 2 ore prima dell'inizio a 3 ore dopo la fine. */
    public static function isOpen(Event $event, ?\DateTimeInterface $at = null): bool
    {
        if ($event->status === 'cancelled' || ! $event->starts_at) {
            return false;
        }
        $at = $at ? \Illuminate\Support\Carbon::instance($at) : now();
        $opens = $event->starts_at->copy()->subMinutes(self::OPEN_BEFORE_MINUTES);
        $end = $event->ends_at ?? $event->starts_at->copy()->addMinutes(self::DEFAULT_LENGTH_MINUTES);
        $closes = $end->copy()->addMinutes(self::CLOSE_AFTER_MINUTES);

        return $at->between($opens, $closes);
    }

    public static function currentSlot(): int
    {
        return intdiv(time(), self::SLOT_SECONDS);
    }

    public static function code(Event $event, ?int $slot = null): string
    {
        $slot ??= self::currentSlot();

        return substr(hash_hmac('sha256', 'event-checkin|' . $event->id . '|' . $slot, (string) config('app.key')), 0, 12);
    }

    public static function isValidCode(Event $event, string $code): bool
    {
        $now = self::currentSlot();
        for ($i = 0; $i < self::VALID_SLOTS; $i++) {
            if (hash_equals(self::code($event, $now - $i), $code)) {
                return true;
            }
        }

        return false;
    }

    public static function secondsToNextCode(): int
    {
        return self::SLOT_SECONDS - (time() % self::SLOT_SECONDS);
    }

    /**
     * Segna la presenza. Chi non era iscritto viene iscritto come "Parteciperò".
     *
     * @return bool true se il check-in è nuovo, false se c'era già
     */
    public static function checkIn(Event $event, User $user, ?int $byUserId = null): bool
    {
        $registration = EventRegistration::query()->firstOrNew([
            'event_id' => $event->id,
            'user_id' => $user->id,
        ]);

        if (! $registration->exists || ! in_array($registration->status, EventAttendanceStatus::attendingValues(), true)) {
            $registration->status = EventAttendanceStatus::Attending->value;
            $registration->registered_at ??= now();
        }

        if ($registration->checked_in_at) {
            $registration->save();

            return false;
        }

        $registration->checked_in_at = now();
        $registration->checked_in_by = $byUserId;
        $registration->save();

        return true;
    }

    public static function undo(Event $event, User $user): void
    {
        EventRegistration::query()
            ->where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->update(['checked_in_at' => null, 'checked_in_by' => null]);
    }

    /** Chi può aprire il check-in: admin, gestori eventi, organizzatore, leader del Pianeta dell'evento. */
    public static function canManage(?User $user, Event $event): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->hasAnyRole(['super-admin', 'admin-community']) || $user->can('gestire-eventi')) {
            return true;
        }
        if ((int) $event->organizer_id === (int) $user->id) {
            return true;
        }

        return $event->chapter_id !== null && \App\Support\PlanetAccess::can($user, (int) $event->chapter_id, \App\Support\PlanetAccess::EVENTS);
    }

    /**
     * Contributo degli eventi all'affidabilità K-Match.
     *
     * @return array{checkins:int, no_shows:int, points:int}
     */
    public static function reliabilityFor(int $userId): array
    {
        if (! self::enabled() || ! Schema::hasColumn('event_registrations', 'checked_in_at')) {
            return ['checkins' => 0, 'no_shows' => 0, 'points' => 0];
        }

        $settings = Features::settings('event_checkin');
        $points = (int) ($settings['points'] ?? 5);
        $max = (int) ($settings['max_points'] ?? 15);
        $penalty = (int) ($settings['no_show_penalty'] ?? 5);

        $checkins = DB::table('event_registrations')
            ->where('user_id', $userId)
            ->whereNotNull('checked_in_at')
            ->where('checked_in_at', '>=', now()->subYear())
            ->count();

        // Assenze: iscritto come "Parteciperò" a un evento in presenza, finito negli ultimi 180 giorni,
        // check-in usato a quell'evento (almeno un presente), lui senza check-in.
        $noShows = DB::table('event_registrations as r')
            ->join('events as e', 'e.id', '=', 'r.event_id')
            ->where('r.user_id', $userId)
            ->whereIn('r.status', EventAttendanceStatus::attendingValues())
            ->whereNull('r.checked_in_at')
            ->where('e.status', '!=', 'cancelled')
            ->whereNotIn('e.type', ['online', 'webinar'])
            ->where('e.starts_at', '>=', now()->subDays(180))
            ->where('e.starts_at', '<', now()->subHours(12))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('event_registrations as r2')
                ->whereColumn('r2.event_id', 'r.event_id')->whereNotNull('r2.checked_in_at'))
            ->count();

        return [
            'checkins' => $checkins,
            'no_shows' => $noShows,
            'points' => min($max, $checkins * $points) - $noShows * $penalty,
        ];
    }
}
