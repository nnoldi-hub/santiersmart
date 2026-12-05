<?php

use App\Modules\Suppliers\Livewire;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:manage-suppliers'])->group(function () {
    Route::get('/furnizori', Livewire\Index::class)->name('suppliers.index');
    Route::get('/furnizori/{supplier}', Livewire\Show::class)->whereNumber('supplier')->name('suppliers.show');
});
