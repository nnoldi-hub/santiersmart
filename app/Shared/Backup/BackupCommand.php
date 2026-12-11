<?php

namespace App\Shared\Backup;

use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'sitesupply:backup {--lista : Arată copiile existente} {--zile= : Câte zile se păstrează (implicit 30)} {--fara-email : Nu trimite copia criptată pe email}';

    protected $description = 'Copie de siguranță a bazei de date (storage/app/backups), păstrată N zile';

    public function handle(DatabaseBackup $backup): int
    {
        if ($this->option('lista')) {
            $rows = array_map(fn ($b) => [$b['name'], number_format($b['size'] / 1048576, 2).' MB', date('d.m.Y H:i', $b['date'])], $backup->list());
            $rows ? $this->table(['Fișier', 'Mărime', 'Data'], $rows) : $this->info('Nu există copii încă.');
            $this->line('Folder: '.$backup->directory());

            return self::SUCCESS;
        }

        try {
            $result = $backup->run($this->option('zile') !== null ? (int) $this->option('zile') : null);
        } catch (\Throwable $e) {
            report($e);
            $this->error('Backup eșuat: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Backup gata: %s (%s MB, %d tabele). Copii vechi șterse: %d.',
            basename($result['file']), number_format($result['size'] / 1048576, 2), $result['tables'], $result['deleted']));

        // copia în afara serverului (dacă e configurată): arhivă criptată pe email
        if (BackupMailer::configured() && ! $this->option('fara-email')) {
            try {
                $this->info(app(BackupMailer::class)->send($result['file']));
            } catch (\Throwable $e) {
                report($e);
                $this->error('Copia pe email nu s-a trimis: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
