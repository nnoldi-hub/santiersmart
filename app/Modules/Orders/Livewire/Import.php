<?php

namespace App\Modules\Orders\Livewire;

use App\Models\User;
use App\Modules\Orders\Import\ColumnMapper;
use App\Modules\Orders\Import\OrderImporter;
use App\Modules\Orders\Import\SpreadsheetReader;
use App\Modules\Sites\Enums\SiteStatus;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use App\Shared\Uploads\ResolvesUploads;
use Livewire\WithFileUploads;

/**
 * Import comandă din Excel în 3 pași: încărcare → mapare coloane → previzualizare și creare.
 */
#[Layout('layouts.app')]
#[Title('Import comandă din Excel')]
class Import extends Component
{
    use ResolvesUploads;
    use WithFileUploads;

    public const MAX_ROWS = 500;

    public int $step = 1;

    public string $site_id = '';

    public string $supplier_id = '';

    public string $order_date = '';

    public string $work_phase_id = '';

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

    public function mount(): void
    {
        $this->site_id = (string) request()->query('site', '');
        $this->supplier_id = (string) request()->query('supplier', '');
        $this->order_date = today()->toDateString();
        $this->mapping = array_fill_keys(array_keys(ColumnMapper::FIELDS), '');
        $this->takeInboxFile();
    }

    /** Pasul 1 → 2: încarcă fișierul și ghicește coloanele. */
    public function analyze(SpreadsheetReader $reader, ColumnMapper $mapper): void
    {
        $this->resolveUploads('file');

        $this->validate([
            'site_id' => ['required', Rule::in($this->siteOptions()->keys()->all())],
            'supplier_id' => ['required', Rule::in($this->supplierOptions()->keys()->all())],
            'order_date' => ['required', 'date'],
            'file' => ['required', 'file', 'max:10240', 'extensions:xlsx,xls,csv'],
        ], [
            'file.extensions' => 'Fișierul trebuie să fie Excel (.xlsx, .xls) sau CSV.',
            'file.required' => 'Alege fișierul Excel.',
        ], ['site_id' => 'șantier', 'supplier_id' => 'furnizor', 'file' => 'fișier']);

        $extension = strtolower($this->file->getClientOriginalExtension());
        $this->originalName = $this->file->getClientOriginalName();
        $this->storedPath = $this->file->storeAs(
            'imports/'.app(CurrentTenant::class)->id().'/'.now()->format('Y/m'),
            Str::uuid().'.'.$extension,
            'local'
        );

        try {
            $data = $reader->read(Storage::disk('local')->path($this->storedPath), self::MAX_ROWS);
        } catch (\Throwable $e) {
            report($e);
            $this->addError('file', 'Fișierul nu a putut fi citit. Verifică să fie un Excel valid și încearcă din nou.');

            return;
        }

        if ($data['rows'] === []) {
            $this->addError('file', 'Nu am găsit rânduri cu date în prima foaie a fișierului.');

            return;
        }

        $this->headers = $data['headers'];
        $this->rows = $data['rows'];
        $this->totalRows = $data['total'];
        $this->file = null;

        // maparea salvată la ultimul import de la acest furnizor, dacă antetul e același
        $supplier = Supplier::find((int) $this->supplier_id);
        $saved = $supplier?->setting('import.mapping');
        $savedHeaders = $supplier?->setting('import.headers');

        $guess = ($saved && $savedHeaders === $this->headers) ? $saved : $mapper->guess($this->headers);

        $this->mapping = array_map(fn ($v) => $v === null ? '' : (string) $v, array_merge(
            array_fill_keys(array_keys(ColumnMapper::FIELDS), null),
            array_intersect_key($guess, ColumnMapper::FIELDS)
        ));

        $this->step = 2;
    }

    /** Pasul 2 → 3: aplică maparea și arată ce se va importa. */
    public function buildPreview(OrderImporter $importer): void
    {
        $columns = array_keys($this->headers);

        $this->validate([
            'mapping.quantity' => ['required', Rule::in($columns)],
            'mapping.code' => ['nullable', Rule::in($columns), 'required_without:mapping.name'],
            'mapping.name' => ['nullable', Rule::in($columns), 'required_without:mapping.code'],
        ], [
            'mapping.quantity.required' => 'Alege coloana cu cantitatea.',
            'mapping.code.required_without' => 'Alege cel puțin coloana cu codul sau cu denumirea produsului.',
            'mapping.name.required_without' => 'Alege cel puțin coloana cu codul sau cu denumirea produsului.',
        ]);

        $this->preview = $importer->preview($this->rows, $this->mapping, Supplier::find((int) $this->supplier_id));
        $this->step = 3;
    }

    /** Pasul 3: creează comanda. */
    public function import(OrderImporter $importer, bool $send = true): void
    {
        $this->authorize('manage-orders');

        /** @var User $user */
        $user = Auth::user();

        $site = Site::query()->visibleTo($user)->findOrFail((int) $this->site_id);
        $supplier = Supplier::findOrFail((int) $this->supplier_id);

        try {
            $order = $importer->import($site, $supplier, $this->preview, $user, [
                'original_name' => $this->originalName,
                'path' => $this->storedPath,
                'total' => $this->totalRows,
            ], $send, $this->order_date,
                $this->work_phase_id !== '' && array_key_exists((int) $this->work_phase_id, \App\Modules\Reporting\Models\WorkPhase::options()) ? (int) $this->work_phase_id : null);
        } catch (\InvalidArgumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }

        // ține minte maparea pentru următorul import de la acest furnizor
        $supplier->putSetting('import', ['headers' => $this->headers, 'mapping' => $this->mapping]);

        session()->flash('success', 'Comanda '.$order->number.' a fost creată din Excel ('.$order->lines()->count().' linii).');
        $this->redirect(route('orders.show', $order->id), navigate: true);
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function restart(): void
    {
        $this->reset(['file', 'storedPath', 'originalName', 'headers', 'rows', 'totalRows', 'preview']);
        $this->mapping = array_fill_keys(array_keys(ColumnMapper::FIELDS), '');
        $this->step = 1;
    }

    private function siteOptions()
    {
        /** @var User $user */
        $user = Auth::user();

        return Site::query()->visibleTo($user)->where('status', SiteStatus::Active)->orderBy('name')->pluck('name', 'id');
    }

    private function supplierOptions()
    {
        return Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id');
    }

    public function render()
    {
        $counts = collect($this->preview)->countBy('status');

        return view('orders::import', [
            'sites' => $this->siteOptions()->all(),
            'suppliers' => $this->supplierOptions()->all(),
            'fields' => ColumnMapper::FIELDS,
            'sampleRows' => array_slice($this->rows, 0, 3),
            'counts' => [
                'match' => $counts->get('match', 0),
                'new' => $counts->get('new', 0),
                'error' => $counts->get('error', 0),
            ],
        ]);
    }
}
