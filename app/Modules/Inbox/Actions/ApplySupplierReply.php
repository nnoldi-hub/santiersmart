<?php

namespace App\Modules\Inbox\Actions;

use App\Models\User;
use App\Modules\Inbox\Models\SupplierReply;
use App\Modules\Orders\Actions\ConfirmOrder;
use App\Modules\Quotes\Actions\SubmitQuoteResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Aplică propunerea verificată de om:
 *  - la comandă: confirmare (cantitate, termen) prin ConfirmOrder + prețurile pe linii
 *  - la ofertă: răspunsul furnizorului prin SubmitQuoteResponse (ca și cum l-ar fi completat el)
 */
class ApplySupplierReply
{
    /**
     * @param  array<int|string, array{available?: mixed, quantity?: mixed, unit_price?: mixed, delivery_date?: mixed, note?: mixed}>  $rows  [line id => …]
     */
    public function handle(SupplierReply $reply, array $rows, ?string $transport, User $user): void
    {
        if (! in_array($reply->status, ['propus', 'eroare'], true)) {
            throw ValidationException::withMessages(['rows' => 'Răspunsul a fost deja tratat.']);
        }
        $num = fn ($v) => ($v === null || $v === '') ? null : (is_numeric($v = str_replace(',', '.', (string) $v)) ? (float) $v : null);

        if ($reply->kind === 'oferta') {
            $invitation = $reply->invitation()->with('request')->firstOrFail();
            $base = Carbon::parse($reply->created_at)->startOfDay();
            $data = [];
            foreach ($rows as $lineId => $r) {
                $date = ($r['delivery_date'] ?? '') ?: null;
                $data[$lineId] = [
                    'available' => ! empty($r['available']) ? '1' : null,
                    'unit_price' => $num($r['unit_price'] ?? null) !== null ? (string) $num($r['unit_price']) : null,
                    'delivery_days' => $date ? max(0, (int) $base->diffInDays(Carbon::parse($date), false)) : null,
                    'notes' => ($r['note'] ?? null) ?: null,
                ];
            }
            app(SubmitQuoteResponse::class)->handle($invitation, $data, [
                'transport_cost' => $num($transport) !== null ? (string) $num($transport) : null,
                'notes' => $invitation->notes,
            ]);
        } else {
            $order = $reply->order()->firstOrFail();
            $lines = $order->lines()->get()->keyBy('id');
            $confirm = [];
            foreach ($rows as $lineId => $r) {
                $line = $lines->get((int) $lineId);
                if (! $line) {
                    continue;
                }
                $available = ! empty($r['available']);
                $qty = $available ? $num($r['quantity'] ?? null) : 0.0;
                $date = ($r['delivery_date'] ?? '') ?: null;
                if ($qty === null && $date === null && $available) {
                    continue;   // nimic spus despre linie
                }
                $confirm[] = ['order_line_id' => $line->id, 'quantity' => $qty ?? (float) $line->quantity, 'delivery_date' => $date,
                    'description' => ($r['note'] ?? null) ?: null, 'match_method' => 'ai'];

                $price = $num($r['unit_price'] ?? null);
                if ($available && $price !== null && $price > 0 && (float) $line->unit_price !== round($price, 4)) {
                    $line->forceFill(['unit_price' => round($price, 4)])->save();
                }
            }
            if ($confirm === []) {
                throw ValidationException::withMessages(['rows' => 'Completează măcar o linie (cantitate sau termen).']);
            }
            app(ConfirmOrder::class)->handle($order, $confirm, $user, 'manual',
                notes: 'Din răspunsul furnizorului'.($num($transport) ? ' · transport '.number_format($num($transport), 2, ',', '.').' lei' : ''));
        }

        $reply->update(['status' => 'aplicat', 'applied_by' => $user->id, 'applied_at' => now()]);
    }
}
