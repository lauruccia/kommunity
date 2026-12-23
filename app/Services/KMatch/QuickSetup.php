<?php

namespace App\Services\KMatch;

use App\Models\AvailabilitySlot;
use App\Models\CompanyInterestType;
use App\Models\MemberProfile;
use App\Models\Profession;
use App\Models\User;
use App\Services\Features;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "K-Match in un minuto" (flag kmatch_quick_setup): chi vuoi conoscere, chi sono i tuoi clienti,
 * quando sei libero. Si chiede solo quello che manca: ciò che è già nel profilo non si tocca.
 */
class QuickSetup
{
    public const FLAG = 'kmatch_quick_setup';

    public const PROFESSIONS = 'professions';
    public const CLIENTS = 'clients';
    public const TIMES = 'times';

    /** Giorni di silenzio dopo "Più tardi" o dopo una risposta parziale. */
    public const SNOOZE_DAYS = 14;

    /** Ore proposte per i 1:1. */
    public const HOURS = ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00', '18:00', '19:00'];

    public static function enabled(): bool
    {
        return KMatchService::enabled() && Features::enabled(self::FLAG);
    }

    /** @return array<int,string> le domande a cui questa persona non ha ancora risposto */
    public function missing(MemberProfile $profile): array
    {
        return array_values(array_filter([
            ! $profile->professionsOfInterest()->exists() && Profession::query()->active()->exists() ? self::PROFESSIONS : null,
            ! $profile->companyInterestTypes()->exists() && CompanyInterestType::query()->where('is_active', true)->exists() ? self::CLIENTS : null,
            ! AvailabilitySlot::query()->where('user_id', $profile->user_id)->where('is_active', true)->exists() ? self::TIMES : null,
        ]));
    }

    /** @return array<int,string> le domande da proporre adesso: vuoto se è spento, completo o rimandato */
    public function toAsk(User $user): array
    {
        $profile = self::enabled() ? $user->memberProfile : null;
        if (! $profile?->onboarding_completed || $profile->quick_setup_snoozed_until?->isFuture()) {
            return [];
        }

        return $this->missing($profile);
    }

    public function snooze(MemberProfile $profile): void
    {
        $profile->update(['quick_setup_snoozed_until' => now()->addDays(self::SNOOZE_DAYS)]);
    }

    /**
     * Salva solo le risposte alle domande ancora aperte, così un modulo rimasto aperto
     * in un'altra scheda non cancella scelte fatte nel frattempo.
     *
     * @param array{professions?:array<int>, clients?:array<int>, days?:array<int>, hours?:array<string>, meeting_mode?:?string, location?:?string} $data
     */
    public function save(MemberProfile $profile, array $data): void
    {
        DB::transaction(function () use ($profile, $data): void {
            $missing = $this->missing($profile);
            if (in_array(self::PROFESSIONS, $missing, true)) {
                $profile->professionsOfInterest()->sync($data['professions'] ?? []);
            }
            if (in_array(self::CLIENTS, $missing, true)) {
                $profile->companyInterestTypes()->sync($data['clients'] ?? []);
            }
            if (in_array(self::TIMES, $missing, true)) {
                $this->saveTimes($profile->user_id, $data);
            }
        });

        if ($this->missing($profile) !== []) {
            $this->snooze($profile);
        }
    }

    private function saveTimes(int $userId, array $data): void
    {
        $mode = $data['meeting_mode'] ?? 'online';
        foreach ($data['days'] ?? [] as $day) {
            foreach ($data['hours'] ?? [] as $hour) {
                AvailabilitySlot::query()->create([
                    'user_id'      => $userId,
                    'weekday'      => (int) $day,
                    'starts_at'    => $hour,
                    'ends_at'      => Carbon::createFromFormat('H:i', $hour)->addHour()->format('H:i'),
                    'timezone'     => config('app.timezone', 'Europe/Rome'),
                    'meeting_mode' => $mode,
                    'location'     => $mode === 'in_person' ? ($data['location'] ?? null) : null,
                    'is_active'    => true,
                ]);
            }
        }
    }
}
