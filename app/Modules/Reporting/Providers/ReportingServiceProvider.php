<?php

namespace App\Modules\Reporting\Providers;

use App\Modules\Reporting\Livewire\Dashboard;
use App\Shared\Providers\ModuleServiceProvider;

class ReportingServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'reporting.dashboard' => Dashboard::class,
    ];

    protected function moduleName(): string
    {
        return 'reporting';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
