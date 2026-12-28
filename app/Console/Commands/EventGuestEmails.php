<?php

namespace App\Console\Commands;

use App\Services\EventGuests;
use App\Services\Features;
use Illuminate\Console\Command;

/** Ospiti agli eventi: promemoria del giorno prima, candidatura dopo l'evento, cancellazione dei dati vecchi. */
class EventGuestEmails extends Command
{
    protected $signature = 'kommunity:event-guests';

    protected $description = 'Ospiti agli eventi: promemoria, invito a candidarsi e pulizia';

    public function handle(EventGuests $guests): int
    {
        rescue(fn () => $guests->prune());
        if (! Features::isOn(EventGuests::FLAG)) {
            $this->info('Ospiti agli eventi spento (feature flag event_guests).');

            return self::SUCCESS;
        }
        $this->info("Promemoria: {$guests->sendReminders()}, inviti a candidarsi: {$guests->sendFollowups()}.");

        return self::SUCCESS;
    }
}
