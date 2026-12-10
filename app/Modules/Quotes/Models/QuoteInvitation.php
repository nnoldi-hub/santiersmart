<?php

namespace App\Modules\Quotes\Models;

use App\Modules\Orders\Models\Order;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Invitația unui furnizor: link unic (token), fără cont. */
class QuoteInvitation extends Model
{
    use BelongsToTenant;

    public const STATUSES = [
        'trimisa' => ['Trimisă', 'gray'],
        'vazuta' => ['Deschisă', 'blue'],
        'raspuns' => ['A răspuns', 'green'],
        'refuzat' => ['Nu ofertează', 'red'],
    ];

    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'emailed_at' => 'datetime', 'viewed_at' => 'datetime', 'responded_at' => 'datetime',
            'valid_until' => 'date', 'transport_cost' => 'decimal:2',
        ];
    }

    public static function newToken(): string
    {
        return Str::random(48);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(QuoteRequest::class, 'quote_request_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(QuoteResponse::class);
    }

    public function url(): string
    {
        return route('quotes.public', $this->token);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUSES[$this->status][1] ?? 'gray';
    }
}
