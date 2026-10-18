<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Services\SslCertificateService;

final class HttpsEnforcementMiddleware implements MiddlewareInterface
{
    public function __construct(
        private ?SslCertificateService $sslService = null
    ) {
    }

    public function handle(Request $request, callable $next): mixed
    {
        $sslService = $this->sslService ?? Container::getInstance()->get(SslCertificateService::class);
        $settings = $sslService->getSettings();

        $isSecure = $request->isSecure();

        // 1. HTTP zu HTTPS Weiterleitung erzwingen, falls aktiviert
        if ($settings->forceHttps && !$isSecure) {
            $host = $request->host();
            $uri = $request->uri();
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
