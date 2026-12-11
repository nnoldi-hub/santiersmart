<?php

namespace App\Modules\Suppliers\Livewire;

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Suppliers\Models\Supplier;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Furnizori')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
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
        $s = Supplier::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $s->id;
        $this->form = [
            'name' => $s->name,
            'cui' => (string) $s->cui,
            'contact_person' => (string) $s->contact_person,
            'email' => (string) $s->email,
            'phone' => (string) $s->phone,
            'address' => (string) $s->address,
            'notes' => (string) $s->notes,
            'lead_time_days' => $s->lead_time_days !== null ? (string) $s->lead_time_days : '',
            'is_active' => $s->is_active,
        ];
        $this->showForm = true;
    }

    /** Starea ANAF găsită la „Completează de la ANAF”, salvată odată cu furnizorul. */
    public ?array $anafCompany = null;

    public function fillFromAnaf(): void
    {
        $company = \App\Shared\Anaf\AnafLookup::run($this, 'form.cui', $this->form['cui'] ?? '');
        if (! $company) {
            return;
        }
        $this->anafCompany = $company;
        $this->form['name'] = trim((string) ($this->form['name'] ?? '')) !== '' ? $this->form['name'] : $company['name'];
        $this->form['address'] = trim(implode(', ', array_filter([$company['address'], $company['city'], $company['county']])), ', ') ?: ($this->form['address'] ?? '');
        $this->form['phone'] = trim((string) ($this->form['phone'] ?? '')) !== '' ? $this->form['phone'] : $company['phone'];
        $warning = $company['deregistered'] ? 'Atenție: firma figurează radiată.' : ($company['inactive'] ? 'Atenție: firma e declarată inactivă fiscal.' : (! $company['vat'] ? 'Firma nu e plătitoare de TVA.' : null));
        $this->dispatch('toast', type: $warning && ($company['inactive'] || $company['deregistered']) ? 'error' : 'success',
            message: 'Găsit la ANAF: '.$company['name'].'.'.($warning ? ' '.$warning : ''));
    }

    public function save(): void
    {
        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:190'],
            'form.cui' => ['nullable', 'string', 'max:20'],
            'form.contact_person' => ['nullable', 'string', 'max:190'],
            'form.email' => ['nullable', 'email', 'max:190'],
            'form.phone' => ['nullable', 'string', 'max:30'],
            'form.address' => ['nullable', 'string', 'max:190'],
            'form.notes' => ['nullable', 'string', 'max:2000'],
            'form.lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'form.is_active' => ['boolean'],
        ], [], ['form.name' => 'denumire', 'form.email' => 'email'])['form'];

        $attributes = array_map(fn ($v) => $v === '' ? null : $v, $data);

        $supplier = $this->editingId ? Supplier::findOrFail($this->editingId) : new Supplier;
        $supplier->fill($attributes)->save();
        if ($this->anafCompany && \App\Shared\Anaf\AnafClient::normalizeCui($supplier->cui) === $this->anafCompany['cui']) {
            \App\Shared\Anaf\SupplierStatus::store($supplier, $this->anafCompany);
        }

        $this->dispatch('toast', type: 'success', message: $this->editingId ? 'Furnizorul a fost actualizat.' : 'Furnizorul a fost adăugat.');
        $this->showForm = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->anafCompany = null;
        $this->editingId = null;
        $this->form = ['name' => '', 'cui' => '', 'contact_person' => '', 'email' => '', 'phone' => '', 'address' => '', 'notes' => '', 'lead_time_days' => '', 'is_active' => true];
    }

    public function render()
    {
        $suppliers = Supplier::query()
            ->withCount(['orders as open_orders_count' => fn ($q) => $q->visibleTo(auth()->user())->whereIn('status', OrderStatus::open())])
            ->when($this->search !== '', function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('cui', 'like', $term)->orWhere('contact_person', 'like', $term));
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(config('sitesupply.per_page'));

        return view('suppliers::index', ['suppliers' => $suppliers]);
    }
}
