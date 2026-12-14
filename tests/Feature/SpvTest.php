<?php

namespace Tests\Feature;

use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Spv\SpvConnection;
use App\Modules\Invoices\Spv\SpvMessage;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesSupplyData;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.14: conectarea firmei la SPV (OAuth ANAF) și preluarea automată a facturilor primite. */
class SpvTest extends TestCase
{
    use CreatesSupplyData;
    use InteractsWithTenants;
    use RefreshDatabase;

    private function jwt(int $expiresInDays): string
    {
        $b64 = fn (array $x) => rtrim(strtr(base64_encode(json_encode($x)), '+/', '-_'), '=');

        return $b64(['alg' => 'RS512']).'.'.$b64(['exp' => now()->addDays($expiresInDays)->getTimestamp(), 'sub' => 'test']).'.semnatura';
    }

    private function zip(string $xml): string
    {
        $path = tempnam(sys_get_temp_dir(), 'spvt').'.zip';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('3001234567.xml', $xml);
        $zip->addFromString('semnatura_3001234567.xml', '<Signature/>');
        $zip->close();
        $data = (string) file_get_contents($path);
        @unlink($path);

        return $data;
    }

    private function xml(string $orderNumber): string
    {
        return str_replace(['{{DATE}}', '{{DUE}}', '{{ORDER}}'], ['2026-12-01', '2026-12-31', $orderNumber],
            (string) file_get_contents(database_path('seeders/data/factura-dedeman.xml')));
    }

    public function test_spv_is_hidden_until_the_app_is_registered_at_anaf(): void
    {
        $this->actingAsTenantUser($this->createTenantUser(Role::Admin));

        $this->get(route('company.settings'))->assertOk()->assertDontSee('e-Factura (SPV)');
        $this->get(route('spv.connect'))->assertNotFound();
        $this->artisan('sitesupply:spv')->expectsOutputToContain('SPV nu e configurat')->assertSuccessful();
    }

    public function test_company_connects_with_its_certificate_and_received_invoices_are_imported(): void
    {
        Storage::fake('local');
        config(['sitesupply.spv.client_id' => 'client-test', 'sitesupply.spv.client_secret' => 'secret-test']);
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);
        app(CurrentTenant::class)->get()->forceFill(['cui' => 'RO38486600'])->save();

        $this->get(route('company.settings'))->assertOk()->assertSee('e-Factura (SPV)')->assertSee('Conectează SPV');

        // 1. spre ANAF (certificatul se alege acolo)
        $redirect = $this->get(route('spv.connect'))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://logincert.anaf.ro/anaf-oauth2/v1/authorize?', $redirect);
        parse_str((string) parse_url($redirect, PHP_URL_QUERY), $q);
        $this->assertSame('client-test', $q['client_id']);
        $this->assertSame(route('spv.callback'), $q['redirect_uri']);
        $this->assertSame('jwt', $q['token_content_type']);
        $this->assertArrayNotHasKey('state', $q);   // instrucțiunile ANAF: State necompletat
        $this->assertStringContainsString('&redirect_uri='.route('spv.callback').'&', $redirect);   // necodificat, cum îl acceptă ANAF

        // o comandă Dedeman, ca factura să se lege de ea
        $site = $this->makeSite();
        $dedeman = $this->makeSupplier(['name' => 'Dedeman', 'cui' => 'RO2816464']);
        $order = $this->makeOrder($site, $dedeman, [[$this->makeProduct('123', 'Ciment 40 kg', 'sac'), 100, 28.5]], $admin);

        $access = $this->jwt(90);
        Http::fake([
            'logincert.anaf.ro/*' => Http::response(['access_token' => $access, 'refresh_token' => $this->jwt(365), 'token_type' => 'Bearer']),
            'api.anaf.ro/prod/FCTEL/rest/listaMesajeFactura*' => Http::response(['mesaje' => [[
                'data_creare' => '202612101230', 'cif' => '38486600', 'id_solicitare' => '5001', 'tip' => 'FACTURA PRIMITA',
                'detalii' => 'Factura cu id_incarcare=5001 emisa de cif_emitent=2816464 pentru cif_beneficiar=38486600', 'id' => '3001234567',
            ]]]),
            'api.anaf.ro/prod/FCTEL/rest/descarcare*' => Http::response($this->zip($this->xml($order->number)), 200, ['Content-Type' => 'application/zip']),
        ]);

        // 2. ANAF trimite înapoi codul
        $this->get(route('spv.callback', ['code' => 'cod-autorizare']))
            ->assertRedirect(route('company.settings'));

        $connection = SpvConnection::query()->sole();
        $this->assertSame('38486600', $connection->cui);
        $this->assertSame($access, $connection->access_token);
        $this->assertNotSame($access, DB::table('spv_connections')->value('access_token'));   // criptat în bază
        $this->assertGreaterThan(360, $connection->daysLeft());

        // 3. prima preluare pornește singură după conectare; dacă nu a rulat încă, o face cronul
        if (Invoice::query()->count() === 0) {
            $this->artisan('sitesupply:spv')->expectsOutputToContain('importate 1')->assertSuccessful();
        }
        $invoice = Invoice::query()->sole();
        $this->assertSame($order->id, $invoice->order_id);
        $this->assertSame('importat', SpvMessage::query()->sole()->status);

        // a doua rulare nu mai descarcă același mesaj
        $this->artisan('sitesupply:spv')->expectsOutputToContain('importate 0')->assertSuccessful();
        Http::assertSentCount(4);   // token + listă + descărcare + listă

        $this->get(route('company.settings'))->assertSee('Facturi preluate din SPV')->assertSee('38486600');
    }

    public function test_callback_not_started_from_the_app_is_refused(): void
    {
        config(['sitesupply.spv.client_id' => 'client-test', 'sitesupply.spv.client_secret' => 'secret-test']);
        $this->actingAsTenantUser($this->createTenantUser(Role::Admin));
        Http::fake();

        $this->get(route('spv.callback', ['code' => 'x', 'state' => 'altceva']))->assertRedirect(route('company.settings'))->assertSessionHas('error');
        $this->assertSame(0, SpvConnection::query()->count());
        Http::assertNothingSent();
    }

    public function test_refusal_from_anaf_is_explained_and_remembered(): void
    {
        config(['sitesupply.spv.client_id' => 'client-test', 'sitesupply.spv.client_secret' => 'secret-test']);
        $this->actingAsTenantUser($this->createTenantUser(Role::Admin));
        app(CurrentTenant::class)->get()->forceFill(['cui' => 'RO38486600'])->save();

        $this->get(route('spv.connect'))->assertRedirect();
        $this->get(route('spv.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('company.settings'))->assertSessionHas('error', fn ($m) => str_contains($m, 'access_denied') && str_contains($m, 'certificat'));

        $this->get(route('company.settings'))->assertSee('Ultima încercare')->assertSee('access_denied');
        $this->assertSame(0, SpvConnection::query()->count());
    }
}
