<?php

namespace App\Modules\Billing\Providers;

use App\Modules\Billing\Http\EnsureSubscriptionActive;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Routing\Router;

class BillingServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'billing.signup' => \App\Modules\Billing\Livewire\Signup::class,
        'billing.welcome' => \App\Modules\Billing\Livewire\Welcome::class,
        'billing.subscription' => \App\Modules\Billing\Livewire\Subscription::class,
    ];

    protected array $commands = [
        \App\Modules\Billing\Console\LaunchNoticeCommand::class,
    ];

    protected function moduleName(): string
    {
        return 'billing';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }

    protected function bootModule(): void
    {
        // vitrina pe domeniul principal: înaintea rutelor, ca să prindă și adresele vechi care nu mai există aici
        $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->prependMiddleware(\App\Modules\Billing\Http\MarketingHost::class);

        // după SetCurrentTenant (pus în grupul „web” de SharedServiceProvider)
        $this->app->make(Router::class)->pushMiddlewareToGroup('web', EnsureSubscriptionActive::class);

        // anunțul de final al perioadei gratuite (programul de lansare); nu face nimic dacă lansarea e oprită
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $schedule) {
            $schedule->command('sitesupply:anunt-lansare')->dailyAt('09:15')->timezone('Europe/Bucharest')->withoutOverlapping();
        });
    }
}
