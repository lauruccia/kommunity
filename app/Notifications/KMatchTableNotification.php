<?php

namespace App\Notifications;

use App\Models\KMatchTable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invito al Tavolo da 4 del mese. */
class KMatchTableNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly KMatchTable $table) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $others = $this->table->members()->with('user.memberProfile.professions')->get()
            ->where('user_id', '!=', $notifiable->id)
            ->map(fn ($m) => trim($m->user?->name . ' (' . $m->user?->memberProfile?->professions->pluck('name')->take(1)->join('') . ')', ' ()'))
            ->values();

        return (new MailMessage)
            ->subject(__('kmatch_extra.table_subject', ['date' => $this->table->scheduled_at->translatedFormat('l j F, H:i')]))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('kmatch_extra.table_line', ['date' => $this->table->scheduled_at->translatedFormat('l j F Y, H:i')]))
            ->line(__('kmatch_extra.table_with', ['names' => $others->join(', ')]))
            ->action(__('kmatch_extra.table_cta'), route('kmatch.tables'))
            ->line(__('kmatch_extra.table_footer'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'kmatch_table',
            'title' => __('kmatch_extra.table_subject', ['date' => $this->table->scheduled_at->translatedFormat('j F, H:i')]),
            'body'  => '',
            'url'   => route('kmatch.tables'),
            'icon'  => '🍽️',
        ];
    }
}
