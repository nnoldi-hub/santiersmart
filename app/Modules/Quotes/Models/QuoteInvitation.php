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
            'valid_until' => 'date', 'transport_cost' => 'decimal:2', 'reminded_at' => 'datetime',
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

    /** Linkul de WhatsApp cu mesajul gata scris (pe numărul furnizorului, dacă îl are; altfel alegi contactul). */
    public function whatsappUrl(string $company): string
    {
        $request = $this->request;
        $text = 'Bună ziua, '.$company.' vă roagă o ofertă pentru cererea '.$request->number
            .($request->site ? ' (șantier '.$request->site->name.')' : '')
            .($request->respond_by ? ', până pe '.$request->respond_by->format('d.m.Y') : '')
            .'. Completați prețurile aici, fără cont: '.$this->url();

        return 'https://wa.me/'.self::phoneForWhatsapp($this->supplier?->phone).'?text='.rawurlencode($text);
    }

    /** 0740 123 456 / +40 740… → 40740123456; număr necunoscut → gol (WhatsApp cere alegerea contactului). */
    public static function phoneForWhatsapp(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $digits = '4'.$digits;
        }

        return strlen($digits) >= 11 ? $digits : '';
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
