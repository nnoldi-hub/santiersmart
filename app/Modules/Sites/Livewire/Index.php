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

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var array<int, int|string> */
    public array $members = [];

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

        $site = Site::with('members:id')->findOrFail($id);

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
        ], [], [
            'form.name' => 'denumire', 'form.end_date' => 'data de finalizare', 'form.start_date' => 'data de început',
        ])['form'];

        $attributes = array_map(fn ($v) => $v === '' ? null : $v, $data);

        DB::transaction(function () use ($attributes) {
            $site = $this->editingId ? Site::findOrFail($this->editingId) : new Site;
            $site->fill($attributes)->save();
            $site->members()->sync(array_map('intval', $this->members));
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
            ->with('manager:id,name')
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
            'siteManagers' => User::query()->where('is_active', true)->where('role', Role::SiteManager)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
