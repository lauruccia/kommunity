<?php

namespace App\Policies;

use App\Models\AvailabilitySlot;
use App\Models\User;

/**
 * Slot di disponibilità. Separata da OneToOnePolicy: i suoi metodi accettano
 * solo una OneToOneRequest e il pannello admin andava in errore 500.
 * L'accesso dal pannello admin è regolato da RestrictedToAdmins nella Resource.
 */
class AvailabilitySlotPolicy
{
    /**
     * Dal sito può eliminare uno slot solo il proprietario.
     */
    public function deleteSlot(User $user, AvailabilitySlot $slot): bool
    {
        return $slot->user_id === $user->id;
    }
}
