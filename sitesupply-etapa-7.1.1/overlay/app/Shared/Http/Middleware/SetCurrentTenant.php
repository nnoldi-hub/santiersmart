<?php

namespace App\Shared\Http\Middleware;

use App\Shared\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setează firma curentă din utilizatorul autentificat.
 * Deconectează utilizatorii dezactivați sau cei a căror firmă e suspendată.
 */
class SetCurrentTenant
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user) {
            $tenant = $user->tenant;

            if (! $user->is_active || ! $tenant || ! $tenant->is_active) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->with('error', 'Contul tău nu mai este activ. Contactează administratorul firmei.');
            }

            $this->current->set($tenant);
        }

        return $next($request);
    }
}
