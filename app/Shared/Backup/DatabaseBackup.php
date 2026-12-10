<?php

namespace App\Shared\Backup;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Copie a bazei de date în storage/app/backups, fără mysqldump (pe Hostico nu se pot porni procese):
 * MySQL → fișier .sql.gz (CREATE TABLE + INSERT-uri), SQLite → copia fișierului (.sqlite.gz).
 * Copiile mai vechi de N zile se șterg.
 */
class DatabaseBackup
{
    public function directory(): string
    {
        return storage_path('app/backups');
    }

    /** @return array{file: string, size: int, tables: int, deleted: int} */
    public function run(?int $keepDays = null): array
    {
        $dir = $this->directory();
        if (! is_dir($dir) && ! mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException("Nu pot crea folderul $dir");
        }
        // în plus (storage e oricum în afara folderului public): blocare acces web, dacă se poate scrie
        if (! file_exists($dir.'/.htaccess')) {
            @file_put_contents($dir.'/.htaccess', "Require all denied\n");
        }
        if (! is_writable($dir)) {
            throw new RuntimeException("Nu pot scrie în $dir (permisiuni). Rulează: chmod 750 ".$dir);
        }

        $driver = DB::connection()->getDriverName();
        $stamp = now()->format('Y-m-d_His');
        [$file, $tables] = match ($driver) {
            'mysql', 'mariadb' => $this->mysql("$dir/baza-$stamp.sql.gz"),
            'sqlite' => $this->sqlite("$dir/baza-$stamp.sqlite.gz"),
            default => throw new RuntimeException("Backup nesuportat pentru $driver"),
        };

        return ['file' => $file, 'size' => (int) filesize($file), 'tables' => $tables, 'deleted' => $this->prune($keepDays ?? (int) config('sitesupply.backup.keep_days', 30))];
    }

    /** @return array<int, array{name: string, size: int, date: int}> cele mai noi primele */
    public function list(): array
    {
        $files = glob($this->directory().'/baza-*.gz') ?: [];
        rsort($files);

        return array_map(fn ($f) => ['name' => basename($f), 'size' => (int) filesize($f), 'date' => (int) filemtime($f)], $files);
    }

    public function prune(int $keepDays): int
    {
        $limit = now()->subDays(max(1, $keepDays))->getTimestamp();
        $deleted = 0;
        foreach (glob($this->directory().'/baza-*.gz') ?: [] as $file) {
            if (filemtime($file) < $limit && @unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @return array{0: string, 1: int} */
    /**
     * @param  null|callable(string, array<string, mixed>): ?array<string, mixed>  $transform  rând → rând modificat / null = sărit
     * @param  null|callable(string): bool  $skipData  tabele copiate fără date
     */
    public function mysql(string $file, ?callable $transform = null, ?callable $skipData = null): array
    {
        $pdo = DB::connection()->getPdo();
        $tmp = $file.'.partial';
        $gz = gzopen($tmp, 'wb6');
        if ($gz === false) {
            throw new RuntimeException("Nu pot scrie $tmp");
        }

        $write = fn (string $s) => gzwrite($gz, $s);
        $write('-- SiteSupply '.($transform ? 'copie anonimizată' : 'backup').' '.now()->toDateTimeString().' · baza '.DB::connection()->getDatabaseName()."\n");
        $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_NUM);

        foreach ($tables as [$table]) {
            $create = $pdo->query('SHOW CREATE TABLE `'.$table.'`')->fetch(\PDO::FETCH_NUM)[1];
            $write("DROP TABLE IF EXISTS `$table`;\n$create;\n\n");

            if ($skipData && $skipData($table)) {
                $write("\n");

                continue;
            }

            $stmt = $pdo->query('SELECT * FROM `'.$table.'`', \PDO::FETCH_ASSOC);
            $batch = [];
            $columns = null;
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                if ($transform) {
                    $row = $transform($table, $row);
                    if ($row === null) {
                        continue;
                    }
                }
                $columns ??= array_map(fn ($c) => '`'.$c.'`', array_keys($row));
                $batch[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row))).')';
                if (count($batch) >= 200) {
                    $write("INSERT INTO `$table` (".implode(',', $columns).') VALUES '.implode(",\n", $batch).";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                $write("INSERT INTO `$table` (".implode(',', $columns).') VALUES '.implode(",\n", $batch).";\n");
            }
            $write("\n");
        }

        $write("SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
        rename($tmp, $file);

        return [$file, count($tables)];
    }

    /** @return array{0: string, 1: int} */
    private function sqlite(string $file): array
    {
        $path = DB::connection()->getConfig('database');
        if (! $path || $path === ':memory:' || ! is_file($path)) {
            throw new RuntimeException('Baza SQLite nu e un fișier (în memorie?) – nu e nimic de salvat.');
        }
        DB::statement('PRAGMA wal_checkpoint(FULL)');
        $tables = (int) DB::table('sqlite_master')->where('type', 'table')->count();

        $in = fopen($path, 'rb');
        $out = gzopen($file, 'wb6');
        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);

        return [$file, $tables];
    }
}
