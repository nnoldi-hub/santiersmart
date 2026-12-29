<?php

namespace Tests\Feature;

use App\Modules\Billing\Livewire\Welcome;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.20: primul ecran după înscriere – șantierul și o comandă de test, nu un panou gol. */
class WelcomeTest extends TestCase
{
    use CreatesSupplyData;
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
        $this->assertTrue((bool) $supplier->setting('test'));
        $component->assertRedirect(route('orders.create', ['site' => $site->id, 'supplier' => $supplier->id, 'test' => 1]));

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

    public function test_test_order_comes_prefilled_explains_the_reply_and_can_be_deleted(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);
        \App\Modules\Catalog\Support\StarterCatalog::install();

        Livewire::test(Welcome::class)->set('siteName', 'Casă Corbeanca')->call('createSite')->call('testOrder');
        $site = Site::query()->sole();
        $supplier = Supplier::query()->sole();

        // comanda se deschide cu ciment și oțel, fără prețuri
        $form = Livewire::withQueryParams(['site' => $site->id, 'supplier' => $supplier->id, 'test' => 1])
            ->test(\App\Modules\Orders\Livewire\Form::class);
        $lines = $form->get('lines');
        $this->assertCount(2, $lines);
        $names = \App\Modules\Catalog\Models\Product::query()->whereIn('id', array_column($lines, 'product_id'))->pluck('name')->implode(' | ');
        $this->assertStringContainsString('Ciment', $names);
        $this->assertStringContainsString('Oțel', $names);
        $this->assertSame('', $lines[0]['unit_price']);

        // emailul explică cum se testează răspunsul
        $order = $this->makeOrder($site, $supplier, [[$this->makeProduct('T1', 'Ciment test', 'sac'), 50, null]], $admin, send: false);
        $message = app(\App\Modules\Orders\Actions\SendOrderToSupplier::class)->defaultMessage($order, $admin);
        $this->assertStringStartsWith('Aceasta este o comandă de test.', $message);

        // pagina furnizorului: eticheta TEST și ștergerea datelor de test
        $this->get(route('suppliers.show', $supplier->id))->assertOk()->assertSee('TEST')->assertSee('Șterge datele de test');
        Livewire::test(\App\Modules\Suppliers\Livewire\Show::class, ['supplier' => $supplier->id])->call('deleteTestData');
        $this->assertSame(0, \App\Modules\Orders\Models\Order::query()->count());
        $this->assertSame(0, Supplier::query()->count());
    }

    public function test_site_page_offers_cleanup_and_orders_with_receptions_keep_their_supplier(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);

        Livewire::test(Welcome::class)->set('siteName', 'Bloc Test')->call('createSite')->call('testOrder');
        $site = Site::query()->sole();
        $supplier = Supplier::query()->sole();
        $product = $this->makeProduct('T1', 'Ciment test', 'sac');
        $plain = $this->makeOrder($site, $supplier, [[$product, 50]], $admin, send: false);
        $received = $this->makeOrder($site, $supplier, [[$product, 10]], $admin);
        app(\App\Modules\Deliveries\Actions\RecordDelivery::class)->handle(
            ['site_id' => $site->id, 'supplier_id' => $supplier->id, 'number' => 'AV-T', 'delivery_date' => today()->toDateString()],
            [$received->lines[0]->id => 10], $admin);

        $this->get(route('sites.show', $site->id))->assertOk()->assertSee('Ai date de test pe acest șantier')->assertSee('Șterge-le');

        Livewire::test(\App\Modules\Sites\Livewire\Show::class, ['site' => $site->id])->call('deleteTestData');

        // comanda fără recepție a dispărut; cea cu recepție rămâne, cu furnizorul ei (deci nu e „orfană”)
        $this->assertNull(\App\Modules\Orders\Models\Order::query()->find($plain->id));
        $this->assertNotNull(\App\Modules\Orders\Models\Order::query()->find($received->id)?->supplier);
        $this->assertTrue((bool) Supplier::query()->sole()->setting('test'));
    }
}
