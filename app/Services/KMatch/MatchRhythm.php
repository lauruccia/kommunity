<?php

namespace App\Services\KMatch;

use App\Models\MemberProfile;
use App\Notifications\KMatchNextDateNotification;
use App\Services\Features;

/**
 * "Il tuo prossimo match" (flag kmatch_next_date): dopo un match dice da quando può arrivarne
 * un altro e permette di averne di più o di fare una pausa. Non promette mai un match.
 */
class MatchRhythm
{
    public const FLAG = 'kmatch_next_date';

    /** Dal ritmo più lento al più frequente: [frequenza, match a settimana]. */
    private const STEPS = [['monthly', 1], ['biweekly', 1], ['weekly', 1], ['weekly', 2], ['weekly', 3]];

    public function __construct(private readonly KMatchService $kmatch) {}

    public static function enabled(): bool
    {
        return KMatchService::enabled() && Features::enabled(self::FLAG);
    }

    /** Ogni giorno: avvisa chi ha appena ricevuto un match, al massimo una volta ogni `giorni_tra_email`. */
    public function notifyNext(): int
    {
        if (! Features::isOn(self::FLAG)) {
            return 0;
        }
        $dates = $this->kmatch->nextDates();
        if (($audience = Features::audienceUserIds(self::FLAG)) !== null) {
            $dates = array_intersect_key($dates, array_flip($audience));
        }
        $gap = max(7, (int) (Features::settings(self::FLAG)['giorni_tra_email'] ?? 28));
        $sent = 0;
        MemberProfile::query()->whereIn('user_id', array_keys($dates))
            ->where(fn ($q) => $q->whereNull('match_next_mail_at')->orWhere('match_next_mail_at', '<=', now()->subDays($gap)))
            ->get()->each(function (MemberProfile $profile) use ($dates, &$sent): void {
                $profile->forceFill(['match_next_mail_at' => now()])->saveQuietly();
                $this->kmatch->notifyUser((int) $profile->user_id, new KMatchNextDateNotification($dates[$profile->user_id]));
                $sent++;
            });

        return $sent;
    }

    /** @return array{0:string,1:int} ritmo attuale */
    public function current(MemberProfile $profile): array
    {
        $frequency = array_key_exists((string) $profile->match_frequency, KMatchService::FREQUENCY_DAYS) ? $profile->match_frequency : 'weekly';

        return [$frequency, min(KMatchService::MAX_PER_WEEK, max(1, (int) $profile->match_per_week))];
    }

    /** @return array{0:string,1:int}|null il ritmo subito più frequente, null = è già il massimo */
    public function faster(MemberProfile $profile): ?array
    {
        [$frequency, $perWeek] = $this->current($profile);
        foreach (self::STEPS as $i => [$f, $n]) {
            if ($f === $frequency && ($f !== 'weekly' || $n === $perWeek)) {
                // Chi aveva scelto più match per volta non ne perde
                return isset(self::STEPS[$i + 1]) ? [self::STEPS[$i + 1][0], max(self::STEPS[$i + 1][1], $perWeek)] : null;
            }
        }

        return null;
    }

    /** @param array{0:string,1:int} $step */
    public static function label(array $step): string
    {
        return $step[0] === 'weekly' ? trans_choice('kmatch_rhythm.weekly', $step[1], ['n' => $step[1]]) : __('kmatch_rhythm.' . $step[0]);
    }
}
