<?php

namespace App\Modules\Sites\Livewire;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Import\ColumnMapper;
use App\Modules\Orders\Import\OrderImporter;
use App\Modules\Orders\Import\SpreadsheetReader;
use App\Modules\Sites\Models\Site;
use App\Modules\Sites\Models\SiteRequirement;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use App\Shared\Uploads\ResolvesUploads;
use Livewire\WithFileUploads;

/**
 * Import necesar de materiale din Excel (deviz, listă de cantități): fișier → coloane → verificare → salvare.
 */
#[Layout('layouts.app')]
class RequirementImport extends Component
{
    use ResolvesUploads;
    use WithFileUploads;

    public const FIELDS = [
        'code' => 'Cod produs',
        'name' => 'Denumire material',
        'quantity' => 'Cantitate necesară',
        'unit' => 'Unitate de măsură',
        'needed_by' => 'Necesar până la',
        'notes' => 'Observații',
    ];

    #[Locked]
    public int $siteId;

    public int $step = 1;

    /** adauga = se adună la necesarul existent · inlocuieste = cantitatea din fișier înlocuiește necesarul */
    public string $mode = 'inlocuieste';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $file = null;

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

    public function mount(int $site): void
    {
        $this->siteId = $this->findSite($site)->id;
        $this->mapping = array_fill_keys(array_keys(self::FIELDS), '');
    }

    private function findSite(int $id): Site
    {
        /** @var User $user */
        $user = Auth::user();

        return Site::query()->visibleTo($user)->findOrFail($id);
    }

    public function analyze(SpreadsheetReader $reader, ColumnMapper $mapper): void
    {
        $this->resolveUploads('file');

        $this->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:xlsx,xls,csv'],
        ], [
            'file.required' => 'Alege fișierul Excel cu necesarul.',
            'file.extensions' => 'Fișierul trebuie să fie Excel (.xlsx, .xls) sau CSV.',
        ]);

        $this->originalName = $this->file->getClientOriginalName();
        $path = $this->file->storeAs(
            'imports/'.app(CurrentTenant::class)->id().'/'.now()->format('Y/m'),
            Str::uuid().'.'.strtolower($this->file->getClientOriginalExtension()),
            'local'
        );

        try {
            $data = $reader->read(Storage::disk('local')->path($path), 1000);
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

        $guess = $mapper->guess($this->headers);
        $this->mapping = array_map(fn ($v) => $v === null ? '' : (string) $v,
            array_merge(array_fill_keys(array_keys(self::FIELDS), null), array_intersect_key($guess, self::FIELDS)));

        $this->step = 2;
    }

    public function buildPreview(OrderImporter $importer): void
    {
        $columns = array_keys($this->headers);

        $this->validate([
            'mapping.quantity' => ['required', Rule::in($columns)],
            'mapping.code' => ['nullable', Rule::in($columns), 'required_without:mapping.name'],
            'mapping.name' => ['nullable', Rule::in($columns), 'required_without:mapping.code'],
        ], [
            'mapping.quantity.required' => 'Alege coloana cu cantitatea.',
            'mapping.code.required_without' => 'Alege coloana cu codul sau cu denumirea materialului.',
            'mapping.name.required_without' => 'Alege coloana cu codul sau cu denumirea materialului.',
        ]);

        $this->preview = $importer->preview($this->rows, $this->mapping + ['unit_price' => '']);
        $this->step = 3;
    }

    public function import(): void
    {
        $this->authorize('manage-sites');

        $valid = array_values(array_filter($this->preview, fn ($i) => $i['status'] !== 'error'));
        if ($valid === []) {
            $this->dispatch('toast', type: 'error', message: 'Nu există rânduri valide de importat.');

            return;
        }

        $site = $this->findSite($this->siteId);
        $created = 0;

        DB::transaction(function () use ($valid, $site, &$created) {
            $products = [];
            $seen = [];   // rânduri din necesar deja atinse în acest import

            foreach ($valid as $item) {
                $productId = $item['product_id'];

                if (! $productId) {
                    $key = mb_strtolower(($item['code'] ?? '').'|'.$item['name']);
                    $productId = $products[$key] ??= (function () use ($item, &$created) {
                        $existing = Product::withTrashed()->where($item['code'] ? 'code' : 'name', $item['code'] ?: $item['name'])->first();
                        if ($existing) {
                            $existing->trashed() && $existing->restore();

                            return $existing->id;
                        }
                        $created++;

                        return Product::create([
                            'code' => $item['code'],
                            'name' => Str::limit($item['name'] ?? $item['code'], 250, ''),
                            'category' => $item['category'] ?? null,
                            'unit' => $item['unit'],
                            'is_active' => true,
                        ])->id;
                    })();
                }

                $requirement = SiteRequirement::firstOrNew([
                    'site_id' => $site->id,
                    'product_id' => $productId,
                    'unit' => $item['unit'],
                ]);

                $quantity = round((float) $item['quantity'], 3);
                $alreadyInThisFile = $requirement->exists && isset($seen[$requirement->id]);
                $addToExisting = $alreadyInThisFile || ($this->mode === 'adauga' && $requirement->exists);

                // același material de mai multe ori în fișier → se adună; altfel „înlocuiește” pune cantitatea din fișier
                $requirement->quantity = $addToExisting ? round((float) $requirement->quantity + $quantity, 3) : $quantity;
                $requirement->needed_by = $item['needed_by'] ?: $requirement->needed_by;
                $requirement->notes = $item['notes'] ?: $requirement->notes;
                $requirement->work_phase_id = ($item['work_phase_id'] ?? null) ?: $requirement->work_phase_id;
                $requirement->source = 'import';
                $requirement->save();

                $seen[$requirement->id] = true;
            }
        });

        session()->flash('success', count($valid).' materiale au fost salvate în necesarul șantierului'.($created ? " ($created materiale noi în catalog)" : '').'.');
        $this->redirect(route('sites.show', $site->id), navigate: true);
    }

    public function restart(): void
    {
        $this->reset(['file', 'originalName', 'headers', 'rows', 'totalRows', 'preview']);
        $this->mapping = array_fill_keys(array_keys(self::FIELDS), '');
        $this->step = 1;
    }

    public function render()
    {
        $site = $this->findSite($this->siteId);
        $counts = collect($this->preview)->countBy('status');

        return view('sites::requirement-import', [
            'site' => $site,
            'fields' => self::FIELDS,
            'sampleRows' => array_slice($this->rows, 0, 3),
            'counts' => ['match' => $counts->get('match', 0), 'new' => $counts->get('new', 0), 'error' => $counts->get('error', 0)],
            'existing' => SiteRequirement::query()->where('site_id', $site->id)->count(),
        ])->title('Import necesar · '.$site->name);
    }
}
