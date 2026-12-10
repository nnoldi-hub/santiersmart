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

    public function toggleActive(int $id): void
    {
        abort_unless(Platform::allowed(), 404);
        $tenant = Tenant::query()->findOrFail($id);
        abort_if($tenant->id === Platform::actor()?->tenant_id, 400, 'Nu îți poți suspenda propria firmă.');

        $tenant->update(['is_active' => ! $tenant->is_active]);
        $this->dispatch('toast', type: 'success', message: $tenant->is_active ? 'Firma a fost reactivată.' : 'Firma a fost suspendată: utilizatorii ei nu se mai pot conecta.');
    }

    public function render()
    {
        $count = fn (string $table) => DB::table($table)->whereNull('deleted_at')->selectRaw('tenant_id, COUNT(*) as n')->groupBy('tenant_id')->pluck('n', 'tenant_id');
        $users = $count('users');
        $sites = $count('sites');
        $orders = $count('orders');
        $lastLogin = DB::table('users')->selectRaw('tenant_id, MAX(last_login_at) as t')->groupBy('tenant_id')->pluck('t', 'tenant_id');

        return view('platform.index', [
            'tenants' => Tenant::query()->orderBy('name')->get()->map(fn (Tenant $t) => [
                'tenant' => $t,
                'users' => (int) ($users[$t->id] ?? 0),
                'sites' => (int) ($sites[$t->id] ?? 0),
                'orders' => (int) ($orders[$t->id] ?? 0),
                'last_login' => $lastLogin[$t->id] ?? null,
            ]),
            'myTenantId' => Platform::actor()?->tenant_id,
        ]);
    }
}
