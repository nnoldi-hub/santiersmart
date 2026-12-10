<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Platform\Platform;
use App\Shared\Platform\PlatformIndex;
use App\Shared\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** Administratorul aplicației: vede toate firmele, creează firme, intră ca administrator și iese înapoi. */
class PlatformTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = $this->createTenantUser(Role::Admin, null, ['email' => 'noldi@exemplu.test']);
        $this->actingAsTenantUser($this->me);
    }

    public function test_platform_does_not_exist_without_configured_admins(): void
    {
        config(['sitesupply.platform.admins' => '']);
        $this->get(route('platform.index'))->assertNotFound();
        $this->assertNotContains('platform.index', array_column(Navigation::secondary($this->me), 'route'));
    }

    public function test_other_company_admin_cannot_use_it(): void
    {
        config(['sitesupply.platform.admins' => 'noldi@exemplu.test']);
        $other = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($other);

        $this->get(route('platform.index'))->assertNotFound();
        $this->post(route('platform.enter', $this->me->tenant_id))->assertNotFound();
    }

    public function test_create_company_enter_as_its_admin_and_come_back(): void
    {
        config(['sitesupply.platform.admins' => ' Noldi@Exemplu.test , altcineva@x.ro']);
        $this->assertContains('platform.index', array_column(Navigation::secondary($this->me), 'route'));
        $this->get(route('platform.index'))->assertOk()->assertSee($this->me->tenant->name);

        Livewire::test(PlatformIndex::class)
            ->set('company', 'Firma Test')
            ->set('admin_name', 'Noldi Test')
            ->set('admin_email', 'noldi+test@exemplu.test')
            ->set('admin_password', 'parola1234')
            ->call('create')
            ->assertHasNoErrors();

        $tenant = Tenant::query()->where('name', 'Firma Test')->sole();
        $admin = User::query()->withoutGlobalScopes()->where('email', 'noldi+test@exemplu.test')->sole();
        $this->assertSame($tenant->id, $admin->tenant_id);
        $this->assertSame(Role::Admin, $admin->role);

        // același email a doua oară → eroare
        Livewire::test(PlatformIndex::class)
            ->set('company', 'Dublura')->set('admin_name', 'X')->set('admin_email', 'noldi+test@exemplu.test')->set('admin_password', 'parola1234')
            ->call('create')->assertHasErrors('admin_email');

        // intră în firma de test
        $this->post(route('platform.enter', $tenant->id))->assertRedirect(route('dashboard'));
        $this->assertSame($admin->id, auth()->id());
        $this->assertSame($this->me->id, session(Platform::SESSION_KEY));
        $this->get(route('dashboard'))->assertOk()->assertSee('Firma Test')->assertSee('Înapoi la platformă');

        // înapoi în contul propriu
        $this->post(route('platform.leave'))->assertRedirect(route('platform.index'));
        $this->assertSame($this->me->id, auth()->id());
        $this->assertNull(session(Platform::SESSION_KEY));
    }

    public function test_suspended_company_users_are_logged_out(): void
    {
        config(['sitesupply.platform.admins' => 'noldi@exemplu.test']);
        $other = $this->createTenantUser(Role::Admin);

        Livewire::test(PlatformIndex::class)->call('toggleActive', $other->tenant_id);
        $this->assertFalse($other->tenant->fresh()->is_active);

        $this->actingAs($other)->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
