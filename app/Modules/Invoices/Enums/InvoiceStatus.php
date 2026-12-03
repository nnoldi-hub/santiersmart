<?php

namespace App\Modules\Invoices\Enums;

enum InvoiceStatus: string
{
    case New = 'nou';
    case Reconciled = 'reconciliat';
    case Differences = 'diferente';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouă',
            self::Reconciled => 'Corespunde',
            self::Differences => 'Cu diferențe',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'blue',
            self::Reconciled => 'green',
            self::Differences => 'red',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
