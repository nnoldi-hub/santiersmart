<?php

use App\Modules\Catalog\Livewire;
use App\Modules\Catalog\Models\Product;
use App\Shared\Support\ExcelExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:manage-orders'])->group(function () {
    Route::get('/produse', Livewire\Products::class)->name('products.index');
    Route::get('/produse/import', Livewire\ProductImport::class)->name('products.import');

    // Export Excel cu aceleași filtre ca lista
    Route::get('/produse/export', function (Request $request) {
        $search = (string) $request->query('q', '');
        $category = (string) $request->query('category', '');
        $status = (string) $request->query('status', 'active');

        $products = Product::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->search($search)->orWhere('category', 'like', "%$search%")))
            ->when($category !== '', fn ($q) => $category === '-' ? $q->whereNull('category') : $q->where('category', $category))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('category')->orderBy('name')
            ->get();

        return ExcelExport::download(
            'materiale-'.now()->format('Y-m-d').'.xlsx',
            ['Cod', 'Denumire', 'Categorie', 'UM', 'Preț referință', 'Specificații', 'Activ'],
            $products->map(fn (Product $p) => [
                $p->code, $p->name, $p->category, $p->unit->value,
                $p->reference_price !== null ? (float) $p->reference_price : null,
                $p->description, $p->is_active ? 'da' : 'nu',
            ]),
            'Materiale'
        );
    })->name('products.export');
});
