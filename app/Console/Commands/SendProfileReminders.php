<?php

namespace App\Console\Commands;

use App\Services\ProfileReminders;
use Illuminate\Console\Command;

/** Promemoria a chi non ha ancora indicato professione, città o telefono. */
class SendProfileReminders extends Command
{
    protected $signature = 'kommunity:profile-reminders';

    protected $description = 'Ricorda di completare il profilo a chi non lo ha ancora fatto (massimo 3 messaggi)';

    public function handle(ProfileReminders $reminders): int
    {
        if (! ProfileReminders::enabled()) {
            $this->info('Promemoria profilo spenti (feature flag profile_reminders).');

            return self::SUCCESS;
        }

        $this->info('Promemoria profilo inviati: ' . $reminders->run() . '.');

        return self::SUCCESS;
    }
}
