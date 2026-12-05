<?php

namespace App\Modules\Planning\Notifications;

use Illuminate\Notifications\Notification;

/**
 * O atenționare în aplicație (clopoțelul din meniu): „Comandă ciment până pe …”, „Livrare întârziată …”.
 */
class PlanningAlert extends Notification
{
    /**
     * @param  array{key: string, type: string, title: string, body: string, url: string, color: string}  $alert
     */
    public function __construct(public readonly array $alert) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', ...\App\Shared\Push\WebPushChannel::for($notifiable)];
    }

    /** @return array<string, string> */
    public function toWebPush(object $notifiable): array
    {
        return ['title' => $this->alert['title'], 'body' => $this->alert['body'] ?? '', 'url' => $this->alert['url'] ?? '/', 'tag' => $this->alert['key'] ?? ''];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return $this->alert;
    }
}
