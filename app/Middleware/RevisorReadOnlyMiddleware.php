<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

final class RevisorReadOnlyMiddleware implements MiddlewareInterface
{
    private const READ_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    private const ALLOWED_EXACT_POST_PATHS = [
        '/logout',
        '/reports/export',
        '/profile/password',
        '/profile/mfa/enable',
        '/profile/mfa/disable',
        '/profile/mfa/recovery-codes',
        '/profile/notifications',
        '/tickets/incident',
        '/tickets/request',
        '/irm/request',
        '/data/export/download',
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

        $path = $request->path();

        if (in_array($path, self::ALLOWED_EXACT_POST_PATHS, true)) {
            return $next($request);
        }

        // Erlaube dynamische Mitarbeiter- und Genehmigungspfade (Kommentare zu Tickets, Freigaben, Feedback)
        if (
            preg_match('#^/tickets/\d+/comments$#', $path) === 1
            || preg_match('#^/tickets/\d+/approvals/decide$#', $path) === 1
            || preg_match('#^/feedback/[a-zA-Z0-9_-]+$#', $path) === 1
        ) {
            return $next($request);
        }

        Response::abort(
            $request,
            403,
            'Schreibschutz aktiv: Die Rolle "IT-Revisor" verfügt über Lese- und Prüfberechtigungen sowie persönliche Self-Service- und Genehmigungsfunktionen. Operative IT-Änderungen und Bearbeiter-Aktionen sind nicht zulässig.'
        );
    }
}