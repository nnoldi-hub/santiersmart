<?php

namespace App\Shared\Backup;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Încarcă o copie (.sql.gz) într-o bază de TEST. Refuză orice bază al cărei nume nu conține „copie”
 * și mediul „production”, ca să nu poată suprascrie niciodată datele reale.
 *   php artisan sitesupply:importa-copie storage/app/copie-anonima-....sql.gz --env=copie
 */
class ImportCopyCommand extends Command
{
    protected $signature = 'sitesupply:importa-copie {fisier : Fișierul .sql.gz făcut cu sitesupply:copie-anonima}';

    protected $description = 'Încarcă o copie anonimizată într-o bază de test (numele bazei trebuie să conțină „copie”)';

    public function handle(): int
    {
        $database = (string) DB::connection()->getDatabaseName();

        if (app()->environment('production') || ! str_contains(strtolower(basename($database)), 'copie')) {
            $this->error("Refuz: baza curentă e „{$database}” (mediu ".app()->environment().'). Copia se încarcă doar într-o bază al cărei nume conține „copie”, în afara mediului production.');
            $this->line('Folosește un fișier .env.copie cu DB_DATABASE=sitesupply_copie și rulează cu --env=copie.');

            return self::FAILURE;
        }
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('Importul merge pe MySQL (Laragon). Pentru SQLite: dezarhivează .sqlite.gz și pune fișierul ca bază.');

            return self::FAILURE;
        }

        $file = (string) $this->argument('fisier');
        $gz = @gzopen($file, 'rb');
        if (! $gz) {
            $this->error("Nu pot deschide $file");

            return self::FAILURE;
        }

        $pdo = DB::connection()->getPdo();
        $statement = '';
        $count = 0;
        while (! gzeof($gz)) {
            $line = (string) gzgets($gz, 1 << 22);
            if ($statement === '' && (str_starts_with($line, '--') || trim($line) === '')) {
                continue;
            }
            $statement .= $line;
            if (str_ends_with(rtrim($line), ';')) {
                $pdo->exec($statement);
                $statement = '';
                $count++;
            }
        }
        gzclose($gz);

        $this->info("Copie încărcată în „{$database}”: $count comenzi SQL.");
        $this->line('Urmează: php artisan sitesupply:verifica-date --salveaza=inainte.json --env=copie, apoi migrate.');

        return self::SUCCESS;
    }
}
