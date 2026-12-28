<?php

namespace App\Console\Commands;

use App\Services\Features;
use App\Services\KMatch\GiftGuests;
use App\Services\KMatch\GiftMeetings;
use Illuminate\Console\Command;

/** Regala un incontro: promemoria dell'incontro e della scadenza, cancellazione dei dati vecchi. */
class GiftMeetingEmails extends Command
{
    protected $signature = 'kommunity:gift-meetings';

    protected $description = 'Regala un incontro: promemoria alle persone invitate e pulizia dei dati';

    public function handle(GiftGuests $guests): int
    {
        rescue(fn () => $guests->prune());
        if (! Features::isOn(GiftMeetings::FLAG)) {
            $this->info('Regala un incontro spento (feature flag gift_meeting).');

            return self::SUCCESS;
        }
        $this->info("Promemoria incontri: {$guests->sendMeetingReminders()}, inviti in scadenza: {$guests->sendExpiryReminders()}.");

        return self::SUCCESS;
    }
}
