<?php

use App\Modules\Billing\Livewire;
use Illuminate\Support\Facades\Route;

// Pagina de prezentare și înscrierea (doar când SITESUPPLY_SIGNUP=true; altfel 404)
Route::get('/prezentare', function () {
    abort_unless(config('sitesupply.saas.signup'), 404);

    return view('billing::landing');
})->name('landing');

Route::middleware('guest')->get('/inregistrare', Livewire\Signup::class)->name('signup');

Route::middleware('auth')->get('/abonament', Livewire\Subscription::class)->name('subscription.index');
