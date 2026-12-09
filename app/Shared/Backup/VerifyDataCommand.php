<?php

namespace App\Shared\Backup;

use Illuminate\Console\Command;

/**
 * Amprenta datelor înainte și după o actualizare (pe copie):
 *   php artisan sitesupply:verifica-date --salveaza=inainte.json
 *   php artisan migrate
 *   php artisan sitesupply:verifica-date --compara=inainte.json      → „Identic” sau lista diferențelor
 */
class VerifyDataCommand extends Command
{
    protected $signature = 'sitesupply:verifica-date {--salveaza= : Salvează amprenta într-un fișier JSON} {--compara= : Compară cu o amprentă salvată}';

    protected $description = 'Verifică dacă o actualizare a schimbat datele existente (cantități, valori, statusuri)';

    public function handle(DataFingerprint $fingerprint): int
    {
        $now = $fingerprint->take();

        if ($path = $this->option('salveaza')) {
            file_put_contents($path, json_encode($now, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->info("Amprenta a fost salvată în $path");
        }

        if ($path = $this->option('compara')) {
            $before = json_decode((string) @file_get_contents($path), true);
            if (! is_array($before)) {
                $this->error("Nu pot citi $path");

                return self::FAILURE;
            }
            $diff = $fingerprint->compare($before, $now);
            if ($diff) {
                $this->error('Datele s-au schimbat după actualizare:');
                foreach ($diff as $line) {
                    $this->line('  '.$line);
                }

                return self::FAILURE;
            }
            $this->info('Identic: cantitățile, valorile, statusurile și situația fiecărui șantier sunt aceleași.');
        }

        if (! $this->option('salveaza') && ! $this->option('compara')) {
            $this->table(['Ce', 'Valoare'], collect($now['rows'])->map(fn ($n, $t) => ["rânduri $t", $n])
                ->merge(collect($now['sums'])->map(fn ($v, $k) => [$k, $v]))->values()->all());
        }

        return self::SUCCESS;
    }
}
