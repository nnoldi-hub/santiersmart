<?php

namespace App\Modules\Suppliers\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class SuppliersServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'suppliers.index' => \App\Modules\Suppliers\Livewire\Index::class,
        'suppliers.show' => \App\Modules\Suppliers\Livewire\Show::class,
    ];

    protected function moduleName(): string
    {
        return 'suppliers';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
