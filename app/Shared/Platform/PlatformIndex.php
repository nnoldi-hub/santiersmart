<?php

namespace App\Shared\Platform;

use App\Models\User;
use App\Modules\Tenancy\Actions\CreateTenant;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Pagina „Platformă”: toate firmele, firmă nouă, intrare ca administrator, suspendare. */
#[Layout('layouts.app')]
#[Title('Platformă')]
class PlatformIndex extends Component
{
    public bool $showForm = false;

    public string $company = '';

    public string $cui = '';

    public string $admin_name = '';

    public string $admin_email = '';

    public string $admin_password = '';

    public function mount(): void
    {
        abort_unless(Platform::allowed(), 404);
    }

    public function create(CreateTenant $action): void
    {
        abort_unless(Platform::allowed(), 404);

        $data = $this->validate([
            'company' => ['required', 'string', 'max:190'],
            'cui' => ['nullable', 'string', 'max:30'],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'admin_password' => ['required', 'string', 'min:8'],
        ], [
            'admin_email.unique' => 'Există deja un cont cu acest email (folosește de ex. adresa+test@gmail.com).',
        ], ['company' => 'denumirea firmei', 'admin_name' => 'numele administratorului', 'admin_email' => 'emailul', 'admin_password' => 'parola']);

        [$tenant] = $action->handle(
            ['name' => $data['company'], 'cui' => $data['cui'] ?: null],
            ['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => $data['admin_password']],
        );

        $this->reset(['company', 'cui', 'admin_name', 'admin_email', 'admin_password', 'showForm']);
        $this->dispatch('toast', type: 'success', message: 'Firma „'.$tenant->name.'” a fost creată. Apasă „Intră” ca să lucrezi în ea.');
    }

    /** Prelungește proba unei firme înscrise singure. */
    public function extendTrial(int $id, int $days = 14): void
    {
        abort_unless(Platform::allowed(), 404);
        $tenant = Tenant::query()->findOrFail($id);
        $from = $tenant->trial_ends_at && $tenant->trial_ends_at->isFuture() ? $tenant->trial_ends_at : now();
        $tenant->forceFill(['trial_ends_at' => $from->copy()->addDays($days)->endOfDay()])->save();
        $this->dispatch('toast', type: 'success', message: 'Proba e prelungită până pe '.$tenant->trial_ends_at->format('d.m.Y').'.');
    }

    /** Plata a intrat: abonament activ încă N luni (de la sfârșitul celui curent, dacă mai e valabil). */
    public function activate(int $id, int $months): void
    {
        abort_unless(Platform::allowed(), 404);
        abort_unless(in_array($months, [1, 12], true), 400);
        $tenant = Tenant::query()->findOrFail($id);
        $paid = \App\Modules\Billing\Support\Billing::paidUntil($tenant);
        $from = $paid && $paid->isFuture() ? $paid : now();
        $until = $from->copy()->addMonthsNoOverflow($months)->toDateString();

        $tenant->forceFill(['plan' => 'activ'])->save();
        $tenant->putSetting('billing.managed', true);
        $tenant->putSetting('billing.paid_until', $until);
        $tenant->putSetting('billing.requested_at', null);
        $this->dispatch('toast', type: 'success', message: 'Abonament activ până pe '.\Illuminate\Support\Carbon::parse($until)->format('d.m.Y').'.');
    }

    /** Firmă demo pentru prezentări, cu date realiste datate față de azi. */
    public function createDemo(DemoCompany $demo): void
    {
        abort_unless(Platform::allowed(), 404);
        $tenant = $demo->create();
        $this->dispatch('toast', type: 'success', message: 'Firma demo e gata (#'.$tenant->id.'). Apasă „Intră” ca s-o prezinți.');
    }

    public function deleteDemo(int $id, DemoCompany $demo): void
    {
        abort_unless(Platform::allowed(), 404);
        $tenant = Tenant::query()->findOrFail($id);
        abort_unless(DemoCompany::isDemo($tenant), 403);
        $demo->delete($tenant);
        $this->dispatch('toast', type: 'success', message: 'Firma demo a fost ștearsă.');
    }

    public function toggleActive(int $id): void
    {
        abort_unless(Platform::allowed(), 404);
        $tenant = Tenant::query()->findOrFail($id);
        abort_if($tenant->id === Platform::actor()?->tenant_id, 400, 'Nu îți poți suspenda propria firmă.');

        $tenant->update(['is_active' => ! $tenant->is_active]);
        $this->dispatch('toast', type: 'success', message: $tenant->is_active ? 'Firma a fost reactivată.' : 'Firma a fost suspendată: utilizatorii ei nu se mai pot conecta.');
    }

    /** activă / adormită / blocată la început – pe cine suni înainte să renunțe. */
    private function health(Tenant $t, int $orders, ?string $lastWork): ?array
    {
        if (DemoCompany::isDemo($t) || $t->id === Platform::actor()?->tenant_id || ! $t->is_active) {
            return null;
        }
        if ($orders === 0) {
            return $t->created_at && $t->created_at->lt(now()->subDays(3)) ? ['amber', 'blocată la început'] : ['blue', 'nouă'];
        }
        if (! $lastWork || \Illuminate\Support\Carbon::parse($lastWork)->lt(now()->subDays(7))) {
            return ['gray', 'adormită'];
        }

        return ['green', 'activă'];
    }

    public function render()
    {
        $count = fn (string $table) => DB::table($table)->whereNull('deleted_at')->selectRaw('tenant_id, COUNT(*) as n')->groupBy('tenant_id')->pluck('n', 'tenant_id');
        $users = $count('users');
        $sites = $count('sites');
        $orders = $count('orders');
        $activeSites = DB::table('sites')->whereNull('deleted_at')->where('status', \App\Modules\Sites\Enums\SiteStatus::Active->value)
            ->selectRaw('tenant_id, COUNT(*) as n')->groupBy('tenant_id')->pluck('n', 'tenant_id');
        $lastLogin = DB::table('users')->selectRaw('tenant_id, MAX(last_login_at) as t')->groupBy('tenant_id')->pluck('t', 'tenant_id');
        $since = fn (string $table, int $days) => DB::table($table)->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('tenant_id, COUNT(*) as n')->groupBy('tenant_id')->pluck('n', 'tenant_id');
        $orders30 = $since('orders', 30);
        $orders7 = $since('orders', 7);
        $deliveries7 = $since('delivery_notes', 7);
        $lastWork = [];   // ultima comandă sau recepție, pe firmă
        foreach (['orders', 'delivery_notes'] as $table) {
            foreach (DB::table($table)->selectRaw('tenant_id, MAX(created_at) as t')->groupBy('tenant_id')->pluck('t', 'tenant_id') as $id => $t) {
                $lastWork[$id] = max($lastWork[$id] ?? (string) $t, (string) $t);
            }
        }

        return view('platform.index', [
            'tenants' => Tenant::query()->orderBy('name')->get()->map(fn (Tenant $t) => [
                'tenant' => $t,
                'users' => (int) ($users[$t->id] ?? 0),
                'sites' => (int) ($sites[$t->id] ?? 0),
                'active_sites' => (int) ($activeSites[$t->id] ?? 0),
                'tier' => \App\Modules\Billing\Support\Billing::tierFor((int) ($activeSites[$t->id] ?? 0)),
                'locked' => filled($t->setting('billing.launch_offer')),
                'orders' => (int) ($orders[$t->id] ?? 0),
                'last_login' => $lastLogin[$t->id] ?? null,
                'billing' => \App\Modules\Billing\Support\Billing::status($t),
                'days' => \App\Modules\Billing\Support\Billing::managed($t) ? \App\Modules\Billing\Support\Billing::daysLeft($t) : null,
                'orders30' => (int) ($orders30[$t->id] ?? 0),
                'activity' => [(int) ($orders7[$t->id] ?? 0), (int) ($deliveries7[$t->id] ?? 0)],
                'last_work' => $lastWork[$t->id] ?? null,
                'health' => $this->health($t, (int) ($orders[$t->id] ?? 0), $lastWork[$t->id] ?? null),
                'demo' => DemoCompany::isDemo($t),
                'requested' => $t->setting('billing.requested_plan') && $t->setting('billing.requested_at') ? $t->setting('billing.requested_plan') : null,
            ]),
            'myTenantId' => Platform::actor()?->tenant_id,
        ]);
    }
}
