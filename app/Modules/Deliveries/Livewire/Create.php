<?php

namespace App\Modules\Deliveries\Livewire;

use App\Models\User;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Sites\Enums\SiteStatus;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Support\NumberParser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use App\Shared\Uploads\ResolvesUploads;
use Livewire\WithFileUploads;

/**
 * Recepție nouă: șantier → furnizor → nr. aviz → cantități primite pe liniile deschise.
 * Gândit în primul rând pentru telefon (șeful de șantier, la descărcarea mărfii).
 */
#[Layout('layouts.app')]
#[Title('Recepție nouă')]
class Create extends Component
{
    use ResolvesUploads;
    use WithFileUploads;

    public string $site_id = '';

    public string $supplier_id = '';

    public string $number = '';

    public string $delivery_date = '';

    public string $notes = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $attachment = null;

    /** @var array<int|string, string> [order_line_id => cantitate] */
    public array $quantities = [];

    public function mount(): void
    {
        $this->site_id = (string) request()->query('site', '');
        $this->supplier_id = (string) request()->query('supplier', '');
        $this->delivery_date = today()->toDateString();

        // un singur șantier vizibil → îl alegem automat
        if ($this->site_id === '' && count($sites = $this->siteOptions()) === 1) {
            $this->site_id = (string) array_key_first($sites);
        }

        $this->autoSelectSupplier();
    }

    public function updatedSiteId(): void
    {
        $this->supplier_id = '';
        $this->quantities = [];
        $this->autoSelectSupplier();
    }

    public function updatedSupplierId(): void
    {
        $this->quantities = [];
    }

    private function autoSelectSupplier(): void
    {
        if ($this->site_id !== '' && $this->supplier_id === '') {
            $suppliers = $this->supplierOptions();
            if (count($suppliers) === 1) {
                $this->supplier_id = (string) array_key_first($suppliers);
            }
        }
    }

    public function fillRemaining(int $lineId): void
    {
        $line = $this->openLines()->firstWhere('id', $lineId);

        if ($line) {
            $this->quantities[$lineId] = rtrim(rtrim(number_format($line->remainingQuantity(), 3, '.', ''), '0'), '.');
        }
    }

    public function fillAll(): void
    {
        foreach ($this->openLines() as $line) {
            $this->quantities[$line->id] = rtrim(rtrim(number_format($line->remainingQuantity(), 3, '.', ''), '0'), '.');
        }
    }

    public function save(RecordDelivery $action): void
    {
        $this->resolveUploads('attachment');

        $this->authorize('receive-deliveries');

        $this->validate([
            'site_id' => ['required', Rule::in(array_keys($this->siteOptions()))],
            'supplier_id' => ['required', Rule::in(array_keys($this->supplierOptions()))],
            'number' => ['required', 'string', 'max:60'],
            'delivery_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
            'quantities.*' => ['nullable'],
        ], [
            'number.required' => 'Completează numărul avizului.',
            'delivery_date.before_or_equal' => 'Data recepției nu poate fi în viitor.',
        ], [
            'site_id' => 'șantier', 'supplier_id' => 'furnizor', 'delivery_date' => 'data recepției', 'attachment' => 'documentul',
        ]);

        // cantități: acceptă și virgulă zecimală
        $parsed = [];
        foreach ($this->quantities as $lineId => $value) {
            if (trim((string) $value) === '') {
                continue;
            }
            $number = NumberParser::parse($value);
            if ($number === null || $number < 0) {
                $this->addError("quantities.$lineId", 'Cantitate invalidă.');

                return;
            }
            if ($number > 0) {
                $parsed[$lineId] = $number;
            }
        }

        /** @var User $user */
        $user = Auth::user();

        $note = $action->handle([
            'site_id' => (int) $this->site_id,
            'supplier_id' => (int) $this->supplier_id,
            'number' => $this->number,
            'delivery_date' => $this->delivery_date,
            'notes' => $this->notes ?: null,
        ], $parsed, $user, $this->attachment);

        session()->flash('success', 'Recepția avizului '.$note->number.' a fost înregistrată.');
        $this->redirect(route('sites.show', $note->site_id), navigate: true);
    }

    /** @return array<int, string> */
    private function siteOptions(): array
    {
        /** @var User $user */
        $user = Auth::user();

        return Site::query()->visibleTo($user)->where('status', SiteStatus::Active)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Doar furnizorii care au comenzi deschise pe șantierul ales. @return array<int, string> */
    private function supplierOptions(): array
    {
        if ($this->site_id === '') {
            return [];
        }

        return Supplier::query()
            ->whereHas('orders', fn ($q) => $q->where('site_id', (int) $this->site_id)
                ->whereIn('status', [OrderStatus::Sent, OrderStatus::Partial, OrderStatus::Completed]))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /** @return Collection<int, OrderLine> */
    private function openLines(): Collection
    {
        if ($this->site_id === '' || $this->supplier_id === '') {
            return collect();
        }

        return OrderLine::query()
            ->withDelivered()
            ->with(['product:id,code,name', 'order:id,number,order_date'])
            ->whereHas('order', fn ($q) => $q
                ->where('site_id', (int) $this->site_id)
                ->where('supplier_id', (int) $this->supplier_id)
                ->whereIn('status', OrderStatus::open()))
            ->orderBy('order_id')
            ->orderBy('position')
            ->get()
            ->filter(fn (OrderLine $l) => $l->remainingQuantity() > 0)
            ->values();
    }

    public function render()
    {
        $lines = $this->openLines();

        return view('deliveries::create', [
            'sites' => $this->siteOptions(),
            'suppliers' => $this->supplierOptions(),
            'lines' => $lines,
            'filledCount' => collect($this->quantities)->filter(fn ($v) => trim((string) $v) !== '' && (float) str_replace(',', '.', $v) > 0)->count(),
        ]);
    }
}
