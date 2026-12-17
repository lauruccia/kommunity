<?php

namespace App\Console\Commands;

use App\Services\KMatch\KMatchTables;
use Illuminate\Console\Command;

/** Tavolo da 4: il primo del mese forma i gruppi e invia gli inviti (se il flag kmatch_tables è acceso). */
class PlanKMatchTables extends Command
{
    protected $signature = 'kommunity:kmatch-tables';

    protected $description = 'K-Match: crea i Tavoli da 4 del mese e invita i partecipanti';

    public function handle(KMatchTables $tables): int
    {
        if (! KMatchTables::enabled()) {
            $this->info('Tavolo da 4 spento (feature flag kmatch_tables).');

            return self::SUCCESS;
        }

        $this->info('Tavoli creati: ' . $tables->plan());

        return self::SUCCESS;
    }
}
