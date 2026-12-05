<?php

namespace App\Shared\Support;

use App\Models\User;

/** Scurtăturile esențiale (butonul „+” de pe telefon și dashboard), după drepturile utilizatorului. */
class QuickActions
{
    /** @return array<int, array{label: string, hint: string, icon: string, url: string, navigate: bool, color: string}> */
    public static function for(User $user): array
    {
        $items = [
            $user->can('receive-deliveries') ? ['label' => 'Recepție din poză', 'hint' => 'Fotografiezi avizul', 'icon' => 'camera', 'url' => route('deliveries.capture'), 'navigate' => false, 'color' => 'brand'] : null,
            $user->can('manage-orders') ? ['label' => 'Import comandă Excel', 'hint' => 'Lista de la furnizor', 'icon' => 'download', 'url' => route('orders.import'), 'navigate' => true, 'color' => 'green'] : null,
            $user->can('manage-orders') ? ['label' => 'Comandă nouă', 'hint' => 'Scrisă de mână', 'icon' => 'plus', 'url' => route('orders.create'), 'navigate' => true, 'color' => 'blue'] : null,
            $user->can('receive-deliveries') ? ['label' => 'Recepție manuală', 'hint' => 'Fără poză', 'icon' => 'truck', 'url' => route('deliveries.create'), 'navigate' => true, 'color' => 'amber'] : null,
            $user->can('manage-invoices') ? ['label' => 'Factură XML', 'hint' => 'e-Factura', 'icon' => 'document', 'url' => route('invoices.index', ['incarca' => 1]), 'navigate' => true, 'color' => 'violet'] : null,
            $user->can('manage-orders') ? ['label' => 'Inbox', 'hint' => 'Documente pe email', 'icon' => 'inbox', 'url' => route('inbox.index'), 'navigate' => true, 'color' => 'gray'] : null,
            Features::enabled('stoc') && $user->can('manage-orders') ? ['label' => 'Stoc și consum', 'hint' => 'Bon de consum', 'icon' => 'cube', 'url' => route('stock.index'), 'navigate' => true, 'color' => 'gray'] : null,
            ['label' => 'Planificare', 'hint' => 'Ce vine, ce de comandat', 'icon' => 'calendar', 'url' => route('planning.index'), 'navigate' => true, 'color' => 'gray'],
        ];

        return array_values(array_filter($items));
    }

    public const COLORS = [
        'brand' => 'bg-brand-600 text-white',
        'green' => 'bg-green-100 text-green-700',
        'blue' => 'bg-blue-100 text-blue-700',
        'amber' => 'bg-amber-100 text-amber-700',
        'violet' => 'bg-violet-100 text-violet-700',
        'gray' => 'bg-gray-100 text-gray-700',
    ];
}
