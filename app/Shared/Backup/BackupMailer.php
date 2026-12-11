<?php

namespace App\Shared\Backup;

use Illuminate\Support\Facades\Mail;
use RuntimeException;
use ZipArchive;

/**
 * Copia în afara serverului: backup-ul bazei pus într-o arhivă ZIP criptată AES-256 și trimis pe email.
 * Fără parolă nu se trimite nimic (baza conține datele tuturor firmelor). Se deschide cu 7-Zip.
 */
class BackupMailer
{
    public static function configured(): bool
    {
        return filled(config('sitesupply.backup.email'));
    }

    /** @return string mesaj pentru consolă */
    public function send(string $backupFile): string
    {
        $to = array_values(array_filter(array_map('trim', explode(',', (string) config('sitesupply.backup.email')))));
        $password = (string) config('sitesupply.backup.password');
        if ($to === []) {
            return 'Copia pe email nu e configurată (SITESUPPLY_BACKUP_EMAIL).';
        }
        if (strlen($password) < 12) {
            throw new RuntimeException('Pentru copia pe email pune o parolă de cel puțin 12 caractere în SITESUPPLY_BACKUP_PASSWORD (nu trimit baza necriptată).');
        }
        if (! class_exists(ZipArchive::class) || ! method_exists(ZipArchive::class, 'setEncryptionName')) {
            throw new RuntimeException('Serverul nu poate cripta arhive ZIP (extensia zip / libzip prea veche) – copia pe email nu s-a trimis.');
        }

        $zipPath = sys_get_temp_dir().'/'.pathinfo($backupFile, PATHINFO_FILENAME).'-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Nu pot crea arhiva ZIP pentru email.');
        }
        $name = basename($backupFile);
        $zip->setPassword($password);
        $zip->addFile($backupFile, $name);
        if (! $zip->setEncryptionName($name, ZipArchive::EM_AES_256)) {
            $zip->close();
            @unlink($zipPath);
            throw new RuntimeException('Criptarea arhivei a eșuat – copia pe email nu s-a trimis.');
        }
        $zip->close();

        try {
            $size = (int) filesize($zipPath);
            $max = max(1, (int) config('sitesupply.backup.max_mb', 15)) * 1048576;
            if ($size > $max) {
                throw new RuntimeException('Arhiva are '.number_format($size / 1048576, 1).' MB, peste limita pentru email ('.config('sitesupply.backup.max_mb', 15).' MB). Copia rămâne doar pe server.');
            }
            Mail::raw(
                'Copia zilnică a bazei de date '.config('app.name').' ('.config('app.url').").\n\n"
                ."Arhivă ZIP criptată AES-256. Se deschide cu 7-Zip (Windows) sau Keka (Mac), cu parola din SITESUPPLY_BACKUP_PASSWORD.\n"
                .'Păstrează emailurile câteva săptămâni și șterge-le pe cele vechi.',
                fn ($m) => $m->to($to)->subject('['.config('app.name').'] Backup '.now()->format('d.m.Y'))
                    ->attach($zipPath, ['as' => basename($backupFile, '.gz').'.zip', 'mime' => 'application/zip'])
            );
        } finally {
            @unlink($zipPath);
        }

        return 'Copie criptată trimisă pe email la '.implode(', ', $to).' ('.number_format($size / 1048576, 2).' MB).';
    }
}
