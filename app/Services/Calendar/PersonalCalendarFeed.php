<?php

namespace App\Services\Calendar;

use App\Enums\EventAttendanceStatus;
use App\Enums\OneToOneStatus;
use App\Models\Event;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Services\Features;
use App\Services\KMatch\GiftGuests;
use App\Services\KMatch\GiftMeetings;
use Illuminate\Support\Str;

/**
 * Calendario personale sincronizzato (flag calendar_feed).
 *
 * Un link segreto per utente (users.calendar_token) da aggiungere una volta a
 * Google Calendar, Outlook o iPhone: contiene i One-to-One e gli eventi a cui
 * è iscritto, dagli ultimi 60 giorni in poi, e si aggiorna da solo.
 * Chi ha il link vede gli appuntamenti: si può rigenerare in ogni momento.
 */
class PersonalCalendarFeed
{
    public const PAST_DAYS = 60;

    public static function enabled(): bool
    {
        return Features::enabled('calendar_feed');
    }

    public static function token(User $user, bool $regenerate = false): string
    {
        if ($regenerate || ! $user->calendar_token) {
            $user->forceFill(['calendar_token' => Str::random(48)])->saveQuietly();
        }

        return $user->calendar_token;
    }

    public static function url(User $user): string
    {
        return route('calendar.feed', ['token' => self::token($user)]);
    }

    /** Stesso link con webcal:// (apre direttamente l'app Calendario su iPhone e Mac). */
    public static function webcalUrl(User $user): string
    {
        return preg_replace('#^https?://#', 'webcal://', self::url($user));
    }

    public static function googleUrl(User $user): string
    {
        return 'https://calendar.google.com/calendar/r?cid=' . rawurlencode(self::webcalUrl($user));
    }

    public static function outlookUrl(User $user): string
    {
        return 'https://outlook.live.com/calendar/0/addfromweb?url=' . rawurlencode(self::url($user)) . '&name=' . rawurlencode('Kommunity');
    }

    public function build(User $user): string
    {
        $since = now()->subDays(self::PAST_DAYS);
        $items = [];

        $oneToOnes = OneToOneRequest::query()
            ->where(fn ($q) => $q->where('requester_id', $user->id)->orWhere('recipient_id', $user->id))
            ->whereNotNull('requested_at')
            ->where('requested_at', '>=', $since)
            ->whereIn('status', [
                OneToOneStatus::Pending->value, OneToOneStatus::Accepted->value, OneToOneStatus::Rescheduled->value,
                OneToOneStatus::Completed->value, OneToOneStatus::Cancelled->value,
            ])
            ->with(['requester', 'recipient'])
            ->orderBy('requested_at')
            ->limit(300)
            ->get();

        foreach (Features::isOn(GiftMeetings::FLAG) ? app(GiftGuests::class)->forMember($user->id)->whereNotNull('meeting_at') : [] as $gift) {
            $items[] = IcsCalendar::forGift($gift);
        }

        foreach ($oneToOnes as $r) {
            $item = IcsCalendar::forOneToOne($r, $user->id);
            if (! $item) {
                continue;
            }
            $status = $r->status instanceof OneToOneStatus ? $r->status->value : (string) $r->status;
            $item['status'] = match ($status) {
                OneToOneStatus::Cancelled->value => 'CANCELLED',
                OneToOneStatus::Pending->value, OneToOneStatus::Rescheduled->value => 'TENTATIVE',
                default => 'CONFIRMED',
            };
            if ($item['status'] === 'TENTATIVE') {
                $item['title'] .= ' (' . __('calendar.feed_tentative') . ')';
            }
            $items[] = $item;
        }

        $events = Event::query()
            ->whereHas('registrations', fn ($q) => $q->where('user_id', $user->id)
                ->whereIn('status', EventAttendanceStatus::attendingValues()))
            ->where('starts_at', '>=', $since)
            ->where('is_published', true)
            ->orderBy('starts_at')
            ->limit(300)
            ->get();

        foreach ($events as $e) {
            $item = IcsCalendar::forEvent($e);
            $item['status'] = $e->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED';
            $items[] = $item;
        }

        return IcsCalendar::calendar($items, 'Kommunity — ' . $user->name);
    }
}
