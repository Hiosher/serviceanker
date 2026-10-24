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
use App\Services\CsatService;
use App\Services\SslCertificateService;
use App\Services\SystemHealthService;
use Throwable;

final class SystemSettingsController
{
    public function __construct(
        private CsatService $csatService,
        private SslCertificateService $sslService,
        private ?SystemHealthService $systemHealthService = null
    ) {
        $this->systemHealthService = $systemHealthService ?? new SystemHealthService();
    }

    public function index(Request $request): void
    {
        $csatConfig   = $this->csatService->getSettings();
        $sslSettings  = $this->sslService->getSettings();
        $systemHealth = $this->systemHealthService->getSystemHealth();
        $activeTab    = (string) $request->query('tab', 'system');
        $migrationService = new \App\Services\DatabaseMigrationService();

        View::render('admin/settings/index', [
            'pageTitle'        => 'Systemeinstellungen & Komponenten-Status – ServiceAnker',
            'config'           => $csatConfig,
            'sslSettings'      => $sslSettings,
            'systemHealth'     => $systemHealth,
            'activeTab'        => in_array($activeTab, ['system', 'ssl', 'csat', 'database'], true) ? $activeTab : 'system',
            'dbInfo'           => [
                'driver'           => \App\Core\Database::getDriver(),
                'host'             => (string) \App\Core\Env::get('DB_HOST', '127.0.0.1'),
                'port'             => (string) \App\Core\Env::get('DB_PORT', '3306'),
                'database'         => (string) \App\Core\Env::get('DB_DATABASE', 'serviceanker'),
                'username'         => (string) \App\Core\Env::get('DB_USERNAME', 'serviceanker_user'),
                'maintenance_mode' => $migrationService->isMaintenanceMode(),
                'tables'           => $migrationService->getTableTransferOrder(),
            ],
        ]);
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
        if ($certFile !== null && $certFile->isValid() && file_exists($certFile->tmpPath)) {
            $certPem = (string) file_get_contents($certFile->tmpPath);
        }
        if (trim($certPem) === '') {
            $certPem = (string) $request->input('cert_text', '');
        }

        // Privater Schlüssel: Datei-Upload oder Text-Eingabe
        $keyPem = '';
        $keyFile = $request->file('key_file');
        if ($keyFile !== null && $keyFile->isValid() && file_exists($keyFile->tmpPath)) {
            $keyPem = (string) file_get_contents($keyFile->tmpPath);
        }
        if (trim($keyPem) === '') {
            $keyPem = (string) $request->input('key_text', '');
        }

        // Optionale Kette: Datei-Upload oder Text-Eingabe
        $chainPem = null;
        $chainFile = $request->file('chain_file');
        if ($chainFile !== null && $chainFile->isValid() && file_exists($chainFile->tmpPath)) {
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
}
