<?php

namespace App\Modules\Sites\Models;

use App\Models\User;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Înlocuire temporară: „delegate” lucrează pe șantierele lui „owner” între starts_on și ends_on. */
class Delegation extends Model
{
    use BelongsToTenant;

    protected $table = 'procurement_delegations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'stopped_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('stopped_at')
            ->whereDate('starts_on', '<=', today())
            ->whereDate('ends_on', '>=', today());
    }

    public function scopeCurrentOrUpcoming(Builder $query): Builder
    {
        return $query->whereNull('stopped_at')->whereDate('ends_on', '>=', today());
    }

    public function isActive(): bool
    {
        return $this->stopped_at === null && $this->starts_on->lte(today()) && $this->ends_on->gte(today());
    }

    /** Ale cui șantiere le vede utilizatorul: ale lui + ale celor pe care îi înlocuiește acum. */
    public static function ownersFor(User $user): array
    {
        return array_values(array_unique(array_merge(
            [$user->id],
            static::query()->active()->where('delegate_id', $user->id)->pluck('owner_id')->map(fn ($id) => (int) $id)->all(),
        )));
    }

    /**
     * Cine trebuie anunțat pentru un șantier: responsabilii lui și înlocuitorii lor activi.
     * Fără responsabil → administratorii.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function recipientsForSite(?int $siteId): \Illuminate\Support\Collection
    {
        $owners = $siteId ? \Illuminate\Support\Facades\DB::table('site_procurement')->where('site_id', $siteId)->pluck('user_id')->all() : [];
        $ids = array_merge($owners, $owners ? static::query()->active()->whereIn('owner_id', $owners)->pluck('delegate_id')->all() : []);

        $users = User::query()->where('is_active', true)->whereIn('id', $ids)->get();

        return $users->isNotEmpty() ? $users : User::query()->where('is_active', true)->where('role', \App\Modules\Tenancy\Enums\Role::Admin->value)->get();
    }
}
