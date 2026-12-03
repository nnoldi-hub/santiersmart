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

        return self::SUCCESS;
    }
}
