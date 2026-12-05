<?php

use App\Models\User;
use App\Modules\Deliveries\Http\DeliveryDraftController;
use App\Modules\Deliveries\Livewire;
use App\Modules\Deliveries\Models\DeliveryNote;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::middleware('auth')->group(function () {
    Route::get('/receptii', Livewire\Index::class)->name('deliveries.index');

    Route::get('/receptii/noua', Livewire\Create::class)
        ->middleware('can:receive-deliveries')
        ->name('deliveries.create');

    // Recepție din poză (OCR)
    Route::middleware('can:receive-deliveries')->group(function () {
        Route::get('/receptii/foto', [DeliveryDraftController::class, 'create'])->name('deliveries.capture');
        Route::post('/receptii/foto', [DeliveryDraftController::class, 'store'])->name('deliveries.drafts.store');
        Route::get('/receptii/ciorne/{draft}', Livewire\ReviewDraft::class)->whereNumber('draft')->name('deliveries.drafts.show');
    });
    Route::get('/receptii/ciorne/{draft}/fisier', [DeliveryDraftController::class, 'file'])->whereNumber('draft')->name('deliveries.drafts.file');

    Route::get('/receptii/{note}', Livewire\Show::class)->whereNumber('note')->name('deliveries.show');

    // Documentul atașat (poza / PDF-ul avizului) – servit doar utilizatorilor cu acces la șantier
    Route::get('/receptii/{note}/document', function (int $note) {
        /** @var User $user */
        $user = Auth::user();
        $delivery = DeliveryNote::query()->visibleTo($user)->findOrFail($note);

        abort_unless($delivery->attachment_path && Storage::disk('local')->exists($delivery->attachment_path), 404);

        return Storage::disk('local')->response($delivery->attachment_path, $delivery->attachment_name);
    })->whereNumber('note')->name('deliveries.document');
});
