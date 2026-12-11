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
            ->assertSee('Fără Excel-uri, telefoane și urmărirea manuală a comenzilor')
            ->assertSee('Merge cu orice furnizor care primește email')
            ->assertSee('Drumul unei comenzi')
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
}
