<?php

namespace App\Shared\Push;

use Illuminate\Notifications\Notification;

/**
 * Canal de notificare „push”: trimite pe toate telefoanele abonate ale utilizatorului.
 * Notificarea trebuie să aibă toWebPush() → ['title', 'body', 'url'].
 */
class WebPushChannel
{
    public function __construct(private readonly WebPush $push) {}

    /** Folosit în via(): canalul doar dacă userul are telefoane abonate și cheile sunt setate. */
    public static function for(object $notifiable): array
    {
        if (! app(WebPush::class)->configured() || ! isset($notifiable->id)) {
            return [];
        }

        return PushSubscription::query()->withoutGlobalScopes()->where('user_id', $notifiable->id)->exists() ? [self::class] : [];
    }

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toWebPush')) {
            return;
        }
        $payload = $notification->toWebPush($notifiable);

        foreach (PushSubscription::query()->withoutGlobalScopes()->where('user_id', $notifiable->id)->get() as $sub) {
            try {
                $status = $this->push->send($sub->endpoint, $sub->public_key, $sub->auth_token, $payload);
                if (in_array($status, [404, 410], true)) {
                    $sub->delete(); // telefonul s-a dezabonat
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
