<?php

use App\Modules\Quotes\Http\PublicQuoteController;
use App\Modules\Quotes\Livewire;
use Illuminate\Support\Facades\Route;

// Aplicație (modulul „oferte” se verifică în fiecare pagină: oprit → 404)
Route::middleware(['auth', 'can:manage-orders'])->group(function () {
    Route::get('/oferte', Livewire\Index::class)->name('quotes.index');
    Route::get('/oferte/noua', Livewire\Create::class)->name('quotes.create');
    Route::get('/oferte/{quote}', Livewire\Show::class)->whereNumber('quote')->name('quotes.show');
});

// Pagina publică a furnizorului (fără cont): linkul unic din email
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/oferta/{token}', [PublicQuoteController::class, 'show'])->name('quotes.public');
    Route::post('/oferta/{token}', [PublicQuoteController::class, 'submit'])->name('quotes.public.submit');
    Route::get('/oferta/{token}/fisa', [PublicQuoteController::class, 'sheet'])->name('quotes.public.sheet');
    Route::post('/oferta/{token}/fisa', [PublicQuoteController::class, 'upload'])->name('quotes.public.upload');
});
