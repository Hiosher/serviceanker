<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\DemoMode;
use App\Core\Request;
use App\Core\Response;

/**
 * Globale Schutz-Middleware für den öffentlichen Demo-Modus (F-073).
 *
 * Sperrt bei `APP_DEMO_MODE=true` sämtliche schreibenden oder extern verbindenden
 * Requests auf Schnittstellen, Webhooks, Verzeichnisdienste (LDAP/SSO/SCIM),
 * E-Mail-Postfächer, externe CMDB-Connectoren, KI-/LLM-Backends, Markenidentität/
 * White-Labeling (Defacing-Schutz), SSL-, Wartungs- und Datenbank-Migrations-Endpunkte.
 * Leseansichten (GET) bleiben für die Evaluierung erreichbar.
 *
 * Im regulären Produktivbetrieb (`APP_DEMO_MODE=false`) ist die Middleware ein reiner No-Op.
 */
final class DemoModeRestrictionMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): mixed
    {
        if (!DemoMode::isEnabled()) {
            return $next($request);
        }

        if (DemoMode::isBlockedIntegrationRequest($request->method(), $request->path())) {
            Response::abort(
                $request,
                403,
                'Demo-Schreibschutz aktiv: Änderungen, Tests und Auslöser für Schnittstellen, Webhooks, Verzeichnisdienste (LDAP/SSO/SCIM), E-Mail-Postfächer, KI-Backends, Markenidentität/White-Labeling und kritische Systemaktionen sind in der öffentlichen Live-Demo deaktiviert.'
            );
        }

        return $next($request);
    }
}
