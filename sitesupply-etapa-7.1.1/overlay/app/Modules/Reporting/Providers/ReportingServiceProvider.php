<?php

namespace App\Modules\Reporting\Providers;

use App\Modules\Reporting\Livewire\Dashboard;
use App\Shared\Providers\ModuleServiceProvider;

class ReportingServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'reporting.dashboard' => Dashboard::class,
        'reporting.reports' => \App\Modules\Reporting\Livewire\Reports::class,
        'reporting.work-phases' => \App\Modules\Reporting\Livewire\WorkPhases::class,
    ];

    protected array $commands = [
        \App\Modules\Reporting\Console\MonthlyReportCommand::class,
    ];

    protected function moduleName(): string
    {
        return 'reporting';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }

    protected function bootModule(): void
    {
        // raportul lunar pe email, în prima zi a lunii
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            $schedule->command('sitesupply:raport-lunar')->monthlyOn(1, '08:00')->timezone('Europe/Bucharest');
        });
    }
}
