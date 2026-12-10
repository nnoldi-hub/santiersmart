<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

/** Ultimul preț plătit pentru un material (la furnizorul ales, apoi la oricare), altfel prețul de referință. */
class PriceHistory
{
    public function lastPrice(int $productId, ?int $supplierId = null): ?float
    {
        $tenantId = app(\App\Shared\Tenancy\CurrentTenant::class)->id();

        $query = fn () => DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->where('orders.tenant_id', $tenantId)
            ->where('order_lines.product_id', $productId)
            ->whereNull('orders.deleted_at')
            ->whereNotNull('order_lines.unit_price')
            ->where('order_lines.unit_price', '>', 0)
            ->orderByDesc('orders.order_date')->orderByDesc('order_lines.id');

        if ($supplierId) {
            $price = $query()->where('orders.supplier_id', $supplierId)->value('order_lines.unit_price');
            if ($price !== null) {
                return (float) $price;
            }
        }

        $price = $query()->value('order_lines.unit_price');
        if ($price !== null) {
            return (float) $price;
        }

        $reference = Product::query()->whereKey($productId)->value('reference_price');

        return $reference !== null ? (float) $reference : null;
    }

    /**
     * Istoricul prețurilor unui material: ce s-a plătit pe comenzi și ce s-a oferit la cererile de ofertă, cele mai noi primele.
     *
     * @return \Illuminate\Support\Collection<int, array{date: string, supplier: ?string, price: float, unit: string, kind: string, ref: string, url: ?string}>
     */
    public function history(int $productId, int $limit = 30): \Illuminate\Support\Collection
    {
        $tenantId = app(\App\Shared\Tenancy\CurrentTenant::class)->id();

        $orders = DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'orders.supplier_id')
            ->where('orders.tenant_id', $tenantId)->whereNull('orders.deleted_at')
            ->where('order_lines.product_id', $productId)
            ->whereNotIn('orders.status', ['ciorna', 'anulata'])
            ->where('order_lines.unit_price', '>', 0)
            ->orderByDesc('orders.order_date')->limit($limit)
            ->get(['orders.id', 'orders.number', 'orders.order_date as date', 'suppliers.name as supplier', 'order_lines.unit_price as price', 'order_lines.unit'])
            ->map(fn ($r) => ['date' => (string) substr((string) $r->date, 0, 10), 'supplier' => $r->supplier, 'price' => (float) $r->price,
                'unit' => (string) $r->unit, 'kind' => 'comandă', 'ref' => $r->number, 'url' => route('orders.show', $r->id)]);

        $offers = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('quote_responses')) {
            $offers = DB::table('quote_responses')
                ->join('quote_request_lines', 'quote_request_lines.id', '=', 'quote_responses.quote_request_line_id')
                ->join('quote_invitations', 'quote_invitations.id', '=', 'quote_responses.quote_invitation_id')
                ->join('quote_requests', 'quote_requests.id', '=', 'quote_request_lines.quote_request_id')
                ->leftJoin('suppliers', 'suppliers.id', '=', 'quote_invitations.supplier_id')
                ->where('quote_requests.tenant_id', $tenantId)
                ->where('quote_request_lines.product_id', $productId)
                ->where('quote_responses.available', true)->where('quote_responses.unit_price', '>', 0)
                ->orderByDesc('quote_invitations.responded_at')->limit($limit)
                ->get(['quote_requests.id', 'quote_requests.number', 'quote_invitations.responded_at as date', 'suppliers.name as supplier', 'quote_responses.unit_price as price', 'quote_request_lines.unit'])
                ->map(fn ($r) => ['date' => (string) substr((string) $r->date, 0, 10), 'supplier' => $r->supplier, 'price' => (float) $r->price,
                    'unit' => (string) $r->unit, 'kind' => 'ofertă', 'ref' => $r->number,
                    'url' => \App\Shared\Support\Features::enabled('oferte') ? route('quotes.show', $r->id) : null]);
        }

        return $orders->concat($offers)->sortByDesc('date')->values()->take($limit);
    }

    /** Ultimul preț plătit (comenzi), cu furnizorul și data – pentru comparații. */
    public function lastPaid(int $productId): ?array
    {
        return $this->history($productId, 30)->firstWhere('kind', 'comandă');
    }

    public static function format(?float $price): string
    {
        return $price === null ? '' : rtrim(rtrim(number_format($price, 4, '.', ''), '0'), '.');
    }
}
