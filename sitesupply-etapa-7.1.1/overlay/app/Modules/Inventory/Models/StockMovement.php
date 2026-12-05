<?php

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use Auditable;
    use BelongsToTenant;

    public const CONSUM = 'consum';

    public const TRANSFER_OUT = 'transfer_out';

    public const TRANSFER_IN = 'transfer_in';

    public const RETUR = 'retur';

    public const INVENTAR = 'inventar';

    public const TYPES = [
        self::CONSUM => ['label' => 'Bon de consum', 'prefix' => 'BC', 'color' => 'brand'],
        self::TRANSFER_OUT => ['label' => 'Mutare (ieșire)', 'prefix' => 'TR', 'color' => 'blue'],
        self::TRANSFER_IN => ['label' => 'Mutare (intrare)', 'prefix' => 'TR', 'color' => 'blue'],
        self::RETUR => ['label' => 'Retur la furnizor', 'prefix' => 'RT', 'color' => 'amber'],
        self::INVENTAR => ['label' => 'Ajustare inventar', 'prefix' => 'INV', 'color' => 'gray'],
    ];

    /** Lucrări (simplu, fără detalii) pentru bonurile de consum. */
    public const WORK_CATEGORIES = [
        'Structură / fundație', 'Zidărie', 'Acoperiș', 'Electrică', 'Sanitare', 'Canalizare',
        'Termice / încălzire', 'Izolații / fațadă', 'Finisaje', 'Amenajări exterioare', 'Altele',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'moved_on' => 'date',
            'unit' => Unit::class,
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class)->withTrashed();
    }

    public function otherSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'other_site_id')->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type]['label'] ?? $this->type;
    }
}
