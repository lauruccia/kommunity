<?php

namespace App\Console\Commands;

use App\Services\MonthlyMeeting;
use Illuminate\Console\Command;

/** Incontro online del mese: crea l'evento quando manca poco (se il flag monthly_meeting è acceso). */
class PlanMonthlyMeeting extends Command
{
    protected $signature = 'kommunity:monthly-meeting';

    protected $description = 'Crea l\'incontro online del mese per tutta Kommunity';

    public function handle(MonthlyMeeting $meeting): int
    {
        $event = $meeting->ensure();
        $this->info($event ? "Creato: {$event->title}, {$event->starts_at->format('d/m/Y H:i')}." : 'Nessun incontro da creare.');

        return self::SUCCESS;
    }
}
