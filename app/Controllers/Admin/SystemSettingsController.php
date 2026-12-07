<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\Documentation\SaveDocumentationVisibilityDto;
use App\DTOs\Module\RequestModuleStateChangeDto;
use App\DTOs\Module\ReviewModuleStateChangeDto;
use App\DTOs\Procurement\SaveProcurementPdfSettingsDto;
use App\DTOs\SaveAppearanceSettingsDto;
use App\DTOs\SaveHttpsEnforcementDto;
use App\DTOs\SaveSslCertificateDto;
use App\DTOs\TicketStateMachineConfigDto;
use App\DTOs\UpdateLocalizationSettingsDto;
use App\Enums\ColorScheme;
use App\Enums\DeploymentEnvironment;
use App\Enums\ModuleRequestStatus;
use App\Enums\StateMachineMode;
use App\Enums\SystemModule;
use App\Exceptions\ValidationException;
use App\Repositories\IrmRepository;
use App\Services\AppProcurementPdfService;
use App\Services\AuditLoggerService;
use App\Services\ColorSchemeService;
use App\Services\CsatService;
use App\Services\DatabaseGrantGeneratorService;
use App\Services\DocumentationVisibilityService;
use App\Services\LocaleService;
use App\Services\MaintenanceModeService;
use App\Services\ModuleManagementService;
use App\Services\SslCertificateService;
use App\Services\SystemHealthService;
use App\Services\TicketStateMachine;
use DomainException;
use Throwable;

final class SystemSettingsController
{
    private MaintenanceModeService $maintenanceService;
    private ModuleManagementService $moduleService;
    private TicketStateMachine $ticketStateMachine;
    private AppProcurementPdfService $procurementPdfService;
    private ColorSchemeService $colorSchemeService;
    private DocumentationVisibilityService $documentationVisibilityService;
    private LocaleService $localeService;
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
    ) {
        $this->systemHealthService            = $systemHealthService ?? new SystemHealthService();
        $this->maintenanceService             = $maintenanceService ?? new MaintenanceModeService(null, $auditLogger);
        $this->moduleService                  = $moduleService ?? new ModuleManagementService();
        $this->grantGeneratorService          = $grantGeneratorService ?? new DatabaseGrantGeneratorService();
        $this->procurementPdfService          = $procurementPdfService ?? new AppProcurementPdfService();
        $this->colorSchemeService             = $colorSchemeService ?? new ColorSchemeService();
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

        $this->irmRepository = $irmRepository;
    }

    public function index(Request $request): void
    {
        $activeTab = (string) $request->query('tab', 'system');

        try {
            $isIrmEnabled = $this->moduleService->isEnabled(SystemModule::IRM);
        } catch (Throwable) {
            $isIrmEnabled = true;
        }

        if ($activeTab === 'positions' && $isIrmEnabled) {
            Response::redirect('/irm/positions');
            return;
        }

        if (!Session::hasPermission('system.settings')) {
            Response::redirect('/admin/settings/positions');
            return;
        }

        $userId = (int) Session::get('user_id', 0);

        try {
            $csatConfig = $this->csatService?->getSettings() ?? new CsatConfigurationDto(
                enabled: false,
                tokenValidityDays: 7,
                cooldownDays: 14,
                defaultSampleRate: 100,
            );
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der CSAT-Konfiguration: ' . $e->getMessage());
            $csatConfig = new CsatConfigurationDto(
                enabled: false,
                tokenValidityDays: 7,
                cooldownDays: 14,
                defaultSampleRate: 100,
            );
        }

        try {
            $sslSettings = $this->sslService?->getSettings() ?? new \App\DTOs\SslSettingsDto(
                forceHttps: false,
                hstsEnabled: false,
                hstsMaxAge: 31536000,
                hstsIncludeSubdomains: false,
                hstsPreload: false,
                certificateDetails: null,
            );
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der SSL-Einstellungen: ' . $e->getMessage());
            $sslSettings = new \App\DTOs\SslSettingsDto(
                forceHttps: false,
                hstsEnabled: false,
                hstsMaxAge: 31536000,
                hstsIncludeSubdomains: false,
                hstsPreload: false,
                certificateDetails: null,
            );
        }

        try {
            $systemHealth = $this->systemHealthService->getSystemHealth();
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden des System-Health-Status: ' . $e->getMessage());
            $systemHealth = [];
        }

        try {
            $maintenanceStatus = $this->maintenanceService->getReadinessStatus($userId);
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden des Wartungsstatus: ' . $e->getMessage());
            $maintenanceStatus = [];
        }

        $migrationService = new \App\Services\DatabaseMigrationService();

        $requestedDoc = (string) $request->query('doc', 'TECHNICAL_DOCUMENTATION.md');
        $docCatalog = $this->getDocumentationCatalog();
        [$selectedDoc, $targetPath, $docContent, $selectedDocTitle] = $this->resolveDocPath($requestedDoc);
        $techDocHtml = \App\Core\MarkdownHelper::render($docContent, '/documentation/admin', $selectedDoc);
        $techDocSize = strlen($docContent);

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

        try {
            $stateMachineConfig = $this->ticketStateMachine->getConfiguration();
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der Statusübergangs-Konfiguration: ' . $e->getMessage());
            $stateMachineConfig = TicketStateMachine::createItilDefaultConfig();
        }

        $procurementPdfSettings = $this->procurementPdfService->getPdfSettings();
        $appearanceSettings     = $this->colorSchemeService->getSettings();
        $localizationSettings   = $this->localeService->getSettings();
        $localeCoverageStats    = $this->localeService->getLocaleCoverageStats();

        try {
            $docVisibilityItems = $this->documentationVisibilityService->getConfigurableItems();
        } catch (Throwable $e) {
            error_log('[SystemSettingsController] Fehler beim Laden der Handbuch-Sichtbarkeit: ' . $e->getMessage());
            $docVisibilityItems = [];
        }

        $orgPositions = [];
        if (!$isIrmEnabled) {
            try {
                $irmRepo = $this->irmRepository ?? new IrmRepository(Database::getConnection());
                $orgPositions = $irmRepo->findAllPositions();
            } catch (Throwable $e) {
                error_log('[SystemSettingsController] Fehler beim Laden der organisatorischen Stellen: ' . $e->getMessage());
                $orgPositions = [];
            }
        }

        $allowedTabs = ['system', 'modules', 'dashboard', 'appearance', 'transitions', 'maintenance', 'ssl', 'csat', 'procurement', 'database', 'documentation'];
        if (!$isIrmEnabled) {
            $allowedTabs[] = 'positions';
        }

        $detectedDbEnv = $this->grantGeneratorService->detectEnvironment((string) $request->server('SERVER_SOFTWARE', ''));

        View::render('admin/settings/index', [
            'pageTitle'                   => Translator::trans('admin_settings.settings.page_title'),
            'config'                      => $csatConfig,
            'sslSettings'                 => $sslSettings,
            'systemHealth'                => $systemHealth,
            'maintenanceStatus'           => $maintenanceStatus,
            'activeTab'                   => in_array($activeTab, $allowedTabs, true) ? $activeTab : 'system',
            'procurementPdfSettings'      => $procurementPdfSettings,
            'appearanceSettings'          => $appearanceSettings,
            'localizationSettings'        => $localizationSettings,
            'localeCoverageStats'         => $localeCoverageStats,
            'colorSchemeCases'            => ColorScheme::cases(),
            'dbInfo'                      => $migrationService->getMaskedActiveDatabaseInfo(),
            'dbHardening'                 => $this->grantGeneratorService->getHardeningStatus(),
            'detectedDbEnvironment'       => $detectedDbEnv,
            'dbEnvironments'              => DeploymentEnvironment::cases(),
            'techDocHtml'                 => $techDocHtml,
            'techDocSize'                 => $techDocSize,
            'docCatalog'                  => $docCatalog,
            'docVisibilityItems'          => $docVisibilityItems,
            'selectedDoc'                 => $selectedDoc,
            'selectedDocTitle'            => $selectedDocTitle,
            'moduleStatuses'              => $moduleStatuses,
            'pendingModuleRequests'       => $pendingModuleRequests,
            'moduleRequestsHistory'       => $moduleRequestsHistory,
            'dashboardWidgets'            => $dashboardWidgets,
            'stateMachineConfig'          => $stateMachineConfig,
            'itilStaffTransitions'        => TicketStateMachine::getItilDefaultStaffTransitions(),
            'itilRequesterTransitions'    => TicketStateMachine::getItilDefaultRequesterTransitions(),
            'flexibleStaffTransitions'    => TicketStateMachine::getFlexibleDefaultStaffTransitions(),
            'flexibleRequesterTransitions'=> TicketStateMachine::getFlexibleDefaultRequesterTransitions(),
            'currentUserId'               => $userId,
            'isIrmEnabled'                => $isIrmEnabled,
            'orgPositions'                => $orgPositions,
        ]);
    }

    public function toggleMaintenance(Request $request): void
    {
        $userId      = (int) Session::get('user_id', 0);
        $currentUser = (array) Session::get('user', []);
        $actorName   = (string) ($currentUser['full_name'] ?? $currentUser['username'] ?? Translator::trans('admin_settings.common.administrator'));
        $action      = (string) $request->input('action', '');

        try {
            if ($action === 'enable' || ($action === '' && !$this->maintenanceService->isActive())) {
                $this->maintenanceService->enable(
                    actorUserId: $userId,
                    actorName:   $actorName,
                    reason:      Translator::trans('admin_settings.maintenance.default_reason'),
                    ipAddress:   $request->ip(),
                    userAgent:   $request->userAgent(),
                );
                Session::flash('success', Translator::trans('admin_settings.maintenance.flash_enabled'));
            } else {
                $this->maintenanceService->disable(
                    actorUserId: $userId,
                    ipAddress:   $request->ip(),
                    userAgent:   $request->userAgent(),
                );
                Session::flash('success', Translator::trans('admin_settings.maintenance.flash_disabled'));
            }
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.maintenance.flash_toggle_error', ['message' => $e->getMessage()]));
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

            Session::flash('success', Translator::trans('admin_settings.csat.flash_saved'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.csat.flash_error', ['message' => $e->getMessage()]));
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

            $cn = $details->commonName ?? Translator::trans('admin_settings.ssl.certificate_fallback');
            Session::flash('success', Translator::trans('admin_settings.ssl.flash_cert_saved', ['cn' => $cn]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.ssl.flash_cert_error', ['message' => $e->getMessage()]));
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

            Session::flash('success', Translator::trans('admin_settings.ssl.flash_cert_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.ssl.flash_cert_delete_error', ['message' => $e->getMessage()]));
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

            Session::flash('success', Translator::trans('admin_settings.ssl.flash_https_saved'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.ssl.flash_https_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/settings?tab=ssl');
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
     * Ermittelt den strukturierten Dokumentationskatalog aus /docs.
     *
     * @return array<string, array<int, array{path: string, filename: string, title: string, size: int}>>
     */
    private function getDocumentationCatalog(): array
    {
        $docsDir = dirname(__DIR__, 3) . '/docs';
        if (!is_dir($docsDir)) {
            return [];
        }

        $masterDocs = [
            'TECHNICAL_DOCUMENTATION.md',
            'ADMIN_MANUAL.md',
            'USER_MANUAL.md',
            'PERMISSIONS.md',
            'roadmap.md',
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
            'module_user_manuals'  => [],
            'module_admin_manuals' => [],
            'architecture'         => [],
            'features'             => [],
        ];

        foreach ($masterDocs as $file) {
            $path = $docsDir . '/' . $file;
            if (file_exists($path)) {
                $catalog['master'][] = [
                    'path'     => $file,
                    'filename' => $file,
                    'title'    => $this->extractDocTitle($path),
                    'size'     => filesize($path) ?: 0,
                ];
            }
        }

        $moduleUserFiles = glob($docsDir . '/modules/user/*.md') ?: [];
        sort($moduleUserFiles);
        foreach ($moduleUserFiles as $filePath) {
            $filename = basename($filePath);
            $relPath = 'modules/user/' . $filename;
            $catalog['module_user_manuals'][] = [
                'path'     => $relPath,
                'filename' => $filename,
                'title'    => $this->extractDocTitle($filePath),
                'size'     => filesize($filePath) ?: 0,
            ];
        }

        $moduleAdminFiles = glob($docsDir . '/modules/admin/*.md') ?: [];
        sort($moduleAdminFiles);
        foreach ($moduleAdminFiles as $filePath) {
            $filename = basename($filePath);
            $relPath = 'modules/admin/' . $filename;
            $catalog['module_admin_manuals'][] = [
                'path'     => $relPath,
                'filename' => $filename,
                'title'    => $this->extractDocTitle($filePath),
                'size'     => filesize($filePath) ?: 0,
            ];
        }

        foreach ($architectureDocs as $file) {
            $path = $docsDir . '/' . $file;
            if (file_exists($path)) {
                $catalog['architecture'][] = [
                    'path'     => $file,
                    'filename' => $file,
                    'title'    => $this->extractDocTitle($path),
                    'size'     => filesize($path) ?: 0,
                ];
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
            $catalog['features'][] = [
                'path'     => $relPath,
                'filename' => $filename,
                'title'    => $this->extractDocTitle($filePath),
                'size'     => filesize($filePath) ?: 0,
            ];
        }

        return $catalog;
    }

    private function extractDocTitle(string $filepath): string
    {
        $content = (string) @file_get_contents($filepath);
        if (preg_match('/^#\s+(.+)$/m', $content, $m)) {
            $title = trim(strip_tags($m[1]));
            return preg_replace('/^ServiceAnker\s*–\s*/u', '', $title) ?: $title;
        }
        return basename($filepath, '.md');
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

        $cleanDoc = str_replace(["\0", '..'], '', trim($requestedDoc));
        if ($cleanDoc === '') {
            $cleanDoc = 'TECHNICAL_DOCUMENTATION.md';
        }

        $targetPath = $docsDir . '/' . ltrim($cleanDoc, '/');
        $realTarget = realpath($targetPath);

        if ($realTarget === false || !str_starts_with($realTarget, $docsDir . DIRECTORY_SEPARATOR) || !str_ends_with($realTarget, '.md')) {
            $realTarget = $docsDir . '/TECHNICAL_DOCUMENTATION.md';
            $cleanDoc = 'TECHNICAL_DOCUMENTATION.md';
        }

        $content = file_exists($realTarget) ? (string) file_get_contents($realTarget) : '';
        $title = $this->extractDocTitle($realTarget);

        return [$cleanDoc, $realTarget, $content, $title];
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
            Response::redirect('/admin/settings?tab=modules');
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

        Response::redirect('/admin/settings?tab=modules');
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
            Response::redirect('/admin/settings?tab=modules');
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

        Response::redirect('/admin/settings?tab=modules');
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

        Response::redirect('/admin/settings?tab=dashboard');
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

        Response::redirect('/admin/settings?tab=documentation');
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

        Response::redirect('/admin/settings?tab=transitions');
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

        Response::redirect('/admin/settings?tab=transitions');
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

        Response::redirect('/admin/settings?tab=procurement');
    }

    /**
     * Speichert das globale Corporate-Farbschema (F-062).
     */
    public function saveAppearance(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        $schemeRaw      = (string) $request->input('color_scheme', ColorScheme::BLUE->value);
        $colorScheme    = ColorScheme::tryFrom($schemeRaw) ?? ColorScheme::BLUE;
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

        Response::redirect('/admin/settings?tab=appearance');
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

        Response::redirect('/admin/settings?tab=system');
    }
}
