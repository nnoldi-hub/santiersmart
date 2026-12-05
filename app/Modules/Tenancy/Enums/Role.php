<?php

namespace App\Modules\Tenancy\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Procurement = 'aprovizionare';
    case SiteManager = 'sef_santier';
    case Accounting = 'contabilitate';
    case Viewer = 'vizualizare';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator firmă',
            self::Procurement => 'Aprovizionare',
            self::SiteManager => 'Șef de șantier',
            self::Accounting => 'Contabilitate',
            self::Viewer => 'Vizualizare',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Acces complet, gestionează utilizatorii și setările firmei.',
            self::Procurement => 'Comenzi, recepții, facturi și situații pe șantierele unde e responsabil de aprovizionare.',
            self::SiteManager => 'Recepții și situații doar pe șantierele alocate.',
            self::Accounting => 'Facturi, reconciliere și rapoarte.',
            self::Viewer => 'Doar vizualizare rapoarte.',
        };
    }

    /** Culoarea badge-ului (vezi componenta x-status-badge). */
    public function color(): string
    {
        return match ($this) {
            self::Admin => 'brand',
            self::Procurement => 'blue',
            self::SiteManager => 'amber',
            self::Accounting => 'green',
            self::Viewer => 'gray',
        };
    }

    /**
     * @return array<int, Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Procurement => [
                Permission::ManageSites, Permission::ManageOrders,
                Permission::ManageSuppliers, Permission::ReceiveDeliveries, Permission::ManageInvoices, Permission::ViewReports,
            ],
            self::SiteManager => [
                Permission::ReceiveDeliveries,
            ],
            self::Accounting => [
                Permission::ViewAllSites, Permission::ManageInvoices, Permission::ViewReports,
            ],
            self::Viewer => [
                Permission::ViewAllSites, Permission::ViewReports,
            ],
        };
    }

    public function allows(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
