<?php

namespace App\Modules\Deliveries\Actions;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Suppliers\Matching\ProductMatcher;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Ocr\ExtractedDocument;
use Illuminate\Support\Collection;

/**
 * Transformă ce a citit OCR-ul de pe aviz într-o propunere de recepție:
 * furnizorul, numărul, data și, pentru fiecare rând, linia de comandă deschisă corespunzătoare.
 */
class ProposeDeliveryLines
{
    public function __construct(private readonly ProductMatcher $matcher) {}

    /**
     * @return array<string, mixed>
     */
    public function propose(int $siteId, ?int $supplierId, ExtractedDocument $doc): array
    {
        $threshold = (float) config('sitesupply.ocr.confidence_threshold', 0.8);

        [$supplier, $supplierMethod] = $this->resolveSupplier($siteId, $supplierId, $doc);

        $proposal = [
            'supplier_id' => $supplier?->id,
            'supplier_method' => $supplierMethod,
            'number' => $doc->number,
            'date' => $doc->date,
            'header_low' => [
                'number' => ($doc->fieldConfidence['number'] ?? 1) < $threshold,
                'date' => ($doc->fieldConfidence['date'] ?? 1) < $threshold,
            ],
            'items' => [],
        ];

        $lines = $supplier ? $this->openLines($siteId, $supplier->id) : collect();
        $productIds = $lines->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        foreach ($doc->items as $index => $item) {
            $row = [
                'index' => $index,
                'code' => $item['code'] ?? null,
                'description' => $item['description'] ?? null,
                'quantity' => $item['quantity'] ?? null,
                'original_quantity' => $item['quantity'] ?? null,
                'unit' => $item['unit'] ?? null,
                'confidence' => (float) ($item['confidence'] ?? 0),
                'low' => (float) ($item['confidence'] ?? 0) < $threshold || ($item['quantity'] ?? null) === null,
                'order_line_id' => null,
                'method' => null,
                'score' => 0,
                'note' => null,
            ];

            if ($supplier && $productIds !== []) {
                $match = $this->matcher->match($supplier, $row['code'], null, $row['description'], $productIds);

                if ($match->found()) {
                    $line = $lines->first(fn (OrderLine $l) => (int) $l->product_id === $match->productId && $l->remainingQuantity() > 0)
                        ?? $lines->first(fn (OrderLine $l) => (int) $l->product_id === $match->productId);

                    $row['order_line_id'] = $line?->id;
                    $row['method'] = $match->method;
                    $row['score'] = $match->score;
                    $row['low'] = $row['low'] || ! $match->isCertain();

                    // conversie UM (ex. paleți → saci) din catalogul furnizorului
                    $sp = $match->supplierProduct;
                    $unit = Unit::fromText($row['unit']);
                    if ($line && $row['quantity'] !== null && $sp && (float) $sp->conversion_factor !== 1.0 && ($unit === null || $unit !== $line->unit)) {
                        $row['quantity'] = $sp->toProductQuantity((float) $row['quantity']);
                        $row['note'] = 'Convertit din '.$row['original_quantity'].' '.($row['unit'] ?: 'UM furnizor').'.';
                    } elseif ($line && $row['quantity'] !== null && $unit !== null && $unit !== $line->unit) {
                        // conversii generale (t → kg) sau trecute pe material (palet → sac)
                        $converted = app(\App\Modules\Catalog\Support\UnitConverter::class)->convert((float) $row['quantity'], $unit, $line->unit, (int) $line->product_id);
                        if ($converted !== null) {
                            $row['quantity'] = $converted;
                            $row['note'] = 'Convertit din '.$row['original_quantity'].' '.$unit->label().'.';
                        }
                    }
                }
            }

            $proposal['items'][] = $row;
        }

        return $proposal;
    }

    /**
     * @return array{0: ?Supplier, 1: ?string}
     */
    private function resolveSupplier(int $siteId, ?int $supplierId, ExtractedDocument $doc): array
    {
        if ($supplierId) {
            return [Supplier::find($supplierId), 'ales'];
        }

        $candidates = Supplier::query()
            ->whereHas('orders', fn ($q) => $q->where('site_id', $siteId)->whereIn('status', OrderStatus::open()))
            ->get();

        if ($doc->supplierTaxId) {
            $digits = preg_replace('/\D/', '', $doc->supplierTaxId);
            $byTax = $candidates->first(fn (Supplier $s) => $s->cui && preg_replace('/\D/', '', $s->cui) === $digits);
            if ($byTax) {
                return [$byTax, 'cui'];
            }
        }

        if ($doc->supplierName) {
            $name = $this->companyName($doc->supplierName);
            $best = $candidates
                ->map(fn (Supplier $s) => [$s, ProductMatcher::similarity($name, $this->companyName($s->name))])
                ->sortByDesc(fn ($pair) => $pair[1])
                ->first();

            if ($best && $best[1] >= 0.6) {
                return [$best[0], 'ocr'];
            }
        }

        if ($candidates->count() === 1 && ! $doc->supplierTaxId && ! $doc->supplierName) {
            return [$candidates->first(), 'unic'];
        }

        // furnizor fără comenzi deschise pe șantier (marfă fără comandă): căutăm în toți furnizorii activi
        $all = Supplier::query()->where('is_active', true)->get();

        if ($doc->supplierTaxId) {
            $digits = preg_replace('/\D/', '', $doc->supplierTaxId);
            $byTax = $all->first(fn (Supplier $s) => $s->cui && preg_replace('/\D/', '', $s->cui) === $digits);
            if ($byTax) {
                return [$byTax, 'cui'];
            }
        }

        if ($doc->supplierName) {
            $name = $this->companyName($doc->supplierName);
            $best = $all
                ->map(fn (Supplier $s) => [$s, ProductMatcher::similarity($name, $this->companyName($s->name))])
                ->sortByDesc(fn ($pair) => $pair[1])
                ->first();

            if ($best && $best[1] >= 0.6) {
                return [$best[0], 'ocr'];
            }
        }

        if ($candidates->count() === 1) {
            return [$candidates->first(), 'unic'];
        }

        return [null, null];
    }

    private function companyName(string $name): string
    {
        $n = ProductMatcher::normalize($name);

        return trim(preg_replace('/\b(s ?r ?l|s ?a|srl|sa|romania|ro|com|impex|grup)\b/', ' ', $n) ?? $n);
    }

    /** @return Collection<int, OrderLine> */
    public function openLines(int $siteId, int $supplierId): Collection
    {
        return OrderLine::query()
            ->withDelivered()
            ->with(['product:id,code,name', 'order:id,number'])
            ->whereHas('order', fn ($q) => $q->where('site_id', $siteId)->where('supplier_id', $supplierId)->whereIn('status', OrderStatus::open()))
            ->orderBy('order_id')
            ->orderBy('position')
            ->get()
            ->filter(fn (OrderLine $l) => $l->remainingQuantity() > 0)
            ->values();
    }
}
