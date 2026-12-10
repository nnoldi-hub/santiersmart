<?php

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Baza de date de materiale: căutare, filtrare, sortare pe coloane, adăugare / editare.
 */
#[Layout('layouts.app')]
#[Title('Materiale')]
class Products extends Component
{
    use WithPagination;

    public const SORTABLE = ['name', 'code', 'category', 'unit', 'reference_price', 'order_lines_count', 'created_at'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    /** active | inactive | toate */
    #[Url(except: 'active')]
    public string $status = 'active';

    #[Url(except: 'name')]
    public string $sort = 'name';

    #[Url(except: 'asc')]
    public string $direction = 'asc';

    #[Url(except: 25)]
    public int $perPage = 25;

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, array{from: string, factor: string}> conversii „1 [from] = factor [UM material]” */
    public array $conversions = [];

    public function mount(): void
    {
        $this->resetForm();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'category', 'status', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->direction = in_array($column, ['order_lines_count', 'created_at', 'reference_price'], true) ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    /** Catalogul de pornire (materiale uzuale) – pentru firmele noi. */
    public function installStarter(): void
    {
        $this->authorize('manage-orders');
        $added = \App\Modules\Catalog\Support\StarterCatalog::install();
        app(CurrentTenant::class)->get()?->putSetting('catalog.starter_at', now()->toDateTimeString());
        $this->resetPage();
        $this->dispatch('toast', type: 'success', message: $added > 0
            ? 'Am adăugat '.$added.' materiale uzuale. Le poți modifica sau șterge oricând.'
            : 'Materialele din catalogul de bază există deja.');
    }

    public function dismissStarter(): void
    {
        app(CurrentTenant::class)->get()?->putSetting('catalog.starter_at', 'refuzat');
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function duplicate(int $id): void
    {
        $this->edit($id);
        $this->editingId = null;
        $this->form['code'] = '';
        $this->form['name'] .= ' (copie)';
    }

    public function edit(int $id): void
    {
        $p = Product::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $p->id;
        $this->form = [
            'code' => (string) $p->code,
            'name' => $p->name,
            'description' => (string) $p->description,
            'category' => (string) $p->category,
            'unit' => $p->unit->value,
            'reference_price' => $p->reference_price !== null ? rtrim(rtrim((string) $p->reference_price, '0'), '.') : '',
            'lead_time_days' => $p->lead_time_days !== null ? (string) $p->lead_time_days : '',
            'is_active' => $p->is_active,
        ];
        $this->conversions = \App\Modules\Catalog\Models\UnitConversion::query()->where('product_id', $p->id)
            ->where('to_unit', $p->unit->value)->get()
            ->map(fn ($c) => ['from' => $c->from_unit, 'factor' => rtrim(rtrim(number_format($c->factor, 6, '.', ''), '0'), '.')])->all();
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'form.code' => [
                'nullable', 'string', 'max:60',
                Rule::unique('products', 'code')
                    ->where('tenant_id', app(CurrentTenant::class)->id())
                    ->ignore($this->editingId),
            ],
            'form.name' => ['required', 'string', 'max:250'],
            'form.description' => ['nullable', 'string', 'max:500'],
            'form.category' => ['nullable', 'string', 'max:100'],
            'form.unit' => ['required', Rule::enum(Unit::class)],
            'form.reference_price' => ['nullable', 'numeric', 'min:0'],
            'form.lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'form.is_active' => ['boolean'],
        ], [], [
            'form.code' => 'cod', 'form.name' => 'denumire', 'form.unit' => 'unitate de măsură', 'form.reference_price' => 'preț de referință',
        ])['form'];

        $this->validate([
            'conversions.*.from' => ['required', Rule::enum(Unit::class)],
            'conversions.*.factor' => ['required', 'numeric', 'gt:0'],
        ], [], ['conversions.*.factor' => 'cantitate', 'conversions.*.from' => 'unitate']);

        $attributes = array_map(fn ($v) => $v === '' ? null : $v, $data);

        $product = $this->editingId ? Product::findOrFail($this->editingId) : new Product;
        $product->fill($attributes)->save();
        $this->saveConversions($product);

        $this->dispatch('toast', type: 'success', message: 'Materialul a fost salvat.');
        $this->showForm = false;
        $this->resetForm();
    }

    public function addConversion(): void
    {
        $this->conversions[] = ['from' => Unit::Pallet->value, 'factor' => ''];
    }

    public function removeConversion(int $index): void
    {
        unset($this->conversions[$index]);
        $this->conversions = array_values($this->conversions);
    }

    private function saveConversions(Product $product): void
    {
        \App\Modules\Catalog\Models\UnitConversion::query()->where('product_id', $product->id)->delete();
        foreach (collect($this->conversions)->unique('from') as $c) {
            if ($c['from'] !== $product->unit->value) {
                \App\Modules\Catalog\Models\UnitConversion::create([
                    'product_id' => $product->id, 'from_unit' => $c['from'], 'to_unit' => $product->unit->value, 'factor' => (float) $c['factor'],
                ]);
            }
        }
    }

    private function resetForm(): void
    {
        $this->conversions = [];
        $this->resetValidation();
        $this->editingId = null;
        $this->form = ['code' => '', 'name' => '', 'description' => '', 'category' => '', 'unit' => Unit::Piece->value, 'reference_price' => '', 'lead_time_days' => '', 'is_active' => true];
    }

    public function render()
    {
        $sort = in_array($this->sort, self::SORTABLE, true) ? $this->sort : 'name';
        $direction = $this->direction === 'desc' ? 'desc' : 'asc';

        $products = Product::query()
            ->withCount('orderLines')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->search($this->search)
                ->orWhere('category', 'like', '%'.$this->search.'%')
                ->orWhere('description', 'like', '%'.$this->search.'%')))
            ->when($this->category !== '', fn ($q) => $this->category === '-'
                ? $q->whereNull('category')
                : $q->where('category', $this->category))
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy($sort, $direction)
            ->orderBy('name')
            ->paginate(in_array($this->perPage, [25, 50, 100], true) ? $this->perPage : 25);

        return view('catalog::products', [
            'products' => $products,
            'units' => Unit::options(),
            'priceHistory' => $this->showForm && $this->editingId ? app(\App\Modules\Catalog\Support\PriceHistory::class)->history($this->editingId, 10) : collect(),
            'categories' => Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'total' => Product::query()->count(),
            // oferta apare doar la firmele noi (catalog gol) sau înscrise singure care n-au ales încă
            'offerStarter' => ($tenant = app(CurrentTenant::class)->get()) && ! $tenant->setting('catalog.starter_at')
                && (Product::withTrashed()->count() === 0 || \App\Modules\Billing\Support\Billing::managed($tenant)),
            'starterCount' => \App\Modules\Catalog\Support\StarterCatalog::count(),
        ]);
    }
}
