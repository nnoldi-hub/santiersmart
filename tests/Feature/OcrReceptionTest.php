<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deliveries\Livewire\ReviewDraft;
use App\Modules\Deliveries\Models\DeliveryDraft;
use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Suppliers\Models\SupplierProduct;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Ocr\AzureDocumentIntelligence;
use App\Shared\Ocr\DocumentExtractor;
use App\Shared\Ocr\ExtractedDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Etapa 3: recepție din poză – încărcare, citire (OCR), propunere, verificare, confirmare.
 */
class OcrReceptionTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['sitesupply.ocr.driver' => 'demo']);

        $this->buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($this->buyer);
    }

    public function test_photo_upload_is_read_and_proposes_quantities(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier(['name' => 'Dedeman']);
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        $rigips = $this->makeProduct('456', 'Rigips 12,5 mm', 'placa');
        $order = $this->makeOrder($site, $supplier, [[$ciment, 100], [$rigips, 200]], $this->buyer);

        $this->actingAs($this->buyer)
            ->post(route('deliveries.drafts.store'), [
                'site_id' => $site->id,
                'photo' => UploadedFile::fake()->create('aviz.jpg', 300, 'image/jpeg'),
            ])
            ->assertRedirect();

        $draft = DeliveryDraft::firstOrFail();

        $this->assertSame(DeliveryDraft::READY, $draft->status);
        $this->assertSame($supplier->id, $draft->supplier_id);        // singurul furnizor cu comenzi deschise
        $this->assertCount(2, $draft->proposal['items']);
        $this->assertSame($order->lines[0]->id, $draft->proposal['items'][0]['order_line_id']);
        $this->assertEquals(50, $draft->proposal['items'][0]['quantity']);   // demo: jumătate din rest
        $this->assertTrue($draft->proposal['items'][1]['low']);              // demo: a doua linie „nesigură”
        Storage::disk('local')->assertExists($draft->file_path);
    }

    public function test_review_screen_confirms_delivery_with_photo(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        $order = $this->makeOrder($site, $supplier, [[$ciment, 100]], $this->buyer);

        $this->post(route('deliveries.drafts.store'), [
            'site_id' => $site->id,
            'photo' => UploadedFile::fake()->create('aviz.jpg', 300, 'image/jpeg'),
        ]);
        $draft = DeliveryDraft::firstOrFail();

        Livewire::test(ReviewDraft::class, ['draft' => $draft->id])
            ->assertSet('supplier_id', (string) $supplier->id)
            ->assertSet('quantities.'.$order->lines[0]->id, '50')
            ->set('number', 'AV-777')
            ->set('quantities.'.$order->lines[0]->id, '48')        // omul corectează citirea
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('sites.show', $site->id));

        $note = DeliveryNote::firstOrFail();
        $this->assertSame('AV-777', $note->number);
        $this->assertSame($draft->file_path, $note->attachment_path);
        $this->assertEquals(48, $order->lines[0]->fresh()->deliveredQuantity());
        $this->assertSame(OrderStatus::Partial, $order->fresh()->status);
        $this->assertSame(DeliveryDraft::CONFIRMED, $draft->fresh()->status);
    }

    public function test_unrecognized_row_assigned_manually_is_learned(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        $order = $this->makeOrder($site, $supplier, [[$ciment, 100]], $this->buyer);

        $this->app->instance(DocumentExtractor::class, new class implements DocumentExtractor
        {
            public function extract(string $path, array $context = []): ExtractedDocument
            {
                return new ExtractedDocument(number: 'X-1', date: today()->toDateString(), items: [
                    ['code' => 'HOLC-40', 'description' => 'LIANT HIDRAULIC HOLCIM', 'quantity' => 30.0, 'unit' => 'SAC', 'confidence' => 0.99],
                ], driver: 'azure');
            }

            public function name(): string
            {
                return 'Test';
            }

            public function isEnabled(): bool
            {
                return true;
            }
        });

        $this->post(route('deliveries.drafts.store'), [
            'site_id' => $site->id,
            'photo' => UploadedFile::fake()->create('aviz.jpg', 300, 'image/jpeg'),
        ]);
        $draft = DeliveryDraft::firstOrFail();
        $this->assertNull($draft->proposal['items'][0]['order_line_id']);

        $lineId = $order->lines[0]->id;

        Livewire::test(ReviewDraft::class, ['draft' => $draft->id])
            ->set('assignments.0', (string) $lineId)
            ->assertSet('quantities.'.$lineId, '30')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(SupplierProduct::where('supplier_id', $supplier->id)->where('supplier_code', 'HOLC-40')->where('product_id', $ciment->id)->exists());
        $this->assertEquals(30, $order->lines[0]->fresh()->deliveredQuantity());
    }

    public function test_note_without_order_finds_supplier_and_prefills_unordered_goods(): void
    {
        $site = $this->makeSite();
        $dedeman = $this->makeSupplier(['name' => 'Dedeman', 'cui' => 'RO2816464']);   // fără nicio comandă
        $cutter = $this->makeProduct('1075208', 'Set lame cutter', 'set');

        $this->app->instance(DocumentExtractor::class, new class implements DocumentExtractor
        {
            public function extract(string $path, array $context = []): ExtractedDocument
            {
                return new ExtractedDocument(supplierName: 'DEDEMAN SRL', supplierTaxId: '2816464', number: '9710227', date: today()->toDateString(), items: [
                    ['code' => '1075208', 'description' => 'SET 10 LAME CUTTER', 'quantity' => 20.0, 'unit' => 'SET', 'confidence' => 0.95],
                    ['code' => '7034137', 'description' => 'FOLIE POLIETILENA [LIPSĂ]', 'quantity' => 0.0, 'unit' => 'KG', 'confidence' => 0.6],
                    ['code' => '6025878', 'description' => 'POLISTIREN EPS80 [corectat de mână: 55 în loc de 96]', 'quantity' => 55.0, 'unit' => 'M2', 'confidence' => 0.6],
                ], driver: 'claude');
            }

            public function name(): string
            {
                return 'Test';
            }

            public function isEnabled(): bool
            {
                return true;
            }
        });

        $this->post(route('deliveries.drafts.store'), [
            'site_id' => $site->id,
            'photo' => UploadedFile::fake()->create('aviz.jpg', 300, 'image/jpeg'),
        ]);
        $draft = DeliveryDraft::firstOrFail();

        Livewire::test(ReviewDraft::class, ['draft' => $draft->id])
            ->assertSet('supplier_id', (string) $dedeman->id)          // găsit după CUI, deși nu are comenzi
            ->assertCount('extra', 2)                                     // rândul „LIPSĂ” (0) e sărit
            ->assertSet('extra.0.product_id', (string) $cutter->id)       // găsit în catalog după cod
            ->assertSet('extra.0.quantity', '20')
            ->assertSet('extra.1.name', 'POLISTIREN EPS80')
            ->assertSet('extra.1.quantity', '55')
            ->call('save')
            ->assertHasNoErrors();

        $order = \App\Modules\Orders\Models\Order::where('source', 'aviz')->firstOrFail();
        $this->assertCount(2, $order->lines);
    }

    public function test_offline_queue_endpoint_returns_json(): void
    {
        $site = $this->makeSite();

        $this->postJson(route('deliveries.drafts.store'), [
            'site_id' => $site->id,
            'photo' => UploadedFile::fake()->create('aviz.jpg', 300, 'image/jpeg'),
        ])->assertCreated()->assertJsonStructure(['id', 'url']);

        $this->postJson(route('deliveries.drafts.store'), ['site_id' => $site->id])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
    }

    public function test_extraction_failure_marks_draft_and_allows_manual_entry(): void
    {
        $site = $this->makeSite();

        $this->app->instance(DocumentExtractor::class, new class implements DocumentExtractor
        {
            public function extract(string $path, array $context = []): ExtractedDocument
            {
                throw new \RuntimeException('Serviciu indisponibil');
            }

            public function name(): string
            {
                return 'Test';
            }

            public function isEnabled(): bool
            {
                return true;
            }
        });

        $this->post(route('deliveries.drafts.store'), [
            'site_id' => $site->id,
            'photo' => UploadedFile::fake()->create('aviz.jpg', 300, 'image/jpeg'),
        ]);

        $draft = DeliveryDraft::firstOrFail();
        $this->assertSame(DeliveryDraft::FAILED, $draft->status);
        $this->assertStringContainsString('indisponibil', $draft->error);

        $this->get(route('deliveries.drafts.show', $draft->id))->assertOk()->assertSee('nu a putut fi citit');
    }

    public function test_azure_response_is_parsed(): void
    {
        Http::fake([
            'di.test/op/*' => Http::sequence()
                ->push(['status' => 'running'])
                ->push(['status' => 'succeeded', 'analyzeResult' => [
                    'pages' => [['pageNumber' => 1]],
                    'documents' => [['fields' => [
                        'VendorName' => ['valueString' => 'DEDEMAN SRL', 'confidence' => 0.95],
                        'VendorTaxId' => ['valueString' => 'RO2816464'],
                        'InvoiceId' => ['valueString' => '4501234', 'confidence' => 0.91],
                        'InvoiceDate' => ['valueDate' => '2026-12-02', 'confidence' => 0.9],
                        'Items' => ['valueArray' => [
                            ['confidence' => 0.93, 'valueObject' => [
                                'ProductCode' => ['valueString' => '1005234'],
                                'Description' => ['valueString' => "CIMENT PORTLAND\n40KG"],
                                'Quantity' => ['valueNumber' => 50],
                                'Unit' => ['valueString' => 'SAC'],
                            ]],
                        ]],
                    ]]],
                ]]),
            'di.test/documentintelligence/*' => Http::response('', 202, ['Operation-Location' => 'https://di.test/op/1']),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'aviz').'.jpg';
        file_put_contents($path, 'fake-image');

        $doc = (new AzureDocumentIntelligence('https://di.test', 'secret', pollSeconds: 0))->extract($path);

        $this->assertSame('DEDEMAN SRL', $doc->supplierName);
        $this->assertSame('4501234', $doc->number);
        $this->assertSame('2026-12-02', $doc->date);
        $this->assertSame('1005234', $doc->items[0]['code']);
        $this->assertSame('CIMENT PORTLAND 40KG', $doc->items[0]['description']);
        $this->assertSame(50.0, $doc->items[0]['quantity']);
        $this->assertSame(1, $doc->pages);

        Http::assertSent(fn ($request) => $request->hasHeader('Ocp-Apim-Subscription-Key', 'secret')
            && str_contains($request->url(), 'prebuilt-invoice:analyze'));
    }

    public function test_drafts_are_isolated_between_companies(): void
    {
        $site = $this->makeSite();
        $this->post(route('deliveries.drafts.store'), [
            'site_id' => $site->id,
            'photo' => UploadedFile::fake()->create('aviz.jpg', 300, 'image/jpeg'),
        ]);
        $draft = DeliveryDraft::firstOrFail();

        $other = $this->createTenantUser(Role::Admin);
        $this->actingAs($other)->get(route('deliveries.drafts.show', $draft->id))->assertNotFound();
        $this->actingAs($other)->get(route('deliveries.drafts.file', $draft->id))->assertNotFound();
    }

    public function test_capture_page_renders(): void
    {
        $this->makeSite();
        $this->actingAs($this->buyer)->get(route('deliveries.capture'))->assertOk()->assertSee('Fotografiază avizul');
    }
}
