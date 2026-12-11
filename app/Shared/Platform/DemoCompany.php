<?php

namespace App\Shared\Platform;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\StarterCatalog;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Orders\Actions\ConfirmOrder;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use App\Modules\Sites\Models\SiteRequirement;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Actions\CreateTenant;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Firma demo pentru prezentări: șantiere, furnizori (fictivi), necesar, comenzi în toate stările,
 * confirmări, recepții parțiale, întârzieri și riscuri – datate față de ziua de azi.
 * Se recunoaște după setarea „demo”; doar firmele demo se pot șterge din Platformă.
 */
class DemoCompany
{
    public const NAME = 'Firmă demo – Construcții Exemplu SRL';

    public function __construct(private CreateTenant $createTenant, private CurrentTenant $current) {}

    public static function isDemo(Tenant $tenant): bool
    {
        return (bool) $tenant->setting('demo', false);
    }

    public function create(): Tenant
    {
        $email = 'demo-'.Str::lower(Str::random(8)).'@demo.invalid';
        [$tenant, $admin] = $this->createTenant->handle(
            ['name' => self::NAME, 'email' => 'contact@exemplu.invalid'],
            ['name' => 'Ana Popescu', 'email' => $email, 'password' => Str::random(40)],
        );
        $tenant->forceFill(['address' => 'Str. Exemplului nr. 10', 'city' => 'București', 'county' => 'București', 'phone' => '0700 000 000'])->save();
        $tenant->putSetting('demo', true);
        $tenant->putSetting('catalog.starter_at', now()->toDateTimeString());
        $tenant->putSetting('modules.oferte', true);   // cererile de ofertă: arată „Economii negociate”

        $this->current->runAs($tenant, fn () => $this->seed($admin));

        return $tenant;
    }

    /** Șterge o firmă demo cu tot ce conține. Refuză orice firmă care nu e demo. */
    public function delete(Tenant $tenant): void
    {
        abort_unless(self::isDemo($tenant), 403, 'Doar firmele demo se pot șterge de aici.');

        DB::transaction(function () use ($tenant) {
            $siteIds = DB::table('sites')->where('tenant_id', $tenant->id)->pluck('id');
            $userIds = DB::table('users')->where('tenant_id', $tenant->id)->pluck('id');
            Schema::disableForeignKeyConstraints();
            try {
                foreach (['site_user', 'site_procurement'] as $pivot) {
                    if (Schema::hasTable($pivot)) {
                        DB::table($pivot)->whereIn('site_id', $siteIds)->delete();
                    }
                }
                if (Schema::hasTable('notifications')) {
                    DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $userIds)->delete();
                }
                $tables = collect(Schema::getTables())->pluck('name')
                    ->filter(fn ($t) => $t !== 'tenants' && Schema::hasColumn($t, 'tenant_id'))->values()->all();
                // în mai multe treceri: unde cheile externe nu se pot opri (ex. SQLite în tranzacție), copiii se șterg înaintea părinților
                for ($pass = 0; $pass < 6 && $tables !== []; $pass++) {
                    foreach ($tables as $i => $table) {
                        try {
                            DB::table($table)->where('tenant_id', $tenant->id)->delete();
                            unset($tables[$i]);
                        } catch (\Illuminate\Database\QueryException) {
                            // încă are rânduri care depind de el – reîncerc la trecerea următoare
                        }
                    }
                }
                DB::table('tenants')->where('id', $tenant->id)->delete();
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });
    }

    private function seed(User $admin): void
    {
        StarterCatalog::install();
        $p = fn (string $name) => Product::query()->where('name', $name)->firstOrFail();

        $suppliers = collect([
            'mc' => ['Materiale Construct SRL', 'comenzi@materiale-construct.invalid', 2],
            'fier' => ['Fier-Beton Nord SRL', 'vanzari@fierbeton-nord.invalid', 3],
            'instal' => ['Instal Pro Distribuție SRL', 'oferte@instalpro.invalid', 2],
            'termo' => ['Termo Izolații SRL', 'comenzi@termoizolatii.invalid', 4],
            'agregate' => ['Agregate Vest SRL', 'dispecerat@agregatevest.invalid', 1],
        ])->map(fn ($s) => Supplier::create(['name' => $s[0], 'email' => $s[1], 'contact_person' => 'Agent vânzări', 'phone' => '0700 000 001',
            'is_active' => true, 'lead_time_days' => $s[2]]));

        $sites = [
            'bloc' => Site::create(['name' => 'Bloc P+4 Militari', 'client' => 'Rezidențial Exemplu SRL', 'address' => 'Bd. Exemplului 21', 'city' => 'București',
                'county' => 'București', 'status' => 'activ', 'manager_id' => $admin->id, 'start_date' => today()->subMonths(2)]),
            'casa' => Site::create(['name' => 'Casă P+1 Corbeanca', 'client' => 'Familia Ionescu', 'address' => 'Str. Livezii 7', 'city' => 'Corbeanca',
                'county' => 'Ilfov', 'status' => 'activ', 'manager_id' => $admin->id, 'start_date' => today()->subMonth()]),
            'hala' => Site::create(['name' => 'Hală depozitare Chitila', 'client' => 'Logistic Exemplu SRL', 'address' => 'Șos. Chitila 120', 'city' => 'Chitila',
                'county' => 'Ilfov', 'status' => 'activ', 'manager_id' => $admin->id, 'start_date' => today()->subWeeks(2)]),
        ];

        foreach ($sites as $site) {
            $site->procurers()->sync([$admin->id]);   // responsabil aprovizionare: administratorul demo
        }

        // necesarul pe bloc: o parte comandată, o parte de comandat
        foreach ([
            ['Ciment CEM II/A-LL 42,5R, sac 40 kg', 320, 10], ['BCA 600x250x250 mm', 40, 14], ['Oțel-beton PC52 Ø12', 2600, 5],
            ['Oțel-beton PC52 Ø16', 1200, 5], ['Plasă sudată Ø6 150x150 mm', 60, 7], ['Polistiren grafitat 10 cm', 900, 30],
        ] as [$name, $qty, $days]) {
            $product = $p($name);
            SiteRequirement::create(['site_id' => $sites['bloc']->id, 'product_id' => $product->id, 'quantity' => $qty,
                'unit' => $product->unit->value, 'needed_by' => today()->addDays($days), 'source' => 'manual']);
        }

        $order = function (string $site, string $supplier, int $daysAgo, array $lines, bool $send = true) use ($sites, $suppliers, $p, $admin): Order {
            return app(SaveOrder::class)->handle(null, [
                'site_id' => $sites[$site]->id, 'supplier_id' => $suppliers[$supplier]->id, 'order_date' => today()->subDays($daysAgo)->toDateString(),
            ], array_map(function ($l) use ($p) {
                $product = $p($l[0]);

                return ['product_id' => $product->id, 'quantity' => $l[1], 'unit' => $product->unit->value, 'unit_price' => $l[2], 'needed_by' => today()->addDays($l[3])->toDateString()];
            }, $lines), $admin, $send);
        };
        $confirm = fn (Order $o, int $inDays, int $receivedDaysAgo) => app(ConfirmOrder::class)->handle($o,
            $o->lines->map(fn ($l) => ['order_line_id' => $l->id, 'delivery_date' => today()->addDays($inDays)->toDateString()])->all(),
            $admin, 'email', null, null, today()->subDays($receivedDaysAgo)->toDateString());
        $deliver = function (Order $o, string $number, int $daysAgo, array $quantities) use ($admin) {
            app(RecordDelivery::class)->handle(
                ['site_id' => $o->site_id, 'supplier_id' => $o->supplier_id, 'number' => $number, 'delivery_date' => today()->subDays($daysAgo)->toDateString()],
                $o->lines->values()->mapWithKeys(fn ($l, $i) => [$l->id => $quantities[$i] ?? 0])->filter()->all(),
                $admin,
            );
        };

        // 1. livrată integral
        $o1 = $order('bloc', 'mc', 20, [['Ciment CEM II/A-LL 42,5R, sac 40 kg', 200, 27.5, -12], ['Mortar zidărie M5, sac 40 kg', 80, 19, -12], ['BCA 600x250x250 mm', 25, 390, -12]]);
        $confirm($o1, -13, 19);
        $deliver($o1, 'MC 10234', 13, [200, 80, 25]);

        // 2. confirmată după data necesară (risc) și livrată parțial
        $o2 = $order('bloc', 'fier', 10, [['Oțel-beton PC52 Ø12', 1800, 4.9, 3], ['Oțel-beton PC52 Ø16', 1200, 4.85, 3], ['Plasă sudată Ø6 150x150 mm', 40, 165, 3]]);
        $confirm($o2, 6, 9);
        $deliver($o2, 'FBN 5521', 2, [1800, 0, 0]);

        // 3. confirmată, termen depășit, nimic livrat (întârziere)
        $o3 = $order('casa', 'instal', 15, [['Țeavă PPR 20 mm', 150, 4.2, -5], ['Țeavă PPR 25 mm', 120, 6.1, -5], ['Țeavă PVC canalizare 110 mm', 40, 22, -5]]);
        $confirm($o3, -7, 14);

        // 4. confirmată, livrată parțial, în termen
        $o4 = $order('casa', 'termo', 8, [['Polistiren grafitat 10 cm', 320, 38, 5], ['Adeziv polistiren, sac 25 kg', 90, 42, 5], ['Plasă fibră de sticlă 160 g/mp', 350, 4.5, 5], ['Dibluri termoizolație', 1400, 0.9, 5]]);
        $confirm($o4, 4, 7);
        $deliver($o4, 'TI 778', 1, [160, 90, 0, 0]);

        // 5. trimisă, încă neconfirmată
        $order('hala', 'agregate', 2, [['Beton C25/30', 48, 430, 6], ['Pompă beton (ore)', 6, 350, 6], ['Pietriș 16-31 mm', 60, 62, 6]]);

        // cerere de ofertă acceptată: 3 furnizori, câștigă cel mai ieftin → „Economii negociate” pe dashboard
        $this->quote($sites['bloc'], $admin, [['Polistiren grafitat 10 cm', 580], ['Adeziv polistiren, sac 25 kg', 200]], [
            [$suppliers['termo'], [36.5, 40.0]], [$suppliers['mc'], [41.0, 44.0]], [$suppliers['instal'], [43.0, 46.0]],
        ], $p);

        // 6. ciornă (nu e trimisă)
        $order('hala', 'mc', 0, [['Cherestea rășinoase 50x100 mm', 3, 1450, 12], ['Placă OSB 18 mm', 40, 118, 12]], false);
    }

    /**
     * @param  list<array{0: string, 1: float}>  $lines  [material, cantitate]
     * @param  list<array{0: Supplier, 1: list<float>}>  $offers  primul = câștigătorul
     */
    private function quote(Site $site, User $admin, array $lines, array $offers, \Closure $p): void
    {
        $tenantId = $site->tenant_id;
        $now = now();
        $requestId = DB::table('quote_requests')->insertGetId([
            'tenant_id' => $tenantId, 'number' => 'CO-'.now()->year.'-001', 'site_id' => $site->id, 'status' => 'acceptata',
            'respond_by' => today()->subDays(3)->toDateString(), 'message' => 'Vă rugăm ofertă pentru termoizolația fațadei.',
            'created_by' => $admin->id, 'sent_at' => $now->copy()->subDays(6), 'accepted_at' => $now->copy()->subDays(3),
            'created_at' => $now->copy()->subDays(6), 'updated_at' => $now,
        ]);
        $lineIds = [];
        foreach ($lines as $i => [$name, $qty]) {
            $product = $p($name);
            $lineIds[] = DB::table('quote_request_lines')->insertGetId([
                'tenant_id' => $tenantId, 'quote_request_id' => $requestId, 'product_id' => $product->id, 'position' => $i,
                'quantity' => $qty, 'unit' => $product->unit->value, 'needed_by' => today()->addDays(20)->toDateString(),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $winner = null;
        foreach ($offers as [$supplier, $prices]) {
            $invitationId = DB::table('quote_invitations')->insertGetId([
                'tenant_id' => $tenantId, 'quote_request_id' => $requestId, 'supplier_id' => $supplier->id, 'email' => $supplier->email,
                'token' => Str::random(48), 'status' => 'raspuns', 'emailed_at' => $now->copy()->subDays(6),
                'responded_at' => $now->copy()->subDays(4), 'delivery_days' => 3, 'created_at' => $now->copy()->subDays(6), 'updated_at' => $now,
            ]);
            $winner ??= $invitationId;
            foreach ($lineIds as $i => $lineId) {
                DB::table('quote_responses')->insert([
                    'tenant_id' => $tenantId, 'quote_invitation_id' => $invitationId, 'quote_request_line_id' => $lineId,
                    'available' => true, 'unit_price' => $prices[$i], 'delivery_days' => 3, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        DB::table('quote_request_lines')->whereIn('id', $lineIds)->update(['winner_invitation_id' => $winner]);
    }
}
