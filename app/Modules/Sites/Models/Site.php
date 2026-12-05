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

    protected static function booted(): void
    {
        // șantierul creat de cineva de la aprovizionare devine automat al lui
        static::created(function (Site $site) {
            $user = \Illuminate\Support\Facades\Auth::user();
            if ($user instanceof User && $user->role === \App\Modules\Tenancy\Enums\Role::Procurement) {
                $site->procurers()->syncWithoutDetaching([$user->id]);
            }
        });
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

    /** Responsabilii de aprovizionare ai șantierului (1–2 persoane). */
    public function procurers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'site_procurement')->withTimestamps();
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

        // ale lui + ale celor pe care îi înlocuiește acum (concediu, boală)
        $owners = Delegation::ownersFor($user);

        return $query->where(function (Builder $q) use ($user, $owners) {
            $q->where('manager_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('users.id', $user->id))
                ->orWhereIn('id', \Illuminate\Support\Facades\DB::table('site_procurement')->whereIn('user_id', $owners)->select('site_id'));
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', SiteStatus::Active);
    }
}
