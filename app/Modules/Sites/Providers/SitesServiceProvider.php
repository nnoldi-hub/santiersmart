<?php

namespace App\Modules\Sites\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class SitesServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'sites.index' => \App\Modules\Sites\Livewire\Index::class,
        'sites.show' => \App\Modules\Sites\Livewire\Show::class,
        'sites.requirement-import' => \App\Modules\Sites\Livewire\RequirementImport::class,
        'sites.delegations' => \App\Modules\Sites\Livewire\Delegations::class,
    ];

    protected function moduleName(): string
    {
        return 'sites';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
