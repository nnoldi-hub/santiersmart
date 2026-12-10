<?php

namespace App\Modules\Inbox\Models;

use App\Modules\Orders\Models\Order;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un răspuns liber al furnizorului (la o comandă sau la o cerere de ofertă) și propunerea citită din el. */
class SupplierReply extends Model
{
    use BelongsToTenant;

    public const STATUSES = [
        'nou' => ['În citire', 'gray'],
        'propus' => ['De verificat', 'amber'],
        'aplicat' => ['Aplicat', 'green'],
        'respins' => ['Ignorat', 'gray'],
        'eroare' => ['Necitit', 'red'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['proposal' => 'array', 'applied_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(QuoteInvitation::class, 'quote_invitation_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'gray';
    }

    /** Textul fără citatul emailului nostru (liniile „>”, „On … wrote:”, „În … a scris:”, mesaj redirecționat). */
    public static function stripQuoted(string $text): string
    {
        $text = str_replace("\r\n", "\n", $text);
        $markers = [
            '/^\s*On .{5,200} wrote:\s*$/mi', '/^\s*În .{5,200} a scris:\s*$/mi', '/^\s*Pe .{5,200} a scris:\s*$/mi',
            '/^-{2,}\s*(Original Message|Mesaj original|Forwarded message|Mesaj redirecționat)/mi', '/^\s*(From|De la):\s.+$/mi',
        ];
        $cut = mb_strlen($text);
        foreach ($markers as $pattern) {
            if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE) && $m[0][1] > 0) {
                $cut = min($cut, mb_strlen(substr($text, 0, $m[0][1])));
            }
        }
        $text = mb_substr($text, 0, $cut);
        $lines = array_filter(explode("\n", $text), fn ($l) => ! str_starts_with(ltrim($l), '>'));

        return trim(mb_substr(implode("\n", $lines), 0, 6000));
    }
}
