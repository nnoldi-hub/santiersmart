<?php

namespace App\Modules\Orders\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class OrdersServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'orders.index' => \App\Modules\Orders\Livewire\Index::class,
        'orders.form' => \App\Modules\Orders\Livewire\Form::class,
        'orders.show' => \App\Modules\Orders\Livewire\Show::class,
        'orders.import' => \App\Modules\Orders\Livewire\Import::class,
        'orders.confirmation-import' => \App\Modules\Orders\Livewire\ConfirmationImport::class,
    ];

    protected function moduleName(): string
    {
        return 'orders';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
