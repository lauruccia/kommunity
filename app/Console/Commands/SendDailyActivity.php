<?php

namespace App\Console\Commands;

use App\Enums\MemberProfileStatus;
use App\Models\User;
use App\Notifications\DailyActivityNotification;
use App\Services\DailyActivity;
use App\Services\EmailPreferences;
use App\Services\Features;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Riepilogo del giorno (flag daily_digest): al massimo un'email al giorno, solo con novità non ancora viste. */
class SendDailyActivity extends Command
{
    protected $signature = 'kommunity:daily-activity';

    protected $description = 'Invia il riepilogo del giorno a chi non ha ancora visto le novità';

    public function handle(DailyActivity $activity): int
    {
        if (! Features::isOn(DailyActivity::FLAG)) {
            $this->info('Riepilogo del giorno spento (feature flag daily_digest).');

            return self::SUCCESS;
        }

        $sent = 0;
        User::query()->whereNotNull('email_verified_at')
            ->whereHas('memberProfile', fn ($q) => $q->where('is_active', true)
                ->where(fn ($q2) => $q2->whereNull('status')->orWhere('status', MemberProfileStatus::Active->value)))
            ->with('memberProfile')
            ->chunkById(100, function ($users) use ($activity, &$sent): void {
                foreach ($users as $user) {
                    try {
                        if (! Features::allows(DailyActivity::FLAG, $user) || ! EmailPreferences::allows($user, 'daily')) {
                            continue;
                        }
                        $locale = $user->locale ?: config('app.locale');
                        app()->setLocale($locale);
                        $data = $activity->forUser($user, now()->subDay());
                        if ($activity->isEmpty($data) || ! Cache::add('daily_activity:' . today()->toDateString() . ':' . $user->id, true, now()->addDays(2))) {
                            continue;
                        }
                        $user->notify((new DailyActivityNotification($data))->locale($locale));
                        $sent++;
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });
        app()->setLocale(config('app.locale'));
        $this->info("Riepilogo del giorno: {$sent} inviati.");

        return self::SUCCESS;
    }
}
