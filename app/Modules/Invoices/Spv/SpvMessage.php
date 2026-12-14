<?php

namespace App\Modules\Invoices\Spv;

use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SpvMessage extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'anaf_id', 'kind', 'cif_emitent', 'anaf_created_at', 'status', 'attempts', 'note', 'invoice_id'];

    protected function casts(): array
    {
        return ['anaf_created_at' => 'datetime'];
    }
}
