<?php

use App\Modules\Billing\Livewire;
use Illuminate\Support\Facades\Route;

// Pagina de prezentare și înscrierea (doar când SITESUPPLY_SIGNUP=true; altfel 404)
Route::get('/prezentare', function () {
    abort_unless(config('sitesupply.saas.signup'), 404);
    // cu vitrina pe domeniul principal, prezentarea are o singură adresă
    if ($home = \App\Modules\Billing\Http\MarketingHost::url()) {
        return new \Illuminate\Http\RedirectResponse($home.'/', 301);
    }

    return view('billing::landing', \App\Modules\Billing\Support\Landing::data());
})->name('landing');

// Termeni de utilizare și Politica de confidențialitate (publice, cât timp înscrierea e pornită)
Route::get('/termeni', function () {
    abort_unless(config('sitesupply.saas.signup'), 404);

    return view('billing::legal.terms', ['legal' => \App\Modules\Billing\Support\Legal::data()]);
})->name('legal.terms');

Route::get('/confidentialitate', function () {
    abort_unless(config('sitesupply.saas.signup'), 404);

    return view('billing::legal.privacy', ['legal' => \App\Modules\Billing\Support\Legal::data()]);
})->name('legal.privacy');

// adresele în engleză pe care le încearcă lumea din obișnuință
foreach (['/register', '/signup'] as $alias) {
    Route::get($alias, function () {
        abort_unless(config('sitesupply.saas.signup'), 404);

        return new \Illuminate\Http\RedirectResponse(route('signup'), 301);
    });
}

Route::middleware('guest')->get('/inregistrare', Livewire\Signup::class)->name('signup');

Route::middleware('auth')->get('/abonament', Livewire\Subscription::class)->name('subscription.index');
// primul ecran după înscriere: șantierul și prima comandă (de test)
Route::middleware(['auth', 'can:manage-sites'])->get('/bun-venit', Livewire\Welcome::class)->name('welcome');
