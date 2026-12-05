<?php

use App\Modules\Planning\Livewire;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/planificare', Livewire\Calendar::class)->name('planning.index');
    Route::get('/atentionari', Livewire\Notifications::class)->name('notifications.index');
});
