<?php

namespace App\Shared\Support;

use DateTimeInterface;

/**
 * Formatare românească pentru afișare: 1.234,5 · 35.200,00 lei · 05.12.2026
 * În Blade:  @use('App\Shared\Support\Format')  apoi  {{ Format::qty($x) }}
 */
class Format
{
    public static function qty(mixed $value): string
    {
        $formatted = number_format((float) $value, 3, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }

    public static function money(mixed $value, bool $withCurrency = true): string
    {
        return number_format((float) $value, 2, ',', '.').($withCurrency ? ' lei' : '');
    }

    public static function date(?DateTimeInterface $date, string $empty = '—'): string
    {
        return $date ? $date->format('d.m.Y') : $empty;
    }

    public static function percent(float $value): string
    {
        return number_format($value, 0, ',', '.').'%';
    }
}
