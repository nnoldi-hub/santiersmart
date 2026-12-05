<?php

namespace App\Modules\Sites\Models;

use App\Models\User;
use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Enums\SiteStatus;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Site extends Model
{
    use Auditable;
    use BelongsToTenant;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => SiteStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /** Utilizatorii alocați șantierului (în special șefii de șantier). */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'site_user')->withTimestamps();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }

    /**
     * Șantierele pe care le poate vedea utilizatorul:
     * toate (dacă are permisiunea view-all-sites) sau doar cele unde e responsabil / alocat.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('view-all-sites')) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('manager_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('users.id', $user->id));
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', SiteStatus::Active);
    }
}
