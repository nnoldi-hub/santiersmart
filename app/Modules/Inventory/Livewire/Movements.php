<?php

namespace App\Modules\Inventory\Livewire;

use App\Models\User;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Sites\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Jurnalul mișcărilor de stoc pe toate șantierele + consumul pe lucrări.
 */
#[Layout('layouts.app')]
#[Title('Stoc și consum')]
class Movements extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $site = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    private function movementsQuery(): Builder
    {
        /** @var User $user */
        $user = Auth::user();

        return StockMovement::query()
            ->whereIn('site_id', Site::query()->visibleTo($user)->select('id'))
            ->when($this->site !== '', fn ($q) => $q->where('site_id', (int) $this->site))
            ->when($this->type !== '', fn ($q) => $q->whereIn('type', $this->type === 'transfer' ? [StockMovement::TRANSFER_IN, StockMovement::TRANSFER_OUT] : [$this->type]))
            ->when($this->category !== '', fn ($q) => $q->where('work_category', $this->category))
            ->when($this->from !== '', fn ($q) => $q->whereDate('moved_on', '>=', $this->from))
            ->when($this->to !== '', fn ($q) => $q->whereDate('moved_on', '<=', $this->to));
    }

    public function boot(): void
    {
        abort_unless(\App\Shared\Support\Features::enabled('stoc'), 404);
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        $byCategory = $this->movementsQuery()
            ->where('type', StockMovement::CONSUM)
            ->selectRaw("COALESCE(work_category, 'Fără lucrare') as cat, COUNT(DISTINCT document) as docs, COUNT(*) as lines")
            ->groupBy('cat')->orderByDesc('lines')->get();

        return view('inventory::movements', [
            'movements' => $this->movementsQuery()->with('site:id,name', 'product:id,name,code', 'otherSite:id,name', 'supplier:id,name', 'user:id,name')
                ->latest('moved_on')->latest('id')->paginate(50),
            'byCategory' => $byCategory,
            'sites' => Site::query()->visibleTo($user)->orderBy('name')->pluck('name', 'id'),
            'categories' => array_values(\App\Modules\Reporting\Models\WorkPhase::options()),
            'types' => ['consum' => 'Bon de consum', 'transfer' => 'Mutări', 'retur' => 'Retur', 'inventar' => 'Inventar'],
            'exportUrl' => route('stock.export', array_filter(['site' => $this->site, 'type' => $this->type, 'category' => $this->category, 'from' => $this->from, 'to' => $this->to])),
        ]);
    }
}
