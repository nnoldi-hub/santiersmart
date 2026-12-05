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
}
