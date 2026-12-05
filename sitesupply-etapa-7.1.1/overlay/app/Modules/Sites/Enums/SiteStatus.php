<?php

namespace App\Modules\Sites\Enums;

enum SiteStatus: string
{
    case Active = 'activ';
    case Paused = 'suspendat';
    case Finished = 'finalizat';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activ',
            self::Paused => 'Suspendat',
            self::Finished => 'Finalizat',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'green',
            self::Paused => 'amber',
            self::Finished => 'gray',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_combine(
            array_map(fn ($c) => $c->value, self::cases()),
            array_map(fn ($c) => $c->label(), self::cases()),
        );
    }
}
