<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class CsrfMiddleware implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request, callable $next): mixed
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return $next($request);
        }

        // Externe REST-APIs mit API-Schlüssel-, HMAC- oder Bearer-Authentifizierung sind von CSRF befreit
        if (
            str_starts_with($request->path(), '/api/v1/')
            || str_starts_with($request->path(), '/api/scim/')
            || $request->path() === '/api/cmdb/external/webhook'
            || $request->path() === '/api/demo/reset'
        ) {
            return $next($request);
        }

        $sessionToken = (string) Session::get('csrf_token', '');
        $submittedToken = (string) (
            $request->header('X-CSRF-Token')
            ?? $request->input('_csrf_token')
            ?? $request->input('csrf_token', '')
        );

        if ($sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
            Response::abort($request, 419, 'Ungültiges oder abgelaufenes Sicherheits-Token (CSRF).');
        }

        return $next($request);
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars(Session::getCsrfToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
    }
}