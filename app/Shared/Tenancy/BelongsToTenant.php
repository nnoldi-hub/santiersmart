<?php

namespace App\Shared\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Adaugă pe orice model de business:
 *  - filtrarea automată după firma curentă (TenantScope)
 *  - completarea automată a tenant_id la creare
 *  - relația tenant()
 *
 * Pentru a ocoli filtrul (doar în cod de platformă / consolă):
 *   Model::withoutGlobalScope(TenantScope::class)
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope(static::tenantScopeIsStrict()));

        static::creating(function ($model): void {
            if (empty($model->tenant_id)) {
                $current = app(CurrentTenant::class);

                if ($current->check()) {
                    $model->tenant_id = $current->id();
                }
            }

            if (empty($model->tenant_id)) {
                throw new \LogicException(sprintf(
                    'Nu se poate crea %s fără tenant_id și fără o firmă curentă.',
                    static::class
                ));
            }
        });
    }

    /**
     * Strict = fără firmă curentă nu se vede nimic.
     * Modelul User suprascrie (false), pentru ca autentificarea să funcționeze.
     */
    protected static function tenantScopeIsStrict(): bool
    {
        return true;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
