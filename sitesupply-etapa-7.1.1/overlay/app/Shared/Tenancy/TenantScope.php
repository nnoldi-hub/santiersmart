<?php

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filtrează automat toate interogările după firma curentă.
 *
 * Mod strict (implicit pentru datele de business): dacă nu există o firmă curentă,
 * interogarea nu întoarce nimic. Astfel, o greșeală de context nu poate scăpa date.
 */
class TenantScope implements Scope
{
    public function __construct(private readonly bool $strict = true) {}

    public function apply(Builder $builder, Model $model): void
    {
        $current = app(CurrentTenant::class);

        if ($current->check()) {
            $builder->where($model->qualifyColumn('tenant_id'), $current->id());

            return;
        }

        if ($this->strict) {
            $builder->whereRaw('1 = 0');
        }
    }
}
