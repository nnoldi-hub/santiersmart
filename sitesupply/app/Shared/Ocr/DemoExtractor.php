<?php

namespace App\Shared\Ocr;

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\OrderLine;

/**
 * Extractor demonstrativ, pentru testare fără cont Azure.
 * „Citește” din aviz liniile deschise ale șantierului (și furnizorului, dacă e ales),
 * cu jumătate din cantitatea rămasă și cu denumiri scrise ca pe un document de furnizor.
 */
class DemoExtractor implements DocumentExtractor
{
    public function name(): string
    {
        return 'Demo (fără OCR real)';
    }

    public function isEnabled(): bool
    {
        return true;
    }

    public function extract(string $path, array $context = []): ExtractedDocument
    {
        $lines = OrderLine::query()
            ->withDelivered()
            ->with(['product:id,code,name', 'order:id,supplier_id', 'order.supplier:id,name'])
            ->whereHas('order', fn ($q) => $q
                ->where('site_id', $context['site_id'] ?? 0)
                ->when($context['supplier_id'] ?? null, fn ($w, $s) => $w->where('supplier_id', $s))
                ->whereIn('status', OrderStatus::open()))
            ->get()
            ->filter(fn (OrderLine $l) => $l->remainingQuantity() > 0)
            ->take(6)
            ->values();

        $supplier = $lines->first()?->order?->supplier;
        if ($supplier) {
            $lines = $lines->filter(fn (OrderLine $l) => (int) $l->order->supplier_id === (int) $supplier->id)->values();
        }

        $items = $lines->map(fn (OrderLine $l, int $i) => [
            'code' => $l->product?->code,
            'description' => mb_strtoupper((string) $l->product?->name),
            'quantity' => max(1, round($l->remainingQuantity() / 2)),
            'unit' => mb_strtoupper($l->unit->value),
            'confidence' => $i === 1 ? 0.62 : 0.95,   // o linie „nesigură”, ca să se vadă evidențierea
        ])->all();

        return new ExtractedDocument(
            supplierName: $supplier ? mb_strtoupper($supplier->name).' SRL' : null,
            number: 'DEMO-'.random_int(10000, 99999),
            date: today()->toDateString(),
            items: $items,
            pages: 1,
            fieldConfidence: ['number' => 0.97, 'date' => 0.93, 'supplier' => 0.9],
            driver: 'demo',
        );
    }
}
