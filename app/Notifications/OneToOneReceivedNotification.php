<?php

namespace App\Notifications;

use App\Models\OneToOneRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OneToOneReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use \App\Notifications\Concerns\AttachesOneToOneCalendar;

    public function __construct(
        private readonly OneToOneRequest $oneToOneRequest,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    /** Prenotazione su uno slot libero: l'incontro è già confermato. */
    private function isConfirmed(): bool
    {
        return $this->oneToOneRequest->status === \App\Enums\OneToOneStatus::Accepted;
    }

    private function when(): string
    {
        return $this->oneToOneRequest->requested_at?->format('d/m/Y H:i') ?? '—';
    }

    public function toWebPush(object $notifiable): array
    {
        $requester = $this->oneToOneRequest->requester;

        if ($this->isConfirmed()) {
            return [
                'title' => __('one_to_one.booked_title', ['name' => $requester->name ?? '—']),
                'body'  => __('one_to_one.booked_body', ['when' => $this->when()]),
                'url'   => route('one-to-ones.index', ['request' => $this->oneToOneRequest->id]),
                'tag'   => 'one-to-one-' . $this->oneToOneRequest->id,
            ];
        }

        return [
            'title' => __('push.one_to_one_received_title'),
            'body'  => __('push.one_to_one_received_body', [
                'name' => $requester->name ?? '—',
                'goal' => \Illuminate\Support\Str::limit($this->oneToOneRequest->goal, 80),
            ]),
            'url'   => route('one-to-ones.index', ['request' => $this->oneToOneRequest->id]),
            'tag'   => 'one-to-one-' . $this->oneToOneRequest->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $requester = $this->oneToOneRequest->requester;
        $url       = route('one-to-ones.index', ['request' => $this->oneToOneRequest->id]);
        $confirmed = $this->isConfirmed();

        $mail = (new MailMessage)
            ->subject($confirmed
                ? __('one_to_one.booked_subject', ['name' => $requester->name])
                : __('one_to_one.received_subject', ['name' => $requester->name]))
            ->greeting(__('one_to_one.greeting', ['name' => $notifiable->name]))
            ->line($confirmed
                ? __('one_to_one.booked_line', ['name' => $requester->name, 'when' => $this->when()])
                : __('one_to_one.received_line', ['name' => $requester->name]))
            ->line(__('one_to_one.goal_line', ['goal' => $this->oneToOneRequest->goal]))
            ->action($confirmed ? __('one_to_one.booked_cta') : __('one_to_one.received_cta'), $url)
            ->line($confirmed ? __('one_to_one.booked_hint') : __('one_to_one.received_hint'));

        return $this->withCalendar($mail, $this->oneToOneRequest, $notifiable->id)
            ->salutation(__('one_to_one.salutation'));
    }

    public function toArray(object $notifiable): array
    {
        $name = $this->oneToOneRequest->requester->name;

        return [
            'type'  => 'one_to_one_received',
            'title' => $this->isConfirmed()
                ? __('one_to_one.booked_title', ['name' => $name])
                : __('one_to_one.received_title', ['name' => $name]),
            'body'  => mb_strimwidth($this->oneToOneRequest->goal, 0, 80, '…'),
            'url'   => route('one-to-ones.index', ['request' => $this->oneToOneRequest->id]),
            'icon'  => '🤝',
            'actor' => $name,
        ];
    }
}
