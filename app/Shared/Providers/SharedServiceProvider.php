<?php

namespace App\Shared\Providers;

use App\Models\User;
use App\Modules\Tenancy\Enums\Permission;
use App\Shared\Http\Middleware\SetCurrentTenant;
use App\Shared\Ocr\AzureDocumentIntelligence;
use App\Shared\Ocr\DemoExtractor;
use App\Shared\Ocr\DocumentExtractor;
use App\Shared\Ocr\NullExtractor;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $timezone = (string) config('sitesupply.timezone', 'Europe/Bucharest');
        if ($timezone !== '' && in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            config(['app.timezone' => $timezone]);
            date_default_timezone_set($timezone);
        }

        // "scoped" = o instanță nouă pentru fiecare request / job (sigur și cu Octane)
        $this->app->scoped(CurrentTenant::class);

        // Serviciul OCR ales în config/sitesupply.php (ocr.driver)
        $this->app->bind(DocumentExtractor::class, function () {
            return match (config('sitesupply.ocr.driver')) {
                'azure' => new AzureDocumentIntelligence(
                    endpoint: (string) config('sitesupply.ocr.azure.endpoint'),
                    key: (string) config('sitesupply.ocr.azure.key'),
                    model: (string) config('sitesupply.ocr.azure.model', 'prebuilt-invoice'),
                    apiVersion: (string) config('sitesupply.ocr.azure.api_version', '2024-11-30'),
                ),
                'claude' => new \App\Shared\Ocr\ClaudeVisionExtractor(
                    key: (string) config('sitesupply.ocr.claude.key'),
                    model: (string) config('sitesupply.ocr.claude.model', 'claude-haiku-5-5'),
                ),
                'gemini' => new \App\Shared\Ocr\GeminiVisionExtractor(
                    key: (string) config('sitesupply.ocr.gemini.key'),
                    model: (string) config('sitesupply.ocr.gemini.model', 'gemini-3.6-flash'),
                ),
                'demo' => new DemoExtractor,
                default => new NullExtractor,
            };
        });
    }

    public function boot(Router $router): void
    {
        \Livewire\Livewire::component('platform.index', \App\Shared\Platform\PlatformIndex::class);

        // linkurile generate (assets, formulare) pe https când aplicația rulează pe https
        if (str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Shared\Push\GenerateKeysCommand::class,
                \App\Shared\Backup\BackupCommand::class,
                \App\Shared\Backup\AnonymousCopyCommand::class,
                \App\Shared\Backup\ImportCopyCommand::class,
                \App\Shared\Backup\VerifyDataCommand::class,
                \App\Shared\Monitoring\HealthCheckCommand::class,
            ]);
        }

        // Email la erori pe server (vezi config sitesupply.monitoring)
        $handler = $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        if (method_exists($handler, 'reportable')) {
            $handler->reportable(function (\Throwable $e): void {
                \App\Shared\Monitoring\ErrorAlert::notify($e);
            });
        }

        // Firma curentă se setează la fiecare request web (inclusiv cereri Livewire)
        $router->pushMiddlewareToGroup('web', SetCurrentTenant::class);

        // În dezvoltare: oprește lazy loading-ul în liste (N+1) și atributele ignorate la salvare
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Invitațiile folosesc același mecanism ca resetarea parolei: link valabil 3 zile
        config(['auth.passwords.users.expire' => (int) config('sitesupply.invitation_expire_minutes', 4320)]);

        // Fiecare permisiune devine un Gate: @can('manage-users'), middleware('can:manage-users')
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user) => $user->hasPermission($permission));
        }
    }
}
