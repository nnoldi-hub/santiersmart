<?php

namespace App\Modules\Invoices\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class InvoicesServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'invoices.index' => \App\Modules\Invoices\Livewire\Index::class,
        'invoices.show' => \App\Modules\Invoices\Livewire\Show::class,
    ];

    protected function moduleName(): string
    {
        return 'invoices';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
