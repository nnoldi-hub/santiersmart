<?php

namespace App\Shared\Monitoring;

use App\Shared\Platform\Platform;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Email către tine când apare o eroare pe server: cel mult unul pe oră pentru aceeași eroare
 * și cel mult N pe oră în total. Fără date din formulare – doar firma, utilizatorul, pagina și locul erorii.
 */
final class ErrorAlert
{
    private static bool $sending = false;

    public static function recipients(): array
    {
        $custom = trim((string) config('sitesupply.monitoring.email'));

        return $custom !== '' ? array_values(array_filter(array_map('trim', explode(',', $custom)))) : Platform::admins();
    }

    public static function notify(Throwable $e): void
    {
        if (self::$sending || ! config('sitesupply.monitoring.enabled', true) || (app()->runningUnitTests() && ! config('sitesupply.monitoring.in_tests'))) {
            return;
        }
        $to = self::recipients();
        if ($to === []) {
            return;
        }

        self::$sending = true;
        try {
            $signature = md5(get_class($e).'|'.$e->getFile().'|'.$e->getLine());
            $hourKey = 'error-alert:count:'.now()->format('YmdH');
            if (! Cache::add('error-alert:'.$signature, 1, 3600)) {
                return;   // aceeași eroare a fost anunțată în ultima oră
            }
            Cache::add($hourKey, 0, 3700);
            if (Cache::increment($hourKey) > max(1, (int) config('sitesupply.monitoring.max_per_hour', 10))) {
                return;
            }

            Mail::raw(self::body($e), fn ($m) => $m->to($to)->subject('['.config('app.name').'] Eroare: '.mb_strimwidth(class_basename($e).' – '.$e->getMessage(), 0, 120, '…')));
        } catch (Throwable) {
            // anunțul nu are voie să strice nimic (ex. serverul de email nu răspunde)
        } finally {
            self::$sending = false;
        }
    }

    private static function body(Throwable $e): string
    {
        $tenant = rescue(fn () => app(CurrentTenant::class)->get(), null, false);
        $user = rescue(fn () => auth()->user(), null, false);
        $request = app()->runningInConsole() ? null : request();
        $trace = collect(explode("\n", $e->getTraceAsString()))->take(12)->implode("\n");

        return implode("\n", array_filter([
            'A apărut o eroare în '.config('app.name').' ('.config('app.url').').',
            '',
            'Când: '.now()->format('d.m.Y H:i:s'),
            'Firma: '.($tenant ? $tenant->name.' (#'.$tenant->id.')' : '—'),
            'Utilizator: '.($user?->email ?? '—'),
            'Pagina: '.($request ? $request->method().' '.$request->fullUrl() : 'comandă: '.implode(' ', $_SERVER['argv'] ?? [])),
            'Versiune: '.config('sitesupply.version', '?'),
            '',
            'Eroare: '.get_class($e),
            'Mesaj: '.$e->getMessage(),
            'Loc: '.str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine(),
            '',
            'Primele linii din traseu:',
            $trace,
            '',
            'Detalii complete: storage/logs/laravel-'.now()->format('Y-m-d').'.log',
            'Aceeași eroare nu se mai anunță în următoarea oră.',
        ], fn ($l) => $l !== null));
    }
}
