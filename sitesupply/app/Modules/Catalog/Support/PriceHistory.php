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

    public static function format(?float $price): string
    {
        return $price === null ? '' : rtrim(rtrim(number_format($price, 4, '.', ''), '0'), '.');
    }
}
