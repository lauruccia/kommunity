<?php

namespace App\Console\Commands;

use App\Services\PlanetAnnouncements;
use Illuminate\Console\Command;

/** Invia le comunicazioni programmate dei Pianeti. */
class SendPlanetAnnouncements extends Command
{
    protected $signature = 'kommunity:planet-announcements';

    protected $description = 'Invia le comunicazioni programmate dai leader';

    public function handle(PlanetAnnouncements $announcements): int
    {
        $this->info('Comunicazioni inviate: ' . $announcements->sendDue());

        return self::SUCCESS;
    }
}
