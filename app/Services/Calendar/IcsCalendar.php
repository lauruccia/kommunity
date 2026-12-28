<?php

namespace App\Services\Calendar;

use App\Models\Event;
use App\Models\GiftInvite;
use App\Models\OneToOneRequest;
use Illuminate\Support\Carbon;

/**
 * File .ics (iCalendar) e link "Aggiungi a Google Calendar / Outlook"
 * per One-to-One ed eventi. Nessuna libreria esterna.
 */
class IcsCalendar
{
    public const ONE_TO_ONE_MINUTES = 60;

    /** @return array{uid:string,title:string,description:string,location:string,start:Carbon,end:Carbon,url:string}|null */
    public static function forOneToOne(OneToOneRequest $r, ?int $viewerId = null): ?array
    {
        if (! $r->requested_at) {
            return null;
        }
        $r->loadMissing(['requester', 'recipient']);
        $other = $viewerId === $r->requester_id ? $r->recipient : ($viewerId === $r->recipient_id ? $r->requester : null);
        $title = 'One-to-One Kommunity' . ($other ? ' — ' . $other->name : '');
        $location = $r->meeting_mode === 'online' ? (string) $r->meeting_link : (string) $r->meeting_location;
        $start = Carbon::parse($r->requested_at);

        return [
            'uid'         => 'oto-' . $r->id . '@kommunity.it',
            'title'       => $title,
            'description' => trim($r->goal . ($r->meeting_link ? "\n\n" . $r->meeting_link : '')),
            'location'    => $location,
            'start'       => $start,
            'end'         => $start->copy()->addMinutes(self::ONE_TO_ONE_MINUTES),
            'url'         => route('one-to-ones.show', $r->id),
        ];
    }

    /** Incontro con una persona non iscritta, nel calendario del membro. */
    public static function forGift(GiftInvite $gift): array
    {
        return [
            'uid'         => 'gift-' . $gift->id . '@kommunity.it',
            'title'       => __('gift_meeting.calendar_title', ['guest' => $gift->guest_name]),
            'description' => trim($gift->guest_job . "\n\n" . $gift->meeting_link),
            'location'    => (string) $gift->meeting_link,
            'start'       => $gift->meeting_at,
            'end'         => $gift->meeting_at->copy()->addMinutes(self::ONE_TO_ONE_MINUTES),
            'url'         => route('gift-meetings.index'),
        ];
    }

    public static function forEvent(Event $e): array
    {
        $start = Carbon::parse($e->starts_at);

        return [
            'uid'         => 'event-' . $e->id . '@kommunity.it',
            'title'       => $e->title,
            'description' => trim(strip_tags((string) $e->description) . ($e->meeting_url ? "\n\n" . $e->meeting_url : '')),
            'location'    => (string) ($e->location ?: $e->meeting_url),
            'start'       => $start,
            'end'         => $e->ends_at ? Carbon::parse($e->ends_at) : $start->copy()->addHours(2),
            'url'         => route('events.show', $e),
        ];
    }

    public static function ics(array $item): string
    {
        return self::calendar([$item]);
    }

    /**
     * Calendario con più appuntamenti (feed personale sincronizzato).
     * Un item può avere 'status' => 'TENTATIVE' | 'CANCELLED' (default CONFIRMED).
     *
     * @param  array<int,array>  $items
     */
    public static function calendar(array $items, ?string $name = null): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Kommunity//IT',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
        ];
        if ($name !== null) {
            $lines[] = 'X-WR-CALNAME:' . self::escape($name);
            $lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT1H';
            $lines[] = 'X-PUBLISHED-TTL:PT1H';
        }

        foreach ($items as $item) {
            array_push($lines,
                'BEGIN:VEVENT',
                'UID:' . $item['uid'],
                'DTSTAMP:' . self::utc(now()),
                'DTSTART:' . self::utc($item['start']),
                'DTEND:' . self::utc($item['end']),
                'SUMMARY:' . self::escape($item['title']),
                'DESCRIPTION:' . self::escape($item['description']),
                'LOCATION:' . self::escape($item['location']),
                'URL:' . $item['url'],
                'STATUS:' . ($item['status'] ?? 'CONFIRMED'),
            );
            if (($item['status'] ?? 'CONFIRMED') !== 'CANCELLED') {
                array_push($lines,
                    'BEGIN:VALARM',
                    'TRIGGER:-PT30M',
                    'ACTION:DISPLAY',
                    'DESCRIPTION:' . self::escape($item['title']),
                    'END:VALARM',
                );
            }
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    public static function googleUrl(array $item): string
    {
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action'   => 'TEMPLATE',
            'text'     => $item['title'],
            'dates'    => self::utc($item['start']) . '/' . self::utc($item['end']),
            'details'  => $item['description'] . "\n\n" . $item['url'],
            'location' => $item['location'],
        ]);
    }

    public static function outlookUrl(array $item): string
    {
        return 'https://outlook.live.com/calendar/0/deeplink/compose?' . http_build_query([
            'path'     => '/calendar/action/compose',
            'rru'      => 'addevent',
            'subject'  => $item['title'],
            'startdt'  => $item['start']->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'enddt'    => $item['end']->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'body'     => $item['description'] . "\n\n" . $item['url'],
            'location' => $item['location'],
        ]);
    }

    private static function utc(Carbon $date): string
    {
        return $date->copy()->utc()->format('Ymd\THis\Z');
    }

    private static function escape(string $text): string
    {
        return str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n"], $text);
    }

    /** Righe max 75 ottetti (RFC 5545). */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--; // non spezzare un carattere UTF-8
            }
            $out .= substr($line, 0, $cut) . "\r\n ";
            $line = substr($line, $cut);
        }

        return $out . $line;
    }
}
