<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\Livewire\Signup;
use App\Modules\Billing\Livewire\Subscription;
use App\Modules\Billing\Mail\NewSignupNotice;
use App\Modules\Billing\Mail\SubscriptionRequest;
use App\Modules\Billing\Mail\WelcomeMail;
use App\Modules\Billing\Support\Billing;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Shared\Platform\PlatformIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/** Etapa 4: înscriere firmă nouă cu probă, expirare, cerere de abonament, activare din Platformă. */
class SignupTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    private function signup(): User
    {
        Mail::fake();
        Livewire::test(Signup::class)
            ->set('company', 'Constructii Test SRL')->set('cui', 'RO123')
            ->set('name', 'Ana Pop')->set('email', 'ana@constructii.test')->set('phone', '0740123456')
            ->set('password', 'parola1234')->set('terms', true)
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        return User::query()->withoutGlobalScopes()->where('email', 'ana@constructii.test')->sole();
    }

    public function test_signup_is_off_by_default(): void
    {
        config(['sitesupply.saas.signup' => false]);
        $this->get('/inregistrare')->assertNotFound();
        $this->get('/prezentare')->assertNotFound();
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_new_company_signs_up_and_gets_a_trial(): void
    {
        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.trial_days' => 30, 'sitesupply.platform.admins' => 'noldi@exemplu.test']);
        $this->get('/')->assertRedirect(route('landing'));
        $this->get(route('landing'))->assertOk()->assertSee('Începe gratuit');
        $this->get(route('signup'))->assertOk();

        $user = $this->signup();
        $tenant = Tenant::query()->findOrFail($user->tenant_id);

        $this->assertSame('Constructii Test SRL', $tenant->name);
        $this->assertSame(Role::Admin, $user->role);
        $this->assertTrue(Billing::managed($tenant));
        $this->assertSame('proba', Billing::status($tenant));
        $this->assertSame(30, Billing::daysLeft($tenant));
        $this->assertAuthenticatedAs($user);
        Mail::assertSent(WelcomeMail::class, fn ($m) => $m->hasTo('ana@constructii.test'));
        Mail::assertSent(NewSignupNotice::class, fn ($m) => $m->hasTo('noldi@exemplu.test'));

        $this->get(route('dashboard'))->assertOk()->assertSee('Perioadă de probă');
    }

    public function test_bots_and_duplicate_emails_are_refused(): void
    {
        config(['sitesupply.saas.signup' => true]);
        $this->createTenantUser(Role::Admin, null, ['email' => 'ana@constructii.test']);

        Livewire::test(Signup::class)
            ->set('company', 'X')->set('name', 'Ana')->set('email', 'ana@constructii.test')->set('password', 'parola1234')->set('terms', true)
            ->call('register')->assertHasErrors('email');

        Livewire::test(Signup::class)
            ->set('company', 'X')->set('name', 'Ana')->set('email', 'alt@constructii.test')->set('password', 'parola1234')->set('terms', false)
            ->call('register')->assertHasErrors('terms');
    }

    public function test_expired_trial_shows_only_subscription_page_until_paid(): void
    {
        config(['sitesupply.saas.signup' => true, 'sitesupply.platform.admins' => 'noldi@exemplu.test']);
        $user = $this->signup();
        $this->actingAsTenantUser($user);

        $this->travel(31)->days();
        $this->assertSame('expirat', Billing::status($user->tenant->fresh()));
        $this->get(route('orders.index'))->assertRedirect(route('subscription.index'));
        $this->get(route('subscription.index'))->assertOk()->assertSee('s-a încheiat');

        Mail::fake();
        Livewire::test(Subscription::class)->set('plan', 'Firmă')->set('period', 'anual')->call('request');
        Mail::assertSent(SubscriptionRequest::class, fn ($m) => $m->hasTo('noldi@exemplu.test') && $m->period === 'anual');

        // adminul aplicației marchează plata
        $me = $this->createTenantUser(Role::Admin, null, ['email' => 'noldi@exemplu.test']);
        $this->actingAsTenantUser($me);
        Livewire::test(PlatformIndex::class)->call('activate', $user->tenant_id, 12);

        $tenant = Tenant::query()->find($user->tenant_id);
        $this->assertSame('activ', Billing::status($tenant));
        $this->assertSame(now()->addMonthsNoOverflow(12)->toDateString(), $tenant->setting('billing.paid_until'));

        $this->actingAsTenantUser($user->fresh());
        $this->get(route('orders.index'))->assertOk();
    }

    public function test_companies_not_signed_up_are_never_blocked(): void
    {
        $admin = $this->createTenantUser(Role::Admin);
        $admin->tenant->forceFill(['trial_ends_at' => now()->subYear()])->save();   // ex. firma prietenului, creată demult
        $this->actingAsTenantUser($admin);

        $this->assertSame('negestionat', Billing::status($admin->tenant));
        $this->get(route('orders.index'))->assertOk();
        $this->get(route('subscription.index'))->assertNotFound();
    }

    public function test_launch_program_is_free_without_prices_or_blocking(): void
    {
        config(['sitesupply.saas.signup' => true, 'sitesupply.saas.launch' => true, 'sitesupply.saas.trial_days' => 180,
            'sitesupply.saas.plans.0.price' => 99]);

        $this->get(route('landing'))->assertOk()
            ->assertSee('Începe gratuit 6 luni')->assertSee('Gratuit 6 luni')->assertSee('nu emitem facturi')
            ->assertDontSee('Prețuri simple')->assertDontSee('/ lună');
        $this->get(route('signup'))->assertOk()->assertSee('Încearcă gratuit 6 luni')->assertSee('Program de lansare');

        $user = $this->signup();
        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        $this->assertSame(180, Billing::daysLeft($tenant));
        Mail::assertSent(WelcomeMail::class, fn ($m) => $m->launch && $m->until === $tenant->trial_ends_at->format('d.m.Y'));

        $this->actingAsTenantUser($user);
        $this->get(route('dashboard'))->assertOk()->assertSee('Program de lansare')->assertDontSee('Perioadă de probă');
        $this->get(route('subscription.index'))->assertOk()->assertSee('Nu ai nimic de plătit')->assertDontSee('Cere abonamentul')->assertDontSee('/ lună');

        // la final contul NU se blochează cât timp suntem în lansare
        $this->travel(181)->days();
        $this->assertSame('expirat', Billing::status($tenant->fresh()));
        $this->assertFalse(Billing::blocked($tenant->fresh()));
        $this->get(route('orders.index'))->assertOk();
        $this->get(route('subscription.index'))->assertOk()->assertSee('contul rămâne deschis');
    }

    public function test_free_period_is_described_in_words(): void
    {
        $this->assertSame('6 luni', Billing::periodLabel(180));
        $this->assertSame('un an', Billing::periodLabel(360));
        $this->assertSame('30 de zile', Billing::periodLabel(30));
        $this->assertSame('14 zile', Billing::periodLabel(14));
        $this->assertSame('o zi', Billing::periodLabel(1));
    }
}
