<?php

namespace App\Modules\Orders\Models;

use App\Models\User;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * O confirmare primită de la furnizor pentru o comandă (cantități și termene pe linii).
 */
class Confirmation extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_on' => 'date'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ConfirmationLine::class);
    }
}
