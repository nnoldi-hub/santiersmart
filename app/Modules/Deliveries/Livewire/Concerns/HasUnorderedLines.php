<?php

namespace App\Modules\Deliveries\Livewire\Concerns;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Shared\Support\NumberParser;

/**
 * „Marfă fără comandă” pe ecranele de recepție: rânduri libere (cod, denumire, UM, cantitate).
 */
trait HasUnorderedLines
{
    /** @var array<int, array{code: string, name: string, unit: string, quantity: string, product_id: string}> */
    public array $extra = [];

    public function addExtra(string $code = '', string $name = '', string $unit = 'buc', string $quantity = ''): void
    {
        $this->extra[] = ['code' => $code, 'name' => $name, 'unit' => Unit::fromText($unit)?->value ?? 'buc', 'quantity' => $quantity, 'product_id' => ''];
    }

    /** Material ales din căutare → completează codul, denumirea și UM. */
    public function pickExtraProduct(int $index, int $productId): void
    {
        $product = Product::query()->find($productId);
        if (! $product || ! isset($this->extra[$index])) {
            return;
        }

        $this->extra[$index] = array_merge($this->extra[$index], [
            'code' => (string) $product->code,
            'name' => $product->name,
            'unit' => $product->unit->value,
            'product_id' => (string) $product->id,
        ]);
    }

    /**
     * Materialele pentru căutare: întâi cele comandate deja la acest furnizor, apoi restul catalogului.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function extraProducts(?int $supplierId): array
    {
        return Product::query()
            ->where('is_active', true)
            ->select('products.*')
            ->selectRaw('EXISTS (SELECT 1 FROM order_lines ol JOIN orders o ON o.id = ol.order_id WHERE ol.product_id = products.id AND o.supplier_id = ?) AS ordered_here', [(int) $supplierId])
            ->orderByDesc('ordered_here')
            ->orderBy('name')
            ->limit(3000)
            ->get()
            ->map(fn (Product $p) => $p->toPickerArray() + ['ordered_here' => (bool) $p->getAttribute('ordered_here')])
            ->all();
    }

    public function removeExtra(int $index): void
    {
        unset($this->extra[$index]);
        $this->extra = array_values($this->extra);
    }

    /** Rândurile completate (cantitate > 0); null dacă există erori. @return array<int, array{code: ?string, name: string, unit: string, quantity: float}>|null */
    protected function parsedExtra(): ?array
    {
        $items = [];
        $ok = true;

        foreach ($this->extra as $i => $row) {
            $name = trim($row['name'] ?? '');
            $code = trim($row['code'] ?? '');
            $raw = trim((string) ($row['quantity'] ?? ''));

            if ($name === '' && $code === '' && $raw === '') {
                continue;
            }

            $quantity = NumberParser::parse($raw);
            if ($quantity === null || $quantity <= 0) {
                $this->addError("extra.$i.quantity", 'Cantitate invalidă.');
                $ok = false;
            }
            if ($name === '') {
                $this->addError("extra.$i.name", 'Scrie denumirea materialului.');
                $ok = false;
            }

            if ($ok) {
                $items[$i] = [
                    'product_id' => ($row['product_id'] ?? '') !== '' ? (int) $row['product_id'] : null,
                    'code' => $code !== '' ? $code : null,
                    'name' => $name,
                    'unit' => Unit::tryFrom($row['unit'] ?? '')?->value ?? 'buc',
                    'quantity' => (float) $quantity,
                ];
            }
        }

        return $ok ? $items : null;
    }

    protected function extraCount(): int
    {
        return collect($this->extra)->filter(fn ($r) => (NumberParser::parse($r['quantity'] ?? '') ?? 0) > 0)->count();
    }
}
