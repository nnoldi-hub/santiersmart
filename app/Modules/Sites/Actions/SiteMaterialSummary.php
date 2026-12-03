<?php

namespace App\Modules\Sites\Actions;

use App\Modules\Catalog\Enums\Unit;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Planning\Actions\PlanningService;
use App\Modules\Sites\Models\Site;
use App\Modules\Sites\Models\SiteRequirement;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Situația completă a materialelor pe un șantier, pe fiecare produs (și unitate de măsură):
 *
 *   Necesar → Comandat → Recepționat → De comandat → De recepționat → Așteptat
 *
 *  - necesar        = din lista de necesar a șantierului
 *  - comandat       = din comenzile trimise / în livrare / livrate (fără ciorne și anulate)
 *  - recepționat    = din recepții (avize)
 *  - de comandat    = necesar − comandat (dacă e pozitiv)
 *  - de recepționat = comandat − recepționat (dacă e pozitiv)
 *  - așteptat       = cel mai apropiat termen confirmat de furnizor, altfel data necesară de pe comandă
 */
class SiteMaterialSummary
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function forSite(Site $site, string $search = ''): Collection
    {
        $lines = OrderLine::query()
            ->withDelivered()
            ->with('product:id,name,code,lead_time_days')
            ->whereHas('order', fn ($q) => $q
                ->where('site_id', $site->id)
                ->whereNotIn('status', [OrderStatus::Draft->value, OrderStatus::Cancelled->value]))
            ->when($search !== '', fn ($q) => $q->whereHas('product', fn ($p) => $p->search($search)))
            ->get()
            ->groupBy(fn (OrderLine $l) => $l->product_id.'|'.$l->unit->value);

        $requirements = SiteRequirement::query()
            ->with('product:id,name,code,lead_time_days')
            ->where('site_id', $site->id)
            ->when($search !== '', fn ($q) => $q->whereHas('product', fn ($p) => $p->search($search)))
            ->get()
            ->keyBy(fn (SiteRequirement $r) => $r->product_id.'|'.$r->unit->value);

        $keys = $requirements->keys()->merge($lines->keys())->unique();

        return $keys
            ->map(function (string $key) use ($lines, $requirements) {
                /** @var SiteRequirement|null $requirement */
                $requirement = $requirements->get($key);
                /** @var Collection<int, OrderLine> $group */
                $group = $lines->get($key, collect());

                $first = $group->first();
                $product = $requirement?->product ?? $first?->product;
                $unit = $requirement?->unit ?? $first?->unit ?? Unit::Piece;

                $required = $requirement ? (float) $requirement->quantity : null;
                $ordered = round($group->sum(fn (OrderLine $l) => (float) $l->quantity), 3);
                $delivered = round($group->sum(fn (OrderLine $l) => $l->deliveredQuantity()), 3);
                $toReceive = round($group->sum(fn (OrderLine $l) => $l->remainingQuantity()), 3);
                $pending = $group->filter(fn (OrderLine $l) => $l->remainingQuantity() > 0);

                $expected = $pending
                    ->map(fn (OrderLine $l) => $l->expectedDate())
                    ->filter()
                    ->sortBy(fn (CarbonInterface $d) => $d->timestamp)
                    ->first();

                return [
                    'key' => $key,
                    'product_id' => (int) ($product?->id ?? explode('|', $key)[0]),
                    'name' => $product?->name ?? '—',
                    'code' => $product?->code,
                    'unit' => $unit,
                    'requirement_id' => $requirement?->id,
                    'required' => $required,
                    'required_by' => $requirement?->needed_by,
                    'lead_time_days' => $product?->lead_time_days,
                    'order_by' => PlanningService::orderBy($requirement?->needed_by, $product?->lead_time_days),
                    'ordered' => $ordered,
                    'delivered' => $delivered,
                    'to_order' => $required !== null ? max(0.0, round($required - $ordered, 3)) : 0.0,
                    'over_ordered' => $required !== null ? max(0.0, round($ordered - $required, 3)) : 0.0,
                    'outside_plan' => $required === null,
                    'remaining' => $toReceive,                 // de recepționat
                    'expected' => $expected,
                    'overdue' => $group->contains(fn (OrderLine $l) => $l->isOverdue()),
                    'risk' => $group->contains(fn (OrderLine $l) => $l->hasDateRisk() || $l->isSupplierLate()),
                    'next_needed' => $pending->pluck('needed_by')->filter()->sort()->first(),
                    'next_confirmed' => $pending->pluck('confirmed_date')->filter()->sort()->first(),
                    'value_remaining' => round($group->sum(fn (OrderLine $l) => $l->remainingValue()), 2),
                ];
            })
            ->sortBy([
                fn ($a, $b) => ($b['to_order'] > 0) <=> ($a['to_order'] > 0),      // întâi ce e de comandat
                fn ($a, $b) => ($b['remaining'] > 0) <=> ($a['remaining'] > 0),    // apoi ce e de recepționat
                fn ($a, $b) => strcmp($a['name'], $b['name']),
            ])
            ->values();
    }

    /**
     * Totaluri pentru indicatorii șantierului.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, int|float>
     */
    public static function totals(Collection $rows): array
    {
        return [
            'to_order_items' => $rows->where('to_order', '>', 0)->count(),
            'to_receive_items' => $rows->where('remaining', '>', 0)->count(),
            'complete_items' => $rows->filter(fn ($r) => $r['required'] !== null && $r['to_order'] == 0 && $r['remaining'] == 0)->count(),
            'required_items' => $rows->whereNotNull('required')->count(),
            'overdue_items' => $rows->where('overdue', true)->count(),
            'value_remaining' => $rows->sum('value_remaining'),
        ];
    }
}
