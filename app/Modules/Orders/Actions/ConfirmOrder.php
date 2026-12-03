<?php

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Orders\Models\Confirmation;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Înregistrează confirmarea furnizorului pe liniile unei comenzi:
 * cantitatea confirmată și termenul de livrare.
 *
 * Dacă un rând are doar termen (fără cantitate), linia se consideră confirmată integral
 * – exact cazul confirmărilor de tip „Cod | Termen”.
 */
class ConfirmOrder
{
    /**
     * @param  array<int, array{order_line_id: int, quantity?: ?float, delivery_date?: ?string,
     *     supplier_code?: ?string, ean?: ?string, description?: ?string,
     *     original_quantity?: ?float, original_unit?: ?string, match_method?: ?string}>  $rows
     */
    public function handle(Order $order, array $rows, User $user, string $source = 'manual', ?int $importBatchId = null, ?string $notes = null, ?string $receivedOn = null): Confirmation
    {
        $rows = array_values(array_filter($rows, fn ($r) => ! empty($r['order_line_id'])));

        if ($rows === []) {
            throw ValidationException::withMessages(['confirmation' => 'Nu există nicio linie de confirmat.']);
        }

        /** @var \Illuminate\Support\Collection<int, OrderLine> $lines */
        $lines = $order->lines()->get()->keyBy('id');

        foreach ($rows as $row) {
            if (! $lines->has((int) $row['order_line_id'])) {
                throw ValidationException::withMessages(['confirmation' => 'Una dintre linii nu aparține acestei comenzi.']);
            }
        }

        return DB::transaction(function () use ($order, $rows, $user, $source, $importBatchId, $notes, $receivedOn, $lines) {
            $confirmation = Confirmation::create([
                'order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'received_on' => $receivedOn ?: today()->toDateString(),
                'source' => $source,
                'import_batch_id' => $importBatchId,
                'notes' => $notes,
                'created_by' => $user->id,
            ]);

            foreach ($rows as $row) {
                $confirmation->lines()->create([
                    'order_line_id' => (int) $row['order_line_id'],
                    'supplier_code' => $row['supplier_code'] ?? null,
                    'ean' => $row['ean'] ?? null,
                    'description' => isset($row['description']) ? mb_substr((string) $row['description'], 0, 250) : null,
                    'quantity' => $row['quantity'] ?? null,
                    'original_quantity' => $row['original_quantity'] ?? null,
                    'original_unit' => $row['original_unit'] ?? null,
                    'delivery_date' => $row['delivery_date'] ?? null,
                    'match_method' => $row['match_method'] ?? $source,
                ]);
            }

            // mai multe rânduri pentru aceeași linie → se adună cantitățile, termenul = cel mai târziu
            foreach (collect($rows)->groupBy('order_line_id') as $lineId => $group) {
                /** @var OrderLine $line */
                $line = $lines->get((int) $lineId);

                $quantities = $group->pluck('quantity')->filter(fn ($q) => $q !== null && $q !== '');
                $confirmed = $quantities->isEmpty() ? (float) $line->quantity : round($quantities->sum(fn ($q) => (float) $q), 3);
                $date = $group->pluck('delivery_date')->filter()->sort()->last();

                $line->update([
                    'confirmed_quantity' => $confirmed,
                    'confirmation_status' => ConfirmationStatus::fromQuantities((float) $line->quantity, $confirmed),
                    'confirmed_date' => $date ?: $line->confirmed_date,
                ]);
            }

            return $confirmation;
        });
    }
}
