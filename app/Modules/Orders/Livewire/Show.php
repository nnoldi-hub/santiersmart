<?php

namespace App\Modules\Orders\Livewire;

use App\Models\User;
use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Invoices\Actions\ReconcileInvoice;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Orders\Actions\ConfirmOrder;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Confirmation;
use App\Modules\Orders\Models\Order;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class Show extends Component
{
    #[Locked]
    public int $orderId;

    // Confirmare manuală
    public bool $showConfirm = false;

    public string $commonDate = '';

    /** @var array<int|string, array{quantity: string, date: string}> */
    public array $confirmRows = [];

    public function mount(int $order): void
    {
        $this->orderId = $this->findOrder($order)->id;
    }

    private function findOrder(int $id): Order
    {
        /** @var User $user */
        $user = Auth::user();

        return Order::query()
            ->visibleTo($user)
            ->with(['site:id,name', 'supplier', 'creator:id,name', 'lines' => fn ($q) => $q->withDelivered()->with('product:id,code,name')])
            ->findOrFail($id);
    }

    public function openConfirm(): void
    {
        $this->authorize('manage-orders');
        $order = $this->findOrder($this->orderId);

        $this->confirmRows = [];
        foreach ($order->lines as $line) {
            $this->confirmRows[$line->id] = [
                'quantity' => $line->confirmed_quantity !== null ? rtrim(rtrim((string) $line->confirmed_quantity, '0'), '.') : rtrim(rtrim((string) $line->quantity, '0'), '.'),
                'date' => $line->confirmed_date?->toDateString() ?? '',
            ];
        }
        $this->commonDate = '';
        $this->resetValidation();
        $this->showConfirm = true;
    }

    /** Aplică același termen pe toate liniile. */
    public function applyCommonDate(): void
    {
        if ($this->commonDate === '') {
            return;
        }
        foreach (array_keys($this->confirmRows) as $id) {
            $this->confirmRows[$id]['date'] = $this->commonDate;
        }
    }

    public function saveConfirmation(ConfirmOrder $action): void
    {
        $this->authorize('manage-orders');

        $this->validate([
            'confirmRows.*.quantity' => ['required', 'numeric', 'min:0'],
            'confirmRows.*.date' => ['nullable', 'date'],
        ], [
            'confirmRows.*.quantity.required' => 'Completează cantitatea (0 = indisponibil).',
            'confirmRows.*.quantity.numeric' => 'Cantitate invalidă.',
        ]);

        /** @var User $user */
        $user = Auth::user();
        $order = $this->findOrder($this->orderId);

        $rows = [];
        foreach ($this->confirmRows as $lineId => $row) {
            $rows[] = [
                'order_line_id' => (int) $lineId,
                'quantity' => round((float) $row['quantity'], 3),
                'delivery_date' => $row['date'] ?: null,
            ];
        }

        $action->handle($order, $rows, $user, 'manual');

        $this->showConfirm = false;
        $this->dispatch('toast', type: 'success', message: 'Confirmarea furnizorului a fost salvată.');
    }

    // ---------------- Trimitere pe email ----------------

    public bool $showSend = false;

    public string $sendTo = '';

    public string $sendCc = '';

    public string $sendSubject = '';

    public string $sendMessage = '';

    /** Atașează și fișa Excel de confirmare (furnizorul o completează și o trimite înapoi). */
    public bool $sendSheet = true;

    public function openSend(): void
    {
        $this->authorize('manage-orders');
        $order = $this->findOrder($this->orderId);
        /** @var \App\Models\User $user */
        $user = \Illuminate\Support\Facades\Auth::user();

        $this->resetValidation();
        $this->sendTo = (string) ($order->supplier?->email ?? '');
        $this->sendCc = $user->email;
        $this->sendSubject = 'Comanda '.$order->number.' – '.(\App\Modules\Tenancy\Models\Tenant::find($order->tenant_id)?->name ?? config('app.name'));
        $this->sendMessage = app(\App\Modules\Orders\Actions\SendOrderToSupplier::class)->defaultMessage($order, $user);
        $this->showSend = true;
    }

    public function sendToSupplier(): void
    {
        $this->authorize('manage-orders');
        $split = fn (string $v) => array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $v) ?: [])));

        $this->validate([
            'sendTo' => ['required', 'string', 'max:500'],
            'sendSubject' => ['required', 'string', 'max:190'],
            'sendMessage' => ['required', 'string', 'max:5000'],
        ], [], ['sendTo' => 'către', 'sendSubject' => 'subiect', 'sendMessage' => 'mesaj']);

        foreach (array_merge($split($this->sendTo), $split($this->sendCc)) as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addError('sendTo', "Adresă de email invalidă: {$email}");

                return;
            }
        }

        /** @var \App\Models\User $user */
        $user = \Illuminate\Support\Facades\Auth::user();

        try {
            app(\App\Modules\Orders\Actions\SendOrderToSupplier::class)->handle(
                $this->findOrder($this->orderId), $split($this->sendTo), $split($this->sendCc), $this->sendSubject, $this->sendMessage, $user, $this->sendSheet
            );
        } catch (\RuntimeException $e) {
            $this->addError('sendTo', $e->getMessage());

            return;
        }

        $this->showSend = false;
        $this->dispatch('toast', type: 'success', message: 'Comanda a fost trimisă furnizorului pe email.');
    }

    public function markSent(): void
    {
        $this->authorize('manage-orders');
        $order = $this->findOrder($this->orderId);

        if ($order->status !== OrderStatus::Draft) {
            return;
        }

        $order->update(['status' => OrderStatus::Sent, 'sent_at' => now()]);
        $order->recalculateStatus();

        $this->dispatch('toast', type: 'success', message: 'Comanda a fost marcată ca trimisă. Poți înregistra recepții pe ea.');
    }

    public function cancel(): void
    {
        $this->authorize('manage-orders');
        $order = $this->findOrder($this->orderId);

        if (! in_array($order->status, [OrderStatus::Draft, OrderStatus::Sent, OrderStatus::Partial], true)) {
            return;
        }

        $order->update(['status' => OrderStatus::Cancelled]);
        $this->dispatch('toast', type: 'success', message: 'Comanda a fost anulată. Restul nelivrat nu mai apare în situații.');
    }

    public function reopen(): void
    {
        $this->authorize('manage-orders');
        $order = $this->findOrder($this->orderId);

        if ($order->status !== OrderStatus::Cancelled) {
            return;
        }

        $order->update(['status' => $order->sent_at ? OrderStatus::Sent : OrderStatus::Draft]);
        $order->recalculateStatus();
        $this->dispatch('toast', type: 'success', message: 'Comanda a fost redeschisă.');
    }

    public function delete(): void
    {
        $this->authorize('manage-orders');
        $order = $this->findOrder($this->orderId);

        $hasDeliveries = $order->lines->contains(fn ($l) => $l->deliveredQuantity() > 0);

        if ($hasDeliveries) {
            $this->dispatch('toast', type: 'error', message: 'Comanda are recepții. O poți anula, dar nu o poți șterge.');

            return;
        }

        $order->delete();
        session()->flash('success', 'Comanda '.$order->number.' a fost ștearsă.');
        $this->redirect(route('orders.index'), navigate: true);
    }

    public function render()
    {
        $order = $this->findOrder($this->orderId);

        $deliveries = DeliveryNote::query()
            ->whereHas('lines.orderLine', fn ($q) => $q->where('order_id', $order->id))
            ->with(['receiver:id,name', 'lines' => fn ($q) => $q->whereHas('orderLine', fn ($l) => $l->where('order_id', $order->id))])
            ->latest('delivery_date')
            ->latest('id')
            ->get();

        $confirmations = Confirmation::query()
            ->where('order_id', $order->id)
            ->with('creator:id,name')
            ->withCount('lines')
            ->latest('id')
            ->get();

        $invoiced = ReconcileInvoice::invoicedTotals($order->lines->pluck('id'));
        $invoices = Invoice::query()
            ->whereHas('lines', fn ($q) => $q->whereIn('order_line_id', $order->lines->pluck('id')))
            ->latest('issue_date')->get(['id', 'number', 'issue_date', 'total', 'status', 'type', 'issues_count']);

        $total = $order->lines->sum(fn ($l) => $l->lineTotal() ?? 0);
        $remainingValue = $order->lines->sum(fn ($l) => $l->remainingValue());

        return view('orders::show', [
            'pendingReplies' => \App\Modules\Inbox\Models\SupplierReply::query()->where('order_id', $order->id)
                ->whereIn('status', ['propus', 'eroare'])->latest('id')->get(['id', 'status', 'proposal', 'created_at']),
            'order' => $order,
            'deliveries' => $deliveries,
            'confirmations' => $confirmations,
            'invoiced' => $invoiced,
            'invoices' => $invoices,
            'risks' => $order->status->isOpen() ? $order->lines->filter(fn ($l) => $l->hasDateRisk() || $l->isShortConfirmed() || $l->isSupplierLate()) : collect(),
            'progress' => $order->lineProgress(),
            'total' => $total,
            'remainingValue' => $remainingValue,
        ])->title($order->number);
    }
}
