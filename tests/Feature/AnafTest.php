<?php

namespace Tests\Feature;

use App\Modules\Billing\Livewire\Signup;
use App\Modules\Suppliers\Livewire\Index as SupplierIndex;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Livewire\Company\Settings;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Anaf\AnafClient;
use App\Shared\Anaf\SupplierStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.9: date firmă de la ANAF după CUI + verificarea furnizorilor (inactiv / radiat / TVA). */
class AnafTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function anafRow(int $cui, string $name, bool $vat = true, bool $inactive = false): array
    {
        return [
            'date_generale' => ['cui' => $cui, 'denumire' => $name, 'adresa' => 'JUD. BACĂU, MUN. BACĂU, STR. ŢEPEŞ VODĂ, NR.1', 'nrRegCom' => 'J04/2621/2003',
                'telefon' => '0234513330', 'codPostal' => '600000', 'stare_inregistrare' => 'INREGISTRAT din data 26.08.2003'],
            'inregistrare_scop_Tva' => ['scpTVA' => $vat],
            'stare_inactiv' => ['statusInactivi' => $inactive, 'dataRadiere' => ''],
            'adresa_sediu_social' => ['sdenumire_Strada' => 'Str. Ţepeş Vodă', 'snumar_Strada' => '1', 'sdenumire_Localitate' => 'MUN. BACĂU',
                'sdenumire_Judet' => 'BACĂU', 'sdetalii_Adresa' => '', 'scod_Postal' => '600000'],
        ];
    }

    private function fakeAnaf(array $rows, array $notFound = []): void
    {
        Http::fake(['webservicesp.anaf.ro/*' => Http::response(['cod' => 200, 'message' => 'SUCCESS', 'found' => $rows, 'notFound' => $notFound])]);
    }

    public function test_cui_is_normalized_and_response_parsed(): void
    {
        $this->assertSame('14399840', AnafClient::normalizeCui(' RO 14399840 '));
        $this->assertNull(AnafClient::normalizeCui('abc'));

        $c = AnafClient::parse($this->anafRow(14399840, 'DEDEMAN SRL'));
        $this->assertSame('DEDEMAN SRL', $c['name']);
        $this->assertSame('Str. Țepeș Vodă nr. 1', $c['address']);
        $this->assertSame('Mun. Bacău', $c['city']);
        $this->assertSame('Bacău', $c['county']);
        $this->assertTrue($c['vat']);
        $this->assertFalse($c['inactive']);
    }

    public function test_company_settings_are_filled_from_anaf(): void
    {
        $this->fakeAnaf([$this->anafRow(14399840, 'DEDEMAN SRL')]);
        $this->actingAsTenantUser($this->createTenantUser(Role::Admin));

        Livewire::test(Settings::class)->set('name', 'Firma Mea')->set('cui', 'RO14399840')->call('fillFromAnaf')
            ->assertHasNoErrors()
            ->assertSet('name', 'Firma Mea')            // denumirea scrisă rămâne
            ->assertSet('reg_com', 'J04/2621/2003')->assertSet('city', 'Mun. Bacău')->assertSet('county', 'Bacău');
    }

    public function test_anaf_down_or_unknown_cui_gives_a_clear_message(): void
    {
        $this->actingAsTenantUser($this->createTenantUser(Role::Admin));

        Http::fake(['webservicesp.anaf.ro/*' => Http::response('eroare', 503)]);
        Livewire::test(Settings::class)->set('cui', '14399840')->call('fillFromAnaf')->assertHasErrors('cui');

        Http::fake(['webservicesp.anaf.ro/*' => Http::response(['found' => [], 'notFound' => [99999999]])]);
        Livewire::test(Settings::class)->set('cui', '99999999')->call('fillFromAnaf')->assertHasErrors('cui');

        Livewire::test(Settings::class)->set('cui', 'xyz')->call('fillFromAnaf')->assertHasErrors('cui');
    }

    public function test_supplier_is_filled_and_inactive_status_is_shown(): void
    {
        $this->fakeAnaf([$this->anafRow(12345678, 'FURNIZOR PROBLEMĂ SRL', vat: false, inactive: true)]);
        $this->actingAsTenantUser($this->createTenantUser(Role::Admin));

        Livewire::test(SupplierIndex::class)->call('create')->set('form.cui', '12345678')->call('fillFromAnaf')
            ->assertSet('form.name', 'FURNIZOR PROBLEMĂ SRL')
            ->call('save')->assertHasNoErrors()
            ->assertSee('Inactiv la ANAF');

        $supplier = Supplier::query()->sole();
        $this->assertTrue($supplier->setting('anaf.inactive'));
        $this->assertSame('red', SupplierStatus::warning($supplier)['level']);
        $this->get(route('suppliers.show', $supplier->id))->assertOk()->assertSee('inactiv fiscal');
    }

    public function test_weekly_check_marks_suppliers_and_announces_new_problems(): void
    {
        Mail::fake();
        $admin = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($admin);
        $ok = Supplier::create(['name' => 'Bun', 'cui' => 'RO14399840', 'is_active' => true]);
        $bad = Supplier::create(['name' => 'Rău', 'cui' => '12345678', 'is_active' => true]);
        Supplier::create(['name' => 'Fără CUI', 'is_active' => true]);

        $this->fakeAnaf([$this->anafRow(14399840, 'DEDEMAN SRL'), $this->anafRow(12345678, 'RĂU SRL', inactive: true)]);
        $this->artisan('sitesupply:anaf-verifica')->expectsOutputToContain('probleme noi anunțate: 1')->assertSuccessful();

        $this->assertNull(SupplierStatus::warning($ok->fresh()));
        $this->assertSame('Inactiv la ANAF', SupplierStatus::warning($bad->fresh())['short']);

        // a doua rulare: problema nu mai e „nouă”
        $this->artisan('sitesupply:anaf-verifica')->expectsOutputToContain('probleme noi anunțate: 0')->assertSuccessful();
    }

    public function test_signup_fills_company_from_cui(): void
    {
        Mail::fake();
        config(['sitesupply.saas.signup' => true]);
        $this->fakeAnaf([$this->anafRow(14399840, 'DEDEMAN SRL')]);

        Livewire::test(Signup::class)->set('cui', 'RO14399840')
            ->assertSet('company', 'DEDEMAN SRL')->assertSee('Găsit la ANAF')
            ->set('name', 'Ana')->set('email', 'ana@test.ro')->set('password', 'parola1234')->set('terms', true)->set('starterCatalog', false)
            ->call('register')->assertHasNoErrors();

        $tenant = Tenant::query()->where('name', 'DEDEMAN SRL')->sole();
        $this->assertSame('J04/2621/2003', $tenant->reg_com);
        $this->assertSame('Bacău', $tenant->county);
    }
}
