<?php

namespace Tests\Feature;

use App\Modules\Catalog\Models\Product;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ResetDataTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_reset_removes_work_data_of_one_company_only(): void
    {
        $buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($buyer);
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $p = $this->makeProduct('1', 'Ciment', 'sac');
        $order = $this->makeOrder($site, $supplier, [[$p, 10]], $buyer);
        app(RecordDelivery::class)->handle(['site_id' => $site->id, 'supplier_id' => $supplier->id, 'number' => 'A1', 'delivery_date' => today()->toDateString()], [$order->lines[0]->id => 5], $buyer);

        // altă firmă – nu trebuie atinsă
        $other = $this->createTenantUser(Role::Admin, Tenant::factory()->create());
        $this->actingAsTenantUser($other);
        $otherSite = $this->makeSite();
        $this->actingAsTenantUser($buyer);

        $this->artisan('sitesupply:goleste', ['--firma' => $buyer->tenant_id, '--force' => true])->assertSuccessful();

        app(CurrentTenant::class)->set($buyer->tenant);
        $this->assertSame(0, Order::withTrashed()->count());
        $this->assertSame(1, Site::count());                  // fără --tot rămân
        $this->assertSame(1, Product::count());
        $this->assertSame('CMD-'.now()->year.'-0001', app(SaveOrder::class)->nextNumber());

        $this->artisan('sitesupply:goleste', ['--firma' => $buyer->tenant_id, '--tot' => true, '--force' => true])->assertSuccessful();
        $this->assertSame(0, Site::count());
        $this->assertSame(0, Product::count());

        app(CurrentTenant::class)->set($other->tenant);
        $this->assertTrue(Site::whereKey($otherSite->id)->exists());
    }
}
