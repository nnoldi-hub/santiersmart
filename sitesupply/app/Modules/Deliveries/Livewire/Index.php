<?php

namespace App\Modules\Deliveries\Livewire;

use App\Models\User;
use App\Modules\Deliveries\Models\DeliveryDraft;
use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Recepții')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $site = '';

    #[Url(except: '')]
    public string $supplier = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'site', 'supplier'], true)) {
            $this->resetPage();
        }
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        $deliveries = DeliveryNote::query()
            ->visibleTo($user)
            ->with(['site:id,name', 'supplier:id,name', 'receiver:id,name'])
            ->withCount('lines')
            ->when($this->search !== '', fn ($q) => $q->where('number', 'like', '%'.$this->search.'%'))
            ->when($this->site !== '', fn ($q) => $q->where('site_id', $this->site))
            ->when($this->supplier !== '', fn ($q) => $q->where('supplier_id', $this->supplier))
            ->latest('delivery_date')
            ->latest('id')
            ->paginate(config('sitesupply.per_page'));

        return view('deliveries::index', [
            'deliveries' => $deliveries,
            'sites' => Site::query()->visibleTo($user)->orderBy('name')->pluck('name', 'id'),
            'drafts' => DeliveryDraft::query()->visibleTo($user)->open()->with(['site:id,name', 'user:id,name'])->latest('id')->limit(9)->get(),
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
