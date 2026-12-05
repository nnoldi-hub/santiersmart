<?php

namespace App\Modules\Reporting\Livewire;

use App\Models\User;
use App\Modules\Deliveries\Models\DeliveryNote;
use App\Modules\Orders\Enums\ConfirmationStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Sites\Models\Site;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Dashboard-ul managerului: indicatori de aprovizionare pe șantierele vizibile utilizatorului.
 */
#[Layout('layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function render()
    {
        /** @var User $user */
        $user = Auth::user();
        $tenant = app(CurrentTenant::class)->get();

        $visibleSiteIds = Site::query()->visibleTo($user)->pluck('id');

        // Liniile din comenzile deschise, cu cantitatea livrată
        $openLines = OrderLine::query()
            ->withDelivered()
            ->with(['product:id,name', 'order:id,number,site_id,supplier_id', 'order.site:id,name', 'order.supplier:id,name'])
            ->whereHas('order', fn ($q) => $q->whereIn('site_id', $visibleSiteIds)->whereIn('status', OrderStatus::open()))
            ->get();

        $pending = $openLines->filter(fn (OrderLine $l) => $l->remainingQuantity() > 0);
        $overdue = $pending->filter(fn (OrderLine $l) => $l->isOverdue())
            ->sortByDesc(fn (OrderLine $l) => $l->daysOverdue())
            ->values();

        // Riscuri: termen confirmat după data necesară sau termen confirmat depășit (încă neîntârziate față de necesar)
        $risks = $pending->filter(fn (OrderLine $l) => ! $l->isOverdue() && ($l->hasDateRisk() || $l->isSupplierLate()))
            ->sortBy(fn (OrderLine $l) => $l->needed_by?->timestamp ?? PHP_INT_MAX)
            ->values();

        $unconfirmedOrders = Order::query()->whereIn('site_id', $visibleSiteIds)->whereIn('status', OrderStatus::open())
            ->whereDoesntHave('lines', fn ($q) => $q->where('confirmation_status', '!=', ConfirmationStatus::Pending->value))
            ->count();

        return view('reporting::dashboard', [
            'tenant' => $tenant,
            'stats' => [
                'open_orders' => Order::query()->whereIn('site_id', $visibleSiteIds)->whereIn('status', OrderStatus::open())->count(),
                'completed_orders' => Order::query()->whereIn('site_id', $visibleSiteIds)->where('status', OrderStatus::Completed)->count(),
                'overdue_lines' => $overdue->count(),
                'overdue_5' => $overdue->filter(fn (OrderLine $l) => $l->daysOverdue() >= 5)->count(),
                'pending_lines' => $pending->count(),
                'value_remaining' => $pending->sum(fn (OrderLine $l) => $l->remainingValue()),
                'active_sites' => Site::query()->visibleTo($user)->active()->count(),
            ],
            'overdue' => $overdue->take(8),
            'risks' => $risks->take(8),
            'unconfirmedOrders' => $unconfirmedOrders,
            'recentDeliveries' => DeliveryNote::query()->whereIn('site_id', $visibleSiteIds)
                ->with(['site:id,name', 'supplier:id,name'])->withCount('lines')
                ->latest('delivery_date')->latest('id')->limit(5)->get(),
            'sites' => Site::query()->visibleTo($user)->active()
                ->withCount(['orders as open_orders_count' => fn ($q) => $q->whereIn('status', OrderStatus::open())])
                ->orderByDesc('open_orders_count')->orderBy('name')->limit(6)->get(['id', 'name', 'client', 'status']),
            'isEmpty' => $visibleSiteIds->isEmpty() && ! Site::query()->exists(),
            'noOwnSites' => $visibleSiteIds->isEmpty() && Site::query()->exists(),
            'covering' => \App\Modules\Sites\Models\Delegation::query()->active()->where('delegate_id', $user->id)->with('owner:id,name')->get(),
            'unassignedSites' => $user->isAdmin() && ! app(\App\Shared\Tenancy\CurrentTenant::class)->get()?->setting('procurement.see_all', false)
                ? Site::query()->active()->whereDoesntHave('procurers')->count() : 0,
            'upcoming' => collect(app(\App\Modules\Planning\Actions\PlanningService::class)->agenda($user))
                ->only(['Întârziate', 'Azi', 'Mâine', 'Săptămâna aceasta'])->flatten(1)->take(7),
        ]);
    }
}
