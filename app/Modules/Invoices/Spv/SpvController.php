<?php

namespace App\Modules\Invoices\Spv;

use App\Shared\Anaf\AnafClient;
use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Conectarea firmei la SPV: trimite la ANAF (certificat), primește codul, păstrează tokenurile criptat. */
class SpvController
{
    public function connect(Request $request, CurrentTenant $current, SpvClient $client): RedirectResponse
    {
        abort_unless(SpvClient::configured(), 404);
        $tenant = $current->get();
        if (! AnafClient::normalizeCui($tenant?->cui)) {
            return redirect()->route('company.settings')->with('error', 'Completează mai întâi CUI-ul firmei în Setări firmă.');
        }
        $state = Str::random(40);
        $request->session()->put('spv_state', ['state' => $state, 'tenant' => $tenant->id]);

        return redirect()->away($client->authorizeUrl($state));
    }

    public function callback(Request $request, CurrentTenant $current, SpvClient $client): RedirectResponse
    {
        abort_unless(SpvClient::configured(), 404);
        $expected = $request->session()->pull('spv_state');
        $tenant = $current->get();
        $back = redirect()->route('company.settings');

        if (! $expected || ! hash_equals((string) $expected['state'], (string) $request->query('state')) || $expected['tenant'] !== $tenant?->id) {
            return $back->with('error', 'Conectarea la SPV nu a putut fi verificată. Încearcă din nou din Setări firmă.');
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            return $back->with('error', 'ANAF nu a autorizat conectarea'.($request->query('error_description') ? ': '.$request->query('error_description') : '.').' Verifică certificatul și încearcă din nou.');
        }

        try {
            $tokens = $client->exchangeCode((string) $request->query('code'));
        } catch (\Throwable $e) {
            report($e);

            return $back->with('error', $e->getMessage());
        }

        $connection = SpvConnection::query()->updateOrCreate(['tenant_id' => $tenant->id], [
            'cui' => AnafClient::normalizeCui($tenant->cui),
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'access_expires_at' => $tokens['access_expires_at'],
            'refresh_expires_at' => $tokens['refresh_expires_at'],
            'connected_by' => $request->user()->id,
            'connected_at' => now(),
            'expiry_notice_at' => null,
            'last_status' => null,
            'last_message' => null,
        ]);

        // prima preluare, după ce pagina s-a afișat (pot fi multe facturi din ultimele 60 de zile)
        dispatch(fn () => app(SpvSync::class)->run($connection->fresh()))->afterResponse();

        return $back->with('success', 'Firma e conectată la SPV. Facturile primite în ultimele 60 de zile se preiau acum; apoi zilnic, automat.');
    }

    public function sync(SpvSync $sync): RedirectResponse
    {
        $connection = SpvConnection::query()->firstOrFail();
        $result = $sync->run($connection);

        return redirect()->route('company.settings')->with($result['errors'] && ! $result['imported'] ? 'error' : 'success', $result['message']);
    }

    public function disconnect(): RedirectResponse
    {
        SpvConnection::query()->delete();

        return redirect()->route('company.settings')->with('success', 'Conectarea la SPV a fost oprită. Facturile deja preluate rămân în aplicație.');
    }
}
