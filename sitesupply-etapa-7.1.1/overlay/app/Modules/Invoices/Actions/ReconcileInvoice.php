<?php

namespace App\Modules\Invoices\Actions;

use App\Modules\Invoices\Enums\InvoiceStatus;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\InvoiceLine;
use App\Modules\Orders\Models\OrderLine;
use Illuminate\Support\Collection;

/**
 * Verificarea fiecărei linii de factură: facturat ↔ recepționat (din avize) ↔ comandat.
 *
 * Semnalează: linie fără corespondent pe comenzi · facturat peste recepționat · facturat peste comandat ·
 * preț diferit de cel din comandă (peste 2%).
 */
class ReconcileInvoice
{
    public const QTY_TOLERANCE = 0.001;

    public const PRICE_TOLERANCE = 0.02;

    public function handle(Invoice $invoice): Invoice
    {
        $lines = $invoice->lines()->get();
        $orderLineIds = $lines->pluck('order_line_id')->filter()->unique()->values();

        $orderLines = OrderLine::query()->withDelivered()->whereIn('id', $orderLineIds)->get()->keyBy('id');
        $invoiced = self::invoicedTotals($orderLineIds);

        $issuesCount = 0;

        foreach ($lines as $line) {
            $issues = [];
            /** @var OrderLine|null $orderLine */
            $orderLine = $line->order_line_id ? $orderLines->get($line->order_line_id) : null;

            if (! $orderLine) {
                $issues[] = InvoiceLine::ISSUE_UNMATCHED;
            } elseif (! $invoice->isCreditNote()) {
                $totalInvoiced = (float) ($invoiced[$orderLine->id] ?? 0);

                if ($totalInvoiced > $orderLine->deliveredQuantity() + self::QTY_TOLERANCE) {
                    $issues[] = InvoiceLine::ISSUE_OVER_RECEIVED;
                }
                if ($totalInvoiced > (float) $orderLine->quantity + self::QTY_TOLERANCE) {
                    $issues[] = InvoiceLine::ISSUE_OVER_ORDERED;
                }

                // comanda fără preț: îl luăm de pe factură (rapoartele de valoare devin corecte)
                if (($orderLine->unit_price === null || (float) $orderLine->unit_price <= 0) && $line->unit_price !== null && (float) $line->unit_price > 0) {
                    $fill = (float) $line->unit_price;
                    if ($line->matched_quantity !== null && (float) $line->matched_quantity > 0
                        && abs((float) $line->matched_quantity - (float) $line->quantity) > self::QTY_TOLERANCE) {
                        $fill = (float) $line->net_amount / (float) $line->matched_quantity;
                    }
                    $orderLine->forceFill(['unit_price' => round($fill, 4)])->save();
                } elseif ($orderLine->unit_price !== null && (float) $orderLine->unit_price > 0 && $line->unit_price !== null) {
                    // prețul de pe factură raportat la UM comenzii (dacă s-a făcut conversie)
                    $price = (float) $line->unit_price;
                    if ($line->matched_quantity !== null && (float) $line->matched_quantity > 0
                        && abs((float) $line->matched_quantity - (float) $line->quantity) > self::QTY_TOLERANCE) {
                        $price = (float) $line->net_amount / (float) $line->matched_quantity;
                    }

                    if (abs($price - (float) $orderLine->unit_price) / (float) $orderLine->unit_price > self::PRICE_TOLERANCE) {
                        $issues[] = InvoiceLine::ISSUE_PRICE;
                    }
                }
            }

            $line->update(['issues' => $issues ?: null]);
            $issuesCount += count($issues);
        }

        $invoice->update([
            'issues_count' => $issuesCount,
            'status' => $issuesCount > 0 ? InvoiceStatus::Differences : InvoiceStatus::Reconciled,
        ]);

        return $invoice;
    }

    /**
     * Cât s-a facturat în total pe fiecare linie de comandă (toate facturile; notele de credit se scad).
     *
     * @param  iterable<int>  $orderLineIds
     * @return Collection<int, float>
     */
    public static function invoicedTotals(iterable $orderLineIds): Collection
    {
        return InvoiceLine::query()
            ->whereIn('order_line_id', collect($orderLineIds)->all())
            ->with('invoice:id,type')
            ->get()
            ->groupBy('order_line_id')
            ->map(fn (Collection $group) => round($group->sum(
                fn (InvoiceLine $l) => ($l->invoice?->type === 'storno' ? -1 : 1) * (float) ($l->matched_quantity ?? $l->quantity)
            ), 3));
    }
}
