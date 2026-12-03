<?php

namespace App\Modules\Orders\Models;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Deliveries\Models\DeliveryLine;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O linie de comandă = unitatea de bază a aplicației.
 * Livrat și rest se calculează din recepții; nu se editează manual.
 */
class OrderLine extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:4',
            'unit' => Unit::class,
            'needed_by' => 'date',
            'confirmed_date' => 'date',
            'confirmed_quantity' => 'decimal:3',
            'confirmation_status' => ConfirmationStatus::class,
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function deliveryLines(): HasMany
    {
        return $this->hasMany(DeliveryLine::class);
    }

    public function confirmationLines(): HasMany
    {
        return $this->hasMany(ConfirmationLine::class);
    }

    /** Adaugă coloana delivered_qty (suma recepțiilor) – evită o interogare per linie. */
    public function scopeWithDelivered(Builder $query): Builder
    {
        return $query->withSum('deliveryLines as delivered_qty', 'quantity');
    }

    public function deliveredQuantity(): float
    {
        if (array_key_exists('delivered_qty', $this->attributes)) {
            return (float) $this->attributes['delivered_qty'];
        }

        return (float) $this->deliveryLines()->sum('quantity');
    }

    public function remainingQuantity(): float
    {
        return max(0.0, round((float) $this->quantity - $this->deliveredQuantity(), 3));
    }

    public function overDelivered(): float
    {
        return max(0.0, round($this->deliveredQuantity() - (float) $this->quantity, 3));
    }

    public function lineTotal(): ?float
    {
        return $this->unit_price !== null ? round((float) $this->quantity * (float) $this->unit_price, 2) : null;
    }

    public function remainingValue(): float
    {
        return $this->unit_price !== null ? round($this->remainingQuantity() * (float) $this->unit_price, 2) : 0.0;
    }

    /** Data necesară pe șantier a trecut și linia nu e livrată integral. */
    public function isOverdue(): bool
    {
        return $this->needed_by !== null
            && $this->needed_by->lt(today())
            && $this->remainingQuantity() > 0;
    }

    public function daysOverdue(): int
    {
        return $this->isOverdue() ? (int) $this->needed_by->diffInDays(today()) : 0;
    }

    /**
     * Risc: furnizorul a confirmat un termen DUPĂ data necesară pe șantier.
     * Se vede imediat la confirmare, cu zile înainte de întârzierea propriu-zisă.
     */
    public function hasDateRisk(): bool
    {
        return $this->confirmed_date !== null
            && $this->needed_by !== null
            && $this->confirmed_date->gt($this->needed_by)
            && $this->remainingQuantity() > 0;
    }

    public function riskDays(): int
    {
        return $this->hasDateRisk() ? (int) $this->needed_by->diffInDays($this->confirmed_date) : 0;
    }

    /** Termenul confirmat de furnizor a trecut și marfa nu a venit integral. */
    public function isSupplierLate(): bool
    {
        return $this->confirmed_date !== null
            && $this->confirmed_date->lt(today())
            && $this->remainingQuantity() > 0;
    }

    /** Furnizorul a confirmat mai puțin decât s-a comandat (sau deloc). */
    public function isShortConfirmed(): bool
    {
        return in_array($this->confirmation_status, [ConfirmationStatus::Partial, ConfirmationStatus::Rejected], true);
    }

    /** Data la care ne așteptăm să vină marfa: termenul confirmat, altfel data necesară. */
    public function expectedDate(): ?\Carbon\CarbonInterface
    {
        return $this->confirmed_date ?? $this->needed_by;
    }

    public function workPhase(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Modules\Reporting\Models\WorkPhase::class);
    }
}
