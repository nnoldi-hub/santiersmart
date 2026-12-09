<?php

namespace App\Shared\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * „Amprenta” datelor de bază, calculată direct în SQL (fără codul aplicației): numărul de rânduri și sumele
 * care contează (comandat, recepționat, facturat, necesar), pe total și pe fiecare șantier.
 * Se calculează înainte și după actualizarea unei copii: o versiune nouă nu are voie s-o schimbe.
 */
class DataFingerprint
{
    private const TABLES = [
        'tenants', 'users', 'sites', 'suppliers', 'products', 'site_requirements', 'orders', 'order_lines',
        'confirmations', 'delivery_notes', 'delivery_lines', 'invoices', 'invoice_lines', 'stock_movements',
    ];

    /** @return array<string, mixed> */
    public function take(): array
    {
        $data = ['rows' => [], 'sums' => [], 'orders_by_status' => [], 'sites' => []];

        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table)) {
                $data['rows'][$table] = DB::table($table)->count();
            }
        }

        $sum = fn (string $table, string $expr) => Schema::hasTable($table) ? round((float) DB::table($table)->sum(DB::raw($expr)), 3) : null;
        $data['sums'] = array_filter([
            'comandat_cantitate' => $sum('order_lines', 'quantity'),
            'comandat_valoare' => $sum('order_lines', 'quantity * COALESCE(unit_price, 0)'),
            'receptionat_cantitate' => $sum('delivery_lines', 'quantity'),
            'facturat_total' => $sum('invoices', 'total'),
            'necesar_cantitate' => $sum('site_requirements', 'quantity'),
        ], fn ($v) => $v !== null);

        if (Schema::hasTable('orders')) {
            $data['orders_by_status'] = DB::table('orders')->selectRaw('status, COUNT(*) as n')->groupBy('status')
                ->orderBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
        }

        if (Schema::hasTable('sites') && Schema::hasTable('order_lines')) {
            $ordered = DB::table('order_lines')->join('orders', 'orders.id', '=', 'order_lines.order_id')
                ->groupBy('orders.site_id')->selectRaw('orders.site_id as site, SUM(order_lines.quantity) as q')->pluck('q', 'site');
            $delivered = Schema::hasTable('delivery_lines')
                ? DB::table('delivery_lines')->join('delivery_notes', 'delivery_notes.id', '=', 'delivery_lines.delivery_note_id')
                    ->groupBy('delivery_notes.site_id')->selectRaw('delivery_notes.site_id as site, SUM(delivery_lines.quantity) as q')->pluck('q', 'site')
                : collect();

            foreach (DB::table('sites')->orderBy('id')->pluck('id') as $siteId) {
                $data['sites'][(string) $siteId] = [
                    'comandat' => round((float) ($ordered[$siteId] ?? 0), 3),
                    'receptionat' => round((float) ($delivered[$siteId] ?? 0), 3),
                ];
            }
        }

        return $data;
    }

    /**
     * Diferențele dintre două amprente (doar ce exista în prima; tabelele noi nu contează).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<int, string>
     */
    public function compare(array $before, array $after): array
    {
        $diff = [];
        foreach (['rows', 'sums', 'orders_by_status', 'sites'] as $group) {
            foreach ($before[$group] ?? [] as $key => $value) {
                $now = $after[$group][$key] ?? null;
                if ($now != $value) {
                    $diff[] = "$group.$key: ".json_encode($value, JSON_UNESCAPED_UNICODE).' → '.json_encode($now, JSON_UNESCAPED_UNICODE);
                }
            }
        }

        return $diff;
    }
}
