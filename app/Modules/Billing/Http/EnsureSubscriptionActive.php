<?php

namespace App\Modules\Billing\Http;

use App\Modules\Billing\Support\Billing;
use App\Shared\Platform\Platform;
use App\Shared\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Firmele înscrise singure, cu proba / abonamentul expirat, văd doar pagina „Abonament” (plus profil, ajutor, ieșire).
 * Datele rămân; după plată totul revine. Firmele negestionate (ex. instalarea prietenului) nu sunt afectate.
 */
class EnsureSubscriptionActive
{
    private const ALLOWED = ['subscription.*', 'logout', 'profile', 'help', 'platform.*', 'login', 'landing', 'signup', 'legal.*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || Platform::impersonating()) {
            return $next($request);
        }

        $tenant = app(CurrentTenant::class)->get();
        if (! Billing::blocked($tenant) || $request->routeIs(...self::ALLOWED) || $request->is('livewire/*')) {
            return $next($request);
        }

        return new \Illuminate\Http\RedirectResponse(route('subscription.index'));
    }
}
