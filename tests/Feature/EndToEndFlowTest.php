<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Invoices\Actions\ImportInvoice;
use App\Modules\Invoices\Enums\InvoiceStatus;
use App\Modules\Invoices\Ubl\UblInvoiceParser;
use App\Modules\Orders\Actions\ConfirmOrder;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Reporting\Actions\ReportBuilder;
use App\Modules\Sites\Actions\SiteMaterialSummary;
use App\Modules\Sites\Models\SiteRequirement;
use App\Modules\Suppliers\Models\SupplierProduct;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Fluxul complet v1.0, cu cifrele verificate la fiecare pas:
 * necesar → comandă → confirmare → recepție parțială → restul → factură XML → situația șantierului și raportul.
 * Orice versiune nouă care schimbă unul dintre aceste rezultate pică aici.
 */
class EndToEndFlowTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($this->buyer);
    }

    public function test_requirement_to_order_to_delivery_to_invoice_to_reports(): void
    {
        // 1. Necesarul șantierului
        $site = $this->makeSite(['name' => 'Congregația Test']);
        $dedeman = $this->makeSupplier(['name' => 'Dedeman', 'cui' => 'RO2816464']);
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        $rigips = $this->makeProduct('456', 'Rigips 12,5 mm', 'placa');
        SupplierProduct::create(['supplier_id' => $dedeman->id, 'product_id' => $ciment->id, 'supplier_code' => '1005234', 'conversion_factor' => 1]);
        SupplierProduct::create(['supplier_id' => $dedeman->id, 'product_id' => $rigips->id, 'supplier_code' => '2003311', 'conversion_factor' => 1]);
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $ciment->id, 'quantity' => 150, 'unit' => 'sac']);
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $rigips->id, 'quantity' => 200, 'unit' => 'placa']);

        $summary = fn () => app(SiteMaterialSummary::class)->forSite($site)->keyBy('name');
        $this->assertEquals(150, $summary()['Ciment 40 kg']['to_order']);

        // 2. Comanda trimisă (ciment 100 × 28,50; rigips 200 × 32)
        $order = $this->makeOrder($site, $dedeman, [[$ciment, 100, 28.5], [$rigips, 200, 32]], $this->buyer);
        [$lCiment, $lRigips] = $order->lines;
        $this->assertSame(OrderStatus::Sent, $order->fresh()->status);

        $rows = $summary();
        $this->assertEquals(100, $rows['Ciment 40 kg']['ordered']);
        $this->assertEquals(50, $rows['Ciment 40 kg']['to_order']);
        $this->assertEquals(0, $rows['Rigips 12,5 mm']['to_order']);
        $this->assertEquals(100, $rows['Ciment 40 kg']['remaining']);

        // 3. Confirmarea furnizorului, cu date de livrare
        app(ConfirmOrder::class)->handle($order, [
            ['order_line_id' => $lCiment->id, 'delivery_date' => today()->addDays(3)->toDateString()],
            ['order_line_id' => $lRigips->id, 'delivery_date' => today()->addDays(5)->toDateString()],
        ], $this->buyer);
        $this->assertSame(ConfirmationStatus::Confirmed, $lCiment->fresh()->confirmation_status);
        $this->assertSame(today()->addDays(3)->toDateString(), $summary()['Ciment 40 kg']['expected']->toDateString());

        // 4. Recepție parțială: 80 de saci de ciment
        app(RecordDelivery::class)->handle(
            ['site_id' => $site->id, 'supplier_id' => $dedeman->id, 'number' => 'AV-1', 'delivery_date' => today()->toDateString()],
            [$lCiment->id => 80], $this->buyer
        );
        $this->assertSame(OrderStatus::Partial, $order->fresh()->status);
        $this->assertEquals(80, $summary()['Ciment 40 kg']['delivered']);
        $this->assertEquals(20, $summary()['Ciment 40 kg']['remaining']);

        // 5. Restul: 20 ciment + 200 rigips → comanda e livrată integral
        app(RecordDelivery::class)->handle(
            ['site_id' => $site->id, 'supplier_id' => $dedeman->id, 'number' => 'AV-2', 'delivery_date' => today()->toDateString()],
            [$lCiment->id => 20, $lRigips->id => 200], $this->buyer
        );
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
        $rows = $summary();
        $this->assertEquals(0, $rows['Ciment 40 kg']['remaining']);
        $this->assertEquals(50, $rows['Ciment 40 kg']['to_order']);      // necesarul de 150 nu e acoperit încă
        $this->assertEquals(0, $rows['Rigips 12,5 mm']['remaining']);

        // 6. Factura XML (doar ciment + rigips): se potrivește pe comandă, fără diferențe
        $xml = str_replace(['{{DATE}}', '{{DUE}}', '{{ORDER}}'], [today()->toDateString(), today()->addMonth()->toDateString(), $order->number],
            (string) file_get_contents(database_path('seeders/data/factura-dedeman.xml')));
        $xml = preg_replace('#<cac:InvoiceLine>\s*<cbc:ID>3</cbc:ID>.*?</cac:InvoiceLine>#s', '', $xml);
        [$invoice] = app(ImportInvoice::class)->handle((new UblInvoiceParser)->parse($xml));
        $invoice->refresh()->load('lines');

        $this->assertSame($order->id, $invoice->order_id);
        $this->assertCount(2, $invoice->lines);
        $this->assertSame(InvoiceStatus::Reconciled, $invoice->status);

        // 7. Rapoartele: comandat = recepționat = 9.250 lei (100 × 28,50 + 200 × 32)
        $filters = ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()];
        $purchases = app(ReportBuilder::class)->build('achizitii', $filters, $this->buyer);
        $this->assertSame('9.250,00 lei', $purchases['kpis'][0][1]);
        $this->assertSame('9.250,00 lei', $purchases['kpis'][1][1]);

        $situation = app(ReportBuilder::class)->build('santier', ['site' => $site->id], $this->buyer);
        $this->assertNotEmpty($situation['tables']);

        // 8. Paginile se deschid cu datele corecte
        $this->get(route('sites.show', $site->id))->assertOk()->assertSee('Ciment 40 kg');
        $this->get(route('orders.show', $order->id))->assertOk()->assertSee($order->number);
        $this->get(route('invoices.show', $invoice->id))->assertOk();
        $this->get(route('dashboard'))->assertOk();
    }
}
