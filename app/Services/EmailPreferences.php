<?php

namespace App\Services;

use App\Models\User;
use App\Notifications;
use Illuminate\Support\Facades\URL;

/**
 * Preferenze email dell'utente, per categoria.
 *
 * - Le preferenze sono in `users.email_preferences` (JSON): ['matches' => false, ...].
 *   Una categoria assente vale "attiva" (default opt-in, come prima).
 * - Le email di servizio (verifica, password, benvenuto, abbonamento,
 *   candidatura) NON hanno categoria e partono sempre.
 * - Il blocco vale solo per il canale mail: campanella e push restano.
 *   Vedi App\Listeners\BlockOptedOutEmails.
 */
class EmailPreferences
{
    public const CATEGORIES = [
        'one_to_one',
        'messages',
        'referrals',
        'events',
        'matches',
        'recap',
    ];

    /** Notifica → categoria. Le classi non elencate sono email di servizio. */
    public const MAP = [
        Notifications\OneToOneReceivedNotification::class        => 'one_to_one',
        Notifications\OneToOneStatusChangedNotification::class   => 'one_to_one',
        Notifications\OneToOneReminderNotification::class        => 'one_to_one',
        Notifications\OneToOneExpiredNotification::class         => 'one_to_one',
        Notifications\NewMessageNotification::class              => 'messages',
        Notifications\ForumReplyNotification::class              => 'messages',
        Notifications\ReferralReceivedNotification::class        => 'referrals',
        Notifications\ReferralConfirmedNotification::class       => 'referrals',
        Notifications\ReferralClientConfirmedNotification::class => 'referrals',
        Notifications\ReferralClientReferredNotification::class  => 'referrals',
        Notifications\ReferralValueDeclaredNotification::class   => 'referrals',
        Notifications\EventInvitationNotification::class         => 'events',
        Notifications\EventReminderNotification::class           => 'events',
        Notifications\EventCancelledNotification::class          => 'events',
        Notifications\KMatchProposedNotification::class          => 'matches',
        Notifications\KMatchReminderNotification::class          => 'matches',
        Notifications\KMatchIntroductionNotification::class      => 'matches',
        Notifications\KMatchTableNotification::class             => 'matches',
        Notifications\PlanetStarNotification::class              => 'matches',
        Notifications\MonthlyRecapNotification::class            => 'recap',
    ];

    public static function categoryFor(object $notification): ?string
    {
        return self::MAP[$notification::class] ?? null;
    }

    public static function allows(User $user, string $category): bool
    {
        $prefs = $user->email_preferences ?? [];

        return ! array_key_exists($category, $prefs) || (bool) $prefs[$category];
    }

    /** @param array<string,bool> $values */
    public static function update(User $user, array $values): void
    {
        $prefs = $user->email_preferences ?? [];
        foreach (self::CATEGORIES as $category) {
            if (array_key_exists($category, $values)) {
                $prefs[$category] = (bool) $values[$category];
            }
        }
        $user->forceFill(['email_preferences' => $prefs])->save();
    }

    /** Link firmato (senza login) per disiscriversi da una categoria. */
    public static function unsubscribeUrl(User $user, string $category): string
    {
        return URL::signedRoute('email.unsubscribe', [
            'user'     => $user->id,
            'category' => $category,
        ]);
    }
}
