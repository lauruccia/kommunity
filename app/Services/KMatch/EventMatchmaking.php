<?php

namespace App\Services\KMatch;

use App\Enums\EventAttendanceStatus;
use App\Models\Event;
use App\Models\User;
use App\Services\Features;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * "Chi incontrare all'evento": tra gli iscritti che partecipano, i 3 più
 * complementari a chi guarda, con incontri di 15 minuti prenotabili.
 */
class EventMatchmaking
{
    public const SLOT_MINUTES = 15;

    public function __construct(private readonly KMatchService $kmatch, private readonly KMatchScorer $scorer) {}

    public static function enabled(): bool
    {
        return Features::enabled('event_matchmaking');
    }

    public function isAttending(Event $event, int $userId): bool
    {
        return DB::table('event_registrations')->where('event_id', $event->id)->where('user_id', $userId)
            ->whereIn('status', EventAttendanceStatus::attendingValues())->exists();
    }

    /** @return array<int,array{user:User, score:int, reasons:array, booked:bool}> */
    public function suggestions(Event $event, User $viewer, int $limit = 3): array
    {
        if (! $this->isAttending($event, $viewer->id) || $event->starts_at === null || $event->starts_at->isPast()) {
            return [];
        }

        $attendees = DB::table('event_registrations')->where('event_id', $event->id)
            ->whereIn('status', EventAttendanceStatus::attendingValues())
            ->where('user_id', '!=', $viewer->id)
            ->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        if ($attendees === []) {
            return [];
        }

        $snaps = $this->kmatch->snapshots($this->kmatch->settings(), array_merge([$viewer->id], $attendees), ignoreEligibility: true);
        if (! isset($snaps[$viewer->id])) {
            return [];
        }

        $scored = [];
        foreach ($attendees as $uid) {
            if (! isset($snaps[$uid])) {
                continue;
            }
            $r = $this->scorer->score($snaps[$viewer->id], $snaps[$uid]);
            $scored[$uid] = ['score' => $r['score'], 'reasons' => $r['reasons_a']];
        }
        uasort($scored, fn ($x, $y) => $y['score'] <=> $x['score']);
        $scored = array_slice($scored, 0, $limit, true);

        $users = User::query()->whereIn('id', array_keys($scored))->with(['memberProfile.professions'])->get()->keyBy('id');
        $out = [];
        foreach ($scored as $uid => $s) {
            if ($u = $users[$uid] ?? null) {
                $out[] = ['user' => $u, 'score' => $s['score'], 'reasons' => $s['reasons'], 'booked' => $this->alreadyBooked($event, $viewer->id, $uid)];
            }
        }

        return $out;
    }

    /** Orari da 15 minuti durante l'evento (se manca la fine: 3 ore). @return array<int,CarbonInterface> */
    public function slots(Event $event): array
    {
        $start = $event->starts_at->copy();
        $end = $event->ends_at && $event->ends_at->gt($start) ? $event->ends_at->copy() : $start->copy()->addHours(3);
        $slots = [];
        for ($t = $start->copy(); $t->lt($end) && count($slots) < 48; $t->addMinutes(self::SLOT_MINUTES)) {
            $slots[] = $t->copy();
        }

        return $slots;
    }

    public function alreadyBooked(Event $event, int $a, int $b): bool
    {
        $end = $event->ends_at && $event->ends_at->gt($event->starts_at) ? $event->ends_at : $event->starts_at->copy()->addHours(3);

        return DB::table('one_to_one_requests')
            ->where(fn ($q) => $q->where(fn ($q2) => $q2->where('requester_id', $a)->where('recipient_id', $b))
                ->orWhere(fn ($q2) => $q2->where('requester_id', $b)->where('recipient_id', $a)))
            ->whereBetween('requested_at', [$event->starts_at, $end])
            ->whereNotIn('status', ['cancelled', 'declined', 'expired'])
            ->exists();
    }
}
