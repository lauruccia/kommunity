<?php

namespace App\Services;

use App\Models\FeatureFlag;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Service centralizzato per i feature flag.
 *
 * Esempi d'uso:
 *
 *   if (Features::enabled('stripe_checkout')) { ... }
 *
 *   @if(\App\Services\Features::enabled('analytics_personal'))
 *       @include('partials.dashboard-analytics')
 *   @endif
 *
 *   $payload = Features::settings('ai_matching');
 *
 * Tutti i lookup sono cachati per 30 minuti, invalidati automaticamente
 * dal model observer in App\Models\FeatureFlag.
 */
class Features
{
    /**
     * Prefisso cache key.
     */
    public const CACHE_PREFIX = 'feature_flag_';

    /**
     * TTL cache in minuti.
     */
    public const TTL_MINUTES = 30;

    /**
     * Verifica se una feature è abilitata. Resiliente al fatto che la tabella
     * potrebbe non esistere ancora (prima della migration → ritorna false).
     */
    public static function enabled(string $key, bool $default = false): bool
    {
        return self::isOn($key, $default) && self::allows($key, auth()->user());
    }

    /**
     * Interruttore acceso, senza guardare a chi è riservata la funzione (vedi audience()).
     * Per i comandi pianificati che filtrano da soli i destinatari.
     */
    public static function isOn(string $key, bool $default = false): bool
    {
        return (bool) Cache::remember(
            self::CACHE_PREFIX . $key,
            now()->addMinutes(self::TTL_MINUTES),
            function () use ($key, $default) {
                try {
                    $flag = FeatureFlag::query()->where('key', $key)->first();
                    return $flag ? (bool) $flag->is_enabled : $default;
                } catch (\Throwable) {
                    return $default;
                }
            }
        );
    }

    /**
     * A chi è riservata la funzione: 'tutti' (default), 'admin' oppure 'volontari'
     * (le persone elencate più gli admin). Si imposta in Admin › Feature flags con le
     * chiavi `pubblico` e `volontari` (email o ID separati da virgola).
     * Un valore scritto male vale 'admin': nel dubbio la funzione resta nascosta.
     */
    public static function audience(string $key): string
    {
        $value = mb_strtolower(trim((string) (self::settings($key)['pubblico'] ?? '')));

        return match ($value) {
            '', 'tutti' => 'tutti',
            'volontari' => 'volontari',
            default => 'admin',
        };
    }

    /** L'utente può vedere la funzione? Senza utente (ospiti, cron) solo se è per tutti. */
    public static function allows(string $key, ?User $user): bool
    {
        // Funzione non inclusa nell'abbonamento di questa persona
        if (\App\Support\PlanAbilities::blocksFeature($user, $key)) {
            return false;
        }

        $audience = self::audience($key);
        if ($audience === 'tutti') {
            return true;
        }
        if (! $user) {
            return false;
        }
        if ($user->hasAnyRole(['super-admin', 'admin-community'])) {
            return true;
        }

        return $audience === 'volontari' && array_intersect(
            [(string) $user->id, mb_strtolower((string) $user->email)],
            self::volunteers($key)
        ) !== [];
    }

    /**
     * ID degli utenti a cui è riservata la funzione, null = nessun limite.
     *
     * @return array<int,int>|null
     */
    public static function audienceUserIds(string $key): ?array
    {
        $audience = self::audience($key);
        if ($audience === 'tutti') {
            return null;
        }

        $ids = User::query()->whereHas('roles', fn ($q) => $q->whereIn('name', ['super-admin', 'admin-community']))->pluck('id');
        if ($audience === 'volontari') {
            $list = self::volunteers($key);
            $ids = $ids->merge(User::query()->whereIn('email', $list)
                ->orWhereIn('id', array_map('intval', array_filter($list, 'ctype_digit')))->pluck('id'));
        }

        return $ids->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return array<int,string> */
    private static function volunteers(string $key): array
    {
        $raw = mb_strtolower((string) (self::settings($key)['volontari'] ?? ''));

        return preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Inverso di enabled() — utile per chiarezza in alcune view.
     */
    public static function disabled(string $key, bool $default = true): bool
    {
        return ! self::enabled($key, ! $default);
    }

    /**
     * Restituisce le settings JSON del flag (array vuoto se assente).
     */
    public static function settings(string $key): array
    {
        return Cache::remember(
            self::CACHE_PREFIX . $key . '_settings',
            now()->addMinutes(self::TTL_MINUTES),
            function () use ($key) {
                try {
                    $flag = FeatureFlag::query()->where('key', $key)->first();
                    return $flag?->settings ?? [];
                } catch (\Throwable) {
                    return [];
                }
            }
        );
    }

    /**
     * Imposta enabled=true. Utile per i seeder.
     */
    public static function enable(string $key): void
    {
        FeatureFlag::query()->where('key', $key)->update(['is_enabled' => true]);
        self::forget($key);
    }

    /**
     * Imposta enabled=false.
     */
    public static function disable(string $key): void
    {
        FeatureFlag::query()->where('key', $key)->update(['is_enabled' => false]);
        self::forget($key);
    }

    /**
     * Invalida la cache di un singolo flag.
     */
    public static function forget(string $key): void
    {
        Cache::forget(self::CACHE_PREFIX . $key);
        Cache::forget(self::CACHE_PREFIX . $key . '_settings');
    }

    /**
     * Invalida tutta la cache feature flags (forza reload completo).
     */
    public static function flush(): void
    {
        try {
            FeatureFlag::query()->pluck('key')->each(fn ($k) => self::forget($k));
        } catch (\Throwable) {
            // Tabella non ancora creata: nulla da invalidare
        }
    }
}
