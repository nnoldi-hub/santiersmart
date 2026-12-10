<?php

namespace App\Modules\Quotes\Models;

use App\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** O cerere de ofertă: liniile din necesar, trimise mai multor furnizori. */
class QuoteRequest extends Model
{
    use BelongsToTenant;

    public const STATUSES = [
        'trimisa' => ['Așteaptă oferte', 'blue'],
        'acceptata' => ['Acceptată', 'green'],
        'inchisa' => ['Închisă', 'gray'],
        'anulata' => ['Anulată', 'red'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['respond_by' => 'date', 'sent_at' => 'datetime', 'accepted_at' => 'datetime', 'deadline_notified_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuoteRequestLine::class)->orderBy('position');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(QuoteInvitation::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'trimisa';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'gray';
    }

    /** Doar cererile șantierelor pe care utilizatorul le vede. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->can('view-all-sites')
            ? $query
            : $query->whereIn('site_id', Site::query()->visibleTo($user)->select('id'));
    }
}
