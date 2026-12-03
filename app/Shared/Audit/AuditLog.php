<?php

namespace App\Shared\Audit;

use App\Models\User;
use App\Shared\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo()->withoutGlobalScopes();
    }

    public function eventLabel(): string
    {
        return match ($this->event) {
            'created' => 'Creat',
            'updated' => 'Modificat',
            'deleted' => 'Șters',
            'restored' => 'Restaurat',
            default => ucfirst($this->event),
        };
    }

    public function subjectLabel(): string
    {
        $type = class_basename($this->auditable_type);

        return match ($type) {
            'User' => 'Utilizator',
            'Tenant' => 'Firmă',
            default => $type,
        }.' #'.$this->auditable_id;
    }
}
