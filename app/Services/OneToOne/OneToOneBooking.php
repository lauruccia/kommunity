<?php

namespace App\Services\OneToOne;

use App\Enums\OneToOneStatus;
use App\Models\AvailabilitySlot;
use App\Models\Event;
use App\Models\GiftInvite;
use App\Models\MemberMatch;
use App\Models\OneToOneRequest;
use App\Models\OpportunityPost;
use App\Models\User;
use App\Services\Features;
use App\Services\KMatch\GiftMeetings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Prenotazione 1:1 unica ("Prenota con …"), usata da directory, profilo,
 * K-Match, bacheca, contatti ed eventi.
 *
 * - occurrences(): gli slot settimanali dell'ospite trasformati in date vere
 *   per le prossime settimane, con gli orari già occupati segnati.
 * - hasConflict() / matchingSlot(): le stesse regole usate al salvataggio,
 *   così il calendario mostra esattamente ciò che verrà confermato subito.
 * - context(): l'obiettivo precompilato in base a dove nasce la prenotazione.
 */
class OneToOneBooking
{
    /** Giorni mostrati nel calendario. */
    public const DAYS = 21;

    /** Preavviso minimo per una prenotazione immediata (minuti). */
    public const MIN_NOTICE_MINUTES = 60;

    /** Fonti ammesse per l'obiettivo precompilato. */
    public const SOURCES = ['directory', 'profile', 'kmatch', 'board', 'contacts', 'event', 'agenda'];

    /**
     * Date prenotabili dell'ospite nei prossimi giorni.
     *
     * @return Collection<int, array{slot_id:int, at:Carbon, value:string, mode:string, location:?string, taken:bool, reason:?string}>
     */
    public function occurrences(User $host, ?User $guest = null, int $days = self::DAYS, ?CarbonInterface $now = null): Collection
    {
        $now = $now ? Carbon::instance($now) : now();
        $earliest = $now->copy()->addMinutes(self::MIN_NOTICE_MINUTES);
        $until = $now->copy()->startOfDay()->addDays($days);

        $slots = AvailabilitySlot::query()
            ->where('user_id', $host->id)
            ->where('is_active', true)
            ->orderBy('weekday')
            ->orderBy('starts_at')
            ->get();

        if ($slots->isEmpty()) {
            return collect();
        }

        // Incontri già fissati dell'ospite e (se c'è) di chi prenota, nel periodo
        $busy = $this->busyTimes(array_filter([$host->id, $guest?->id]), $now->copy()->subHour(), $until->copy()->addHour());

        $out = collect();
        for ($day = $now->copy()->startOfDay(); $day->lt($until); $day->addDay()) {
            foreach ($slots as $slot) {
                if ((int) $slot->weekday !== (int) $day->isoWeekday()) {
                    continue;
                }
                [$h, $m] = array_map('intval', explode(':', substr((string) $slot->starts_at, 0, 5)));
                $at = $day->copy()->setTime($h, $m);
                if ($at->lt($earliest)) {
                    continue;
                }

                $reason = null;
                foreach ($busy as $b) {
                    if (abs($b['at']->diffInMinutes($at, false)) < 60) {
                        $reason = $b['user_ids']->contains($host->id) ? 'host' : 'me';
                        break;
                    }
                }

                $out->push([
                    'slot_id'  => (int) $slot->id,
                    'at'       => $at,
                    'value'    => $slot->id . '|' . $at->format('Y-m-d H:i'),
                    'mode'     => (string) $slot->meeting_mode,
                    'location' => $slot->location,
                    'taken'    => $reason !== null,
                    'reason'   => $reason,
                ]);
            }
        }

        return $out->sortBy(fn ($o) => $o['at']->timestamp)->values();
    }

    /** Il primo orario libero (per profilo e directory). */
    public function nextFree(User $host, ?User $guest = null): ?array
    {
        return $this->occurrences($host, $guest)->firstWhere('taken', false);
    }

    /**
     * Interpreta la scelta "slot_id|Y-m-d H:i" del calendario.
     * Restituisce null se lo slot non è dell'ospite o la data non coincide.
     *
     * @return array{slot:AvailabilitySlot, at:Carbon}|null
     */
    public function parsePick(string $pick, int $hostId): ?array
    {
        if (! preg_match('/^(\d+)\|(\d{4}-\d{2}-\d{2} \d{2}:\d{2})$/', $pick, $m)) {
            return null;
        }
        $slot = AvailabilitySlot::query()
            ->whereKey((int) $m[1])
            ->where('user_id', $hostId)
            ->where('is_active', true)
            ->first();
        if (! $slot) {
            return null;
        }
        try {
            $at = Carbon::createFromFormat('Y-m-d H:i', $m[2]);
        } catch (\Throwable) {
            return null;
        }
        if ((int) $at->isoWeekday() !== (int) $slot->weekday
            || $at->format('H:i') !== substr((string) $slot->starts_at, 0, 5)) {
            return null;
        }

        return ['slot' => $slot, 'at' => $at];
    }

    /** Slot dell'ospite che contiene l'orario richiesto, con la stessa modalità. */
    public function matchingSlot(int $hostId, string $mode, CarbonInterface $at): ?AvailabilitySlot
    {
        return AvailabilitySlot::query()
            ->where('user_id', $hostId)
            ->where('is_active', true)
            ->where('meeting_mode', $mode)
            ->where('weekday', (int) $at->isoWeekday())
            ->where('starts_at', '<=', $at->format('H:i:s'))
            ->where('ends_at', '>', $at->format('H:i:s'))
            ->orderBy('starts_at')
            ->first();
    }

    /** Uno dei due ha già un incontro confermato che si sovrappone (incontri di 1 ora). */
    public function hasConflict(int $userA, int $userB, CarbonInterface $at, ?int $ignoreId = null, ?int $ignoreGiftId = null): bool
    {
        $from = Carbon::instance($at)->copy()->subHour();
        $to = Carbon::instance($at)->copy()->addHour();

        if ($this->guestMeetings([$userA, $userB], $from, $to)->where('id', '!=', $ignoreGiftId)->isNotEmpty()) {
            return true;
        }

        return OneToOneRequest::query()
            ->where(fn ($q) => $q
                ->whereIn('recipient_id', [$userA, $userB])
                ->orWhereIn('requester_id', [$userA, $userB]))
            ->whereIn('status', [OneToOneStatus::Accepted->value, OneToOneStatus::Rescheduled->value])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('requested_at', '>', $from)
            ->where('requested_at', '<', $to)
            ->exists();
    }

    /**
     * Obiettivo precompilato e riga di contesto, in base a dove nasce la prenotazione.
     *
     * @return array{source:string, ref:?int, goal:string, label:?string}
     */
    public function context(?string $source, ?int $ref, User $me, User $host): array
    {
        $source = in_array($source, self::SOURCES, true) ? $source : 'directory';
        $first = $this->firstName($host);
        $goal = __('oto.goal_default');
        $label = null;

        if ($source === 'kmatch' && $ref) {
            $match = MemberMatch::query()
                ->whereKey($ref)
                ->where('user_id', $me->id)
                ->where('matched_user_id', $host->id)
                ->first();
            if ($match) {
                $goal = __('oto.goal_kmatch', ['score' => (int) $match->score]);
                $label = __('oto.ctx_kmatch', ['score' => (int) $match->score]);
            } else {
                $ref = null;
            }
        } elseif ($source === 'board' && $ref && class_exists(OpportunityPost::class)) {
            $post = OpportunityPost::query()->whereKey($ref)->where('user_id', $host->id)->first();
            if ($post) {
                $goal = __('oto.goal_board', ['title' => \Illuminate\Support\Str::limit((string) $post->title, 140)]);
                $label = __('oto.ctx_board', ['title' => \Illuminate\Support\Str::limit((string) $post->title, 80)]);
            } else {
                $ref = null;
            }
        } elseif ($source === 'event' && $ref && class_exists(Event::class)) {
            $event = Event::query()->whereKey($ref)->first();
            if ($event) {
                $goal = __('oto.goal_event', ['event' => \Illuminate\Support\Str::limit((string) $event->title, 120)]);
                $label = __('oto.ctx_event', ['event' => \Illuminate\Support\Str::limit((string) $event->title, 80)]);
            } else {
                $ref = null;
            }
        } elseif ($source === 'contacts') {
            $label = __('oto.ctx_contacts');
        }

        return ['source' => $source, 'ref' => $ref, 'goal' => $goal, 'label' => $label, 'first' => $first];
    }

    public function firstName(?User $user): string
    {
        $name = trim((string) $user?->name);

        return $name === '' ? '—' : (string) strtok($name, ' ');
    }

    /**
     * @param  array<int,int>  $userIds
     * @return array<int, array{at:Carbon, user_ids:Collection}>
     */
    private function busyTimes(array $userIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $guests = $this->guestMeetings($userIds, $from, $to)
            ->map(fn (GiftInvite $g) => ['at' => $g->meeting_at, 'user_ids' => collect([(int) $g->member_id])])->all();

        return array_merge($guests, OneToOneRequest::query()
            ->where(fn ($q) => $q->whereIn('recipient_id', $userIds)->orWhereIn('requester_id', $userIds))
            ->whereIn('status', [OneToOneStatus::Accepted->value, OneToOneStatus::Rescheduled->value])
            ->whereBetween('requested_at', [$from, $to])
            ->get(['requester_id', 'recipient_id', 'requested_at'])
            ->map(fn ($r) => [
                'at'       => Carbon::parse($r->requested_at),
                'user_ids' => collect([(int) $r->requester_id, (int) $r->recipient_id]),
            ])
            ->all());
    }

    /** Incontri con persone non iscritte ("Regala un incontro"): occupano l'agenda del membro come un 1:1. */
    private function guestMeetings(array $userIds, CarbonInterface $from, CarbonInterface $to): Collection
    {
        if (! Features::isOn(GiftMeetings::FLAG)) {
            return collect();
        }

        return GiftInvite::query()->whereIn('member_id', $userIds)->open()
            ->where('meeting_at', '>', $from)->where('meeting_at', '<', $to)->get(['id', 'member_id', 'meeting_at']);
    }
}
