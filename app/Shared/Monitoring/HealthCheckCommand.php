<?php

namespace App\Shared\Monitoring;

use App\Shared\Backup\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Verificarea zilnică: backup recent, inbox citit, erori în ultimele 24 de ore, spațiu pe disc.
 * Trimite email doar dacă ceva nu e în regulă (sau mereu, cu --raport).
 */
class HealthCheckCommand extends Command
{
    protected $signature = 'sitesupply:sanatate {--raport : Trimite emailul și când totul e în regulă}';

    protected $description = 'Verifică backup-ul, inboxul, erorile și spațiul pe disc; anunță pe email dacă e ceva';

    public function handle(DatabaseBackup $backup): int
    {
        $problems = [];
        $ok = [];

        // 1. backup din ultimele 26 de ore
        $last = $backup->list()[0] ?? null;
        if (! $last) {
            $problems[] = 'Nu există niciun backup al bazei de date (sitesupply:backup).';
        } elseif ($last['date'] < now()->subHours(26)->getTimestamp()) {
            $problems[] = 'Ultimul backup e din '.date('d.m.Y H:i', $last['date']).' – cel zilnic nu a rulat.';
        } else {
            $ok[] = 'Backup: '.$last['name'].' ('.number_format($last['size'] / 1048576, 2).' MB)';
        }

        // 2. inboxul citit în ultimele 2 ore (dacă e pornit)
        if (config('sitesupply.inbox.enabled')) {
            $file = storage_path('app/inbox-ultima-rulare.txt');
            $lastRun = is_file($file) ? strtotime((string) file_get_contents($file)) : false;
            if (! $lastRun || $lastRun < now()->subHours(2)->getTimestamp()) {
                $problems[] = 'Inboxul nu a mai fost citit cu succes din '.($lastRun ? date('d.m.Y H:i', $lastRun) : 'niciodată').' (cron sitesupply:inbox sau parola contului de email).';
            } else {
                $ok[] = 'Inbox: citit la '.date('d.m.Y H:i', $lastRun);
            }
        }

        // 3. SPV: firme a căror preluare de facturi a eșuat sau a căror autorizare expiră curând
        if (\Illuminate\Support\Facades\Schema::hasTable('spv_connections')) {
            $spv = \App\Modules\Invoices\Spv\SpvConnection::query()->withoutGlobalScopes()->get();
            $failing = $spv->where('last_status', 'eroare')->count();
            $expiring = $spv->filter(fn ($c) => $c->daysLeft() !== null && $c->daysLeft() <= 14)->count();
            if ($failing) {
                $problems[] = "SPV: preluarea facturilor a eșuat la $failing ".($failing === 1 ? 'firmă' : 'firme').' (vezi Setări firmă → e-Factura).';
            }
            if ($expiring) {
                $problems[] = "SPV: autorizarea expiră în cel mult 14 zile la $expiring ".($expiring === 1 ? 'firmă' : 'firme').'.';
            }
            if ($spv->isNotEmpty() && ! $failing) {
                $ok[] = 'SPV: '.$spv->count().' '.($spv->count() === 1 ? 'firmă conectată' : 'firme conectate');
            }
        }

        // 4. erori în jurnal, azi și ieri
        $errors = 0;
        foreach ([now()->subDay(), now()] as $day) {
            $log = storage_path('logs/laravel-'.$day->format('Y-m-d').'.log');
            if (is_file($log) && filesize($log) < 50 * 1048576) {
                $errors += preg_match_all('/^\[[^\]]+\] \w+\.ERROR:/m', (string) file_get_contents($log));
            }
        }
        if ($errors > 0) {
            $problems[] = "Erori în jurnal (ieri și azi): $errors. Vezi storage/logs.";
        } else {
            $ok[] = 'Jurnal: nicio eroare ieri și azi';
        }

        // 5. spațiu pe disc
        $free = @disk_free_space(storage_path());
        if ($free !== false && $free < 500 * 1048576) {
            $problems[] = 'Spațiu liber pe disc: '.number_format($free / 1048576).' MB.';
        } elseif ($free !== false) {
            $ok[] = 'Disc: '.number_format($free / 1073741824, 1).' GB liberi';
        }

        foreach ($ok as $line) {
            $this->line('✓ '.$line);
        }
        foreach ($problems as $line) {
            $this->error('✗ '.$line);
        }

        $to = ErrorAlert::recipients();
        if ($to !== [] && ($problems !== [] || $this->option('raport'))) {
            try {
                Mail::raw(
                    'Verificarea zilnică '.config('app.name').' ('.config('app.url').")\n\n"
                    .($problems ? "De rezolvat:\n- ".implode("\n- ", $problems)."\n\n" : "Totul e în regulă.\n\n")
                    .($ok ? "În regulă:\n- ".implode("\n- ", $ok) : ''),
                    fn ($m) => $m->to($to)->subject('['.config('app.name').'] '.($problems ? count($problems).' '.(count($problems) === 1 ? 'problemă' : 'probleme') : 'Totul e în regulă'))
                );
            } catch (\Throwable $e) {
                $this->warn('Nu am putut trimite emailul: '.$e->getMessage());
            }
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}
