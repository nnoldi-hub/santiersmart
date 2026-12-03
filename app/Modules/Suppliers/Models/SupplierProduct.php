<?php

namespace App\Modules\Suppliers\Models;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Echivalența dintre un produs din catalogul intern și felul în care îl numește un furnizor.
 * conversion_factor: câte unități ale produsului intern înseamnă 1 unitate a furnizorului
 * (ex. furnizorul vinde la palet, noi urmărim saci: 1 palet = 40 saci → factor 40).
 */
class SupplierProduct extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'supplier_unit' => Unit::class,
            'conversion_factor' => 'decimal:4',
            'last_price' => 'decimal:4',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** Transformă o cantitate din UM furnizorului în UM produsului intern. */
    public function toProductQuantity(float $quantity): float
    {
        return round($quantity * (float) ($this->conversion_factor ?: 1), 3);
    }
}
