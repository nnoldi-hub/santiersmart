<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** v1.13: pagina de prezentare – calculator, video demo și studiu de caz din configurare. */
class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_has_positioning_flow_and_calculator(): void
    {
        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.launch' => true, 'sitesupply.saas.trial_days' => 180]);

        $this->get(route('landing'))->assertOk()
            ->assertSee('fără Excel-uri împrăștiate și telefoane pierdute')
            ->assertSee('Furnizorii nu au nevoie de cont')
            ->assertSee('Sună cunoscut?')
            ->assertSee('Fiecare om vede ce are de făcut')
            ->assertSee('Începi simplu, crești când ai nevoie')
            ->assertSee('Scule și echipamente')                 // modulele vin din aplicație
            ->assertSee('Întrebări frecvente')
            ->assertSee('Ce se întâmplă după 6 luni?')
            ->assertSee('Pentru firme de construcții cu 1–20 de șantiere active')
            ->assertSee('Primul șantier și prima comandă în circa 15 minute')
            ->assertSee('De la necesar la recepție, în patru pași')
            ->assertSee('Ce se schimbă față de Excel și WhatsApp')
            ->assertSee('Pentru cine e')
            ->assertSee('Poți recupera aproximativ')
            ->assertSee('Cât te costă aprovizionarea ținută în Excel?')
            ->assertSee('Estimare, nu promisiune')
            ->assertSee('Gratuit 6 luni')
            ->assertDontSee('Demo în 2 minute')        // fără video configurat
            ->assertDontSee('<blockquote', false);       // fără studiu de caz
    }

    public function test_video_and_case_study_appear_when_configured(): void
    {
        config(['sitesupply.saas.signup' => true,
            'sitesupply.saas.video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'sitesupply.saas.case' => ['quote' => 'Știm în fiecare dimineață ce lipsește.', 'author' => 'Ion Pop', 'role' => 'administrator',
                'company' => 'Firma Exemplu SRL', 'result' => '120 de comenzi în primele 3 luni.']]);

        $this->get(route('landing'))->assertOk()
            ->assertSee('Demo în 2 minute')->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('Știm în fiecare dimineață ce lipsește.')->assertSee('Ion Pop')->assertSee('120 de comenzi în primele 3 luni.');
    }

    public function test_launch_price_promise_appears_in_landing_terms_and_is_saved_at_signup(): void
    {
        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.launch' => true, 'sitesupply.saas.trial_days' => 180]);

        // fără preț stabilit: doar anunțul înainte de final
        $this->get(route('landing'))->assertOk()->assertDontSee('preț de lansare')->assertSee('Contul nu devine singur abonament plătit');
        $this->assertNull(\App\Modules\Billing\Support\Billing::launchOffer());

        config(['sitesupply.saas.launch_offer' => ['max_price' => 199, 'firms' => 2, 'months' => 12]]);
        $offer = 'Primele 2 firme înscrise păstrează după perioada gratuită un preț de lansare de cel mult 199 lei pe lună + TVA';
        $this->get(route('landing'))->assertOk()->assertSee($offer);
        $this->get(route('legal.terms'))->assertOk()->assertSee('Prețul de lansare')->assertSee($offer);

        // locurile se ocupă la înscriere; după ultimul loc oferta nu mai apare
        foreach (['Firma Unu SRL', 'Firma Doi SRL'] as $name) {
            $tenant = \App\Modules\Tenancy\Models\Tenant::factory()->create(['name' => $name]);
            $this->assertTrue(\App\Modules\Billing\Support\Billing::launchOfferOpen());
            $tenant->putSetting('billing.launch_offer', ['text' => \App\Modules\Billing\Support\Billing::launchOffer(), 'at' => now()->toDateTimeString()]);
        }
        $this->assertFalse(\App\Modules\Billing\Support\Billing::launchOfferOpen());
        $this->get(route('landing'))->assertOk()->assertDontSee($offer);
    }

    public function test_screenshots_replace_the_drawn_example_when_present(): void
    {
        config(['sitesupply.saas.signup' => true]);
        $dir = public_path('marketing');
        @mkdir($dir, 0777, true);
        $file = $dir.'/hero.png';
        $existed = is_file($file);
        if (! $existed) {
            file_put_contents($file, 'x');
        }

        try {
            $this->get(route('landing'))->assertOk()->assertSee('/marketing/hero.')->assertDontSee('Exemplu ilustrativ. În aplicație');
        } finally {
            if (! $existed) {
                @unlink($file);
                @rmdir($dir);
            }
        }
    }

    public function test_price_grid_by_active_sites_appears_on_landing_and_terms(): void
    {
        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.launch' => true, 'sitesupply.saas.trial_days' => 180,
            'sitesupply.saas.launch_offer' => ['tiers' => '2:149,5:299,*:499', 'firms' => 20, 'months' => 12, 'annual_months' => 10, 'vat_note' => '+ TVA']]);

        $this->get(route('landing'))->assertOk()
            ->assertSee('După 6 luni: un preț pe firmă, după câte șantiere ai active')
            ->assertSee('Până la 2 șantiere active')->assertSee('149 lei')->assertSee('sau 1.490 lei pe an')
            ->assertSee('Peste 5 șantiere active')->assertSee('499 lei')
            ->assertSee('Preț blocat')->assertSee('Primele 20 de firme înscrise păstrează după perioada gratuită prețul din grila de lansare')
            ->assertSee('până la 5 șantiere active – 299 lei/lună');   // și în întrebări

        $this->get(route('legal.terms'))->assertOk()
            ->assertSee('Prețul după perioada gratuită')->assertSee('până la 2 șantiere active – 149 lei pe lună sau 1.490 lei pe an')
            ->assertSee('peste 5 șantiere active – de la 499 lei pe lună');

        $this->assertSame(149, \App\Modules\Billing\Support\Billing::tierFor(0)['monthly']);
        $this->assertSame(299, \App\Modules\Billing\Support\Billing::tierFor(3)['monthly']);
        $this->assertTrue(\App\Modules\Billing\Support\Billing::tierFor(12)['from']);

        // fără plătitor de TVA, textul de lângă preț se schimbă
        config(['sitesupply.saas.launch_offer.vat_note' => 'preț final, fără TVA']);
        $this->get(route('landing'))->assertOk()->assertSee('preț final, fără TVA')->assertDontSee('+ TVA');
    }

    public function test_launch_places_setup_help_and_honest_reception_texts(): void
    {
        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.launch' => true, 'sitesupply.saas.trial_days' => 180,
            'sitesupply.saas.contact_email' => 'contact@exemplu.ro',
            'sitesupply.saas.launch_offer' => ['tiers' => '2:149,5:299,*:499', 'firms' => 20, 'months' => 12, 'annual_months' => 10, 'vat_note' => '+ TVA'],
            'sitesupply.ocr' => ['driver' => 'demo']]);

        \App\Modules\Tenancy\Models\Tenant::factory()->create()->putSetting('billing.launch_offer', ['text' => 'x']);
        \App\Modules\Tenancy\Models\Tenant::factory()->create()->putSetting('billing.launch_offer', ['text' => 'x']);

        $this->get(route('landing'))->assertOk()
            ->assertSee('preț blocat 12 luni pentru primele 20 de firme')
            ->assertSee('Mai sunt 18 locuri')
            ->assertSee('Îți configurăm noi primul șantier')
            ->assertSee('subject='.rawurlencode('Configurare primul șantier'), false)   // în link, subiectul e codat
            ->assertSee('comenzi dublate sau diferențe pe factură')
            ->assertSee('vezi doar unde arde')
            ->assertSee('Poza rămâne în telefon și pleacă singură când revine rețeaua')
            ->assertSee('Șeful meu de șantier nu se descurcă cu aplicațiile')
            ->assertSee('149–299 lei pe lună pentru toată firma')
            ->assertSee('începe de la 149 lei pe lună (până la 2 șantiere active)')   // varianta pentru sume mici
            ->assertSee('Primele 6 luni sunt gratuite')
            ->assertDontSee('completat de mână');            // fără AI, nu promitem citirea scrisului de mână

        config(['sitesupply.ocr' => ['driver' => 'claude', 'claude' => ['key' => 'cheie-test']]]);
        $this->get(route('landing'))->assertOk()->assertSee('tipărit sau completat de mână');

        // ultimul loc și locuri ocupate
        config(['sitesupply.saas.launch_offer.firms' => 3]);
        $this->get(route('landing'))->assertOk()->assertSee('Mai este un loc');
        config(['sitesupply.saas.launch_offer.firms' => 2]);
        $this->get(route('landing'))->assertOk()->assertSee('Locurile cu preț blocat s-au ocupat');
    }
}
