<?php

namespace App\Modules\Quotes\Livewire;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Quotes\Actions\CreateQuoteRequest;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Support\Features;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Cerere de ofertă nouă: materialele (de obicei din necesarul șantierului) + furnizorii. */
#[Layout('layouts.app')]
#[Title('Cerere de ofertă nouă')]
class Create extends Component
{
    public string $site_id = '';

    /** @var array<int, array{product_id: string, quantity: string, unit: string, needed_by: string, notes: string}> */
    public array $lines = [];

    /** @var array<int, string> furnizorii bifați */
    public array $supplierIds = [];

    /** @var array<int|string, string> [supplier id => email] */
    public array $emails = [];

    public string $respond_by = '';

    public string $message = '';

    public function mount(): void
    {
        abort_unless(Features::enabled('oferte'), 404);
        $this->authorize('manage-orders');

        $prefill = request()->boolean('din_necesar') ? session()->pull('quote_prefill') : null;
        if ($prefill) {
            $this->site_id = (string) $prefill['site_id'];
            $this->lines = array_map(fn ($l) => [
                'product_id' => (string) $l['product_id'],
                'quantity' => (string) $l['quantity'],
                'unit' => $l['unit'],
                'needed_by' => (string) ($l['needed_by'] ?? ''),
                'notes' => '',
            ], $prefill['lines']);
        } else {
            $this->site_id = (string) request()->query('site', '');
            $this->addLine();
        }
        $this->respond_by = today()->addDays(3)->toDateString();
    }

    public function addLine(): void
    {
        $this->lines[] = ['product_id' => '', 'quantity' => '', 'unit' => Unit::Piece->value, 'needed_by' => '', 'notes' => ''];
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function updatedLines(mixed $value, string $key): void
    {
        [$index, $field] = array_pad(explode('.', $key), 2, null);
        if ($field === 'product_id' && $value && ($product = Product::find((int) $value))) {
            $this->lines[(int) $index]['unit'] = $product->unit->value;
        }
    }

    public function updatedSupplierIds(): void
    {
        foreach (Supplier::query()->whereIn('id', $this->supplierIds)->get(['id', 'email']) as $s) {
            $this->emails[$s->id] ??= (string) $s->email;
        }
    }

    public function save(CreateQuoteRequest $action): void
    {
        $this->authorize('manage-orders');
        /** @var User $user */
        $user = Auth::user();

        $this->validate([
            'site_id' => ['required', Rule::in(Site::query()->visibleTo($user)->pluck('id')->all())],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', Rule::exists('products', 'id')],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit' => ['required', Rule::enum(Unit::class)],
            'lines.*.needed_by' => ['nullable', 'date'],
            'lines.*.notes' => ['nullable', 'string', 'max:190'],
            'supplierIds' => ['required', 'array', 'min:1', 'max:15'],
            'supplierIds.*' => [Rule::exists('suppliers', 'id')],
            'respond_by' => ['nullable', 'date', 'after_or_equal:today'],
            'message' => ['nullable', 'string', 'max:2000'],
        ], [
            'supplierIds.required' => 'Alege cel puțin un furnizor.',
            'lines.required' => 'Adaugă cel puțin un material.',
        ], ['site_id' => 'șantier', 'lines.*.product_id' => 'material', 'lines.*.quantity' => 'cantitate', 'respond_by' => 'termen de răspuns']);

        $suppliers = [];
        foreach ($this->supplierIds as $id) {
            $email = trim((string) ($this->emails[$id] ?? ''));
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addError("emails.$id", 'Adresă de email greșită.');

                return;
            }
            $suppliers[(int) $id] = $email;
        }

        $result = $action->handle(Site::findOrFail((int) $this->site_id), $this->lines, $suppliers,
            $this->respond_by ?: null, $this->message ?: null, $user);

        $text = "Cererea {$result['request']->number} a fost trimisă la {$result['sent']} ".($result['sent'] === 1 ? 'furnizor' : 'furnizori').'.';
        if ($result['failed']) {
            $text .= ' Fără email (copiază-le linkul din pagina cererii): '.implode(', ', $result['failed']).'.';
        }
        session()->flash($result['failed'] ? 'error' : 'success', $text);
        $this->redirect(route('quotes.show', $result['request']->id), navigate: true);
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        return view('quotes::create', [
            'sites' => Site::query()->visibleTo($user)->active()->orderBy('name')->pluck('name', 'id'),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'unit']),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
            'units' => Unit::options(),
        ]);
    }
}
