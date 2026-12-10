<?php

namespace App\Modules\Quotes\Actions;

use App\Modules\Planning\Notifications\PlanningAlert;
use App\Modules\Quotes\Models\QuoteInvitation;
use App\Modules\Sites\Models\Delegation;
use Illuminate\Support\Facades\DB;

/** Răspunsul furnizorului din pagina publică: preț / termen / disponibilitate pe fiecare linie. */
class SubmitQuoteResponse
{
    /**
     * @param  array<int|string, array{available?: mixed, unit_price?: mixed, delivery_days?: mixed, notes?: mixed}>  $rows  [line id => …]
     * @param  array{transport_cost?: mixed, delivery_days?: mixed, valid_until?: mixed, notes?: mixed}  $header
     */
    public function handle(QuoteInvitation $invitation, array $rows, array $header, bool $decline = false): void
    {
        $invitation->loadMissing('supplier');
        $request = $invitation->request()->with('lines')->firstOrFail();
        $first = $invitation->responded_at === null;

        DB::transaction(function () use ($invitation, $request, $rows, $header, $decline) {
            if ($decline) {
                $invitation->responses()->delete();
                $invitation->update(['status' => 'refuzat', 'responded_at' => now(), 'notes' => ($header['notes'] ?? null) ?: null]);

                return;
            }

            foreach ($request->lines as $line) {
                $row = $rows[$line->id] ?? [];
                $price = $this->number($row['unit_price'] ?? null);
                $available = ! empty($row['available']) && $price !== null;

                $invitation->responses()->updateOrCreate(
                    ['quote_request_line_id' => $line->id],
                    [
                        'available' => $available,
                        'unit_price' => $available ? $price : null,
                        'delivery_days' => $available ? $this->int($row['delivery_days'] ?? null) : null,
                        'notes' => mb_substr(trim((string) ($row['notes'] ?? '')), 0, 190) ?: null,
                    ],
                );
            }

            $invitation->update([
                'status' => 'raspuns',
                'responded_at' => now(),
                'transport_cost' => $this->number($header['transport_cost'] ?? null),
                'delivery_days' => $this->int($header['delivery_days'] ?? null),
                'valid_until' => ($header['valid_until'] ?? null) ?: null,
                'notes' => mb_substr(trim((string) ($header['notes'] ?? '')), 0, 2000) ?: null,
            ]);
        });

        // anunță responsabilii șantierului (și înlocuitorii lor)
        $supplier = $invitation->supplier?->name ?? 'Un furnizor';
        foreach (Delegation::recipientsForSite($request->site_id) as $user) {
            $user->notify(new PlanningAlert([
                'key' => 'oferta|'.$invitation->id.'|'.($first ? 'nou' : now()->timestamp),
                'type' => 'oferta',
                'title' => $decline ? $supplier.' nu ofertează ('.$request->number.')' : ($first ? 'Ofertă nouă: ' : 'Ofertă actualizată: ').$supplier,
                'body' => 'Cererea '.$request->number,
                'url' => route('quotes.show', $request->id),
                'color' => $decline ? 'gray' : 'green',
            ]));
        }
    }

    private function number(mixed $value): ?float
    {
        $value = str_replace(' ', '', trim((string) $value));
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = str_replace('.', '', $value);   // 1.234,50 → 1234,50
        }
        $value = str_replace(',', '.', $value);

        return is_numeric($value) && (float) $value >= 0 ? round((float) $value, 4) : null;
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value >= 0 && (int) $value < 1000 ? (int) $value : null;
    }
}
