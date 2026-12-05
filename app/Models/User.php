<?php

namespace App\Models;

use App\Modules\Tenancy\Enums\Permission;
use App\Modules\Tenancy\Enums\Role;
use App\Shared\Audit\Auditable;
use App\Shared\Tenancy\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'phone',
        'password',
        'role',
        'is_active',
        'notify_email',
        'notify_logins',
        'invited_at',
        'last_login_at',
    ];

    /** Câmpuri care nu se scriu în jurnalul de audit. */
    protected array $auditExclude = ['last_login_at'];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'invited_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'notify_email' => 'boolean',
            'notify_logins' => 'boolean',
        ];
    }

    /**
     * Utilizatorii NU folosesc modul strict: autentificarea trebuie să-i găsească
     * înainte să existe o firmă curentă. După login, filtrul se aplică normal.
     */
    protected static function tenantScopeIsStrict(): bool
    {
        return false;
    }

    public function hasPermission(Permission $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        // firma poate alege ca aprovizionarea să vadă toate șantierele (Setări firmă)
        if ($permission === Permission::ViewAllSites && $this->role === Role::Procurement) {
            return (bool) app(\App\Shared\Tenancy\CurrentTenant::class)->get()?->setting('procurement.see_all', false);
        }

        return $this->role->allows($permission);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials ?: '?';
    }

    public function hasPendingInvitation(): bool
    {
        return $this->invited_at !== null && $this->last_login_at === null;
    }
}
