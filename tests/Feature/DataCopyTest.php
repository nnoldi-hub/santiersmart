<?php

namespace Tests\Feature;

use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Backup\Anonymizer;
use App\Shared\Backup\DataFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** Copia anonimizată (pentru testarea versiunilor pe date reale) și amprenta datelor. */
class DataCopyTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_personal_data_is_replaced_and_figures_are_kept(): void
    {
        $a = new Anonymizer;

        $user = $a->row('users', ['id' => 7, 'name' => 'Ion Popescu', 'email' => 'ion@firma.ro', 'phone' => '0744123456',
            'password' => 'x', 'remember_token' => 'abc', 'notify_email' => 1, 'role' => 'aprovizionare', 'last_login_at' => '2026-12-01 10:00:00']);
        $this->assertSame('Utilizator 7', $user['name']);
        $this->assertSame('user7@exemplu.test', $user['email']);
        $this->assertSame('0700000007', $user['phone']);
        $this->assertNull($user['remember_token']);
        $this->assertSame(1, $user['notify_email']);
        $this->assertSame('2026-12-01 10:00:00', $user['last_login_at']);
        $this->assertTrue(Hash::check(Anonymizer::PASSWORD, $user['password']));

        $supplier = $a->row('suppliers', ['id' => 3, 'name' => 'Dedeman SRL', 'cui' => 'RO2816464', 'contact_person' => 'Maria', 'address' => 'Bacău']);
        $this->assertSame(['id' => 3, 'name' => 'Furnizor 3', 'cui' => 'RO10000003', 'contact_person' => 'Persoană 3', 'address' => 'Strada Exemplu nr. 3'], $supplier);

        $site = $a->row('sites', ['id' => 2, 'name' => 'Sala Regatului Nord', 'client' => 'Congregația Nord', 'address' => 'Str. Lungă 5', 'notes' => 'cheia la Ion']);
        $this->assertSame('Șantier 2', $site['name']);
        $this->assertSame('Beneficiar 2', $site['client']);
        $this->assertSame('(anonimizat)', $site['notes']);

        $line = ['id' => 9, 'order_id' => 1, 'product_id' => 4, 'quantity' => '100.000', 'unit_price' => '28.5000', 'notes' => null];
        $this->assertSame($line, $a->row('order_lines', $line));
        $this->assertSame(['id' => 5, 'name' => 'Ciment 40 kg', 'code' => '123'], $a->row('products', ['id' => 5, 'name' => 'Ciment 40 kg', 'code' => '123']));

        $order = $a->row('orders', ['id' => 1, 'emailed_to' => 'vanzari@dedeman.ro', 'emailed_at' => '2026-12-01 09:00:00']);
        $this->assertSame('order1@exemplu.test', $order['emailed_to']);
        $this->assertSame('2026-12-01 09:00:00', $order['emailed_at']);

        $this->assertNull($a->row('sessions', ['id' => 'x']));
        $this->assertNull($a->row('notifications', ['id' => 'x']));
    }

    public function test_fingerprint_detects_changed_figures(): void
    {
        $buyer = $this->createTenantUser(Role::Procurement);
        $this->actingAsTenantUser($buyer);
        $site = $this->makeSite();
        $supplier = $this->makeSupplier();
        $order = $this->makeOrder($site, $supplier, [[$this->makeProduct('1', 'Ciment', 'sac'), 100, 30]], $buyer);
        app(RecordDelivery::class)->handle(['site_id' => $site->id, 'supplier_id' => $supplier->id, 'number' => 'A1', 'delivery_date' => today()->toDateString()],
            [$order->lines[0]->id => 40], $buyer);

        $fp = new DataFingerprint;
        $before = $fp->take();
        $this->assertEquals(100, $before['sums']['comandat_cantitate']);
        $this->assertEquals(3000, $before['sums']['comandat_valoare']);
        $this->assertEquals(['comandat' => 100.0, 'receptionat' => 40.0], $before['sites'][(string) $site->id]);
        $this->assertSame([], $fp->compare($before, $fp->take()));

        DB::table('delivery_lines')->update(['quantity' => 45]);
        $diff = $fp->compare($before, $fp->take());
        $this->assertNotEmpty($diff);
        $this->assertStringContainsString('receptionat', implode(' ', $diff));

        $this->artisan('sitesupply:verifica-date')->assertSuccessful();
    }

    public function test_import_refuses_a_database_not_named_copie(): void
    {
        $this->artisan('sitesupply:importa-copie', ['fisier' => 'nu-exista.sql.gz'])->assertFailed();
    }
}
