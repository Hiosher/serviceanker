<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\SaveHttpsEnforcementDto;
use App\DTOs\SaveSslCertificateDto;
use App\Exceptions\ValidationException;
use App\Services\AuditLoggerService;
use App\Services\CsatService;
use App\Services\MaintenanceModeService;
use App\Services\SslCertificateService;
use App\Services\SystemHealthService;
use Throwable;

final class SystemSettingsController
{
    private MaintenanceModeService $maintenanceService;

    public function __construct(
        private CsatService $csatService,
        private SslCertificateService $sslService,
        private ?SystemHealthService $systemHealthService = null,
        ?MaintenanceModeService $maintenanceService = null,
        ?AuditLoggerService $auditLogger = null
    ) {
        $this->systemHealthService = $systemHealthService ?? new SystemHealthService();
        $this->maintenanceService  = $maintenanceService ?? new MaintenanceModeService(null, $auditLogger);
    }

    public function index(Request $request): void
    {
        $userId            = (int) Session::get('user_id', 0);
        $csatConfig        = $this->csatService->getSettings();
        $sslSettings       = $this->sslService->getSettings();
        $systemHealth      = $this->systemHealthService->getSystemHealth();
        $maintenanceStatus = $this->maintenanceService->getReadinessStatus($userId);
        $activeTab         = (string) $request->query('tab', 'system');
        $migrationService  = new \App\Services\DatabaseMigrationService();

        $techDocPath = dirname(__DIR__, 3) . '/docs/TECHNICAL_DOCUMENTATION.md';
        $techDocContent = file_exists($techDocPath) ? (string) file_get_contents($techDocPath) : '';
        $techDocHtml = \App\Core\MarkdownHelper::render($techDocContent);

        View::render('admin/settings/index', [
            'pageTitle'         => 'Systemeinstellungen & Komponenten-Status – ServiceAnker',
            'config'            => $csatConfig,
            'sslSettings'       => $sslSettings,
            'systemHealth'      => $systemHealth,
            'maintenanceStatus' => $maintenanceStatus,
            'activeTab'         => in_array($activeTab, ['system', 'maintenance', 'ssl', 'csat', 'database', 'documentation'], true) ? $activeTab : 'system',
            'dbInfo'            => $migrationService->getMaskedActiveDatabaseInfo(),
            'techDocHtml'       => $techDocHtml,
            'techDocSize'       => strlen($techDocContent),
        ]);
    }

    public function toggleMaintenance(Request $request): void
    {
        $userId      = (int) Session::get('user_id', 0);
        $currentUser = (array) Session::get('user', []);
        $actorName   = (string) ($currentUser['full_name'] ?? $currentUser['username'] ?? 'Administrator');
        $action      = (string) $request->input('action', '');

        try {
            if ($action === 'enable' || ($action === '' && !$this->maintenanceService->isActive())) {
                $this->maintenanceService->enable(
                    actorUserId: $userId,
                    actorName:   $actorName,
                    reason:      'Planmäßige Systemwartung',
                    ipAddress:   $request->ip(),
                    userAgent:   $request->userAgent(),
                );
                Session::flash('success', 'Wartungsmodus aktiviert (/storage/maintenance.flag gesetzt). Bitte warten Sie die Ruhe-Prüfung ab, bevor Sie Wartungsarbeiten starten.');
            } else {
                $this->maintenanceService->disable(
                    actorUserId: $userId,
                    ipAddress:   $request->ip(),
                    userAgent:   $request->userAgent(),
                );
                Session::flash('success', 'Wartungsmodus beendet (/storage/maintenance.flag entfernt). Das System befindet sich wieder im regulären Normalbetrieb.');
            }
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Umschalten des Wartungsmodus: ' . $e->getMessage());
        }

        Response::redirect('/admin/settings?tab=maintenance');
    }

    public function saveCsat(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $dto = new CsatConfigurationDto(
            enabled:           (bool) $request->input('csat_enabled', false),
            tokenValidityDays: (int) $request->input('token_validity_days', 7),
            cooldownDays:      (int) $request->input('cooldown_days', 14),
            defaultSampleRate: (int) $request->input('default_sample_rate', 100),
        );

        try {
            $this->csatService->saveSettings(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', 'Die globalen CSAT-Systemeinstellungen wurden erfolgreich gespeichert.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern der CSAT-Einstellungen: ' . $e->getMessage());
        }

        Response::redirect('/admin/settings?tab=csat');
    }

    public function saveCertificate(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        // Zertifikat: Datei-Upload oder Text-Eingabe
        $certPem = '';
        $certFile = $request->file('cert_file');
        if ($certFile !== null && $certFile->isValidUpload() && file_exists($certFile->tmpPath)) {
            $certPem = (string) file_get_contents($certFile->tmpPath);
        }
        if (trim($certPem) === '') {
            $certPem = (string) $request->input('cert_text', '');
        }

        // Privater Schlüssel: Datei-Upload oder Text-Eingabe
        $keyPem = '';
        $keyFile = $request->file('key_file');
        if ($keyFile !== null && $keyFile->isValidUpload() && file_exists($keyFile->tmpPath)) {
            $keyPem = (string) file_get_contents($keyFile->tmpPath);
        }
        if (trim($keyPem) === '') {
            $keyPem = (string) $request->input('key_text', '');
        }

        // Optionale Kette: Datei-Upload oder Text-Eingabe
        $chainPem = null;
        $chainFile = $request->file('chain_file');
        if ($chainFile !== null && $chainFile->isValidUpload() && file_exists($chainFile->tmpPath)) {
            $chainPem = (string) file_get_contents($chainFile->tmpPath);
        }
        if (empty($chainPem)) {
            $chainText = (string) $request->input('chain_text', '');
            if (trim($chainText) !== '') {
                $chainPem = $chainText;
            }
        }

        $passphrase = (string) $request->input('passphrase', '');

        $dto = new SaveSslCertificateDto(
            certificatePem: $certPem,
            privateKeyPem:  $keyPem,
            chainPem:       $chainPem,
            passphrase:     $passphrase !== '' ? $passphrase : null,
        );

        try {
            $details = $this->sslService->saveCertificate(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            $cn = $details->commonName ?? 'Zertifikat';
            Session::flash('success', "Das SSL/TLS-Zertifikat für \"{$cn}\" wurde erfolgreich installiert und kryptografisch validiert.");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Installieren des SSL-Zertifikats: ' . $e->getMessage());
        }

        Response::redirect('/admin/settings?tab=ssl');
    }

    public function deleteCertificate(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->sslService->removeCertificate(
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', 'Das SSL/TLS-Zertifikat wurde erfolgreich entfernt. Die HTTPS-Erzwingung wurde sicherheitshalber deaktiviert.');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Entfernen des Zertifikats: ' . $e->getMessage());
        }

        Response::redirect('/admin/settings?tab=ssl');
    }

    public function saveHttpsEnforcement(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $dto = new SaveHttpsEnforcementDto(
            forceHttps:            (bool) $request->input('force_https', false),
            hstsEnabled:           (bool) $request->input('hsts_enabled', false),
            hstsMaxAge:            (int) $request->input('hsts_max_age', 31536000),
            hstsIncludeSubdomains: (bool) $request->input('hsts_include_subdomains', false),
            hstsPreload:           (bool) $request->input('hsts_preload', false),
        );

        try {
            $this->sslService->saveEnforcementSettings(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', 'Die HTTPS- und HSTS-Einstellungen wurden erfolgreich aktualisiert.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern der HTTPS-Einstellungen: ' . $e->getMessage());
        }

        Response::redirect('/admin/settings?tab=ssl');
    }

    /**
     * Zeigt die vollständige technische Dokumentation in einer fokussierten Lese- und Druckansicht an.
     */
    public function documentation(Request $request): void
    {
        $techDocPath = dirname(__DIR__, 3) . '/docs/TECHNICAL_DOCUMENTATION.md';
        if (!file_exists($techDocPath)) {
            Session::flash('error', 'Die technische Dokumentation (docs/TECHNICAL_DOCUMENTATION.md) wurde nicht gefunden.');
            Response::redirect('/admin/settings');
            return;
        }

        $rawMarkdown = (string) file_get_contents($techDocPath);
        $htmlContent = \App\Core\MarkdownHelper::render($rawMarkdown);

        View::render('admin/settings/documentation', [
            'pageTitle'   => 'Technische Dokumentation & Architektur – ServiceAnker',
            'htmlContent' => $htmlContent,
            'rawMarkdown' => $rawMarkdown,
            'docSize'     => strlen($rawMarkdown),
        ]);
    }
}
