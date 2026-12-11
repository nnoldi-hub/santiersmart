<?php

namespace App\Modules\Suppliers\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class SuppliersServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'suppliers.index' => \App\Modules\Suppliers\Livewire\Index::class,
        'suppliers.show' => \App\Modules\Suppliers\Livewire\Show::class,
    ];

    protected array $commands = [
        \App\Modules\Suppliers\Console\AnafCheckCommand::class,
    ];

    protected function moduleName(): string
    {
        return 'suppliers';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }

    protected function bootModule(): void
    {
        // verificarea furnizorilor la ANAF, o dată pe săptămână (luni dimineața)
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            $schedule->command('sitesupply:anaf-verifica')->weeklyOn(1, '06:40')->timezone('Europe/Bucharest')->withoutOverlapping();
        });
    }
}
