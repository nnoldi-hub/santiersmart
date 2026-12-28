<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * v1.16: vitrina pe domeniul principal. Rădăcina arată prezentarea, adresele vechi merg la instalarea mutată.
 */
class MarketingHostTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function product(): void
    {
        config([
            'app.url' => 'https://app.santiersmart.ro',
            'sitesupply.saas.signup' => true,
            'sitesupply.saas.launch' => true,
            'sitesupply.saas.marketing_host' => 'santiersmart.ro',
            'sitesupply.saas.legacy_url' => 'https://firma.santiersmart.ro',
        ]);
    }

    public function test_root_of_marketing_domain_shows_landing_with_links_to_the_app(): void
    {
        $this->product();

        $this->get('https://santiersmart.ro/')->assertOk()
            ->assertSee('Știi oricând ce s-a comandat')
            ->assertSee('https://app.santiersmart.ro/inregistrare', false)
            ->assertSee('https://app.santiersmart.ro/login', false);
    }

    public function test_old_addresses_go_to_the_moved_install_keeping_path_and_query(): void
    {
        $this->product();

        $this->get('https://santiersmart.ro/login')->assertStatus(301)->assertRedirect('https://firma.santiersmart.ro/login');
        $this->get('https://santiersmart.ro/comenzi/12?tab=linii')->assertStatus(301)->assertRedirect('https://firma.santiersmart.ro/comenzi/12?tab=linii');
        // adresa veche a prezentării rămâne pe vitrină
        $this->get('https://santiersmart.ro/prezentare')->assertStatus(301)->assertRedirect('https://santiersmart.ro/');
        $this->get('https://santiersmart.ro/prezentare?utm_source=fb')->assertRedirect('https://santiersmart.ro/?utm_source=fb');
        $this->get('https://santiersmart.ro/adresa-care-nu-exista')->assertRedirect('https://firma.santiersmart.ro/adresa-care-nu-exista');
        // un formular trimis dintr-un tab vechi păstrează metoda
        $this->post('https://santiersmart.ro/livewire/update')->assertStatus(308)->assertRedirect('https://firma.santiersmart.ro/livewire/update');
    }

    public function test_signup_goes_to_the_app_and_legal_pages_stay(): void
    {
        $this->product();

        $this->get('https://santiersmart.ro/inregistrare')->assertRedirect('https://app.santiersmart.ro/inregistrare');
        $this->get('https://santiersmart.ro/termeni')->assertOk()->assertSee('Termeni');
        $this->get('https://santiersmart.ro/confidentialitate')->assertOk();
    }

    public function test_www_goes_to_the_bare_domain(): void
    {
        $this->product();

        $this->get('https://www.santiersmart.ro/?utm_source=x')->assertStatus(301)->assertRedirect('https://santiersmart.ro/?utm_source=x');
    }

    public function test_app_domain_opens_login_and_presentation_has_one_address(): void
    {
        $this->product();

        $this->get('https://app.santiersmart.ro/')->assertRedirect('https://app.santiersmart.ro/login');
        $this->get('https://app.santiersmart.ro/prezentare')->assertStatus(301)->assertRedirect('https://santiersmart.ro/');
        $this->get('https://app.santiersmart.ro/login')->assertOk();
    }

    public function test_without_signup_the_marketing_host_does_nothing(): void
    {
        // instalarea unei firme (înscriere oprită): setarea nu are niciun efect
        config(['sitesupply.saas.signup' => false, 'sitesupply.saas.marketing_host' => 'santiersmart.ro', 'sitesupply.saas.legacy_url' => 'https://firma.santiersmart.ro']);

        $this->get('https://santiersmart.ro/login')->assertOk();
        $this->get('https://santiersmart.ro/')->assertRedirect();
        $this->assertStringNotContainsString('firma.santiersmart.ro', (string) $this->get('https://santiersmart.ro/')->headers->get('Location'));
    }

    public function test_logged_in_user_on_app_domain_still_reaches_dashboard(): void
    {
        $this->product();
        $user = $this->createTenantUser();

        $this->actingAs($user)->get('https://app.santiersmart.ro/')
            ->assertRedirect('https://app.santiersmart.ro/'.ltrim(route('dashboard', absolute: false), '/'));
    }

    public function test_english_signup_addresses_lead_to_signup(): void
    {
        $this->product();

        $this->get('https://app.santiersmart.ro/register')->assertStatus(301)->assertRedirect('https://app.santiersmart.ro/inregistrare');
        $this->get('https://app.santiersmart.ro/signup')->assertRedirect('https://app.santiersmart.ro/inregistrare');
        $this->get('https://santiersmart.ro/register')->assertRedirect('https://app.santiersmart.ro/inregistrare');

        config(['sitesupply.saas.signup' => false]);
        $this->get('/register')->assertNotFound();
    }

    public function test_phone_app_manifest_uses_the_app_name(): void
    {
        config(['app.name' => 'Șantier Smart']);

        $this->get('/aplicatie.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('short_name', 'Șantier Smart')
            ->assertJsonPath('start_url', '/dashboard?source=pwa');
    }

    public function test_search_engines_index_the_showcase_but_not_the_app(): void
    {
        $this->product();

        $this->get('https://santiersmart.ro/robots.txt')->assertOk()
            ->assertSee('Allow: /')->assertSee('Sitemap: https://santiersmart.ro/sitemap.xml');
        $this->get('https://app.santiersmart.ro/robots.txt')->assertOk()->assertSee('Disallow: /');

        $this->get('https://santiersmart.ro/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>https://santiersmart.ro/</loc>', false)
            ->assertSee('<loc>https://santiersmart.ro/termeni</loc>', false);
        $this->get('https://app.santiersmart.ro/sitemap.xml')->assertNotFound();

        $this->get('https://santiersmart.ro/')->assertOk()
            ->assertSee('<link rel="canonical" href="https://santiersmart.ro/">', false)
            ->assertSee('og:title', false)
            ->assertSee('"@type":"SoftwareApplication"', false)
            ->assertSee('"@type":"WebSite"', false)
            ->assertDontSee('noindex', false);
        $this->get('https://santiersmart.ro/termeni')->assertOk()
            ->assertSee('<link rel="canonical" href="https://santiersmart.ro/termeni">', false);

        // login-ul și restul aplicației nu apar în căutări
        $this->get('https://app.santiersmart.ro/login')->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_install_without_showcase_blocks_search_engines(): void
    {
        config(['sitesupply.saas.signup' => false]);

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
        $this->get('/sitemap.xml')->assertNotFound();
    }

    public function test_brand_name_and_aliases_reach_title_description_and_structured_data(): void
    {
        $this->product();
        config(['app.name' => 'SantierSmart', 'sitesupply.saas.brand_aliases' => 'Șantier Smart, Santier Smart', 'sitesupply.saas.trial_days' => 180]);

        $this->get('https://santiersmart.ro/')->assertOk()
            ->assertSee('<title>SantierSmart – aprovizionare și materiale pentru șantiere</title>', false)
            ->assertSee('SantierSmart: program de aprovizionare pentru firme de construcții')
            ->assertSee('"alternateName":["Șantier Smart","Santier Smart"]', false)
            ->assertSee('"name":"SantierSmart"', false);
    }
}
