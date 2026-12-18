<?php

namespace App\Modules\Tenancy\Providers;

use App\Modules\Tenancy\Console\CreateTenantCommand;
use App\Modules\Tenancy\Livewire;
use App\Shared\Providers\ModuleServiceProvider;

class TenancyServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'tenancy.auth.login' => Livewire\Auth\Login::class,
        'tenancy.auth.forgot-password' => Livewire\Auth\ForgotPassword::class,
        'tenancy.auth.reset-password' => Livewire\Auth\ResetPassword::class,
        'tenancy.users.index' => Livewire\Users\Index::class,
        'tenancy.company.settings' => Livewire\Company\Settings::class,
        'tenancy.profile.edit' => Livewire\Profile\Edit::class,
        'tenancy.audit.index' => Livewire\Audit\Index::class,
        'tenancy.module-suggestion' => Livewire\ModuleSuggestion::class,
    ];

    protected array $commands = [
        CreateTenantCommand::class,
        \App\Modules\Tenancy\Console\ResetDataCommand::class,
    ];

    protected function moduleName(): string
    {
        return 'tenancy';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }
}
