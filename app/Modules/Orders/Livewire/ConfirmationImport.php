<?php

namespace App\Modules\Orders\Livewire;

use App\Models\User;
use App\Modules\Orders\Import\ColumnMapper;
use App\Modules\Orders\Import\ConfirmationImporter;
use App\Modules\Orders\Import\SpreadsheetReader;
use App\Modules\Orders\Models\Order;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use App\Shared\Uploads\ResolvesUploads;
use Livewire\WithFileUploads;

/**
 * Import confirmare furnizor din Excel: încărcare → coloane → potrivire pe liniile comenzii → aplicare.
 */
#[Layout('layouts.app')]
class ConfirmationImport extends Component
{
    use ResolvesUploads;
    use WithFileUploads;

    #[Locked]
    public int $orderId;

    public int $step = 1;

    public string $received_on = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $file = null;

    #[Locked]
    public ?string $storedPath = null;

    #[Locked]
    public ?string $originalName = null;

    /** @var array<int, string> */
    #[Locked]
    public array $headers = [];

    /** @var array<int, array<int, mixed>> */
    #[Locked]
    public array $rows = [];

    #[Locked]
    public int $totalRows = 0;

    /** @var array<string, int|string|null> */
    public array $mapping = [];

    /** @var array<int, array<string, mixed>> */
    #[Locked]
    public array $preview = [];

    /** Alegerea utilizatorului pe fiecare rând: id linie comandă sau '' (ignoră). @var array<int, string> */
    public array $choices = [];

    /** Fișier primit pe email (pagina Inbox): ?inbox=ID */
    private function takeInboxFile(): void
    {
        $id = (int) request()->query('inbox', 0);
        $item = $id ? \App\Modules\Inbox\Models\InboxItem::query()->where('kind', 'excel')->find($id) : null;

        if ($item) {
            $this->file = app(\App\Shared\Uploads\UploadStore::class)->putPath($item->path, $item->filename);
            $this->inboxName = $item->filename;
            if (property_exists($this, 'supplier_id') && $item->supplier_id && $this->supplier_id === '') {
                $this->supplier_id = (string) $item->supplier_id;
            }
            $item->update(['status' => 'procesat', 'note' => 'Preluat în import']);
        }
    }

    public ?string $inboxName = null;

    public function mount(int $order): void
    {
        $this->orderId = $this->findOrder($order)->id;
        $this->received_on = today()->toDateString();
        $this->mapping = array_fill_keys(array_keys(ColumnMapper::CONFIRMATION_FIELDS), '');
        $this->takeInboxFile();
    }

    private function findOrder(int $id): Order
    {
        /** @var User $user */
        $user = Auth::user();

        return Order::query()->visibleTo($user)->with('supplier')->findOrFail($id);
    }

    public function analyze(SpreadsheetReader $reader, ColumnMapper $mapper): void
    {
        $this->resolveUploads('file');

        $this->validate([
            'received_on' => ['required', 'date'],
            'file' => ['required', 'file', 'max:10240', 'extensions:xlsx,xls,csv'],
        ], [
            'file.extensions' => 'Fișierul trebuie să fie Excel (.xlsx, .xls) sau CSV.',
            'file.required' => 'Alege fișierul primit de la furnizor.',
        ]);

        $this->originalName = $this->file->getClientOriginalName();
        $this->storedPath = $this->file->storeAs(
            'imports/'.app(CurrentTenant::class)->id().'/'.now()->format('Y/m'),
            Str::uuid().'.'.strtolower($this->file->getClientOriginalExtension()),
            'local'
        );

        // fișa Excel trimisă de noi și completată de furnizor: se preia direct, linie cu linie (fără potrivire de coloane)
        $sheet = app(\App\Shared\SupplierSheet\SupplierSheet::class)->read(Storage::disk('local')->path($this->storedPath));
        if ($sheet !== null) {
            $order = $this->findOrder($this->orderId);
            try {
                $result = app(\App\Modules\Orders\Actions\ImportOrderSheet::class)->handle($order, $sheet, Auth::user());
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->addError('file', collect($e->errors())->flatten()->first());

                return;
            }
            session()->flash('success', 'Confirmarea a fost preluată din fișa furnizorului: '.$result['lines'].' linii'
                .($result['prices'] ? ', '.$result['prices'].' prețuri actualizate' : '').'.');
            $this->redirect(route('orders.show', $order->id), navigate: true);

            return;
        }

        try {
            $data = $reader->read(Storage::disk('local')->path($this->storedPath), 500);
        } catch (\Throwable $e) {
            report($e);
            $this->addError('file', 'Fișierul nu a putut fi citit.');

            return;
        }

        if ($data['rows'] === []) {
            $this->addError('file', 'Nu am găsit rânduri cu date în prima foaie.');

            return;
        }

        $this->headers = $data['headers'];
        $this->rows = $data['rows'];
        $this->totalRows = $data['total'];
        $this->file = null;

        $supplier = $this->findOrder($this->orderId)->supplier;
        $saved = $supplier?->setting('confirmation_import.mapping');
        $savedHeaders = $supplier?->setting('confirmation_import.headers');

        $guess = ($saved && $savedHeaders === $this->headers)
            ? $saved
            : $mapper->guess($this->headers, ColumnMapper::CONFIRMATION_KEYWORDS);

        $this->mapping = array_map(fn ($v) => $v === null ? '' : (string) $v, array_merge(
            array_fill_keys(array_keys(ColumnMapper::CONFIRMATION_FIELDS), null),
            array_intersect_key($guess, ColumnMapper::CONFIRMATION_FIELDS)
        ));

        $this->step = 2;
    }

    public function buildPreview(ConfirmationImporter $importer): void
    {
        $columns = array_keys($this->headers);

        $this->validate([
            'mapping.code' => ['nullable', Rule::in($columns), 'required_without_all:mapping.ean,mapping.name'],
            'mapping.ean' => ['nullable', Rule::in($columns)],
            'mapping.name' => ['nullable', Rule::in($columns)],
            'mapping.quantity' => ['nullable', Rule::in($columns), 'required_without:mapping.delivery_date'],
            'mapping.delivery_date' => ['nullable', Rule::in($columns)],
        ], [
            'mapping.code.required_without_all' => 'Alege cel puțin o coloană care identifică produsul (cod, EAN sau denumire).',
            'mapping.quantity.required_without' => 'Alege coloana cu cantitatea confirmată sau cu termenul de livrare.',
        ]);

        $this->preview = $importer->preview($this->findOrder($this->orderId), $this->rows, $this->mapping);
        $this->choices = array_map(fn ($i) => (string) ($i['order_line_id'] ?? ''), $this->preview);
        $this->step = 3;
    }

    public function apply(ConfirmationImporter $importer): void
    {
        $this->authorize('manage-orders');

        $order = $this->findOrder($this->orderId);
        $validIds = $order->lines()->pluck('id')->map(fn ($id) => (string) $id)->all();

        $items = [];
        foreach ($this->preview as $index => $item) {
            $choice = $this->choices[$index] ?? '';
            if ($choice !== '' && ! in_array($choice, $validIds, true)) {
                continue;
            }
            // o alegere schimbată de utilizator înseamnă o potrivire manuală
            if ($choice !== '' && (string) ($item['order_line_id'] ?? '') !== $choice) {
                $item['status'] = 'review';
            }
            $item['order_line_id'] = $choice === '' ? null : (int) $choice;
            $items[] = $item;
        }

        if (! collect($items)->contains(fn ($i) => $i['order_line_id'])) {
            $this->dispatch('toast', type: 'error', message: 'Alege linia comenzii pentru cel puțin un rând.');

            return;
        }

        /** @var User $user */
        $user = Auth::user();

        $importer->import($order, $items, $user, [
            'original_name' => $this->originalName,
            'path' => $this->storedPath,
            'total' => $this->totalRows,
        ], $this->received_on);

        $order->supplier?->putSetting('confirmation_import', ['headers' => $this->headers, 'mapping' => $this->mapping]);

        session()->flash('success', 'Confirmarea a fost aplicată pe comanda '.$order->number.'.');
        $this->redirect(route('orders.show', $order->id), navigate: true);
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function restart(): void
    {
        $this->reset(['file', 'storedPath', 'originalName', 'headers', 'rows', 'totalRows', 'preview', 'choices']);
        $this->mapping = array_fill_keys(array_keys(ColumnMapper::CONFIRMATION_FIELDS), '');
        $this->step = 1;
    }

    public function render()
    {
        $order = $this->findOrder($this->orderId);
        $chosen = collect($this->choices)->filter(fn ($c) => $c !== '')->count();

        return view('orders::confirmation-import', [
            'order' => $order,
            'fields' => ColumnMapper::CONFIRMATION_FIELDS,
            'sampleRows' => array_slice($this->rows, 0, 3),
            'counts' => [
                'match' => collect($this->preview)->where('status', 'match')->count(),
                'review' => collect($this->preview)->where('status', 'review')->count(),
                'chosen' => $chosen,
            ],
        ])->title('Confirmare '.$order->number);
    }
}
