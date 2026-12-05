<?php

namespace App\Modules\Invoices\Models;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Orders\Models\OrderLine;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    use BelongsToTenant;

    public const ISSUE_UNMATCHED = 'nepotrivit';

    public const ISSUE_OVER_RECEIVED = 'peste_receptionat';

    public const ISSUE_OVER_ORDERED = 'peste_comandat';

    public const ISSUE_PRICE = 'pret_diferit';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:4',
            'net_amount' => 'decimal:2',
            'vat_percent' => 'decimal:2',
            'matched_quantity' => 'decimal:3',
            'issues' => 'array',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class);
    }

    public function unitLabel(): string
    {
        return Unit::fromUnece($this->unit_code)?->label() ?? (string) $this->unit_code;
    }

    public static function issueLabel(string $code): string
    {
        return match ($code) {
            self::ISSUE_UNMATCHED => 'Nu corespunde unei linii de comandă',
            self::ISSUE_OVER_RECEIVED => 'Facturat mai mult decât s-a recepționat',
            self::ISSUE_OVER_ORDERED => 'Facturat mai mult decât s-a comandat',
            self::ISSUE_PRICE => 'Preț diferit față de comandă',
            default => $code,
        };
    }
}
