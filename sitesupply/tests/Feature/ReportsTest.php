<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Orders\Import\OrderImporter;
use App\Modules\Reporting\Actions\ReportBuilder;
use App\Modules\Reporting\Livewire\Reports;
use App\Modules\Reporting\Models\SitePhase;
use App\Modules\Reporting\Models\WorkPhase;
use App\Modules\Reporting\Notifications\MonthlyReport;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ReportsTest extends TestCase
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

    public function test_sections_from_supplier_files_match_work_phases(): void
    {
        $this->assertSame('Instalații electrice', WorkPhase::match('ELECTRICE')?->name);
        $this->assertSame('Ventilație', WorkPhase::match('VENTILATIE BAI')?->name);
        $this->assertSame('Canalizare', WorkPhase::match('CANALIZARE')?->name);
        $this->assertNull(WorkPhase::match('Diverse nedefinite xyz'));

        $items = app(OrderImporter::class)->preview([
            [null, 'SANITARE', null, null, null, null],
            [null, '(2011049) TEAVA cupru 15 mm', 14, 'buc', 86, 1204],
        ], ['code' => '', 'name' => 1, 'quantity' => 2, 'unit' => 3, 'unit_price' => 4, 'needed_by' => '', 'notes' => '']);

        $this->assertSame(WorkPhase::match('Sanitare')->id, $items[0]['work_phase_id']);
    }

    public function test_purchase_site_and_supplier_reports(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier(['name' => 'Dedeman']);
        $ciment = $this->makeProduct('100', 'Ciment', 'sac');
        $cablu = $this->makeProduct('200', 'Cablu', 'm');
        $electric = WorkPhase::match('electrice');
        $structure = WorkPhase::match('fundatie');

        $order = app(SaveOrder::class)->handle(null, ['site_id' => $site->id, 'supplier_id' => $supplier->id, 'work_phase_id' => $structure->id], [
            ['product_id' => $ciment->id, 'quantity' => 100, 'unit' => 'sac', 'unit_price' => 30, 'needed_by' => today()->addDays(2)->toDateString()],
            ['product_id' => $cablu->id, 'quantity' => 50, 'unit' => 'm', 'unit_price' => 4, 'work_phase_id' => $electric->id],
        ], $this->buyer, true);

        $this->assertSame($structure->id, $order->lines[0]->work_phase_id);   // moștenită de la comandă
        $this->assertSame($electric->id, $order->lines[1]->work_phase_id);    // proprie

        app(RecordDelivery::class)->handle(['site_id' => $site->id, 'supplier_id' => $supplier->id, 'number' => 'AV1', 'delivery_date' => today()->toDateString()],
            [$order->lines[0]->id => 60], $this->buyer);

        $builder = app(ReportBuilder::class);
        $filters = ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()];

        $purchases = $builder->build('achizitii', $filters, $this->buyer);
        $this->assertSame('3.200,00 lei', $purchases['kpis'][0][1]);         // 100×30 + 50×4
        $this->assertSame('1.800,00 lei', $purchases['kpis'][1][1]);         // 60×30
        $byPhase = collect($purchases['tables'])->firstWhere('title', 'Pe etape / lucrări')['rows'];
        $this->assertContains(['Fundație / structură', 3000.0, 1800.0], $byPhase);

        // filtrare pe etapă
        $onlyElectric = $builder->build('achizitii', $filters + ['phase' => $electric->id], $this->buyer);
        $this->assertSame('200,00 lei', $onlyElectric['kpis'][0][1]);

        // situația șantierului pe etape, cu planificare
        SitePhase::create(['site_id' => $site->id, 'work_phase_id' => $structure->id, 'starts_on' => today(), 'ends_on' => today()->addMonth(), 'budget' => 5000]);
        $status = $builder->build('santier', ['site' => $site->id], $this->buyer);
        $row = collect($status['tables'][0]['rows'])->firstWhere(0, 'Fundație / structură');
        $this->assertSame(3000.0, $row[4]);
        $this->assertSame(1800.0, $row[5]);

        // furnizori: livrarea de azi e înainte de termen
        $suppliers = $builder->build('furnizori', $filters, $this->buyer);
        $this->assertSame('100%', $suppliers['kpis'][0][1]);
    }

    public function test_reports_page_exports_and_access(): void
    {
        $site = $this->makeSite();

        Livewire::test(Reports::class)->assertOk()->assertSee('Achiziții pe perioadă')
            ->set('tab', 'santier')->set('site', (string) $site->id)
            ->call('openPlan')->set('plan.'.WorkPhase::match('acoperis')->id.'.starts_on', today()->toDateString())->call('savePlan')
            ->assertHasNoErrors();
        $this->assertSame(1, SitePhase::count());

        $this->get(route('reports.export', ['raport' => 'achizitii', 'format' => 'xlsx']))->assertOk();
        $this->get(route('reports.export', ['raport' => 'furnizori', 'format' => 'pdf']))->assertOk();

        $manager = $this->createTenantUser(Role::SiteManager, $this->buyer->tenant);
        $this->actingAsTenantUser($manager);
        $this->get(route('reports.index'))->assertForbidden();
    }

    public function test_monthly_report_email_goes_to_admins(): void
    {
        Notification::fake();
        $admin = $this->createTenantUser(Role::Admin, $this->buyer->tenant);

        $this->artisan('sitesupply:raport-lunar')->assertSuccessful();

        Notification::assertSentTo($admin, MonthlyReport::class);
        Notification::assertNotSentTo($this->buyer, MonthlyReport::class);
    }
}
