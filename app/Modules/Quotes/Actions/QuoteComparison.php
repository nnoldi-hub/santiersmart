<?php

namespace App\Modules\Quotes\Actions;

use App\Modules\Quotes\Models\QuoteRequest;

/**
 * Tabelul comparativ: pe fiecare linie, oferta fiecărui furnizor, cel mai mic preț și cel mai scurt termen;
 * pe fiecare furnizor, totalul liniilor ofertate + transportul.
 */
class QuoteComparison
{
    /** @return array{invitations: \Illuminate\Support\Collection, rows: array<int, array<string, mixed>>, totals: array<int, array<string, mixed>>, cheapest: array<int, int>} */
    public function build(QuoteRequest $request): array
    {
        $request->loadMissing(['lines.product:id,name,code', 'invitations.supplier:id,name,phone', 'invitations.responses']);
        $request->invitations->each->setRelation('request', $request);
        $invitations = $request->invitations->sortBy(fn ($i) => $i->supplier?->name)->values();

        $rows = [];
        $cheapest = [];
        $totals = [];
        foreach ($invitations as $inv) {
            $totals[$inv->id] = ['lines' => 0.0, 'covered' => 0, 'transport' => (float) ($inv->transport_cost ?? 0), 'total' => 0.0];
        }

        foreach ($request->lines as $line) {
            $cells = [];
            foreach ($invitations as $inv) {
                $response = $inv->responses->firstWhere('quote_request_line_id', $line->id);
                if ($response && $response->available && $response->unit_price !== null) {
                    $value = round((float) $response->unit_price * (float) $line->quantity, 2);
                    $days = $response->delivery_days ?? $inv->delivery_days;
                    $cells[$inv->id] = ['price' => (float) $response->unit_price, 'value' => $value, 'days' => $days, 'notes' => $response->notes];
                    $totals[$inv->id]['lines'] += $value;
                    $totals[$inv->id]['covered']++;
                } elseif ($response) {
                    $cells[$inv->id] = ['unavailable' => true, 'notes' => $response->notes];
                }
            }

            $priced = array_filter($cells, fn ($c) => isset($c['price']));
            $best = null;
            if ($priced) {
                $minPrice = min(array_column($priced, 'price'));
                $best = (int) array_key_first(array_filter($priced, fn ($c) => $c['price'] == $minPrice));
                $cheapest[$line->id] = $best;
            }
            $withDays = array_filter($priced, fn ($c) => $c['days'] !== null);
            $fastest = $withDays ? (int) array_key_first(array_filter($withDays, fn ($c) => $c['days'] == min(array_column($withDays, 'days')))) : null;

            $rows[] = ['line' => $line, 'cells' => $cells, 'best' => $best, 'fastest' => $fastest];
        }

        foreach ($totals as $id => $t) {
            $totals[$id]['total'] = round($t['lines'] + $t['transport'], 2);
        }

        return ['invitations' => $invitations, 'rows' => $rows, 'totals' => $totals, 'cheapest' => $cheapest];
    }
}
