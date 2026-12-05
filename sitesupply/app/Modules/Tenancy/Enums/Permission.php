<?php

namespace App\Modules\Tenancy\Enums;

/**
 * Lista completă de permisiuni. Fiecare devine automat un Gate cu același nume.
 * Modulele noi își adaugă aici permisiunile și le alocă rolurilor în Role::permissions().
 */
enum Permission: string
{
    // Administrare firmă
    case ManageUsers = 'manage-users';
    case ManageCompany = 'manage-company';
    case ViewAudit = 'view-audit';

    // Șantiere (Etapa 1)
    case ViewAllSites = 'view-all-sites';
    case ManageSites = 'manage-sites';

    // Aprovizionare (Etapele 1–2)
    case ManageOrders = 'manage-orders';
    case ManageSuppliers = 'manage-suppliers';

    // Recepții (Etapele 2–3)
    case ReceiveDeliveries = 'receive-deliveries';

    // Facturi (Etapa 4)
    case ManageInvoices = 'manage-invoices';

    // Rapoarte
    case ViewReports = 'view-reports';
}
