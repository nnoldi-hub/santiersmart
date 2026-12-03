<?php

namespace App\Shared\Audit;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Înregistrează în audit_logs fiecare creare / modificare / ștergere a modelului.
 * Câmpurile din $auditExclude (sau parolele / tokenurile) nu sunt salvate.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (self $model) => static::writeAudit($model, 'created', [], $model->getAttributes()));

        static::updated(function (self $model): void {
            $changes = $model->getChanges();
            unset($changes['updated_at']);

            if ($changes === []) {
                return;
            }

            $old = array_intersect_key($model->getRawOriginal(), $changes);
            static::writeAudit($model, 'updated', $old, $changes);
        });

        static::deleted(fn (self $model) => static::writeAudit($model, 'deleted', $model->getRawOriginal(), []));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn (self $model) => static::writeAudit($model, 'restored', [], []));
        }
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    /**
     * @return array<int, string>
     */
    protected function auditExcluded(): array
    {
        return array_merge(
            ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'created_at', 'updated_at'],
            property_exists($this, 'auditExclude') ? $this->auditExclude : []
        );
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    protected static function writeAudit(self $model, string $event, array $old, array $new): void
    {
        $excluded = array_flip($model->auditExcluded());
        $old = array_diff_key($old, $excluded);
        $new = array_diff_key($new, $excluded);

        if ($event === 'updated' && $new === []) {
            return;
        }

        $tenantId = $model->getAttribute('tenant_id')
            ?? ($model->getTable() === 'tenants' ? $model->getKey() : null);

        if (! $tenantId) {
            return; // nimic de atașat (ex. operații de platformă)
        }

        AuditLog::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'user_id' => Auth::id(),
            'event' => $event,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'ip_address' => app()->runningInConsole() ? null : Request::ip(),
        ]);
    }
}
