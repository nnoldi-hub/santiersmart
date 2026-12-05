<?php

namespace Tests\Feature;

use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Import\OrderImporter;
use App\Modules\Orders\Livewire\Import;
use App\Modules\Orders\Models\ImportBatch;
use App\Modules\Orders\Models\Order;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class OrderImportTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_preview_matches_existing_products_and_flags_errors(): void
    {
        $this->actingAsTenantUser($this->createTenantUser(Role::Procurement));
        $existing = $this->makeProduct('123', 'Ciment 40kg', 'sac');

        $rows = [
            ['123', 'Ciment 40kg', '100', 'SAC', '28,50', '05.12.2026'],
            ['999', 'Produs nou', '1.234,5', 'ml', '', ''],
            ['', 'Fără cantitate', '', 'buc', '', ''],
            ['', '', '', '', '', ''],
        ];
        $mapping = ['code' => 0, 'name' => 1, 'quantity' => 2, 'unit' => 3, 'unit_price' => 4, 'needed_by' => 5, 'notes' => ''];

        $items = app(OrderImporter::class)->preview($rows, $mapping);

        $this->assertCount(3, $items);
        $this->assertSame('match', $items[0]['status']);
        $this->assertSame($existing->id, $items[0]['product_id']);
        $this->assertSame('sac', $items[0]['unit']);
        $this->assertSame(28.5, $items[0]['unit_price']);
        $this->assertSame('2026-12-05', $items[0]['needed_by']);

        $this->assertSame('new', $items[1]['status']);
        $this->assertSame(1234.5, $items[1]['quantity']);
        $this->assertSame('m', $items[1]['unit']);

        $this->assertSame('error', $items[2]['status']);
    }

    public function test_supplier_list_with_codes_in_description_and_section_titles(): void
    {
        $this->actingAsTenantUser($this->createTenantUser(Role::Procurement));
        $existing = $this->makeProduct('2011049', 'Teava cupru 15', 'buc');

        // formatul listelor Dedeman: Nr. Crt. | Descriere | Cantitate | U.M. | Preț | Total
        $rows = [
            [null, 'ELECTRICE', null, null, null, null],
            [null, '(6003856) PREZON; lemn / metal, din otel, M8 x 100 mm', 30, 'buc', 1, 30],
            [null, '(1033895)FRIULSIDER DIBLU; universal din plastic, 12 x 60 mm', 30, 'buc', 1, 30],
            [null, 'SANITARE', null, null, null, null],
            [null, '(2011049) TEAVA; cupru semidur 3 m x 15 mm x 0.7 mm', 14, 'buc', 86, 1204],
            [null, '(5015966) FOLIE; protectie mobilier', 1, 'buc', 37.5, '37.5'],
            [null, null, null, 'buc', null, 0],
            [null, null, null, null, 'Total:', 8596.9],
        ];
        $mapping = ['code' => '', 'name' => 1, 'quantity' => 2, 'unit' => 3, 'unit_price' => 4, 'needed_by' => '', 'notes' => ''];

        $items = app(OrderImporter::class)->preview($rows, $mapping);

        $this->assertCount(4, $items);
        $this->assertSame(['6003856', '1033895', '2011049', '5015966'], array_column($items, 'code'));
        $this->assertSame('PREZON; lemn / metal, din otel, M8 x 100 mm', $items[0]['name']);
        $this->assertSame('Electrice', $items[0]['category']);
        $this->assertSame('Sanitare', $items[2]['category']);
        $this->assertSame('match', $items[2]['status']);
        $this->assertSame($existing->id, $items[2]['product_id']);
        $this->assertNotContains('error', array_column($items, 'status'));
    }

    public function test_import_wizard_creates_order_and_new_products_from_csv(): void
    {
        Storage::fake('local');

        $buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($buyer);
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $this->makeProduct('123', 'Ciment 40kg', 'sac');

        $csv = "Cod;Denumire;Cantitate;UM;Pret unitar\n123;Ciment 40kg;100;sac;28,5\n456;Rigips 12,5mm;200;placa;32\n";
        $file = UploadedFile::fake()->createWithContent('comanda.csv', $csv);

        Livewire::test(Import::class)
            ->set('site_id', (string) $site->id)
            ->set('supplier_id', (string) $supplier->id)
            ->set('file', $file)
            ->call('analyze')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->assertSet('mapping.code', '0')
            ->assertSet('mapping.name', '1')
            ->assertSet('mapping.quantity', '2')
            ->assertSet('mapping.unit', '3')
            ->call('buildPreview')
            ->assertSet('step', 3)
            ->call('import', true)
            ->assertHasNoErrors();

        $order = Order::with('lines.product')->firstOrFail();

        $this->assertSame(OrderStatus::Sent, $order->status);
        $this->assertSame('import', $order->source);
        $this->assertCount(2, $order->lines);
        $this->assertNotNull(Product::where('code', '456')->first());
        $this->assertSame(1, ImportBatch::count());

        // maparea e reținută pentru următorul import de la același furnizor
        $this->assertSame('2', $supplier->fresh()->setting('import.mapping.quantity'));
    }

    public function test_own_upload_endpoint_returns_token_used_by_import_wizard(): void
    {
        Storage::fake('local');

        $buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($buyer);
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();

        $csv = "Cod;Denumire;Cantitate;UM\n123;Ciment 40kg;100;sac\n";

        // tip greșit → refuzat
        $this->postJson(route('uploads.store'), ['kind' => 'excel', 'file' => UploadedFile::fake()->create('poza.jpg', 10)])
            ->assertStatus(422);

        $this->postJson(route('uploads.store'), ['kind' => 'excel', 'file' => UploadedFile::fake()->createWithContent('comanda.csv', $csv)])
            ->assertOk()
            ->assertJsonStructure(['token', 'name']);

        // jetonul (din aceeași sesiune) e transformat în fișier de componentă
        $token = app(\App\Shared\Uploads\UploadStore::class)->put(UploadedFile::fake()->createWithContent('comanda.csv', $csv));
        $this->assertStringStartsWith('ssup:', $token);

        Livewire::test(Import::class)
            ->set('site_id', (string) $site->id)
            ->set('supplier_id', (string) $supplier->id)
            ->set('file', $token)
            ->call('analyze')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->assertSet('originalName', 'comanda.csv');

        // jeton necunoscut → cere din nou fișierul, fără eroare de server
        Livewire::test(Import::class)
            ->set('site_id', (string) $site->id)
            ->set('supplier_id', (string) $supplier->id)
            ->set('file', 'ssup:inexistent')
            ->call('analyze')
            ->assertHasErrors(['file'])
            ->assertSet('step', 1);
    }

    public function test_template_can_be_downloaded(): void
    {
        $this->actingAs($this->createTenantUser(Role::Procurement))
            ->get(route('orders.template'))
            ->assertOk()
            ->assertDownload('model-comanda-sitesupply.xlsx');
    }
}
