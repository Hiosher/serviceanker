<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\ProcessLock;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

final class MaintenanceModeMiddleware implements MiddlewareInterface
{
    private const ALLOWED_EXACT_PATHS = [
        '/login',
        '/logout',
        '/status',
        '/locale',
        '/appearance/custom-scheme.css',
        '/assets/css/custom-scheme.css',
        '/appearance/brand-logo-light',
        '/appearance/brand-logo-dark',
        '/appearance/favicon',
    ];

    private string $flagFile;

    public function __construct(?string $flagFile = null)
    {
        $baseDir = dirname(__DIR__, 2);
        $this->flagFile = $flagFile ?? ($baseDir . '/storage/maintenance.flag');
    }

    public function isAllowed(Request $request): bool
    {
        $isMaintenance = file_exists($this->flagFile);
        if (!$isMaintenance) {
            $alt = dirname($this->flagFile, 2) . '/app/storage/maintenance.flag';
            if (file_exists($alt)) {
                $isMaintenance = true;
            }
        }

        if (!$isMaintenance) {
            return true;
        }

        // Selbstheilung nach unsauberem Abbruch eines Demo-Resets VOR der ersten DB-Änderung (phase=pre_db)
        $recovered = ProcessLock::inspectOrRecoverOrphanedDemoMaintenanceFlag(dirname($this->flagFile, 2));
        if ($recovered['action'] === 'auto_removed') {
            return true;
        }

        // 1. Admin oder Benutzer mit system.settings-Berechtigung darf während Wartung weiterarbeiten
        if (Session::get('role_slug') === 'admin' || Session::hasPermission('system.settings')) {
            return true;
        }

        $path = $request->path();

        // 2. Erlaubte administrative Pfade während Wartung / Migration
        if (in_array($path, self::ALLOWED_EXACT_PATHS, true)) {
            return true;
        }

        // MFA-Verifikation für laufenden Admin-Login sowie OIDC-Login-Flow während Wartung zulassen (SA-M04)
        if ($path === '/auth/mfa' && Session::has('mfa_pending_user_id')) {
            return true;
        }
        if ($path === '/auth/oidc/redirect' || $path === '/auth/oidc/callback') {
            return true;
        }

        // Im öffentlichen Demo-Modus muss der Token-geschützte Demo-Reset auch bei gesetztem Flag erreichbar bleiben (Self-Healing)
        if ($path === '/api/demo/reset' && \App\Core\DemoMode::isEnabled()) {
            return true;
        }

        if (
            str_starts_with($path, '/api/admin/database')
            || str_starts_with($path, '/api/admin/maintenance')
            || str_starts_with($path, '/admin/settings')
            || str_starts_with($path, '/i18n/')
        ) {
            return true;
        }

        return false;
    }

    public function handle(Request $request, callable $next): mixed
    {
        if ($this->isAllowed($request)) {
            return $next($request);
        }

        // 3. Alle anderen Rollen (Agent, Teamlead, Requester) erhalten Wartungsbildschirm
        if ($request->wantsJson()) {
            Response::json([
                'success' => false,
                'status'  => 'maintenance',
                'message' => \App\Core\Translator::trans('errors.maintenance.json_message'),
            ], 503);
        }

        // Details auslesen
        $details = null;
        $targetFile = file_exists($this->flagFile) ? $this->flagFile : (dirname($this->flagFile, 2) . '/app/storage/maintenance.flag');
        if (file_exists($targetFile)) {
            $raw = @file_get_contents($targetFile);
            if ($raw) {
                $details = json_decode($raw, true);
            }
        }

        if (!headers_sent()) {
            header('Retry-After: 300');
        }

        $brandName = \App\Services\BrandingService::resolveCurrentAppName();
        View::render('maintenance', [
            'pageTitle' => \App\Core\Translator::trans('errors.maintenance.page_title') . ' – ' . $brandName,
            'details'   => $details,
        ], 'layouts/guest', 503);
        exit;
    }
}
