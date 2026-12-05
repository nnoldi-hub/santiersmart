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

    /**
     * Facturile pe care le vede utilizatorul: toate (admin, contabilitate) sau cele legate de comenzile
     * șantierelor lui. Facturile nerecunoscute (fără comandă) le văd toți – le preia cine știe că a comandat.
     */
    public function scopeVisibleTo(\Illuminate\Database\Eloquent\Builder $query, \App\Models\User $user): \Illuminate\Database\Eloquent\Builder
    {
        if ($user->can('view-all-sites')) {
            return $query;
        }

        $orders = \App\Modules\Orders\Models\Order::query()->visibleTo($user)->select('id');

        return $query->where(fn ($q) => $q->whereNull('order_id')->orWhereIn('order_id', $orders));
    }

    public function isCreditNote(): bool
    {
        return $this->type === 'storno';
    }
}
