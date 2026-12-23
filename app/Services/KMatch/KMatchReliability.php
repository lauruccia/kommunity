<?php

namespace App\Services\KMatch;

use App\Enums\OneToOneStatus;
use App\Models\MemberMatch;
use App\Services\OneToOne\OneToOneCommitments;
use Illuminate\Support\Facades\DB;

/**
 * Affidabilità K-Match visibile, da 0 a 100.
 * Parte da 60 e sale con i feedback lasciati (+5, max +20) e gli One-to-One
 * fatti nell'ultimo anno (+5, max +20); scende di 15 per ogni "non ha risposto"
 * confermato negli ultimi 180 giorni.
 *
 * Con "Check-in eventi" attivo (flag event_checkin): +5 per ogni evento con
 * check-in nell'ultimo anno (max +15) e −5 per ogni assenza negli ultimi 180 giorni
 * (iscritto come "Parteciperò", evento con check-in usato, nessun check-in suo).
 * Punti configurabili nelle impostazioni del flag.
 *
 * Con "Primo passo dopo il 1:1" attivo (flag one_to_one_commitments): +5 per ogni
 * primo passo mantenuto nell'ultimo anno (max +15). Quelli non mantenuti non tolgono punti.
 *
 * Con "Che fine ha fatto la presentazione" attivo (flag kmatch_intro_outcome): +5 per ogni
 * presentazione che nell'ultimo anno ha portato a un incontro (max +15).
 *
 * Livelli: new (nessuna attività), high (>= 80), good (>= 60), low (< 60).
 * In pubblico si mostrano solo new, good e high: il livello basso lo vede
 * solo l'interessato, nella guida K-Match.
 */
class KMatchReliability
{
    public const BASE = 60;
    public const FEEDBACK_POINTS = 5;
    public const FEEDBACK_MAX = 20;
    public const MEETING_POINTS = 5;
    public const MEETING_MAX = 20;
    public const PENALTY_POINTS = 15;
    public const STEP_POINTS = 5;
    public const STEP_MAX = 15;
    public const INTRO_POINTS = 5;
    public const INTRO_MAX = 15;

    /** @var array<int,array> */
    private array $cache = [];

    /** @return array{score:int, level:string, feedbacks:int, meetings:int, penalties:int, checkins:int, no_shows:int, steps:int, intros:int} */
    public function forUser(int $userId): array
    {
        if (isset($this->cache[$userId])) {
            return $this->cache[$userId];
        }

        $feedbacks = MemberMatch::query()->where('user_id', $userId)->whereNotNull('feedback_at')->count();

        $meetings = DB::table('one_to_one_requests')
            ->where('status', OneToOneStatus::Completed->value)
            ->where(fn ($q) => $q->where('requester_id', $userId)->orWhere('recipient_id', $userId))
            ->where('updated_at', '>=', now()->subYear())
            ->count();

        $penalties = MemberMatch::query()
            ->where('matched_user_id', $userId)
            ->whereNotNull('penalty_at')
            ->where('penalty_at', '>=', now()->subDays(180))
            ->count();

        ['checkins' => $checkins, 'no_shows' => $noShows, 'points' => $eventPoints] = \App\Services\EventCheckin::reliabilityFor($userId);

        $steps = OneToOneCommitments::keptBy($userId);
        $intros = IntroductionOutcomes::madeBy($userId);

        $score = self::BASE
            + min(self::FEEDBACK_MAX, $feedbacks * self::FEEDBACK_POINTS)
            + min(self::MEETING_MAX, $meetings * self::MEETING_POINTS)
            - $penalties * self::PENALTY_POINTS
            + min(self::STEP_MAX, $steps * self::STEP_POINTS)
            + min(self::INTRO_MAX, $intros * self::INTRO_POINTS)
            + $eventPoints;
        $score = max(0, min(100, $score));

        $level = match (true) {
            $feedbacks + $meetings + $penalties + $checkins + $noShows + $steps + $intros === 0 => 'new',
            $score >= 80 => 'high',
            $score >= 60 => 'good',
            default => 'low',
        };

        return $this->cache[$userId] = compact('score', 'level', 'feedbacks', 'meetings', 'penalties', 'checkins', 'steps', 'intros') + ['no_shows' => $noShows];
    }

    /** Livello da mostrare agli altri (null = non mostrare nulla). */
    public function publicLevel(int $userId): ?string
    {
        $level = $this->forUser($userId)['level'];

        return $level === 'low' ? null : $level;
    }
}
