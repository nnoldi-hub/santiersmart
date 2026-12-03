<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Orders\Actions\ConfirmOrder;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Orders\Import\ConfirmationImporter;
use App\Modules\Orders\Livewire\ConfirmationImport;
use App\Modules\Orders\Livewire\Show as OrderShow;
use App\Modules\Suppliers\Matching\MatchResult;
use App\Modules\Suppliers\Matching\ProductMatcher;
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
 * Etapa 2: catalog de echivalențe, potrivire în trepte, confirmări furnizor, riscuri.
 */
class ConfirmationTest extends TestCase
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

    public function test_matcher_works_in_steps(): void
    {
        $supplier = $this->makeSupplier(['name' => 'Dedeman']);
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        $rigips = $this->makeProduct('456', 'Rigips 12,5 mm', 'placa');
        $adeziv = $this->makeProduct('789', 'Adeziv gresie 25kg', 'sac');

        SupplierProduct::create(['supplier_id' => $supplier->id, 'product_id' => $ciment->id, 'supplier_code' => 'D-1', 'ean' => '5941234000017', 'conversion_factor' => 1]);

        $m = new ProductMatcher;

        $this->assertSame([$ciment->id, MatchResult::EAN], $this->pair($m->match($supplier, 'x', '5941234000017', null)));
        $this->assertSame([$ciment->id, MatchResult::SUPPLIER_CODE], $this->pair($m->match($supplier, 'd-1', null, null)));
        $this->assertSame([$rigips->id, MatchResult::INTERNAL_CODE], $this->pair($m->match($supplier, '456', null, null)));
        $this->assertSame([$ciment->id, MatchResult::NAME], $this->pair($m->match($supplier, null, null, 'CIMENT 40KG')));
        $this->assertSame([$adeziv->id, MatchResult::SIMILAR], $this->pair($m->match($supplier, null, null, 'Adeziv gresie 25 kg flexibil')));
        $this->assertFalse($m->match($supplier, '000', null, 'Ceva complet diferit')->found());

        // restrângere la produsele comenzii
        $this->assertFalse($m->match($supplier, '456', null, null, [$ciment->id])->found());
    }

    public function test_learned_equivalence_is_used_next_time(): void
    {
        $supplier = $this->makeSupplier();
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');

        $m = new ProductMatcher;
        $this->assertFalse($m->match($supplier, 'XYZ-77', null, 'CIM PORTL HOLCIM')->isCertain());

        $m->learn($supplier, $ciment->id, 'XYZ-77', null, 'CIM PORTL HOLCIM');

        $result = (new ProductMatcher)->match($supplier, 'XYZ-77', null, null);
        $this->assertSame([$ciment->id, MatchResult::SUPPLIER_CODE], $this->pair($result));
    }

    public function test_manual_confirmation_sets_status_dates_and_risks(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $a = $this->makeProduct('1', 'Ciment', 'sac');
        $b = $this->makeProduct('2', 'Rigips', 'placa');
        $c = $this->makeProduct('3', 'Adeziv', 'sac');

        $order = $this->makeOrder($site, $supplier, [
            [$a, 100, null, today()->addDays(5)->toDateString()],
            [$b, 200, null, today()->addDays(5)->toDateString()],
            [$c, 50, null, today()->addDays(2)->toDateString()],
        ], $this->buyer);
        [$la, $lb, $lc] = $order->lines;

        Livewire::test(OrderShow::class, ['order' => $order->id])
            ->call('openConfirm')
            ->set("confirmRows.{$la->id}.quantity", '100')
            ->set("confirmRows.{$la->id}.date", today()->addDays(3)->toDateString())
            ->set("confirmRows.{$lb->id}.quantity", '120')
            ->set("confirmRows.{$lc->id}.quantity", '50')
            ->set("confirmRows.{$lc->id}.date", today()->addDays(6)->toDateString())
            ->call('saveConfirmation')
            ->assertHasNoErrors();

        $la->refresh();
        $lb->refresh();
        $lc->refresh();

        $this->assertSame(ConfirmationStatus::Confirmed, $la->confirmation_status);
        $this->assertFalse($la->hasDateRisk());
        $this->assertSame(ConfirmationStatus::Partial, $lb->confirmation_status);
        $this->assertTrue($lb->isShortConfirmed());
        $this->assertTrue($lc->hasDateRisk());
        $this->assertSame(4, $lc->riskDays());

        $this->actingAs($this->buyer)->get(route('orders.show', $order->id))->assertOk()->assertSee('Riscuri pe această comandă');
        $this->actingAs($this->buyer)->get(route('dashboard'))->assertOk()->assertSee('Riscuri de întârziere');
    }

    public function test_date_only_confirmation_counts_as_fully_confirmed(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $a = $this->makeProduct('1', 'Ciment', 'sac');
        $order = $this->makeOrder($site, $supplier, [[$a, 100]], $this->buyer);

        app(ConfirmOrder::class)->handle($order, [
            ['order_line_id' => $order->lines[0]->id, 'delivery_date' => '2026-12-05'],
        ], $this->buyer);

        $line = $order->lines[0]->fresh();
        $this->assertSame(ConfirmationStatus::Confirmed, $line->confirmation_status);
        $this->assertEquals(100, (float) $line->confirmed_quantity);
        $this->assertSame('2026-12-05', $line->confirmed_date->toDateString());
    }

    public function test_confirmation_preview_converts_supplier_units(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $var = $this->makeProduct('1003', 'Var hidratat 20kg', 'sac');
        SupplierProduct::create(['supplier_id' => $supplier->id, 'product_id' => $var->id, 'supplier_code' => 'V-20',
            'supplier_unit' => 'palet', 'conversion_factor' => 48]);

        $order = $this->makeOrder($site, $supplier, [[$var, 96]], $this->buyer);

        $items = app(ConfirmationImporter::class)->preview($order, [['V-20', '', 'Var', '2', 'palet', '05.12.2026']],
            ['code' => 0, 'ean' => 1, 'name' => 2, 'quantity' => 3, 'unit' => 4, 'delivery_date' => 5]);

        $this->assertSame('match', $items[0]['status']);
        $this->assertSame($order->lines[0]->id, $items[0]['order_line_id']);
        $this->assertEquals(96, $items[0]['quantity']);
        $this->assertSame('2026-12-05', $items[0]['delivery_date']);
    }

    public function test_confirmation_import_wizard_matches_and_learns(): void
    {
        Storage::fake('local');

        $site = $this->makeSite();
        $supplier = $this->makeSupplier(['name' => 'Dedeman']);
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        $rigips = $this->makeProduct('456', 'Rigips 12,5 mm', 'placa');
        SupplierProduct::create(['supplier_id' => $supplier->id, 'product_id' => $ciment->id, 'supplier_code' => '1005234', 'conversion_factor' => 1]);

        $order = $this->makeOrder($site, $supplier, [[$ciment, 100], [$rigips, 200]], $this->buyer);
        [$lc, $lr] = $order->lines;

        $csv = "Cod articol;Denumire;Termen livrare\n1005234;CIMENT PORTLAND 40KG;05.12.2026\n7777;PLACA GIPS CARTON;06.12.2026\n";
        $file = UploadedFile::fake()->createWithContent('confirmare.csv', $csv);

        $component = Livewire::test(ConfirmationImport::class, ['order' => $order->id])
            ->set('file', $file)
            ->call('analyze')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->assertSet('mapping.code', '0')
            ->assertSet('mapping.delivery_date', '2')
            ->call('buildPreview')
            ->assertSet('step', 3)
            ->assertSet('choices.0', (string) $lc->id);

        // al doilea rând nu se potrivește sigur → utilizatorul alege linia de rigips
        $component->set('choices.1', (string) $lr->id)
            ->call('apply')
            ->assertHasNoErrors();

        $this->assertSame('2026-12-05', $lc->fresh()->confirmed_date->toDateString());
        $this->assertSame('2026-12-06', $lr->fresh()->confirmed_date->toDateString());
        $this->assertSame(ConfirmationStatus::Confirmed, $lr->fresh()->confirmation_status);

        // echivalența aleasă manual a fost învățată
        $this->assertTrue(SupplierProduct::where('supplier_id', $supplier->id)->where('supplier_code', '7777')->where('product_id', $rigips->id)->exists());
    }

    public function test_supplier_catalog_page_and_isolation(): void
    {
        $supplier = $this->makeSupplier(['name' => 'Dedeman']);
        $ciment = $this->makeProduct('123', 'Ciment 40 kg', 'sac');
        SupplierProduct::create(['supplier_id' => $supplier->id, 'product_id' => $ciment->id, 'supplier_code' => 'SECRET-1', 'conversion_factor' => 1]);

        $this->actingAs($this->buyer)->get(route('suppliers.show', $supplier->id))->assertOk()->assertSee('SECRET-1');

        $other = $this->createTenantUser(Role::Admin);
        $this->actingAs($other)->get(route('suppliers.show', $supplier->id))->assertNotFound();
    }

    /** @return array{0: ?int, 1: ?string} */
    private function pair(MatchResult $r): array
    {
        return [$r->productId, $r->method];
    }
}
