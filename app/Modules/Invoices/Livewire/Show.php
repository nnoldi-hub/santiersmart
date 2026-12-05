<?php

namespace App\Modules\Invoices\Livewire;

use App\Modules\Invoices\Actions\ImportInvoice;
use App\Modules\Invoices\Actions\ReconcileInvoice;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Invoices\Models\InvoiceLine;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Suppliers\Matching\ProductMatcher;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Pagina facturii: pe fiecare linie – facturat, recepționat din avize, comandat – și diferențele.
 * Liniile nepotrivite automat se alocă manual unei linii de comandă (alegerea se ține minte).
 */
#[Layout('layouts.app')]
class Show extends Component
{
    #[Locked]
    public int $invoiceId;

    /** @var array<int|string, string> [invoice_line_id => order_line_id] */
    public array $assign = [];

    public function mount(int $invoice, ReconcileInvoice $reconcile): void
    {
        $model = Invoice::query()->visibleTo(auth()->user())->findOrFail($invoice);
        $this->invoiceId = $model->id;

        // recepțiile se pot schimba între timp → reverificăm la fiecare deschidere
        $reconcile->handle($model);
    }

    public function updatedAssign(mixed $value, string $lineId): void
    {
        $this->authorize('manage-invoices');

        $invoice = Invoice::query()->visibleTo(auth()->user())->with('supplier')->findOrFail($this->invoiceId);
        /** @var InvoiceLine $line */
        $line = $invoice->lines()->findOrFail((int) $lineId);

        if ($value === '') {
            $line->update(['order_line_id' => null, 'matched_quantity' => null, 'match_method' => null]);
        } else {
            $candidates = $this->visibleCandidates($invoice);
            /** @var OrderLine|null $orderLine */
            $orderLine = $candidates->firstWhere('id', (int) $value);
            abort_unless($orderLine, 404);

            $matcher = app(ProductMatcher::class);
            $supplierProduct = $matcher->learn($invoice->supplier, (int) $orderLine->product_id, $line->supplier_code, $line->ean, $line->description);

            $line->update([
                'order_line_id' => $orderLine->id,
                'matched_quantity' => app(ImportInvoice::class)->convert($orderLine, $supplierProduct, (float) $line->quantity, $line->unit_code),
                'match_method' => 'manual',
            ]);

            if (! $invoice->order_id) {
                $invoice->update(['order_id' => $orderLine->order_id]);
            }
        }

        unset($this->assign[$lineId]);
        app(ReconcileInvoice::class)->handle($invoice->fresh());
        $this->dispatch('toast', type: 'success', message: $value === '' ? 'Linia a fost dezasociată.' : 'Linia a fost asociată. Data viitoare se potrivește automat.');
    }

    /** Liniile de comandă la care se poate asocia: doar de pe șantierele utilizatorului. */
    private function visibleCandidates(Invoice $invoice): \Illuminate\Support\Collection
    {
        if (! $invoice->supplier) {
            return collect();
        }
        $lines = app(ImportInvoice::class)->candidateLines($invoice->supplier);
        $user = auth()->user();
        if ($user->can('view-all-sites')) {
            return $lines;
        }
        $sites = \App\Modules\Sites\Models\Site::query()->visibleTo($user)->pluck('id')->all();

        return $lines->filter(fn ($l) => in_array((int) $l->order?->site_id, $sites, true))->values();
    }

    public function delete(): void
    {
        $this->authorize('manage-invoices');
        $invoice = Invoice::query()->visibleTo(auth()->user())->findOrFail($this->invoiceId);
        $number = $invoice->number;
        $invoice->delete();

        session()->flash('success', 'Factura '.$number.' a fost ștearsă.');
        $this->redirect(route('invoices.index'), navigate: true);
    }

    public function render()
    {
        $invoice = Invoice::query()
            ->with(['supplier', 'order:id,number,site_id', 'uploader:id,name',
                'lines.orderLine' => fn ($q) => $q->withDelivered()->with(['product:id,code,name', 'order:id,number,site_id', 'order.site:id,name'])])
            ->visibleTo(auth()->user())
            ->findOrFail($this->invoiceId);

        $invoiced = ReconcileInvoice::invoicedTotals($invoice->lines->pluck('order_line_id')->filter()->unique());

        $candidates = $this->visibleCandidates($invoice)->sortBy(fn ($l) => $l->order?->number.' '.$l->product?->name);

        return view('invoices::show', [
            'invoice' => $invoice,
            'invoiced' => $invoiced,
            'candidates' => $candidates,
            'matched' => $invoice->lines->whereNotNull('order_line_id')->count(),
        ])->title('Factura '.$invoice->number);
    }
}
