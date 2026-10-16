<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class RevisorReadOnlyMiddleware implements MiddlewareInterface
{
    private const READ_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    private const ALLOWED_POST_PATHS = [
        '/logout',
        '/reports/export',
    ];

    public function handle(Request $request, callable $next): mixed
    {
        $currentRole = (string) Session::get('role_slug', '');

        if ($currentRole !== 'revisor') {
            return $next($request);
        }

        if (in_array($request->method(), self::READ_METHODS, true)) {
            return $next($request);
        }

        if (in_array($request->path(), self::ALLOWED_POST_PATHS, true)) {
            return $next($request);
        }

        Response::abort(
            $request,
            403,
            'Schreibschutz aktiv: Die Rolle "IT-Revisor" verfügt ausschließlich über Lese- und Prüfberechtigungen.'
        );
    }
}