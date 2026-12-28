<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Il tuo prossimo match": da quando può arrivarne un altro. I pulsanti aprono una pagina di conferma. */
class KMatchNextDateNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly CarbonInterface $from) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('kmatch_rhythm.mail_subject', $this->params()))
            ->markdown('emails.kmatch-next-date', [
                'greeting' => __('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]),
                'date'     => $this->params()['date'],
            ]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'kmatch_next_date',
            'title' => __('kmatch_rhythm.mail_subject', $this->params()),
            'body'  => __('kmatch_rhythm.mail_line', $this->params()),
            'url'   => route('kmatch.rhythm'),
            'icon'  => '🗓️',
        ];
    }

    /** @return array{date:string} */
    private function params(): array
    {
        return ['date' => $this->from->translatedFormat('l j F')];
    }
}
