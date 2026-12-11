<?php

use App\Modules\Tenancy\Livewire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Pagini pentru vizitatori
Route::middleware('guest')->group(function () {
    Route::get('/login', Livewire\Auth\Login::class)->name('login');
    Route::get('/forgot-password', Livewire\Auth\ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', Livewire\Auth\ResetPassword::class)->name('password.reset');
});

// Pagini pentru utilizatori autentificați
Route::middleware('auth')->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');

    Route::get('/profil', Livewire\Profile\Edit::class)->name('profile');

    Route::get('/utilizatori', Livewire\Users\Index::class)
        ->middleware('can:manage-users')
        ->name('users.index');

    Route::get('/setari/firma', Livewire\Company\Settings::class)
        ->middleware('can:manage-company')
        ->name('company.settings');

    // toate datele firmei într-un Excel (GDPR / „datele rămân ale tale”)
    Route::get('/setari/firma/export', function (\App\Modules\Tenancy\Actions\ExportCompanyData $export) {
        $tenant = app(\App\Shared\Tenancy\CurrentTenant::class)->get();
        abort_unless($tenant, 404);

        return response()->download($export->handle($tenant), 'date-'.\Illuminate\Support\Str::slug($tenant->name).'-'.now()->format('Y-m-d').'.xlsx')
            ->deleteFileAfterSend();
    })->middleware('can:manage-company')->name('company.export');

    Route::get('/jurnal', Livewire\Audit\Index::class)
        ->middleware('can:view-audit')
        ->name('audit.index');
});
