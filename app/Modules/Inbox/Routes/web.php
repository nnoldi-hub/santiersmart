<?php

use App\Modules\Inbox\Livewire\Index;
use App\Modules\Inbox\Models\InboxItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::middleware('auth')->group(function () {
    Route::get('/inbox', Index::class)->name('inbox.index');
    Route::get('/raspunsuri/nou', \App\Modules\Inbox\Livewire\ReplyPaste::class)->name('replies.create');
    Route::get('/raspunsuri/{reply}', \App\Modules\Inbox\Livewire\ReplyReview::class)->whereNumber('reply')->name('replies.show');

    Route::get('/inbox/{item}/fisier', function (int $item) {
        abort_unless(Auth::user()?->can('manage-orders'), 403);
        $model = InboxItem::query()->visibleTo(Auth::user())->findOrFail($item);

        return Storage::disk('local')->response($model->path, $model->filename);
    })->whereNumber('item')->name('inbox.file');
});
