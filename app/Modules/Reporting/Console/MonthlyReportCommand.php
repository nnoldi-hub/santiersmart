<?php

namespace App\Modules\Reporting\Console;

use App\Models\User;
use App\Modules\Reporting\Actions\ReportBuilder;
use App\Modules\Reporting\Actions\ReportExporter;
use App\Modules\Reporting\Notifications\MonthlyReport;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Console\Command;

/**
 * Raportul lunii trecute, trimis pe email administratorilor (PDF atașat).
 * Pe Hostico: cron „0 8 1 * *” cu  php artisan sitesupply:raport-lunar
 */
class MonthlyReportCommand extends Command
{
    protected $signature = 'sitesupply:raport-lunar {--luna= : Luna, format AAAA-LL (implicit luna trecută)}';

    protected $description = 'Trimite administratorilor raportul lunar de aprovizionare (PDF)';

    public function handle(ReportBuilder $builder, ReportExporter $exporter, CurrentTenant $current): int
    {
        $month = $this->option('luna') ? \Carbon\Carbon::createFromFormat('!Y-m', (string) $this->option('luna')) : now()->subMonthNoOverflow()->startOfMonth();
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $label = $month->locale('ro')->isoFormat('MMMM YYYY');
        $sent = 0;

        foreach (Tenant::query()->where('is_active', true)->get() as $tenant) {
            $current->runAs($tenant, function () use ($builder, $exporter, $tenant, $from, $to, $label, &$sent) {
                $admins = User::query()->where('role', Role::Admin->value)->where('is_active', true)->where('notify_email', true)->get();
                if ($admins->isEmpty()) {
                    return;
                }

                $filters = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
                $purchases = $builder->build('achizitii', $filters, $admins->first());
                $suppliers = $builder->build('furnizori', $filters, $admins->first());
                $pdf = $exporter->pdf([$purchases, $suppliers])->output();

                $highlights = array_map(fn ($k) => [$k[0], $k[1]], array_merge(array_slice($purchases['kpis'], 0, 3), array_slice($suppliers['kpis'], 0, 1)));

                foreach ($admins as $admin) {
                    try {
                        $admin->notify(new MonthlyReport($label, $pdf, $highlights, $tenant->name));
                        $sent++;
                    } catch (\Throwable $e) {
                        report($e);
                        $this->warn("Nu s-a putut trimite la {$admin->email}: ".$e->getMessage());
                    }
                }
            });
        }

        $this->info("Raport {$label}: {$sent} emailuri trimise.");

        return self::SUCCESS;
    }
}
