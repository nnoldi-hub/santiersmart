<?php

namespace App\Shared\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Bază pentru fiecare modul din app/Modules/*.
 *
 * Structura unui modul:
 *   Database/Migrations  → încărcate automat
 *   Resources/views      → namespace "<modul>::"
 *   Routes/web.php       → încărcat cu middleware "web"
 *   $livewire            → componente Livewire înregistrate (alias => clasă)
 *   $commands            → comenzi Artisan
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** @var array<string, class-string> */
    protected array $livewire = [];

    /** @var array<int, class-string> */
    protected array $commands = [];

    abstract protected function moduleName(): string;

    abstract protected function modulePath(): string;

    public function boot(): void
    {
        $path = rtrim($this->modulePath(), '/');

        if (is_dir($path.'/Database/Migrations')) {
            $this->loadMigrationsFrom($path.'/Database/Migrations');
        }

        if (is_dir($path.'/Resources/views')) {
            $this->loadViewsFrom($path.'/Resources/views', $this->moduleName());
        }

        if (file_exists($path.'/Routes/web.php') && ! $this->app->routesAreCached()) {
            Route::middleware('web')->group($path.'/Routes/web.php');
        }

        foreach ($this->livewire as $alias => $class) {
            Livewire::component($alias, $class);
        }

        if ($this->commands !== [] && $this->app->runningInConsole()) {
            $this->commands($this->commands);
        }

        $this->bootModule();
    }

    protected function bootModule(): void {}
}
