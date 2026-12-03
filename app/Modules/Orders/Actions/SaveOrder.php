<?php

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Catalog\Enums\Unit;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creează sau actualizează o comandă împreună cu liniile ei, într-o singură tranzacție.
 *
 * $lines: [['id' => ?int, 'product_id' => int, 'quantity' => float, 'unit' => string,
 *           'unit_price' => ?float, 'needed_by' => ?string, 'notes' => ?string], …]
 */
class SaveOrder
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function handle(?Order $order, array $data, array $lines, User $user, bool $send = false): Order
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Comanda trebuie să aibă cel puțin o linie.']);
        }

        return DB::transaction(function () use ($order, $data, $lines, $user, $send) {
            $isNew = $order === null;
            $order ??= new Order([
                'number' => $this->nextNumber(),
                'status' => OrderStatus::Draft,
                'created_by' => $user->id,
                'source' => $data['source'] ?? 'manual',
            ]);

            if (! $isNew && ! $order->status->isEditable()) {
                throw ValidationException::withMessages(['lines' => 'O comandă '.mb_strtolower($order->status->label()).' nu mai poate fi modificată.']);
            }

            $order->fill([
                'site_id' => $data['site_id'],
                'supplier_id' => $data['supplier_id'],
                'order_date' => $data['order_date'] ?? today(),
                'supplier_reference' => $data['supplier_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'import_batch_id' => $data['import_batch_id'] ?? $order->import_batch_id,
                'work_phase_id' => array_key_exists('work_phase_id', $data) ? ($data['work_phase_id'] ?: null) : $order->work_phase_id,
            ]);

            if ($send && $order->status === OrderStatus::Draft) {
                $order->status = OrderStatus::Sent;
                $order->sent_at = now();
            }

            $order->save();

            $this->syncLines($order, $lines, $order->work_phase_id);

            $order->recalculateStatus();

            return $order->fresh();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function syncLines(Order $order, array $lines, ?int $orderPhaseId = null): void
    {
        $existing = $order->lines()->withDelivered()->with('product:id,name')->get()->keyBy('id');
        $keptIds = [];

        foreach (array_values($lines) as $position => $line) {
            $attributes = [
                'product_id' => (int) $line['product_id'],
                'position' => $position,
                'quantity' => round((float) $line['quantity'], 3),
                'unit' => Unit::from($line['unit']),
                'unit_price' => ($line['unit_price'] ?? '') === '' || $line['unit_price'] === null ? null : round((float) $line['unit_price'], 4),
                'needed_by' => ($line['needed_by'] ?? null) ?: null,
                'notes' => ($line['notes'] ?? null) ?: null,
                // etapa liniei (din secțiunea Excel-ului) sau, implicit, etapa comenzii
                'work_phase_id' => ((int) ($line['work_phase_id'] ?? 0)) ?: $orderPhaseId,
            ];

            $id = $line['id'] ?? null;

            if ($id && $existing->has($id)) {
                /** @var OrderLine $model */
                $model = $existing->get($id);
                $delivered = $model->deliveredQuantity();

                if ($delivered > 0 && (int) $model->product_id !== $attributes['product_id']) {
                    throw ValidationException::withMessages([
                        "lines.$position.product_id" => 'Produsul nu poate fi schimbat: linia are deja recepții.',
                    ]);
                }

                $model->update($attributes);
                $keptIds[] = $model->id;
            } else {
                $keptIds[] = $order->lines()->create($attributes + ['confirmation_status' => ConfirmationStatus::Pending])->id;
            }
        }

        foreach ($existing as $id => $model) {
            if (in_array($id, $keptIds, true)) {
                continue;
            }

            if ($model->deliveredQuantity() > 0) {
                throw ValidationException::withMessages([
                    'lines' => 'Linia „'.$model->product?->name.'” are deja recepții și nu poate fi ștearsă.',
                ]);
            }

            $model->delete();
        }
    }

    /** CMD-2026-0001, CMD-2026-0002 … (numerotare per firmă și an) */
    public function nextNumber(): string
    {
        $prefix = 'CMD-'.now()->year.'-';

        $last = Order::withTrashed()
            ->where('number', 'like', $prefix.'%')
            ->orderByDesc('number')
            ->value('number');

        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
