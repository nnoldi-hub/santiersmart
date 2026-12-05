<?php

namespace App\Shared\Support;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Transformă date din Excel / texte în format Y-m-d.
 * Acceptă: număr serial Excel · 05.12.2026 · 5.12.2026 · 05/12/2026 · 2026-12-05 · 05.12.26
 */
class DateParser
{
    private const FORMATS = ['d.m.Y', 'j.n.Y', 'd/m/Y', 'j/n/Y', 'Y-m-d', 'd-m-Y', 'd.m.y', 'Y-m-d H:i:s', 'd.m.Y H:i'];

    public static function parse(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }

        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        $text = trim((string) $value);

        foreach (self::FORMATS as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $text);
            } catch (\Throwable) {
                continue;
            }

            if ($date instanceof Carbon && $date->format($format) === $text) {
                return $date->toDateString();
            }
        }

        return null;
    }
}
