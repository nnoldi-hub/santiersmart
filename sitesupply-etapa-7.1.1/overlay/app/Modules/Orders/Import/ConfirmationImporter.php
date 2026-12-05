<?php

namespace App\Modules\Orders\Import;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Orders\Actions\ConfirmOrder;
use App\Modules\Orders\Models\Confirmation;
use App\Modules\Orders\Models\ImportBatch;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Suppliers\Matching\MatchResult;
use App\Modules\Suppliers\Matching\ProductMatcher;
use App\Shared\Support\DateParser;
use App\Shared\Support\NumberParser;
use Illuminate\Support\Facades\DB;

/**
 * Import confirmare furnizor din Excel:
 *  preview() – potrivește fiecare rând cu o linie a comenzii (cod / EAN / denumire), cu conversie UM
 *  import()  – aplică confirmarea și învață echivalențele alese manual
 */
class ConfirmationImporter
{
    public function __construct(
        private readonly ProductMatcher $matcher,
        private readonly ConfirmOrder $confirmOrder,
    ) {}

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, int|string|null>  $mapping
     * @return array<int, array<string, mixed>>
     */
    public function preview(Order $order, array $rows, array $mapping): array
    {
        $order->loadMissing(['supplier', 'lines' => fn ($q) => $q->withDelivered()->with('product:id,code,name')]);
        $lines = $order->lines;
        $productIds = $lines->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $get = function (array $row, string $field) use ($mapping) {
            $index = $mapping[$field] ?? null;

            return ($index === null || $index === '') ? null : ($row[(int) $index] ?? null);
        };

        $items = [];

        foreach ($rows as $i => $row) {
            $code = trim((string) $get($row, 'code'));
            $ean = trim((string) $get($row, 'ean'));
            $name = trim((string) $get($row, 'name'));
            $quantity = NumberParser::parse($get($row, 'quantity'));
            $unitText = trim((string) $get($row, 'unit'));
            $rawDate = $get($row, 'delivery_date');
            $date = DateParser::parse($rawDate);

            if ($code === '' && $ean === '' && $name === '') {
                continue;
            }

            $match = $this->matcher->match($order->supplier, $code ?: null, $ean ?: null, $name ?: null, $productIds);

            $item = [
                'row' => $i + 1,
                'code' => $code ?: null,
                'ean' => $ean ?: null,
                'name' => $name ?: null,
                'original_quantity' => $quantity,
                'original_unit' => $unitText ?: null,
                'quantity' => $quantity,
                'delivery_date' => $date,
                'order_line_id' => null,
                'method' => $match->method,
                'score' => $match->score,
                'status' => 'review',
                'message' => null,
                'candidates' => [],
            ];

            if ($rawDate !== null && $rawDate !== '' && $date === null) {
                $item['message'] = 'Termen nerecunoscut: „'.$rawDate.'”.';
            }

            if ($match->found()) {
                $line = $this->lineForProduct($lines, $match->productId);
                $item['order_line_id'] = $line?->id;
                $item['status'] = $match->isCertain() && $line ? 'match' : 'review';

                // conversie UM: furnizorul confirmă în unitatea lui (ex. paleți), noi urmărim saci
                $sp = $match->supplierProduct;
                $unit = Unit::fromText($unitText);
                if ($line && $quantity !== null && $sp && (float) $sp->conversion_factor !== 1.0
                    && ($unit === null || $unit !== $line->unit)) {
                    $item['quantity'] = $sp->toProductQuantity($quantity);
                    $item['message'] = trim(($item['message'] ?? '').' Convertit: '.$quantity.' '.($unitText ?: 'UM furnizor')
                        .' × '.rtrim(rtrim((string) $sp->conversion_factor, '0'), '.').' = '.$item['quantity'].' '.$line->unit->label().'.');
                }
            }

            // candidați pentru alegerea manuală: liniile comenzii cu produsele propuse, apoi restul
            $suggested = collect($match->candidates)->pluck('product_id')->all();
            $item['candidates'] = $lines
                ->sortBy(fn (OrderLine $l) => in_array((int) $l->product_id, $suggested, true) ? array_search((int) $l->product_id, $suggested, true) : 99)
                ->map(fn (OrderLine $l) => ['id' => $l->id, 'label' => $l->product?->name.' · '.rtrim(rtrim((string) $l->quantity, '0'), '.').' '.$l->unit->label()])
                ->values()
                ->all();

            $items[] = $item;
        }

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items  din preview(), cu order_line_id ales de utilizator ('' = ignoră)
     * @param  array{original_name?: ?string, path?: ?string, total?: int}  $file
     */
    public function import(Order $order, array $items, User $user, array $file = [], ?string $receivedOn = null): Confirmation
    {
        $order->loadMissing('supplier');
        $selected = array_values(array_filter($items, fn ($i) => ! empty($i['order_line_id'])));

        return DB::transaction(function () use ($order, $items, $selected, $user, $file, $receivedOn) {
            $batch = ImportBatch::create([
                'type' => 'confirmare',
                'user_id' => $user->id,
                'original_name' => $file['original_name'] ?? null,
                'path' => $file['path'] ?? null,
                'rows_total' => $file['total'] ?? count($items),
                'rows_imported' => count($selected),
            ]);

            $lineProducts = $order->lines()->pluck('product_id', 'id');

            $rows = [];
            foreach ($selected as $item) {
                $lineId = (int) $item['order_line_id'];
                $method = $item['method'];

                // rând ales/corectat manual sau potrivit doar după denumire / cod intern → îl învățăm
                $chosenManually = ! in_array($method, [MatchResult::EAN, MatchResult::SUPPLIER_CODE], true) || $item['status'] === 'review';
                if ($chosenManually && ($item['code'] || $item['ean'] || $item['name'])) {
                    $this->matcher->learn($order->supplier, (int) $lineProducts[$lineId], $item['code'], $item['ean'], $item['name'], Unit::fromText($item['original_unit'] ?? null));
                    $method = $item['status'] === 'review' ? 'manual' : $method;
                }

                $rows[] = [
                    'order_line_id' => $lineId,
                    'quantity' => $item['quantity'],
                    'delivery_date' => $item['delivery_date'],
                    'supplier_code' => $item['code'],
                    'ean' => $item['ean'],
                    'description' => $item['name'],
                    'original_quantity' => $item['original_quantity'],
                    'original_unit' => $item['original_unit'],
                    'match_method' => $method,
                ];
            }

            $confirmation = $this->confirmOrder->handle($order, $rows, $user, 'import', $batch->id,
                isset($file['original_name']) ? 'Importat din '.$file['original_name'] : null, $receivedOn);

            $batch->update(['result' => ['confirmation_id' => $confirmation->id]]);

            return $confirmation;
        });
    }

    /** Linia comenzii pentru produs; dacă sunt mai multe, prima cu rest de livrat. */
    private function lineForProduct($lines, ?int $productId): ?OrderLine
    {
        $matching = $lines->filter(fn (OrderLine $l) => (int) $l->product_id === $productId);

        return $matching->first(fn (OrderLine $l) => $l->remainingQuantity() > 0) ?? $matching->first();
    }
}
