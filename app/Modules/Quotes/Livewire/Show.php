<?php

namespace App\Modules\Quotes\Livewire;

use App\Models\User;
use App\Modules\Quotes\Actions\AcceptQuote;
use App\Modules\Quotes\Actions\QuoteComparison;
use App\Modules\Quotes\Actions\SendInvitation;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Modules\Quotes\Models\QuoteRequest;
use App\Shared\Support\Features;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Tabelul comparativ al ofertelor, alegerea câștigătorilor și „Acceptă” → comenzi. */
#[Layout('layouts.app')]
class Show extends Component
{
    public int $requestId;

    /** @var array<int|string, string> [line id => invitation id] */
    public array $winners = [];

    public bool $notifyOthers = false;

    public function mount(int $quote): void
    {
        abort_unless(Features::enabled('oferte'), 404);
        $this->authorize('manage-orders');
        $request = $this->findRequest($quote);
        $this->requestId = $request->id;

        $this->winners = $request->lines->mapWithKeys(fn ($l) => [$l->id => (string) ($l->winner_invitation_id ?? '')])->all();
    }

    private function findRequest(int $id): QuoteRequest
    {
        /** @var User $user */
        $user = Auth::user();

        return QuoteRequest::query()->visibleTo($user)->with('lines')->findOrFail($id);
    }

    public function updatedWinners(): void
    {
        $this->resetErrorBag();
    }

    /** Pe fiecare linie, furnizorul cu cel mai mic preț. */
    public function pickCheapest(): void
    {
        $this->resetErrorBag();
        $comparison = app(QuoteComparison::class)->build($this->findRequest($this->requestId));
        foreach ($comparison['rows'] as $row) {
            $this->winners[$row['line']->id] = (string) ($row['best'] ?? '');
        }
    }

    /** Tot ce a ofertat un furnizor, de la el (celelalte linii rămân cum erau). */
    public function pickAll(int $invitationId): void
    {
        $comparison = app(QuoteComparison::class)->build($this->findRequest($this->requestId));
        foreach ($comparison['rows'] as $row) {
            if (isset($row['cells'][$invitationId]['price'])) {
                $this->winners[$row['line']->id] = (string) $invitationId;
            }
        }
    }

    public function accept(AcceptQuote $action): void
    {
        $this->authorize('manage-orders');
        $this->resetErrorBag();   // erorile unei încercări anterioare nu mai sunt valabile
        $request = $this->findRequest($this->requestId);
        $orders = $action->handle($request, $this->winners, Auth::user(), $this->notifyOthers);

        session()->flash('success', count($orders) === 1
            ? 'Am creat comanda '.$orders[0]->number.' (ciornă). Verific-o și trimite-o furnizorului.'
            : 'Am creat '.count($orders).' comenzi (ciorne): '.collect($orders)->pluck('number')->implode(', ').'. Verifică-le și trimite-le furnizorilor.');
        $this->redirect(route('quotes.show', $request->id), navigate: true);
    }

    public function resend(int $invitationId): void
    {
        $this->authorize('manage-orders');
        $invitation = $this->findRequest($this->requestId)->invitations()->findOrFail($invitationId);
        $ok = app(SendInvitation::class)->handle($invitation, reminder: $invitation->emailed_at !== null);
        $this->dispatch('toast', type: $ok ? 'success' : 'error', message: $ok ? 'Emailul a fost retrimis.' : 'Nu am putut trimite emailul (furnizorul n-are adresă sau serverul de email a refuzat). Copiază linkul și trimite-l altfel.');
    }

    public function setStatus(string $status): void
    {
        $this->authorize('manage-orders');
        abort_unless(in_array($status, ['inchisa', 'anulata', 'trimisa'], true), 400);
        $request = $this->findRequest($this->requestId);
        abort_if($request->status === 'acceptata', 400);
        $request->update(['status' => $status]);
        $this->dispatch('toast', type: 'success', message: match ($status) {
            'inchisa' => 'Cererea s-a închis: furnizorii nu mai pot trimite oferte.',
            'anulata' => 'Cererea a fost anulată.',
            default => 'Cererea s-a redeschis.',
        });
    }

    public function render()
    {
        $request = $this->findRequest($this->requestId)->load('site:id,name', 'creator:id,name', 'orders:id,number,supplier_id,status,quote_request_id');
        $comparison = app(QuoteComparison::class)->build($request);

        $chosenTotal = 0.0;
        foreach ($comparison['rows'] as $row) {
            $w = (int) ($this->winners[$row['line']->id] ?? 0);
            $chosenTotal += $row['cells'][$w]['value'] ?? 0;
        }
        $chosenSuppliers = collect($this->winners)->filter()->unique();
        foreach ($chosenSuppliers as $invId) {
            $chosenTotal += $comparison['totals'][(int) $invId]['transport'] ?? 0;
        }

        return view('quotes::show', [
            'request' => $request,
            'c' => $comparison,
            'chosenTotal' => round($chosenTotal, 2),
            'chosenCount' => collect($this->winners)->filter()->count(),
            'lastPaid' => $request->lines->pluck('product_id')->unique()
                ->mapWithKeys(fn ($id) => [$id => app(\App\Modules\Catalog\Support\PriceHistory::class)->lastPaid((int) $id)])->all(),
            'company' => (string) app(\App\Shared\Tenancy\CurrentTenant::class)->get()?->name,
            'pendingReplies' => \App\Modules\Inbox\Models\SupplierReply::query()->with('supplier:id,name')
                ->whereIn('quote_invitation_id', $request->invitations->pluck('id'))->whereIn('status', ['propus', 'eroare'])->latest('id')->get(),
        ])->title('Cererea '.$request->number);
    }
}
