<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Orders\Livewire\Form as OrderForm;
use App\Modules\Sites\Actions\SiteMaterialSummary;
use App\Modules\Sites\Livewire\RequirementImport;
use App\Modules\Sites\Livewire\Show as SiteShow;
use App\Modules\Sites\Models\SiteRequirement;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Necesarul de materiale: Necesar → Comandat → Recepționat → De comandat → De recepționat.
 */
class SiteRequirementTest extends TestCase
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

    public function test_summary_shows_what_is_left_to_order_and_to_receive(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('123', 'Ciment', 'sac');
        $rigips = $this->makeProduct('456', 'Rigips', 'placa');
        $var = $this->makeProduct('789', 'Var', 'sac');

        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $ciment->id, 'quantity' => 300, 'unit' => 'sac']);
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $rigips->id, 'quantity' => 200, 'unit' => 'placa']);

        $order = $this->makeOrder($site, $supplier, [
            [$ciment, 100, null, today()->addDays(4)->toDateString()],
            [$rigips, 200],
            [$var, 10],                              // comandat în afara necesarului
        ], $this->buyer);

        app(RecordDelivery::class)->handle(
            ['site_id' => $site->id, 'supplier_id' => $supplier->id, 'number' => 'A1', 'delivery_date' => today()->toDateString()],
            [$order->lines[0]->id => 80, $order->lines[1]->id => 200],
            $this->buyer
        );

        $rows = app(SiteMaterialSummary::class)->forSite($site)->keyBy('name');

        $this->assertEquals(300, $rows['Ciment']['required']);
        $this->assertEquals(100, $rows['Ciment']['ordered']);
        $this->assertEquals(80, $rows['Ciment']['delivered']);
        $this->assertEquals(200, $rows['Ciment']['to_order']);
        $this->assertEquals(20, $rows['Ciment']['remaining']);
        $this->assertSame(today()->addDays(4)->toDateString(), $rows['Ciment']['expected']->toDateString());

        $this->assertEquals(0, $rows['Rigips']['to_order']);
        $this->assertEquals(0, $rows['Rigips']['remaining']);

        $this->assertTrue($rows['Var']['outside_plan']);
        $this->assertNull($rows['Var']['required']);

        $totals = SiteMaterialSummary::totals(app(SiteMaterialSummary::class)->forSite($site));
        $this->assertSame(1, $totals['to_order_items']);
        $this->assertSame(1, $totals['complete_items']);
    }

    public function test_requirement_can_be_added_and_edited_from_site_page(): void
    {
        $site = $this->makeSite();
        $ciment = $this->makeProduct('123', 'Ciment', 'sac');

        Livewire::test(SiteShow::class, ['site' => $site->id])
            ->call('addRequirement')
            ->set('requirement.product_id', (string) $ciment->id)
            ->assertSet('requirement.unit', 'sac')
            ->set('requirement.quantity', '250')
            ->call('saveRequirement')
            ->assertHasNoErrors();

        $r = SiteRequirement::firstOrFail();
        $this->assertEquals(250, (float) $r->quantity);

        Livewire::test(SiteShow::class, ['site' => $site->id])
            ->call('editRequirement', $r->id)
            ->set('requirement.quantity', '320')
            ->call('saveRequirement')
            ->assertHasNoErrors();

        $this->assertEquals(320, (float) $r->fresh()->quantity);
    }

    public function test_new_material_can_be_created_from_requirement_form(): void
    {
        $site = $this->makeSite();

        Livewire::test(SiteShow::class, ['site' => $site->id])
            ->call('addRequirement')
            ->set('newProductMode', true)
            ->set('newProduct.name', 'Polistiren 10 cm')
            ->set('requirement.unit', 'mp')
            ->set('requirement.quantity', '450')
            ->call('saveRequirement')
            ->assertHasNoErrors();

        $r = SiteRequirement::with('product')->firstOrFail();
        $this->assertSame('Polistiren 10 cm', $r->product->name);
        $this->assertEquals(450, (float) $r->quantity);
    }

    public function test_order_can_be_created_from_requirements(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('123', 'Ciment', 'sac');
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $ciment->id, 'quantity' => 300, 'unit' => 'sac', 'needed_by' => today()->addDays(7)->toDateString()]);
        $this->makeOrder($site, $supplier, [[$ciment, 100]], $this->buyer);

        Livewire::test(SiteShow::class, ['site' => $site->id])
            ->call('selectAllToOrder')
            ->assertCount('selected', 1)
            ->call('orderSelected')
            ->assertRedirect(route('orders.create', ['site' => $site->id, 'din_necesar' => 1]));

        // în sesiune: ce mai e de comandat (300 necesar − 100 comandat)
        $this->assertEquals(200, session('order_prefill.lines.0.quantity'));

        // formularul de comandă preia liniile precompletate

        Livewire::withQueryParams(['site' => $site->id, 'din_necesar' => 1])
            ->test(OrderForm::class)
            ->assertSet('lines.0.product_id', (string) $ciment->id)
            ->assertSet('lines.0.quantity', '200')
            ->assertSet('lines.0.needed_by', today()->addDays(7)->toDateString())
            ->set('supplier_id', (string) $supplier->id)
            ->call('save', true)
            ->assertHasNoErrors();

        $rows = app(SiteMaterialSummary::class)->forSite($site);
        $this->assertEquals(0, $rows->first()['to_order']);
        $this->assertEquals(300, $rows->first()['ordered']);
    }

    public function test_requirements_import_from_csv(): void
    {
        Storage::fake('local');
        $site = $this->makeSite();
        $this->makeProduct('123', 'Ciment 40kg', 'sac');

        $csv = "Cod;Denumire;Cantitate;UM;Data necesara\n123;Ciment 40kg;300;sac;20.12.2026\n;BCA 25 cm;1500;buc;\n123;Ciment 40kg;50;sac;\n";

        Livewire::test(RequirementImport::class, ['site' => $site->id])
            ->set('file', UploadedFile::fake()->createWithContent('necesar.csv', $csv))
            ->call('analyze')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->call('buildPreview')
            ->assertSet('step', 3)
            ->call('import')
            ->assertHasNoErrors();

        $rows = app(SiteMaterialSummary::class)->forSite($site)->keyBy('name');

        $this->assertEquals(350, $rows['Ciment 40kg']['required']);     // același material de 2 ori → se adună
        $this->assertSame('2026-12-20', $rows['Ciment 40kg']['required_by']->toDateString());
        $this->assertEquals(1500, $rows['BCA 25 cm']['required']);
        $this->assertEquals(1500, $rows['BCA 25 cm']['to_order']);
    }

    public function test_site_page_renders_with_requirements(): void
    {
        $site = $this->makeSite();
        $ciment = $this->makeProduct('123', 'Ciment', 'sac');
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $ciment->id, 'quantity' => 300, 'unit' => 'sac']);

        $this->actingAs($this->buyer)->get(route('sites.show', $site->id))->assertOk()->assertSee('De comandat')->assertSee('Ciment');
        $this->actingAs($this->buyer)->get(route('sites.show', ['site' => $site->id, 'filter' => 'de_comandat']))->assertOk();
        $this->actingAs($this->buyer)->get(route('sites.requirements.import', $site->id))->assertOk();
    }
}
