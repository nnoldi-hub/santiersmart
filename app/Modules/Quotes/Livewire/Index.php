<?php

namespace App\Modules\Quotes\Livewire;

use App\Models\User;
use App\Modules\Quotes\Models\QuoteRequest;
use App\Shared\Support\Features;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Cereri de ofertă')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        abort_unless(Features::enabled('oferte'), 404);
        $this->authorize('manage-orders');
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        return view('quotes::index', [
            'requests' => QuoteRequest::query()->visibleTo($user)
                ->with('site:id,name')
                ->withCount(['lines', 'invitations', 'invitations as answered_count' => fn ($q) => $q->where('status', 'raspuns')])
                ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
                ->latest('id')->paginate(25),
        ]);
    }
}
