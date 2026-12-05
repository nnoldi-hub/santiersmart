<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Invoices\Enums\InvoiceStatus;
use App\Modules\Invoices\Livewire\Index as InvoicesIndex;
use App\Modules\Invoices\Livewire\Show as InvoiceShow;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\InvoiceLine;
use App\Modules\Invoices\Ubl\UblInvoiceParser;
use App\Modules\Orders\Models\Order;
use App\Modules\Suppliers\Models\SupplierProduct;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Facturi XML (e-Factura): încărcare, potrivire pe comenzi, facturat ↔ recepționat ↔ comandat.
 */
class InvoiceTest extends TestCase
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

    /** Comandă Dedeman: ciment 100 (recepționat 80), rigips 200 (recepționat 200), adeziv 50 (nerecepționat). */
    private function scenario(): Order
    {
        $site = $this->makeSite();
        $dedeman = $this->makeSupplier(['name' => 'Dedeman', 'cui' => 'RO2816464']);
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        $rigips = $this->makeProduct('456', 'Rigips 12,5 mm', 'placa');
        $adeziv = $this->makeProduct('789', 'Adeziv gresie 25 kg', 'sac');

        SupplierProduct::create(['supplier_id' => $dedeman->id, 'product_id' => $ciment->id, 'supplier_code' => '1005234', 'conversion_factor' => 1]);
        SupplierProduct::create(['supplier_id' => $dedeman->id, 'product_id' => $rigips->id, 'supplier_code' => '2003311', 'conversion_factor' => 1]);

        $order = $this->makeOrder($site, $dedeman, [[$ciment, 100, 28.5], [$rigips, 200, 32], [$adeziv, 50, 41.9]], $this->buyer);

        app(RecordDelivery::class)->handle(
            ['site_id' => $site->id, 'supplier_id' => $dedeman->id, 'number' => 'A1', 'delivery_date' => today()->toDateString()],
            [$order->lines[0]->id => 80, $order->lines[1]->id => 200],
            $this->buyer
        );

        return $order;
    }

    private function xml(string $orderNumber): string
    {
        return str_replace(['{{DATE}}', '{{DUE}}', '{{ORDER}}'], ['2026-12-01', '2026-12-31', $orderNumber],
            (string) file_get_contents(database_path('seeders/data/factura-dedeman.xml')));
    }

    public function test_ubl_xml_is_parsed(): void
    {
        $data = (new UblInvoiceParser)->parse($this->xml('CMD-2026-0001'));

        $this->assertSame('DED-F-889911', $data['number']);
        $this->assertSame('RO2816464', $data['supplier_cui']);
        $this->assertSame('CMD-2026-0001', $data['order_reference']);
        $this->assertEquals(11874.82, $data['total']);
        $this->assertCount(3, $data['lines']);
        $this->assertSame('1005234', $data['lines'][0]['supplier_code']);
        $this->assertSame('BG', $data['lines'][0]['unit_code']);
        $this->assertEquals(28.5, $data['lines'][0]['unit_price']);
    }

    public function test_uploaded_invoice_is_matched_and_differences_are_flagged(): void
    {
        $order = $this->scenario();
        [$lCiment, $lRigips, $lAdeziv] = $order->lines;

        Livewire::test(InvoicesIndex::class)
            ->call('openUpload')
            ->set('files', [UploadedFile::fake()->createWithContent('factura.xml', $this->xml($order->number))])
            ->call('analyze')
            ->assertHasNoErrors();

        $invoice = Invoice::with('lines')->firstOrFail();

        $this->assertSame($order->id, $invoice->order_id);
        $this->assertSame(InvoiceStatus::Differences, $invoice->status);

        $byLine = $invoice->lines->keyBy('order_line_id');
        $this->assertCount(3, $byLine);                                                        // toate 3 potrivite
        $this->assertSame([InvoiceLine::ISSUE_OVER_RECEIVED], $byLine[$lCiment->id]->issues);   // 100 facturat, 80 recepționat
        $this->assertNull($byLine[$lRigips->id]->issues);                                        // corespunde
        $this->assertContains(InvoiceLine::ISSUE_OVER_RECEIVED, $byLine[$lAdeziv->id]->issues);  // facturat, nerecepționat
        $this->assertContains(InvoiceLine::ISSUE_PRICE, $byLine[$lAdeziv->id]->issues);          // 47 vs 41,9

        // după recepția restului de ciment, la redeschiderea facturii diferența dispare
        app(RecordDelivery::class)->handle(
            ['site_id' => $order->site_id, 'supplier_id' => $order->supplier_id, 'number' => 'A2', 'delivery_date' => today()->toDateString()],
            [$lCiment->id => 20], $this->buyer
        );
        Livewire::test(InvoiceShow::class, ['invoice' => $invoice->id]);
        $this->assertNull($invoice->lines()->where('order_line_id', $lCiment->id)->first()->issues);
    }

    public function test_zip_from_spv_is_accepted_and_reupload_does_not_duplicate(): void
    {
        $order = $this->scenario();

        $zipPath = tempnam(sys_get_temp_dir(), 'spv').'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addFromString('4012345678.xml', $this->xml($order->number));
        $zip->addFromString('semnatura_4012345678.xml', '<Signature/>');
        $zip->close();

        $component = Livewire::test(InvoicesIndex::class)
            ->set('files', [UploadedFile::fake()->createWithContent('4012345678.zip', (string) file_get_contents($zipPath))])
            ->call('analyze')
            ->assertHasNoErrors();

        $this->assertSame(1, Invoice::count());
        $this->assertTrue($component->get('results')[0]['ok']);

        // aceeași factură încă o dată (ex. XML-ul separat) → actualizată, nu dublată
        Livewire::test(InvoicesIndex::class)
            ->set('files', [UploadedFile::fake()->createWithContent('factura.xml', $this->xml($order->number))])
            ->call('analyze');

        $this->assertSame(1, Invoice::count());
        $this->assertSame(3, InvoiceLine::count());
    }

    public function test_invalid_file_is_reported(): void
    {
        $component = Livewire::test(InvoicesIndex::class)
            ->set('files', [UploadedFile::fake()->createWithContent('gresit.xml', '<html>nu e factura</html>')])
            ->call('analyze');

        $this->assertFalse($component->get('results')[0]['ok']);
        $this->assertSame(0, Invoice::count());
    }

    public function test_unmatched_line_can_be_assigned_manually_and_is_learned(): void
    {
        $order = $this->scenario();
        $lAdeziv = $order->lines[2];

        // factură fără referința comenzii, cu adezivul sub alt nume
        $xml = str_replace('ADEZIV GRESIE 25KG', 'ADEZIV FLEXIBIL CERAMIC C1', $this->xml('X-999'));
        [$invoice] = app(\App\Modules\Invoices\Actions\ImportInvoice::class)->handle((new UblInvoiceParser)->parse($xml));

        $line = $invoice->lines()->where('position', 3)->firstOrFail();
        $this->assertNull($line->order_line_id);
        $this->assertSame([InvoiceLine::ISSUE_UNMATCHED], $line->issues);
        $this->assertSame($order->id, $invoice->order_id);   // dedusă din celelalte linii

        Livewire::test(InvoiceShow::class, ['invoice' => $invoice->id])
            ->set('assign.'.$line->id, (string) $lAdeziv->id)
            ->assertHasNoErrors();

        $line->refresh();
        $this->assertSame($lAdeziv->id, $line->order_line_id);
        $this->assertSame('manual', $line->match_method);
        $this->assertTrue(SupplierProduct::where('supplier_name', 'ADEZIV FLEXIBIL CERAMIC C1')->where('product_id', $lAdeziv->product_id)->exists());
    }

    public function test_pages_render_and_order_shows_invoiced_quantity(): void
    {
        $order = $this->scenario();
        app(\App\Modules\Invoices\Actions\ImportInvoice::class)->handle((new UblInvoiceParser)->parse($this->xml($order->number)));
        $invoice = Invoice::firstOrFail();

        $this->actingAs($this->buyer)->get(route('invoices.index'))->assertOk()->assertSee('DED-F-889911');
        $this->actingAs($this->buyer)->get(route('invoices.show', $invoice->id))->assertOk()->assertSee('Facturat mai mult decât s-a recepționat');
        $this->actingAs($this->buyer)->get(route('orders.show', $order->id))->assertOk()->assertSee('Facturi pe această comandă')->assertSee('peste recepționat');

        $other = $this->createTenantUser(Role::Admin);
        $this->actingAs($other)->get(route('invoices.show', $invoice->id))->assertNotFound();

        $siteManager = $this->createTenantUser(Role::SiteManager, $this->buyer->tenant);
        $this->actingAs($siteManager)->get(route('invoices.index'))->assertForbidden();
    }
}
