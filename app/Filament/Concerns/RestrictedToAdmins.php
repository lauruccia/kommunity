<?php

namespace App\Filament\Concerns;

/**
 * Limita una risorsa Filament agli amministratori della community.
 *
 * Senza canViewAny() Filament considera la risorsa accessibile a chiunque
 * entri nel pannello /admin (es. leader-capitolo). Le risorse possono
 * indicare in $adminPermission un permesso Spatie che concede l'accesso
 * anche a chi non ha i ruoli admin.
 */
trait RestrictedToAdmins
{
    public static function canViewAny(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['super-admin', 'admin-community'])) {
            return true;
        }

        $permission = static::adminPermission();

        return $permission !== null && $user->can($permission);
    }

    protected static function adminPermission(): ?string
    {
        return null;
    }
}
