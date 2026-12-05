<?php

namespace App\Modules\Planning\Providers;

use App\Modules\Planning\Console\SendAlertsCommand;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

class PlanningServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'planning.calendar' => \App\Modules\Planning\Livewire\Calendar::class,
        'planning.bell' => \App\Modules\Planning\Livewire\Bell::class,
        'planning.notifications' => \App\Modules\Planning\Livewire\Notifications::class,
    ];

    protected array $commands = [
        SendAlertsCommand::class,
    ];

    protected function moduleName(): string
    {
        return 'planning';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }

    protected function bootModule(): void
    {
        // verificarea zilnică: atenționări în aplicație + email de rezumat
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('sitesupply:alerts')
                ->dailyAt((string) config('sitesupply.planning.daily_at', '07:00'))
                ->timezone('Europe/Bucharest')
                ->withoutOverlapping();
        });
    }
}
