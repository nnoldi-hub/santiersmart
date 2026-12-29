<?php

namespace App\Modules\Billing\Livewire;

use App\Models\User;
use App\Modules\Billing\Mail\NewSignupNotice;
use App\Modules\Billing\Mail\WelcomeMail;
use App\Modules\Billing\Support\Billing;
use App\Modules\Tenancy\Actions\CreateTenant;
use App\Shared\Platform\Platform;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Înscrierea unei firme noi, cu probă gratuită (doar când SITESUPPLY_SIGNUP=true). */
#[Layout('layouts.guest')]
#[Title('Începe gratuit')]
class Signup extends Component
{
    public string $company = '';

    public string $cui = '';

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $password = '';

    public bool $terms = false;

    public bool $starterCatalog = true;

    /** firma găsită la ANAF după CUI (completează denumirea și adresa) */
    public ?array $anafCompany = null;

    public function updatedCui(): void
    {
        $this->anafCompany = null;
        if (! config('sitesupply.saas.signup') || \App\Shared\Anaf\AnafClient::normalizeCui($this->cui) === null) {
            $this->resetErrorBag('cui');

            return;
        }
        $company = \App\Shared\Anaf\AnafLookup::run($this, 'cui', $this->cui, 20);
        if ($company) {
            $this->anafCompany = $company;
            $this->company = trim($this->company) !== '' ? $this->company : $company['name'];
        }
    }

    /** capcană pentru roboți: câmp ascuns, rămâne gol la oameni */
    public string $website = '';

    public function mount(): void
    {
        abort_unless(config('sitesupply.saas.signup'), 404);
        if (Auth::check()) {
            $this->redirect(route('dashboard'));
        }
    }

    public function register(CreateTenant $action): void
    {
        abort_unless(config('sitesupply.saas.signup'), 404);
        $key = 'signup:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Prea multe încercări. Încearcă din nou peste o oră.');

            return;
        }
        RateLimiter::hit($key, 3600);

        if ($this->website !== '') {
            abort(422);
        }

        $data = $this->validate([
            'company' => ['required', 'string', 'max:190'],
            'cui' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
            'terms' => ['accepted'],
        ], [
            'email.unique' => 'Există deja un cont cu acest email. Intră în cont sau folosește „Am uitat parola”.',
            'terms.accepted' => 'Trebuie să accepți Termenii de utilizare și Politica de confidențialitate.',
        ], ['company' => 'denumirea firmei', 'name' => 'numele tău', 'password' => 'parola', 'phone' => 'telefonul']);

        [$tenant, $user] = $action->handle(
            ['name' => $data['company'], 'cui' => $data['cui'] ?: null, 'email' => $data['email']],
            ['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']],
        );
        $days = (int) config('sitesupply.saas.trial_days', 30);
        $tenant->forceFill(['plan' => 'trial', 'trial_ends_at' => now()->addDays($days)->endOfDay()])->save();
        $tenant->putSetting('billing.managed', true);
        if ($this->anafCompany && \App\Shared\Anaf\AnafClient::normalizeCui($data['cui']) === $this->anafCompany['cui']) {
            $tenant->forceFill(array_filter([
                'reg_com' => $this->anafCompany['reg_com'], 'address' => $this->anafCompany['address'],
                'city' => $this->anafCompany['city'], 'county' => $this->anafCompany['county'],
            ]))->save();
        }
        $tenant->putSetting('billing.signup_at', now()->toDateTimeString());
        $tenant->putSetting('legal.accepted_at', now()->toDateTimeString());
        $tenant->putSetting('legal.version', \App\Modules\Billing\Support\Legal::VERSION);
        $tenant->putSetting('legal.accepted_by', $data['email']);
        // promisiunea de preț afișată la înscriere rămâne salvată pe firmă, cu textul exact
        if (Billing::launchOfferOpen()) {
            $tenant->putSetting('billing.launch_offer', ['text' => Billing::launchOffer(), 'tiers' => Billing::priceTiers(), 'vat' => Billing::vatNote(), 'at' => now()->toDateTimeString()]);
        }
        if ($this->starterCatalog) {
            app(\App\Shared\Tenancy\CurrentTenant::class)->runAs($tenant, fn () => \App\Modules\Catalog\Support\StarterCatalog::install());
            $tenant->putSetting('catalog.starter_at', now()->toDateTimeString());
        }
        if ($data['phone']) {
            $user->forceFill(['phone' => $data['phone']])->save();
        }

        try {
            Mail::to($user->email)->send(new WelcomeMail($user->name, $tenant->name, $days, $tenant->trial_ends_at->format('d.m.Y'), Billing::launch()));
            if ($admins = Platform::admins()) {
                Mail::to($admins)->send(new NewSignupNotice($tenant->name, $data['cui'] ?: null, $user->name, $user->email, $data['phone'] ?: null));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        Auth::login($user);
        session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        session()->flash('success', Billing::launch()
            ? 'Bine ai venit! Folosești gratuit toate funcțiile până pe '.$tenant->trial_ends_at->format('d.m.Y').'. Începe cu un șantier și furnizorii tăi.'
            : 'Bine ai venit! Ai '.Billing::periodLabel($days).' de probă gratuită. Începe cu un șantier și furnizorii tăi.');
        // primul ecran: un șantier și o comandă de test, nu un panou gol
        $this->redirect(route('welcome'));
    }

    public function render()
    {
        return view('billing::signup', ['period' => Billing::periodLabel(), 'launch' => Billing::launch(), 'starterCount' => \App\Modules\Catalog\Support\StarterCatalog::count(),
            'offer' => Billing::launchOffer(), 'remaining' => Billing::launchOfferRemaining(),
            'firms' => (int) config('sitesupply.saas.launch_offer.firms'), 'lockMonths' => max(1, (int) config('sitesupply.saas.launch_offer.months', 12))]);
    }
}
