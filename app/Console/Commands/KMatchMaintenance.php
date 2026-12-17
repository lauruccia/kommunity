<?php

namespace App\Console\Commands;

use App\Services\KMatch\KMatchService;
use Illuminate\Console\Command;

/**
 * Manutenzione giornaliera K-Match: promemoria a 7/14 giorni, scadenza a 21
 * con nuovo match, richiesta feedback dopo i One-to-One completati.
 */
class KMatchMaintenance extends Command
{
    protected $signature = 'kommunity:kmatch-maintenance';

    protected $description = 'K-Match: promemoria, scadenze e richieste di feedback';

    public function handle(KMatchService $kmatch): int
    {
        if (! KMatchService::enabled()) {
            $this->info('K-Match disattivato (feature flag ai_matching).');

            return self::SUCCESS;
        }

        $s = $kmatch->maintenance();
        $this->info("Promemoria: {$s['reminded']}, scaduti: {$s['expired']}, sostituiti: {$s['replaced']}, completati: {$s['completed']}.");

        return self::SUCCESS;
    }
}
