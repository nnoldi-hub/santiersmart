<?php

namespace App\Modules\Inbox\Console;

use App\Modules\Inbox\Actions\ProcessInbox;
use Illuminate\Console\Command;

class FetchInboxCommand extends Command
{
    protected $signature = 'sitesupply:inbox';

    protected $description = 'Preia documentele primite pe email (facturi XML, avize, confirmări Excel)';

    public function handle(ProcessInbox $inbox): int
    {
        if (! config('sitesupply.inbox.enabled')) {
            $this->warn('Inboxul automat e oprit. În .env: SITESUPPLY_INBOX=true (și datele contului de email), apoi php artisan optimize.');

            return self::SUCCESS;
        }

        try {
            $stats = $inbox->handle();
        } catch (\Throwable $e) {
            report($e);
            $this->error('Nu m-am putut conecta la căsuța de email: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Emailuri noi: {$stats['messages']} · fișiere: {$stats['files']} · preluate automat: {$stats['automatic']} · răspunsuri citite: {$stats['replies']}");

        return self::SUCCESS;
    }
}
