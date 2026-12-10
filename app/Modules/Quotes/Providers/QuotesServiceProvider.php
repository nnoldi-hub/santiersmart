<?php

namespace App\Modules\Quotes\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class QuotesServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'quotes.index' => \App\Modules\Quotes\Livewire\Index::class,
        'quotes.create' => \App\Modules\Quotes\Livewire\Create::class,
        'quotes.show' => \App\Modules\Quotes\Livewire\Show::class,
    ];

    protected function moduleName(): string
    {
        return 'quotes';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
