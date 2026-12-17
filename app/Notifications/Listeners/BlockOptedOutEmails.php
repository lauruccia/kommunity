<?php

namespace App\Notifications\Listeners;

use App\Models\User;
use App\Services\EmailPreferences;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * Blocca le email delle categorie che l'utente ha disattivato.
 * Restituire false da un listener di NotificationSending annulla l'invio
 * solo su quel canale: campanella (database) e push partono comunque.
 */
class BlockOptedOutEmails
{
    public function handle(NotificationSending $event): ?bool
    {
        if ($event->channel !== 'mail' || ! $event->notifiable instanceof User) {
            return null;
        }

        $category = EmailPreferences::categoryFor($event->notification);

        if ($category !== null && ! EmailPreferences::allows($event->notifiable, $category)) {
            return false;
        }

        return null;
    }
}
