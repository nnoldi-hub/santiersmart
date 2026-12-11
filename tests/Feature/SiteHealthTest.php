<?php

namespace Tests\Feature;

use App\Modules\Reporting\Support\DashboardInsights;
use App\Modules\Sites\Support\SiteHealth;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.12: scorul șantierului și costurile pe luni. */
class SiteHealthTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_score_drops_with_late_materials_and_explains_why(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();

        $this->assertNull(SiteHealth::for($site)['score']);   // fără comenzi: fără scor

        $ok = $this->makeProduct('1', 'Ciment', 'sac');
        $this->makeOrder($site, $supplier, [[$ok, 10, 25, today()->addDays(10)->toDateString()]], $admin);
        $this->assertSame(100, SiteHealth::for($site)['score']);

        $late = [$this->makeProduct('2', 'BCA', 'mc'), $this->makeProduct('3', 'Var', 'sac'), $this->makeProduct('4', 'Plasă', 'buc')];
        $this->makeOrder($site, $supplier, array_map(fn ($p) => [$p, 5, 10, today()->subDays(4)->toDateString()], $late), $admin);

        $health = SiteHealth::for($site);
        $this->assertSame(70, $health['score']);
        $this->assertSame('amber', $health['color']);
        $this->assertContains('3 materiale întârziate', $health['reasons']);

        $this->get(route('sites.show', $site->id))->assertOk()->assertSee('Scor 70%')->assertSee('3 materiale întârziate');
        $this->get(route('dashboard'))->assertOk()->assertSee('70% · Atenție');
    }

    public function test_monthly_costs_count_sent_orders_only(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $p = $this->makeProduct('1', 'Ciment', 'sac');

        $this->makeOrder($site, $supplier, [[$p, 10, 25]], $admin);
        $this->makeOrder($site, $supplier, [[$p, 999, 25]], $admin, send: false);   // ciorna nu se numără

        $monthly = DashboardInsights::monthly($admin->tenant_id, collect([$site->id]));
        $this->assertCount(6, $monthly['ordered']);
        $this->assertEquals(250.0, end($monthly['ordered'])['value']);
        $this->assertEquals(0.0, end($monthly['received'])['value']);
    }
}
