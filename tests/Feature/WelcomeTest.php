<?php

namespace Tests\Feature;

use App\Modules\Billing\Livewire\Welcome;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.20: primul ecran după înscriere – șantierul și o comandă de test, nu un panou gol. */
class WelcomeTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_first_site_then_test_order_sent_to_own_email(): void
    {
        $admin = $this->createTenantUser(Role::Admin, null, ['email' => 'patron@firma.test']);
        $this->actingAsTenantUser($admin);

        $this->get(route('welcome'))->assertOk()->assertSee('Cum se numește primul tău șantier?');

        $component = Livewire::test(Welcome::class)
            ->assertSet('step', 1)
            ->call('createSite')->assertHasErrors('siteName')
            ->set('siteName', 'Bloc Militari')->set('city', 'București')
            ->call('createSite')->assertHasNoErrors()
            ->assertSet('step', 2)
            ->assertSee('Trimite o comandă de test pe emailul tău');

        $site = Site::query()->sole();
        $this->assertSame('Bloc Militari', $site->name);

        $component->call('testOrder');
        $supplier = Supplier::query()->sole();
        $this->assertSame('patron@firma.test', $supplier->email);
        $component->assertRedirect(route('orders.create', ['site' => $site->id, 'supplier' => $supplier->id]));

        // a doua oară nu se dublează furnizorul de test
        Livewire::test(Welcome::class)->assertSet('step', 2)->call('testOrder');
        $this->assertSame(1, Supplier::query()->count());
    }

    public function test_can_be_skipped_and_site_managers_do_not_get_it(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);
        Livewire::test(Welcome::class)->call('skip')->assertRedirect(route('dashboard'));
        $this->assertNotNull($admin->tenant->fresh()->setting('onboarding.welcome_done'));

        $manager = $this->createTenantUser(Role::SiteManager);
        $this->actingAsTenantUser($manager);
        $this->get(route('welcome'))->assertForbidden();
    }

    public function test_signup_page_explains_phone_shows_password_and_launch_places(): void
    {
        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.launch' => true, 'sitesupply.saas.trial_days' => 180,
            'sitesupply.saas.launch_offer' => ['tiers' => '2:149,5:299,*:499', 'firms' => 20, 'months' => 12]]);

        $this->get(route('signup'))->assertOk()
            ->assertSee('Nu te sunăm pentru vânzări')
            ->assertSee('x-bind:type="show ? \'text\' : \'password\'"', false)
            ->assertSee('Program de lansare (primele 20 de firme): 6 luni gratuit, preț blocat 12 luni după')
            ->assertSee('Mai sunt 20 de locuri');
    }
}
