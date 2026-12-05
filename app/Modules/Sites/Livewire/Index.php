<?php

namespace App\Modules\Sites\Livewire;

use App\Models\User;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Sites\Enums\SiteStatus;
use App\Modules\Sites\Models\Site;
use App\Modules\Tenancy\Enums\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Șantiere')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'activ')]
    public string $status = 'activ';

    /** Filtru după responsabilul de aprovizionare ('' = toți, '0' = fără responsabil) */
    #[Url(except: '')]
    public string $resp = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, int|string> */
    public array $members = [];

    /** @var array<int, int|string> responsabilii de aprovizionare (max. 2) */
    public array $procurers = [];

    public function mount(): void
    {
        $this->resetForm();

        if (request()->boolean('nou') && Auth::user()->can('manage-sites')) {
            $this->showForm = true;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('manage-sites');
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorize('manage-sites');

        $site = Site::query()->visibleTo(Auth::user())->with('members:id', 'procurers:id')->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $site->id;
        $this->form = [
            'name' => $site->name,
            'code' => (string) $site->code,
            'client' => (string) $site->client,
            'address' => (string) $site->address,
            'city' => (string) $site->city,
            'county' => (string) $site->county,
            'manager_id' => (string) ($site->manager_id ?? ''),
            'status' => $site->status->value,
            'start_date' => $site->start_date?->toDateString() ?? '',
            'end_date' => $site->end_date?->toDateString() ?? '',
            'notes' => (string) $site->notes,
        ];
        $this->members = $site->members->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->procurers = $site->procurers->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage-sites');

        $userIds = User::query()->pluck('id')->all();   // doar utilizatorii firmei curente

        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:190'],
            'form.code' => ['nullable', 'string', 'max:30'],
            'form.client' => ['nullable', 'string', 'max:190'],
            'form.address' => ['nullable', 'string', 'max:190'],
            'form.city' => ['nullable', 'string', 'max:100'],
            'form.county' => ['nullable', 'string', 'max:100'],
            'form.manager_id' => ['nullable', Rule::in($userIds)],
            'form.status' => ['required', Rule::enum(SiteStatus::class)],
            'form.start_date' => ['nullable', 'date'],
            'form.end_date' => ['nullable', 'date', 'after_or_equal:form.start_date'],
            'form.notes' => ['nullable', 'string', 'max:2000'],
            'members' => ['array'],
            'members.*' => [Rule::in($userIds)],
            'procurers' => ['array', 'max:2'],
            'procurers.*' => [Rule::in(User::query()->where('role', Role::Procurement)->pluck('id')->all())],
        ], [
            'procurers.max' => 'Un șantier poate avea cel mult 2 responsabili de aprovizionare.',
        ], [
            'form.name' => 'denumire', 'form.end_date' => 'data de finalizare', 'form.start_date' => 'data de început',
        ])['form'];

        $attributes = array_map(fn ($v) => $v === '' ? null : $v, $data);

        /** @var User $user */
        $user = Auth::user();
        $procurers = array_map('intval', $this->procurers);
        // cine e la aprovizionare (nu admin) nu se poate scoate singur de pe șantier – altfel nu l-ar mai vedea
        if ($user->role === Role::Procurement && ! in_array($user->id, $procurers, true)) {
            if (count($procurers) >= 2) {
                $this->addError('procurers', 'Rămâi tu responsabil + încă o persoană (cel mult 2).');

                return;
            }
            $procurers[] = $user->id;
        }

        DB::transaction(function () use ($attributes, $procurers, $user) {
            $site = $this->editingId ? Site::query()->visibleTo($user)->findOrFail($this->editingId) : new Site;
            $site->fill($attributes)->save();
            $site->members()->sync(array_map('intval', $this->members));
            $site->procurers()->sync($procurers);
        });

        $this->dispatch('toast', type: 'success', message: $this->editingId ? 'Șantierul a fost actualizat.' : 'Șantierul a fost creat.');
        $this->showForm = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->members = [];
        $this->procurers = [];
        $this->form = [
            'name' => '', 'code' => '', 'client' => '', 'address' => '', 'city' => '', 'county' => '',
            'manager_id' => '', 'status' => SiteStatus::Active->value, 'start_date' => '', 'end_date' => '', 'notes' => '',
        ];
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        $sites = Site::query()
            ->visibleTo($user)
            ->with('manager:id,name', 'procurers:id,name')
            ->when($this->resp !== '', fn ($q) => $this->resp === '0'
                ? $q->whereDoesntHave('procurers')
                : $q->whereHas('procurers', fn ($p) => $p->where('users.id', (int) $this->resp)))
            ->withCount(['orders as open_orders_count' => fn ($q) => $q->whereIn('status', OrderStatus::open())])
            ->when($this->search !== '', function ($q) {
                $term = '%'.$this->search.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('client', 'like', $term)
                    ->orWhere('code', 'like', $term)->orWhere('city', 'like', $term));
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->orderBy('name')
            ->paginate(config('sitesupply.per_page'));

        return view('sites::index', [
            'sites' => $sites,
            'statuses' => SiteStatus::options(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']),
            'buyers' => User::query()->where('is_active', true)->where('role', Role::Procurement)->orderBy('name')->get(['id', 'name']),
            'seesAll' => $user->can('view-all-sites'),
            'siteManagers' => User::query()->where('is_active', true)->where('role', Role::SiteManager)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
