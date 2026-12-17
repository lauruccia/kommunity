<?php

namespace App\Notifications\Concerns;

use App\Enums\OneToOneStatus;
use App\Models\OneToOneRequest;
use App\Services\Calendar\IcsCalendar;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Per i One-to-One confermati con data: allega il file .ics, aggiunge il
 * link "Aggiungi a Google Calendar" e il link della videochiamata.
 */
trait AttachesOneToOneCalendar
{
    protected function withCalendar(MailMessage $mail, OneToOneRequest $r, int $viewerId): MailMessage
    {
        if ($r->status !== OneToOneStatus::Accepted) {
            return $mail;
        }

        if ($r->meeting_mode === 'online' && $r->meeting_link) {
            $mail->line(__('calendar.mail_video', ['url' => $r->meeting_link]));
        }

        $item = IcsCalendar::forOneToOne($r, $viewerId);
        if ($item === null) {
            return $mail;
        }

        return $mail
            ->line(__('calendar.mail_add', ['google' => IcsCalendar::googleUrl($item), 'outlook' => IcsCalendar::outlookUrl($item)]))
            ->attachData(IcsCalendar::ics($item), 'one-to-one.ics', ['mime' => 'text/calendar; charset=utf-8; method=PUBLISH']);
    }
}
