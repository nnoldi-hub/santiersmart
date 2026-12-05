<?php

use App\Modules\Invoices\Livewire;
use App\Modules\Invoices\Models\Invoice;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::middleware(['auth', 'can:manage-invoices'])->group(function () {
    Route::get('/facturi', Livewire\Index::class)->name('invoices.index');
    Route::get('/facturi/{invoice}', Livewire\Show::class)->whereNumber('invoice')->name('invoices.show');

    // fișierul XML original
    Route::get('/facturi/{invoice}/xml', function (int $invoice) {
        $model = Invoice::query()->visibleTo(auth()->user())->findOrFail($invoice);
        abort_unless($model->file_path && Storage::disk('local')->exists($model->file_path), 404);

        return Storage::disk('local')->download($model->file_path, 'factura-'.$model->number.'.xml');
    })->whereNumber('invoice')->name('invoices.file');
});
