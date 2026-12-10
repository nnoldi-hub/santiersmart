<?php

namespace App\Modules\Planning\Console;

use App\Modules\Planning\Actions\SendDailyAlerts;
use Illuminate\Console\Command;

class SendAlertsCommand extends Command
{
    protected $signature = 'sitesupply:alerts {--fara-email : Doar atenționări în aplicație, fără emailul zilnic}';

    protected $description = 'Verifică planificarea aprovizionării și trimite atenționările zilnice (aplicație + email)';

    public function handle(SendDailyAlerts $alerts): int
    {
        $stats = $alerts->handle(sendEmails: ! $this->option('fara-email'));

        $this->info("Verificați: {$stats['users']} utilizatori · atenționări noi: {$stats['notifications']} · emailuri: {$stats['emails']}");

        // comenzi trimise și neconfirmate de furnizor după N zile
        $reminders = app(\App\Modules\Orders\Actions\ConfirmationReminders::class)->handle();
        $this->info("Comenzi neconfirmate semnalate: {$reminders['orders']} · reamintiri trimise furnizorilor: {$reminders['emails']}");

        // cereri de ofertă (modulul „oferte”): reamintiri către furnizori și anunț la termen
        $quotes = app(\App\Modules\Quotes\Actions\QuoteReminders::class)->handle();
        $this->info("Cereri de ofertă: reamintiri trimise {$quotes['emails']} · termene trecute anunțate {$quotes['deadlines']}");

        return self::SUCCESS;
    }
}
