<?php

namespace Tests\Feature;

use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.8: „Primii pași” pe dashboard, Ajutor adaptat firmei, „Design system” ascuns pe produs. */
class OnboardingHelpTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_first_steps_are_checked_off_and_disappear_after_the_first_reception(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);

        $this->get(route('dashboard'))->assertOk()->assertSee('Primii pași')->assertSee('0 din 5 gata');

        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $this->get(route('dashboard'))->assertSee('2 din 5 gata');

        DeliveryNote::create(['site_id' => $site->id, 'supplier_id' => $supplier->id, 'number' => 'A1', 'delivery_date' => today()]);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Primii pași');
    }

    public function test_admin_can_hide_first_steps(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);

        Livewire::test(\App\Modules\Reporting\Livewire\Dashboard::class)->assertSee('Primii pași')
            ->call('hideOnboarding')->assertDontSee('Primii pași');
    }

    public function test_help_shows_only_what_the_company_can_use(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);

        config(['sitesupply.inbox.enabled' => false]);
        $this->get(route('help'))->assertOk()
            ->assertSee('Primele 15 minute')
            ->assertDontSee('Cum funcționează inboxul')
            ->assertDontSee('Programul de lansare')->assertDontSee('Abonament și perioada de probă');

        config(['sitesupply.inbox.enabled' => true, 'sitesupply.saas.launch' => true]);
        app(CurrentTenant::class)->get()->putSetting('billing.managed', true);
        $this->get(route('help'))->assertOk()->assertSee('Cum funcționează inboxul')->assertSee('Programul de lansare');
    }

    public function test_design_system_is_hidden_on_the_product_except_for_platform_admins(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);

        // instalarea prietenului (fără înscriere): neschimbat
        $this->get(route('ui'))->assertOk();
        $this->get(route('dashboard'))->assertSee('Design system');

        config(['sitesupply.saas.signup' => true]);
        $this->get(route('ui'))->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee('Design system');

        config(['sitesupply.platform.admins' => $admin->email]);
        $this->get(route('ui'))->assertOk();
    }
}
