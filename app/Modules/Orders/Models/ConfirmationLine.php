<?php

namespace App\Modules\Orders\Models;

use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfirmationLine extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'original_quantity' => 'decimal:3',
            'delivery_date' => 'date',
        ];
    }

    public function confirmation(): BelongsTo
    {
        return $this->belongsTo(Confirmation::class);
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class);
    }
}
