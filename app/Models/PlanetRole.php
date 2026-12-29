<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Ruolo globale della piattaforma, assegnabile ai membri nei Pianeti.
 *
 * I permessi sono stringhe libere che il codice controlla via
 * User::hasPlanetPermission($permission, $planetId).
 *
 * Permessi disponibili:
 *   forum.moderate   → può eliminare/bloccare post e thread nel pianeta
 *   members.invite   → può inviare inviti al pianeta
 *   members.approve  → può accettare/rifiutare candidature e richieste di ingresso
 *   members.manage   → può rimuovere membri dal pianeta
 *   roles.assign     → può assegnare ruoli, mai con più permessi dei propri
 *   discounts.manage → vede e cambia i codici sconto dell'abbonamento
 *   limits.manage    → può cambiare numero massimo di membri e limite per professione
 *   planet.edit      → può modificare descrizione e copertina
 *   events.manage    → può creare/modificare/cancellare eventi del pianeta
 *   content.pin      → può mettere in evidenza contenuti
 *   announcements    → può pubblicare annunci nel pianeta
 */
class PlanetRole extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'permissions',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'sort_order'  => 'integer',
        ];
    }

    // ── Boot ─────────────────────────────────────────────────────────────────

    protected static function booted(): void
    {
        static::creating(function (PlanetRole $role): void {
            if (empty($role->slug)) {
                $role->slug = Str::slug($role->name);
            }
        });
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Verifica se questo ruolo include un dato permesso. */
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? [], true);
    }

    /**
     * Elenco canonico di tutti i permessi disponibili.
     * Usato come opzioni nei form Filament.
     */
    public static function availablePermissions(): array
    {
        return [
            'forum.moderate'  => 'Forum – moderare post e thread',
            'members.invite'  => 'Utenti – inviare inviti al pianeta',
            'members.approve' => 'Utenti – accettare o rifiutare candidature e richieste',
            'members.manage'  => 'Utenti – rimuovere utenti dal pianeta',
            'events.manage'   => 'Eventi – creare e gestire eventi del pianeta',
            'roles.assign'    => 'Utenti – assegnare i ruoli agli altri utenti',
            'discounts.manage' => 'Abbonamento – vedere e cambiare i codici sconto',
            'limits.manage'   => 'Limiti – numero massimo di membri e professioni',
            'planet.edit'     => 'Scheda – descrizione e copertina del pianeta',
            'content.pin'     => 'Contenuti – mettere in evidenza',
            'announcements'   => 'Annunci – pubblicare annunci nel pianeta',
        ];
    }

    /** Permessi assegnabili al singolo leader (Pianeti › Leader › Permessi). */
    public static function leaderPermissions(): array
    {
        return array_intersect_key(self::availablePermissions(), array_flip(\App\Support\PlanetAccess::ALL));
    }
}
