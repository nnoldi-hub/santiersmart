<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;

trait InteractsWithTenants
{
    /**
     * Autentifică utilizatorul ȘI setează firma curentă.
     * Necesar pentru Livewire::test(), care nu trece prin middleware-ul web.
     */
    protected function actingAsTenantUser(User $user): static
    {
        $this->actingAs($user);
        app(CurrentTenant::class)->set($user->tenant);

        return $this;
    }

    protected function createTenantUser(Role $role = Role::Admin, ?Tenant $tenant = null, array $attributes = []): User
    {
        $tenant ??= Tenant::factory()->create();

        return User::factory()->forTenant($tenant)->role($role)->create($attributes);
    }
}
