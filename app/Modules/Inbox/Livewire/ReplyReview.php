<?php

namespace App\Modules\Inbox\Livewire;

use App\Models\User;
use App\Modules\Inbox\Actions\ApplySupplierReply;
use App\Modules\Inbox\Actions\ReadSupplierReply;
use App\Modules\Inbox\Models\SupplierReply;
use App\Modules\Orders\Models\Order;
use App\Modules\Quotes\Models\QuoteRequest;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Verificarea propunerii citite din răspunsul furnizorului: corectezi ce trebuie și apeși „Aplică”. */
#[Layout('layouts.app')]
class ReplyReview extends Component
{
    public int $replyId;

    /** @var array<int|string, array{available: bool, quantity: string, unit_price: string, delivery_date: string, note: string}> */
    public array $rows = [];

    public string $transport = '';

    public function mount(int $reply): void
    {
        $this->authorize('manage-orders');
        $model = $this->find($reply);
        $this->replyId = $model->id;
        $this->fillRows($model);
    }

    private function find(int $id): SupplierReply
    {
        /** @var User $user */
        $user = Auth::user();
        $reply = SupplierReply::query()->findOrFail($id);

        $visible = $reply->kind === 'oferta'
            ? QuoteRequest::query()->visibleTo($user)->whereKey($reply->invitation?->quote_request_id)->exists()
            : Order::query()->visibleTo($user)->whereKey($reply->order_id)->exists();
        abort_unless($visible, 404);

        return $reply;
    }

    private function fillRows(SupplierReply $reply): void
    {
        [$lines] = app(ReadSupplierReply::class)->context($reply);
        $proposal = $reply->proposal['lines'] ?? [];
        $this->rows = [];
        foreach ($lines as $line) {
            $p = $proposal[$line->id] ?? $proposal[(string) $line->id] ?? null;
            $this->rows[$line->id] = [
                'available' => $p ? (bool) $p['available'] : true,
                'quantity' => $p && $p['quantity'] !== null ? rtrim(rtrim(number_format((float) $p['quantity'], 3, '.', ''), '0'), '.') : '',
                'unit_price' => $p && $p['unit_price'] !== null ? rtrim(rtrim(number_format((float) $p['unit_price'], 4, '.', ''), '0'), '.') : '',
                'delivery_date' => (string) ($p['delivery_date'] ?? ''),
                'note' => (string) ($p['note'] ?? ''),
            ];
        }
        $t = $reply->proposal['transport_cost'] ?? null;
        $this->transport = $t !== null ? (string) $t : '';
    }

    public function retry(ReadSupplierReply $action): void
    {
        $this->authorize('manage-orders');
        $reply = $this->find($this->replyId);
        abort_unless(in_array($reply->status, ['eroare', 'propus'], true), 400);
        $reply->update(['status' => 'nou']);
        $action->handle($reply, notify: false);
        $this->fillRows($reply->fresh());
        $this->dispatch('toast', type: $reply->status === 'propus' ? 'success' : 'error', message: $reply->status === 'propus' ? 'Am citit din nou răspunsul.' : 'Tot nu l-am putut citi: '.$reply->error);
    }

    public function apply(ApplySupplierReply $action): void
    {
        $this->authorize('manage-orders');
        $this->resetErrorBag();
        $reply = $this->find($this->replyId);
        $action->handle($reply, $this->rows, $this->transport, Auth::user());

        session()->flash('success', $reply->kind === 'oferta' ? 'Oferta furnizorului a fost completată din răspuns.' : 'Confirmarea a fost înregistrată din răspunsul furnizorului.');
        $this->redirect($reply->kind === 'oferta' ? route('quotes.show', $reply->invitation->quote_request_id) : route('orders.show', $reply->order_id), navigate: true);
    }

    public function ignore(): void
    {
        $this->authorize('manage-orders');
        $this->find($this->replyId)->update(['status' => 'respins']);
        $this->dispatch('toast', type: 'success', message: 'Răspunsul a fost marcat ca ignorat.');
    }

    public function render()
    {
        $reply = $this->find($this->replyId)->load('supplier:id,name');
        [$lines, $label] = app(ReadSupplierReply::class)->context($reply);

        return view('inbox::reply-review', [
            'reply' => $reply,
            'lines' => $lines,
            'label' => $label,
            'back' => $reply->kind === 'oferta' ? route('quotes.show', $reply->invitation->quote_request_id) : route('orders.show', $reply->order_id),
            'editable' => in_array($reply->status, ['propus', 'eroare'], true),
        ])->title('Răspuns furnizor – '.$label);
    }
}
