<?php

namespace Tests\Feature;

use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Livewire\Auth\Login;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_login_page_renders(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Intră în cont');
    }

    public function test_user_can_log_in_with_valid_credentials(): void
    {
        $user = $this->createTenantUser(Role::Admin, attributes: ['email' => 'ana@firma.ro']);

        Livewire::test(Login::class)
            ->set('email', 'ana@firma.ro')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_email_is_case_insensitive(): void
    {
        $this->createTenantUser(attributes: ['email' => 'ana@firma.ro']);

        Livewire::test(Login::class)
            ->set('email', 'ANA@Firma.ro')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticated();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->createTenantUser(attributes: ['email' => 'ana@firma.ro']);

        Livewire::test(Login::class)
            ->set('email', 'ana@firma.ro')
            ->set('password', 'gresit')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = $this->createTenantUser(attributes: ['email' => 'ana@firma.ro']);
        $user->update(['is_active' => false]);

        Livewire::test(Login::class)
            ->set('email', 'ana@firma.ro')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_of_suspended_company_cannot_log_in(): void
    {
        $tenant = Tenant::factory()->inactive()->create();
        $this->createTenantUser(Role::Admin, $tenant, ['email' => 'ana@firma.ro']);

        Livewire::test(Login::class)
            ->set('email', 'ana@firma.ro')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    }

    public function test_logged_in_user_is_logged_out_when_deactivated(): void
    {
        $user = $this->createTenantUser();
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertOk();

        // aceeași instanță pe care o ține guard-ul de test
        $user->forceFill(['is_active' => false])->save();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_guests_are_redirected_from_protected_pages(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_user_can_log_out(): void
    {
        $this->actingAs($this->createTenantUser());

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
