<?php

namespace App\Shared\Support;

use App\Models\User;

/**
 * Meniul aplicației. Un modul nou își adaugă aici intrarea DOAR condiționat de Features::enabled(…),
 * ca firmele care nu l-au pornit să vadă meniul neschimbat (testul NavigationBaselineTest păzește asta).
 */
final class Navigation
{
    /** @return array<int, array{label: string, icon: string, route: string, active: string, mobile: bool}> */
    public static function main(User $user): array
    {
        return array_values(array_filter([
            ['label' => 'Dashboard', 'icon' => 'home', 'route' => 'dashboard', 'active' => 'dashboard', 'mobile' => true],
            ['label' => 'Planificare', 'icon' => 'calendar', 'route' => 'planning.index', 'active' => 'planning.*', 'mobile' => false],
            ['label' => 'Șantiere', 'icon' => 'building', 'route' => 'sites.index', 'active' => 'sites.*', 'mobile' => true],
            ['label' => 'Comenzi', 'icon' => 'document', 'route' => 'orders.index', 'active' => 'orders.*', 'mobile' => true],
            Features::enabled('oferte') && $user->can('manage-orders') ? ['label' => 'Oferte', 'icon' => 'clipboard', 'route' => 'quotes.index', 'active' => 'quotes.*', 'mobile' => false] : null,
            ['label' => 'Recepții', 'icon' => 'truck', 'route' => 'deliveries.index', 'active' => 'deliveries.*', 'mobile' => true],
            $user->can('manage-orders') ? ['label' => 'Inbox', 'icon' => 'inbox', 'route' => 'inbox.index', 'active' => 'inbox.*', 'mobile' => false] : null,
            $user->can('view-reports') ? ['label' => 'Rapoarte', 'icon' => 'chart', 'route' => 'reports.index', 'active' => 'reports.*', 'mobile' => false] : null,
            $user->can('manage-invoices') ? ['label' => 'Facturi', 'icon' => 'document', 'route' => 'invoices.index', 'active' => 'invoices.*', 'mobile' => false] : null,
            $user->can('manage-suppliers') ? ['label' => 'Furnizori', 'icon' => 'users', 'route' => 'suppliers.index', 'active' => 'suppliers.*', 'mobile' => false] : null,
            $user->can('manage-orders') ? ['label' => 'Materiale', 'icon' => 'cube', 'route' => 'products.index', 'active' => 'products.*', 'mobile' => false] : null,
            Features::enabled('stoc') ? ['label' => 'Stoc și consum', 'icon' => 'inbox', 'route' => 'stock.index', 'active' => 'stock.*', 'mobile' => false] : null,
            Features::enabled('scule') ? ['label' => 'Scule', 'icon' => 'settings', 'route' => 'tools.index', 'active' => 'tools.*', 'mobile' => false] : null,
        ]));
    }

    /** @return array<int, array{label: string, icon: string, route: string, active: string}> */
    public static function secondary(User $user): array
    {
        return array_values(array_filter([
            $user->can('manage-users') ? ['label' => 'Utilizatori', 'icon' => 'user-circle', 'route' => 'users.index', 'active' => 'users.*'] : null,
            $user->can('manage-company') ? ['label' => 'Setări firmă', 'icon' => 'settings', 'route' => 'company.settings', 'active' => 'company.*'] : null,
            $user->can('view-audit') ? ['label' => 'Jurnal', 'icon' => 'clipboard', 'route' => 'audit.index', 'active' => 'audit.*'] : null,
            $user->can('manage-company') && (! config('sitesupply.saas.signup') || \App\Shared\Platform\Platform::isAdmin($user)) ? ['label' => 'Design system', 'icon' => 'swatch', 'route' => 'ui', 'active' => 'ui'] : null,
            \App\Shared\Platform\Platform::isAdmin($user) && ! \App\Shared\Platform\Platform::impersonating()
                ? ['label' => 'Platformă', 'icon' => 'building', 'route' => 'platform.index', 'active' => 'platform.*'] : null,
            \App\Modules\Billing\Support\Billing::managed(app(\App\Shared\Tenancy\CurrentTenant::class)->get()) && $user->can('manage-company')
                ? ['label' => 'Abonament', 'icon' => 'document', 'route' => 'subscription.index', 'active' => 'subscription.*'] : null,
            ['label' => 'Ajutor', 'icon' => 'help', 'route' => 'help', 'active' => 'help'],
            ['label' => 'Profilul meu', 'icon' => 'user-circle', 'route' => 'profile', 'active' => 'profile'],
        ]));
    }
}
