<?php

use App\Models\User;
use App\Modules\Orders\Actions\ExportOrder;
use App\Modules\Orders\Import\TemplateExporter;
use App\Modules\Orders\Models\Order;
use Illuminate\Support\Facades\Auth;
use App\Modules\Orders\Livewire;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/comenzi', Livewire\Index::class)->name('orders.index');

    Route::middleware('can:manage-orders')->group(function () {
        Route::get('/comenzi/noua', Livewire\Form::class)->name('orders.create');
        Route::get('/comenzi/import', Livewire\Import::class)->name('orders.import');
        Route::get('/comenzi/model-excel', fn (TemplateExporter $exporter) => $exporter->download())->name('orders.template');
        Route::get('/comenzi/{order}/editeaza', Livewire\Form::class)->whereNumber('order')->name('orders.edit');
        Route::get('/comenzi/{order}/confirmare', Livewire\ConfirmationImport::class)->whereNumber('order')->name('orders.confirmation-import');
    });

    Route::get('/comenzi/{order}', Livewire\Show::class)->whereNumber('order')->name('orders.show');

    // Export comandă (Excel / PDF) – pentru cine vede comanda
    Route::get('/comenzi/{order}/export/{format}', function (int $order, string $format, ExportOrder $export) {
        /** @var User $user */
        $user = Auth::user();
        $model = Order::query()->visibleTo($user)->findOrFail($order);

        return $format === 'pdf' ? $export->pdf($model) : $export->excel($model);
    })->whereNumber('order')->whereIn('format', ['xlsx', 'pdf'])->name('orders.export');
});
