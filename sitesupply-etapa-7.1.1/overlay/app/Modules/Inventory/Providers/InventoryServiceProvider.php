<?php

namespace App\Modules\Inventory\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class InventoryServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'inventory.site-stock' => \App\Modules\Inventory\Livewire\SiteStock::class,
        'inventory.movements' => \App\Modules\Inventory\Livewire\Movements::class,
        'inventory.tools' => \App\Modules\Inventory\Livewire\Tools::class,
    ];

    protected function moduleName(): string
    {
        return 'inventory';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
