<?php

namespace App\Modules\Planning\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emailul de dimineață: tot ce cere atenție azi în aprovizionare.
 */
class DailyDigest extends Notification
{
    /**
     * @param  array<string, array<int, array<string, string>>>  $sections  [titlu secțiune => atenționări]
     */
    public function __construct(
        public readonly array $sections,
        public readonly string $companyName,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $total = array_sum(array_map('count', $this->sections));

        $mail = (new MailMessage)
            ->subject('Aprovizionare azi: '.$total.' '.($total === 1 ? 'lucru de urmărit' : 'lucruri de urmărit').' – '.$this->companyName)
            ->greeting('Bună dimineața, '.explode(' ', $notifiable->name)[0].'!')
            ->line('Iată ce cere atenție azi în aprovizionarea șantierelor:');

        foreach ($this->sections as $title => $alerts) {
            if ($alerts === []) {
                continue;
            }

            $mail->line('**'.$title.' ('.count($alerts).')**');
            foreach (array_slice($alerts, 0, 15) as $alert) {
                $mail->line('• '.$alert['title'].' — '.$alert['body']);
            }
            if (count($alerts) > 15) {
                $mail->line('… și încă '.(count($alerts) - 15).'.');
            }
        }

        return $mail
            ->action('Deschide planificarea', route('planning.index'))
            ->line('Poți opri acest email din „Profilul meu”.')
            ->salutation(config('app.name'));
    }
}
