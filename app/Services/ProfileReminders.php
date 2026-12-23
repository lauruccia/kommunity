<?php

namespace App\Services;

use App\Enums\MemberProfileStatus;
use App\Models\MemberProfile;
use App\Notifications\ProfileIncompleteNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Promemoria a chi non ha completato il profilo (flag profile_reminders, spento di default).
 *
 * Al massimo 3 messaggi: 2 giorni dopo l'iscrizione, 5 giorni dopo il primo,
 * 14 giorni dopo il secondo. Si fermano appena il profilo è completo.
 * Ogni messaggio dice cosa manca e porta alla pagina breve.
 */
class ProfileReminders
{
    /** Giorni da aspettare prima del messaggio 1, 2 e 3. */
    public const WAIT_DAYS = [2, 5, 14];

    public static function enabled(): bool
    {
        return Features::isOn('profile_reminders');
    }

    /** Numero di messaggi inviati. */
    public function run(): int
    {
        if (! Schema::hasColumn('member_profiles', 'profile_reminders_sent')) {
            return 0;
        }

        $sent = 0;
        $audience = Features::audienceUserIds('profile_reminders');

        MemberProfile::query()
            ->where('onboarding_completed', false)
            ->where('profile_reminders_sent', '<', count(self::WAIT_DAYS))
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', MemberProfileStatus::Suspended->value))
            ->whereHas('user', fn ($q) => $q->whereNotNull('email_verified_at'))
            ->when($audience !== null, fn ($q) => $q->whereIn('user_id', $audience))
            ->with(['user', 'professions'])
            ->chunkById(100, function ($profiles) use (&$sent): void {
                foreach ($profiles as $profile) {
                    if (! $this->isDue($profile)) {
                        continue;
                    }

                    // Dati già presenti ma mai confermati (es. inseriti dall'admin): niente da chiedere.
                    $missing = ProfileEssentials::missing($profile);
                    if ($missing === []) {
                        $profile->forceFill(['onboarding_completed' => true])->saveQuietly();
                        continue;
                    }

                    try {
                        $step = $profile->profile_reminders_sent + 1;
                        // Segnato prima dell'invio: un errore non deve far ripartire lo stesso messaggio ogni giorno.
                        $profile->forceFill(['profile_reminders_sent' => $step, 'profile_reminded_at' => now()])->saveQuietly();
                        $locale = $profile->user->locale ?: config('app.locale');
                        $profile->user->notify((new ProfileIncompleteNotification($missing, $step))->locale($locale));
                        $sent++;
                    } catch (\Throwable $e) {
                        Log::warning('Promemoria profilo non inviato', ['user' => $profile->user_id, 'error' => $e->getMessage()]);
                    }
                }
            });

        return $sent;
    }

    private function isDue(MemberProfile $profile): bool
    {
        $since = $profile->profile_reminders_sent === 0 ? $profile->user->created_at : $profile->profile_reminded_at;

        // startOfDay: l'invio è alla stessa ora ogni giorno, i minuti non devono far slittare di un giorno.
        return $since === null
            || $since->copy()->startOfDay()->addDays(self::WAIT_DAYS[$profile->profile_reminders_sent])->lte(now()->startOfDay());
    }
}
