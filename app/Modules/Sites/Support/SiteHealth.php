<?php

namespace App\Modules\Sites\Support;

use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Sites\Actions\SiteMaterialSummary;
use App\Modules\Sites\Models\Site;
use Illuminate\Support\Facades\DB;

/**
 * Scorul șantierului (0–100) din ce se poate verifica în aprovizionare, cu motivele lui:
 *  - materiale întârziate (data necesară trecută, rest de livrat)      −10 fiecare, max −40
 *  - materiale în risc (termen confirmat după data necesară)           −5 fiecare,  max −20
 *  - materiale necomandate la timp („comandă până la” a trecut)        −6 fiecare,  max −24
 *  - comenzi trimise fără confirmare de peste 2 zile                   −4 fiecare,  max −12
 *  - recepții fără factură de peste 30 de zile (doar dacă firma încarcă facturi)  −3, max −12
 * ≥ 85 sănătos · 65–84 atenție · < 65 risc. Fără comenzi și fără necesar: fără scor.
 */
final class SiteHealth
{
    /** @return array{score: ?int, color: string, label: string, reasons: list<string>} */
    public static function for(Site $site): array
    {
        $rows = app(SiteMaterialSummary::class)->forSite($site);
        if ($rows->isEmpty()) {
            return ['score' => null, 'color' => 'gray', 'label' => 'Fără date', 'reasons' => []];
        }

        $overdue = $rows->where('overdue', true)->count();
        $risk = $rows->filter(fn ($r) => $r['risk'] && ! $r['overdue'])->count();
        $lateToOrder = $rows->filter(fn ($r) => $r['to_order'] > 0 && $r['order_by'] && $r['order_by']->lt(today()))->count();

        $unconfirmed = Order::query()->where('site_id', $site->id)->where('status', OrderStatus::Sent->value)
            ->where('sent_at', '<', now()->subDays(2))
            ->whereDoesntHave('lines', fn ($q) => $q->where('confirmation_status', '!=', ConfirmationStatus::Pending->value))
            ->count();

        $uninvoiced = 0;
        if (DB::table('invoices')->where('tenant_id', $site->tenant_id)->exists()) {
            $uninvoiced = DeliveryNote::query()->where('site_id', $site->id)->where('delivery_date', '<', today()->subDays(30))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('delivery_lines as dl')
                    ->join('invoice_lines as il', 'il.order_line_id', '=', 'dl.order_line_id')
                    ->whereColumn('dl.delivery_note_id', 'delivery_notes.id'))
                ->count();
        }

        $penalty = min(40, $overdue * 10) + min(20, $risk * 5) + min(24, $lateToOrder * 6) + min(12, $unconfirmed * 4) + min(12, $uninvoiced * 3);
        $score = max(0, 100 - $penalty);

        $reasons = array_values(array_filter([
            $overdue ? self::count($overdue, 'material întârziat', 'materiale întârziate') : null,
            $risk ? self::count($risk, 'material cu termen după data necesară', 'materiale cu termen după data necesară') : null,
            $lateToOrder ? self::count($lateToOrder, 'material necomandat la timp', 'materiale necomandate la timp') : null,
            $unconfirmed ? self::count($unconfirmed, 'comandă neconfirmată de furnizor', 'comenzi neconfirmate de furnizor') : null,
            $uninvoiced ? self::count($uninvoiced, 'recepție fără factură de peste 30 de zile', 'recepții fără factură de peste 30 de zile') : null,
        ]));

        [$color, $label] = match (true) {
            $score >= 85 => ['green', 'Sănătos'],
            $score >= 65 => ['amber', 'Atenție'],
            default => ['red', 'Risc'],
        };

        return ['score' => $score, 'color' => $color, 'label' => $label, 'reasons' => $reasons];
    }

    private static function count(int $n, string $one, string $many): string
    {
        return $n === 1 ? '1 '.$one : ($n < 20 ? $n.' '.$many : $n.' de '.$many);
    }
}
