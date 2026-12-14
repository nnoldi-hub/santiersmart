<?php

namespace App\Modules\Invoices\Console;

use App\Modules\Invoices\Spv\SpvClient;
use App\Modules\Invoices\Spv\SpvConnection;
use App\Modules\Invoices\Spv\SpvSync;
use Illuminate\Console\Command;

class SpvSyncCommand extends Command
{
    protected $signature = 'sitesupply:spv {--firma= : Doar firma cu acest ID}';

    protected $description = 'Preia facturile primite din SPV (e-Factura) pentru firmele conectate';

    public function handle(SpvSync $sync): int
    {
        if (! SpvClient::configured()) {
            $this->info('SPV nu e configurat (ANAF_CLIENT_ID / ANAF_CLIENT_SECRET).');

            return self::SUCCESS;
        }
        $connections = SpvConnection::query()->withoutGlobalScopes()
            ->when($this->option('firma'), fn ($q, $id) => $q->where('tenant_id', (int) $id))->get();
        if ($connections->isEmpty()) {
            $this->info('Nicio firmă conectată la SPV.');

            return self::SUCCESS;
        }
        $failed = 0;
        foreach ($connections as $connection) {
            $r = $sync->run($connection);
            $failed += $r['errors'] && ! $r['imported'] ? 1 : 0;
            $this->line("Firma #{$connection->tenant_id} (CUI {$connection->cui}): mesaje {$r['found']} · importate {$r['imported']} · erori {$r['errors']} · {$r['message']}");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
