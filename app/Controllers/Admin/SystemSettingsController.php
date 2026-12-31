<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\DemoMode;
use App\Core\LocaleContext;
use App\Core\LocaleFormatter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\CustomModePaletteDto;
use App\DTOs\Documentation\SaveDocumentationVisibilityDto;
use App\DTOs\EnableMaintenanceModeDto;
use App\DTOs\Module\RequestModuleStateChangeDto;
use App\DTOs\Module\ReviewModuleStateChangeDto;
use App\DTOs\Procurement\SaveProcurementPdfSettingsDto;
use App\DTOs\SaveAppearanceSettingsDto;
use App\DTOs\SaveBrandingSettingsDto;
use App\DTOs\SaveHttpsEnforcementDto;
use App\DTOs\SaveSslCertificateDto;
use App\DTOs\TicketAutoCloseConfigDto;
use App\DTOs\TicketAutoClosePreviewDto;
use App\DTOs\TicketFollowUpConfigDto;
use App\DTOs\TicketStateMachineConfigDto;
use App\DTOs\UpdateLocalizationSettingsDto;
use App\DTOs\UpdateMaintenanceScheduleDto;
use App\Enums\BrandLogoDisplayMode;
use App\Enums\ColorScheme;
use App\Enums\DarkModeMood;
use App\Enums\DeploymentEnvironment;
use App\Enums\ModuleRequestStatus;
use App\Enums\StateMachineMode;
use App\Enums\SystemModule;
use App\Enums\TicketType;
use App\Exceptions\ValidationException;
use App\Repositories\IrmRepository;
use App\Services\AppProcurementPdfService;
use App\Services\AuditLoggerService;
use App\Services\BrandingService;
use App\Services\ColorSchemeService;
use App\Services\CsatService;
use App\Services\DatabaseGrantGeneratorService;
use App\Services\DocumentationLocaleService;
use App\Services\DocumentationVisibilityService;
use App\Services\LocaleService;
use App\Services\MaintenanceModeService;
use App\Services\ModuleManagementService;
use App\Services\SslCertificateService;
use App\Services\SystemHealthService;
use App\Services\SystemLogService;
use App\Services\TicketAutoCloseService;
use App\Services\TicketFollowUpService;
use App\Services\TicketStateMachine;
use DomainException;
use Throwable;

final class SystemSettingsController
{
    private MaintenanceModeService $maintenanceService;
    private ModuleManagementService $moduleService;
    private TicketStateMachine $ticketStateMachine;
    private TicketAutoCloseService $ticketAutoCloseService;
    private TicketFollowUpService $ticketFollowUpService;
    private AppProcurementPdfService $procurementPdfService;
    private ColorSchemeService $colorSchemeService;
    private BrandingService $brandingService;
    private DocumentationVisibilityService $documentationVisibilityService;
    private LocaleService $localeService;
    private SystemLogService $systemLogService;
    private ?IrmRepository $irmRepository;

    public function __construct(
        private ?CsatService $csatService = null,
        private ?SslCertificateService $sslService = null,
        private ?SystemHealthService $systemHealthService = null,
        ?MaintenanceModeService $maintenanceService = null,
        ?AuditLoggerService $auditLogger = null,
        ?ModuleManagementService $moduleService = null,
        ?TicketStateMachine $ticketStateMachine = null,
        private ?DatabaseGrantGeneratorService $grantGeneratorService = null,
        ?AppProcurementPdfService $procurementPdfService = null,
        ?IrmRepository $irmRepository = null,
        ?ColorSchemeService $colorSchemeService = null,
        ?DocumentationVisibilityService $documentationVisibilityService = null,
        ?LocaleService $localeService = null,
        ?TicketAutoCloseService $ticketAutoCloseService = null,
        ?BrandingService $brandingService = null,
        ?TicketFollowUpService $ticketFollowUpService = null,
        ?SystemLogService $systemLogService = null,
    ) {
        $this->systemHealthService            = $systemHealthService ?? new SystemHealthService();
        $this->systemLogService               = $systemLogService ?? new SystemLogService();
        $this->maintenanceService             = $maintenanceService ?? new MaintenanceModeService(null, $auditLogger);
        $this->moduleService                  = $moduleService ?? new ModuleManagementService();
        $this->grantGeneratorService          = $grantGeneratorService ?? new DatabaseGrantGeneratorService();
        $this->procurementPdfService          = $procurementPdfService ?? new AppProcurementPdfService();
        $this->colorSchemeService             = $colorSchemeService ?? new ColorSchemeService();
        $this->brandingService                = $brandingService ?? new BrandingService();
        $this->documentationVisibilityService = $documentationVisibilityService ?? new DocumentationVisibilityService(null, null, $this->moduleService, $auditLogger);
        $this->localeService                  = $localeService ?? new LocaleService();
        if ($ticketStateMachine !== null) {
            $this->ticketStateMachine = $ticketStateMachine;
        } else {
            try {
                $pdo = Database::getConnection();
                $this->ticketStateMachine = new TicketStateMachine($pdo, $auditLogger);
            } catch (Throwable) {
                $this->ticketStateMachine = new TicketStateMachine();
            }
        }

        if ($ticketAutoCloseService !== null) {
            $this->ticketAutoCloseService = $ticketAutoCloseService;
        } else {
            try {
                $pdo = Database::getConnection();
                $this->ticketAutoCloseService = new TicketAutoCloseService(
                    pdo:              $pdo,
                    ticketRepository: new \App\Repositories\TicketRepository($pdo),
                    auditLogger:      $auditLogger,
                );
            } catch (Throwable) {
                $this->ticketAutoCloseService = new TicketAutoCloseService();
            }
        }

        if ($ticketFollowUpService !== null) {
            $this->ticketFollowUpService = $ticketFollowUpService;
        } else {
            try {
                $pdo = Database::getConnection();
                $this->ticketFollowUpService = new TicketFollowUpService(
                    pdo:              $pdo,
                    ticketRepository: new \App\Repositories\TicketRepository($pdo),
                    auditLogger:      $auditLogger,
                );
            } catch (Throwable) {
                $this->ticketFollowUpService = new TicketFollowUpService();
            }
        }

        $this->irmRepository = $irmRepository;
    }

    /**
     * Kompatibilitäts-Weiche für historische `/admin/settings`- und `?tab=...`-Aufrufe (F-099).
     */
    public function index(Request $request): void
    {
        $tab = trim((string) $request->query('tab', ''));

        try {
            $isIrmEnabled = $this->moduleService->isEnabled(SystemModule::IRM);
        } catch (Throwable) {
            $isIrmEnabled = true;
        }

        if ($tab === 'positions') {
            Response::redirect($isIrmEnabled ? '/irm/positions' : '/admin/settings/positions');
            return;
        }

        if (!Session::hasPermission('system.settings')) {
            if (Session::hasPermission('system.modules.manage')) {
                Response::redirect('/admin/settings/platform?tab=modules');
                return;
            }
            if (!DemoMode::isEnabled() && Session::hasPermission('system.logs.view')) {
                Response::redirect('/admin/settings/system?tab=logs');
                return;
            }
            Response::redirect('/admin/settings/positions');
            return;
        }

        $target = match ($tab) {
            'modules', 'appearance', 'localization', 'dashboard', 'documentation'
                => '/admin/settings/platform?tab=' . $tab,
            'system', 'maintenance', 'ssl', 'database', 'logs'
                => '/admin/settings/system?tab=' . $tab,
            'transitions'
                => '/admin/transitions',
            'csat'
                => '/admin/csat?tab=settings',
            'procurement'
                => '/admin/app-procurement/blueprints?tab=pdf',
            default
                => '/admin/settings/platform',
        };

        Response::redirect($target);
    }

    /**
     * Systemeinstellungen: Plattform & Oberfläche (Module, Farben, Sprache, Startseite, Handbuch-Sichtbarkeit) (F-099).
     */
    public function platform(Request $request): void
    {
        $userId      = (int) Session::get('user_id', 0);
        $allowedTabs = ['modules', 'appearance', 'localization', 'dashboard', 'documentation'];
        $requested   = (string) $request->query('tab', 'modules');
        $activeTab   = in_array($requested, $allowedTabs, true) ? $requested : 'modules';

        if (!Session::hasPermission('system.settings')) {
            $activeTab = 'modules';
        }

        try {
            $moduleStatuses        = $this->moduleService->getAllModuleStatuses();
            $pendingModuleRequests = $this->moduleService->getPendingRequests();
            $moduleRequestsHistory = $this->moduleService->getAllRequests(20);
            $dashboardWidgets      = $this->moduleService->getDashboardWidgets();
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der Modulkonfiguration: ' . $e->getMessage());
            $moduleStatuses        = [];
            $pendingModuleRequests = [];
            $moduleRequestsHistory = [];
            $dashboardWidgets      = [];
        }

        $appearanceSettings   = $this->colorSchemeService->getSettings();
        $brandingSettings     = $this->brandingService->getSettings();
        $localizationSettings = $this->localeService->getSettings();
        $localeCoverageStats  = $this->localeService->getLocaleCoverageStats();

        $studioPresets = [];
        foreach (ColorScheme::cases() as $schemeCase) {
            if (!$schemeCase->isCustom()) {
                $studioPresets[$schemeCase->value] = $schemeCase->studioPreset();
            }
        }

        try {
            $docVisibilityItems = $this->documentationVisibilityService->getConfigurableItems();
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der Handbuch-Sichtbarkeit: ' . $e->getMessage());
            $docVisibilityItems = [];
        }

        View::render('admin/settings/platform', [
            'pageTitle'             => Translator::trans('admin_settings.settings.platform_page_title'),
            'activeTab'             => $activeTab,
            'moduleStatuses'        => $moduleStatuses,
            'pendingModuleRequests' => $pendingModuleRequests,
            'moduleRequestsHistory' => $moduleRequestsHistory,
            'dashboardWidgets'      => $dashboardWidgets,
            'appearanceSettings'    => $appearanceSettings,
            'brandingSettings'      => $brandingSettings,
            'colorSchemeCases'      => ColorScheme::cases(),
            'darkModeMoodCases'     => DarkModeMood::cases(),
            'brandLogoDisplayCases' => BrandLogoDisplayMode::cases(),
            'studioPresets'         => $studioPresets,
            'localizationSettings'  => $localizationSettings,
            'localeCoverageStats'   => $localeCoverageStats,
            'docVisibilityItems'    => $docVisibilityItems,
            'currentUserId'         => $userId,
            'isDemoMode'            => DemoMode::isEnabled(),
        ]);
    }

    /**
     * Systemeinstellungen: Systembetrieb & Technik (Komponenten, Wartungsmodus, SSL/TLS, Datenbank, System-Logs) (F-099 / F-128).
     */
    public function system(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('admin_settings.logs.error_forbidden'));
        }

        $canSystemSettings = Session::hasPermission('system.settings');
        $canViewLogs = !DemoMode::isEnabled() && Session::hasPermission('system.logs.view');
        if (!$canSystemSettings && !$canViewLogs) {
            Response::abort($request, 403, Translator::trans('admin_settings.logs.error_forbidden'));
        }

        $allowedTabs = [];
        if ($canSystemSettings) {
            $allowedTabs = ['system', 'maintenance', 'ssl', 'database'];
        }
        if ($canViewLogs) {
            $allowedTabs[] = 'logs';
        }

        $defaultTab = $canSystemSettings ? 'system' : 'logs';
        $requested = (string) $request->query('tab', $defaultTab);
        $activeTab = in_array($requested, $allowedTabs, true) ? $requested : $defaultTab;

        $sslSettings = new \App\DTOs\SslSettingsDto(
            forceHttps: false,
            hstsEnabled: false,
            hstsMaxAge: 31536000,
            hstsIncludeSubdomains: false,
            hstsPreload: false,
            certificateDetails: null,
        );
        $systemHealth = [];
        $maintenanceStatus = [];
        $dbInfo = [];
        $dbHardening = null;
        $detectedDbEnv = null;

        if ($canSystemSettings) {
            try {
                $sslSettings = $this->sslService?->getSettings() ?? $sslSettings;
            } catch (Throwable $e) {
                error_log('[SystemSettingsController] Fehler beim Laden der SSL-Einstellungen: ' . $e->getMessage());
            }

            try {
                $serverSoftware = is_string($_SERVER['SERVER_SOFTWARE'] ?? null) ? $_SERVER['SERVER_SOFTWARE'] : null;
                $systemHealth = $this->systemHealthService->getSystemHealth($serverSoftware);
            } catch (Throwable $e) {
                error_log('[SystemSettingsController] Fehler beim Laden des System-Health-Status: ' . $e->getMessage());
            }

            try {
                $maintenanceStatus = $this->maintenanceService->getReadinessStatus($userId);
            } catch (Throwable $e) {
                error_log('[SystemSettingsController] Fehler beim Laden des Wartungsstatus: ' . $e->getMessage());
            }

            $migrationService = new \App\Services\DatabaseMigrationService();
            $dbInfo = $migrationService->getMaskedActiveDatabaseInfo();
            $dbHardening = $this->grantGeneratorService->getHardeningStatus();
            $detectedDbEnv = $this->grantGeneratorService->detectEnvironment((string) $request->server('SERVER_SOFTWARE', ''));
        }

        $logFiles = [];
        $logSummary = ['total_bytes' => 0, 'total_human' => '0 B', 'active_count' => 0, 'archive_count' => 0, 'status' => 'ok'];
        $logDiagnostic = null;
        if ($canViewLogs) {
            try {
                $logFiles = $this->systemLogService->listFiles();
                $logSummary = $this->systemLogService->getDirectorySummary();
                $logDiagnostic = $this->systemLogService->getPhpErrorLogDiagnostic();
            } catch (Throwable $e) {
                error_log('[SystemSettingsController] Fehler beim Laden des Log-Verzeichnisses: ' . $e->getMessage());
            }
        }

        View::render('admin/settings/system', [
            'pageTitle'             => Translator::trans('admin_settings.settings.system_page_title'),
            'activeTab'             => $activeTab,
            'canSystemSettings'     => $canSystemSettings,
            'canViewLogs'           => $canViewLogs,
            'canRotateLogs'         => $canViewLogs && $canSystemSettings && !Session::isReadOnlyRevisor() && !DemoMode::isEnabled(),
            'isDemoMode'            => DemoMode::isEnabled(),
            'sslSettings'           => $sslSettings,
            'systemHealth'          => $systemHealth,
            'maintenanceStatus'     => $maintenanceStatus,
            'dbInfo'                => $dbInfo,
            'dbHardening'           => $dbHardening,
            'detectedDbEnvironment' => $detectedDbEnv,
            'dbEnvironments'        => DeploymentEnvironment::cases(),
            'logFiles'              => $logFiles,
            'logSummary'            => $logSummary,
            'logDiagnostic'         => $logDiagnostic,
            'logInitialFile'        => trim((string) $request->query('file', '')),
            'logInitialQuery'       => trim((string) $request->query('q', '')),
            'logInitialSeverity'    => trim((string) $request->query('severity', '')),
        ]);
    }

    /**
     * Eigenständige Service-Konfigurationsansicht für Ticket-Statusübergänge & Auto-Close (F-036 / F-099 / F-112).
     */
    public function transitions(Request $request): void
    {
        try {
            $stateMachineConfig = $this->ticketStateMachine->getConfiguration();
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der Statusübergangs-Konfiguration: ' . $e->getMessage());
            $stateMachineConfig = TicketStateMachine::createItilDefaultConfig();
        }

        try {
            $autoCloseConfig  = $this->ticketAutoCloseService->getConfiguration();
            $autoClosePreview = $this->ticketAutoCloseService->getPreviewStats($autoCloseConfig);
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der Auto-Close-Konfiguration: ' . $e->getMessage());
            $autoCloseConfig  = TicketAutoCloseService::createDefaultConfig();
            $autoClosePreview = new TicketAutoClosePreviewDto(0, 0, 0, 0, 0);
        }

        try {
            $followUpConfig  = $this->ticketFollowUpService->getConfiguration();
            $followUpPreview = $this->ticketFollowUpService->getGlobalPreviewCounts();
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der Wiedervorlage-Konfiguration: ' . $e->getMessage());
            $followUpConfig  = TicketFollowUpService::createDefaultConfig();
            $followUpPreview = ['scheduled' => 0, 'due' => 0];
        }

        View::render('admin/transitions/index', [
            'pageTitle'                    => Translator::trans('admin_settings.transitions.page_title'),
            'stateMachineConfig'           => $stateMachineConfig,
            'itilStaffTransitions'         => TicketStateMachine::getItilDefaultStaffTransitions(),
            'itilRequesterTransitions'     => TicketStateMachine::getItilDefaultRequesterTransitions(),
            'flexibleStaffTransitions'     => TicketStateMachine::getFlexibleDefaultStaffTransitions(),
            'flexibleRequesterTransitions' => TicketStateMachine::getFlexibleDefaultRequesterTransitions(),
            'autoCloseConfig'              => $autoCloseConfig,
            'autoClosePreview'             => $autoClosePreview,
            'followUpConfig'               => $followUpConfig,
            'followUpPreview'              => $followUpPreview,
            'allTicketTypes'               => TicketType::cases(),
        ]);
    }

    public function toggleMaintenance(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        if ($userId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('admin_settings.maintenance.api_unauthorized'));
        }

        $currentUser    = (array) Session::get('user', []);
        $actorName      = (string) ($currentUser['full_name'] ?? $currentUser['username'] ?? Translator::trans('admin_settings.common.administrator'));
        $submitAction   = trim((string) ($request->input('maint_submit_action', '') ?? ''));
        $action         = $submitAction !== '' ? $submitAction : (string) $request->input('action', '');
        $rawExpectedEnd = $request->input('expected_end_at', null);

        try {
            if ($action === 'update_schedule') {
                $expectedEndAt = $this->maintenanceService->parseExpectedEndAtInput(
                    is_scalar($rawExpectedEnd) ? (string) $rawExpectedEnd : null
                );

                $this->maintenanceService->updateExpectedEndAt(new UpdateMaintenanceScheduleDto(
                    actorUserId:   $userId,
                    expectedEndAt: $expectedEndAt,
                    ipAddress:     $request->ip(),
                    userAgent:     $request->userAgent(),
                ));

                if ($expectedEndAt !== null) {
                    Session::flash('success', Translator::trans('admin_settings.maintenance.flash_schedule_updated', [
                        'datetime' => LocaleFormatter::formatDateTime($expectedEndAt),
                    ]));
                } else {
                    Session::flash('success', Translator::trans('admin_settings.maintenance.flash_schedule_cleared'));
                }
            } elseif ($action === 'enable' || ($action === '' && !$this->maintenanceService->isActive())) {
                $expectedEndAt = $this->maintenanceService->parseExpectedEndAtInput(
                    is_scalar($rawExpectedEnd) ? (string) $rawExpectedEnd : null
                );

                $this->maintenanceService->enableFromDto(new EnableMaintenanceModeDto(
                    actorUserId:   $userId,
                    actorName:     $actorName,
                    reason:        Translator::trans('admin_settings.maintenance.default_reason'),
                    expectedEndAt: $expectedEndAt,
                    ipAddress:     $request->ip(),
                    userAgent:     $request->userAgent(),
                ));

                if ($expectedEndAt !== null) {
                    Session::flash('success', Translator::trans('admin_settings.maintenance.flash_enabled_until', [
                        'datetime' => LocaleFormatter::formatDateTime($expectedEndAt),
                    ]));
                } else {
                    Session::flash('success', Translator::trans('admin_settings.maintenance.flash_enabled'));
                }
            } else {
                $this->maintenanceService->disable(
                    actorUserId: $userId,
                    ipAddress:   $request->ip(),
                    userAgent:   $request->userAgent(),
                );
                Session::flash('success', Translator::trans('admin_settings.maintenance.flash_disabled'));
            }
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.maintenance.flash_toggle_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/system?tab=maintenance');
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

            Session::flash('success', Translator::trans('admin_settings.csat.flash_saved'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.csat.flash_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/csat?tab=settings');
    }

    public function saveCertificate(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        // SA-AUD-L04: Explizite Obergrenze (256 KiB) für PEM-Uploads/Texte vor dem Einlesen
        $maxPemBytes = 262_144;
        $readPemUpload = static function (?\App\DTOs\UploadedFileDto $file, string $label) use ($maxPemBytes): string {
            if ($file === null || !$file->isValidUpload() || !is_file($file->tmpPath) || is_link($file->tmpPath)) {
                return '';
            }
            $size = (int) (@filesize($file->tmpPath) ?: 0);
            if ($size <= 0 || $size > $maxPemBytes) {
                throw new \App\Exceptions\ValidationException("{$label} überschreitet das zulässige PEM-Limit von 256 KB.");
            }
            return (string) file_get_contents($file->tmpPath, false, null, 0, $maxPemBytes + 1);
        };

        try {
            // Zertifikat: Datei-Upload oder Text-Eingabe
            $certPem = $readPemUpload($request->file('cert_file'), 'Zertifikatsdatei');
            if (trim($certPem) === '') {
                $certPem = (string) $request->input('cert_text', '');
            }
            if (strlen($certPem) > $maxPemBytes) {
                throw new \App\Exceptions\ValidationException('Zertifikat überschreitet das zulässige PEM-Limit von 256 KB.');
            }

            // Privater Schlüssel: Datei-Upload oder Text-Eingabe
            $keyPem = $readPemUpload($request->file('key_file'), 'Schlüsseldatei');
            if (trim($keyPem) === '') {
                $keyPem = (string) $request->input('key_text', '');
            }
            if (strlen($keyPem) > $maxPemBytes) {
                throw new \App\Exceptions\ValidationException('Privater Schlüssel überschreitet das zulässige PEM-Limit von 256 KB.');
            }

            // Optionale Kette: Datei-Upload oder Text-Eingabe
            $chainPem = $readPemUpload($request->file('chain_file'), 'Zertifikatskette');
            if (trim($chainPem) === '') {
                $chainText = (string) $request->input('chain_text', '');
                $chainPem = trim($chainText) !== '' ? $chainText : null;
            }
            if ($chainPem !== null && strlen($chainPem) > $maxPemBytes) {
                throw new \App\Exceptions\ValidationException('Zertifikatskette überschreitet das zulässige PEM-Limit von 256 KB.');
            }
        } catch (\App\Exceptions\ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/settings/system?tab=ssl');
            return;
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

            $cn = $details->commonName ?? Translator::trans('admin_settings.ssl.certificate_fallback');
            Session::flash('success', Translator::trans('admin_settings.ssl.flash_cert_saved', ['cn' => $cn]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.ssl.flash_cert_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/system?tab=ssl');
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

            Session::flash('success', Translator::trans('admin_settings.ssl.flash_cert_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.ssl.flash_cert_delete_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/system?tab=ssl');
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

            Session::flash('success', Translator::trans('admin_settings.ssl.flash_https_saved'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.ssl.flash_https_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/system?tab=ssl');
    }

    /**
     * Weiterleitung auf das zentrale Dokumentations-Center (/documentation/admin).
     */
    public function documentation(Request $request): void
    {
        $requestedDoc = (string) $request->query('doc', 'TECHNICAL_DOCUMENTATION.md');
        Response::redirect('/documentation/admin?doc=' . urlencode($requestedDoc));
    }

    /**
     * Ermittelt den strukturierten Dokumentationskatalog sprachbewusst aus `/docs` bzw. `/docs/{locale}` (F-075).
     *
     * @return array<string, array<int, array{path: string, filename: string, title: string, display_title: string, badge: ?string, size: int}>>
     */
    private function getDocumentationCatalog(): array
    {
        $docsDir = dirname(__DIR__, 3) . '/docs';
        if (!is_dir($docsDir)) {
            return [];
        }

        $docLocaleService = new DocumentationLocaleService($docsDir);
        $activeLocale = LocaleContext::current();

        $masterDocs = [
            'TECHNICAL_DOCUMENTATION.md',
            'ADMIN_MANUAL.md',
            'USER_MANUAL.md',
            'PERMISSIONS.md',
            'roadmap.md',
            'CHANGELOG.md',
        ];

        $userManualDocs = [
            'user_manual/01_requester_guide.md',
            'user_manual/02_agent_guide.md',
            'user_manual/03_approver_guide.md',
            'user_manual/04_itil_specialist_guide.md',
        ];

        $architectureDocs = [
            'architecture_decisions.md',
            'specifications_v3.md',
            'gui_guidelines.md',
            'ai_guidelines.md',
            'hardening.md',
            'FolderTree.md',
        ];

        $catalog = [
            'master'               => [],
            'user_manuals'         => [],
            'module_user_manuals'  => [],
            'module_admin_manuals' => [],
            'architecture'         => [],
            'features'             => [],
        ];

        foreach ($masterDocs as $file) {
            $entry = $docLocaleService->buildCatalogEntry($file, 'master', false, $activeLocale);
            if ($entry !== null) {
                $catalog['master'][] = $entry;
            }
        }

        foreach ($userManualDocs as $file) {
            $entry = $docLocaleService->buildCatalogEntry($file, 'user_manuals', true, $activeLocale);
            if ($entry !== null) {
                $catalog['user_manuals'][] = $entry;
            }
        }

        $moduleUserFiles = glob($docsDir . '/modules/user/*.md') ?: [];
        sort($moduleUserFiles);
        foreach ($moduleUserFiles as $filePath) {
            $relPath = 'modules/user/' . basename($filePath);
            $entry = $docLocaleService->buildCatalogEntry($relPath, 'module_user_manuals', true, $activeLocale);
            if ($entry !== null) {
                $catalog['module_user_manuals'][] = $entry;
            }
        }

        $moduleAdminFiles = glob($docsDir . '/modules/admin/*.md') ?: [];
        sort($moduleAdminFiles);
        foreach ($moduleAdminFiles as $filePath) {
            $relPath = 'modules/admin/' . basename($filePath);
            $entry = $docLocaleService->buildCatalogEntry($relPath, 'module_admin_manuals', true, $activeLocale);
            if ($entry !== null) {
                $catalog['module_admin_manuals'][] = $entry;
            }
        }

        foreach ($architectureDocs as $file) {
            $entry = $docLocaleService->buildCatalogEntry($file, 'architecture', false, $activeLocale);
            if ($entry !== null) {
                $catalog['architecture'][] = $entry;
            }
        }

        $featureFiles = glob($docsDir . '/features/*.md') ?: [];
        sort($featureFiles);
        foreach ($featureFiles as $filePath) {
            $filename = basename($filePath);
            if ($filename === '_template.md') {
                continue;
            }
            $relPath = 'features/' . $filename;
            $catalog['features'][] = $docLocaleService->buildCatalogEntryFromAbsolutePath(
                canonicalFile:    $relPath,
                absoluteFilePath: $filePath,
                category:         'features',
                useBasename:      true,
            );
        }

        return $catalog;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function resolveDocPath(string $requestedDoc): array
    {
        $docsDir = realpath(dirname(__DIR__, 3) . '/docs');
        if ($docsDir === false) {
            return ['', '', '', ''];
        }

        $docLocaleService = new DocumentationLocaleService($docsDir);
        $resolved = $docLocaleService->resolveFileOrDefault(
            $requestedDoc,
            'TECHNICAL_DOCUMENTATION.md',
            LocaleContext::current()
        );
        if ($resolved === null) {
            return ['', '', '', ''];
        }

        $content = file_exists($resolved->absoluteFilePath) ? (string) file_get_contents($resolved->absoluteFilePath) : '';
        $title = $docLocaleService->extractTitle($resolved->absoluteFilePath, basename($resolved->canonicalPath, '.md'));

        return [$resolved->canonicalPath, $resolved->absoluteFilePath, $content, $title];
    }

    /**
     * Stellt einen Freigabeantrag zur Aktivierung oder Deaktivierung eines Moduls (Erstes Auge).
     */
    public function requestModuleChange(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);
        $moduleKey = (string) $request->input('module', '');
        $stateRaw = (string) $request->input('requested_state', '1');
        $requestedState = in_array(strtolower(trim($stateRaw)), ['1', 'true', 'yes', 'on'], true);
        $reason = (string) $request->input('reason', '');

        $module = SystemModule::tryFrom($moduleKey);
        if ($module === null) {
            Session::flash('error', Translator::trans('admin_settings.modules.flash.invalid_module', ['module' => $moduleKey]));
            Response::redirect('/admin/settings/platform?tab=modules');
        }

        try {
            $dto = new RequestModuleStateChangeDto(
                module:            $module,
                requestedState:    $requestedState,
                reason:            $reason,
                requestedByUserId: $userId,
                ipAddress:         $request->ip(),
                userAgent:         $request->userAgent(),
            );

            $this->moduleService->requestStateChange($dto);

            $msgKey = $requestedState
                ? 'admin_settings.modules.flash.request_enable_submitted'
                : 'admin_settings.modules.flash.request_disable_submitted';
            Session::flash('success', Translator::trans($msgKey, ['module' => $module->label()]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.modules.flash.request_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/platform?tab=modules');
    }

    /**
     * Entscheidet über einen offenen Freigabeantrag (Zweites Auge).
     */
    public function reviewModuleChange(Request $request): void
    {
        $userId    = (int) Session::get('user_id', 0);
        $requestId = (int) $request->input('request_id', 0);
        $action    = (string) ($request->input('action') ?? $request->input('decision') ?? '');
        $comment   = ($request->input('comment') !== null && $request->input('comment') !== '')
            ? (string) $request->input('comment')
            : (($request->input('review_note') !== null && $request->input('review_note') !== '') ? (string) $request->input('review_note') : null);

        $decision = match ($action) {
            'approve' => ModuleRequestStatus::APPROVED,
            'reject'  => ModuleRequestStatus::REJECTED,
            default   => null,
        };

        if ($decision === null) {
            Session::flash('error', Translator::trans('admin_settings.modules.flash.invalid_decision'));
            Response::redirect('/admin/settings/platform?tab=modules');
        }

        try {
            $dto = new ReviewModuleStateChangeDto(
                requestId:      $requestId,
                reviewerUserId: $userId,
                decision:       $decision,
                comment:        $comment,
                ipAddress:      $request->ip(),
                userAgent:      $request->userAgent(),
            );

            $updated = $this->moduleService->reviewStateChange($dto);

            $msg = $decision === ModuleRequestStatus::APPROVED
                ? Translator::trans('admin_settings.modules.flash.review_approved', ['module' => $updated->module->label()])
                : Translator::trans('admin_settings.modules.flash.review_rejected', ['module' => $updated->module->label()]);

            Session::flash('success', $msg);
        } catch (DomainException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.modules.flash.review_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/platform?tab=modules');
    }

    /**
     * Speichert die Ein-/Ausschaltung von Startseiten-Widgets.
     */
    public function saveDashboardWidgets(Request $request): void
    {
        $userId           = (int) Session::get('user_id', 0);
        $widgets          = $this->moduleService->getDashboardWidgets();
        $submittedWidgets = (array) $request->input('widgets', []);

        try {
            foreach ($widgets as $w) {
                $key = $w['key'];
                // Ein Widget gilt als aktiviert, wenn widgets[key] übermittelt wurde (Checkbox angewählt) oder widget_<key> vorhanden ist
                $isChecked = isset($submittedWidgets[$key]) || $request->input('widget_' . $key) !== null;
                $this->moduleService->setDashboardWidget(
                    widgetKey:   $key,
                    enabled:     $isChecked,
                    actorUserId: $userId,
                    ip:          $request->ip(),
                    ua:          $request->userAgent(),
                );
            }

            Session::flash('success', Translator::trans('admin_settings.dashboard.flash_saved'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.dashboard.flash_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/platform?tab=dashboard');
    }

    /**
     * Speichert die Sichtbarkeitskonfiguration der Benutzer-Handbücher (F-067).
     */
    public function saveDocumentationVisibility(Request $request): void
    {
        $userId        = (int) Session::get('user_id', 0);
        $submittedDocs = (array) $request->input('visible_docs', []);

        $visibilityMap = [];
        foreach ($this->documentationVisibilityService->getConfigurableDefinitions() as $def) {
            $path = $def['path'];
            $visibilityMap[$path] = isset($submittedDocs[$path]);
        }

        try {
            $this->documentationVisibilityService->saveVisibility(new SaveDocumentationVisibilityDto(
                visibilityMap: $visibilityMap,
                actorUserId:   $userId,
                ipAddress:     $request->ip(),
                userAgent:     $request->userAgent(),
            ));

            Session::flash('success', Translator::trans('admin_settings.docs.flash_visibility_saved'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.docs.flash_visibility_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/platform?tab=documentation');
    }

    /**
     * Speichert den Modus und die individuelle Statusübergangs-Matrix (F-036).
     */
    public function saveTransitions(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $modeRaw = (string) $request->input('mode', StateMachineMode::ITIL->value);
        $mode    = StateMachineMode::tryFrom($modeRaw) ?? StateMachineMode::ITIL;

        $rawStaff     = (array) $request->input('staff_transitions', []);
        $rawRequester = (array) $request->input('requester_transitions', []);

        $staffInput     = [];
        $requesterInput = [];
        foreach (\App\Enums\TicketStatus::cases() as $status) {
            $key = $status->value;
            $staffInput[$key]     = isset($rawStaff[$key]) && is_array($rawStaff[$key]) ? array_values($rawStaff[$key]) : [];
            $requesterInput[$key] = isset($rawRequester[$key]) && is_array($rawRequester[$key]) ? array_values($rawRequester[$key]) : [];
        }

        $dto = new TicketStateMachineConfigDto(
            mode:                     $mode,
            staffTransitions:         TicketStateMachine::normalizeTransitionMap($staffInput, TicketStateMachine::getItilDefaultStaffTransitions()),
            requesterTransitions:     TicketStateMachine::normalizeTransitionMap($requesterInput, TicketStateMachine::getItilDefaultRequesterTransitions()),
            requireResolutionSummary: !empty($request->input('require_resolution_summary')),
            requirePendingComment:    !empty($request->input('require_pending_comment')),
            requireReopenComment:     !empty($request->input('require_reopen_comment')),
        );

        try {
            $this->ticketStateMachine->saveConfiguration(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            $flashKey = $mode === StateMachineMode::CUSTOM
                ? 'admin_settings.transitions.flash_saved_custom'
                : 'admin_settings.transitions.flash_saved_itil';
            Session::flash('success', Translator::trans($flashKey));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.transitions.flash_save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/transitions');
    }

    /**
     * Setzt die Ticket-Statusübergänge auf das ITIL-v4-Standardregelwerk zurück (F-036).
     */
    public function resetTransitions(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $this->ticketStateMachine->resetToItilDefaults(
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin_settings.transitions.flash_reset'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.transitions.flash_reset_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/transitions');
    }

    /**
     * Speichert die Auto-Close-Konfiguration für gelöste Tickets unabhängig vom State-Machine-Modus (F-112).
     */
    public function saveAutoClose(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $rawEnabledTypes = $request->post('enabled_types', []);
        $enabledTypes    = is_array($rawEnabledTypes)
            ? array_values(array_map(static fn(mixed $v): string => trim((string) $v), $rawEnabledTypes))
            : [];

        $dto = new TicketAutoCloseConfigDto(
            enabled:           !empty($request->input('enabled')),
            closeAfterDays:    (int) $request->input('close_after_days', TicketAutoCloseService::DEFAULT_CLOSE_DAYS),
            enabledTypes:      $enabledTypes,
            warningEnabled:    !empty($request->input('warning_enabled')),
            warningDaysBefore: (int) $request->input('warning_days_before', TicketAutoCloseService::DEFAULT_WARNING_DAYS),
            sendClosureEmail:  !empty($request->input('send_closure_email')),
            closureComment:    (string) $request->input('closure_comment', ''),
        );

        try {
            $saved = $this->ticketAutoCloseService->saveConfiguration(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            $flashKey = $saved->enabled
                ? 'admin_settings.transitions.auto_close.flash_saved_enabled'
                : 'admin_settings.transitions.auto_close.flash_saved_disabled';
            Session::flash('success', Translator::trans($flashKey, ['days' => $saved->closeAfterDays]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.transitions.auto_close.flash_save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/transitions');
    }

    /**
     * Speichert die globale Wiedervorlage-Konfiguration unabhängig vom State-Machine-Modus (F-122).
     */
    public function saveFollowUp(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $dto = new TicketFollowUpConfigDto(
            enabled:              !empty($request->input('enabled')),
            defaultTime:          trim((string) $request->input('default_time', TicketFollowUpService::DEFAULT_TIME)),
            defaultAutoResume:    !empty($request->input('default_auto_resume')),
            defaultCancelOnReply: !empty($request->input('default_cancel_on_reply')),
            mandatoryOnPending:   !empty($request->input('mandatory_on_pending')),
        );

        try {
            $saved = $this->ticketFollowUpService->saveConfiguration(
                dto:         $dto,
                actorUserId: $userId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            $flashKey = $saved->enabled
                ? 'admin_settings.transitions.follow_up.flash_saved_enabled'
                : 'admin_settings.transitions.follow_up.flash_saved_disabled';
            Session::flash('success', Translator::trans($flashKey));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.transitions.follow_up.flash_save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/transitions');
    }

    /**
     * Speichert die organisationsweiten PDF-Dossier-Vorgaben für die Anwendungsbeschaffung (F-052).
     */
    public function saveProcurementPdf(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $dto = new SaveProcurementPdfSettingsDto(
            documentTitle:    (string) $request->input('document_title', ''),
            documentSubtitle: (string) $request->input('document_subtitle', ''),
            footerText:       (string) $request->input('footer_text', ''),
        );

        try {
            $this->procurementPdfService->savePdfSettings(
                dto:         $dto,
                actorUserId: $userId,
                ip:          $request->ip(),
                ua:          $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin_settings.procurement.flash_saved'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.procurement.flash_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/app-procurement/blueprints?tab=pdf');
    }

    /**
     * Speichert das globale Corporate-Farbschema inkl. Hell-/Dunkel-Studio & Feintuning (F-062 / F-116).
     */
    public function saveAppearance(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $schemeRaw   = (string) $request->input('color_scheme', ColorScheme::BLUE->value);
        $colorScheme = ColorScheme::tryFrom($schemeRaw) ?? ColorScheme::BLUE;

        $isStudioV2 = (string) $request->input('palette_studio_v2', '') === '1'
            || $request->has('light_primary');

        if ($isStudioV2) {
            $darkMoodRaw = (string) $request->input('dark_mood', DarkModeMood::SLATE->value);
            $darkMood    = DarkModeMood::tryFrom($darkMoodRaw) ?? DarkModeMood::SLATE;
            $darkSync    = (string) $request->input('dark_sync_enabled', '0') === '1';

            $lightPalette = $this->extractModePaletteFromRequest($request, 'light', CustomModePaletteDto::defaultLight());
            $darkPalette  = $darkSync
                ? null
                : $this->extractModePaletteFromRequest($request, 'dark', CustomModePaletteDto::defaultDark());

            $dto = new SaveAppearanceSettingsDto(
                colorScheme:              $colorScheme,
                customPrimaryColor:       $lightPalette->primary,
                customSidebarColor:       $lightPalette->bgSidebar,
                customTextMainColor:      $lightPalette->textMain,
                customTextSidebarColor:   $lightPalette->textSidebarMain,
                customTextOnPrimaryColor: $lightPalette->textOnPrimary,
                darkSyncEnabled:          $darkSync,
                darkMood:                 $darkMood,
                lightPalette:             $lightPalette,
                darkPalette:              $darkPalette,
            );
        } else {
            // Abwärtskompatibler Legacy-5-Felder-POST (F-062)
            $primaryHex     = (string) $request->input('custom_primary_color', ColorSchemeService::DEFAULT_PRIMARY_COLOR);
            $sidebarHex     = (string) $request->input('custom_sidebar_color', ColorSchemeService::DEFAULT_SIDEBAR_COLOR);
            $textMainHex    = (string) $request->input('custom_text_main_color', ColorSchemeService::DEFAULT_TEXT_MAIN_COLOR);
            $textSidebarHex = (string) $request->input('custom_text_sidebar_color', ColorSchemeService::DEFAULT_TEXT_SIDEBAR_COLOR);
            $textOnPrimary  = (string) $request->input('custom_text_on_primary_color', ColorSchemeService::DEFAULT_TEXT_ON_PRIMARY_COLOR);

            $dto = new SaveAppearanceSettingsDto(
                colorScheme:              $colorScheme,
                customPrimaryColor:       $primaryHex,
                customSidebarColor:       $sidebarHex,
                customTextMainColor:      $textMainHex,
                customTextSidebarColor:   $textSidebarHex,
                customTextOnPrimaryColor: $textOnPrimary,
            );
        }

        try {
            $saved = $this->colorSchemeService->saveSettings(
                dto:         $dto,
                actorUserId: $userId,
                ip:          $request->ip(),
                ua:          $request->userAgent(),
            );

            Session::flash(
                'success',
                Translator::trans('admin_settings.appearance.flash_saved', ['scheme' => $saved->colorScheme->label()])
            );
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.appearance.flash_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/platform?tab=appearance');
    }

    /**
     * Speichert Markenidentität & White-Labeling (App-Titel, Tagline, Logos, Favicon, Footer-Option) (F-116).
     */
    public function saveBranding(Request $request): void
    {
        // Defacing-Schutz im öffentlichen Demo-Modus (zusätzlich zu DemoModeRestrictionMiddleware & BrandingService)
        if (DemoMode::isEnabled()) {
            Session::flash('error', Translator::trans('admin_settings.branding.demo_locked_flash'));
            Response::redirect('/admin/settings/platform?tab=appearance');
        }

        $userId = (int) Session::get('user_id', 0);

        $appNameRaw      = (string) $request->input('brand_name', BrandingService::DEFAULT_APP_NAME);
        $taglineRaw      = (string) $request->input('brand_tagline', '');
        $displayModeRaw  = (string) $request->input('brand_logo_display', BrandLogoDisplayMode::LOGO_AND_TITLE->value);
        $displayMode     = BrandLogoDisplayMode::tryFrom($displayModeRaw) ?? BrandLogoDisplayMode::LOGO_AND_TITLE;

        $dto = new SaveBrandingSettingsDto(
            appName:         $appNameRaw,
            loginTagline:    $taglineRaw,
            logoDisplayMode: $displayMode,
            showPoweredBy:   true,
            logoLightUpload: $request->file('brand_logo_light'),
            logoDarkUpload:  $request->file('brand_logo_dark'),
            faviconUpload:   $request->file('brand_favicon'),
            removeLogoLight: (string) $request->input('remove_brand_logo_light', '0') === '1',
            removeLogoDark:  (string) $request->input('remove_brand_logo_dark', '0') === '1',
            removeFavicon:   (string) $request->input('remove_brand_favicon', '0') === '1',
        );

        try {
            $saved = $this->brandingService->saveSettings(
                dto:         $dto,
                actorUserId: $userId,
                ip:          $request->ip(),
                ua:          $request->userAgent(),
            );

            Session::flash(
                'success',
                Translator::trans('admin_settings.branding.flash_saved', ['name' => $saved->appName])
            );
        } catch (ValidationException $e) {
            $firstErr = $e->errors() !== [] ? (string) reset($e->errors()) : $e->getMessage();
            Session::flash('error', $firstErr);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.branding.flash_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/platform?tab=appearance');
    }

    /**
     * Exportiert das aktive Custom-Farbkonzept (Hell & Dunkel inkl. Feintuning) als JSON-Download (F-116).
     */
    public function exportAppearanceJson(Request $request): void
    {
        $json = $this->colorSchemeService->exportCustomPaletteJson();
        Response::downloadContent($json, 'serviceanker-corporate-design.json', 'application/json; charset=utf-8');
    }

    private function extractModePaletteFromRequest(
        Request $request,
        string $modePrefix,
        CustomModePaletteDto $defaults,
    ): CustomModePaletteDto {
        $overrides = CustomModePaletteDto::emptyOverrides();
        foreach (CustomModePaletteDto::OVERRIDE_KEYS as $key) {
            $isCustomEnabled = (string) $request->input("{$modePrefix}_override_enabled_{$key}", '0') === '1';
            if ($isCustomEnabled) {
                $val = trim((string) $request->input("{$modePrefix}_override_{$key}", ''));
                $overrides[$key] = $val !== '' ? $val : null;
            }
        }

        return new CustomModePaletteDto(
            primary:         (string) $request->input("{$modePrefix}_primary", $defaults->primary),
            textOnPrimary:   (string) $request->input("{$modePrefix}_text_on_primary", $defaults->textOnPrimary),
            bgBody:          (string) $request->input("{$modePrefix}_bg_body", $defaults->bgBody),
            bgSurface:       (string) $request->input("{$modePrefix}_bg_surface", $defaults->bgSurface),
            textMain:        (string) $request->input("{$modePrefix}_text_main", $defaults->textMain),
            bgSidebar:       (string) $request->input("{$modePrefix}_bg_sidebar", $defaults->bgSidebar),
            textSidebarMain: (string) $request->input("{$modePrefix}_text_sidebar_main", $defaults->textSidebarMain),
            overrides:       $overrides,
        );
    }

    /**
     * Speichert die globale Sprach- und Lokalisierungskonfiguration der Instanz (F-074).
     */
    public function saveLocalization(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $defaultLocale = trim((string) $request->input('default_locale', 'de'));
        $rawEnabled    = $request->post('enabled_locales', []);
        $enabledList   = is_array($rawEnabled)
            ? array_values(array_map(static fn(mixed $v): string => trim((string) $v), $rawEnabled))
            : [];
        $detectBrowser = in_array((string) $request->input('detect_browser_locale', '0'), ['1', 'true', 'on', 'yes'], true);

        try {
            $this->localeService->updateSettings(new UpdateLocalizationSettingsDto(
                defaultLocale:       $defaultLocale,
                enabledLocales:      $enabledList,
                detectBrowserLocale: $detectBrowser,
                actorUserId:         $userId,
                ipAddress:           $request->ip(),
                userAgent:           $request->userAgent(),
            ));

            Session::flash('success', \App\Core\Translator::trans('common.localization_settings_saved'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', \App\Core\Translator::trans('common.localization_settings_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings/platform?tab=localization');
    }
}
