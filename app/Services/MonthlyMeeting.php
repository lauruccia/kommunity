<?php

namespace App\Services;

use App\Enums\EventType;
use App\Models\Event;
use App\Models\OneToOneRequest;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Incontro online del mese (flag monthly_meeting): un evento per tutta Kommunity che si crea da solo.
 * Un mese = uno slug: l'evento si può spostare, modificare o annullare senza che venga rifatto.
 */
class MonthlyMeeting
{
    public const FLAG = 'monthly_meeting';

    private const SLUG = 'incontro-del-mese-';

    /** Crea il prossimo incontro quando manca poco. Restituisce l'evento solo se è nuovo. */
    public function ensure(): ?Event
    {
        if (! Features::isOn(self::FLAG)) {
            return null;
        }
        $s = Features::settings(self::FLAG);
        $start = $this->nextDate($s);
        if ($start->gt(now()->addDays(max(1, (int) ($s['giorni_prima'] ?? 14))))) {
            return null;
        }

        // Riservato ad admin o volontari: nasce come bozza, visibile solo in admin
        $public = Features::audience(self::FLAG) === 'tutti';
        $link = trim((string) ($s['link'] ?? ''));
        $event = Event::query()->firstOrCreate(['slug' => self::SLUG . $start->format('Y-m')], [
            'organizer_id'  => User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->orderBy('id')->value('id'),
            'title'         => trans('monthly_meeting.title', ['month' => $start->locale('it')->translatedFormat('F')], 'it'),
            // Un evento ha un testo solo per tutti: italiano e, sotto, inglese
            'description'   => trans('monthly_meeting.description', [], 'it') . "\n\n" . trans('monthly_meeting.description', [], 'en'),
            'type'          => EventType::Online,
            'starts_at'     => $start,
            'ends_at'       => $start->addMinutes(max(15, (int) ($s['durata'] ?? 60))),
            'location'      => 'Online',
            'meeting_url'   => filter_var($link, FILTER_VALIDATE_URL) ? $link : OneToOneRequest::newVideoLink(),
            'status'        => $public ? 'published' : 'draft',
            'is_published'  => $public,
            'audience_type' => 'all',
            // Vale solo con il flag event_guests acceso
            'guests_open'   => (bool) (int) ($s['ospiti'] ?? 1),
        ]);

        return $event->wasRecentlyCreated ? $event : null;
    }

    /** L'incontro dei prossimi giorni a cui questa persona non ha ancora risposto. */
    public function toAnswer(User $user, int $days = 7): ?Event
    {
        return Features::enabled(self::FLAG)
            ? Event::query()->where('slug', 'like', self::SLUG . '%')->where('is_published', true)->where('status', '!=', 'cancelled')
                ->whereBetween('starts_at', [now(), now()->addDays($days)])
                ->whereDoesntHave('registrations', fn ($q) => $q->where('user_id', $user->id))->orderBy('starts_at')->first()
            : null;
    }

    /** @param array<string,mixed> $s */
    private function nextDate(array $s): CarbonImmutable
    {
        $month = CarbonImmutable::now()->startOfMonth();
        $date = $this->dateIn($month, $s);

        return $date->isFuture() ? $date : $this->dateIn($month->addMonth(), $s);
    }

    /** @param array<string,mixed> $s */
    private function dateIn(CarbonImmutable $month, array $s): CarbonImmutable
    {
        $weekday = min(7, max(1, (int) ($s['giorno'] ?? 3))) % 7; // 7 = domenica, per Carbon è 0
        $week = mb_strtolower(trim((string) ($s['settimana'] ?? '2')));
        $day = $week === 'ultima' ? $month->lastOfMonth($weekday) : $month->nthOfMonth(min(4, max(1, (int) $week)), $weekday);
        $time = preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', trim((string) ($s['ora'] ?? '')), $m) ? [(int) $m[1], (int) $m[2]] : [18, 30];

        return $day->setTime(...$time);
    }
}
