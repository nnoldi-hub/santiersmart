<?php

namespace App\Shared\Tenancy;

use App\Modules\Tenancy\Models\Tenant;

/**
 * Ține minte firma (tenantul) pentru request-ul / jobul curent.
 * Înregistrat ca "scoped" în container: se resetează la fiecare request.
 */
class CurrentTenant
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->getKey();
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    /**
     * Rulează un callback în contextul unei firme (util în joburi, comenzi, seedere).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback();
        } finally {
            $this->tenant = $previous;
        }
    }
}
