<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Inventory\Actions\StockService;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Sites\Models\Site;
use App\Modules\Sites\Models\SiteRequirement;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Livewire\Company\Settings;
use App\Modules\Tenancy\Livewire\ModuleSuggestion;
use App\Modules\Tenancy\Models\ModuleSuggestionEvent;
use App\Modules\Tenancy\Suggestions\ModuleSuggestions;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ModuleSuggestionsTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($this->admin);
    }

    private function tenant()
    {
        return app(CurrentTenant::class)->get()->fresh();
    }

    private function current(?User $user = null): ?array
    {
        Cache::flush();

        return app(ModuleSuggestions::class)->current($this->tenant(), $user ?? $this->admin);
    }

    /** Șantier cu necesar 100 de saci, din care s-au recepționat 120 (20 peste necesar). */
    private function overReceived(): Site
    {
        $site = $this->makeSite(['name' => 'Bloc Militari']);
        $supplier = $this->makeSupplier();
        $adeziv = $this->makeProduct('AD1', 'Adeziv C2', 'sac');
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $adeziv->id, 'quantity' => 100, 'unit' => 'sac']);
        $order = $this->makeOrder($site, $supplier, [[$adeziv, 120]], $this->admin);
        $this->receive($site, $supplier, [$order->lines[0]->id => 120]);

        return $site;
    }

    private function receive(Site $site, Supplier $supplier, array $lines): void
    {
        app(RecordDelivery::class)->handle(['site_id' => $site->id, 'supplier_id' => $supplier->id,
            'number' => 'AV'.fake()->unique()->numberBetween(1, 99999), 'delivery_date' => today()->toDateString()], $lines, $this->admin);
    }

    public function test_nothing_is_suggested_before_the_first_reception(): void
    {
        $site = $this->makeSite();
        $this->makeOrder($site, $this->makeSupplier(), [[$this->makeProduct('X', 'Ciment', 'sac'), 10]], $this->admin);

        $this->assertNull($this->current());
    }

    public function test_stock_is_suggested_with_the_real_numbers_and_accept_turns_it_on(): void
    {
        $site = $this->overReceived();

        $suggestion = $this->current();
        $this->assertSame('stoc', $suggestion['module']);
        $this->assertStringContainsString('Bloc Militari', $suggestion['message']);
        $this->assertStringContainsString('20 sac de Adeziv C2 peste necesar', $suggestion['message']);
        $this->assertStringContainsString('par să fi rămas', $suggestion['message']);   // dedus, nu numărat
        $this->assertDatabaseHas('module_suggestion_events', ['module' => 'stoc', 'event' => ModuleSuggestionEvent::SHOWN]);

        Cache::flush();
        Livewire::withoutLazyLoading()->test(ModuleSuggestion::class)
            ->assertSee('Vrei să știi ce a rămas pe fiecare șantier?')
            ->call('accept', 'stoc')
            ->assertRedirect(route('sites.show', ['site' => $site->id, 'tab' => 'stoc']));

        $this->assertTrue((bool) $this->tenant()->setting('modules.stoc'));
        $this->assertDatabaseHas('module_suggestion_events', ['module' => 'stoc', 'event' => ModuleSuggestionEvent::ACCEPTED]);
        // după un răspuns: liniște o săptămână
        $this->assertNull($this->current());
    }

    public function test_shown_is_logged_once_per_round(): void
    {
        $this->overReceived();
        $this->current();
        $this->current();

        $this->assertSame(1, ModuleSuggestionEvent::query()->where('event', ModuleSuggestionEvent::SHOWN)->count());
    }

    public function test_later_comes_back_after_two_weeks_only_if_the_reason_still_exists(): void
    {
        $this->overReceived();
        app(ModuleSuggestions::class)->later($this->tenant(), $this->admin, 'stoc');

        $this->assertNull($this->current());
        $this->travel(10)->days();
        $this->assertNull($this->current());
        $this->travel(5)->days();
        $this->assertSame('stoc', $this->current()['module']);
    }

    public function test_declined_is_never_suggested_again_but_stays_in_settings(): void
    {
        $this->overReceived();
        app(ModuleSuggestions::class)->decline($this->tenant(), $this->admin, 'stoc');

        $this->travel(60)->days();
        $this->assertNotSame('stoc', $this->current()['module'] ?? null);

        Livewire::test(Settings::class)->set('modules.stoc', true);
        $this->assertTrue((bool) $this->tenant()->setting('modules.stoc'));
    }

    public function test_procurement_can_only_propose_and_admins_are_notified(): void
    {
        $this->overReceived();
        $buyer = $this->createTenantUser(Role::Procurement, $this->admin->tenant);
        $this->actingAsTenantUser($buyer);
        Cache::flush();

        Livewire::withoutLazyLoading()->test(ModuleSuggestion::class)
            ->assertSee('Propune administratorului')
            ->assertDontSee('Nu mă interesează')
            ->call('propose', 'stoc')
            ->assertSee('Am trimis propunerea administratorului');

        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertStringContainsString('Stoc și consum', $this->admin->notifications()->first()->data['title']);
        $this->assertNull($this->current($buyer));                       // nu mai insistă la cel care a propus
        $this->assertSame($buyer->name, $this->current($this->admin)['proposed_by']);

        Livewire::withoutLazyLoading()->test(ModuleSuggestion::class)->call('accept', 'stoc')->assertForbidden();
    }

    public function test_site_managers_and_accounting_never_see_suggestions(): void
    {
        $this->overReceived();

        foreach ([Role::SiteManager, Role::Accounting, Role::Viewer] as $role) {
            $this->assertNull($this->current($this->createTenantUser($role, $this->admin->tenant)));
        }
    }

    public function test_company_switch_and_installation_switch_turn_suggestions_off(): void
    {
        $this->overReceived();

        Livewire::test(Settings::class)->set('suggestions', false);
        $this->assertNull($this->current());

        Livewire::test(Settings::class)->set('suggestions', true);
        $this->assertNotNull($this->current());

        config(['sitesupply.module_suggestions.enabled' => false]);
        $this->assertNull($this->current());
        $this->get(route('company.settings'))->assertOk()->assertDontSee('Sugestii de module pe dashboard');
    }

    public function test_quotes_are_suggested_after_repeated_orders_from_one_supplier(): void
    {
        $site = $this->makeSite();
        $dedeman = $this->makeSupplier(['name' => 'Dedeman']);
        $adeziv = $this->makeProduct('AD1', 'Adeziv C2', 'sac');
        foreach ([1, 2, 3] as $i) {
            $order = $this->makeOrder($site, $dedeman, [[$adeziv, 40, 30]], $this->admin);   // 3 × 1.200 lei
        }
        $this->receive($site, $dedeman, [$order->lines[0]->id => 40]);
        $this->tenant()->putSetting('modules.stoc', true);   // stocul e deja pornit: urmează ofertele

        $suggestion = $this->current();
        $this->assertSame('oferte', $suggestion['module']);
        $this->assertStringContainsString('Adeziv C2 de 3 ori', $suggestion['message']);
        $this->assertStringContainsString('doar de la Dedeman', $suggestion['message']);
        $this->assertSame(route('quotes.create'), $suggestion['url']);
    }

    public function test_quotes_are_not_suggested_for_small_values_or_several_suppliers(): void
    {
        $site = $this->makeSite();
        $a = $this->makeSupplier();
        $b = $this->makeSupplier();
        $surub = $this->makeProduct('S1', 'Șurub', 'buc');
        $order = $this->makeOrder($site, $a, [[$surub, 10, 1]], $this->admin);
        $this->makeOrder($site, $a, [[$surub, 10, 1]], $this->admin);
        $this->makeOrder($site, $b, [[$surub, 10, 1]], $this->admin);
        $this->receive($site, $a, [$order->lines[0]->id => 10]);
        $this->tenant()->putSetting('modules.stoc', true);

        $this->assertNull($this->current());
    }

    public function test_transfers_need_stock_and_a_site_that_still_has_to_order(): void
    {
        $militari = $this->overReceived();
        $otopeni = $this->makeSite(['name' => 'Vila Otopeni']);
        $adeziv = Product::query()->where('code', 'AD1')->first();
        SiteRequirement::create(['site_id' => $otopeni->id, 'product_id' => $adeziv->id, 'quantity' => 30, 'unit' => 'sac']);

        // fără stoc pornit, mutările nu se sugerează (întâi stocul)
        $this->assertSame('stoc', $this->current()['module']);

        $this->tenant()->putSetting('modules.stoc', true);
        $suggestion = $this->current();
        $this->assertSame('transferuri', $suggestion['module']);
        $this->assertStringContainsString('După aplicație, pe Bloc Militari ar mai fi 120 sac de Adeziv C2', $suggestion['message']);
        $this->assertStringContainsString('Confirmă întâi', $suggestion['message']);
        $this->assertStringContainsString('Vila Otopeni mai are de comandat 30 sac', $suggestion['message']);
        $this->assertSame(route('sites.show', ['site' => $militari->id, 'tab' => 'stoc']), $suggestion['url']);
    }

    public function test_returns_are_suggested_for_a_finished_site_with_stock_left(): void
    {
        $site = $this->overReceived();
        $tenant = $this->tenant();
        $tenant->putSetting('modules.stoc', true);
        $tenant->putSetting('suggestions.modules.transferuri', ['status' => 'refuzat']);
        $site->update(['status' => 'finalizat']);

        $suggestion = $this->current();
        $this->assertSame('retur_inventar', $suggestion['module']);
        $this->assertStringContainsString('Bloc Militari e finalizat', $suggestion['message']);
    }

    public function test_urgent_deadline_wins_then_higher_value(): void
    {
        $soon = ['value' => 100.0, 'due' => today()->addDays(5)->toDateString(), 'module' => 'transferuri'];
        $big = ['value' => 900.0, 'due' => null, 'module' => 'oferte'];
        $small = ['value' => 50.0, 'due' => null, 'module' => 'stoc'];
        $far = ['value' => 10.0, 'due' => today()->addDays(40)->toDateString(), 'module' => 'retur_inventar'];

        $this->assertSame(['transferuri', 'oferte', 'stoc', 'retur_inventar'],
            ModuleSuggestions::rank(collect([$small, $far, $big, $soon]))->pluck('module')->all());
    }

    public function test_after_turning_a_module_on_the_next_suggestion_waits_two_weeks(): void
    {
        $site = $this->overReceived();
        $dedeman = $this->makeSupplier(['name' => 'Dedeman']);
        $bca = $this->makeProduct('B1', 'BCA 25', 'buc');
        foreach ([1, 2, 3] as $i) {
            $this->makeOrder($site, $dedeman, [[$bca, 200, 10]], $this->admin);
        }

        app(ModuleSuggestions::class)->accept($this->tenant(), $this->admin, 'stoc');

        $this->travel(8)->days();
        $this->assertNull($this->current());          // o săptămână n-ar fi fost destul după o pornire
        $this->travel(7)->days();
        $this->assertSame('oferte', $this->current()['module']);   // după 15 zile: următorul motiv
    }

    public function test_usage_is_measured_by_real_documents_not_clicks(): void
    {
        $site = $this->overReceived();
        $suggestions = app(ModuleSuggestions::class);
        $suggestions->accept($this->tenant(), $this->admin, 'stoc');

        $this->assertSame('in_curs', $suggestions->usage()->first()['status']);

        $key = Product::query()->where('code', 'AD1')->value('id').'|sac';
        $this->travel(3)->days();
        app(StockService::class)
            ->issue(StockMovement::CONSUM, $site, [$key => 10], ['moved_on' => today()->toDateString()], $this->admin);

        $usage = $suggestions->usage()->first();
        $this->assertSame('folosit', $usage['status']);
        $this->assertTrue($usage['used_at']->isToday());
    }

    public function test_turned_on_but_never_used_is_reported_after_14_days(): void
    {
        $this->overReceived();
        $suggestions = app(ModuleSuggestions::class);
        $suggestions->accept($this->tenant(), $this->admin, 'stoc');
        $this->travel(15)->days();

        $this->assertSame('nefolosit', $suggestions->usage()->first()['status']);
        $this->get(route('company.settings'))->assertOk()->assertSee('nefolosit în primele 14 zile');
    }

    public function test_generic_materials_are_never_used_as_a_reason(): void
    {
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $diverse = $this->makeProduct('D1', 'Diverse', 'buc');
        SiteRequirement::create(['site_id' => $site->id, 'product_id' => $diverse->id, 'quantity' => 1, 'unit' => 'buc']);
        $order = $this->makeOrder($site, $supplier, [[$diverse, 50]], $this->admin);
        $this->receive($site, $supplier, [$order->lines[0]->id => 50]);

        $this->assertNull($this->current());
    }

    public function test_transfers_match_only_the_same_catalog_material_and_unit(): void
    {
        $this->overReceived();                                   // Adeziv C2, în sac, pe Bloc Militari
        $otopeni = $this->makeSite(['name' => 'Vila Otopeni']);
        $altAdeziv = $this->makeProduct('AD2', 'Adeziv C2 gresie', 'sac');   // alt material din catalog
        $acelasiInKg = Product::query()->where('code', 'AD1')->first();
        SiteRequirement::create(['site_id' => $otopeni->id, 'product_id' => $altAdeziv->id, 'quantity' => 30, 'unit' => 'sac']);
        SiteRequirement::create(['site_id' => $otopeni->id, 'product_id' => $acelasiInKg->id, 'quantity' => 500, 'unit' => 'kg']);
        $this->tenant()->putSetting('modules.stoc', true);

        $this->assertNotSame('transferuri', $this->current()['module'] ?? null);
    }

    public function test_dashboard_shows_the_card_for_admins(): void
    {
        $this->overReceived();
        $this->current();   // cardul se încarcă după pagină; aici îl „afișăm” direct, ca să apară în istoric
        Cache::flush();

        $this->get(route('dashboard'))->assertOk()->assertSeeLivewire('tenancy.module-suggestion');
        $this->get(route('company.settings'))->assertOk()->assertSee('Sugestii de module pe dashboard')->assertSee('afișată');
    }
}
