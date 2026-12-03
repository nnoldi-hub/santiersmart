<?php

namespace App\Modules\Catalog\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class CatalogServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'catalog.products' => \App\Modules\Catalog\Livewire\Products::class,
        'catalog.product-import' => \App\Modules\Catalog\Livewire\ProductImport::class,
    ];

    protected function moduleName(): string
    {
        return 'catalog';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
