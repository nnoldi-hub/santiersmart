<?php

namespace App\Modules\Orders\Import;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Actions\SaveOrder;
use App\Modules\Orders\Models\ImportBatch;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Models\Site;
use App\Modules\Suppliers\Matching\ProductMatcher;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Support\DateParser;
use App\Shared\Support\NumberParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Transformă rândurile din Excel în linii de comandă:
 *  - preview(): arată ce se va importa (produs găsit / produs nou / eroare) fără să scrie nimic
 *  - import(): creează produsele lipsă și comanda, într-o singură tranzacție
 */
class OrderImporter
{
    public function __construct(
        private readonly SaveOrder $saveOrder,
        private readonly ProductMatcher $matcher,
    ) {}

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, int|string|null>  $mapping
     * @return array<int, array<string, mixed>>
     */
    public function preview(array $rows, array $mapping, ?Supplier $supplier = null): array
    {
        $products = Product::query()->get(['id', 'code', 'name', 'unit']);
        $byCode = $products->filter(fn ($p) => $p->code)->keyBy(fn ($p) => mb_strtolower(trim($p->code)));
        $byName = $products->keyBy(fn ($p) => mb_strtolower(trim($p->name)));

        $get = function (array $row, string $field) use ($mapping) {
            $index = $mapping[$field] ?? null;

            return ($index === null || $index === '') ? null : ($row[(int) $index] ?? null);
        };

        $items = [];
        $section = null;
        $sectionPhaseId = null;
        $phases = \App\Modules\Reporting\Models\WorkPhase::forTenant();

        foreach ($rows as $i => $row) {
            $code = trim((string) $get($row, 'code'));
            $name = trim((string) $get($row, 'name'));

            // codul scris în fața denumirii: „(6003856) PREZON …” (ex. listele Dedeman)
            if ($code === '' && $name !== '') {
                [$embedded, $cleanName] = LineText::splitCode($name);
                if ($embedded !== null) {
                    [$code, $name] = [$embedded, $cleanName];
                }
            }
            $quantity = NumberParser::parse($get($row, 'quantity'));
            $unitText = trim((string) $get($row, 'unit'));
            $price = NumberParser::parse($get($row, 'unit_price'));
            $neededBy = DateParser::parse($get($row, 'needed_by'));
            $notes = trim((string) $get($row, 'notes'));

            // rânduri fără cod, denumire și cantitate (ex. totaluri, separatori) se ignoră
            if ($code === '' && $name === '' && $quantity === null) {
                continue;
            }

            // titlu de secțiune („SANITARE”, „CANALIZARE”): devine categoria materialelor de sub el
            if ($code === '' && LineText::isSectionTitle($name, $quantity, $unitText, $price)) {
                $section = LineText::categoryName($name);
                $sectionPhaseId = \App\Modules\Reporting\Models\WorkPhase::match($name, $phases)?->id;

                continue;
            }

            $item = [
                'row' => $i + 1,
                'code' => $code ?: null,
                'name' => $name ?: null,
                'quantity' => $quantity,
                'unit' => null,
                'unit_text' => $unitText,
                'unit_price' => $price,
                'needed_by' => $neededBy,
                'notes' => $notes ?: null,
                'category' => $section,
                'work_phase_id' => $sectionPhaseId,
                'product_id' => null,
                'status' => 'new',
                'message' => null,
            ];

            $product = ($code !== '' ? $byCode->get(mb_strtolower($code)) : null)
                ?? ($name !== '' ? $byName->get(mb_strtolower($name)) : null);

            // catalogul de echivalențe al furnizorului (cod furnizor, denumire la furnizor, denumire normalizată)
            if (! $product && $supplier) {
                $match = $this->matcher->match($supplier, $code ?: null, null, $name ?: null);
                if ($match->isCertain()) {
                    $product = $products->firstWhere('id', $match->productId);
                } elseif ($match->found()) {
                    $item['message'] = 'Posibil același produs cu „'.$products->firstWhere('id', $match->productId)?->name.'”. Dacă da, adaugă codul în catalogul furnizorului.';
                }
            }

            if ($product) {
                $item['product_id'] = $product->id;
                $item['name'] = $item['name'] ?? $product->name;
                $item['status'] = 'match';
            }

            $unit = Unit::fromText($unitText) ?? $product?->unit;
            $item['unit'] = ($unit ?? Unit::Piece)->value;

            if ($unitText !== '' && Unit::fromText($unitText) === null && $item['message'] === null) {
                $item['message'] = "UM „{$unitText}” necunoscută, se folosește „{$item['unit']}”.";
            }

            if ($quantity === null || $quantity <= 0) {
                $item['status'] = 'error';
                $item['message'] = 'Cantitate lipsă sau invalidă.';
            } elseif (! $product && $name === '') {
                $item['status'] = 'error';
                $item['message'] = 'Produs necunoscut și fără denumire – nu poate fi creat.';
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items  rezultatul preview()
     * @param  array{original_name?: ?string, path?: ?string, total?: int}  $file
     */
    public function import(Site $site, Supplier $supplier, array $items, User $user, array $file = [], bool $send = false, ?string $orderDate = null, ?int $workPhaseId = null): Order
    {
        $valid = array_values(array_filter($items, fn ($i) => $i['status'] !== 'error'));

        if ($valid === []) {
            throw new \InvalidArgumentException('Nu există rânduri valide de importat.');
        }

        return DB::transaction(function () use ($site, $supplier, $items, $valid, $user, $file, $send, $orderDate, $workPhaseId) {
            $batch = ImportBatch::create([
                'type' => 'comanda',
                'user_id' => $user->id,
                'original_name' => $file['original_name'] ?? null,
                'path' => $file['path'] ?? null,
                'rows_total' => $file['total'] ?? count($items),
                'rows_imported' => count($valid),
                'errors' => array_values(array_map(
                    fn ($i) => ['row' => $i['row'], 'message' => $i['message']],
                    array_filter($items, fn ($i) => $i['status'] === 'error')
                )) ?: null,
            ]);

            $createdProducts = [];
            $lines = [];

            foreach ($valid as $item) {
                $productId = $item['product_id'];

                if (! $productId) {
                    $key = mb_strtolower(($item['code'] ?? '').'|'.$item['name']);

                    $productId = $createdProducts[$key] ??= $this->findOrCreateProduct($item)->id;
                }

                $lines[] = [
                    'product_id' => $productId,
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'],
                    'unit_price' => $item['unit_price'],
                    'needed_by' => $item['needed_by'],
                    'notes' => $item['notes'],
                    'work_phase_id' => $item['work_phase_id'] ?? null,
                ];
            }

            $order = $this->saveOrder->handle(null, [
                'site_id' => $site->id,
                'supplier_id' => $supplier->id,
                'order_date' => $orderDate ?: today()->toDateString(),
                'source' => 'import',
                'work_phase_id' => $workPhaseId,
                'import_batch_id' => $batch->id,
                'notes' => isset($file['original_name']) ? 'Importat din '.$file['original_name'] : null,
            ], $lines, $user, $send);

            $batch->update(['result' => ['order_id' => $order->id, 'products_created' => count($createdProducts)]]);

            return $order;
        });
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function findOrCreateProduct(array $item): Product
    {
        $product = Product::withTrashed()
            ->where($item['code'] ? 'code' : 'name', $item['code'] ?: $item['name'])
            ->first();

        if ($product) {
            if ($product->trashed()) {
                $product->restore();
            }

            return $product;
        }

        return Product::create([
            'code' => $item['code'],
            'name' => Str::limit($item['name'] ?? $item['code'], 250, ''),
            'unit' => $item['unit'],
            'category' => $item['category'] ?? null,
            'reference_price' => $item['unit_price'] ?? null,
            'is_active' => true,
        ]);
    }
}
