<?php

namespace App\Services;

use App\Models\User;
use App\Support\PlanetAccess;
use Illuminate\Notifications\Notification;

/** Invio degli avvisi sulle attività: nella lingua di chi riceve, senza mai bloccare l'operazione. */
class Activity
{
    public static function tell(?User $user, Notification $notification): void
    {
        if (! $user) {
            return;
        }
        try {
            // Una copia per persona: la lingua cambia da una all'altra
            $user->notify((clone $notification)->locale($user->locale ?: config('app.locale')));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function tellAdmins(Notification $notification): void
    {
        PlanetAccess::admins()->reject(fn (User $u) => $u->id === auth()->id())
            ->each(fn (User $u) => self::tell($u, $notification));
    }
}
