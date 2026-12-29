<?php

namespace App\Modules\Orders\Livewire;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Enums\SiteStatus;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Creare și editare comandă, cu linii.
 */
#[Layout('layouts.app')]
class Form extends Component
{
    #[Locked]
    public ?int $orderId = null;

    public string $site_id = '';

    public string $supplier_id = '';

    public string $order_date = '';

    public string $supplier_reference = '';

    public string $work_phase_id = '';

    #[\Livewire\Attributes\Locked]
    public string $originalPhaseId = '';

    public string $notes = '';

    /** @var array<int, array<string, mixed>> */
    public array $lines = [];

    /** Linii cu recepții: produsul nu se poate schimba, linia nu se poate șterge. @var array<int, float> */
    #[Locked]
    public array $deliveredByLine = [];

    #[Locked]
    public bool $fromRequirements = false;

    // Produs nou rapid
    public bool $showProductForm = false;

    public ?int $productForLine = null;

    /** @var array<string, string> */
    public array $newProduct = ['name' => '', 'code' => '', 'unit' => 'buc'];

    public function mount(?int $order = null): void
    {
        if ($order) {
            $model = Order::query()->with(['lines' => fn ($q) => $q->withDelivered()])->findOrFail($order);

            abort_unless($model->status->isEditable(), 403, 'Comanda nu mai poate fi modificată.');

            $this->orderId = $model->id;
            $this->site_id = (string) $model->site_id;
            $this->supplier_id = (string) $model->supplier_id;
            $this->order_date = $model->order_date->toDateString();
            $this->supplier_reference = (string) $model->supplier_reference;
            $this->work_phase_id = (string) ($model->work_phase_id ?? '');
            $this->originalPhaseId = $this->work_phase_id;
            $this->notes = (string) $model->notes;

            foreach ($model->lines as $line) {
                $this->lines[] = [
                    'id' => $line->id,
                    'product_id' => (string) $line->product_id,
                    'quantity' => rtrim(rtrim((string) $line->quantity, '0'), '.'),
                    'unit' => $line->unit->value,
                    'unit_price' => $line->unit_price !== null ? rtrim(rtrim((string) $line->unit_price, '0'), '.') : '',
                    'needed_by' => $line->needed_by?->toDateString() ?? '',
                    'notes' => (string) $line->notes,
                    'work_phase_id' => (string) ($line->work_phase_id ?? ''),
                ];
                if ($line->deliveredQuantity() > 0) {
                    $this->deliveredByLine[$line->id] = $line->deliveredQuantity();
                }
            }
        } else {
            $this->site_id = (string) request()->query('site', '');
            $this->supplier_id = (string) request()->query('supplier', '');
            $this->order_date = today()->toDateString();

            // „Comandă din necesar”: liniile vin precompletate de pe pagina șantierului
            $prefill = request()->boolean('din_necesar') ? session()->pull('order_prefill') : null;

            if ($prefill && ! empty($prefill['lines'])) {
                $this->site_id = (string) $prefill['site_id'];
                foreach ($prefill['lines'] as $line) {
                    $this->lines[] = [
                        'id' => null,
                        'product_id' => (string) $line['product_id'],
                        'quantity' => rtrim(rtrim(number_format((float) $line['quantity'], 3, '.', ''), '0'), '.'),
                        'unit' => $line['unit'],
                        'unit_price' => '',
                        'needed_by' => $line['needed_by'] ?? '',
                        'notes' => '',
                    ];
                }
                $this->fromRequirements = true;
            } elseif (request()->boolean('test') && ($test = session()->pull('order_test_prefill')) && ! empty($test['lines'])) {
                // comanda de test de la „Bun venit”: 2 materiale uzuale, gata de trimis
                foreach ($test['lines'] as $line) {
                    $this->lines[] = [
                        'id' => null,
                        'product_id' => (string) $line['product_id'],
                        'quantity' => (string) $line['quantity'],
                        'unit' => $line['unit'],
                        'unit_price' => '',
                        'needed_by' => '',
                        'notes' => '',
                    ];
                }
            } else {
                $this->addLine();
            }
        }
    }

    public function addLine(): void
    {
        $last = end($this->lines) ?: null;

        $this->lines[] = [
            'id' => null,
            'product_id' => '',
            'quantity' => '',
            'unit' => Unit::Piece->value,
            'unit_price' => '',
            'needed_by' => $last['needed_by'] ?? '',   // aceeași dată ca linia anterioară
            'notes' => '',
        ];
    }

    public function removeLine(int $index): void
    {
        $id = $this->lines[$index]['id'] ?? null;

        if ($id && isset($this->deliveredByLine[$id])) {
            $this->dispatch('toast', type: 'error', message: 'Linia are recepții și nu poate fi ștearsă.');

            return;
        }

        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    /** La alegerea produsului, completează unitatea lui de măsură. */
    public function updatedLines(mixed $value, string $key): void
    {
        [$index, $field] = array_pad(explode('.', $key), 2, null);

        if ($field === 'product_id' && $value) {
            $product = Product::find((int) $value);
            if ($product) {
                $this->lines[(int) $index]['unit'] = $product->unit->value;
                // ultimul preț plătit (la acest furnizor, apoi la oricare), altfel prețul de referință
                if (($this->lines[(int) $index]['unit_price'] ?? '') === '') {
                    $price = app(\App\Modules\Catalog\Support\PriceHistory::class)->lastPrice($product->id, (int) $this->supplier_id ?: null);
                    $this->lines[(int) $index]['unit_price'] = \App\Modules\Catalog\Support\PriceHistory::format($price);
                }
            }
        }
    }

    public function openProductForm(int $lineIndex): void
    {
        $this->productForLine = $lineIndex;
        $this->newProduct = ['name' => '', 'code' => '', 'unit' => Unit::Piece->value];
        $this->resetValidation('newProduct.*');
        $this->showProductForm = true;
    }

    public function createProduct(): void
    {
        $this->authorize('manage-orders');

        $data = $this->validate([
            'newProduct.name' => ['required', 'string', 'max:250'],
            'newProduct.code' => ['nullable', 'string', 'max:60',
                Rule::unique('products', 'code')->where('tenant_id', app(CurrentTenant::class)->id())],
            'newProduct.unit' => ['required', Rule::enum(Unit::class)],
        ], [], ['newProduct.name' => 'denumire', 'newProduct.code' => 'cod'])['newProduct'];

        $product = Product::create([
            'name' => $data['name'],
            'code' => $data['code'] ?: null,
            'unit' => $data['unit'],
            'is_active' => true,
        ]);

        $this->dispatch('ss-product-added', product: $product->toPickerArray());

        if ($this->productForLine !== null && isset($this->lines[$this->productForLine])) {
            $this->lines[$this->productForLine]['product_id'] = (string) $product->id;
            $this->lines[$this->productForLine]['unit'] = $product->unit->value;
        }

        $this->showProductForm = false;
        $this->dispatch('toast', type: 'success', message: 'Produsul „'.$product->name.'” a fost adăugat.');
    }

    public function save(SaveOrder $action, bool $send = false): void
    {
        $this->authorize('manage-orders');

        /** @var User $user */
        $user = Auth::user();

        $siteIds = Site::query()->visibleTo($user)->pluck('id')->all();
        $supplierIds = Supplier::query()->pluck('id')->all();
        $productIds = Product::query()->pluck('id')->all();

        $this->validate([
            'site_id' => ['required', Rule::in($siteIds)],
            'supplier_id' => ['required', Rule::in($supplierIds)],
            'order_date' => ['required', 'date'],
            'supplier_reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', Rule::in($productIds)],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.unit' => ['required', Rule::enum(Unit::class)],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.needed_by' => ['nullable', 'date'],
            'lines.*.notes' => ['nullable', 'string', 'max:190'],
        ], [
            'lines.*.product_id.required' => 'Alege produsul.',
            'lines.*.quantity.required' => 'Cantitatea e obligatorie.',
            'lines.*.quantity.gt' => 'Cantitatea trebuie să fie mai mare decât 0.',
            'lines.*.quantity.numeric' => 'Cantitatea trebuie să fie un număr (folosește punct pentru zecimale).',
        ], [
            'site_id' => 'șantier', 'supplier_id' => 'furnizor', 'order_date' => 'data comenzii',
        ]);

        // nu se poate comanda mai puțin decât s-a livrat deja
        foreach ($this->lines as $i => $line) {
            $delivered = $this->deliveredByLine[$line['id'] ?? 0] ?? 0;
            if ($delivered > 0 && (float) $line['quantity'] < $delivered) {
                $this->addError("lines.$i.quantity", 'Minim '.rtrim(rtrim(number_format($delivered, 3, ',', ''), '0'), ',').' (cantitatea deja livrată).');

                return;
            }
        }

        // liniile care aveau etapa comenzii urmează noua etapă; cele cu etapă proprie (din Excel) o păstrează
        $lines = array_map(function (array $line) {
            if (($line['work_phase_id'] ?? '') === $this->originalPhaseId) {
                $line['work_phase_id'] = '';
            }

            return $line;
        }, $this->lines);

        $order = $action->handle(
            $this->orderId ? Order::findOrFail($this->orderId) : null,
            [
                'site_id' => (int) $this->site_id,
                'supplier_id' => (int) $this->supplier_id,
                'order_date' => $this->order_date,
                'supplier_reference' => $this->supplier_reference ?: null,
                'notes' => $this->notes ?: null,
                'work_phase_id' => $this->work_phase_id !== '' && array_key_exists((int) $this->work_phase_id, \App\Modules\Reporting\Models\WorkPhase::options()) ? (int) $this->work_phase_id : null,
            ],
            $lines,
            $user,
            $send,
        );

        session()->flash('success', $this->orderId ? 'Comanda a fost actualizată.' : 'Comanda '.$order->number.' a fost creată.');

        $this->redirect(route('orders.show', $order->id), navigate: true);
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();
        $order = $this->orderId ? Order::find($this->orderId) : null;

        return view('orders::form', [
            'order' => $order,
            'sites' => Site::query()->visibleTo($user)
                ->where(fn ($q) => $q->where('status', SiteStatus::Active)->orWhere('id', (int) $this->site_id))
                ->orderBy('name')->pluck('name', 'id')->all(),
            'suppliers' => Supplier::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', (int) $this->supplier_id))
                ->orderBy('name')->pluck('name', 'id')->all(),
            'products' => Product::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', collect($this->lines)->pluck('product_id')->filter()->all()))
                ->orderBy('name')->get(['id', 'code', 'name', 'unit', 'category', 'reference_price']),
            'units' => Unit::options(),
            'isDraft' => ! $order || $order->status === OrderStatus::Draft,
            'missingPrices' => collect($this->lines)->filter(fn ($l) => ($l['product_id'] ?? '') !== '' && ($l['unit_price'] ?? '') === '')->count(),
        ])->title($order ? 'Editează '.$order->number : 'Comandă nouă');
    }
}
