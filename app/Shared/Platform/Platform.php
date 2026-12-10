<?php

namespace App\Shared\Platform;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Administratorii aplicației (peste toate firmele): adresele din SITESUPPLY_PLATFORM_ADMINS.
 * Fără nicio adresă în .env, pagina „Platformă” nu există (404) – așa rămâne la instalările clienților.
 */
final class Platform
{
    public const SESSION_KEY = 'platform.impersonator';

    /** @return array<int, string> */
    public static function admins(): array
    {
        return array_values(array_filter(array_map(
            fn ($e) => mb_strtolower(trim($e)),
            explode(',', (string) config('sitesupply.platform.admins', '')),
        )));
    }

    public static function isAdmin(?User $user): bool
    {
        return $user !== null && $user->is_active && in_array(mb_strtolower($user->email), self::admins(), true);
    }

    /** Cine e de fapt la tastatură: adminul platformei, chiar când lucrează în contul altcuiva. */
    public static function actor(): ?User
    {
        $id = session(self::SESSION_KEY);

        return $id ? User::query()->withoutGlobalScopes()->find($id) : Auth::user();
    }

    public static function allowed(): bool
    {
        return self::isAdmin(self::actor());
    }

    public static function impersonating(): bool
    {
        return session()->has(self::SESSION_KEY);
    }
}
