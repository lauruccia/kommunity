<?php

namespace App\Console\Commands;

use App\Services\PlanetStars;
use Illuminate\Console\Command;

/** Il primo del mese assegna il riconoscimento mensile di ogni Pianeta per il mese passato. */
class AwardPlanetStars extends Command
{
    protected $signature = 'kommunity:planet-star';

    protected $description = 'Assegna la Stella del Pianeta del mese passato (se il flag planet_star è acceso)';

    public function handle(PlanetStars $stars): int
    {
        if (! PlanetStars::enabled()) {
            $this->info('Stella del Pianeta spenta (feature flag planet_star).');

            return self::SUCCESS;
        }

        $this->info('Stelle assegnate: ' . $stars->award(now()->subMonthNoOverflow()));

        return self::SUCCESS;
    }
}
