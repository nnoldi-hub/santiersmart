<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
| Rutele fiecărui modul sunt în app/Modules/<Modul>/Routes/web.php
| și se încarcă automat prin ModuleServiceProvider.
*/

// RedirectResponse direct: redirect() poate fi înlocuit de Livewire în aceeași cerere
// Cu vitrina pe domeniul principal (SITESUPPLY_MARKETING_HOST), aplicația deschide direct intrarea în cont.
Route::get('/', fn () => new \Illuminate\Http\RedirectResponse(route(match (true) {
    Auth::check() => 'dashboard',
    config('sitesupply.saas.signup') && ! \App\Modules\Billing\Http\MarketingHost::url() => 'landing',
    default => 'login',
})));

// Galeria design system-ului (doar administratori)
Route::get('/ui', function () {
    // pagină tehnică: pe instalarea cu înscriere (produsul) o văd doar administratorii aplicației
    abort_if(config('sitesupply.saas.signup') && ! \App\Shared\Platform\Platform::isAdmin(auth()->user()), 404);

    return view('ui.index');
})->middleware(['auth', 'can:manage-company'])->name('ui');

// Ajutor: ghiduri pas cu pas
Route::view('/ajutor', 'help')->middleware('auth')->name('help');

// Manifestul aplicației de pe telefon, cu numele din APP_NAME (public/manifest.webmanifest rămâne pentru instalările vechi)
Route::get('/aplicatie.webmanifest', function () {
    $name = (string) config('app.name', 'SiteSupply');

    return response()->json([
        'name' => $name.' – Aprovizionare șantiere',
        'short_name' => $name,
        'description' => 'Comenzi, livrări și facturi pentru șantierele tale, într-un singur loc.',
        'lang' => 'ro',
        'start_url' => '/dashboard?source=pwa',
        'scope' => '/',
        'display' => 'standalone',
        'orientation' => 'portrait-primary',
        'background_color' => '#f6f7f9',
        'theme_color' => '#ea580c',
        'icons' => [
            ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
})->name('manifest');

// Pagina afișată de service worker când nu există conexiune
Route::view('/offline', 'offline')->name('offline');

// Încărcare fișiere (Excel, XML, poze avize) – vezi App\Shared\Uploads
Route::post('/fisiere/incarca', \App\Shared\Uploads\UploadController::class)
    ->middleware(['auth', 'throttle:60,1'])->name('uploads.store');

// Notificări push pe telefon – vezi App\Shared\Push
Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    Route::post('/push/abonare', [\App\Shared\Push\PushController::class, 'subscribe'])->name('push.subscribe');
    Route::post('/push/dezabonare', [\App\Shared\Push\PushController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::post('/push/test', [\App\Shared\Push\PushController::class, 'test'])->name('push.test');
});

// Platformă (administratorii aplicației) – vezi App\Shared\Platform
Route::middleware('auth')->group(function () {
    Route::get('/platforma', \App\Shared\Platform\PlatformIndex::class)->name('platform.index');
    Route::post('/platforma/firme/{tenant}/intra', [\App\Shared\Platform\PlatformController::class, 'enter'])->whereNumber('tenant')->name('platform.enter');
    Route::post('/platforma/iesire', [\App\Shared\Platform\PlatformController::class, 'leave'])->name('platform.leave');
});
