<?php

namespace App\Modules\Tenancy\Actions;

use App\Models\User;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creează o firmă nouă împreună cu primul ei administrator.
 */
class CreateTenant
{
    /**
     * @param  array{name: string, cui?: string|null, email?: string|null}  $company
     * @param  array{name: string, email: string, password: string}  $admin
     * @return array{0: Tenant, 1: User}
     */
    public function handle(array $company, array $admin): array
    {
        return DB::transaction(function () use ($company, $admin) {
            $tenant = Tenant::create([
                'name' => $company['name'],
                'slug' => $this->uniqueSlug($company['name']),
                'cui' => $company['cui'] ?? null,
                'email' => $company['email'] ?? $admin['email'],
                'plan' => 'trial',
                'trial_ends_at' => now()->addDays(30),
            ]);

            $user = User::create([
                'tenant_id' => $tenant->id,
                'name' => $admin['name'],
                'email' => mb_strtolower($admin['email']),
                'password' => $admin['password'],
                'role' => Role::Admin,
                'is_active' => true,
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            return [$tenant, $user];
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'firma';
        $slug = $base;
        $i = 2;

        while (Tenant::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
