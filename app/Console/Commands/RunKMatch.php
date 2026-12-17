<?php

namespace App\Console\Commands;

use App\Services\KMatch\KMatchService;
use Illuminate\Console\Command;

/**
 * Calcolo settimanale K-Match (schedulato il lunedì alle 8:00).
 * Gated dal feature flag `ai_matching`: se spento non fa nulla.
 */
class RunKMatch extends Command
{
    protected $signature = 'kommunity:kmatch-run
                            {--user= : Calcola solo per questo utente (ID)}
                            {--ignore-frequency : Ignora la frequenza scelta dagli utenti}';

    protected $description = 'K-Match: genera i nuovi match e invia le notifiche';

    public function handle(KMatchService $kmatch): int
    {
        if (! KMatchService::enabled()) {
            $this->info('K-Match disattivato (feature flag ai_matching).');

            return self::SUCCESS;
        }

        $run = $kmatch->run(
            $this->option('user') ? (int) $this->option('user') : null,
            ! $this->option('ignore-frequency'),
        );

        $this->info("Utenti considerati: {$run->users_considered}. Coppie create: {$run->pairs_created}.");

        return self::SUCCESS;
    }
}
