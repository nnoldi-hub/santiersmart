<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Reporting\Models\SitePhase;
use App\Modules\Reporting\Models\WorkPhase;
use App\Modules\Sites\Models\Site;
use App\Shared\Support\Features;
use App\Shared\Support\Format;
use App\Shared\Tenancy\CurrentTenant;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rapoartele aplicației. Fiecare raport întoarce un „document” cu aceeași structură, folosit
 * pe ecran, în Excel, în PDF și în emailul lunar:
 *
 *   ['title', 'subtitle', 'kpis' => [[label, value, hint?]], 'charts' => [[title, items: [[label, value]], money: bool]],
 *    'tables' => [[title, headers, rows, money_columns?]]]
 *
 * Valorile se calculează din prețurile de pe liniile de comandă (fără preț = 0).
 */
class ReportBuilder
{
    public const REPORTS = [
        'achizitii' => 'Achiziții pe perioadă',
        'santier' => 'Situație șantier pe etape',
        'furnizori' => 'Performanță furnizori',
        'consum' => 'Consum pe etape',
    ];

    private int $tenantId;

    /** @var array<int, int> */
    private array $siteIds = [];

    /**
     * @param  array{from?: string, to?: string, site?: int|string|null, phase?: int|string|null, supplier?: int|string|null}  $filters
     * @return array<string, mixed>
     */
    public function build(string $report, array $filters, User $user): array
    {
        $this->tenantId = (int) app(CurrentTenant::class)->id();
        $this->siteIds = Site::query()->visibleTo($user)->pluck('id')->all();

        $from = Carbon::parse($filters['from'] ?? today()->startOfMonth())->startOfDay();
        $to = Carbon::parse($filters['to'] ?? today())->endOfDay();
        $site = ! empty($filters['site']) && in_array((int) $filters['site'], $this->siteIds, true) ? (int) $filters['site'] : null;
        $phase = ! empty($filters['phase']) ? (int) $filters['phase'] : null;
        $supplier = ! empty($filters['supplier']) ? (int) $filters['supplier'] : null;

        $period = $from->format('d.m.Y').' – '.$to->format('d.m.Y');
        $scope = collect([
            $site ? 'Șantier: '.Site::find($site)?->name : 'Toate șantierele',
            $phase ? 'Etapă: '.WorkPhase::find($phase)?->name : null,
            $supplier ? 'Furnizor: '.DB::table('suppliers')->where('id', $supplier)->value('name') : null,
        ])->filter()->implode(' · ');

        return match ($report) {
            'santier' => $this->siteStatus($site, $phase),
            'furnizori' => $this->suppliers($from, $to, $site, $phase) + ['subtitle' => $period.' · '.$scope],
            'consum' => $this->consumption($from, $to, $site, $phase) + ['subtitle' => $period.' · '.$scope],
            default => $this->purchases($from, $to, $site, $phase, $supplier) + ['subtitle' => $period.' · '.$scope],
        };
    }

    // ------------------------------------------------------------------ Achiziții

    private function purchases(Carbon $from, Carbon $to, ?int $site, ?int $phase, ?int $supplier): array
    {
        $phaseExpr = 'COALESCE(order_lines.work_phase_id, orders.work_phase_id)';

        $ordered = $this->orderLines($site, $phase, $supplier)
            ->whereBetween('orders.order_date', [$from->toDateString(), $to->toDateTimeString()])
            ->selectRaw("orders.id as order_id, orders.order_date as day, orders.supplier_id, orders.site_id, $phaseExpr as phase_id, products.category,
                         order_lines.quantity * COALESCE(order_lines.unit_price, 0) as value,
                         CASE WHEN order_lines.unit_price IS NULL OR order_lines.unit_price = 0 THEN 1 ELSE 0 END as no_price")
            ->get();
        $noPrice = (int) $ordered->sum('no_price');

        $delivered = $this->orderLines($site, $phase, $supplier)
            ->join('delivery_lines', 'delivery_lines.order_line_id', '=', 'order_lines.id')
            ->join('delivery_notes', 'delivery_notes.id', '=', 'delivery_lines.delivery_note_id')
            ->whereBetween('delivery_notes.delivery_date', [$from->toDateString(), $to->toDateTimeString()])
            ->selectRaw("delivery_notes.id as note_id, delivery_notes.delivery_date as day, orders.supplier_id, orders.site_id, $phaseExpr as phase_id, products.category,
                         delivery_lines.quantity * COALESCE(order_lines.unit_price, 0) as value")
            ->get();

        $invoiced = DB::table('invoices')
            ->leftJoin('orders', 'orders.id', '=', 'invoices.order_id')
            ->where('invoices.tenant_id', $this->tenantId)
            ->whereBetween('invoices.issue_date', [$from->toDateString(), $to->toDateTimeString()])
            ->when($supplier, fn ($q) => $q->where('invoices.supplier_id', $supplier))
            ->when($site, fn ($q) => $q->where('orders.site_id', $site))
            ->when(! $site, fn ($q) => $q->where(fn ($w) => $w->whereNull('orders.site_id')->orWhereIn('orders.site_id', $this->siteIds)))
            ->selectRaw('invoices.supplier_id, COALESCE(invoices.total_net, invoices.total, 0) as value')
            ->get();
        if ($phase) {
            $invoiced = collect();   // facturile nu au etapă proprie; la filtrare pe etapă nu se afișează
        }

        $names = $this->names();
        $sum = fn (Collection $rows) => round($rows->sum('value'), 2);
        $group = function (Collection $rows, string $key, array $labels, string $empty) {
            return $rows->groupBy(fn ($r) => $r->{$key} ?? 0)
                ->map(fn ($g, $k) => [$labels[$k] ?? $empty, round($g->sum('value'), 2)])
                ->sortByDesc(fn ($i) => $i[1])->values()->all();
        };

        $bySupplier = collect($names['suppliers'])->keys()
            ->merge($ordered->pluck('supplier_id'))->merge($delivered->pluck('supplier_id'))->merge($invoiced->pluck('supplier_id'))
            ->filter()->unique()
            ->map(fn ($id) => [
                $names['suppliers'][$id] ?? '—',
                round($ordered->where('supplier_id', $id)->sum('value'), 2),
                round($delivered->where('supplier_id', $id)->sum('value'), 2),
                round($invoiced->where('supplier_id', $id)->sum('value'), 2),
            ])
            ->filter(fn ($r) => $r[1] || $r[2] || $r[3])
            ->sortByDesc(fn ($r) => $r[1])->values()->all();

        $byPhase = $ordered->pluck('phase_id')->merge($delivered->pluck('phase_id'))->unique()
            ->map(fn ($id) => [
                $names['phases'][$id] ?? 'Fără etapă',
                round($ordered->where('phase_id', $id)->sum('value'), 2),
                round($delivered->where('phase_id', $id)->sum('value'), 2),
            ])
            ->sortByDesc(fn ($r) => $r[1])->values()->all();

        $bySite = $ordered->pluck('site_id')->merge($delivered->pluck('site_id'))->unique()
            ->map(fn ($id) => [
                $names['sites'][$id] ?? '—',
                round($ordered->where('site_id', $id)->sum('value'), 2),
                round($delivered->where('site_id', $id)->sum('value'), 2),
            ])
            ->sortByDesc(fn ($r) => $r[1])->values()->all();

        $months = collect();
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $key = $m->format('Y-m');
            $months->push([
                $m->locale('ro')->isoFormat('MMM YYYY'),
                round($ordered->filter(fn ($r) => str_starts_with((string) $r->day, $key))->sum('value'), 2),
                round($delivered->filter(fn ($r) => str_starts_with((string) $r->day, $key))->sum('value'), 2),
            ]);
        }

        return [
            'title' => self::REPORTS['achizitii'],
            'kpis' => [
                ['Comandat', Format::money($sum($ordered)), $ordered->pluck('order_id')->unique()->count().' comenzi'],
                ['Livrat (recepționat)', Format::money($sum($delivered)), $delivered->pluck('note_id')->unique()->count().' recepții'],
                ['Facturat', $phase ? '—' : Format::money($sum($invoiced)), $phase ? 'nu se împarte pe etape' : $invoiced->count().' facturi'],
                ['Rest de livrat din perioadă', Format::money(max(0, $sum($ordered) - $sum($delivered)))],
            ],
            'charts' => [
                ['title' => 'Comandat pe etape', 'items' => array_map(fn ($r) => [$r[0], $r[1]], array_slice($byPhase, 0, 10)), 'money' => true],
                ['title' => 'Comandat pe furnizori', 'items' => array_map(fn ($r) => [$r[0], $r[1]], array_slice($bySupplier, 0, 10)), 'money' => true],
            ],
            'tables' => array_values(array_filter([
                ['title' => 'Pe furnizori', 'headers' => ['Furnizor', 'Comandat', 'Livrat', 'Facturat'], 'rows' => $bySupplier, 'money' => [1, 2, 3]],
                ['title' => 'Pe etape / lucrări', 'headers' => ['Etapă', 'Comandat', 'Livrat'], 'rows' => $byPhase, 'money' => [1, 2]],
                ['title' => 'Pe șantiere', 'headers' => ['Șantier', 'Comandat', 'Livrat'], 'rows' => $bySite, 'money' => [1, 2]],
                $months->count() > 1 ? ['title' => 'Pe luni', 'headers' => ['Luna', 'Comandat', 'Livrat'], 'rows' => $months->all(), 'money' => [1, 2]] : null,
                ['title' => 'Pe categorii de materiale', 'headers' => ['Categorie', 'Comandat'], 'rows' => $group($ordered, 'category', [], 'Fără categorie'), 'money' => [1]],
            ])),
            'note' => ($noPrice > 0 ? "Atenție: {$noPrice} din {$ordered->count()} linii de comandă nu au preț și intră cu 0 – valorile reale sunt mai mari. Prețurile se completează automat de pe facturi sau le treci pe comandă. " : '')
                .'Valorile sunt calculate din prețurile de pe comenzi (fără TVA). Ciornele și comenzile anulate nu se numără.',
        ];
    }

    // ------------------------------------------------------------------ Situație șantier pe etape

    private function siteStatus(?int $site, ?int $phase): array
    {
        if (! $site) {
            return ['title' => self::REPORTS['santier'], 'subtitle' => 'Alege un șantier.', 'kpis' => [], 'charts' => [], 'tables' => [], 'needs_site' => true];
        }

        $siteModel = Site::find($site);
        $names = $this->names();
        $today = today()->toDateString();

        $delivered = DB::table('delivery_lines')->where('tenant_id', $this->tenantId)
            ->groupBy('order_line_id')->selectRaw('order_line_id, SUM(quantity) as qty');

        $lines = $this->orderLines($site, $phase, null)
            ->leftJoinSub($delivered, 'd', 'd.order_line_id', '=', 'order_lines.id')
            ->selectRaw('COALESCE(order_lines.work_phase_id, orders.work_phase_id) as phase_id, order_lines.product_id, products.name, order_lines.unit,
                         order_lines.quantity as ordered, COALESCE(d.qty, 0) as delivered, COALESCE(order_lines.unit_price, 0) as price,
                         order_lines.needed_by, order_lines.confirmed_date')
            ->get();

        $requirements = DB::table('site_requirements')
            ->join('products', 'products.id', '=', 'site_requirements.product_id')
            ->where('site_requirements.tenant_id', $this->tenantId)->where('site_requirements.site_id', $site)
            ->when($phase, fn ($q) => $q->where('site_requirements.work_phase_id', $phase))
            ->selectRaw('site_requirements.work_phase_id as phase_id, site_requirements.product_id, products.name, site_requirements.unit,
                         site_requirements.quantity as required, COALESCE(products.reference_price, 0) as price, site_requirements.needed_by')
            ->get();

        $planned = SitePhase::query()->where('site_id', $site)->get()->keyBy('work_phase_id');

        $phaseIds = $lines->pluck('phase_id')->merge($requirements->pluck('phase_id'))->merge($planned->keys())->unique()
            ->when($phase, fn ($c) => $c->filter(fn ($id) => (int) $id === $phase));

        $phaseRows = $phaseIds->map(function ($id) use ($lines, $requirements, $planned, $names, $today) {
            $l = $lines->where('phase_id', $id);
            $r = $requirements->where('phase_id', $id);
            $p = $planned->get($id);
            $orderedValue = $l->sum(fn ($x) => $x->ordered * $x->price);
            $deliveredValue = $l->sum(fn ($x) => min($x->delivered, $x->ordered) * $x->price);
            $requiredValue = $r->sum(fn ($x) => $x->required * $x->price);
            $late = $l->filter(fn ($x) => $x->delivered < $x->ordered && ($x->confirmed_date ?? $x->needed_by) && substr((string) ($x->confirmed_date ?? $x->needed_by), 0, 10) < $today)->count();
            $base = $requiredValue ?: $orderedValue;

            return [
                $names['phases'][$id] ?? 'Fără etapă',
                $p?->starts_on ? $p->starts_on->format('d.m.Y').' – '.($p->ends_on?->format('d.m.Y') ?? '…') : '—',
                $p?->budget !== null ? (float) $p->budget : null,
                round($requiredValue, 2),
                round($orderedValue, 2),
                round($deliveredValue, 2),
                $base > 0 ? Format::percent(min(100, $deliveredValue / $base * 100)) : '—',
                $late,
            ];
        })->sortBy(fn ($r) => $r[0] === 'Fără etapă' ? 'zzz' : $r[0])->values()->all();

        $materials = $lines->groupBy(fn ($x) => $x->phase_id.'|'.$x->product_id.'|'.$x->unit)
            ->map(function ($g) use ($names, $requirements) {
                $first = $g->first();
                $required = $requirements->where('phase_id', $first->phase_id)->where('product_id', $first->product_id)->where('unit', $first->unit)->sum('required');
                $ordered = $g->sum('ordered');
                $delivered = $g->sum('delivered');

                return [$names['phases'][$first->phase_id] ?? 'Fără etapă', $first->name, $first->unit, $required ?: null, round($ordered, 3), round($delivered, 3), round(max(0, $ordered - $delivered), 3)];
            })
            ->sortBy(fn ($r) => $r[0].'|'.$r[1])->values()->all();

        $totalRequired = array_sum(array_column($phaseRows, 3));
        $totalOrdered = array_sum(array_column($phaseRows, 4));
        $totalDelivered = array_sum(array_column($phaseRows, 5));

        return [
            'title' => self::REPORTS['santier'].': '.$siteModel?->name,
            'subtitle' => 'La data de '.today()->format('d.m.Y').($phase ? ' · Etapă: '.($names['phases'][$phase] ?? '') : ''),
            'kpis' => [
                ['Necesar (valoare)', Format::money($totalRequired)],
                ['Comandat', Format::money($totalOrdered)],
                ['Livrat', Format::money($totalDelivered)],
                ['Linii întârziate', (string) array_sum(array_column($phaseRows, 7))],
            ],
            'charts' => [
                ['title' => 'Livrat pe etape', 'items' => array_map(fn ($r) => [$r[0], $r[5]], $phaseRows), 'money' => true],
            ],
            'tables' => [
                ['title' => 'Pe etape', 'headers' => ['Etapă', 'Perioadă planificată', 'Buget', 'Necesar', 'Comandat', 'Livrat', 'Acoperire', 'Întârzieri'],
                    'rows' => $phaseRows, 'money' => [2, 3, 4, 5]],
                ['title' => 'Materiale pe etape', 'headers' => ['Etapă', 'Material', 'UM', 'Necesar', 'Comandat', 'Livrat', 'Rest de livrat'],
                    'rows' => $materials, 'qty' => [3, 4, 5, 6]],
            ],
            'site_id' => $site,
            'note' => 'Acoperire = livrat ÷ necesar (sau ÷ comandat dacă etapa nu are necesar), în valoare. Necesarul e evaluat la prețul de referință al materialelor.',
        ];
    }

    // ------------------------------------------------------------------ Furnizori

    private function suppliers(Carbon $from, Carbon $to, ?int $site, ?int $phase): array
    {
        $names = $this->names();

        $deliveries = $this->orderLines($site, $phase, null)
            ->join('delivery_lines', 'delivery_lines.order_line_id', '=', 'order_lines.id')
            ->join('delivery_notes', 'delivery_notes.id', '=', 'delivery_lines.delivery_note_id')
            ->whereBetween('delivery_notes.delivery_date', [$from->toDateString(), $to->toDateTimeString()])
            ->selectRaw('orders.supplier_id, order_lines.id as line_id, delivery_notes.delivery_date, COALESCE(order_lines.confirmed_date, order_lines.needed_by) as due,
                         delivery_lines.quantity * COALESCE(order_lines.unit_price, 0) as value')
            ->get();

        $orderedLines = $this->orderLines($site, $phase, null)
            ->whereBetween('orders.order_date', [$from->toDateString(), $to->toDateTimeString()])
            ->selectRaw('orders.supplier_id, order_lines.id, order_lines.confirmation_status')
            ->get();

        $rows = $deliveries->pluck('supplier_id')->merge($orderedLines->pluck('supplier_id'))->unique()->map(function ($id) use ($deliveries, $orderedLines, $names) {
            $d = $deliveries->where('supplier_id', $id);
            $withDue = $d->filter(fn ($x) => $x->due);
            $late = $withDue->filter(fn ($x) => substr((string) $x->delivery_date, 0, 10) > substr((string) $x->due, 0, 10));
            $delays = $late->map(fn ($x) => (int) Carbon::parse(substr((string) $x->due, 0, 10))->diffInDays(Carbon::parse(substr((string) $x->delivery_date, 0, 10))));
            $o = $orderedLines->where('supplier_id', $id);
            $confirmed = $o->filter(fn ($x) => $x->confirmation_status && $x->confirmation_status !== 'neconfirmat')->count();
            $partial = $d->groupBy('line_id')->filter(fn ($g) => $g->count() > 1)->count();

            return [
                $names['suppliers'][$id] ?? '—',
                $o->count(),
                $o->count() ? Format::percent($confirmed / $o->count() * 100) : '—',
                $d->count(),
                $withDue->count() ? Format::percent(($withDue->count() - $late->count()) / $withDue->count() * 100) : '—',
                $delays->count() ? number_format($delays->avg(), 1, ',', '.').' zile' : '—',
                $partial,
                round($d->sum('value'), 2),
                $withDue->count() ? ($withDue->count() - $late->count()) / $withDue->count() * 100 : null,
            ];
        })->sortByDesc(fn ($r) => $r[3])->values();

        $allDue = $deliveries->filter(fn ($x) => $x->due);
        $allLate = $allDue->filter(fn ($x) => substr((string) $x->delivery_date, 0, 10) > substr((string) $x->due, 0, 10));

        return [
            'title' => self::REPORTS['furnizori'],
            'kpis' => [
                ['Livrări la termen', $allDue->count() ? Format::percent(($allDue->count() - $allLate->count()) / $allDue->count() * 100) : '—', $allDue->count().' linii cu termen'],
                ['Linii livrate cu întârziere', (string) $allLate->count()],
                ['Furnizori activi', (string) $rows->count()],
                ['Valoare livrată', Format::money($deliveries->sum('value'))],
            ],
            'charts' => [
                ['title' => 'Livrări la termen (%)', 'items' => $rows->filter(fn ($r) => $r[8] !== null)->map(fn ($r) => [$r[0], round($r[8])])->values()->all(), 'percent' => true],
            ],
            'tables' => [
                ['title' => 'Pe furnizori', 'headers' => ['Furnizor', 'Linii comandate', 'Confirmate', 'Linii livrate', 'La termen', 'Întârziere medie', 'Livrări în tranșe', 'Valoare livrată'],
                    'rows' => $rows->map(fn ($r) => array_slice($r, 0, 8))->all(), 'money' => [7]],
            ],
            'note' => 'La termen = recepția a avut loc până la termenul confirmat de furnizor (sau, fără confirmare, până la data necesară). Liniile fără termen nu intră în procent.',
        ];
    }

    // ------------------------------------------------------------------ Consum

    private function consumption(Carbon $from, Carbon $to, ?int $site, ?int $phase): array
    {
        if (! Schema::hasTable('stock_movements') || ! Features::enabled('stoc')) {
            return ['title' => self::REPORTS['consum'], 'kpis' => [], 'charts' => [], 'tables' => [],
                'note' => 'Raportul de consum folosește modulul „Stoc și consum”. Pornește-l din Setări firmă → Module opționale.'];
        }

        $names = $this->names();
        $rows = DB::table('stock_movements')
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->where('stock_movements.tenant_id', $this->tenantId)
            ->where('stock_movements.type', 'consum')
            ->whereIn('stock_movements.site_id', $site ? [$site] : $this->siteIds)
            ->when($phase, fn ($q) => $q->where('stock_movements.work_phase_id', $phase))
            ->whereBetween('stock_movements.moved_on', [$from->toDateString(), $to->toDateTimeString()])
            ->selectRaw("stock_movements.site_id, COALESCE(stock_movements.work_phase_id, 0) as phase_id, stock_movements.work_category, products.name, stock_movements.unit,
                         -stock_movements.quantity as qty, -stock_movements.quantity * COALESCE(products.reference_price, 0) as value, stock_movements.document")
            ->get();

        $phaseName = fn ($r) => $names['phases'][$r->phase_id] ?? ($r->work_category ?: 'Fără etapă');

        $byPhase = $rows->groupBy($phaseName)->map(fn ($g, $k) => [$k, $g->pluck('document')->unique()->count(), round($g->sum('value'), 2)])
            ->sortByDesc(fn ($r) => $r[2])->values()->all();
        $materials = $rows->groupBy(fn ($r) => $phaseName($r).'|'.$r->name.'|'.$r->unit)
            ->map(fn ($g) => [$phaseName($g->first()), $g->first()->name, $g->first()->unit, round($g->sum('qty'), 3), round($g->sum('value'), 2)])
            ->sortBy(fn ($r) => $r[0].'|'.$r[1])->values()->all();

        return [
            'title' => self::REPORTS['consum'],
            'kpis' => [
                ['Bonuri de consum', (string) $rows->pluck('document')->unique()->count()],
                ['Materiale consumate', (string) count($materials)],
                ['Valoare consumată', Format::money($rows->sum('value')), 'la prețul de referință'],
            ],
            'charts' => [
                ['title' => 'Consum pe etape (valoare)', 'items' => array_map(fn ($r) => [$r[0], $r[2]], $byPhase), 'money' => true],
            ],
            'tables' => [
                ['title' => 'Pe etape', 'headers' => ['Etapă', 'Bonuri', 'Valoare'], 'rows' => $byPhase, 'money' => [2]],
                ['title' => 'Materiale consumate', 'headers' => ['Etapă', 'Material', 'UM', 'Cantitate', 'Valoare'], 'rows' => $materials, 'qty' => [3], 'money' => [4]],
            ],
            'note' => 'Valoarea consumului e calculată la prețul de referință al materialelor.',
        ];
    }

    // ------------------------------------------------------------------ utilitare

    /** Liniile din comenzile trimise / în livrare / livrate, cu filtrele comune. */
    private function orderLines(?int $site, ?int $phase, ?int $supplier): Builder
    {
        return DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->join('products', 'products.id', '=', 'order_lines.product_id')
            ->where('orders.tenant_id', $this->tenantId)
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', [OrderStatus::Sent->value, OrderStatus::Partial->value, OrderStatus::Completed->value])
            ->whereIn('orders.site_id', $site ? [$site] : $this->siteIds)
            ->when($supplier, fn ($q) => $q->where('orders.supplier_id', $supplier))
            ->when($phase, fn ($q) => $q->whereRaw('COALESCE(order_lines.work_phase_id, orders.work_phase_id) = ?', [$phase]));
    }

    /** @return array{suppliers: array<int, string>, sites: array<int, string>, phases: array<int, string>} */
    private function names(): array
    {
        return [
            'suppliers' => DB::table('suppliers')->where('tenant_id', $this->tenantId)->pluck('name', 'id')->all(),
            'sites' => DB::table('sites')->where('tenant_id', $this->tenantId)->pluck('name', 'id')->all(),
            'phases' => WorkPhase::forTenant(false)->pluck('name', 'id')->all(),
        ];
    }
}
