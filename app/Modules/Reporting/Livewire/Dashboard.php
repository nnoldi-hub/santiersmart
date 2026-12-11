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
    /** Ascunde „Primii pași” pentru toată firma (doar administratorul). */
    public function hideOnboarding(): void
    {
        $this->authorize('manage-company');
        app(CurrentTenant::class)->get()?->putSetting('onboarding.hidden', now()->toDateTimeString());
    }

    /**
     * „Primii pași” bifați pe măsură ce se fac. Apare până la prima recepție (firmele care lucrează deja nu-l văd).
     *
     * @return array<int, array{label: string, hint: string, done: bool, url: string, link: string, can: string}>|null
     */
    private function onboarding($tenant): ?array
    {
        if (! $tenant || $tenant->setting('onboarding.hidden') || DeliveryNote::query()->exists()) {
            return null;
        }

        return [
            ['label' => 'Creează un șantier', 'hint' => 'Denumire, adresă și cine se ocupă de aprovizionare.',
                'done' => Site::query()->exists(), 'url' => route('sites.index', ['nou' => 1]), 'link' => 'Șantier nou', 'can' => 'manage-sites'],
            ['label' => 'Adaugă furnizorii cu care lucrezi', 'hint' => 'Cu emailul lor: acolo pleacă comenzile.',
                'done' => \App\Modules\Suppliers\Models\Supplier::query()->exists(), 'url' => route('suppliers.index'), 'link' => 'Furnizori', 'can' => 'manage-suppliers'],
            ['label' => 'Verifică lista de materiale', 'hint' => 'Catalogul de bază sau materialele tale, importate din Excel.',
                'done' => \App\Modules\Catalog\Models\Product::query()->exists(), 'url' => route('products.index'), 'link' => 'Materiale', 'can' => 'manage-orders'],
            ['label' => 'Fă prima comandă și trimite-o furnizorului', 'hint' => 'Din Excelul tău (Import) sau scrisă de mână; pleacă pe email cu PDF și fișă Excel.',
                'done' => Order::query()->where('status', '!=', OrderStatus::Draft->value)->exists(), 'url' => route('orders.import'), 'link' => 'Import comandă Excel', 'can' => 'manage-orders'],
            ['label' => 'Recepționează marfa din poza avizului', 'hint' => 'Fotografiezi avizul; cantitățile se pun singure pe comandă.',
                'done' => false, 'url' => route('deliveries.capture'), 'link' => 'Recepție din poză', 'can' => 'receive-deliveries'],
        ];
    }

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

        // furnizorii cu cele mai multe linii întârziate / cu termen depășit
        $lateSuppliers = $pending->filter(fn (OrderLine $l) => $l->isOverdue() || $l->isSupplierLate())
            ->groupBy(fn (OrderLine $l) => $l->order?->supplier?->name ?? '—')
            ->map(fn ($lines, $name) => ['name' => $name, 'lines' => $lines->count(), 'value' => round($lines->sum(fn (OrderLine $l) => $l->remainingValue()), 2)])
            ->sortByDesc('lines')->take(4)->values();

        $unconfirmedOrders = Order::query()->whereIn('site_id', $visibleSiteIds)->whereIn('status', OrderStatus::open())
            ->whereDoesntHave('lines', fn ($q) => $q->where('confirmation_status', '!=', ConfirmationStatus::Pending->value))
            ->count();

        return view('reporting::dashboard', [
            'tenant' => $tenant,
            'onboarding' => $this->onboarding($tenant),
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
                ->orderByDesc('open_orders_count')->orderBy('name')->limit(8)->get(['id', 'tenant_id', 'name', 'client', 'status'])
                // scorul fiecărui șantier; cele mai problematice primele
                ->each(fn (Site $s) => $s->setAttribute('health', \App\Modules\Sites\Support\SiteHealth::for($s)))
                ->sortBy(fn (Site $s) => $s->health['score'] ?? 1000)->values(),
            'lateSuppliers' => $lateSuppliers,
            'monthly' => $tenant ? \App\Modules\Reporting\Support\DashboardInsights::monthly($tenant->id, $visibleSiteIds) : null,
            'savings' => $tenant ? \App\Modules\Reporting\Support\DashboardInsights::negotiatedSavings($tenant->id, $visibleSiteIds) : null,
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
