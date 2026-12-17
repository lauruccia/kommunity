<?php

namespace App\Console\Commands;

use App\Services\OneToOne\OneToOneExpiry;
use Illuminate\Console\Command;

/** Richieste One-to-One senza risposta → "Scaduta" (vedi OneToOneExpiry). */
class ExpireOneToOneRequests extends Command
{
    protected $signature = 'kommunity:one-to-one-expire';

    protected $description = 'One-to-One: segna come scadute le richieste senza risposta';

    public function handle(OneToOneExpiry $expiry): int
    {
        $r = $expiry->run();
        $this->info("One-to-One scaduti: {$r['expired']}, avvisi inviati: {$r['notified']}.");

        return self::SUCCESS;
    }
}
