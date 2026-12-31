<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\LocaleFormatter;
use App\Core\ProcessLock;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\Services\MaintenanceModeService;
use DateTimeImmutable;
use DateTimeZone;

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

        // SA-AUD-L06: Kein pauschales /admin/settings-Präfix für Nicht-Admins (schützt /admin/settings/positions*
        // während Wartung; Admins & system.settings-Inhaber passieren bereits oben in Schritt 1).
        if (
            str_starts_with($path, '/api/admin/database')
            || str_starts_with($path, '/api/admin/maintenance')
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

        // Details & optionales voraussichtliches Wartungsende auslesen (F-120)
        $details = $this->readFlagDetails();
        $meta    = $this->buildResponseMetadata($details);

        if (!headers_sent()) {
            header('Retry-After: ' . $meta['retry_after_seconds']);
        }

        // 3. Alle anderen Rollen (Agent, Teamlead, Requester) erhalten Wartungsbildschirm
        if ($request->wantsJson()) {
            $payload = [
                'success' => false,
                'status'  => 'maintenance',
                'message' => $meta['json_message'],
            ];
            if ($meta['expected_end_at'] !== null) {
                $payload['expected_end_at'] = $meta['expected_end_at'];
            }
            Response::json($payload, 503);
        }

        $brandName = \App\Services\BrandingService::resolveCurrentAppName();
        View::render('maintenance', [
            'pageTitle'            => Translator::trans('errors.maintenance.page_title') . ' – ' . $brandName,
            'details'              => $details,
            'expectedEndFormatted' => $meta['expected_end_formatted'],
            'isExpectedEndOverdue' => $meta['is_expected_end_overdue'],
            'retryAfterSeconds'    => $meta['retry_after_seconds'],
        ], 'layouts/guest', 503);
        exit;
    }

    /**
     * Liest die JSON-Metadaten der aktiven Flag-Datei aus.
     *
     * @return array<string, mixed>|null
     */
    public function readFlagDetails(): ?array
    {
        $targetFile = file_exists($this->flagFile)
            ? $this->flagFile
            : (dirname($this->flagFile, 2) . '/app/storage/maintenance.flag');

        if (!file_exists($targetFile)) {
            return null;
        }

        $raw = @file_get_contents($targetFile);
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Berechnet Wartungsseiten-, JSON- und Retry-After-Metadaten anhand von `expected_end_at` (F-120).
     *
     * @param array<string, mixed>|null $details
     * @return array{
     *     expected_end_at: ?string,
     *     expected_end_formatted: ?string,
     *     is_expected_end_overdue: bool,
     *     retry_after_seconds: int,
     *     json_message: string
     * }
     */
    public function buildResponseMetadata(
        ?array $details,
        ?DateTimeImmutable $nowUtc = null,
        ?string $locale = null
    ): array {
        $utcTz          = new DateTimeZone('UTC');
        $referenceNow   = ($nowUtc ?? new DateTimeImmutable('now', $utcTz))->setTimezone($utcTz);
        $expectedEndUtc = MaintenanceModeService::parseStoredExpectedEndAt($details['expected_end_at'] ?? null);
        $isOverdue      = $expectedEndUtc !== null && $expectedEndUtc <= $referenceNow;
        $formatted      = $expectedEndUtc !== null
            ? LocaleFormatter::formatDateTime($expectedEndUtc, false, '', $locale)
            : null;
        $retryAfter     = MaintenanceModeService::computeRetryAfterSeconds($expectedEndUtc, $referenceNow);

        if ($formatted !== null && !$isOverdue) {
            $jsonMessage = Translator::trans('errors.maintenance.json_message_until', ['datetime' => $formatted], $locale);
        } elseif ($formatted !== null && $isOverdue) {
            $jsonMessage = Translator::trans('errors.maintenance.json_message_overdue', ['datetime' => $formatted], $locale);
        } else {
            $jsonMessage = Translator::trans('errors.maintenance.json_message', [], $locale);
        }

        return [
            'expected_end_at'         => $expectedEndUtc?->format('Y-m-d\TH:i:s\Z'),
            'expected_end_formatted'  => $formatted,
            'is_expected_end_overdue' => $isOverdue,
            'retry_after_seconds'     => $retryAfter,
            'json_message'            => $jsonMessage,
        ];
    }
}
