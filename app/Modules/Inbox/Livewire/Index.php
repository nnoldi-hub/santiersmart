<?php

namespace App\Modules\Inbox\Livewire;

use App\Models\User;
use App\Modules\Inbox\Actions\ProcessInbox;
use App\Modules\Inbox\Models\InboxItem;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Documentele primite pe email: ce s-a preluat automat și ce mai trebuie rezolvat. */
#[Layout('layouts.app')]
#[Title('Inbox documente')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: 'nou')]
    public string $status = 'nou';

    /** @var array<int, string> [item id => șantier / comandă aleasă] */
    public array $choice = [];

    public function mount(): void
    {
        $this->authorize('manage-orders');
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function createDraft(int $id): void
    {
        $this->authorize('manage-orders');
        $item = InboxItem::query()->visibleTo(Auth::user())->findOrFail($id);
        /** @var User $user */
        $user = Auth::user();
        $siteId = (int) ($this->choice[$id] ?? 0);

        if (! Site::query()->visibleTo($user)->whereKey($siteId)->exists()) {
            $this->addError("choice.$id", 'Alege șantierul.');

            return;
        }

        $draft = app(ProcessInbox::class)->createDraft($item, $siteId, $user);
        $this->redirect(route('deliveries.drafts.show', $draft->id), navigate: true);
    }

    public function importConfirmation(int $id): void
    {
        $this->authorize('manage-orders');
        $item = InboxItem::query()->visibleTo(Auth::user())->findOrFail($id);
        $orderId = (int) ($this->choice[$id] ?? $item->order_id ?? 0);

        if (! Order::query()->visibleTo(Auth::user())->whereKey($orderId)->exists()) {
            $this->addError("choice.$id", 'Alege comanda.');

            return;
        }

        $this->redirect(route('orders.confirmation-import', ['order' => $orderId, 'inbox' => $item->id]), navigate: true);
    }

    public function importOrder(int $id): void
    {
        $this->authorize('manage-orders');
        $this->redirect(route('orders.import', ['inbox' => $id]), navigate: true);
    }

    public function setStatus(int $id, string $status): void
    {
        $this->authorize('manage-orders');
        abort_unless(in_array($status, ['nou', 'ignorat', 'procesat'], true), 400);
        InboxItem::query()->visibleTo(Auth::user())->findOrFail($id)->update(['status' => $status]);
    }

    public function render()
    {
        /** @var User $user */
        $user = Auth::user();

        return view('inbox::index', [
            'items' => InboxItem::query()->visibleTo($user)->with('supplier:id,name', 'order:id,number', 'site:id,name')
                ->when($this->status !== 'toate', fn ($q) => $q->where('status', $this->status))
                ->latest('received_at')->latest('id')->paginate(30),
            'counts' => InboxItem::query()->visibleTo($user)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'sites' => Site::query()->visibleTo($user)->active()->orderBy('name')->pluck('name', 'id'),
            'orders' => Order::query()->visibleTo($user)->whereIn('status', [OrderStatus::Sent->value, OrderStatus::Partial->value, OrderStatus::Draft->value])
                ->latest('id')->limit(200)->get(['id', 'number', 'supplier_id'])->load('supplier:id,name'),
            'enabled' => (bool) config('sitesupply.inbox.enabled'),
            'address' => config('sitesupply.inbox.address') ?: config('sitesupply.inbox.username'),
        ]);
    }
}
