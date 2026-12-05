<?php

use App\Modules\Sites\Livewire;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/santiere', Livewire\Index::class)->name('sites.index');
    Route::get('/santiere/{site}', Livewire\Show::class)->whereNumber('site')->name('sites.show');
    Route::get('/santiere/{site}/necesar/import', Livewire\RequirementImport::class)
        ->whereNumber('site')->middleware('can:manage-sites')->name('sites.requirements.import');
});
