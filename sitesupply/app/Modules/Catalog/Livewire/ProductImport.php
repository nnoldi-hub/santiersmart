<?php

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Import\ColumnMapper;
use App\Modules\Orders\Import\SpreadsheetReader;
use App\Shared\Support\NumberParser;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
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
 * Import bază de date materiale din Excel: materialele existente (același cod / aceeași denumire)
 * se actualizează, cele noi se adaugă.
 */
#[Layout('layouts.app')]
#[Title('Import materiale')]
class ProductImport extends Component
{
    use ResolvesUploads;
    use WithFileUploads;

    public const FIELDS = [
        'code' => 'Cod',
        'name' => 'Denumire',
        'category' => 'Categorie',
        'unit' => 'Unitate de măsură',
        'reference_price' => 'Preț de referință',
        'description' => 'Specificații',
    ];

    private const KEYWORDS = [
        'reference_price' => ['pret referinta', 'pret unitar', 'pret', 'pu', 'price', 'pret fara tva'],
        'unit' => ['um', 'u m', 'u/m', 'unitate', 'unit', 'unitate masura'],
        'category' => ['categorie', 'grupa', 'familie', 'category', 'tip'],
        'code' => ['cod produs', 'cod articol', 'cod intern', 'cod', 'code', 'sku'],
        'name' => ['denumire', 'produs', 'material', 'articol', 'name', 'descriere produs'],
        'description' => ['specificatii', 'descriere', 'detalii', 'observatii'],
    ];

    public int $step = 1;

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

    public bool $updatePrices = true;

    public function mount(): void
    {
        $this->mapping = array_fill_keys(array_keys(self::FIELDS), '');
    }

    public function analyze(SpreadsheetReader $reader, ColumnMapper $mapper): void
    {
        $this->resolveUploads('file');

        $this->validate(['file' => ['required', 'file', 'max:10240', 'extensions:xlsx,xls,csv']], [
            'file.required' => 'Alege fișierul Excel cu materialele.',
            'file.extensions' => 'Fișierul trebuie să fie Excel (.xlsx, .xls) sau CSV.',
        ]);

        $this->originalName = $this->file->getClientOriginalName();
        $path = $this->file->storeAs('imports/'.app(CurrentTenant::class)->id().'/'.now()->format('Y/m'),
            Str::uuid().'.'.strtolower($this->file->getClientOriginalExtension()), 'local');

        try {
            $data = $reader->read(Storage::disk('local')->path($path), 3000);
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

        $guess = $mapper->guess($this->headers, self::KEYWORDS);
        $this->mapping = array_map(fn ($v) => $v === null ? '' : (string) $v,
            array_merge(array_fill_keys(array_keys(self::FIELDS), null), array_intersect_key($guess, self::FIELDS)));

        $this->step = 2;
    }

    public function buildPreview(): void
    {
        $columns = array_keys($this->headers);

        $this->validate([
            'mapping.name' => ['required', Rule::in($columns)],
        ], ['mapping.name.required' => 'Alege coloana cu denumirea materialului.']);

        $existing = Product::withTrashed()->get(['id', 'code', 'name']);
        $byCode = $existing->filter(fn ($p) => $p->code)->keyBy(fn ($p) => mb_strtolower(trim($p->code)));
        $byName = $existing->keyBy(fn ($p) => mb_strtolower(trim($p->name)));

        $get = fn (array $row, string $field) => ($this->mapping[$field] ?? '') === '' ? null : ($row[(int) $this->mapping[$field]] ?? null);

        $this->preview = [];
        foreach ($this->rows as $i => $row) {
            $name = trim((string) $get($row, 'name'));
            $code = trim((string) $get($row, 'code'));

            if ($name === '' && $code === '') {
                continue;
            }

            $unitText = trim((string) $get($row, 'unit'));
            $unit = Unit::fromText($unitText);
            $match = ($code !== '' ? $byCode->get(mb_strtolower($code)) : null) ?? ($name !== '' ? $byName->get(mb_strtolower($name)) : null);

            $this->preview[] = [
                'row' => $i + 1,
                'code' => $code ?: null,
                'name' => $name ?: null,
                'category' => trim((string) $get($row, 'category')) ?: null,
                'unit' => ($unit ?? Unit::Piece)->value,
                'unit_note' => $unitText !== '' && $unit === null ? "UM „{$unitText}” necunoscută → buc" : null,
                'reference_price' => NumberParser::parse($get($row, 'reference_price')),
                'description' => trim((string) $get($row, 'description')) ?: null,
                'product_id' => $match?->id,
                'status' => $name === '' ? 'error' : ($match ? 'update' : 'new'),
            ];
        }

        $this->step = 3;
    }

    public function import(): void
    {
        $this->authorize('manage-orders');

        $created = 0;
        $updated = 0;

        DB::transaction(function () use (&$created, &$updated) {
            foreach ($this->preview as $item) {
                if ($item['status'] === 'error') {
                    continue;
                }

                $attributes = array_filter([
                    'code' => $item['code'],
                    'name' => Str::limit($item['name'], 250, ''),
                    'category' => $item['category'],
                    'unit' => $item['unit'],
                    'description' => $item['description'] ? Str::limit($item['description'], 500, '') : null,
                    'reference_price' => $this->updatePrices ? $item['reference_price'] : null,
                ], fn ($v) => $v !== null);

                if ($item['product_id'] && ($product = Product::withTrashed()->find($item['product_id']))) {
                    if ($product->trashed()) {
                        $product->restore();
                    }
                    $product->fill($attributes + ['is_active' => true])->save();
                    $updated++;
                } else {
                    Product::create($attributes + ['is_active' => true]);
                    $created++;
                }
            }
        });

        session()->flash('success', "Import finalizat: $created materiale noi, $updated actualizate.");
        $this->redirect(route('products.index'), navigate: true);
    }

    public function restart(): void
    {
        $this->reset(['file', 'originalName', 'headers', 'rows', 'totalRows', 'preview']);
        $this->mapping = array_fill_keys(array_keys(self::FIELDS), '');
        $this->step = 1;
    }

    public function render()
    {
        $counts = collect($this->preview)->countBy('status');

        return view('catalog::product-import', [
            'fields' => self::FIELDS,
            'sampleRows' => array_slice($this->rows, 0, 3),
            'counts' => ['new' => $counts->get('new', 0), 'update' => $counts->get('update', 0), 'error' => $counts->get('error', 0)],
        ]);
    }
}
