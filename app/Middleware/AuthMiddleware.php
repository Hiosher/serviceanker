<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class AuthMiddleware implements MiddlewareInterface
{
    public const INTENDED_URL_SESSION_KEY = 'intended_url';

    public function handle(Request $request, callable $next): mixed
    {
        if (!Session::has('user_id')) {
            if ($request->wantsJson()) {
                Response::abort($request, 401, 'Sitzung abgelaufen. Bitte neu anmelden.');
            }

            self::rememberIntendedUrl($request);
            Response::redirect('/login');
        }

        return $next($request);
    }

    /**
     * Speichert die aufgerufene URI für eine spätere Weiterleitung nach erfolgreichem Login.
     * Nur GET-Anfragen (keine API-/Zustandsänderungen) und sichere relative Zielpfade werden gemerkt.
     */
    public static function rememberIntendedUrl(Request $request): void
    {
        if ($request->method() !== 'GET' || $request->wantsJson()) {
            return;
        }

        $uri = $request->uri();
        if (self::isSafeRedirectUrl($uri)) {
            Session::set(self::INTENDED_URL_SESSION_KEY, $uri);
        }
    }

    /**
     * Liest die gemerkte Ziel-URL atomar aus der Session, entfernt sie und validiert sie gegen Open-Redirects.
     */
    public static function consumeIntendedUrl(string $default = '/'): string
    {
        $url = Session::get(self::INTENDED_URL_SESSION_KEY);
        Session::remove(self::INTENDED_URL_SESSION_KEY);

        if (is_string($url) && self::isSafeRedirectUrl($url)) {
            return $url;
        }

        return $default;
    }

    /**
     * Prüft, ob eine URL ein sicherer, anwendungs-interner relativer Pfad ist (Schutz vor CWE-601 Open Redirect).
     */
    public static function isSafeRedirectUrl(string $url): bool
    {
        $url = trim($url);

        // Mindestlänge & Maximallänge (verhindert Puffer-Anomalien und leere Werte)
        if ($url === '' || strlen($url) > 2048) {
            return false;
        }

        // Header Injection / CR-LF Splitting Schutz
        if (strpbrk($url, "\r\n\0") !== false) {
            return false;
        }

        // Muss zwingend mit führendem Slash beginnen (relativer interner Pfad)
        if (!str_starts_with($url, '/')) {
            return false;
        }

        // Verbiete protokoll-relative URLs wie "//evil.com" oder "/\evil.com"
        if (str_starts_with($url, '//') || str_starts_with($url, '/\\') || str_starts_with($url, '/%5c') || str_starts_with($url, '/%5C')) {
            return false;
        }

        // Parse URL Struktur
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }

        // Kein Schema (http, https, javascript, data etc.) und kein Host erlaubt
        if (isset($parts['scheme']) || isset($parts['host'])) {
            return false;
        }

        // Keine Weiterleitungen auf Auth- / Abmelde-Routen
        $path = rtrim($parts['path'] ?? '', '/');
        $lowerPath = strtolower($path);
        if ($lowerPath === '/login' || $lowerPath === '/logout' || str_starts_with($lowerPath, '/auth/')) {
            return false;
        }

        return true;
    }
}
