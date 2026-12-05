<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Audit\AuditLog;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Cel mai important set de teste: o firmă nu poate vedea niciodată datele altei firme.
 * Fiecare model de business nou adaugă aici un test similar.
 */
class TenantIsolationTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminA = $this->createTenantUser(Role::Admin, Tenant::factory()->create(['name' => 'Firma A']), ['email' => 'a@a.ro']);
        $this->adminB = $this->createTenantUser(Role::Admin, Tenant::factory()->create(['name' => 'Firma B']), ['email' => 'b@b.ro']);
        User::factory()->forTenant($this->adminB->tenant)->create(['email' => 'coleg@b.ro']);
    }

    public function test_users_are_filtered_by_current_tenant(): void
    {
        app(CurrentTenant::class)->set($this->adminA->tenant);

        $this->assertSame(['a@a.ro'], User::pluck('email')->all());
        $this->assertNull(User::find($this->adminB->id));
    }

    public function test_audit_logs_are_filtered_by_current_tenant(): void
    {
        app(CurrentTenant::class)->set($this->adminA->tenant);

        $tenantIds = AuditLog::pluck('tenant_id')->unique()->values()->all();

        $this->assertSame([$this->adminA->tenant_id], $tenantIds);
    }

    public function test_strict_models_return_nothing_without_a_current_tenant(): void
    {
        app(CurrentTenant::class)->set(null);

        $this->assertSame(0, AuditLog::count());
        $this->assertGreaterThan(0, AuditLog::withoutGlobalScopes()->count());
    }

    public function test_creating_a_tenant_model_without_tenant_fails(): void
    {
        app(CurrentTenant::class)->set(null);

        $this->expectException(\LogicException::class);

        AuditLog::create(['event' => 'created', 'auditable_type' => 'x', 'auditable_id' => 1]);
    }

    public function test_tenant_id_is_filled_automatically(): void
    {
        app(CurrentTenant::class)->set($this->adminA->tenant);

        $log = AuditLog::create(['event' => 'created', 'auditable_type' => 'x', 'auditable_id' => 1]);

        $this->assertSame($this->adminA->tenant_id, $log->tenant_id);
    }

    public function test_users_page_shows_only_own_company(): void
    {
        $this->actingAs($this->adminA)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('a@a.ro')
            ->assertDontSee('b@b.ro')
            ->assertDontSee('coleg@b.ro');
    }

    public function test_audit_page_shows_only_own_company(): void
    {
        $this->actingAs($this->adminB)
            ->get(route('audit.index'))
            ->assertOk()
            ->assertDontSee('Firma A');
    }
}
