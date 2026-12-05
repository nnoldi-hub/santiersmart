<?php

namespace App\Modules\Orders\Livewire;

use App\Models\User;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Comenzi')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $site = '';

    #[Url(except: '')]
    public string $supplier = '';

    /** Responsabilul de aprovizionare al șantierului ('' = toți cei pe care îi văd, '0' = fără) */
    #[Url(except: '')]
    public string $resp = '';

    /** "deschise" = trimise + parțiale */
    #[Url(except: 'deschise')]
    public string $status = 'deschise';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'site', 'supplier', 'status', 'resp'], true)) {
            $this->resetPage();
        }
    }

    /** @return array<string, string> filtrul „Responsabil”: toți (admin) sau eu + cei pe care îi înlocuiesc */
    private function responsibles(User $user): array
    {
        $query = User::query()->where('is_active', true)->where('role', \App\Modules\Tenancy\Enums\Role::Procurement->value)->orderBy('name');
        if (! $user->can('view-all-sites')) {
            $query->whereIn('id', \App\Modules\Sites\Models\Delegation::ownersFor($user));
        }
        $list = $query->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $id === $user->id ? $name.' (eu)' : $name])->all();

        return count($list) > 1 || $user->can('view-all-sites') ? $list : [];
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        $orders = Order::query()
            ->visibleTo($user)
            ->with(['site:id,name', 'site.procurers:id,name', 'supplier:id,name', 'lines' => fn ($q) => $q->withDelivered()])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('number', 'like', '%'.$this->search.'%')
                ->orWhere('supplier_reference', 'like', '%'.$this->search.'%')))
            ->when($this->site !== '', fn ($q) => $q->where('site_id', $this->site))
            ->when($this->resp === '0', fn ($q) => $q->whereNotIn('site_id', \Illuminate\Support\Facades\DB::table('site_procurement')->select('site_id')))
            ->when($this->resp !== '' && $this->resp !== '0', fn ($q) => $q->whereIn('site_id', \Illuminate\Support\Facades\DB::table('site_procurement')->where('user_id', (int) $this->resp)->select('site_id')))
            ->when($this->supplier !== '', fn ($q) => $q->where('supplier_id', $this->supplier))
            ->when($this->status === 'deschise', fn ($q) => $q->whereIn('status', OrderStatus::open()))
            ->when($this->status !== '' && $this->status !== 'deschise', fn ($q) => $q->where('status', $this->status))
            ->latest('order_date')
            ->latest('id')
            ->paginate(config('sitesupply.per_page'));

        return view('orders::index', [
            'orders' => $orders,
            'sites' => Site::query()->visibleTo($user)->orderBy('name')->pluck('name', 'id'),
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
            'responsibles' => $this->responsibles($user),
            'statuses' => ['deschise' => 'Deschise (trimise + parțiale)'] + OrderStatus::options(),
        ]);
    }
}
