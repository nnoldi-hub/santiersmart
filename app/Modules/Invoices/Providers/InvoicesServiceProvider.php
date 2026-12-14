<?php

namespace App\Modules\Invoices\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class InvoicesServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'invoices.index' => \App\Modules\Invoices\Livewire\Index::class,
        'invoices.show' => \App\Modules\Invoices\Livewire\Show::class,
    ];

    protected array $commands = [
        \App\Modules\Invoices\Console\SpvSyncCommand::class,
    ];

    protected function moduleName(): string
    {
        return 'invoices';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }

    protected function bootModule(): void
    {
        // facturile primite din SPV, de două ori pe zi (pe Hostico: cron separat pentru sitesupply:spv)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            $schedule->command('sitesupply:spv')->twiceDaily(6, 14)->timezone('Europe/Bucharest')->withoutOverlapping();
        });
    }
}
