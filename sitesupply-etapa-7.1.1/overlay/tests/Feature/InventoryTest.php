<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Inventory\Actions\StockService;
use App\Modules\Inventory\Livewire\SiteStock;
use App\Modules\Inventory\Livewire\Tools;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Tool;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class InventoryTest extends TestCase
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

    private function enable(string ...$modules): void
    {
        $tenant = app(CurrentTenant::class)->get();
        foreach ($modules as $m) {
            $tenant->putSetting('modules.'.$m, true);
        }
    }

    public function test_modules_are_hidden_until_enabled(): void
    {
        $site = $this->makeSite();

        $this->get(route('stock.index'))->assertNotFound();
        $this->get(route('tools.index'))->assertNotFound();
        $this->get(route('sites.show', $site->id))->assertOk()->assertDontSee('Stoc și consum');

        $this->enable('stoc', 'scule');

        $this->get(route('stock.index'))->assertOk();
        $this->get(route('tools.index'))->assertOk();
        $this->get(route('sites.show', ['site' => $site->id, 'tab' => 'stoc']))->assertOk()->assertSee('Bon de consum');
    }

    public function test_stock_flow_consume_transfer_return_inventory(): void
    {
        $this->enable('stoc', 'transferuri', 'retur_inventar');

        $siteA = $this->makeSite();
        $siteB = $this->makeSite();
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('100', 'Ciment', 'sac');
        $order = $this->makeOrder($siteA, $supplier, [[$ciment, 100]], $this->buyer);
        app(RecordDelivery::class)->handle(['site_id' => $siteA->id, 'supplier_id' => $supplier->id, 'number' => 'A1', 'delivery_date' => today()->toDateString()],
            [$order->lines[0]->id => 100], $this->buyer);

        $key = $ciment->id.'|sac';
        $stock = fn ($site) => app(StockService::class)->forSite($site)->get($key)['stock'] ?? 0.0;
        $this->assertEquals(100, $stock($siteA));

        // bon de consum pe lucrare
        $roof = \App\Modules\Reporting\Models\WorkPhase::match('Acoperis');
        Livewire::test(SiteStock::class, ['siteId' => $siteA->id])
            ->call('open', 'consum')
            ->set('work_phase_id', (string) $roof->id)
            ->set("qty.$key", '30')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertEquals(70, $stock($siteA));
        $this->assertSame('Acoperiș', StockMovement::where('type', 'consum')->first()->work_category);
        $this->assertSame($roof->id, StockMovement::where('type', 'consum')->first()->work_phase_id);

        // nu poți consuma mai mult decât ai
        Livewire::test(SiteStock::class, ['siteId' => $siteA->id])
            ->call('open', 'consum')->set("qty.$key", '500')->call('save')
            ->assertHasErrors(["lines.$key"]);

        // mutare pe alt șantier
        Livewire::test(SiteStock::class, ['siteId' => $siteA->id])
            ->call('open', 'transfer_out')->set('other_site_id', (string) $siteB->id)->set("qty.$key", '20')->call('save')
            ->assertHasNoErrors();
        $this->assertEquals(50, $stock($siteA));
        $this->assertEquals(20, $stock($siteB));

        // retur
        Livewire::test(SiteStock::class, ['siteId' => $siteA->id])
            ->call('open', 'retur')->set('supplier_id', (string) $supplier->id)->set("qty.$key", '5')->call('save')
            ->assertHasNoErrors();
        $this->assertEquals(45, $stock($siteA));

        // inventar: numărat 40 → ajustare −5
        Livewire::test(SiteStock::class, ['siteId' => $siteA->id])
            ->call('open', 'inventar')->assertSet("qty.$key", '45')->set("qty.$key", '40')->call('save')
            ->assertHasNoErrors();
        $this->assertEquals(40, $stock($siteA));

        // anulare bon de consum → cantitatea revine
        $doc = StockMovement::where('type', 'consum')->value('document');
        Livewire::test(SiteStock::class, ['siteId' => $siteA->id])->call('cancelDocument', $doc);
        $this->assertEquals(70, $stock($siteA));
    }

    public function test_tools_can_be_given_and_returned(): void
    {
        $this->enable('scule');
        $site = $this->makeSite();

        Livewire::test(Tools::class)
            ->call('newTool')->set('tool.name', 'Bormașină Bosch')->set('tool.code', 'INV-7')->call('saveTool')->assertHasNoErrors();
        $tool = Tool::firstOrFail();

        Livewire::test(Tools::class)
            ->call('openAssign', $tool->id)->set('assign.holder', 'Echipa instalatori')->set('assign.site_id', (string) $site->id)->call('saveAssign')
            ->assertHasNoErrors()->assertSee('Echipa instalatori');
        $this->assertNotNull($tool->fresh()->current);

        Livewire::test(Tools::class)->call('returnTool', $tool->id);
        $this->assertNull($tool->fresh()->current);
    }
}
