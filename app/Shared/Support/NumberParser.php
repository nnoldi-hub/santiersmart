<?php

namespace App\Shared\Support;

/**
 * Transformă valori din Excel / formulare în numere.
 * Acceptă: 100 · 12.5 · 12,5 · 1.234,50 · 1,234.50 · "100 buc"
 */
class NumberParser
{
    public static function parse(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $s = trim((string) $value);

        if ($s === '') {
            return null;
        }

        $s = preg_replace('/[^\d,.\-]/u', '', $s) ?? '';

        if ($s === '' || $s === '-') {
            return null;
        }

        $lastComma = strrpos($s, ',');
        $lastDot = strrpos($s, '.');

        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {          // 1.234,50
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {                              // 1,234.50
                $s = str_replace(',', '', $s);
            }
        } elseif ($lastComma !== false) {
            $s = substr_count($s, ',') > 1 ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        } elseif ($lastDot !== false && substr_count($s, '.') > 1) {
            $s = str_replace('.', '', $s);        // 1.234.567
        }

        return is_numeric($s) ? (float) $s : null;
    }
}
