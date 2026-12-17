<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\EmailPreferences;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Notification;

/**
 * Canale mail di Kommunity: identico a quello di Laravel, ma passa al
 * template il link "Gestisci le email" e, per le notifiche con una
 * categoria (vedi EmailPreferences::MAP), il link di disiscrizione
 * firmato + l'header List-Unsubscribe.
 */
class KommunityMailChannel extends MailChannel
{
    protected mixed $currentNotifiable = null;

    public function send($notifiable, Notification $notification)
    {
        $this->currentNotifiable = $notifiable;

        try {
            return parent::send($notifiable, $notification);
        } finally {
            $this->currentNotifiable = null;
        }
    }

    protected function additionalMessageData($notification)
    {
        $data = parent::additionalMessageData($notification);

        if (! $this->currentNotifiable instanceof User) {
            return $data;
        }

        $data['kmPrefsUrl'] = route('profile.notifications.edit');

        $category = EmailPreferences::categoryFor($notification);
        if ($category !== null) {
            $data['kmUnsubscribeUrl'] = EmailPreferences::unsubscribeUrl($this->currentNotifiable, $category);
        }

        return $data;
    }

    protected function buildMessage($mailMessage, $notifiable, $notification, $message)
    {
        parent::buildMessage($mailMessage, $notifiable, $notification, $message);

        $category = EmailPreferences::categoryFor($notification);
        if ($notifiable instanceof User && $category !== null) {
            $mailMessage->getHeaders()->addTextHeader(
                'List-Unsubscribe',
                '<' . EmailPreferences::unsubscribeUrl($notifiable, $category) . '>'
            );
        }
    }
}
