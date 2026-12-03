<?php

use App\Models\User;
use App\Modules\Inventory\Livewire;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Sites\Models\Site;
use App\Shared\Support\ExcelExport;
use App\Shared\Support\Features;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/stoc', Livewire\Movements::class)->name('stock.index');
    Route::get('/scule', Livewire\Tools::class)->name('tools.index');

    Route::get('/stoc/export', function (Request $request) {
        abort_unless(Features::enabled('stoc'), 404);
        /** @var User $user */
        $user = Auth::user();
        $type = (string) $request->query('type', '');

        $rows = StockMovement::query()
            ->whereIn('site_id', Site::query()->visibleTo($user)->select('id'))
            ->when($request->filled('site'), fn ($q) => $q->where('site_id', (int) $request->query('site')))
            ->when($type !== '', fn ($q) => $q->whereIn('type', $type === 'transfer' ? [StockMovement::TRANSFER_IN, StockMovement::TRANSFER_OUT] : [$type]))
            ->when($request->filled('category'), fn ($q) => $q->where('work_category', $request->query('category')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('moved_on', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('moved_on', '<=', $request->query('to')))
            ->with('site:id,name', 'product:id,name,code', 'otherSite:id,name', 'supplier:id,name', 'user:id,name')
            ->orderBy('moved_on')->orderBy('id')->get()
            ->map(fn (StockMovement $m) => [
                $m->moved_on->format('d.m.Y'), $m->document, $m->typeLabel(), $m->site?->name, $m->product?->code, $m->product?->name,
                (float) $m->quantity, $m->unit->label(), $m->work_category, $m->zone,
                $m->otherSite?->name ?? $m->supplier?->name, $m->user?->name, $m->notes,
            ]);

        return ExcelExport::download('miscari-stoc-'.now()->format('Y-m-d').'.xlsx',
            ['Data', 'Document', 'Tip', 'Șantier', 'Cod', 'Material', 'Cantitate', 'UM', 'Lucrare', 'Zonă', 'Șantier / furnizor', 'Utilizator', 'Observații'],
            $rows, 'Mișcări stoc');
    })->name('stock.export');
});
