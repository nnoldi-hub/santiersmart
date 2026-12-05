<?php

namespace App\Modules\Inbox\Models;

use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un fișier primit pe email (atașament) și ce s-a făcut cu el. */
class InboxItem extends Model
{
    use BelongsToTenant;

    public const KINDS = ['factura' => 'Factură XML', 'excel' => 'Excel (confirmare / comandă)', 'aviz' => 'Aviz (poză / PDF)', 'altul' => 'Alt fișier'];

    public const STATUSES = ['nou' => 'De rezolvat', 'procesat' => 'Preluat', 'ignorat' => 'Ignorat', 'eroare' => 'Eroare'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class)->withTrashed();
    }

    public static function kindFor(string $filename): string
    {
        return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'xml', 'zip' => 'factura',
            'xlsx', 'xls', 'csv' => 'excel',
            'jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'pdf' => 'aviz',
            default => 'altul',
        };
    }

    /**
     * Documentele pe care le vede utilizatorul: cele ale șantierelor / comenzilor lui
     * și cele nerecunoscute (fără șantier și fără comandă) – pe acestea le preia cine știe că a comandat.
     */
    public function scopeVisibleTo(\Illuminate\Database\Eloquent\Builder $query, \App\Models\User $user): \Illuminate\Database\Eloquent\Builder
    {
        if ($user->can('view-all-sites')) {
            return $query;
        }

        $sites = \App\Modules\Sites\Models\Site::query()->visibleTo($user)->select('id');
        $orders = \App\Modules\Orders\Models\Order::query()->visibleTo($user)->select('id');

        return $query->where(fn ($q) => $q
            ->where(fn ($n) => $n->whereNull('site_id')->whereNull('order_id'))
            ->orWhereIn('site_id', $sites)
            ->orWhereIn('order_id', $orders));
    }
}
