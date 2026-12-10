<?php

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Orders\Models\Confirmation;
use App\Modules\Orders\Models\Order;
use Illuminate\Validation\ValidationException;

/**
 * Fișa Excel de confirmare (SupplierSheet) completată de furnizor: fiecare rând are ID-ul liniei,
 * deci se preia exact – cantitate confirmată, termen, iar prețul scris de furnizor trece pe comandă.
 */
class ImportOrderSheet
{
    public function __construct(private readonly ConfirmOrder $confirm) {}

    /**
     * @param  array{type: string, id: int, ref: string, rows: array<int, array<string, mixed>>}  $sheet  din SupplierSheet::read()
     * @return array{confirmation: Confirmation, lines: int, prices: int}
     */
    public function handle(Order $order, array $sheet, User $user): array
    {
        if ($sheet['type'] !== 'order' || $sheet['id'] !== $order->id) {
            throw ValidationException::withMessages(['file' => 'Fișa e pentru comanda '.$sheet['ref'].', nu pentru '.$order->number.'.']);
        }

        $lines = $order->lines()->get()->keyBy('id');
        $rows = [];
        $prices = 0;

        foreach ($sheet['rows'] as $lineId => $row) {
            $line = $lines->get($lineId);
            if (! $line || ($row['quantity'] === null && $row['delivery_date'] === null)) {
                continue;
            }
            // rând necompletat de furnizor (cantitatea precompletată, fără termen și fără preț nou) – nu confirmă nimic
            $samePrice = $row['unit_price'] === null || ($line->unit_price !== null && round((float) $line->unit_price, 4) === round((float) $row['unit_price'], 4));
            if ($row['delivery_date'] === null && $samePrice && ($row['quantity'] === null || abs((float) $row['quantity'] - (float) $line->quantity) < 0.0005)) {
                continue;
            }
            $rows[] = [
                'order_line_id' => $line->id,
                'quantity' => $row['quantity'],
                'delivery_date' => $row['delivery_date'],
                'description' => $row['notes'],
                'match_method' => 'fisa',
            ];

            if ($row['unit_price'] !== null && $row['unit_price'] > 0 && (float) $line->unit_price !== round((float) $row['unit_price'], 4)) {
                $line->forceFill(['unit_price' => round((float) $row['unit_price'], 4)])->save();
                $prices++;
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'Fișa nu are nicio linie completată (cantitate confirmată sau termen).']);
        }

        $confirmation = $this->confirm->handle($order, $rows, $user, 'import', notes: 'Fișa Excel de confirmare completată de furnizor');

        return ['confirmation' => $confirmation, 'lines' => count($rows), 'prices' => $prices];
    }
}
