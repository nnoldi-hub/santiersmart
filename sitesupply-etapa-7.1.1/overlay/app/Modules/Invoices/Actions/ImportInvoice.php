<?php

namespace App\Modules\Invoices\Actions;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Invoices\Enums\InvoiceStatus;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Suppliers\Matching\ProductMatcher;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Salvează o factură din XML: găsește furnizorul (după CUI) și comanda (după referința de pe factură),
 * potrivește fiecare linie cu o linie de comandă, apoi verifică facturat ↔ recepționat ↔ comandat.
 */
class ImportInvoice
{
    public function __construct(
        private readonly ProductMatcher $matcher,
        private readonly ReconcileInvoice $reconcile,
    ) {}

    /**
     * @param  array<string, mixed>  $data  rezultatul UblInvoiceParser::parse()
     * @param  array{file_path?: ?string, file_name?: ?string, uploaded_by?: ?int}  $meta
     * @return array{0: Invoice, 1: bool}  factura și dacă exista deja (reîncărcată)
     */
    public function handle(array $data, array $meta = []): array
    {
        return DB::transaction(function () use ($data, $meta) {
            $supplier = $this->resolveSupplier($data);

            // aceeași factură încărcată de două ori → o actualizăm, nu o dublăm
            $invoice = Invoice::query()
                ->where('number', $data['number'])
                ->where(fn ($q) => $supplier ? $q->where('supplier_id', $supplier->id) : $q->where('supplier_cui', $data['supplier_cui']))
                ->first();
            $existed = $invoice !== null;
            $invoice ??= new Invoice;

            $order = $this->resolveOrder($supplier, $data['order_reference'] ?? null);

            $invoice->fill([
                'supplier_id' => $supplier?->id,
                'order_id' => $order?->id,
                'type' => $data['type'] ?? 'factura',
                'number' => $data['number'],
                'issue_date' => $data['issue_date'],
                'due_date' => $data['due_date'] ?? null,
                'currency' => $data['currency'] ?? 'RON',
                'supplier_name' => $data['supplier_name'] ?? null,
                'supplier_cui' => $data['supplier_cui'] ?? null,
                'order_reference' => $data['order_reference'] ?? null,
                'total_net' => $data['total_net'] ?? 0,
                'total_vat' => $data['total_vat'] ?? 0,
                'total' => $data['total'] ?? 0,
                'file_path' => $meta['file_path'] ?? $invoice->file_path,
                'file_name' => $meta['file_name'] ?? $invoice->file_name,
                'uploaded_by' => $meta['uploaded_by'] ?? $invoice->uploaded_by,
                'status' => InvoiceStatus::New,
            ]);
            $invoice->save();
            $invoice->lines()->delete();

            $candidates = $supplier ? $this->candidateLines($supplier) : collect();
            $productIds = $candidates->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

            foreach ($data['lines'] as $line) {
                $orderLine = null;
                $method = null;
                $matchedQty = null;

                if ($supplier && $productIds !== []) {
                    $match = $this->matcher->match($supplier, $line['supplier_code'] ?? null, $line['ean'] ?? null, $line['description'] ?? null, $productIds);

                    if ($match->isCertain()) {
                        $orderLine = $this->pickLine($candidates, (int) $match->productId, $order);
                        $method = $match->method;
                        $matchedQty = $this->convert($orderLine, $match->supplierProduct, (float) $line['quantity'], $line['unit_code'] ?? null);
                    }
                }

                $invoice->lines()->create([
                    'position' => $line['position'],
                    'supplier_code' => $line['supplier_code'] ?? null,
                    'ean' => $line['ean'] ?? null,
                    'description' => isset($line['description']) ? mb_substr($line['description'], 0, 250) : null,
                    'quantity' => $line['quantity'],
                    'unit_code' => $line['unit_code'] ?? null,
                    'unit_price' => $line['unit_price'] ?? null,
                    'net_amount' => $line['net_amount'] ?? 0,
                    'vat_percent' => $line['vat_percent'] ?? null,
                    'order_line_id' => $orderLine?->id,
                    'matched_quantity' => $orderLine ? $matchedQty : null,
                    'match_method' => $method,
                ]);
            }

            // fără referință pe factură: comanda principală = cea cu cele mai multe linii potrivite
            if (! $order) {
                $orderId = $invoice->lines()->whereNotNull('order_line_id')->pluck('order_line_id')
                    ->map(fn ($id) => $candidates->firstWhere('id', $id)?->order_id)
                    ->filter()->countBy()->sortDesc()->keys()->first();

                if ($orderId) {
                    $invoice->update(['order_id' => $orderId]);
                }
            }

            $this->reconcile->handle($invoice->fresh());

            return [$invoice->fresh(), $existed];
        });
    }

    /** Conversie din UM facturii în UM liniei de comandă (din catalogul furnizorului). */
    public function convert(?OrderLine $orderLine, $supplierProduct, float $quantity, ?string $unitCode): float
    {
        $unit = Unit::fromUnece($unitCode);

        if ($orderLine && $supplierProduct && (float) $supplierProduct->conversion_factor !== 1.0 && ($unit === null || $unit !== $orderLine->unit)) {
            return $supplierProduct->toProductQuantity($quantity);
        }

        return $quantity;
    }

    private function resolveSupplier(array $data): ?Supplier
    {
        $cui = preg_replace('/\D/', '', (string) ($data['supplier_cui'] ?? ''));

        if ($cui !== '') {
            $supplier = Supplier::query()->get(['id', 'cui', 'name'])
                ->first(fn (Supplier $s) => $s->cui && preg_replace('/\D/', '', $s->cui) === $cui);
            if ($supplier) {
                return $supplier;
            }
        }

        if (empty($data['supplier_name'])) {
            return null;
        }

        $normalized = ProductMatcher::normalize(preg_replace('/\b(s\.?r\.?l\.?|s\.?a\.?)\b/i', '', $data['supplier_name']) ?? '');
        $supplier = Supplier::query()->get(['id', 'name', 'cui'])
            ->first(fn (Supplier $s) => ProductMatcher::similarity($normalized, ProductMatcher::normalize(preg_replace('/\b(s\.?r\.?l\.?|s\.?a\.?)\b/i', '', $s->name) ?? '')) >= 0.85);

        if ($supplier) {
            if ($cui !== '' && ! $supplier->cui) {
                $supplier->update(['cui' => $data['supplier_cui']]);
            }

            return $supplier;
        }

        // furnizor întâlnit prima dată pe o factură → îl adăugăm
        return Supplier::create([
            'name' => mb_substr($data['supplier_name'], 0, 190),
            'cui' => $data['supplier_cui'] ?? null,
            'is_active' => true,
            'notes' => 'Adăugat automat din factura '.$data['number'],
        ]);
    }

    private function resolveOrder(?Supplier $supplier, ?string $reference): ?Order
    {
        if (! $reference || ! $supplier) {
            return null;
        }

        $reference = trim($reference);

        return Order::query()
            ->where('supplier_id', $supplier->id)
            ->where(fn ($q) => $q->where('number', $reference)->orWhere('supplier_reference', $reference))
            ->first();
    }

    /** Liniile din comenzile furnizorului (trimise, în livrare, livrate), cu cantitatea recepționată. */
    public function candidateLines(Supplier $supplier): Collection
    {
        return OrderLine::query()
            ->withDelivered()
            ->with(['order:id,number,supplier_id,site_id', 'order.site:id,name', 'product:id,code,name'])
            ->whereHas('order', fn ($q) => $q->where('supplier_id', $supplier->id)
                ->whereIn('status', [OrderStatus::Sent->value, OrderStatus::Partial->value, OrderStatus::Completed->value]))
            ->get();
    }

    /** Preferă linia din comanda de pe factură, apoi pe cea cu cea mai mare cantitate recepționată. */
    private function pickLine(Collection $lines, int $productId, ?Order $order): ?OrderLine
    {
        $matching = $lines->filter(fn (OrderLine $l) => (int) $l->product_id === $productId);

        if ($order && ($fromOrder = $matching->firstWhere('order_id', $order->id))) {
            return $fromOrder;
        }

        return $matching->sortByDesc(fn (OrderLine $l) => $l->deliveredQuantity())->first();
    }
}
