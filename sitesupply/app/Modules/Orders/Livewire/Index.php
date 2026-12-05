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

    /** "deschise" = trimise + parțiale */
    #[Url(except: 'deschise')]
    public string $status = 'deschise';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'site', 'supplier', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        $orders = Order::query()
            ->visibleTo($user)
            ->with(['site:id,name', 'supplier:id,name', 'lines' => fn ($q) => $q->withDelivered()])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('number', 'like', '%'.$this->search.'%')
                ->orWhere('supplier_reference', 'like', '%'.$this->search.'%')))
            ->when($this->site !== '', fn ($q) => $q->where('site_id', $this->site))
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
            'statuses' => ['deschise' => 'Deschise (trimise + parțiale)'] + OrderStatus::options(),
        ]);
    }
}
