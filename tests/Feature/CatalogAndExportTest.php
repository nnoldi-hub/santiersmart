<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Livewire\ProductImport;
use App\Modules\Catalog\Livewire\Products;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Livewire\Form as OrderForm;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Baza de materiale (căutare, sortare, import / export) și exportul comenzilor (Excel / PDF).
 */
class CatalogAndExportTest extends TestCase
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

    public function test_products_can_be_searched_filtered_and_sorted(): void
    {
        Product::create(['code' => 'A1', 'name' => 'Ciment 40 kg', 'unit' => 'sac', 'category' => 'Lianți', 'reference_price' => 28.5, 'is_active' => true]);
        Product::create(['code' => 'B2', 'name' => 'Adeziv gresie', 'unit' => 'sac', 'category' => 'Adezivi', 'reference_price' => 41.9, 'is_active' => true]);
        Product::create(['code' => 'C3', 'name' => 'Rigips 12,5', 'unit' => 'placa', 'category' => 'Gips-carton', 'reference_price' => 32, 'is_active' => true]);
        Product::create(['code' => 'D4', 'name' => 'Ciment vechi', 'unit' => 'sac', 'category' => 'Lianți', 'is_active' => false]);

        Livewire::test(Products::class)
            ->assertSeeInOrder(['Adeziv gresie', 'Ciment 40 kg', 'Rigips 12,5'])
            ->assertDontSee('Ciment vechi')                                    // inactivele sunt ascunse implicit
            ->call('sortBy', 'reference_price')                               // preț descrescător
            ->assertSeeInOrder(['Adeziv gresie', 'Rigips 12,5', 'Ciment 40 kg'])
            ->set('search', 'ciment')
            ->assertSee('Ciment 40 kg')
            ->assertDontSee('Rigips 12,5')
            ->set('search', '')
            ->set('category', 'Gips-carton')
            ->assertSee('Rigips 12,5')
            ->assertDontSee('Adeziv gresie')
            ->set('category', '')
            ->set('status', 'toate')
            ->assertSee('Ciment vechi');
    }

    public function test_product_can_be_created_with_reference_price(): void
    {
        Livewire::test(Products::class)
            ->call('create')
            ->set('form.name', 'Glet finisaj 20 kg')
            ->set('form.code', 'G-20')
            ->set('form.unit', 'sac')
            ->set('form.category', 'Finisaje')
            ->set('form.reference_price', '52')
            ->call('save')
            ->assertHasNoErrors();

        $p = Product::where('code', 'G-20')->firstOrFail();
        $this->assertEquals(52, (float) $p->reference_price);
        $this->assertSame('Finisaje', $p->category);
    }

    public function test_reference_price_fills_order_line(): void
    {
        $site = $this->makeSite();
        $p = Product::create(['code' => 'A1', 'name' => 'Ciment', 'unit' => 'sac', 'reference_price' => 28.5, 'is_active' => true]);

        Livewire::test(OrderForm::class)
            ->set('site_id', (string) $site->id)
            ->set('lines.0.product_id', (string) $p->id)
            ->assertSet('lines.0.unit', 'sac')
            ->assertSet('lines.0.unit_price', '28.5');
    }

    public function test_products_import_creates_and_updates(): void
    {
        Storage::fake('local');
        Product::create(['code' => '123', 'name' => 'Ciment', 'unit' => 'sac', 'reference_price' => 25, 'is_active' => true]);

        $csv = "Cod;Denumire;Categorie;UM;Pret\n123;Ciment 40 kg;Lianti;sac;28,50\n900;Polistiren 10 cm;Izolatii;mp;24\n";

        Livewire::test(ProductImport::class)
            ->set('file', UploadedFile::fake()->createWithContent('materiale.csv', $csv))
            ->call('analyze')
            ->assertHasNoErrors()
            ->assertSet('mapping.code', '0')
            ->assertSet('mapping.name', '1')
            ->assertSet('mapping.category', '2')
            ->assertSet('mapping.unit', '3')
            ->assertSet('mapping.reference_price', '4')
            ->call('buildPreview')
            ->assertSet('step', 3)
            ->call('import')
            ->assertHasNoErrors();

        $ciment = Product::where('code', '123')->firstOrFail();
        $this->assertSame('Ciment 40 kg', $ciment->name);
        $this->assertEquals(28.5, (float) $ciment->reference_price);
        $this->assertSame('mp', Product::where('code', '900')->firstOrFail()->unit->value);
        $this->assertSame(2, Product::count());
    }

    public function test_products_export_downloads_excel(): void
    {
        Product::create(['code' => 'A1', 'name' => 'Ciment', 'unit' => 'sac', 'is_active' => true]);

        $this->actingAs($this->buyer)
            ->get(route('products.export'))
            ->assertOk()
            ->assertDownload('materiale-'.now()->format('Y-m-d').'.xlsx');

        $this->actingAs($this->buyer)->get(route('products.import'))->assertOk();
    }

    public function test_order_can_be_exported_to_excel_and_pdf(): void
    {
        $site = $this->makeSite(['address' => 'Bd. Iuliu Maniu 200', 'city' => 'București']);
        $supplier = $this->makeSupplier(['name' => 'Dedeman']);
        $p = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        $order = $this->makeOrder($site, $supplier, [[$p, 100, 28.5, today()->addDays(5)->toDateString()]], $this->buyer);

        $this->actingAs($this->buyer)
            ->get(route('orders.export', [$order->id, 'xlsx']))
            ->assertOk()
            ->assertDownload('comanda-'.$order->number.'.xlsx');

        $pdf = $this->actingAs($this->buyer)->get(route('orders.export', [$order->id, 'pdf']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('comanda-'.$order->number.'.pdf', (string) $pdf->headers->get('content-disposition'));

        // altă firmă nu poate exporta comanda
        $other = $this->createTenantUser(Role::Admin);
        $this->actingAs($other)->get(route('orders.export', [$order->id, 'pdf']))->assertNotFound();
    }
}
