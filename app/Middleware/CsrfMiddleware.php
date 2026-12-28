<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class CsrfMiddleware implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * Öffentliche Einstiegs-/Gast-Formulare, die nach einer Cross-Site-Navigation (`SameSite=Strict` hält
     * ein ggf. noch vorhandenes `SERVICEANKER_SID` beim initialen `GET` zurück) beim anschließenden
     * Same-Site-`POST` ein gültiges signiertes `SERVICEANKER_GCSRF`-Double-Submit-Cookie mitführen können.
     *
     * @var list<string>
     */
    private const GUEST_CSRF_FALLBACK_EXACT_PATHS = [
        '/login',
        '/demo/login',
        '/locale',
        '/password-reset',
        '/status/subscribe',
    ];

    public function handle(Request $request, callable $next): mixed
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return $next($request);
        }

        $path = $request->path();

        // Externe REST-APIs mit API-Schlüssel-, HMAC- oder Bearer-Authentifizierung sind von CSRF befreit
        if (
            str_starts_with($path, '/api/v1/')
            || str_starts_with($path, '/api/scim/')
            || $path === '/api/cmdb/external/webhook'
            || $path === '/api/demo/reset'
        ) {
            return $next($request);
        }

        $submittedToken = (string) (
            $request->header('X-CSRF-Token')
            ?? $request->input('_csrf_token')
            ?? $request->input('csrf_token', '')
        );

        $allowGuestFallback = self::allowsGuestCsrfFallback($path);
        if (!Session::verifyCsrfToken($submittedToken, null, $allowGuestFallback)) {
            Response::abort($request, 419, 'Ungültiges oder abgelaufenes Sicherheits-Token (CSRF).');
        }

        return $next($request);
    }

    public static function allowsGuestCsrfFallback(string $path): bool
    {
        return in_array($path, self::GUEST_CSRF_FALLBACK_EXACT_PATHS, true)
            || str_starts_with($path, '/password-reset/')
            || str_starts_with($path, '/feedback/');
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars(Session::getCsrfToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
    }
}