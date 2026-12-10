<?php

namespace App\Shared\Platform;

use App\Models\User;
use App\Modules\Tenancy\Enums\Role;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** Intrarea în contul de administrator al unei firme și ieșirea înapoi (doar adminii platformei). */
class PlatformController
{
    public function enter(Request $request, int $tenant): RedirectResponse
    {
        abort_unless(Platform::allowed(), 404);
        $actor = Platform::actor();

        $target = User::query()->withoutGlobalScopes()
            ->where('tenant_id', Tenant::query()->findOrFail($tenant)->id)
            ->where('role', Role::Admin->value)->where('is_active', true)
            ->orderBy('id')->first();

        if (! $target) {
            return back()->with('error', 'Firma nu are niciun administrator activ.');
        }

        $request->session()->put(Platform::SESSION_KEY, $actor->id);
        Auth::login($target);
        Log::info('Platformă: '.$actor->email.' a intrat în firma #'.$tenant.' ca '.$target->email);

        return redirect()->route('dashboard')->with('success', 'Lucrezi acum în firma „'.$target->tenant?->name.'”, ca '.$target->name.'.');
    }

    public function leave(Request $request): RedirectResponse
    {
        $actor = Platform::actor();
        $request->session()->forget(Platform::SESSION_KEY);

        if (! Platform::isAdmin($actor)) {
            Auth::logout();

            return redirect()->route('login');
        }

        Auth::login($actor);

        return redirect()->route('platform.index')->with('success', 'Te-ai întors în contul tău.');
    }
}
