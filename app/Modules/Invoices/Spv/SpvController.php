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
        $request->session()->put('spv_state', ['state' => $state, 'tenant' => $tenant->id, 'user' => $request->user()->id, 'at' => now()->getTimestamp()]);

        return redirect()->away($client->authorizeUrl($state));
    }

    public function callback(Request $request, CurrentTenant $current, SpvClient $client): RedirectResponse
    {
        abort_unless(SpvClient::configured(), 404);
        $expected = $request->session()->pull('spv_state');
        $tenant = $current->get();
        $back = redirect()->route('company.settings');

        // conectarea trebuie pornită din aplicație de același utilizator, pentru aceeași firmă, în ultimele 15 minute;
        // dacă ANAF trimite înapoi și „state”, trebuie să fie al nostru
        $valid = $expected
            && $expected['tenant'] === $tenant?->id
            && ($expected['user'] ?? null) === $request->user()->id
            && now()->getTimestamp() - (int) ($expected['at'] ?? 0) <= 900
            && (! $request->filled('state') || hash_equals((string) $expected['state'], (string) $request->query('state')));
        if (! $valid) {
            return $back->with('error', 'Conectarea la SPV nu a putut fi verificată. Încearcă din nou din Setări firmă.');
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            $error = (string) $request->query('error', 'fara_cod');
            $description = mb_substr((string) $request->query('error_description', ''), 0, 300);
            $message = self::explain($error, $description);
            $this->remember($tenant, 'eroare', $message);
            \Illuminate\Support\Facades\Log::warning('SPV: ANAF nu a autorizat conectarea', ['tenant' => $tenant->id, 'error' => $error, 'error_description' => $description]);

            return $back->with('error', $message);
        }

        try {
            $tokens = $client->exchangeCode((string) $request->query('code'));
        } catch (\Throwable $e) {
            report($e);
            $this->remember($tenant, 'eroare', $e->getMessage());

            return $back->with('error', $e->getMessage());
        }
        $this->remember($tenant, 'ok', 'Conectat');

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

    /** Mesaj pe înțeles pentru răspunsurile de refuz ale ANAF. */
    public static function explain(string $error, string $description = ''): string
    {
        $detail = $description !== '' ? ' (ANAF: '.$description.')' : '';

        return match ($error) {
            'access_denied' => 'ANAF a refuzat accesul (access_denied)'.$detail.'. Dacă nu ți s-a cerut certificatul: contul de dezvoltator sau aplicația nu e încă activată la ANAF, ori browserul a refolosit un certificat ales anterior – închide complet browserul, reconectează tokenul și încearcă din nou. Dacă ai ales certificatul: verifică să fie al unei persoane cu drept în SPV pentru CUI-ul firmei.',
            'invalid_request', 'invalid_client', 'unauthorized_client' => 'ANAF a respins cererea ('.$error.')'.$detail.'. Verifică ANAF_CLIENT_ID / ANAF_CLIENT_SECRET și adresele de callback din profilul OAuth.',
            'fara_cod' => 'ANAF nu a trimis codul de autorizare. Încearcă din nou din Setări firmă.',
            default => 'ANAF nu a autorizat conectarea ('.$error.')'.$detail.'. Încearcă din nou din Setări firmă.',
        };
    }

    /** Ultima încercare de conectare, afișată pe cardul SPV. */
    private function remember($tenant, string $status, string $message): void
    {
        $tenant?->putSetting('spv.last_attempt', ['at' => now()->toDateTimeString(), 'status' => $status, 'message' => mb_substr($message, 0, 800)]);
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
