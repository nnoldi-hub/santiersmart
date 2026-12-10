<?php

namespace App\Modules\Billing\Providers;

use App\Modules\Billing\Http\EnsureSubscriptionActive;
use App\Shared\Providers\ModuleServiceProvider;
use Illuminate\Routing\Router;

class BillingServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'billing.signup' => \App\Modules\Billing\Livewire\Signup::class,
        'billing.subscription' => \App\Modules\Billing\Livewire\Subscription::class,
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
        // după SetCurrentTenant (pus în grupul „web” de SharedServiceProvider)
        $this->app->make(Router::class)->pushMiddlewareToGroup('web', EnsureSubscriptionActive::class);
    }
}
