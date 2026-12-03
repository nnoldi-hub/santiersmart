<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Deliveries\Livewire\Create as CreateDelivery;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Livewire\Form as OrderForm;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Actions\SiteMaterialSummary;
use App\Modules\Sites\Livewire\Index as SitesIndex;
use App\Modules\Sites\Models\Site;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Fluxul complet: șantier → comandă → recepții → Comandat / Livrat / Rest.
 */
class SupplyFlowTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($this->buyer);
    }

    public function test_procurement_can_create_a_site_from_the_ui(): void
    {
        Livewire::test(SitesIndex::class)
            ->call('create')
            ->set('form.name', 'Bloc Militari')
            ->set('form.client', 'Militari Residence')
            ->call('save')
            ->assertHasNoErrors();

        $site = Site::where('name', 'Bloc Militari')->firstOrFail();
        $this->assertSame($this->buyer->tenant_id, $site->tenant_id);
    }

    public function test_order_numbers_are_sequential_per_company(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $p = $this->makeProduct('1', 'Ciment', 'sac');

        $a = $this->makeOrder($site, $supplier, [[$p, 10]], $this->buyer);
        $b = $this->makeOrder($site, $supplier, [[$p, 10]], $this->buyer);

        $year = now()->year;
        $this->assertSame("CMD-$year-0001", $a->number);
        $this->assertSame("CMD-$year-0002", $b->number);
    }

    public function test_order_form_creates_order_with_lines(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('123', 'Ciment 40kg', 'sac');

        Livewire::test(OrderForm::class)
            ->set('site_id', (string) $site->id)
            ->set('supplier_id', (string) $supplier->id)
            ->set('lines.0.product_id', (string) $ciment->id)
            ->assertSet('lines.0.unit', 'sac')
            ->set('lines.0.quantity', '100')
            ->set('lines.0.unit_price', '28.5')
            ->call('save', true)
            ->assertHasNoErrors();

        $order = Order::with('lines')->firstOrFail();
        $this->assertSame(OrderStatus::Sent, $order->status);
        $this->assertCount(1, $order->lines);
        $this->assertEquals(100, (float) $order->lines[0]->quantity);
    }

    public function test_deliveries_update_delivered_rest_and_status(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('123', 'Ciment', 'sac');
        $rigips = $this->makeProduct('456', 'Rigips', 'placa');

        $order = $this->makeOrder($site, $supplier, [[$ciment, 100], [$rigips, 200]], $this->buyer);
        [$lCiment, $lRigips] = $order->lines;
        $receive = app(RecordDelivery::class);
        $header = ['site_id' => $site->id, 'supplier_id' => $supplier->id, 'delivery_date' => today()->toDateString()];

        // Aviz 1: 50 ciment
        $receive->handle($header + ['number' => 'A1'], [$lCiment->id => 50], $this->buyer);
        $this->assertSame(OrderStatus::Partial, $order->fresh()->status);
        $this->assertEquals(50, $lCiment->fresh()->remainingQuantity());

        // Aviz 2: 30 ciment + 200 rigips
        $receive->handle($header + ['number' => 'A2'], [$lCiment->id => 30, $lRigips->id => 200], $this->buyer);
        $this->assertEquals(20, $lCiment->fresh()->remainingQuantity());
        $this->assertEquals(0, $lRigips->fresh()->remainingQuantity());
        $this->assertSame(OrderStatus::Partial, $order->fresh()->status);

        // Aviz 3: 20 ciment → livrat integral
        $note3 = $receive->handle($header + ['number' => 'A3'], [$lCiment->id => 20], $this->buyer);
        $this->assertEquals(100, $lCiment->fresh()->deliveredQuantity());
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);

        // Ștergerea avizului 3 readuce comanda la „parțial”
        $receive->delete($note3);
        $this->assertSame(OrderStatus::Partial, $order->fresh()->status);
        $this->assertEquals(20, $lCiment->fresh()->remainingQuantity());
    }

    public function test_site_summary_aggregates_lines_per_product(): void
    {
        $site = $this->makeSite();
        $s1 = $this->makeSupplier();
        $s2 = $this->makeSupplier();
        $ciment = $this->makeProduct('123', 'Ciment', 'sac');

        $o1 = $this->makeOrder($site, $s1, [[$ciment, 100, 10]], $this->buyer);
        $this->makeOrder($site, $s2, [[$ciment, 50, 10]], $this->buyer);
        $this->makeOrder($site, $s2, [[$ciment, 999]], $this->buyer, send: false);   // ciorna nu se numără

        app(RecordDelivery::class)->handle(
            ['site_id' => $site->id, 'supplier_id' => $s1->id, 'number' => 'X', 'delivery_date' => today()->toDateString()],
            [$o1->lines[0]->id => 80],
            $this->buyer
        );

        $row = app(SiteMaterialSummary::class)->forSite($site)->first();

        $this->assertEquals(150, $row['ordered']);
        $this->assertEquals(80, $row['delivered']);
        $this->assertEquals(70, $row['remaining']);
        $this->assertEquals(700, $row['value_remaining']);
    }

    public function test_cannot_deliver_on_draft_or_other_site_orders(): void
    {
        $site = $this->makeSite();
        $other = $this->makeSite();
        $supplier = $this->makeSupplier();
        $p = $this->makeProduct('1', 'Ciment', 'sac');

        $draft = $this->makeOrder($site, $supplier, [[$p, 10]], $this->buyer, send: false);

        $this->expectException(ValidationException::class);

        app(RecordDelivery::class)->handle(
            ['site_id' => $other->id, 'supplier_id' => $supplier->id, 'number' => 'X', 'delivery_date' => today()->toDateString()],
            [$draft->lines[0]->id => 5],
            $this->buyer
        );
    }

    public function test_line_with_deliveries_cannot_be_removed(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $a = $this->makeProduct('1', 'A');
        $b = $this->makeProduct('2', 'B');

        $order = $this->makeOrder($site, $supplier, [[$a, 10], [$b, 10]], $this->buyer);
        app(RecordDelivery::class)->handle(
            ['site_id' => $site->id, 'supplier_id' => $supplier->id, 'number' => 'X', 'delivery_date' => today()->toDateString()],
            [$order->lines[0]->id => 5],
            $this->buyer
        );

        Livewire::test(OrderForm::class, ['order' => $order->id])
            ->call('removeLine', 0)
            ->assertCount('lines', 2)
            ->set('lines.0.quantity', '3')
            ->call('save')
            ->assertHasErrors('lines.0.quantity');
    }

    public function test_site_manager_records_delivery_from_phone_screen(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $p = $this->makeProduct('123', 'Ciment', 'sac');
        $order = $this->makeOrder($site, $supplier, [[$p, 100]], $this->buyer);

        $manager = $this->createTenantUser(Role::SiteManager, $this->buyer->tenant);
        $site->members()->attach($manager->id);
        $this->actingAsTenantUser($manager);

        Livewire::test(CreateDelivery::class)
            ->set('site_id', (string) $site->id)
            ->assertSet('supplier_id', (string) $supplier->id)      // singurul furnizor cu comenzi → ales automat
            ->set('number', 'AV-1')
            ->set('quantities.'.$order->lines[0]->id, '40,5')       // virgulă zecimală
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('sites.show', $site->id));

        $this->assertEquals(40.5, $order->lines[0]->fresh()->deliveredQuantity());
        $this->assertSame(OrderStatus::Partial, $order->fresh()->status);
    }

    public function test_goods_without_order_create_an_order_from_the_delivery_note(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier(['name' => 'Dedeman']);
        $existing = $this->makeProduct('1075208', 'Set lame cutter', 'set');

        $manager = $this->createTenantUser(Role::SiteManager, $this->buyer->tenant);
        $site->members()->attach($manager->id);
        $this->actingAsTenantUser($manager);

        Livewire::test(CreateDelivery::class)
            ->set('site_id', (string) $site->id)
            ->set('supplier_id', (string) $supplier->id)       // fără comenzi deschise: tot apare în listă
            ->set('number', '9710227')
            ->call('addExtra')
            ->call('pickExtraProduct', 0, $existing->id)            // ales din căutare
            ->assertSet('extra.0.code', '1075208')
            ->assertSet('extra.0.unit', 'set')
            ->set('extra.0.quantity', '20')
            ->call('addExtra')
            ->set('extra.1.code', '6025878')
            ->set('extra.1.name', 'Polistiren Baudeman EPS80')
            ->set('extra.1.unit', 'mp')
            ->set('extra.1.quantity', '96')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('sites.show', $site->id));

        $order = \App\Modules\Orders\Models\Order::with('lines')->where('source', 'aviz')->firstOrFail();
        $this->assertSame($supplier->id, $order->supplier_id);
        $this->assertCount(2, $order->lines);
        $this->assertSame($existing->id, $order->lines[0]->product_id);          // materialul ales
        $this->assertNotNull(\App\Modules\Catalog\Models\Product::where('code', '6025878')->first());  // creat
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);     // livrat integral
        $this->assertEquals(96, $order->lines[1]->fresh()->deliveredQuantity());
    }

    public function test_site_manager_sees_only_assigned_sites(): void
    {
        $mine = $this->makeSite(['name' => 'Șantierul meu']);
        $this->makeSite(['name' => 'Alt șantier']);

        $manager = $this->createTenantUser(Role::SiteManager, $this->buyer->tenant);
        $mine->members()->attach($manager->id);

        $this->actingAs($manager)
            ->get(route('sites.index'))
            ->assertOk()
            ->assertSee('Șantierul meu')
            ->assertDontSee('Alt șantier');

        $other = Site::where('name', 'Alt șantier')->first();
        $this->actingAs($manager)->get(route('sites.show', $other->id))->assertNotFound();
        $this->actingAs($manager)->get(route('sites.show', $mine->id))->assertOk();
    }

    public function test_help_page_shows_guides_for_every_role(): void
    {
        $this->actingAs($this->buyer)->get(route('help'))->assertOk()
            ->assertSee('Marfă venită fără comandă în aplicație')->assertSee('pentru tine');

        $manager = $this->createTenantUser(Role::SiteManager, $this->buyer->tenant);
        $this->actingAsTenantUser($manager)->get(route('help'))->assertOk()->assertSee('alt rol');
    }

    public function test_pages_render_for_procurement(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $p = $this->makeProduct('1', 'Ciment', 'sac');
        $order = $this->makeOrder($site, $supplier, [[$p, 10, 5, today()->subDays(2)->toDateString()]], $this->buyer);
        $note = app(RecordDelivery::class)->handle(
            ['site_id' => $site->id, 'supplier_id' => $supplier->id, 'number' => 'AV-9', 'delivery_date' => today()->toDateString()],
            [$order->lines[0]->id => 4],
            $this->buyer
        );

        foreach ([
            route('dashboard'), route('sites.index'), route('sites.show', $site->id),
            route('sites.show', ['site' => $site->id, 'tab' => 'comenzi']), route('sites.show', ['site' => $site->id, 'tab' => 'receptii']),
            route('orders.index'), route('orders.show', $order->id), route('orders.create'), route('orders.edit', $order->id),
            route('orders.import'), route('deliveries.index'), route('deliveries.create'), route('deliveries.show', $note->id), route('help'),
            route('suppliers.index'), route('products.index'),
            route('suppliers.show', $supplier->id), route('suppliers.show', ['supplier' => $supplier->id, 'tab' => 'comenzi']),
            route('orders.confirmation-import', $order->id), route('deliveries.capture'),
            route('products.import'), route('invoices.index'),
        ] as $url) {
            $this->actingAs($this->buyer)->get($url)->assertOk();
        }
    }

    public function test_supply_data_is_isolated_between_companies(): void
    {
        $site = $this->makeSite(['name' => 'Secret A']);
        $supplier = $this->makeSupplier();
        $p = $this->makeProduct('1', 'Ciment', 'sac');
        $order = $this->makeOrder($site, $supplier, [[$p, 10]], $this->buyer);

        $otherAdmin = $this->createTenantUser(Role::Admin);

        $this->actingAs($otherAdmin)->get(route('sites.index'))->assertOk()->assertDontSee('Secret A');
        $this->actingAs($otherAdmin)->get(route('sites.show', $site->id))->assertNotFound();
        $this->actingAs($otherAdmin)->get(route('orders.show', $order->id))->assertNotFound();
    }
}
