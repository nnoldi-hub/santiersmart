<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Invoices\Actions\ImportInvoice;
use App\Modules\Invoices\Ubl\UblInvoiceParser;
use App\Modules\Orders\Actions\ConfirmOrder;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use App\Modules\Planning\Models\Reminder;
use App\Modules\Sites\Models\SiteRequirement;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Suppliers\Models\SupplierProduct;
use App\Modules\Tenancy\Actions\CreateTenant;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;

/**
 * Date demo pentru dezvoltare locală.
 *   php artisan migrate:fresh --seed
 *
 * Toate conturile au parola: password
 */
class DatabaseSeeder extends Seeder
{
    public function run(CreateTenant $createTenant, CurrentTenant $current): void
    {
        // ---------- Firma demo principală ----------
        [$demo, $admin] = $createTenant->handle(
            ['name' => 'Construcții Demo SRL', 'cui' => 'RO12345678', 'email' => 'office@demo.ro'],
            ['name' => 'Andrei Popescu', 'email' => 'admin@demo.ro', 'password' => 'password'],
        );

        $demo->update(['city' => 'București', 'county' => 'București', 'address' => 'Str. Exemplului 10']);

        $people = [];
        foreach ([
            ['Maria Ionescu', 'aprovizionare@demo.ro', Role::Procurement],
            ['Ion Georgescu', 'santier@demo.ro', Role::SiteManager],
            ['Elena Dumitru', 'contabilitate@demo.ro', Role::Accounting],
            ['Radu Stan', 'vizualizare@demo.ro', Role::Viewer],
        ] as [$name, $email, $role]) {
            $people[$email] = User::factory()->forTenant($demo)->role($role)->create(['name' => $name, 'email' => $email]);
        }

        $current->runAs($demo, fn () => $this->seedSupplyData($demo, $people['aprovizionare@demo.ro'], $people['santier@demo.ro']));

        // ---------- A doua firmă – pentru verificarea izolării datelor ----------
        [$other] = $createTenant->handle(
            ['name' => 'Alt Constructor SRL', 'cui' => 'RO87654321'],
            ['name' => 'Mihai Alt', 'email' => 'admin@alt.ro', 'password' => 'password'],
        );

        $current->runAs($other, function () {
            Site::create(['name' => 'Hală Chitila (altă firmă)', 'client' => 'Logistic SRL', 'status' => 'activ']);
            Supplier::create(['name' => 'Furnizor Alt SRL', 'is_active' => true]);
        });

        $this->command?->info('Conturi demo (parola: password): admin@demo.ro, aprovizionare@demo.ro, santier@demo.ro, contabilitate@demo.ro, vizualizare@demo.ro, admin@alt.ro');
    }

    private function seedSupplyData(Tenant $tenant, User $buyer, User $siteManager): void
    {
        $militari = Site::create([
            'name' => 'Bloc Militari', 'code' => 'S-001', 'client' => 'Militari Residence SRL',
            'address' => 'Bd. Iuliu Maniu 200', 'city' => 'București', 'county' => 'București',
            'manager_id' => $siteManager->id, 'status' => 'activ', 'start_date' => now()->subMonths(2)->toDateString(),
        ]);
        $militari->members()->sync([$siteManager->id]);

        $otopeni = Site::create([
            'name' => 'Vilă Otopeni', 'code' => 'S-002', 'client' => 'Familia Popa',
            'address' => 'Str. Zborului 15', 'city' => 'Otopeni', 'county' => 'Ilfov',
            'manager_id' => $buyer->id, 'status' => 'activ', 'start_date' => now()->subMonth()->toDateString(),
        ]);

        $dedeman = Supplier::create(['name' => 'Dedeman', 'cui' => 'RO2816464', 'contact_person' => 'Birou comenzi', 'phone' => '0234 513 330', 'is_active' => true]);
        $leroy = Supplier::create(['name' => 'Leroy Merlin', 'cui' => 'RO17059670', 'is_active' => true]);
        $mathaus = Supplier::create(['name' => 'MatHaus', 'is_active' => true]);

        $p = [];
        foreach ([
            ['123', 'Ciment 40 kg', 'sac', 'Lianți', 28.5],
            ['456', 'Rigips 12,5 mm', 'placa', 'Gips-carton', 32],
            ['789', 'Adeziv gresie 25 kg', 'sac', 'Adezivi', 41.9],
            ['1001', 'Profil CW 50', 'buc', 'Gips-carton', 9.8],
            ['1002', 'Vată minerală 10 cm', 'rola', 'Izolații', 89],
            ['1003', 'Var hidratat 20 kg', 'sac', 'Lianți', 18.5],
            ['1004', 'BCA 25 cm', 'buc', 'Zidărie', 7.2],
            ['1005', 'Fier beton 10 mm', 'kg', 'Armături', 4.6],
            ['1006', 'Polistiren expandat 10 cm', 'mp', 'Izolații', 24],
            ['1007', 'Glet de finisaj 20 kg', 'sac', 'Finisaje', 52],
            ['1008', 'Amorsă 10 l', 'buc', 'Finisaje', 96],
            ['1009', 'Plasă fibră de sticlă 160 g', 'rola', 'Izolații', 145],
        ] as [$code, $name, $unit, $category, $price]) {
            $p[$code] = Product::create(['code' => $code, 'name' => $name, 'unit' => $unit, 'category' => $category, 'reference_price' => $price, 'is_active' => true]);
        }

        // Necesarul de materiale (din deviz) – arată ce mai e de comandat
        foreach ([
            [$militari, '123', 300, 10], [$militari, '456', 400, 20], [$militari, '789', 120, 15],
            [$militari, '1001', 300, 5], [$militari, '1002', 60, 25],
            [$otopeni, '1004', 1500, 3], [$otopeni, '1005', 1200, 14], [$otopeni, '1003', 40, 21],
        ] as [$site, $code, $qty, $days]) {
            SiteRequirement::create([
                'site_id' => $site->id, 'product_id' => $p[$code]->id, 'quantity' => $qty,
                'unit' => $p[$code]->unit->value, 'needed_by' => today()->addDays($days)->toDateString(), 'source' => 'manual',
            ]);
        }

        // Timpi de livrare (pentru „comandă până la”)
        $p['1004']->update(['lead_time_days' => 7]);   // BCA – la comandă
        $p['1005']->update(['lead_time_days' => 5]);   // fier beton
        $dedeman->update(['lead_time_days' => 2]);
        $mathaus->update(['lead_time_days' => 4]);

        // Mementouri
        Reminder::create(['site_id' => $militari->id, 'title' => 'Confirmă cu dirigintele cantitatea de glet', 'due_on' => today()->toDateString(), 'created_by' => $buyer->id]);
        Reminder::create(['site_id' => $otopeni->id, 'title' => 'Programează macaraua pentru descărcarea BCA', 'due_on' => today()->addDays(2)->toDateString(), 'created_by' => $buyer->id, 'assigned_to' => $siteManager->id]);
        Reminder::create(['title' => 'Cere oferte noi pentru polistiren', 'due_on' => today()->subDay()->toDateString(), 'created_by' => $buyer->id]);

        $save = app(SaveOrder::class);
        $receive = app(RecordDelivery::class);
        $line = fn (string $code, float $qty, ?float $price, int $neededInDays) => [
            'product_id' => $p[$code]->id, 'quantity' => $qty, 'unit' => $p[$code]->unit->value,
            'unit_price' => $price, 'needed_by' => today()->addDays($neededInDays)->toDateString(),
        ];

        // 1. Militari / Dedeman – livrată parțial, cu o linie întârziată
        $o1 = $save->handle(null, ['site_id' => $militari->id, 'supplier_id' => $dedeman->id, 'order_date' => today()->subDays(10)->toDateString()], [
            $line('123', 100, 28.5, -3),
            $line('456', 200, 32, 5),
            $line('789', 50, 41.9, 2),
        ], $buyer, send: true);

        $this->deliver($receive, $militari, $dedeman, 'DED-10021', -6, [[$o1, '123', 50], [$o1, '456', 200]], $siteManager);
        $this->deliver($receive, $militari, $dedeman, 'DED-10087', -2, [[$o1, '123', 30]], $siteManager);

        // 2. Militari / Leroy Merlin – livrată integral
        $o2 = $save->handle(null, ['site_id' => $militari->id, 'supplier_id' => $leroy->id, 'order_date' => today()->subDays(8)->toDateString()], [
            $line('1001', 300, 9.8, 1),
            $line('1002', 40, 89, 1),
        ], $buyer, send: true);

        $this->deliver($receive, $militari, $leroy, 'LM-55120', -3, [[$o2, '1001', 300], [$o2, '1002', 40]], $siteManager);

        // 3. Otopeni / MatHaus – parțial, întârziată 6 zile
        $o3 = $save->handle(null, ['site_id' => $otopeni->id, 'supplier_id' => $mathaus->id, 'order_date' => today()->subDays(14)->toDateString()], [
            $line('1004', 1200, 7.2, -6),
            $line('1005', 800, 4.6, 7),
        ], $buyer, send: true);

        $this->deliver($receive, $otopeni, $mathaus, 'MH-3001', -7, [[$o3, '1004', 400]], $buyer);

        // Catalogul de echivalențe Dedeman (codurile și denumirile de pe documentele lor)
        foreach ([
            ['123', '1005234', '5941234000017', 'CIMENT PORTLAND 40KG HOLCIM', null, 1],
            ['456', '2003311', null, 'PLACA GIPS CARTON RIGIPS 12,5MM 1200X2600', null, 1],
            ['1003', '3007788', null, 'VAR HIDRATAT 20KG', 'palet', 48],
        ] as [$code, $dedCode, $ean, $dedName, $unit, $factor]) {
            SupplierProduct::create([
                'supplier_id' => $dedeman->id, 'product_id' => $p[$code]->id, 'supplier_code' => $dedCode, 'ean' => $ean,
                'supplier_name' => $dedName, 'supplier_unit' => $unit, 'conversion_factor' => $factor, 'source' => 'manual',
            ]);
        }

        // Confirmarea Dedeman pe comanda 1: adezivul vine după data necesară → risc pe dashboard
        $o1->load('lines.product');
        app(ConfirmOrder::class)->handle($o1, [
            ['order_line_id' => $o1->lines->firstWhere('product.code', '123')->id, 'delivery_date' => today()->subDays(4)->toDateString()],
            ['order_line_id' => $o1->lines->firstWhere('product.code', '456')->id, 'delivery_date' => today()->subDays(6)->toDateString()],
            ['order_line_id' => $o1->lines->firstWhere('product.code', '789')->id, 'quantity' => 50, 'delivery_date' => today()->addDays(5)->toDateString()],
        ], $buyer, 'manual', null, 'Confirmare primită pe email');

        // Factura Dedeman (XML e-Factura) pe comanda 1: cimentul e facturat integral dar recepționat doar 80,
        // iar adezivul e facturat mai scump și înainte de livrare → apar ca diferențe
        $xml = str_replace(
            ['{{DATE}}', '{{DUE}}', '{{ORDER}}'],
            [today()->subDay()->toDateString(), today()->addDays(30)->toDateString(), $o1->number],
            (string) file_get_contents(database_path('seeders/data/factura-dedeman.xml'))
        );
        app(ImportInvoice::class)->handle(app(UblInvoiceParser::class)->parse($xml), ['file_name' => 'factura-dedeman.xml', 'uploaded_by' => $buyer->id]);

        // 4. Otopeni / Dedeman – ciornă
        $save->handle(null, ['site_id' => $otopeni->id, 'supplier_id' => $dedeman->id], [
            $line('1003', 20, 18.5, 10),
        ], $buyer, send: false);

        // Atenționările de azi (clopoțelul), fără email
        app(\App\Modules\Planning\Actions\SendDailyAlerts::class)->handle($tenant, sendEmails: false);
    }

    /**
     * @param  array<int, array{0: Order, 1: string, 2: float}>  $items
     */
    private function deliver(RecordDelivery $receive, Site $site, Supplier $supplier, string $number, int $daysAgo, array $items, User $by): void
    {
        $quantities = [];
        foreach ($items as [$order, $code, $qty]) {
            $orderLine = $order->lines()->whereHas('product', fn ($q) => $q->where('code', $code))->firstOrFail();
            $quantities[$orderLine->id] = $qty;
        }

        $receive->handle([
            'site_id' => $site->id,
            'supplier_id' => $supplier->id,
            'number' => $number,
            'delivery_date' => today()->addDays($daysAgo)->toDateString(),
        ], $quantities, $by);
    }
}
