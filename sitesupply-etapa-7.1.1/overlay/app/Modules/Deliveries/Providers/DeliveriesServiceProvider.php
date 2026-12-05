<?php

namespace App\Modules\Deliveries\Providers;

use App\Shared\Providers\ModuleServiceProvider;

class DeliveriesServiceProvider extends ModuleServiceProvider
{
    protected array $commands = [
        \App\Modules\Deliveries\Console\OcrTestCommand::class,
    ];

    protected array $livewire = [
        'deliveries.index' => \App\Modules\Deliveries\Livewire\Index::class,
        'deliveries.create' => \App\Modules\Deliveries\Livewire\Create::class,
        'deliveries.show' => \App\Modules\Deliveries\Livewire\Show::class,
        'deliveries.review-draft' => \App\Modules\Deliveries\Livewire\ReviewDraft::class,
    ];

    protected function moduleName(): string
    {
        return 'deliveries';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
