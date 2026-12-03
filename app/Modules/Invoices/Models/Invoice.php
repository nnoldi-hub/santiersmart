<?php

namespace App\Modules\Invoices\Models;

use App\Models\User;
use App\Modules\Invoices\Enums\InvoiceStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected array $auditExclude = ['issues_count', 'status'];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'issue_date' => 'date',
            'due_date' => 'date',
            'total_net' => 'decimal:2',
            'total_vat' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
    }

    public function isCreditNote(): bool
    {
        return $this->type === 'storno';
    }
}
