<?php

namespace Tests\Feature;

use App\Modules\Tenancy\Enums\Permission;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_admin_has_every_permission(): void
    {
        foreach (Permission::cases() as $permission) {
            $this->assertTrue(Role::Admin->allows($permission), $permission->value);
        }
    }

    public function test_only_admin_manages_users_and_company(): void
    {
        foreach (Role::cases() as $role) {
            $expected = $role === Role::Admin;
            $this->assertSame($expected, $role->allows(Permission::ManageUsers), $role->value);
            $this->assertSame($expected, $role->allows(Permission::ManageCompany), $role->value);
        }
    }

    public function test_site_manager_only_receives_deliveries(): void
    {
        $this->assertSame([Permission::ReceiveDeliveries], Role::SiteManager->permissions());
    }

    public function test_gates_follow_roles_and_active_flag(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $viewer = $this->createTenantUser(Role::Viewer);

        $this->assertTrue(Gate::forUser($admin)->allows('manage-users'));
        $this->assertFalse(Gate::forUser($viewer)->allows('manage-users'));
        $this->assertTrue(Gate::forUser($viewer)->allows('view-reports'));

        $admin->is_active = false;
        $this->assertFalse(Gate::forUser($admin)->allows('manage-users'));
    }

    public function test_company_settings_and_audit_are_admin_only(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $buyer = $this->createTenantUser(Role::Procurement);

        $this->actingAs($admin)->get(route('company.settings'))->assertOk();
        $this->actingAs($admin)->get(route('audit.index'))->assertOk();
        $this->actingAs($admin)->get(route('ui'))->assertOk();

        $this->actingAs($buyer)->get(route('company.settings'))->assertForbidden();
        $this->actingAs($buyer)->get(route('audit.index'))->assertForbidden();
    }

    public function test_every_role_can_open_dashboard_and_profile(): void
    {
        foreach (Role::cases() as $role) {
            $user = $this->createTenantUser($role);
            $this->actingAs($user)->get(route('dashboard'))->assertOk();
            $this->actingAs($user)->get(route('profile'))->assertOk();
        }
    }
}
