<?php

namespace App\Modules\Sites\Livewire;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Actions\SiteMaterialSummary;
use App\Modules\Sites\Models\Site;
use App\Modules\Sites\Models\SiteRequirement;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Pagina șantierului: situația materialelor (Necesar → Comandat → Recepționat → De comandat → De recepționat),
 * gestionarea necesarului, comenzi și recepții.
 */
#[Layout('layouts.app')]
class Show extends Component
{
    #[Locked]
    public int $siteId;

    #[Url(except: 'materiale')]
    public string $tab = 'materiale';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** toate | de_comandat | de_receptionat | complete */
    #[Url(except: 'toate')]
    public string $filter = 'toate';

    /** Materialele bifate pentru „Comandă din necesar”. @var array<int, string> */
    public array $selected = [];

    // Formular necesar
    public bool $showRequirementForm = false;

    public ?int $editingRequirementId = null;

    /** @var array<string, string> */
    public array $requirement = [];

    // Produs nou rapid (din formularul de necesar)
    public bool $newProductMode = false;

    /** @var array<string, string> */
    public array $newProduct = ['name' => '', 'code' => ''];

    public function mount(int $site): void
    {
        $this->siteId = $this->findSite($site)->id;
        $this->resetRequirementForm();
    }

    private function findSite(int $id): Site
    {
        /** @var User $user */
        $user = Auth::user();

        return Site::query()->visibleTo($user)->with('manager:id,name', 'members:id,name', 'procurers:id,name')->findOrFail($id);
    }

    public function updatedFilter(): void
    {
        $this->selected = [];
    }

    // ---------------- Necesar ----------------

    public function addRequirement(): void
    {
        $this->authorize('manage-sites');
        $this->resetRequirementForm();
        $this->showRequirementForm = true;
    }

    public function editRequirement(int $id): void
    {
        $this->authorize('manage-sites');
        $r = SiteRequirement::where('site_id', $this->siteId)->findOrFail($id);

        $this->resetRequirementForm();
        $this->editingRequirementId = $r->id;
        $this->requirement = [
            'product_id' => (string) $r->product_id,
            'quantity' => rtrim(rtrim((string) $r->quantity, '0'), '.'),
            'unit' => $r->unit->value,
            'needed_by' => $r->needed_by?->toDateString() ?? '',
            'notes' => (string) $r->notes,
            'work_phase_id' => (string) ($r->work_phase_id ?? ''),
        ];
        $this->showRequirementForm = true;
    }

    /** Adaugă în necesar un material comandat „în afara necesarului”, cu cantitatea comandată. */
    public function addToPlan(int $productId, string $unit, string $quantity): void
    {
        $this->authorize('manage-sites');
        $this->resetRequirementForm();
        $this->requirement['product_id'] = (string) $productId;
        $this->requirement['unit'] = $unit;
        $this->requirement['quantity'] = $quantity;
        $this->showRequirementForm = true;
    }

    /** La alegerea materialului, completează unitatea lui de măsură. */
    public function updatedRequirement(mixed $value, string $key): void
    {
        if ($key === 'product_id' && $value && ($product = Product::find((int) $value))) {
            $this->requirement['unit'] = $product->unit->value;
        }
    }

    public function saveRequirement(): void
    {
        $this->authorize('manage-sites');

        if ($this->newProductMode) {
            $data = $this->validate([
                'newProduct.name' => ['required', 'string', 'max:250'],
                'newProduct.code' => ['nullable', 'string', 'max:60',
                    Rule::unique('products', 'code')->where('tenant_id', app(CurrentTenant::class)->id())],
                'requirement.unit' => ['required', Rule::enum(Unit::class)],
            ], [], ['newProduct.name' => 'denumire', 'newProduct.code' => 'cod'])['newProduct'];

            $product = Product::create(['name' => $data['name'], 'code' => $data['code'] ?: null, 'unit' => $this->requirement['unit'], 'is_active' => true]);
            $this->requirement['product_id'] = (string) $product->id;
            $this->newProductMode = false;
        }

        $data = $this->validate([
            'requirement.product_id' => ['required', Rule::in(Product::query()->pluck('id')->all())],
            'requirement.quantity' => ['required', 'numeric', 'gt:0'],
            'requirement.unit' => ['required', Rule::enum(Unit::class)],
            'requirement.needed_by' => ['nullable', 'date'],
            'requirement.notes' => ['nullable', 'string', 'max:190'],
            'requirement.work_phase_id' => ['nullable', Rule::in(array_keys(\App\Modules\Reporting\Models\WorkPhase::options()))],
        ], [], [
            'requirement.product_id' => 'material', 'requirement.quantity' => 'cantitate', 'requirement.unit' => 'UM',
        ])['requirement'];

        $existing = SiteRequirement::query()
            ->where('site_id', $this->siteId)
            ->where('product_id', (int) $data['product_id'])
            ->where('unit', $data['unit'])
            ->when($this->editingRequirementId, fn ($q) => $q->where('id', '!=', $this->editingRequirementId))
            ->first();

        if ($existing) {
            $this->addError('requirement.product_id', 'Materialul e deja în necesar cu această UM. Modifică rândul existent.');

            return;
        }

        $model = $this->editingRequirementId
            ? SiteRequirement::where('site_id', $this->siteId)->findOrFail($this->editingRequirementId)
            : new SiteRequirement(['site_id' => $this->siteId, 'source' => 'manual']);

        $model->fill([
            'product_id' => (int) $data['product_id'],
            'quantity' => round((float) $data['quantity'], 3),
            'unit' => $data['unit'],
            'needed_by' => $data['needed_by'] ?: null,
            'notes' => $data['notes'] ?: null,
            'work_phase_id' => ($data['work_phase_id'] ?? '') ?: null,
        ])->save();

        $this->showRequirementForm = false;
        $this->dispatch('toast', type: 'success', message: 'Necesarul a fost actualizat.');
    }

    public function deleteRequirement(int $id): void
    {
        $this->authorize('manage-sites');
        SiteRequirement::where('site_id', $this->siteId)->findOrFail($id)->delete();
        $this->showRequirementForm = false;
        $this->dispatch('toast', type: 'success', message: 'Materialul a fost scos din necesar.');
    }

    private function resetRequirementForm(): void
    {
        $this->resetValidation();
        $this->editingRequirementId = null;
        $this->newProductMode = false;
        $this->newProduct = ['name' => '', 'code' => ''];
        $this->requirement = ['product_id' => '', 'quantity' => '', 'unit' => Unit::Piece->value, 'needed_by' => '', 'notes' => '', 'work_phase_id' => ''];
    }

    // ---------------- Comandă din necesar ----------------

    public function selectAllToOrder(): void
    {
        $site = $this->findSite($this->siteId);
        $this->selected = app(SiteMaterialSummary::class)->forSite($site)
            ->where('to_order', '>', 0)->pluck('key')->all();
    }

    /** Modulul „oferte”: cerere de ofertă cu materialele bifate (cantitatea de comandat). */
    public function quoteSelected(): void
    {
        abort_unless(\App\Shared\Support\Features::enabled('oferte'), 404);
        $this->authorize('manage-orders');
        $site = $this->findSite($this->siteId);

        $rows = app(SiteMaterialSummary::class)->forSite($site)
            ->whereIn('key', $this->selected)
            ->where('to_order', '>', 0);

        if ($rows->isEmpty()) {
            $this->dispatch('toast', type: 'error', message: 'Bifează cel puțin un material cu cantitate de comandat.');

            return;
        }

        session()->put('quote_prefill', [
            'site_id' => $site->id,
            'lines' => $rows->map(fn ($r) => [
                'product_id' => $r['product_id'],
                'quantity' => $r['to_order'],
                'unit' => $r['unit']->value,
                'needed_by' => $r['required_by']?->toDateString(),
            ])->values()->all(),
        ]);

        $this->redirect(route('quotes.create', ['din_necesar' => 1]), navigate: true);
    }

    /** Deschide formularul de comandă precompletat cu ce e de comandat la materialele bifate. */
    public function orderSelected(): void
    {
        $this->authorize('manage-orders');
        $site = $this->findSite($this->siteId);

        $rows = app(SiteMaterialSummary::class)->forSite($site)
            ->whereIn('key', $this->selected)
            ->where('to_order', '>', 0);

        if ($rows->isEmpty()) {
            $this->dispatch('toast', type: 'error', message: 'Bifează cel puțin un material cu cantitate de comandat.');

            return;
        }

        session()->put('order_prefill', [
            'site_id' => $site->id,
            'lines' => $rows->map(fn ($r) => [
                'product_id' => $r['product_id'],
                'quantity' => $r['to_order'],
                'unit' => $r['unit']->value,
                'needed_by' => $r['required_by']?->toDateString(),
            ])->values()->all(),
        ]);

        $this->redirect(route('orders.create', ['site' => $site->id, 'din_necesar' => 1]), navigate: true);
    }

    /** „Ai date de test pe acest șantier · Șterge-le” (comanda de test de la „Bun venit”). */
    public function deleteTestData(\App\Modules\Suppliers\Actions\DeleteTestData $action): void
    {
        $this->authorize('manage-suppliers');
        $messages = [];
        foreach (\App\Modules\Suppliers\Actions\DeleteTestData::suppliersFor($this->siteId) as $supplier) {
            $messages[] = \App\Modules\Suppliers\Actions\DeleteTestData::message($action->handle($supplier));
        }
        session()->flash('success', $messages ? implode(' ', array_unique($messages)) : 'Nu mai sunt date de test.');
        $this->redirect(route('sites.show', $this->siteId), navigate: true);
    }

    public function render()
    {
        $summary = app(SiteMaterialSummary::class);
        $site = $this->findSite($this->siteId);

        $all = $summary->forSite($site, $this->search);
        $materials = match ($this->filter) {
            'de_comandat' => $all->where('to_order', '>', 0)->values(),
            'de_receptionat' => $all->where('remaining', '>', 0)->values(),
            'complete' => $all->filter(fn ($r) => $r['to_order'] == 0 && $r['remaining'] == 0 && $r['ordered'] > 0)->values(),
            default => $all,
        };

        $orders = $this->tab === 'comenzi'
            ? Order::query()->where('site_id', $site->id)->with(['supplier:id,name', 'lines' => fn ($q) => $q->withDelivered()])
                ->latest('order_date')->latest('id')->limit(100)->get()
            : collect();

        $deliveries = $this->tab === 'receptii'
            ? DeliveryNote::query()->where('site_id', $site->id)->with(['supplier:id,name', 'receiver:id,name'])->withCount('lines')
                ->latest('delivery_date')->latest('id')->limit(100)->get()
            : collect();

        $totals = SiteMaterialSummary::totals($this->search === '' ? $all : $summary->forSite($site));

        return view('sites::show', [
            'site' => $site,
            'materials' => $materials,
            'orders' => $orders,
            'deliveries' => $deliveries,
            'totals' => $totals,
            'health' => \App\Modules\Sites\Support\SiteHealth::for($site),
            'hasTestData' => \App\Modules\Suppliers\Actions\DeleteTestData::suppliersFor($site->id)->isNotEmpty(),
            'stats' => [
                'open_orders' => Order::query()->where('site_id', $site->id)->whereIn('status', OrderStatus::open())->count(),
            ],
            'products' => $this->showRequirementForm
                ? Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'unit'])
                : collect(),
            'units' => Unit::options(),
        ])->title($site->name);
    }
}
