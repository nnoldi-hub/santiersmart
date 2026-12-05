<?php

namespace App\Modules\Planning\Actions;

use App\Models\User;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Planning\Models\Reminder;
use App\Modules\Sites\Actions\SiteMaterialSummary;
use App\Modules\Sites\Models\Site;
use App\Shared\Support\Format;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Construiește evenimentele de planificare a aprovizionării:
 *
 *  comanda  – „Comandă până la”: data necesară din necesar minus timpul de livrare (material / implicit)
 *  livrare  – livrări așteptate: termen confirmat › data necesară de pe comandă › data comenzii + timpul de livrare al furnizorului
 *  necesar  – data până la care materialul trebuie să fie pe șantier
 *  memento  – mementouri manuale
 *
 * Fiecare eveniment: type, date, title, subtitle, site_id, site, url, overdue, color, key.
 */
class PlanningService
{
    public const TYPES = [
        'comanda' => 'De comandat',
        'livrare' => 'Livrări așteptate',
        'necesar' => 'Necesar pe șantier',
        'memento' => 'Mementouri',
    ];

    public function __construct(private readonly SiteMaterialSummary $summary) {}

    /**
     * @param  array<int, string>|null  $types
     * @return Collection<int, array<string, mixed>>
     */
    public function events(User $user, CarbonInterface $from, CarbonInterface $to, ?int $siteId = null, ?array $types = null): Collection
    {
        $types ??= array_keys(self::TYPES);
        $from = Carbon::instance($from)->startOfDay();
        $to = Carbon::instance($to)->endOfDay();
        $today = today();

        $sites = Site::query()->visibleTo($user)->active()
            ->when($siteId, fn ($q) => $q->where('id', $siteId))
            ->get(['id', 'name']);

        $events = collect();

        if (in_array('comanda', $types, true) || in_array('necesar', $types, true)) {
            foreach ($sites as $site) {
                foreach ($this->summary->forSite($site) as $row) {
                    if ($row['required'] === null || ! $row['required_by']) {
                        continue;
                    }

                    if (in_array('comanda', $types, true) && $row['to_order'] > 0 && $row['order_by']) {
                        $events->push([
                            'type' => 'comanda',
                            'date' => $row['order_by'],
                            'title' => 'Comandă: '.$row['name'],
                            'subtitle' => Format::qty($row['to_order']).' '.$row['unit']->label().' · '.$site->name.' · necesar '.Format::date($row['required_by']),
                            'site_id' => $site->id,
                            'site' => $site->name,
                            'url' => route('sites.show', ['site' => $site->id, 'filter' => 'de_comandat']),
                            'overdue' => $row['order_by']->lt($today),
                            'color' => $row['order_by']->lt($today) ? 'red' : 'brand',
                            'key' => 'comanda|'.$site->id.'|'.$row['key'].'|'.$row['order_by']->toDateString(),
                        ]);
                    }

                    if (in_array('necesar', $types, true) && ($row['to_order'] > 0 || $row['remaining'] > 0)) {
                        $late = $row['required_by']->lt($today);
                        $events->push([
                            'type' => 'necesar',
                            'date' => $row['required_by'],
                            'title' => 'Necesar: '.$row['name'],
                            'subtitle' => $site->name.' · lipsesc '.Format::qty($row['to_order'] + $row['remaining']).' '.$row['unit']->label(),
                            'site_id' => $site->id,
                            'site' => $site->name,
                            'url' => route('sites.show', $site->id),
                            'overdue' => $late,
                            'color' => $late ? 'red' : 'gray',
                            'key' => 'necesar|'.$site->id.'|'.$row['key'],
                        ]);
                    }
                }
            }
        }

        if (in_array('livrare', $types, true) && $sites->isNotEmpty()) {
            $events = $events->merge($this->deliveryEvents($sites->pluck('id')->all(), $sites->keyBy('id'), $today));
        }

        if (in_array('memento', $types, true)) {
            Reminder::query()->visibleTo($user)->open()
                ->with('site:id,name', 'assignee:id,name')
                ->when($siteId, fn ($q) => $q->where('site_id', $siteId))
                ->where('due_on', '<=', $to->toDateString())
                ->get()
                ->each(function (Reminder $r) use ($events, $today) {
                    $events->push([
                        'type' => 'memento',
                        'date' => $r->due_on,
                        'title' => $r->title,
                        'subtitle' => collect([$r->site?->name, $r->assignee ? 'pentru '.$r->assignee->name : null])->filter()->implode(' · '),
                        'site_id' => $r->site_id,
                        'site' => $r->site?->name,
                        'url' => route('planning.index', ['view' => 'agenda']),
                        'overdue' => $r->due_on->lt($today),
                        'color' => $r->due_on->lt($today) ? 'red' : 'amber',
                        'key' => 'memento|'.$r->id,
                        'reminder_id' => $r->id,
                    ]);
                });
        }

        return $events
            ->filter(fn ($e) => $e['date']->between($from, $to) || ($e['overdue'] && $from->lte($today) && $e['date']->lt($from)))
            ->sortBy(fn ($e) => $e['date']->format('Ymd').array_search($e['type'], array_keys(self::TYPES), true))
            ->values();
    }

    /**
     * Agenda: întârziate, azi, mâine, săptămâna aceasta, următoarele 2 săptămâni.
     *
     * @return array<string, Collection<int, array<string, mixed>>>
     */
    public function agenda(User $user, ?int $siteId = null, ?array $types = null): array
    {
        $today = today();
        $events = $this->events($user, $today->copy()->subDays(120), $today->copy()->addDays(21), $siteId, $types);

        $weekEnd = $today->copy()->endOfWeek();

        return [
            'Întârziate' => $events->filter(fn ($e) => $e['date']->lt($today))->values(),
            'Azi' => $events->filter(fn ($e) => $e['date']->isSameDay($today))->values(),
            'Mâine' => $events->filter(fn ($e) => $e['date']->isSameDay($today->copy()->addDay()))->values(),
            'Săptămâna aceasta' => $events->filter(fn ($e) => $e['date']->gt($today->copy()->addDay()) && $e['date']->lte($weekEnd))->values(),
            'Următoarele 2 săptămâni' => $events->filter(fn ($e) => $e['date']->gt($weekEnd))->values(),
        ];
    }

    /** Data până la care trebuie dată comanda, ca materialul să ajungă la data necesară. */
    public static function orderBy(?CarbonInterface $neededBy, ?int $leadTimeDays): ?Carbon
    {
        if (! $neededBy) {
            return null;
        }

        $lead = $leadTimeDays ?? (int) config('sitesupply.planning.default_lead_time_days', 3);

        return Carbon::instance($neededBy)->copy()->subDays($lead)->startOfDay();
    }

    /**
     * @param  array<int, int>  $siteIds
     * @param  Collection<int, Site>  $sites
     * @return Collection<int, array<string, mixed>>
     */
    private function deliveryEvents(array $siteIds, Collection $sites, CarbonInterface $today): Collection
    {
        $default = (int) config('sitesupply.planning.default_lead_time_days', 3);

        return OrderLine::query()
            ->withDelivered()
            ->with(['order:id,number,site_id,supplier_id,order_date,sent_at', 'order.supplier:id,name,lead_time_days', 'product:id,name'])
            ->whereHas('order', fn ($q) => $q->whereIn('site_id', $siteIds)->whereIn('status', OrderStatus::open()))
            ->get()
            ->filter(fn (OrderLine $l) => $l->remainingQuantity() > 0)
            ->map(function (OrderLine $l) use ($default) {
                $l->setAttribute('plan_date', $l->confirmed_date ?? $l->needed_by
                    ?? Carbon::instance($l->order->sent_at ?? $l->order->order_date)->copy()->startOfDay()
                        ->addDays($l->order->supplier?->lead_time_days ?? $default));

                return $l;
            })
            ->groupBy(fn (OrderLine $l) => $l->order_id.'|'.$l->plan_date->toDateString())
            ->map(function (Collection $group) use ($sites, $today) {
                /** @var OrderLine $first */
                $first = $group->first();
                $date = Carbon::instance($first->plan_date)->startOfDay();
                $late = $date->lt($today);
                $site = $sites->get($first->order->site_id);
                $names = $group->map(fn ($l) => $l->product?->name)->filter()->take(3)->implode(', ');

                return [
                    'type' => 'livrare',
                    'date' => $date,
                    'title' => ($late ? 'Întârziat: ' : 'Livrare: ').($first->order->supplier?->name ?? 'furnizor').' → '.$site?->name,
                    'subtitle' => $first->order->number.' · '.$group->count().' '.($group->count() === 1 ? 'material' : 'materiale').': '.$names.($group->count() > 3 ? '…' : '')
                        .($first->confirmed_date ? ' · confirmat' : ''),
                    'site_id' => $first->order->site_id,
                    'site' => $site?->name,
                    'url' => route('orders.show', $first->order_id),
                    'overdue' => $late,
                    'color' => $late ? 'red' : ($first->confirmed_date ? 'green' : 'blue'),
                    'key' => 'livrare|'.$first->order_id.'|'.$date->toDateString(),
                    'order_id' => $first->order_id,
                ];
            })
            ->values();
    }
}
