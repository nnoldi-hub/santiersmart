<?php

namespace App\Modules\Billing\Http;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vitrina pe domeniul principal (SITESUPPLY_MARKETING_HOST, ex. santiersmart.ro).
 *
 *  - „/”                         → pagina de prezentare (/prezentare → „/”)
 *  - /termeni, /confidentialitate → rămân aici
 *  - /inregistrare               → aplicația (APP_URL)
 *  - orice altă adresă           → SITESUPPLY_LEGACY_URL (instalarea mutată de pe domeniu), păstrând calea:
 *                                  linkurile vechi din emailuri, favoritele și aplicația de pe telefon merg mai departe
 *  - www.                        → fără www.
 *
 * Middleware global (rulează înaintea rutelor); fără înscriere pornită sau pe alt domeniu nu face nimic.
 */
final class MarketingHost
{
    /** @return array{0: string, 1: string}|array{} */
    public static function hosts(): array
    {
        $host = strtolower(trim((string) config('sitesupply.saas.marketing_host')));
        $host = (string) preg_replace(['~^https?://~', '~[/:].*$~', '~^www\.~'], '', $host);

        return $host === '' ? [] : [$host, 'www.'.$host];
    }

    /** Adresa vitrinei, dacă există (ex. https://santiersmart.ro). */
    public static function url(): ?string
    {
        $hosts = self::hosts();

        return $hosts && config('sitesupply.saas.signup') ? 'https://'.$hosts[0] : null;
    }

    public static function isMarketing(Request $request): bool
    {
        return self::url() !== null && in_array(strtolower($request->getHost()), self::hosts(), true);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isMarketing($request)) {
            return $next($request);
        }

        $hosts = self::hosts();
        $uri = $request->getRequestUri();
        // 308 păstrează metoda (un formular trimis dintr-un tab vechi nu se transformă în GET)
        $status = in_array($request->getMethod(), ['GET', 'HEAD'], true) ? 301 : 308;

        if (strtolower($request->getHost()) === $hosts[1]) {
            return new RedirectResponse('https://'.$hosts[0].$uri, $status);
        }

        $path = trim($request->path(), '/');
        if ($path === '') {
            return response()->view('billing::landing', \App\Modules\Billing\Support\Landing::data());
        }
        // adresa veche a prezentării (de pe app.… sau trimisă cuiva) → rădăcina vitrinei
        if ($path === 'prezentare') {
            $query = $request->getQueryString();

            return new RedirectResponse('https://'.$hosts[0].'/'.($query ? '?'.$query : ''), 301);
        }
        if (in_array($path, ['termeni', 'confidentialitate', 'robots.txt', 'sitemap.xml'], true)) {
            return $next($request);
        }

        $app = rtrim((string) config('app.url'), '/');
        $target = in_array($path, ['inregistrare', 'register', 'signup'], true) ? $app : (rtrim((string) config('sitesupply.saas.legacy_url'), '/') ?: $app);

        if (in_array($path, ['register', 'signup'], true)) {
            $uri = '/inregistrare';
        }

        return new RedirectResponse($target.$uri, $status);
    }
}
