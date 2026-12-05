<?php

namespace App\Modules\Orders\Enums;

enum ConfirmationStatus: string
{
    case Pending = 'neconfirmat';
    case Confirmed = 'confirmat';
    case Partial = 'partial';
    case Rejected = 'respins';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Neconfirmat',
            self::Confirmed => 'Confirmat',
            self::Partial => 'Confirmat parțial',
            self::Rejected => 'Indisponibil',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Confirmed => 'green',
            self::Partial => 'amber',
            self::Rejected => 'red',
        };
    }

    public static function fromQuantities(float $ordered, float $confirmed): self
    {
        return match (true) {
            $confirmed <= 0 => self::Rejected,
            $confirmed + 0.0005 >= $ordered => self::Confirmed,
            default => self::Partial,
        };
    }
}
