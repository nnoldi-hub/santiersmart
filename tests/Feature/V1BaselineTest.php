<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Support\Features;
use App\Shared\Support\MigrationGuard;
use App\Shared\Support\Navigation;
use App\Shared\Support\QuickActions;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Plasa de siguranță v1.0: ce vede o firmă care NU pornește modulele noi trebuie să rămână exact ca în v1.0,
 * iar baza de date doar crește. Dacă testul ăsta pică, o versiune nouă ar schimba aplicația existentă.
 */
class V1BaselineTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    /** Meniul v1.0 pentru administrator, cu toate modulele oprite. */
    private const V1_MAIN = ['dashboard', 'planning.index', 'sites.index', 'orders.index', 'deliveries.index',
        'inbox.index', 'reports.index', 'invoices.index', 'suppliers.index', 'products.index'];

    private const V1_SECONDARY = ['users.index', 'company.settings', 'audit.index', 'ui', 'help', 'profile'];

    private const V1_QUICK = ['Recepție din poză', 'Import comandă Excel', 'Comandă nouă', 'Recepție manuală', 'Factură XML', 'Inbox', 'Planificare'];

    /** Rutele modulelor opționale: 404 cât timp modulul e oprit. */
    private const MODULE_ROUTES = ['stoc' => 'stock.index', 'scule' => 'tools.index', 'oferte' => 'quotes.index'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['sitesupply.platform.admins' => '']);   // pagina „Platformă” nu face parte din meniul unei firme
        $this->admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($this->admin);
    }

    private function setModule(string $key, bool $on): void
    {
        app(CurrentTenant::class)->get()->putSetting('modules.'.$key, $on);
    }

    public function test_every_module_is_off_for_a_new_company(): void
    {
        foreach (array_keys(Features::MODULES) as $key) {
            $this->assertFalse(Features::enabled($key), "Modulul „{$key}” trebuie să fie oprit implicit.");
        }
    }

    public function test_menu_with_modules_off_is_exactly_v1(): void
    {
        $this->assertSame(self::V1_MAIN, array_column(Navigation::main($this->admin), 'route'));
        $this->assertSame(self::V1_SECONDARY, array_column(Navigation::secondary($this->admin), 'route'));
        $this->assertSame(self::V1_QUICK, array_column(QuickActions::for($this->admin), 'label'));

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_each_module_adds_only_its_own_entry_and_goes_away_when_switched_off(): void
    {
        foreach (array_keys(Features::MODULES) as $key) {
            $requires = Features::MODULES[$key]['requires'] ?? null;
            if ($requires) {
                $this->setModule($requires, true);
            }
            $this->setModule($key, true);
            $this->assertTrue(Features::enabled($key));

            $routes = array_column(Navigation::main($this->admin), 'route');
            $this->assertSame(self::V1_MAIN, array_values(array_intersect($routes, self::V1_MAIN)), "Modulul „{$key}” a schimbat meniul existent.");
            if (isset(self::MODULE_ROUTES[$key])) {
                $this->assertContains(self::MODULE_ROUTES[$key], $routes);
                $this->get(route(self::MODULE_ROUTES[$key]))->assertOk();
            }

            // oprit la loc → meniul v1.0 și pagina dispare
            $this->setModule($key, false);
            if ($requires) {
                $this->setModule($requires, false);
            }
            $this->assertSame(self::V1_MAIN, array_column(Navigation::main($this->admin), 'route'));
            if (isset(self::MODULE_ROUTES[$key])) {
                $this->get(route(self::MODULE_ROUTES[$key]))->assertNotFound();
            }
        }
    }

    public function test_new_migrations_only_add(): void
    {
        $files = MigrationGuard::newMigrations();
        $this->assertIsArray($files);   // în v1.0.0 nu e încă nicio migrare nouă
        foreach ($files as $file) {
            $this->assertSame([], MigrationGuard::problems((string) file_get_contents($file)), basename($file));
        }
    }

    public function test_migration_guard_catches_destructive_changes(): void
    {
        $additive = "<?php return new class { public function up(): void { Schema::create('quote_requests', function (\$t) { \$t->id(); });\nSchema::table('orders', function (\$table) {\n \$table->foreignId('quote_request_id')->nullable()->constrained()->nullOnDelete();\n \$table->string('ref', 40)->default('');\n }); }\npublic function down(): void { Schema::dropIfExists('quote_requests'); } };";
        $this->assertSame([], MigrationGuard::problems($additive));

        $destructive = "<?php return new class { public function up(): void { Schema::table('orders', function (\$table) {\n \$table->string('ref');\n \$table->renameColumn('number', 'code');\n \$table->dropColumn('notes');\n }); Schema::dropIfExists('reminders'); } };";
        $problems = MigrationGuard::problems($destructive);
        $this->assertCount(4, $problems);
    }

    public function test_version_is_shown(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', config('sitesupply.version'));
        $this->get(route('profile'))->assertOk()->assertSee('v'.config('sitesupply.version'));
    }
}
