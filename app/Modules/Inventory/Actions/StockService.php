<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Sites\Models\Site;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stocul pe șantier = recepționat (din avize) + mișcări (consum, mutări, retur, inventar).
 * Cheia unui material: product_id|unit (aceeași ca în situația materialelor).
 */
class StockService
{
    /**
     * @return Collection<string, array{key: string, product_id: int, name: string, code: ?string, unit: Unit, received: float, consumed: float, transferred: float, returned: float, adjusted: float, stock: float}>
     */
    public function forSite(Site $site): Collection
    {
        $received = DB::table('delivery_lines')
            ->join('delivery_notes', 'delivery_notes.id', '=', 'delivery_lines.delivery_note_id')
            ->join('order_lines', 'order_lines.id', '=', 'delivery_lines.order_line_id')
            ->where('delivery_notes.site_id', $site->id)
            ->where('delivery_notes.tenant_id', $site->tenant_id)
            ->groupBy('order_lines.product_id', 'order_lines.unit')
            ->selectRaw('order_lines.product_id as product_id, order_lines.unit as unit, SUM(delivery_lines.quantity) as qty')
            ->get();

        $movements = StockMovement::query()
            ->where('site_id', $site->id)
            ->groupBy('product_id', 'unit', 'type')
            ->selectRaw('product_id, unit, type, SUM(quantity) as qty')
            ->get();

        $rows = [];
        $row = function (int $productId, string $unit) use (&$rows) {
            $key = $productId.'|'.$unit;
            $rows[$key] ??= ['key' => $key, 'product_id' => $productId, 'unit_value' => $unit,
                'received' => 0.0, 'consumed' => 0.0, 'transferred' => 0.0, 'returned' => 0.0, 'adjusted' => 0.0];

            return $key;
        };

        foreach ($received as $r) {
            $rows[$row((int) $r->product_id, (string) $r->unit)]['received'] += (float) $r->qty;
        }

        foreach ($movements as $m) {
            $unit = $m->unit instanceof Unit ? $m->unit->value : (string) $m->getRawOriginal('unit');
            $key = $row((int) $m->product_id, $unit);
            $field = match ($m->type) {
                StockMovement::CONSUM => 'consumed',
                StockMovement::TRANSFER_IN, StockMovement::TRANSFER_OUT => 'transferred',
                StockMovement::RETUR => 'returned',
                default => 'adjusted',
            };
            // consum și retur se afișează pozitiv (cât a ieșit); mutările și inventarul cu semn
            $rows[$key][$field] += in_array($field, ['consumed', 'returned'], true) ? -(float) $m->qty : (float) $m->qty;
        }

        $products = Product::withTrashed()->whereIn('id', collect($rows)->pluck('product_id'))->get(['id', 'name', 'code'])->keyBy('id');

        return collect($rows)
            ->map(function (array $r) use ($products) {
                $stock = $r['received'] - $r['consumed'] + $r['transferred'] - $r['returned'] + $r['adjusted'];
                $product = $products->get($r['product_id']);

                return [
                    'key' => $r['key'],
                    'product_id' => $r['product_id'],
                    'name' => $product?->name ?? '—',
                    'code' => $product?->code,
                    'unit' => Unit::tryFrom($r['unit_value']) ?? Unit::Piece,
                    'received' => round($r['received'], 3),
                    'consumed' => round($r['consumed'], 3),
                    'transferred' => round($r['transferred'], 3),
                    'returned' => round($r['returned'], 3),
                    'adjusted' => round($r['adjusted'], 3),
                    'stock' => round($stock, 3),
                ];
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
    }

    /**
     * Înregistrează un document de ieșire (consum / mutare / retur). Nu permite să iasă mai mult decât e pe stoc.
     *
     * @param  array<string, float>  $lines  [product_id|unit => cantitate pozitivă]
     * @param  array{moved_on: string, work_phase_id?: ?int, work_category?: ?string, zone?: ?string, other_site_id?: ?int, supplier_id?: ?int, notes?: ?string}  $meta
     */
    public function issue(string $type, Site $site, array $lines, array $meta, User $user): string
    {
        $lines = array_filter(array_map(fn ($q) => round((float) $q, 3), $lines), fn ($q) => $q > 0);

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Completează cantitatea pe cel puțin un material.']);
        }

        $stock = $this->forSite($site);
        foreach ($lines as $key => $quantity) {
            $available = $stock->get($key)['stock'] ?? 0.0;
            if ($quantity > $available + 0.0005) {
                $name = $stock->get($key)['name'] ?? 'material';
                throw ValidationException::withMessages(["lines.$key" => "Pe stoc sunt doar {$available} la {$name}."]);
            }
        }

        $target = null;
        if ($type === StockMovement::TRANSFER_OUT) {
            $target = Site::query()->whereKey($meta['other_site_id'] ?? 0)->whereKeyNot($site->id)->first();
            if (! $target) {
                throw ValidationException::withMessages(['other_site_id' => 'Alege șantierul pe care se mută marfa.']);
            }
        }

        $phase = ! empty($meta['work_phase_id']) ? \App\Modules\Reporting\Models\WorkPhase::find($meta['work_phase_id']) : null;

        return DB::transaction(function () use ($type, $site, $lines, $meta, $user, $target, $phase) {
            $document = $this->nextDocument($type);

            foreach ($lines as $key => $quantity) {
                [$productId, $unit] = explode('|', $key, 2);
                $base = [
                    'product_id' => (int) $productId,
                    'unit' => $unit,
                    'moved_on' => $meta['moved_on'],
                    'document' => $document,
                    'notes' => $meta['notes'] ?? null,
                    'user_id' => $user->id,
                ];

                StockMovement::create($base + [
                    'site_id' => $site->id,
                    'type' => $type,
                    'quantity' => -$quantity,
                    'work_category' => $type === StockMovement::CONSUM ? ($phase?->name ?? $meta['work_category'] ?? null) : null,
                    'work_phase_id' => $type === StockMovement::CONSUM ? $phase?->id : null,
                    'zone' => $type === StockMovement::CONSUM ? ($meta['zone'] ?? null) : null,
                    'other_site_id' => $target?->id,
                    'supplier_id' => $type === StockMovement::RETUR ? ($meta['supplier_id'] ?? null) : null,
                ]);

                if ($target) {
                    StockMovement::create($base + [
                        'site_id' => $target->id,
                        'type' => StockMovement::TRANSFER_IN,
                        'quantity' => $quantity,
                        'other_site_id' => $site->id,
                    ]);
                }
            }

            return $document;
        });
    }

    /**
     * Inventar: cantitățile numărate pe teren → ajustări (+/−) față de stocul din aplicație.
     *
     * @param  array<string, float>  $counted  [product_id|unit => cantitate numărată]
     * @return array{document: ?string, changes: int}
     */
    public function inventory(Site $site, array $counted, string $date, ?string $notes, User $user): array
    {
        $stock = $this->forSite($site);
        $changes = [];

        foreach ($counted as $key => $quantity) {
            $diff = round((float) $quantity - ($stock->get($key)['stock'] ?? 0.0), 3);
            if (abs($diff) >= 0.001) {
                $changes[$key] = $diff;
            }
        }

        if ($changes === []) {
            return ['document' => null, 'changes' => 0];
        }

        $document = DB::transaction(function () use ($site, $changes, $date, $notes, $user) {
            $document = $this->nextDocument(StockMovement::INVENTAR);
            foreach ($changes as $key => $diff) {
                [$productId, $unit] = explode('|', $key, 2);
                StockMovement::create([
                    'site_id' => $site->id, 'product_id' => (int) $productId, 'unit' => $unit,
                    'type' => StockMovement::INVENTAR, 'quantity' => $diff, 'moved_on' => $date,
                    'document' => $document, 'notes' => $notes, 'user_id' => $user->id,
                ]);
            }

            return $document;
        });

        return ['document' => $document, 'changes' => count($changes)];
    }

    /** Anulează un document (toate mișcările lui, inclusiv intrarea pe șantierul destinație la mutări). */
    public function cancel(string $document): void
    {
        StockMovement::query()->where('document', $document)->get()->each->delete();
    }

    private function nextDocument(string $type): string
    {
        $prefix = StockMovement::TYPES[$type]['prefix'].'-'.now()->year.'-';
        $last = StockMovement::query()->where('document', 'like', $prefix.'%')->orderByDesc('document')->value('document');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
