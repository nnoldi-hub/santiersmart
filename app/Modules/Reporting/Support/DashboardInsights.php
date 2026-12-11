<?php

namespace App\Modules\Reporting\Support;

use App\Modules\Orders\Enums\OrderStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Cifrele vizuale de pe dashboard: costuri pe luni, economii negociate. Doar șantierele vizibile utilizatorului. */
final class DashboardInsights
{
    private const MONTHS = ['ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    /**
     * Comandat și recepționat (valoare, lei fără TVA) pe ultimele 6 luni.
     *
     * @param  Collection<int, int>  $siteIds
     * @return array{ordered: list<array{label: string, value: float}>, received: list<array{label: string, value: float}>}
     */
    public static function monthly(int $tenantId, Collection $siteIds, int $months = 6): array
    {
        $start = today()->startOfMonth()->subMonths($months - 1);
        $buckets = [];
        for ($m = $start->copy(); $m->lte(today()); $m->addMonth()) {
            $buckets[$m->format('Y-m')] = 0.0;
        }

        $ordered = $buckets;
        DB::table('order_lines as ol')->join('orders as o', 'o.id', '=', 'ol.order_id')
            ->where('o.tenant_id', $tenantId)->whereIn('o.site_id', $siteIds)->whereNull('o.deleted_at')
            ->whereNotIn('o.status', [OrderStatus::Draft->value, OrderStatus::Cancelled->value])
            ->where('o.order_date', '>=', $start->toDateString())
            ->get(['o.order_date', 'ol.quantity', 'ol.unit_price'])
            ->each(function ($r) use (&$ordered) {
                $key = Carbon::parse($r->order_date)->format('Y-m');
                if (isset($ordered[$key])) {
                    $ordered[$key] += (float) $r->quantity * (float) $r->unit_price;
                }
            });

        $received = $buckets;
        DB::table('delivery_lines as dl')->join('delivery_notes as dn', 'dn.id', '=', 'dl.delivery_note_id')
            ->join('order_lines as ol', 'ol.id', '=', 'dl.order_line_id')
            ->where('dn.tenant_id', $tenantId)->whereIn('dn.site_id', $siteIds)
            ->where('dn.delivery_date', '>=', $start->toDateString())
            ->get(['dn.delivery_date', 'dl.quantity', 'ol.unit_price'])
            ->each(function ($r) use (&$received) {
                $key = Carbon::parse($r->delivery_date)->format('Y-m');
                if (isset($received[$key])) {
                    $received[$key] += (float) $r->quantity * (float) $r->unit_price;
                }
            });

        $label = fn (string $key) => self::MONTHS[(int) substr($key, 5, 2) - 1];
        $series = fn (array $b) => array_map(fn ($k, $v) => ['label' => $label($k), 'value' => round($v, 2)], array_keys($b), $b);

        return ['ordered' => $series($ordered), 'received' => $series($received)];
    }

    /**
     * Economii negociate prin cererile de ofertă acceptate în ultimele N zile:
     * (media prețurilor oferite − prețul ales) × cantitate, pe fiecare linie.
     *
     * @param  Collection<int, int>  $siteIds
     * @return array{value: float, requests: int}
     */
    public static function negotiatedSavings(int $tenantId, Collection $siteIds, int $days = 90): array
    {
        $lines = DB::table('quote_request_lines as l')->join('quote_requests as r', 'r.id', '=', 'l.quote_request_id')
            ->where('r.tenant_id', $tenantId)->whereIn('r.site_id', $siteIds)
            ->whereNotNull('r.accepted_at')->where('r.accepted_at', '>=', now()->subDays($days))
            ->whereNotNull('l.winner_invitation_id')
            ->get(['l.id', 'l.quantity', 'l.winner_invitation_id', 'r.id as request_id']);
        if ($lines->isEmpty()) {
            return ['value' => 0.0, 'requests' => 0];
        }

        $prices = DB::table('quote_responses')->whereIn('quote_request_line_id', $lines->pluck('id'))
            ->where('available', true)->whereNotNull('unit_price')
            ->get(['quote_request_line_id', 'quote_invitation_id', 'unit_price'])->groupBy('quote_request_line_id');

        $value = 0.0;
        foreach ($lines as $line) {
            $offers = $prices->get($line->id, collect());
            $winner = $offers->firstWhere('quote_invitation_id', $line->winner_invitation_id);
            if (! $winner || $offers->count() < 2) {
                continue;
            }
            $value += max(0.0, ($offers->avg('unit_price') - (float) $winner->unit_price) * (float) $line->quantity);
        }

        return ['value' => round($value, 2), 'requests' => $lines->pluck('request_id')->unique()->count()];
    }
}
