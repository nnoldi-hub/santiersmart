<?php

namespace App\Modules\Inventory\Livewire;

use App\Models\User;
use App\Modules\Inventory\Actions\StockService;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Support\Features;
use App\Shared\Support\NumberParser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tabul „Stoc” al șantierului: ce e pe șantier și documentele de ieșire (consum, mutare, retur, inventar).
 */
class SiteStock extends Component
{
    #[Locked]
    public int $siteId;

    public string $search = '';

    public bool $onlyInStock = true;

    /** null | consum | transfer_out | retur | inventar */
    public ?string $mode = null;

    /** @var array<string, string> [product_id|unit => cantitate] */
    public array $qty = [];

    public string $moved_on = '';

    public string $work_phase_id = '';

    public string $zone = '';

    public string $other_site_id = '';

    public string $supplier_id = '';

    public string $notes = '';

    public function boot(): void
    {
        abort_unless(Features::enabled('stoc'), 404);
    }

    public function mount(int $siteId): void
    {
        $this->siteId = $siteId;
        $this->site();
    }

    private function site(): Site
    {
        /** @var User $user */
        $user = Auth::user();

        return Site::query()->visibleTo($user)->findOrFail($this->siteId);
    }

    public function open(string $mode): void
    {
        $this->authorize('manage-orders');

        $allowed = [StockMovement::CONSUM => 'stoc', StockMovement::TRANSFER_OUT => 'transferuri', StockMovement::RETUR => 'retur_inventar', StockMovement::INVENTAR => 'retur_inventar'];
        abort_unless(isset($allowed[$mode]) && Features::enabled($allowed[$mode]), 404);

        $this->resetValidation();
        $this->reset(['qty', 'work_phase_id', 'zone', 'other_site_id', 'supplier_id', 'notes']);
        $this->moved_on = today()->toDateString();
        $this->mode = $mode;

        if ($mode === StockMovement::INVENTAR) {
            // numărătoarea pornește de la stocul din aplicație
            foreach (app(StockService::class)->forSite($this->site()) as $row) {
                $this->qty[$row['key']] = $this->fmt($row['stock']);
            }
        }
    }

    public function close(): void
    {
        $this->mode = null;
    }

    public function fillAll(string $key): void
    {
        $row = app(StockService::class)->forSite($this->site())->get($key);
        if ($row) {
            $this->qty[$key] = $this->fmt(max(0, $row['stock']));
        }
    }

    public function save(): void
    {
        $this->authorize('manage-orders');
        abort_if($this->mode === null, 400);

        $this->validate([
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'work_phase_id' => ['nullable', Rule::in(array_keys(\App\Modules\Reporting\Models\WorkPhase::options()))],
            'zone' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'other_site_id' => [$this->mode === StockMovement::TRANSFER_OUT ? 'required' : 'nullable'],
            'supplier_id' => [$this->mode === StockMovement::RETUR ? 'required' : 'nullable'],
        ], [
            'other_site_id.required' => 'Alege șantierul pe care se mută marfa.',
            'supplier_id.required' => 'Alege furnizorul la care se face returul.',
        ], ['moved_on' => 'data']);

        $lines = [];
        foreach ($this->qty as $key => $value) {
            if (trim((string) $value) === '') {
                continue;
            }
            $number = NumberParser::parse($value);
            if ($number === null || $number < 0) {
                $this->addError("lines.$key", 'Cantitate invalidă.');

                return;
            }
            $lines[$key] = $number;
        }

        /** @var User $user */
        $user = Auth::user();
        $service = app(StockService::class);
        $site = $this->site();

        if ($this->mode === StockMovement::INVENTAR) {
            $result = $service->inventory($site, $lines, $this->moved_on, $this->notes ?: null, $user);
            $message = $result['changes'] ? "Inventar {$result['document']}: {$result['changes']} materiale corectate." : 'Stocul numărat e identic cu cel din aplicație.';
        } else {
            $document = $service->issue($this->mode, $site, $lines, [
                'moved_on' => $this->moved_on,
                'work_phase_id' => $this->work_phase_id !== '' ? (int) $this->work_phase_id : null,
                'zone' => $this->zone ?: null,
                'other_site_id' => $this->other_site_id !== '' ? (int) $this->other_site_id : null,
                'supplier_id' => $this->supplier_id !== '' ? (int) $this->supplier_id : null,
                'notes' => $this->notes ?: null,
            ], $user);
            $message = StockMovement::TYPES[$this->mode]['label'].' '.$document.' înregistrat.';
        }

        $this->mode = null;
        $this->dispatch('toast', type: 'success', message: $message);
    }

    public function cancelDocument(string $document): void
    {
        $this->authorize('manage-orders');
        abort_unless(StockMovement::query()->where('document', $document)->where('site_id', $this->siteId)->exists(), 404);

        app(StockService::class)->cancel($document);
        $this->dispatch('toast', type: 'success', message: "Documentul {$document} a fost anulat.");
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    public function render()
    {
        $site = $this->site();
        $rows = app(StockService::class)->forSite($site);
        $all = $rows;

        if ($this->search !== '') {
            $needle = mb_strtolower($this->search);
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower($r['name'].' '.$r['code']), $needle));
        }
        if ($this->onlyInStock && $this->mode !== StockMovement::INVENTAR) {
            $rows = $rows->filter(fn ($r) => abs($r['stock']) > 0.0005 || $this->mode === null && $r['consumed'] > 0);
        }
        if (in_array($this->mode, [StockMovement::CONSUM, StockMovement::TRANSFER_OUT, StockMovement::RETUR], true)) {
            $rows = $rows->filter(fn ($r) => $r['stock'] > 0.0005);
        }

        /** @var User $user */
        $user = Auth::user();

        return view('inventory::site-stock', [
            'site' => $site,
            'rows' => $rows,
            'totals' => ['materials' => $all->filter(fn ($r) => $r['stock'] > 0.0005)->count(), 'consumed_lines' => $all->filter(fn ($r) => $r['consumed'] > 0)->count()],
            'documents' => StockMovement::query()->where('site_id', $site->id)
                ->with('product:id,name', 'otherSite:id,name', 'supplier:id,name')
                ->latest('moved_on')->latest('id')->limit(200)->get()->groupBy('document')->take(15),
            'canEdit' => $user->can('manage-orders'),
            'features' => collect(array_keys(Features::MODULES))->mapWithKeys(fn ($m) => [$m => Features::enabled($m)]),
            'otherSites' => Site::query()->visibleTo($user)->active()->whereKeyNot($site->id)->orderBy('name')->pluck('name', 'id'),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'phases' => \App\Modules\Reporting\Models\WorkPhase::options(),
            'types' => StockMovement::TYPES,
        ]);
    }
}
