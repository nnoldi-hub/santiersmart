<?php

namespace App\Modules\Invoices\Spv;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * ANAF OAuth 2.0 (logincert.anaf.ro) + API e-Factura (listaMesajeFactura, descarcare).
 * Aplicația e înregistrată o singură dată (Client ID / Secret); fiecare firmă se autorizează cu certificatul ei.
 */
class SpvClient
{
    public static function configured(): bool
    {
        return filled(config('sitesupply.spv.client_id')) && filled(config('sitesupply.spv.client_secret'));
    }

    public static function redirectUri(): string
    {
        return route('spv.callback');
    }

    /**
     * Fără parametrul „state”: instrucțiunile ANAF cer ca State (și Scope) să rămână necompletate.
     * Protecția împotriva cererilor false o face sesiunea (conectare pornită de același utilizator, în ultimele 15 minute).
     */
    public function authorizeUrl(?string $state = null): string
    {
        // redirect_uri se trimite necodificat (https://…/anaf/callback), cum apare în instrucțiunile ANAF:
        // codificat (https%3A%2F%2F…) ANAF răspunde imediat cu access_denied
        $query = 'client_id='.rawurlencode((string) config('sitesupply.spv.client_id'))
            .'&response_type=code'
            .'&redirect_uri='.self::redirectUri()
            .'&token_content_type=jwt';
        if (config('sitesupply.spv.send_state') && $state) {
            $query .= '&state='.rawurlencode($state);
        }

        return config('sitesupply.spv.authorize_url').'?'.$query;
    }

    /** @return array{access_token: string, refresh_token: string, access_expires_at: Carbon, refresh_expires_at: Carbon} */
    public function exchangeCode(string $code): array
    {
        return $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri(), 'token_content_type' => 'jwt']);
    }

    /** ANAF rotește și tokenul de reîmprospătare: se salvează amândouă de fiecare dată. */
    public function refresh(string $refreshToken): array
    {
        return $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken, 'token_content_type' => 'jwt']);
    }

    /**
     * Facturile primite în ultimele N zile.
     *
     * @return list<array{id: string, kind: string, cif_emitent: ?string, created_at: ?Carbon}>
     */
    public function receivedMessages(string $accessToken, string $cif, int $days): array
    {
        $response = $this->api($accessToken)->get(config('sitesupply.spv.api_url').'/listaMesajeFactura', [
            'zile' => max(1, min(60, $days)), 'cif' => $cif, 'filtru' => 'P',
        ]);
        $this->failUnless($response);
        $json = $response->json() ?? [];

        if (! isset($json['mesaje'])) {
            $error = (string) ($json['eroare'] ?? '');
            if ($error === '' || stripos($error, 'nu exista mesaje') !== false) {
                return [];
            }
            throw new RuntimeException('ANAF: '.$error);
        }

        return collect($json['mesaje'])->map(fn (array $m) => [
            'id' => (string) ($m['id'] ?? ''),
            'kind' => (string) ($m['tip'] ?? ''),
            'cif_emitent' => preg_match('/cif_emitent\s*=\s*(\d+)/i', (string) ($m['detalii'] ?? ''), $x) ? $x[1] : null,
            'created_at' => isset($m['data_creare']) && preg_match('/^\d{12}$/', (string) $m['data_creare'])
                ? Carbon::createFromFormat('YmdHi', (string) $m['data_creare'], 'Europe/Bucharest') : null,
        ])->filter(fn ($m) => $m['id'] !== '')->values()->all();
    }

    /** Arhiva ZIP a unui mesaj (factura XML + semnătura). */
    public function download(string $accessToken, string $id): string
    {
        $response = $this->api($accessToken)->get(config('sitesupply.spv.api_url').'/descarcare', ['id' => $id]);
        $this->failUnless($response);
        $body = $response->body();
        if (! str_starts_with($body, "PK")) {
            $error = $response->json('eroare') ?? mb_substr(strip_tags($body), 0, 200);
            throw new RuntimeException('ANAF nu a trimis arhiva: '.$error);
        }

        return $body;
    }

    private function token(array $form): array
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(20)
                ->withBasicAuth((string) config('sitesupply.spv.client_id'), (string) config('sitesupply.spv.client_secret'))
                ->post(config('sitesupply.spv.token_url'), $form);
        } catch (\Throwable $e) {
            throw new RuntimeException('ANAF nu răspunde acum: '.$e->getMessage(), 0, $e);
        }
        if (! $response->successful() || ! $response->json('access_token')) {
            throw new RuntimeException('ANAF a refuzat autorizarea ('.$response->status().'): '.mb_substr((string) ($response->json('error_description') ?? $response->json('error') ?? $response->body()), 0, 200));
        }
        $access = (string) $response->json('access_token');

        return [
            'access_token' => $access,
            'refresh_token' => (string) ($response->json('refresh_token') ?: ''),
            'access_expires_at' => self::jwtExpiry($access) ?? now()->addSeconds((int) ($response->json('expires_in') ?: 90 * 86400)),
            'refresh_expires_at' => self::jwtExpiry((string) $response->json('refresh_token')) ?? now()->addDays(365),
        ];
    }

    private function api(string $accessToken)
    {
        return Http::withToken($accessToken)->timeout(30)->retry(2, 1500, throw: false);
    }

    private function failUnless($response): void
    {
        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('ANAF a refuzat accesul ('.$response->status().'): autorizarea a expirat sau certificatul nu are drept pe acest CUI. Reconectează SPV.');
        }
        if (! $response->successful()) {
            throw new RuntimeException('ANAF nu răspunde acum (cod '.$response->status().').');
        }
    }

    /** Data de expirare din JWT („exp”), fără a verifica semnătura (o verifică ANAF la fiecare apel). */
    public static function jwtExpiry(?string $jwt): ?Carbon
    {
        $parts = explode('.', (string) $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);

        return is_array($payload) && isset($payload['exp']) && is_numeric($payload['exp']) ? Carbon::createFromTimestamp((int) $payload['exp']) : null;
    }
}
