<?php

namespace App\Modules\Invoices\Livewire;

use App\Models\User;
use App\Modules\Invoices\Actions\UploadInvoiceFiles;
use App\Modules\Invoices\Enums\InvoiceStatus;
use App\Modules\Invoices\Models\Invoice;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use App\Shared\Uploads\ResolvesUploads;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Facturi')]
class Index extends Component
{
    use ResolvesUploads;
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $supplier = '';

    #[Url(except: '')]
    public string $status = '';

    public bool $showUpload = false;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $files = [];

    /** @var array<int, array<string, mixed>> */
    public array $results = [];

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'supplier', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function mount(): void
    {
        // scurtătura „Factură XML” de pe telefon: /facturi?incarca=1
        if (request()->boolean('incarca') && auth()->user()?->can('manage-invoices')) {
            $this->openUpload();
        }
    }

    public function openUpload(): void
    {
        $this->reset(['files', 'results']);
        $this->resetValidation();
        $this->showUpload = true;
    }

    public function analyze(UploadInvoiceFiles $action): void
    {
        $this->resolveUploads('files');

        $this->authorize('manage-invoices');

        $this->validate([
            'files' => ['required', 'array', 'min:1', 'max:50'],
            'files.*' => ['file', 'max:10240', 'extensions:xml,zip'],
        ], [
            'files.required' => 'Alege cel puțin un fișier XML sau ZIP.',
            'files.*.extensions' => 'Se acceptă doar fișiere .xml (e-Factura) sau .zip (descărcate din SPV).',
        ]);

        /** @var User $user */
        $user = Auth::user();

        $this->results = $action->handle($this->files, $user);
        $this->files = [];

        $ok = collect($this->results)->where('ok', true)->count();
        $this->dispatch('toast', type: $ok ? 'success' : 'error', message: $ok ? "$ok facturi încărcate." : 'Nicio factură nu a putut fi citită.');
    }

    public function render()
    {
        $user = auth()->user();
        $invoices = Invoice::query()
            ->visibleTo($user)
            ->with(['supplier:id,name', 'order:id,number'])
            ->withCount('lines')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('number', 'like', '%'.$this->search.'%')
                ->orWhere('supplier_name', 'like', '%'.$this->search.'%')
                ->orWhere('order_reference', 'like', '%'.$this->search.'%')))
            ->when($this->supplier !== '', fn ($q) => $q->where('supplier_id', $this->supplier))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest('issue_date')
            ->latest('id')
            ->paginate(config('sitesupply.per_page'));

        return view('invoices::index', [
            'invoices' => $invoices,
            'suppliers' => Supplier::query()->where(fn ($q) => $q->whereHas('orders')->orWhereIn('id', Invoice::query()->select('supplier_id')))->orderBy('name')->pluck('name', 'id'),
            'statuses' => InvoiceStatus::options(),
            'withDifferences' => Invoice::query()->visibleTo($user)->where('status', InvoiceStatus::Differences)->count(),
        ]);
    }
}
