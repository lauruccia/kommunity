<?php

namespace App\Services;

use App\Models\MemberProfile;
use App\Models\User;

/**
 * I tre dati che servono per usare Kommunity: professione, città e telefono.
 * Finché ne manca uno, le sezioni riservate rimandano alla pagina breve /profile/essenziali.
 */
class ProfileEssentials
{
    public const FIELDS = ['profession', 'city', 'phone'];

    /** @return array<int,string> campi mancanti, nell'ordine di FIELDS */
    public static function missing(?MemberProfile $profile): array
    {
        if (! $profile) {
            return self::FIELDS;
        }

        return array_values(array_filter(self::FIELDS, fn (string $field) => match ($field) {
            'profession' => blank($profile->profession_id) && $profile->professions->isEmpty(),
            'city'       => blank($profile->city_id),
            'phone'      => blank($profile->phone),
        }));
    }

    public static function isComplete(?MemberProfile $profile): bool
    {
        return self::missing($profile) === [];
    }

    /** Dove mandare chi deve completare il profilo. */
    public static function urlFor(?User $user): string
    {
        return $user?->memberProfile?->onboarding_completed ? route('profile.edit') : route('profile.essentials');
    }

    /** "la tua professione e la tua città", nella lingua attiva. */
    public static function sentence(array $fields): string
    {
        $names = array_map(fn (string $f) => __('profile_essentials.missing_' . $f), $fields);
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names) . ' ' . __('profile_essentials.and') . ' ' . $last;
    }
}
