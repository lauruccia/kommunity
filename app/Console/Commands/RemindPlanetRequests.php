<?php

namespace App\Console\Commands;

use App\Services\PlanetReminders;
use Illuminate\Console\Command;

/** Posti liberi e richieste dimenticate: avvisa leader e admin. */
class RemindPlanetRequests extends Command
{
    protected $signature = 'kommunity:planet-requests';

    protected $description = 'Avvisa leader e admin di posti liberi e richieste senza risposta';

    public function handle(PlanetReminders $reminders): int
    {
        $this->info('Posti liberi segnalati: ' . $reminders->freeSeats());
        $this->info('Promemoria inviati: ' . $reminders->forgotten());

        return self::SUCCESS;
    }
}
