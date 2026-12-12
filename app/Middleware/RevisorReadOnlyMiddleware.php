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
        '/locale',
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
        '/profile/deputies',
    ];

    public function handle(Request $request, callable $next): mixed
    {
        self::enforce($request);

        return $next($request);
    }

    /**
     * Erzwingt den Revisor-Schreibschutz gegen die aktuell in der Session synchronisierte Rolle.
     * Wird sowohl global als auch unmittelbar nach der Live-DB-Revalidierung in AuthMiddleware aufgerufen (MED-01).
     */
    public static function enforce(Request $request): void
    {
        $currentRole = (string) Session::get('role_slug', '');
        $baseRole = (string) Session::get('base_role', '');

        if ($currentRole !== 'revisor' && $baseRole !== 'revisor') {
            return;
        }

        if (in_array($request->method(), self::READ_METHODS, true)) {
            return;
        }

        $path = $request->path();

        if (in_array($path, self::ALLOWED_EXACT_POST_PATHS, true)) {
            return;
        }

        // Im öffentlichen Demo-Modus (F-073) darf der Revisor über den Demo-Banner die Demo-Rolle wechseln;
        // zudem bleibt der Token-geschützte Demo-Reset-Endpunkt unabhängig von einer etwaigen Revisor-Session erreichbar.
        if (($path === '/demo/switch-role' || $path === '/api/demo/reset') && \App\Core\DemoMode::isEnabled()) {
            return;
        }

        // Erlaube dynamische Mitarbeiter- und Genehmigungspfade (Kommentare zu Tickets, Freigaben, Feedback, Stellvertreter, persönliche UI-Präferenzen)
        if (
            preg_match('#^/tickets/\d+/comments$#', $path) === 1
            || preg_match('#^/tickets/\d+/approvals/decide$#', $path) === 1
            || preg_match('#^/tickets/\d+/collaborations/\d+/complete$#', $path) === 1
            || preg_match('#^/feedback/[a-zA-Z0-9_-]+$#', $path) === 1
            || preg_match('#^/profile/deputies/\d+/(?:toggle|delete)$#', $path) === 1
            || preg_match('#^/api/ui-preferences/tables/[a-z0-9_-]+(?:/reset)?$#', $path) === 1
        ) {
            return;
        }

        Response::abort(
            $request,
            403,
            'Schreibschutz aktiv: Die Rolle "IT-Revisor" verfügt über Lese- und Prüfberechtigungen sowie persönliche Self-Service- und Genehmigungsfunktionen. Operative IT-Änderungen und Bearbeiter-Aktionen sind nicht zulässig.'
        );
    }
}