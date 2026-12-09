<?php

namespace App\Shared\Support;

/**
 * Regula bazei de date după v1.0: o migrare nouă doar ADAUGĂ (tabele noi, coloane opționale).
 * Fără redenumiri, ștergeri, schimbări de tip sau coloane obligatorii pe tabele existente –
 * altfel o firmă care rămâne pe o versiune mai veche (sau revine la ea) ar avea probleme.
 */
final class MigrationGuard
{
    /** Migrările până la v1.0 inclusiv (au voie orice – istoric). Cele noi au data în nume după aceasta. */
    public const BASELINE = '2026_12_13_999999';

    private const COLUMN_TYPES = 'bigInteger|binary|boolean|char|date|dateTime|dateTimeTz|decimal|double|enum|float|foreignId|foreignIdFor|foreignUuid|integer|ipAddress|json|jsonb|longText|mediumInteger|mediumText|smallInteger|string|text|time|timestamp|timestampTz|tinyInteger|tinyText|unsignedBigInteger|unsignedInteger|unsignedSmallInteger|unsignedTinyInteger|unsignedDecimal|uuid|ulid|year';

    /** @return array<int, string> fișierele de migrare de după v1.0 */
    public static function newMigrations(): array
    {
        $files = array_merge(
            glob(base_path('database/migrations/*.php')) ?: [],
            glob(base_path('app/Modules/*/Database/Migrations/*.php')) ?: [],
            glob(base_path('app/Shared/Database/Migrations/*.php')) ?: [],
        );

        return array_values(array_filter($files, fn ($f) => substr(basename($f), 0, 17) > self::BASELINE));
    }

    /** @return array<int, string> problemele găsite în codul unei migrări (gol = în regulă) */
    public static function problems(string $code): array
    {
        $up = self::upBody($code);
        $problems = [];

        $forbidden = [
            '/->renameColumn\s*\(/' => 'redenumește o coloană',
            '/->dropColumn\s*\(|->dropColumns\s*\(|->drop(Timestamps|SoftDeletes|RememberToken|Morphs)\s*\(/' => 'șterge o coloană',
            '/->change\s*\(\s*\)/' => 'schimbă tipul unei coloane (->change())',
            '/Schema::(rename|drop|dropIfExists|dropColumns)\s*\(/' => 'redenumește sau șterge un tabel',
            '/->(dropForeign|dropUnique|dropIndex|dropPrimary|renameIndex)\s*\(/' => 'șterge sau redenumește un index / o cheie',
            '/DB::(statement|unprepared)\s*\(\s*[\'"]\s*(ALTER|DROP|RENAME|TRUNCATE)/i' => 'modifică structura direct în SQL',
        ];
        foreach ($forbidden as $pattern => $message) {
            if (preg_match($pattern, $up)) {
                $problems[] = 'În up() '.$message.'.';
            }
        }

        // coloane noi pe tabele EXISTENTE (Schema::table): trebuie să fie opționale sau cu valoare implicită
        if (preg_match_all('/Schema::table\s*\((.*?)\}\s*\)\s*;/s', $up, $blocks)) {
            foreach ($blocks[1] as $block) {
                foreach (preg_split('/;\s*\n/', $block) as $statement) {
                    if (preg_match('/\$table->('.self::COLUMN_TYPES.')\s*\(\s*[\'"]([a-z0-9_]+)[\'"]/i', $statement, $m)
                        && ! preg_match('/->(nullable|default|useCurrent|nullOnDelete)\s*\(/', $statement)) {
                        $problems[] = "Coloana nouă „{$m[2]}” pe un tabel existent trebuie să fie ->nullable() sau să aibă ->default(…).";
                    }
                }
            }
        }

        return $problems;
    }

    private static function upBody(string $code): string
    {
        $start = strpos($code, 'function up(');
        if ($start === false) {
            return '';
        }
        $end = strpos($code, 'function down(', $start);

        return $end === false ? substr($code, $start) : substr($code, $start, $end - $start);
    }
}
