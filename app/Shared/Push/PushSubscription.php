<?php

namespace App\Shared\Push;

use App\Models\User;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un telefon / browser abonat la notificări push. */
class PushSubscription extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'user_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'content_encoding', 'device'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
