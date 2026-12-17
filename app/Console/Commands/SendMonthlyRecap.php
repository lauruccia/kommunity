<?php

namespace App\Console\Commands;

use App\Enums\MemberProfileStatus;
use App\Models\User;
use App\Notifications\MonthlyRecapNotification;
use App\Services\MonthlyRecap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Email "Il tuo mese": il primo del mese, a ogni membro attivo, i numeri del mese passato.
 * Chi si è disiscritto dalla categoria "recap" non la riceve (BlockOptedOutEmails).
 * Ogni utente la riceve una sola volta al mese, anche se il comando gira più volte.
 */
class SendMonthlyRecap extends Command
{
    protected $signature = 'kommunity:monthly-recap {--user= : Solo per questo utente (id)} {--force : Invia anche se già inviata questo mese}';

    protected $description = 'Invia l\'email mensile "Il tuo mese" ai membri attivi';

    public function handle(MonthlyRecap $recap): int
    {
        if (! \App\Services\Features::enabled('monthly_recap', true)) {
            $this->info('Email "Il tuo mese" spenta (feature flag monthly_recap).');

            return self::SUCCESS;
        }

        $from = now()->subMonthNoOverflow()->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $key = $from->format('Y-m');
        $sent = 0;

        $query = User::query()
            ->whereNotNull('email_verified_at')
            ->whereHas('memberProfile', fn ($q) => $q->where('is_active', true)
                ->where(fn ($q2) => $q2->whereNull('status')->orWhere('status', MemberProfileStatus::Active->value)));

        if ($this->option('user')) {
            $query->whereKey((int) $this->option('user'));
        }

        $query->chunkById(200, function ($users) use ($recap, $from, $to, $key, &$sent): void {
            foreach ($users as $user) {
                $cacheKey = "monthly_recap:{$key}:{$user->id}";
                if (! $this->option('force') && ! Cache::add($cacheKey, true, now()->addDays(40))) {
                    continue;
                }

                try {
                    $locale = $user->locale ?: config('app.locale');
                    $stats = $recap->stats($user, $from, $to);
                    $month = $from->copy()->locale($locale)->translatedFormat('F Y');
                    $notification = (new MonthlyRecapNotification($stats, $month, $recap->tip($stats)))->locale($locale);
                    $user->notify($notification);
                    $sent++;
                } catch (\Throwable $e) {
                    Log::warning('Il tuo mese: email non inviata', ['user' => $user->id, 'error' => $e->getMessage()]);
                }
            }
        });

        $this->info("Il tuo mese ({$key}): {$sent} email in coda.");

        return self::SUCCESS;
    }
}
