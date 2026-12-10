<?php

namespace App\Modules\Quotes\Models;

use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Prețul / termenul unui furnizor pe o linie a cererii. */
class QuoteResponse extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['available' => 'boolean', 'unit_price' => 'decimal:4'];
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(QuoteInvitation::class, 'quote_invitation_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(QuoteRequestLine::class, 'quote_request_line_id');
    }
}
