<?php

namespace Tests\Feature;

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Platform\DemoCompany;
use App\Shared\Platform\PlatformIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.11: firma demo pentru prezentări și starea firmelor în Platformă. */
class DemoCompanyTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sitesupply.platform.admins' => 'noldi@exemplu.test']);
        $this->actingAsTenantUser($this->createTenantUser(Role::Admin, null, ['email' => 'noldi@exemplu.test']));
    }

    public function test_demo_company_has_realistic_data_and_can_be_deleted(): void
    {
        Livewire::test(PlatformIndex::class)->call('createDemo')->assertSee(DemoCompany::NAME)->assertSee('demo');

        $demo = Tenant::query()->where('name', DemoCompany::NAME)->sole();
        $this->assertTrue(DemoCompany::isDemo($demo));
        $count = fn (string $table) => DB::table($table)->where('tenant_id', $demo->id)->count();
        $this->assertSame(3, $count('sites'));
        $this->assertSame(5, $count('suppliers'));
        $this->assertSame(6, $count('orders'));
        $this->assertSame(3, $count('delivery_notes'));

        $statuses = DB::table('orders')->where('tenant_id', $demo->id)->pluck('status')->countBy();
        $this->assertSame(1, $statuses[OrderStatus::Completed->value] ?? 0);
        $this->assertSame(2, $statuses[OrderStatus::Partial->value] ?? 0);
        $this->assertSame(1, $statuses[OrderStatus::Draft->value] ?? 0);
        // întârziere: linie confirmată, cu data necesară trecută și nimic livrat
        $this->assertTrue(DB::table('order_lines')->where('tenant_id', $demo->id)->where('needed_by', '<', today()->toDateString())->exists());

        // dashboard-ul demo: costuri, economii negociate, starea șantierelor, furnizori cu întârzieri
        $savings = \App\Modules\Reporting\Support\DashboardInsights::negotiatedSavings($demo->id, DB::table('sites')->where('tenant_id', $demo->id)->pluck('id'));
        $this->assertGreaterThan(1000, $savings['value']);
        $me = auth()->user();
        $demoAdmin = \App\Models\User::query()->withoutGlobalScopes()->where('tenant_id', $demo->id)->sole();
        $this->actingAsTenantUser($demoAdmin);
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Comandat luna aceasta')->assertSee('Economii negociate')->assertSee('Starea șantierelor')
            ->assertSee('Furnizori cu întârzieri')->assertSee('Instal Pro Distribuție SRL');
        $this->actingAsTenantUser($me);

        // datele firmei mele rămân neatinse; firma demo dispare complet
        $mine = auth()->user()->tenant_id;
        Livewire::test(PlatformIndex::class)->call('deleteDemo', $demo->id)->assertDontSee(DemoCompany::NAME);
        $this->assertNull(Tenant::query()->find($demo->id));
        $this->assertSame(0, $count('orders') + $count('products') + $count('users') + $count('sites'));
        $this->assertNotNull(Tenant::query()->find($mine));
    }

    public function test_only_demo_companies_can_be_deleted(): void
    {
        $client = $this->createTenantUser(Role::Admin)->tenant;

        Livewire::test(PlatformIndex::class)->call('deleteDemo', $client->id)->assertForbidden();
        $this->assertNotNull(Tenant::query()->find($client->id));
    }

    public function test_platform_shows_who_is_stuck_at_the_beginning(): void
    {
        $stuck = $this->createTenantUser(Role::Admin)->tenant;
        $stuck->forceFill(['created_at' => now()->subDays(5)])->save();

        Livewire::test(PlatformIndex::class)->assertSee('blocată la început')->assertSee('ultima săptămână');
    }
}
