<?php

namespace App\Modules\Deliveries\Livewire;

use App\Models\User;
use App\Modules\Deliveries\Actions\CreateOrderFromDelivery;
use App\Modules\Deliveries\Actions\ProposeDeliveryLines;
use App\Modules\Deliveries\Actions\RecordDelivery;
use App\Modules\Deliveries\Jobs\ProcessDeliveryDraft;
use App\Modules\Deliveries\Livewire\Concerns\HasUnorderedLines;
use App\Modules\Deliveries\Models\DeliveryDraft;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Suppliers\Matching\MatchResult;
use App\Modules\Suppliers\Matching\ProductMatcher;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Ocr\ExtractedDocument;
use App\Shared\Support\NumberParser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Verificarea unui aviz citit automat: cantitățile vin precompletate, omul corectează și confirmă.
 * Doar după „Confirm recepția” se modifică situația comenzilor.
 */
#[Layout('layouts.app')]
class ReviewDraft extends Component
{
    use HasUnorderedLines;

    #[Locked]
    public int $draftId;

    #[Locked]
    public bool $initialized = false;

    public string $supplier_id = '';

    public string $number = '';

    public string $delivery_date = '';

    public string $notes = '';

    /** @var array<int|string, string> [order_line_id => cantitate] */
    public array $quantities = [];

    /** Rânduri de pe aviz nepotrivite automat, alocate manual unei linii. @var array<int|string, string> [index rând => order_line_id] */
    public array $assignments = [];

    /** Linii precompletate din citiri nesigure. @var array<int, bool> */
    #[Locked]
    public array $lowLines = [];

    public function mount(int $draft): void
    {
        $model = $this->findDraft($draft);
        $this->draftId = $model->id;

        if ($model->status === DeliveryDraft::CONFIRMED && $model->delivery_note_id) {
            $this->redirect(route('deliveries.show', $model->delivery_note_id), navigate: true);

            return;
        }

        $this->initializeFrom($model);
    }

    private function findDraft(int $id): DeliveryDraft
    {
        /** @var User $user */
        $user = Auth::user();

        return DeliveryDraft::query()->visibleTo($user)->with('site:id,name')->findOrFail($id);
    }

    /** Apelat periodic cât timp avizul se citește. */
    public function refreshDraft(): void
    {
        if (! $this->initialized) {
            $this->initializeFrom($this->findDraft($this->draftId));
        }
    }

    private function initializeFrom(DeliveryDraft $draft): void
    {
        if ($draft->status === DeliveryDraft::FAILED) {
            $this->supplier_id = (string) ($draft->supplier_id ?? '');
            $this->delivery_date = today()->toDateString();
            $this->initialized = true;

            return;
        }

        if ($draft->status !== DeliveryDraft::READY) {
            return;
        }

        $proposal = $draft->proposal ?? [];

        $this->supplier_id = (string) ($draft->supplier_id ?? $proposal['supplier_id'] ?? '');
        $this->number = (string) ($proposal['number'] ?? '');
        $this->delivery_date = ($proposal['date'] ?? null) && $proposal['date'] <= today()->toDateString()
            ? $proposal['date'] : today()->toDateString();

        $this->applyProposal($proposal);
        $this->prefillExtras($proposal);
        $this->initialized = true;
    }

    /**
     * @param  array<string, mixed>  $proposal
     */
    private function applyProposal(array $proposal): void
    {
        $this->quantities = [];
        $this->assignments = [];
        $this->lowLines = [];

        foreach ($proposal['items'] ?? [] as $item) {
            $lineId = $item['order_line_id'] ?? null;
            if (! $lineId || $item['quantity'] === null) {
                continue;
            }

            $current = NumberParser::parse($this->quantities[$lineId] ?? '') ?? 0;
            $this->quantities[$lineId] = $this->fmt($current + (float) $item['quantity']);

            if (! empty($item['low'])) {
                $this->lowLines[(int) $lineId] = true;
            }
        }
    }

    /** Furnizorul schimbat manual → refacem potrivirea pe comenzile lui. */
    public function updatedSupplierId(): void
    {
        $proposer = app(ProposeDeliveryLines::class);
        $draft = $this->findDraft($this->draftId);

        if ($this->supplier_id === '' || ! $draft->extracted) {
            $this->quantities = [];

            return;
        }

        $proposal = $proposer->propose($draft->site_id, (int) $this->supplier_id, ExtractedDocument::fromArray($draft->extracted));
        $draft->update(['proposal' => $proposal, 'supplier_id' => (int) $this->supplier_id]);
        $this->applyProposal($proposal);
        $this->extra = [];
        $this->prefillExtras($proposal);
    }

    /**
     * Rândurile citite de pe aviz care nu sunt pe nicio comandă deschisă → „Marfă fără comandă”, precompletate,
     * cu materialul din catalog găsit după cod / denumire (dacă există). Rândurile „LIPSĂ” (cantitate 0) se sar.
     *
     * @param  array<string, mixed>  $proposal
     */
    private function prefillExtras(array $proposal): void
    {
        if ($this->supplier_id === '' || $this->extra !== []) {
            return;
        }

        $supplier = Supplier::find((int) $this->supplier_id);
        $draft = $this->findDraft($this->draftId);

        // cu comenzi deschise la furnizor, rândurile nepotrivite se alocă pe linii (cardul de alocare), nu aici
        if (! $supplier || app(ProposeDeliveryLines::class)->openLines($draft->site_id, $supplier->id)->isNotEmpty()) {
            return;
        }

        $matcher = app(\App\Modules\Suppliers\Matching\ProductMatcher::class);

        foreach ($proposal['items'] ?? [] as $item) {
            if (! empty($item['order_line_id']) || ($item['quantity'] ?? null) === null || (float) $item['quantity'] <= 0) {
                continue;
            }

            $description = trim(preg_replace('/\s*\[[^\]]*\]\s*$/u', '', (string) ($item['description'] ?? '')) ?? '');
            $this->addExtra((string) ($item['code'] ?? ''), $description, (string) ($item['unit'] ?? 'buc'), $this->fmt((float) $item['quantity']));

            {
                $match = $matcher->match($supplier, $item['code'] ?? null, null, $description);
                if ($match->isCertain() && $match->productId) {
                    $this->pickExtraProduct(array_key_last($this->extra), $match->productId);
                    $this->extra[array_key_last($this->extra)]['quantity'] = $this->fmt((float) $item['quantity']);
                }
            }
        }
    }

    /** Un rând nepotrivit de pe aviz a fost alocat unei linii: îi adăugăm cantitatea. */
    public function updatedAssignments(mixed $value, string $index): void
    {
        $draft = $this->findDraft($this->draftId);
        $item = collect($draft->proposal['items'] ?? [])->firstWhere('index', (int) $index);

        if (! $item || $value === '' || $item['quantity'] === null) {
            return;
        }

        $current = NumberParser::parse($this->quantities[$value] ?? '') ?? 0;
        $this->quantities[$value] = $this->fmt($current + (float) $item['quantity']);
        $this->lowLines[(int) $value] = true;
    }

    /** Rândurile de pe aviz nepotrivite cu nicio comandă → „Marfă fără comandă”. */
    public function addUnmatchedAsExtra(): void
    {
        $draft = $this->findDraft($this->draftId);
        $existing = collect($this->extra)->map(fn ($r) => mb_strtolower(trim($r['code'].'|'.$r['name'])));

        foreach ($draft->proposal['items'] ?? [] as $item) {
            $assigned = ($this->assignments[$item['index']] ?? '') !== '';
            if (! empty($item['order_line_id']) || $assigned) {
                continue;
            }
            $key = mb_strtolower(trim(($item['code'] ?? '').'|'.($item['description'] ?? '')));
            if ($existing->contains($key)) {
                continue;
            }
            $this->addExtra((string) ($item['code'] ?? ''), (string) ($item['description'] ?? ''), (string) ($item['unit'] ?? 'buc'),
                $item['quantity'] !== null ? $this->fmt((float) $item['quantity']) : '');
        }
    }

    public function fillRemaining(int $lineId): void
    {
        $line = $this->openLines()->firstWhere('id', $lineId);
        if ($line) {
            $this->quantities[$lineId] = $this->fmt($line->remainingQuantity());
        }
    }

    public function retry(): void
    {
        $draft = $this->findDraft($this->draftId);
        $draft->update(['status' => DeliveryDraft::QUEUED, 'error' => null]);
        $this->initialized = false;
        ProcessDeliveryDraft::dispatch($draft->id);
    }

    public function discard(): void
    {
        $draft = $this->findDraft($this->draftId);
        abort_if($draft->status === DeliveryDraft::CONFIRMED, 403);

        Storage::disk('local')->delete($draft->file_path);
        $siteId = $draft->site_id;
        $draft->delete();

        session()->flash('success', 'Ciorna a fost ștearsă.');
        $this->redirect(route('sites.show', $siteId), navigate: true);
    }

    public function save(RecordDelivery $action, ProductMatcher $matcher): void
    {
        $this->authorize('receive-deliveries');
        $draft = $this->findDraft($this->draftId);

        abort_if($draft->status === DeliveryDraft::CONFIRMED, 403);

        $this->validate([
            'supplier_id' => ['required', Rule::in(Supplier::query()->pluck('id')->all())],
            'number' => ['required', 'string', 'max:60'],
            'delivery_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['number.required' => 'Completează numărul avizului.'], ['supplier_id' => 'furnizor', 'delivery_date' => 'data recepției']);

        $parsed = [];
        foreach ($this->quantities as $lineId => $value) {
            if (trim((string) $value) === '') {
                continue;
            }
            $number = NumberParser::parse($value);
            if ($number === null || $number < 0) {
                $this->addError("quantities.$lineId", 'Cantitate invalidă.');

                return;
            }
            if ($number > 0) {
                $parsed[$lineId] = $number;
            }
        }

        $extra = $this->parsedExtra();
        if ($extra === null) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();

        $note = DB::transaction(function () use ($action, $draft, $parsed, $extra, $user) {
            if ($extra !== []) {
                $lineIds = app(CreateOrderFromDelivery::class)->handle(
                    $draft->site_id, Supplier::findOrFail((int) $this->supplier_id), $extra, $this->number, $this->delivery_date, $user
                );
                foreach ($lineIds as $index => $lineId) {
                    $parsed[$lineId] = $extra[$index]['quantity'];
                }
            }

            return $action->handle([
                'site_id' => $draft->site_id,
                'supplier_id' => (int) $this->supplier_id,
                'number' => $this->number,
                'delivery_date' => $this->delivery_date,
                'notes' => $this->notes ?: null,
            ], $parsed, $user, null, ['path' => $draft->file_path, 'name' => $draft->file_name]);
        });

        $this->learn($draft, $matcher);

        $draft->update(['status' => DeliveryDraft::CONFIRMED, 'delivery_note_id' => $note->id]);

        session()->flash('success', 'Recepția avizului '.$note->number.' a fost înregistrată.');
        $this->redirect(route('sites.show', $draft->site_id), navigate: true);
    }

    /** Alocările manuale și potrivirile nesigure confirmate devin echivalențe în catalogul furnizorului. */
    private function learn(DeliveryDraft $draft, ProductMatcher $matcher): void
    {
        $supplier = Supplier::find((int) $this->supplier_id);
        if (! $supplier) {
            return;
        }

        $items = collect($draft->proposal['items'] ?? []);
        $lineProducts = OrderLine::query()->whereIn('id', array_filter(array_merge(
            array_values($this->assignments),
            $items->pluck('order_line_id')->filter()->all()
        )))->pluck('product_id', 'id');

        foreach ($items as $item) {
            $lineId = $this->assignments[$item['index']] ?? null;
            $manual = $lineId !== null && $lineId !== '';

            if (! $manual) {
                if (($item['method'] ?? null) !== MatchResult::SIMILAR || empty($item['order_line_id'])) {
                    continue;
                }
                $lineId = $item['order_line_id'];
            }

            $productId = $lineProducts[(int) $lineId] ?? null;
            if ($productId && (($item['code'] ?? null) || ($item['description'] ?? null))) {
                $matcher->learn($supplier, (int) $productId, $item['code'] ?? null, null, $item['description'] ?? null);
            }
        }
    }

    /** @return Collection<int, OrderLine> */
    private function openLines(): Collection
    {
        $draft = $this->findDraft($this->draftId);

        if ($this->supplier_id === '') {
            return collect();
        }

        return app(ProposeDeliveryLines::class)->openLines($draft->site_id, (int) $this->supplier_id);
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    public function render()
    {
        $draft = $this->findDraft($this->draftId);
        $proposal = $draft->proposal ?? [];

        $unmatched = collect($proposal['items'] ?? [])->filter(fn ($i) => empty($i['order_line_id']))->values();

        // toți furnizorii activi (marfa poate veni și fără comandă în aplicație)
        $suppliers = Supplier::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', (int) $this->supplier_id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        return view('deliveries::review-draft', [
            'draft' => $draft,
            'proposal' => $proposal,
            'lines' => $this->openLines(),
            'unmatched' => $unmatched,
            'suppliers' => $suppliers,
            'isImage' => ! str_ends_with(strtolower($draft->file_path), '.pdf'),
            'extraProducts' => $this->supplier_id !== '' ? $this->extraProducts((int) $this->supplier_id) : [],
            'filledCount' => collect($this->quantities)->filter(fn ($v) => (NumberParser::parse($v) ?? 0) > 0)->count() + $this->extraCount(),
        ])->title('Verificare aviz');
    }
}
