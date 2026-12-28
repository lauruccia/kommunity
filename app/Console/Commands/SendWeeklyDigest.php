<?php

namespace App\Console\Commands;

use App\Enums\MemberProfileStatus;
use App\Models\User;
use App\Notifications\WeeklyDigestNotification;
use App\Services\Features;
use App\Services\PlanetDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Riepilogo settimanale del Pianeta (flag weekly_digest).
 * Ogni membro attivo lo riceve una volta a settimana, solo se c'è qualcosa da dire.
 * Chi si è disiscritto dalla categoria "digest" non riceve l'email (BlockOptedOutEmails),
 * ma campanella e push restano.
 */
class SendWeeklyDigest extends Command
{
    protected $signature = 'kommunity:weekly-digest {--user= : Solo per questo utente (id)} {--force : Invia anche se già inviato questa settimana}';

    protected $description = 'Invia il riepilogo settimanale del Pianeta ai membri attivi';

    public function handle(PlanetDigest $digest): int
    {
        if (! Features::enabled('weekly_digest')) {
            $this->info('Riepilogo settimanale spento (feature flag weekly_digest).');

            return self::SUCCESS;
        }

        $week = now()->format('o-W');
        $sent = 0;
        $skipped = 0;

        $query = User::query()
            ->whereNotNull('email_verified_at')
            ->whereHas('memberProfile', fn ($q) => $q->where('is_active', true)
                ->where(fn ($q2) => $q2->whereNull('status')->orWhere('status', MemberProfileStatus::Active->value)));

        if ($this->option('user')) {
            $query->whereKey((int) $this->option('user'));
        }

        $query->with('memberProfile')->chunkById(100, function ($users) use ($digest, $week, &$sent, &$skipped): void {
            foreach ($users as $user) {
                try {
                    $locale = $user->locale ?: config('app.locale');
                    app()->setLocale($locale);
                    $data = $digest->forUser($user);
                    if ($digest->isEmpty($data)) {
                        $skipped++;

                        continue;
                    }

                    $cacheKey = "weekly_digest:{$week}:{$user->id}";
                    if (! $this->option('force') && ! Cache::add($cacheKey, true, now()->addDays(8))) {
                        continue;
                    }

                    $user->notify((new WeeklyDigestNotification(self::serialize($data, $locale)))->locale($locale));
                    $sent++;
                } catch (\Throwable $e) {
                    Log::warning('Riepilogo settimanale non inviato', ['user' => $user->id, 'error' => $e->getMessage()]);
                }
            }
        });

        app()->setLocale(config('app.locale'));
        $this->info("Riepilogo settimanale ({$week}): {$sent} inviati, {$skipped} senza novità.");

        return self::SUCCESS;
    }

    /** Solo dati semplici: la notifica va in coda. */
    public static function serialize(array $d, string $locale): array
    {
        return [
            'planet'       => $d['planet'],
            'new_members'  => $d['new_members']->map(fn ($m) => (array) $m)->all(),
            'board'        => $d['board']->map(fn ($p) => [
                'type'   => $p->type,
                'title'  => $p->title,
                'author' => $p->user?->name,
            ])->all(),
            'events'       => $d['events']->map(fn ($e) => [
                'title' => $e->title,
                'date'  => $e->starts_at->copy()->locale($locale)->translatedFormat('D j M, H:i'),
            ])->all(),
            'unread'       => $d['unread']->map(fn ($u) => (array) $u)->all(),
            'unread_total' => $d['unread_total'],
            'open_matches' => $d['open_matches'],
            'favors'       => $d['favors'],
            'network'      => $d['network']->map(fn ($n) => (array) $n)->all(),
        ];
    }
}
