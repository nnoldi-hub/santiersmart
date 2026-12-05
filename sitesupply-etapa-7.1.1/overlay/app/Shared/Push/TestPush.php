<?php

namespace App\Shared\Push;

use Illuminate\Notifications\Notification;

class TestPush extends Notification
{
    public function via(object $notifiable): array
    {
        return WebPushChannel::for($notifiable);
    }

    /** @return array<string, string> */
    public function toWebPush(object $notifiable): array
    {
        return ['title' => config('app.name'), 'body' => 'Notificările pe acest telefon funcționează ✓', 'url' => route('dashboard')];
    }
}
