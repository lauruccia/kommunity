<?php

namespace App\Console\Commands;

use App\Models\PlanetChatMessage;
use Illuminate\Console\Command;

/**
 * Chat Pianeta temporanea: cancella i messaggi più vecchi di N giorni (default 30).
 * Gira ogni notte dallo scheduler (schedule:run nel cron di cPanel).
 */
class PrunePlanetChat extends Command
{
    public const DEFAULT_DAYS = 30;

    protected $signature = 'kommunity:planet-chat-prune {--days=30 : Giorni di conservazione dei messaggi}';

    protected $description = 'Chat Pianeta: cancella i messaggi più vecchi di 30 giorni';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = 0;
        PlanetChatMessage::query()
            ->where('created_at', '<', $cutoff)
            ->select('id')
            ->chunkById(500, function ($rows) use (&$deleted) {
                $deleted += PlanetChatMessage::query()->whereIn('id', $rows->pluck('id'))->delete();
            });

        $this->info("Chat Pianeta: cancellati {$deleted} messaggi più vecchi di {$days} giorni.");

        return self::SUCCESS;
    }
}
