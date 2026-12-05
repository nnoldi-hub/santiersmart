<?php

namespace App\Modules\Tenancy\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Pentru administratori: un coleg și-a activat contul / s-a autentificat.
 * Apare la clopoțel; activarea vine și pe email (dacă adminul nu a oprit emailurile).
 */
class AccountActivity extends Notification
{
    /**
     * @param  array{key: string, type: string, title: string, body: string, url: string, color: string}  $data
     */
    public function __construct(public readonly array $data, public readonly bool $withMail = false) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = $this->withMail && ($notifiable->notify_email ?? true) ? ['database', 'mail'] : ['database'];

        return [...$channels, ...\App\Shared\Push\WebPushChannel::for($notifiable)];
    }

    /** @return array<string, string> */
    public function toWebPush(object $notifiable): array
    {
        return ['title' => $this->data['title'], 'body' => $this->data['body'] ?? '', 'url' => $this->data['url'] ?? '/'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->data['title'].' – '.config('app.name'))
            ->greeting('Bună, '.explode(' ', $notifiable->name)[0].'!')
            ->line($this->data['title'].'.')
            ->line($this->data['body'])
            ->action('Vezi utilizatorii', $this->data['url'])
            ->salutation(config('app.name'));
    }
}
