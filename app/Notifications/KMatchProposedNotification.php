<?php

namespace App\Notifications;

use App\Models\MemberMatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class KMatchProposedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly MemberMatch $match) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $other = $this->match->matchedUser;
        $mail = (new MailMessage)
            ->subject(__('kmatch.mail_subject', ['score' => $this->match->score]))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('kmatch.mail_intro', ['name' => $other?->name, 'score' => $this->match->score]));

        foreach (KMatchText::reasons($this->match, $other?->name) as $reason) {
            $mail->line('• ' . $reason);
        }

        return $mail
            ->line(__('kmatch.mail_next'))
            ->action(__('kmatch.mail_cta'), route('kmatch.show', $this->match))
            ->line(__('kmatch.mail_feedback', ['days' => max(1, (int) now()->diffInDays($this->match->expires_at ?? now()->addDays(21), true))]))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => __('kmatch.push_title', ['score' => $this->match->score]),
            'body'  => __('kmatch.push_body', ['name' => $this->match->matchedUser?->name]),
            'url'   => route('kmatch.show', $this->match),
            'tag'   => 'kmatch-' . $this->match->id,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'kmatch_proposed',
            'title' => __('kmatch.push_title', ['score' => $this->match->score]),
            'body'  => __('kmatch.push_body', ['name' => $this->match->matchedUser?->name]),
            'url'   => route('kmatch.show', $this->match),
            'icon'  => '✨',
        ];
    }
}
