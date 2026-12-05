<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;

/**
 * Creează rapid date de aprovizionare în firma curentă (necesită o firmă setată în CurrentTenant).
 */
trait CreatesSupplyData
{
    protected function makeSite(array $attributes = []): Site
    {
        return Site::create(array_merge(['name' => 'Șantier '.fake()->unique()->word(), 'status' => 'activ'], $attributes));
    }

    protected function makeSupplier(array $attributes = []): Supplier
    {
        return Supplier::create(array_merge(['name' => 'Furnizor '.fake()->unique()->word(), 'is_active' => true], $attributes));
    }

    protected function makeProduct(string $code, string $name, string $unit = 'buc'): Product
    {
        return Product::create(['code' => $code, 'name' => $name, 'unit' => $unit, 'is_active' => true]);
    }

    /**
     * @param  array<int, array{0: Product, 1: float, 2?: ?float, 3?: ?string}>  $lines  [produs, cantitate, preț, necesar]
     */
    protected function makeOrder(Site $site, Supplier $supplier, array $lines, User $user, bool $send = true): Order
    {
        return app(SaveOrder::class)->handle(null, [
            'site_id' => $site->id,
            'supplier_id' => $supplier->id,
        ], array_map(fn ($l) => [
            'product_id' => $l[0]->id,
            'quantity' => $l[1],
            'unit' => $l[0]->unit->value,
            'unit_price' => $l[2] ?? null,
            'needed_by' => $l[3] ?? null,
        ], $lines), $user, $send);
    }
}
