<?php

namespace App\Modules\Inbox\Livewire;

use App\Models\User;
use App\Modules\Inbox\Actions\ReadSupplierReply;
use App\Modules\Inbox\Models\SupplierReply;
use App\Modules\Orders\Models\Order;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Modules\Quotes\Models\QuoteRequest;
use App\Shared\Ai\ReplyReader;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** „Lipește răspunsul furnizorului” (email, WhatsApp, SMS): îl citește și propune confirmarea / oferta. */
#[Layout('layouts.app')]
#[Title('Răspunsul furnizorului')]
class ReplyPaste extends Component
{
    public ?int $orderId = null;

    public ?int $invitationId = null;

    public string $text = '';

    public function mount(): void
    {
        $this->authorize('manage-orders');
        /** @var User $user */
        $user = Auth::user();

        if ($id = (int) request()->query('comanda')) {
            $this->orderId = Order::query()->visibleTo($user)->findOrFail($id)->id;
        } elseif ($id = (int) request()->query('invitatie')) {
            $inv = QuoteInvitation::query()->findOrFail($id);
            abort_unless(QuoteRequest::query()->visibleTo($user)->whereKey($inv->quote_request_id)->exists(), 404);
            $this->invitationId = $inv->id;
        } else {
            abort(404);
        }
    }

    public function read(ReadSupplierReply $action): void
    {
        $this->authorize('manage-orders');
        $this->validate(['text' => ['required', 'string', 'min:3', 'max:10000']], [], ['text' => 'răspunsul']);

        $order = $this->orderId ? Order::find($this->orderId) : null;
        $inv = $this->invitationId ? QuoteInvitation::find($this->invitationId) : null;

        $reply = SupplierReply::create([
            'kind' => $order ? 'comanda' : 'oferta',
            'order_id' => $order?->id,
            'quote_invitation_id' => $inv?->id,
            'supplier_id' => $order?->supplier_id ?? $inv?->supplier_id,
            'source' => 'lipit',
            'body' => SupplierReply::stripQuoted($this->text),
            'status' => 'nou',
            'created_by' => Auth::id(),
        ]);
        $action->handle($reply, notify: false);

        $this->redirect(route('replies.show', $reply->id), navigate: true);
    }

    public function render()
    {
        $order = $this->orderId ? Order::with('supplier:id,name')->find($this->orderId) : null;
        $inv = $this->invitationId ? QuoteInvitation::with('supplier:id,name', 'request:id,number')->find($this->invitationId) : null;

        return view('inbox::reply-paste', [
            'label' => $order ? 'comanda '.$order->number : 'cererea de ofertă '.$inv?->request?->number,
            'supplier' => $order?->supplier?->name ?? $inv?->supplier?->name,
            'back' => $order ? route('orders.show', $order->id) : route('quotes.show', $inv->quote_request_id),
            'enabled' => app(ReplyReader::class)->enabled(),
        ]);
    }
}
