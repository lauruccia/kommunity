<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;
use App\Support\PlanetAccess;

class EventPolicy
{
    /**
     * Determina se l'utente può visualizzare un evento (deve essere pubblicato,
     * salvo che ne sia il manager).
     */
    public function view(User $user, Event $event): bool
    {
        if ((bool) $event->is_published) {
            return true;
        }

        return $this->canManage($user, $event);
    }

    /**
     * Può creare eventi: admin, chi ha il permesso "gestire-eventi" oppure
     * il permesso eventi in almeno un Pianeta (leader e collaboratori).
     */
    public function create(User $user): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        if ($user->can('gestire-eventi')) {
            return true;
        }

        return ! empty($this->managedChapterIds($user));
    }

    /**
     * Può gestire (modificare/cancellare/invitare) un evento specifico.
     */
    public function manage(User $user, Event $event): bool
    {
        return $this->canManage($user, $event);
    }

    /**
     * Può inviare inviti per l'evento: stessa logica di manage.
     */
    public function invite(User $user, Event $event): bool
    {
        return $this->canManage($user, $event);
    }

    /**
     * Può annullare l'evento.
     */
    public function cancel(User $user, Event $event): bool
    {
        return $this->canManage($user, $event);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    protected function canManage(User $user, Event $event): bool
    {
        if ($this->isAdmin($user) || $user->can('gestire-eventi')) {
            return true;
        }

        return in_array($event->chapter_id, $this->managedChapterIds($user), true);
    }

    protected function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin-community']);
    }

    /** Pianeti in cui l'utente può gestire gli eventi. */
    protected function managedChapterIds(User $user): array
    {
        return PlanetAccess::chapterIds($user, PlanetAccess::EVENTS);
    }
}
