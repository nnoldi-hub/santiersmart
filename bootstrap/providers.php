<?php

return [
    App\Providers\AppServiceProvider::class,

    // SiteSupply – nucleu comun
    App\Shared\Providers\SharedServiceProvider::class,

    // SiteSupply – module
    App\Modules\Tenancy\Providers\TenancyServiceProvider::class,
    App\Modules\Sites\Providers\SitesServiceProvider::class,
    App\Modules\Suppliers\Providers\SuppliersServiceProvider::class,
    App\Modules\Catalog\Providers\CatalogServiceProvider::class,
    App\Modules\Orders\Providers\OrdersServiceProvider::class,
    App\Modules\Deliveries\Providers\DeliveriesServiceProvider::class,
    App\Modules\Invoices\Providers\InvoicesServiceProvider::class,
    App\Modules\Reporting\Providers\ReportingServiceProvider::class,
    App\Modules\Planning\Providers\PlanningServiceProvider::class,
    App\Modules\Inventory\Providers\InventoryServiceProvider::class,
    App\Modules\Inbox\Providers\InboxServiceProvider::class,
    App\Modules\Quotes\Providers\QuotesServiceProvider::class,
    App\Modules\Billing\Providers\BillingServiceProvider::class,
];
