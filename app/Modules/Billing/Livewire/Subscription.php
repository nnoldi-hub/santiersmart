<?php

namespace App\Modules\Billing\Livewire;

use App\Modules\Billing\Mail\SubscriptionRequest;
use App\Modules\Billing\Support\Billing;
use App\Shared\Platform\Platform;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Pagina „Abonament” a unei firme înscrise singure: cât mai e din probă, cererea de abonament (factură + transfer). */
#[Layout('layouts.app')]
#[Title('Abonament')]
class Subscription extends Component
{
    public string $plan = '';

    public string $period = 'lunar';

    public string $billingDetails = '';

    public function mount(): void
    {
        abort_unless(Billing::managed(app(CurrentTenant::class)->get()), 404);
        $this->plan = (string) (config('sitesupply.saas.plans.0.name') ?? '');
        $tenant = app(CurrentTenant::class)->get();
        $this->billingDetails = trim($tenant->name."\n".($tenant->cui ? 'CUI '.$tenant->cui."\n" : '').($tenant->address ?? ''));
    }

    public function request(): void
    {
        $this->authorize('manage-company');
        abort_if(Billing::launch(), 404);   // în lansare nu se cere abonament
        $this->validate([
            'plan' => ['required', 'string', 'max:60'],
            'period' => ['required', 'in:lunar,anual'],
            'billingDetails' => ['required', 'string', 'min:5', 'max:1000'],
        ], [], ['billingDetails' => 'datele de facturare']);

        $tenant = app(CurrentTenant::class)->get();
        $tenant->putSetting('billing.requested_at', now()->toDateTimeString());
        $tenant->putSetting('billing.requested_plan', $this->plan.' · '.$this->period);

        try {
            if ($admins = Platform::admins()) {
                Mail::to($admins)->send(new SubscriptionRequest($tenant->name, $tenant->id, $this->plan, $this->period, $this->billingDetails, Auth::user()->name, Auth::user()->email));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $this->dispatch('toast', type: 'success', message: 'Cererea a fost trimisă. Primești factura pe email; după plată abonamentul se activează.');
    }

    public function render()
    {
        $tenant = app(CurrentTenant::class)->get();

        return view('billing::subscription', [
            'tenant' => $tenant,
            'status' => Billing::status($tenant),
            'days' => Billing::daysLeft($tenant),
            'paidUntil' => Billing::paidUntil($tenant),
            'plans' => config('sitesupply.saas.plans', []),
            'requestedAt' => $tenant->setting('billing.requested_at'),
            'contact' => config('sitesupply.saas.contact_email'),
            'launch' => Billing::launch(),
        ]);
    }
}
