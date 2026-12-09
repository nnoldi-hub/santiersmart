<?php

namespace App\Shared\Backup;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Copie anonimizată a bazei de date (pe server), ca fiecare versiune nouă să fie încercată pe date reale fără nume.
 *   php artisan sitesupply:copie-anonima
 */
class AnonymousCopyCommand extends Command
{
    protected $signature = 'sitesupply:copie-anonima';

    protected $description = 'Creează o copie a bazei de date cu numele, emailurile, telefoanele și adresele înlocuite';

    public function handle(DatabaseBackup $backup, Anonymizer $anonymizer): int
    {
        $dir = $backup->directory();
        @mkdir($dir, 0750, true);
        $stamp = now()->format('Y-m-d_His');
        $driver = DB::connection()->getDriverName();

        try {
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                [$file] = $backup->mysql("$dir/copie-anonima-$stamp.sql.gz", $anonymizer->row(...), $anonymizer->skipData(...));
            } elseif ($driver === 'sqlite') {
                $file = $this->sqlite("$dir/copie-anonima-$stamp.sqlite", $anonymizer);
            } else {
                $this->error("Nesuportat pentru $driver.");

                return self::FAILURE;
            }
        } catch (\Throwable $e) {
            report($e);
            $this->error('Copia nu a reușit: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Copie anonimizată: '.$file.' ('.number_format(filesize($file) / 1048576, 2).' MB)');
        $this->line('Parola tuturor utilizatorilor în copie: '.Anonymizer::PASSWORD.' (emailurile devin user<ID>@exemplu.test).');
        $this->line('Descarc-o pe calculator și urmează pașii din DEPLOY-HOSTICO.md → „Testare pe copia datelor”.');

        return self::SUCCESS;
    }

    private function sqlite(string $target, Anonymizer $anonymizer): string
    {
        $source = DB::connection()->getConfig('database');
        if (! $source || $source === ':memory:' || ! is_file($source)) {
            throw new \RuntimeException('Baza SQLite nu e un fișier.');
        }
        DB::statement('PRAGMA wal_checkpoint(FULL)');
        copy($source, $target);

        $pdo = new \PDO('sqlite:'.$target);
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(\PDO::FETCH_COLUMN);

        $pdo->beginTransaction();
        foreach ($tables as $table) {
            if ($anonymizer->skipData($table)) {
                $pdo->exec('DELETE FROM "'.$table.'"');

                continue;
            }
            foreach ($pdo->query('SELECT rowid AS __rid, * FROM "'.$table.'"')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $rid = $row['__rid'];
                unset($row['__rid']);
                $new = $anonymizer->row($table, $row);
                $changed = array_filter($new ?? [], fn ($v, $k) => $v !== $row[$k], ARRAY_FILTER_USE_BOTH);
                if ($changed) {
                    $set = implode(', ', array_map(fn ($c) => '"'.$c.'" = ?', array_keys($changed)));
                    $pdo->prepare('UPDATE "'.$table.'" SET '.$set.' WHERE rowid = ?')->execute([...array_values($changed), $rid]);
                }
            }
        }
        $pdo->commit();
        $pdo = null;

        $gz = $target.'.gz';
        $in = fopen($target, 'rb');
        $out = gzopen($gz, 'wb6');
        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);
        unlink($target);

        return $gz;
    }
}
