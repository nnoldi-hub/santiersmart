<?php

namespace App\Modules\Reporting\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MonthlyReport extends Notification
{
    /**
     * @param  array<int, array{0: string, 1: string}>  $highlights
     */
    public function __construct(
        public readonly string $month,
        public readonly string $pdf,
        public readonly array $highlights,
        public readonly string $company,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Raport aprovizionare '.$this->month.' – '.$this->company)
            ->greeting('Bună, '.explode(' ', $notifiable->name)[0].'!')
            ->line('Rezumatul aprovizionării pentru '.$this->month.':');

        foreach ($this->highlights as [$label, $value]) {
            $mail->line('• '.$label.': **'.$value.'**');
        }

        return $mail
            ->line('Raportul complet (achiziții pe furnizori, etape și șantiere, performanța furnizorilor) e atașat în PDF.')
            ->action('Deschide rapoartele', route('reports.index', ['tab' => 'achizitii']))
            ->attachData($this->pdf, 'raport-aprovizionare-'.\Illuminate\Support\Str::slug($this->month).'.pdf', ['mime' => 'application/pdf'])
            ->salutation(config('app.name'));
    }
}
