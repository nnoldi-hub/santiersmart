<?php

namespace App\Modules\Invoices\Spv;

use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SpvConnection extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'cui', 'access_token', 'refresh_token', 'access_expires_at', 'refresh_expires_at',
        'connected_by', 'connected_at', 'last_sync_at', 'last_status', 'last_message', 'expiry_notice_at'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_expires_at' => 'datetime',
            'refresh_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'last_sync_at' => 'datetime',
            'expiry_notice_at' => 'datetime',
        ];
    }

    public function daysLeft(): ?int
    {
        return $this->refresh_expires_at ? (int) max(0, today()->diffInDays($this->refresh_expires_at->copy()->startOfDay(), false)) : null;
    }
}
