<?php

namespace App\Modules\Orders\Enums;

enum OrderStatus: string
{
    case Draft = 'ciorna';
    case Sent = 'trimisa';
    case Partial = 'partial';
    case Completed = 'livrata';
    case Cancelled = 'anulata';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Ciornă',
            self::Sent => 'Trimisă',
            self::Partial => 'Livrată parțial',
            self::Completed => 'Livrată integral',
            self::Cancelled => 'Anulată',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Sent => 'blue',
            self::Partial => 'amber',
            self::Completed => 'green',
            self::Cancelled => 'red',
        };
    }

    /** Comanda așteaptă (încă) marfă. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Sent, self::Partial], true);
    }

    /** Se pot înregistra recepții pe ea. */
    public function acceptsDeliveries(): bool
    {
        return in_array($this, [self::Sent, self::Partial, self::Completed], true);
    }

    /** Liniile se mai pot modifica. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Sent, self::Partial], true);
    }

    /** @return array<int, self> */
    public static function open(): array
    {
        return [self::Sent, self::Partial];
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
