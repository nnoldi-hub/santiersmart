<?php

namespace App\Modules\Orders\Models;

use App\Models\User;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use Auditable;
    use BelongsToTenant;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'order_date' => 'date',
            'sent_at' => 'datetime',
            'emailed_at' => 'datetime',
            'confirmation_reminded_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class)->withTrashed();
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
        return $this->hasMany(OrderLine::class)->orderBy('position')->orderBy('id');
    }

    /** Comenzile de pe șantierele vizibile utilizatorului. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('view-all-sites')) {
            return $query;
        }

        return $query->whereIn('site_id', Site::query()->visibleTo($user)->select('id'));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', OrderStatus::open());
    }

    /**
     * Recalculează statusul din liniile comenzii:
     * nimic livrat → Trimisă · ceva livrat → Parțial · tot livrat → Integral.
     * Ciornele și comenzile anulate nu se schimbă automat.
     */
    public function recalculateStatus(): void
    {
        if (in_array($this->status, [OrderStatus::Draft, OrderStatus::Cancelled], true)) {
            return;
        }

        $lines = $this->lines()->withDelivered()->get();

        $allDelivered = $lines->isNotEmpty() && $lines->every(fn (OrderLine $l) => $l->remainingQuantity() <= 0);
        $anyDelivered = $lines->contains(fn (OrderLine $l) => $l->deliveredQuantity() > 0);

        $status = match (true) {
            $allDelivered => OrderStatus::Completed,
            $anyDelivered => OrderStatus::Partial,
            default => OrderStatus::Sent,
        };

        if ($status !== $this->status) {
            $this->status = $status;
            $this->completed_at = $status === OrderStatus::Completed ? now() : null;
            $this->save();
        }
    }

    /**
     * Progres pe linii: câte linii sunt livrate integral din total.
     * Necesită liniile încărcate cu withDelivered().
     *
     * @return array{done: int, total: int, percent: int}
     */
    public function lineProgress(): array
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->withDelivered()->get();
        $total = $lines->count();
        $done = $lines->filter(fn (OrderLine $l) => $l->remainingQuantity() <= 0)->count();

        return ['done' => $done, 'total' => $total, 'percent' => $total ? (int) round($done / $total * 100) : 0];
    }

    public function workPhase(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Modules\Reporting\Models\WorkPhase::class);
    }
}
