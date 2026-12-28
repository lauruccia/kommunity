<?php

namespace App\Notifications;

use App\Models\ForumPost;
use App\Models\ForumThread;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ForumReplyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly ForumThread $thread,
        private readonly ForumPost $post,
        public readonly bool $ownThread = true,
        public readonly bool $withMail = true,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->withMail ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $replier = $this->post->user;
        $url     = route('forum.show', $this->thread);
        $preview = mb_strimwidth(strip_tags($this->post->content), 0, 120, '…');

        return (new MailMessage)
            ->subject(__('activity.forum_reply_subject', ['name' => $replier->name, 'title' => $this->thread->title]))
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__($this->ownThread ? 'activity.forum_reply_own' : 'activity.forum_reply_followed', ['name' => $replier->name, 'title' => $this->thread->title]))
            ->line('"' . $preview . '"')
            ->action(__('activity.forum_reply_cta'), $url)
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'forum_reply',
            'title' => __('activity.forum_reply_bell', ['name' => $this->post->user->name]),
            'body'  => mb_strimwidth($this->thread->title, 0, 80, '…'),
            'url'   => route('forum.show', $this->thread),
            'icon'  => '💬',
            'actor' => $this->post->user->name,
        ];
    }
}
