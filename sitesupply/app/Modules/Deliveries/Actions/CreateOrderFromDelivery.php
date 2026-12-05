<?php

namespace App\Modules\Deliveries\Actions;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Suppliers\Matching\ProductMatcher;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Str;

/**
 * Marfă venită fără comandă în aplicație (comandată la telefon, adăugată de furnizor …):
 * creează materialele lipsă și o comandă „din aviz”, trimisă, ca recepția să intre în situația
 * Comandat / Livrat ca orice altă livrare.
 */
class CreateOrderFromDelivery
{
    public function __construct(
        private readonly SaveOrder $saveOrder,
        private readonly ProductMatcher $matcher,
    ) {}

    /**
     * @param  array<int, array{product_id?: ?int, code: ?string, name: string, unit: string, quantity: float}>  $items
     * @return array<int, int>  [index item => order_line_id]
     */
    public function handle(int $siteId, Supplier $supplier, array $items, string $deliveryNumber, string $deliveryDate, User $user): array
    {
        $lines = [];
        $indexes = [];

        foreach ($items as $index => $item) {
            $product = $this->product($supplier, $item);
            $indexes[] = $index;
            $lines[] = [
                'product_id' => $product->id,
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
                'unit_price' => null,
                'needed_by' => null,
                'notes' => 'Fără comandă – avizul '.$deliveryNumber,
            ];
        }

        $order = $this->saveOrder->handle(null, [
            'site_id' => $siteId,
            'supplier_id' => $supplier->id,
            'order_date' => $deliveryDate,
            'source' => 'aviz',
            'notes' => 'Creată automat la recepția avizului '.$deliveryNumber.' (marfă fără comandă în aplicație).',
        ], $lines, $user, send: true);

        $lineIds = $order->lines()->orderBy('id')->pluck('id')->all();

        return array_combine($indexes, $lineIds) ?: [];
    }

    /**
     * @param  array{product_id?: ?int, code: ?string, name: string, unit: string, quantity: float}  $item
     */
    private function product(Supplier $supplier, array $item): Product
    {
        $code = $item['code'] ? trim($item['code']) : null;
        $name = trim($item['name']);

        // ales din căutare
        if (! empty($item['product_id']) && ($chosen = Product::query()->find($item['product_id']))) {
            if ($code || $name) {
                $this->matcher->learn($supplier, $chosen->id, $code, null, $name, Unit::tryFrom($item['unit']));
            }

            return $chosen;
        }

        $match = $this->matcher->match($supplier, $code, null, $name);
        $product = $match->isCertain() ? Product::find($match->productId) : null;

        $product ??= ($code ? Product::query()->where('code', $code)->first() : null)
            ?? Product::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? Product::create([
                'code' => $code,
                'name' => Str::limit($name, 250, ''),
                'unit' => $item['unit'],
                'is_active' => true,
            ]);

        $this->matcher->learn($supplier, $product->id, $code, null, $name, Unit::tryFrom($item['unit']));

        return $product;
    }
}
