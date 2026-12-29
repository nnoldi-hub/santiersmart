<?php

namespace App\Modules\Suppliers\Livewire;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Suppliers\Models\SupplierProduct;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pagina furnizorului: catalogul de echivalențe (cod furnizor / EAN / denumire → produsul nostru,
 * cu conversie UM) și comenzile.
 */
#[Layout('layouts.app')]
class Show extends Component
{
    use WithPagination;

    #[Locked]
    public int $supplierId;

    #[Url(except: 'catalog')]
    public string $tab = 'catalog';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(int $supplier): void
    {
        $this->supplierId = Supplier::findOrFail($supplier)->id;
        $this->resetForm();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $sp = SupplierProduct::where('supplier_id', $this->supplierId)->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $sp->id;
        $this->form = [
            'product_id' => (string) $sp->product_id,
            'supplier_code' => (string) $sp->supplier_code,
            'ean' => (string) $sp->ean,
            'supplier_name' => (string) $sp->supplier_name,
            'supplier_unit' => $sp->supplier_unit?->value ?? '',
            'conversion_factor' => rtrim(rtrim((string) $sp->conversion_factor, '0'), '.'),
            'last_price' => $sp->last_price !== null ? rtrim(rtrim((string) $sp->last_price, '0'), '.') : '',
        ];
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'form.product_id' => ['required', Rule::in(Product::query()->pluck('id')->all())],
            'form.supplier_code' => ['nullable', 'string', 'max:60', 'required_without_all:form.ean,form.supplier_name'],
            'form.ean' => ['nullable', 'string', 'max:20'],
            'form.supplier_name' => ['nullable', 'string', 'max:250'],
            'form.supplier_unit' => ['nullable', Rule::enum(Unit::class)],
            'form.conversion_factor' => ['required', 'numeric', 'gt:0'],
            'form.last_price' => ['nullable', 'numeric', 'min:0'],
        ], [
            'form.supplier_code.required_without_all' => 'Completează cel puțin codul, EAN-ul sau denumirea de la furnizor.',
        ], [
            'form.product_id' => 'produs', 'form.conversion_factor' => 'factor de conversie',
        ])['form'];

        $attributes = array_map(fn ($v) => $v === '' ? null : $v, $data);
        $attributes['supplier_id'] = $this->supplierId;

        $sp = $this->editingId
            ? SupplierProduct::where('supplier_id', $this->supplierId)->findOrFail($this->editingId)
            : new SupplierProduct(['source' => 'manual']);

        $sp->fill($attributes)->save();

        $this->dispatch('toast', type: 'success', message: 'Echivalența a fost salvată.');
        $this->showForm = false;
        $this->resetForm();
    }

    public function delete(int $id): void
    {
        SupplierProduct::where('supplier_id', $this->supplierId)->findOrFail($id)->delete();
        $this->dispatch('toast', type: 'success', message: 'Echivalența a fost ștearsă.');
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->form = ['product_id' => '', 'supplier_code' => '', 'ean' => '', 'supplier_name' => '', 'supplier_unit' => '', 'conversion_factor' => '1', 'last_price' => ''];
    }

    /** Șterge furnizorul de test (de la „Bun venit”) și comenzile lui fără recepții sau facturi. */
    public function deleteTestData(): void
    {
        $this->authorize('manage-suppliers');
        $supplier = Supplier::findOrFail($this->supplierId);
        abort_unless($supplier->setting('test'), 403);

        $kept = 0;
        foreach (\App\Modules\Orders\Models\Order::query()->where('supplier_id', $supplier->id)->with('lines')->get() as $order) {
            $used = $order->lines->contains(fn ($line) => $line->deliveryLines()->exists())
                || \Illuminate\Support\Facades\DB::table('invoices')->where('order_id', $order->id)->exists();
            if ($used) {
                $kept++;

                continue;
            }
            $order->lines()->delete();
            $order->delete();
        }

        if ($kept === 0) {
            $supplier->delete();
            session()->flash('success', 'Datele de test au fost șterse.');
            $this->redirect(route('suppliers.index'), navigate: true);

            return;
        }
        session()->flash('success', 'Comenzile de test fără recepții au fost șterse. '.$kept.' cu recepții sau facturi au rămas.');
    }

    public function render()
    {
        $supplier = Supplier::findOrFail($this->supplierId);

        $catalog = $this->tab === 'catalog'
            ? SupplierProduct::query()
                ->where('supplier_id', $supplier->id)
                ->with('product:id,code,name,unit')
                ->when($this->search !== '', function ($q) {
                    $term = '%'.$this->search.'%';
                    $q->where(fn ($w) => $w->where('supplier_code', 'like', $term)->orWhere('ean', 'like', $term)
                        ->orWhere('supplier_name', 'like', $term)
                        ->orWhereHas('product', fn ($p) => $p->search($this->search)));
                })
                ->latest('id')
                ->paginate(config('sitesupply.per_page'))
            : null;

        $orders = $this->tab === 'comenzi'
            ? Order::query()->visibleTo(auth()->user())->where('supplier_id', $supplier->id)
                ->with(['site:id,name', 'supplier:id,name', 'lines' => fn ($q) => $q->withDelivered()])
                ->latest('order_date')->latest('id')->limit(100)->get()
            : collect();

        return view('suppliers::show', [
            'supplier' => $supplier,
            'catalog' => $catalog,
            'orders' => $orders,
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'unit']),
            'units' => Unit::options(),
            'stats' => [
                'open_orders' => Order::query()->visibleTo(auth()->user())->where('supplier_id', $supplier->id)->whereIn('status', OrderStatus::open())->count(),
                'catalog_size' => SupplierProduct::query()->where('supplier_id', $supplier->id)->count(),
            ],
        ])->title($supplier->name);
    }
}
