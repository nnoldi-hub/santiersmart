<?php

namespace App\Modules\Tenancy\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification
{
    public function __construct(
        public readonly string $token,
        public readonly string $companyName,
        public readonly string $invitedByName,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
            'invite' => 1,
        ]);

        $days = (int) ceil(config('auth.passwords.users.expire') / 1440);

        return (new MailMessage)
            ->subject('Invitație în '.config('app.name').' – '.$this->companyName)
            ->greeting('Bună, '.$notifiable->name.'!')
            ->line($this->invitedByName.' te-a invitat în contul firmei '.$this->companyName.'.')
            ->line('Apasă butonul de mai jos ca să îți setezi parola și să intri în aplicație.')
            ->action('Activează contul', $url)
            ->line('Linkul este valabil '.$days.' '.($days === 1 ? 'zi' : 'zile').'.')
            ->salutation('Echipa '.config('app.name'));
    }
}
