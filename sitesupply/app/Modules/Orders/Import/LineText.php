<?php

namespace App\Modules\Orders\Import;

/**
 * Ajutoare pentru textul liniilor din fișierele furnizorilor.
 */
final class LineText
{
    /**
     * Separă codul scris în fața denumirii:
     *   „(6003856) PREZON; lemn / metal …”  → ['6003856', 'PREZON; lemn / metal …']
     *   „[A-123] Ciment”, „6003856 - Prezon”  → idem
     *
     * @return array{0: ?string, 1: string}
     */
    public static function splitCode(string $text): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        if (preg_match('/^[(\[]\s*([A-Za-z0-9.\-\/]{3,30})\s*[)\]]\s*[-–:]?\s*(.+)$/u', $text, $m)) {
            return [$m[1], trim($m[2])];
        }

        if (preg_match('/^(\d{5,14})\s*[-–:]\s*(.+)$/u', $text, $m)) {
            return [$m[1], trim($m[2])];
        }

        return [null, $text];
    }

    /**
     * Un rând cu text dar fără cantitate, UM și preț e titlu de secțiune (ex. „SANITARE”, „CANALIZARE”).
     */
    public static function isSectionTitle(string $name, mixed $quantity, string $unit, mixed $price): bool
    {
        return $name !== '' && $quantity === null && $unit === '' && $price === null && mb_strlen($name) <= 80;
    }

    /** „VENTILATIE BAI” → „Ventilatie bai” */
    public static function categoryName(string $title): string
    {
        $title = trim($title, " \t:-–");

        if (mb_strtoupper($title) !== $title) {
            return $title;
        }

        $lower = mb_strtolower($title);

        return mb_strtoupper(mb_substr($lower, 0, 1)).mb_substr($lower, 1);
    }
}
