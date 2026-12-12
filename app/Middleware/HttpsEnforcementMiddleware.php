<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Container;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Services\SslCertificateService;

final class HttpsEnforcementMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ?SslCertificateService $sslService = null
    ) {
    }

    private const DEV_OR_TEST_ENVIRONMENTS = ['local', 'dev', 'development', 'testing'];

    private function resolveSafeRedirectHost(Request $request): string
    {
        $configuredAppUrl = trim((string) Env::get('APP_URL', ''));
        $appEnv = strtolower(trim((string) Env::get('APP_ENV', 'production')));
        $isDevOrTest = in_array($appEnv, self::DEV_OR_TEST_ENVIRONMENTS, true);

        $appHost = parse_url($configuredAppUrl, PHP_URL_HOST);
        $appPort = parse_url($configuredAppUrl, PHP_URL_PORT);
        $canonicalAppHost = (is_string($appHost) && $appHost !== '')
            ? ($appPort !== null && !in_array((int) $appPort, [80, 443, 8080], true) ? "{$appHost}:{$appPort}" : $appHost)
            : null;

        $host = $request->host();
        if (str_contains($host, ':')) {
            [$hostOnly, $portPart] = explode(':', $host, 2);
            if (in_array($portPart, ['80', '8080'], true)) {
                $host = $hostOnly;
            }
        }

        $trustedHosts = trim((string) Env::get('TRUSTED_HOSTS', ''));
        if ($trustedHosts !== '') {
            $hostWithoutPort = strtolower(explode(':', $host, 2)[0]);
            $allowed = array_values(array_filter(array_map(
                static fn(string $h): string => strtolower(trim($h)),
                explode(',', $trustedHosts)
            )));
            if (in_array($hostWithoutPort, $allowed, true) || in_array(strtolower($host), $allowed, true)) {
                return $host;
            }
            if ($canonicalAppHost !== null) {
                return $canonicalAppHost;
            }
            return $allowed[0] ?? 'localhost';
        }

        // Fail-Closed außerhalb von Dev/Test: niemals unvalidierten Host-Header in HTTP-301-Redirects reflektieren (MED-11)
        if (!$isDevOrTest) {
            return $canonicalAppHost ?? 'localhost';
        }

        return $host;
    }

    public function handle(Request $request, callable $next): mixed
    {
        try {
            $sslService = $this->sslService ?? Container::getInstance()->get(SslCertificateService::class);
            $settings = $sslService->getSettings();
        } catch (\Throwable) {
            return $next($request);
        }

        $isSecure = $request->isSecure();

        // 1. HTTP zu HTTPS Weiterleitung erzwingen, falls aktiviert
        if ($settings->forceHttps && !$isSecure) {
            $host = $this->resolveSafeRedirectHost($request);
            $uri = $request->uri();
            if (!str_starts_with($uri, '/') || str_starts_with($uri, '//')) {
                $uri = '/';
            }
            $targetUrl = 'https://' . $host . $uri;

            Response::redirect($targetUrl, 301);
        }

        // 2. HTTP Strict Transport Security (HSTS) Header setzen wenn Verbindung verschlüsselt ist
        if ($isSecure && $settings->hstsEnabled) {
            $hsts = 'max-age=' . $settings->hstsMaxAge;
            if ($settings->hstsIncludeSubdomains) {
                $hsts .= '; includeSubDomains';
            }
            if ($settings->hstsPreload) {
                $hsts .= '; preload';
            }

            if (!headers_sent()) {
                header('Strict-Transport-Security: ' . $hsts);
            }
        }

        return $next($request);
    }
}
