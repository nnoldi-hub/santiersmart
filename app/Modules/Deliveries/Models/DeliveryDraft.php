<?php

namespace App\Modules\Deliveries\Models;

use App\Models\User;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryDraft extends Model
{
    use BelongsToTenant;

    public const QUEUED = 'in_coada';

    public const PROCESSING = 'procesare';

    public const READY = 'gata';

    public const FAILED = 'eroare';

    public const CONFIRMED = 'confirmat';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'extracted' => 'array',
            'proposal' => 'array',
            'processed_at' => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function deliveryNote(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
    }

    public function isPending(): bool
    {
        return in_array($this->status, [self::QUEUED, self::PROCESSING], true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::QUEUED => 'În așteptare',
            self::PROCESSING => 'Se citește',
            self::READY => 'De verificat',
            self::FAILED => 'Eroare la citire',
            self::CONFIRMED => 'Recepționat',
            default => $this->status,
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::READY => 'amber',
            self::FAILED => 'red',
            self::CONFIRMED => 'green',
            default => 'blue',
        };
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('view-all-sites')) {
            return $query;
        }

        return $query->whereIn('site_id', Site::query()->visibleTo($user)->select('id'));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', self::CONFIRMED);
    }
}
