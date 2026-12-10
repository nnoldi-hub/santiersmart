<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Livewire\Signup;
use App\Modules\Billing\Mail\LaunchEndingNotice;
use App\Modules\Billing\Support\Legal;
use App\Modules\Catalog\Livewire\Products;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\StarterCatalog;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** v1.7: catalog de pornire, Termeni / Confidențialitate, anunțul de final al programului de lansare. */
class LaunchCatalogTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function signup(bool $catalog = true, string $email = 'ana@constructii.test'): User
    {
        Livewire::test(Signup::class)
            ->set('company', 'Constructii Test SRL')->set('name', 'Ana Pop')->set('email', $email)
            ->set('password', 'parola1234')->set('terms', true)->set('starterCatalog', $catalog)
            ->call('register')->assertHasNoErrors();

        return User::query()->withoutGlobalScopes()->where('email', $email)->sole();
    }

    private function productsOf(User $user): int
    {
        return Product::query()->withoutGlobalScopes()->where('tenant_id', $user->tenant_id)->count();
    }

    public function test_signup_can_start_with_the_starter_catalog(): void
    {
        Mail::fake();
        config(['sitesupply.saas.signup' => true]);

        $with = $this->signup(true);
        $this->assertSame(StarterCatalog::count(), $this->productsOf($with));
        $this->assertGreaterThan(150, StarterCatalog::count());
        $this->assertSame(Legal::VERSION, Tenant::query()->find($with->tenant_id)->setting('legal.version'));

        auth()->logout();
        $without = $this->signup(false, 'dan@constructii.test');
        $this->assertSame(0, $this->productsOf($without));
    }

    public function test_starter_catalog_is_offered_only_to_new_companies_and_never_duplicates(): void
    {
        // firmă existentă cu materiale (ex. firma prietenului): nu vede oferta
        $old = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($old);
        Product::create(['name' => 'Ciment CEM II/A-LL 42,5R, sac 40 kg', 'unit' => 'sac']);
        Livewire::test(Products::class)->assertDontSee('Pornești cu catalogul de bază');

        // aceeași firmă poate totuși adăuga catalogul fără dubluri (materialul existent nu se repetă)
        $this->assertSame(StarterCatalog::count() - 1, StarterCatalog::install());
        $this->assertSame(0, StarterCatalog::install());

        // firmă nouă, fără materiale: vede oferta, o acceptă, oferta dispare
        $new = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($new);
        Livewire::test(Products::class)->assertSee('Pornești cu catalogul de bază')
            ->call('installStarter')
            ->assertDontSee('Pornești cu catalogul de bază');
        $this->assertSame(StarterCatalog::count(), Product::query()->count());
    }

    public function test_starter_catalog_can_be_dismissed(): void
    {
        $new = $this->createTenantUser(Role::Admin);
        $this->actingAsTenantUser($new);
        Livewire::test(Products::class)->call('dismissStarter');
        Livewire::test(Products::class)->assertDontSee('Pornești cu catalogul de bază');
        $this->assertSame(0, Product::query()->count());
    }

    public function test_legal_pages_are_public_while_signup_is_on(): void
    {
        config(['sitesupply.saas.signup' => false]);
        $this->get('/termeni')->assertNotFound();
        $this->get('/confidentialitate')->assertNotFound();

        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.launch' => true, 'sitesupply.saas.trial_days' => 180,
            'sitesupply.saas.operator' => 'Ion Popescu', 'sitesupply.ocr.claude.key' => 'cheie-test']);
        $this->get(route('legal.terms'))->assertOk()->assertSee('Termeni de utilizare')->assertSee('Ion Popescu')->assertSee('gratuită 6 luni');
        $this->get(route('legal.privacy'))->assertOk()->assertSee('Politica de confidențialitate')->assertSee('Anthropic')->assertSee('ANSPDCP');
        $this->get(route('signup'))->assertOk()->assertSee(route('legal.terms'))->assertSee('catalogul de bază');
        $this->get(route('landing'))->assertOk()->assertSee(route('legal.privacy'));

        config(['sitesupply.ocr.claude.key' => '']);
        $this->get(route('legal.privacy'))->assertDontSee('Anthropic');
    }

    public function test_launch_end_is_announced_once_thirty_days_before(): void
    {
        Mail::fake();
        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.launch' => true, 'sitesupply.saas.trial_days' => 180,
            'sitesupply.platform.admins' => 'noldi@exemplu.test']);
        $user = $this->signup(false);

        $this->travel(100)->days();
        $this->artisan('sitesupply:anunt-lansare')->assertSuccessful();
        Mail::assertNotSent(LaunchEndingNotice::class);

        $this->travel(52)->days();   // ziua 152: mai sunt < 30 de zile
        $this->artisan('sitesupply:anunt-lansare')->assertSuccessful();
        $this->artisan('sitesupply:anunt-lansare')->assertSuccessful();   // a doua oară nu se mai trimite
        Mail::assertSent(LaunchEndingNotice::class, 1);
        Mail::assertSent(LaunchEndingNotice::class, fn ($m) => $m->hasTo($user->email));

        // cu lansarea oprită nu se trimite nimic
        config(['sitesupply.saas.launch' => false]);
        $this->artisan('sitesupply:anunt-lansare')->expectsOutputToContain('nu e pornit')->assertSuccessful();
    }
}
