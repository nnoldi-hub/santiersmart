<?php

namespace App\Modules\Tenancy\Console;

use App\Models\User;
use App\Modules\Tenancy\Actions\CreateTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateTenantCommand extends Command
{
    protected $signature = 'sitesupply:create-tenant
                            {--company= : Denumirea firmei}
                            {--cui= : Codul fiscal}
                            {--name= : Numele administratorului}
                            {--email= : Emailul administratorului}
                            {--password= : Parola administratorului}';

    protected $description = 'Creează o firmă nouă (tenant) împreună cu administratorul ei';

    public function handle(CreateTenant $action): int
    {
        $company = $this->option('company') ?: text('Denumirea firmei', required: true);
        $cui = $this->option('cui') ?: text('Cod fiscal (opțional)');
        $name = $this->option('name') ?: text('Numele administratorului', required: true);
        $email = $this->option('email') ?: text('Emailul administratorului', required: true);
        $password = $this->option('password') ?: password('Parola (min. 8 caractere)', required: true);

        $validator = Validator::make(
            compact('email', 'password'),
            ['email' => ['email'], 'password' => ['min:8']]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (User::withoutGlobalScopes()->where('email', mb_strtolower($email))->exists()) {
            $this->error('Există deja un utilizator cu acest email.');

            return self::FAILURE;
        }

        [$tenant, $user] = $action->handle(
            ['name' => $company, 'cui' => $cui ?: null],
            ['name' => $name, 'email' => $email, 'password' => $password],
        );

        $this->info("Firma „{$tenant->name}” (#{$tenant->id}) a fost creată. Administrator: {$user->email}");

        return self::SUCCESS;
    }
}
