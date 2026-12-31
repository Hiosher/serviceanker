<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\LocaleManifestDto;
use App\DTOs\PaginationDto;
use App\DTOs\SaveEmailNotificationTemplateDto;
use App\DTOs\SaveGlobalMailSettingsDto;
use App\DTOs\SaveMailCenterProfileDto;
use App\DTOs\SenderMailboxCheckResultDto;
use App\Enums\SenderMailboxCheckStatus;
use App\Enums\SystemEmailTemplate;
use App\Enums\SystemModule;
use App\Enums\TransferNotificationMode;
use App\Exceptions\ValidationException;
use App\Repositories\MailAccountRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\EmailTemplateService;
use App\Services\LocaleService;
use App\Services\MailAdministrationService;
use App\Services\MailMonitorService;
use App\Services\ModuleManagementService;
use App\Services\ServiceCenterScopeService;
use Throwable;

final readonly class MailAdministrationController
{
    public function __construct(
        private MailAdministrationService $mailAdminService,
        private MailMonitorService $mailMonitorService,
        private MailAccountRepository $mailAccountRepository,
        private ServiceCenterRepository $serviceCenterRepository,
        private EmailTemplateService $emailTemplateService,
        private ?LocaleService $localeService = null,
        private ?ServiceCenterScopeService $scopeService = null,
    ) {}

    public function index(Request $request): void
    {
        $userId = (int) (Session::get('user_id') ?? 0);
        if ($userId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $userRole = (string) (Session::get('role_slug') ?? 'requester');
        $baseRole = (string) (Session::get('base_role') ?? $userRole);
        $isSystemAdmin = ($userRole === 'admin');
        $isRevisor     = Session::isReadOnlyRevisor();
        $isTeamlead    = ($userRole === 'teamlead' || $baseRole === 'teamlead') && !$isSystemAdmin;

        $canManageMail     = Session::hasPermission('mail.manage') && !$isRevisor;
        $canManageAccounts = Session::hasPermission('mail_account.manage') && !$isRevisor;
        $canViewAccounts   = Session::hasPermission('mail_account.view') || $canManageAccounts || $isSystemAdmin;
        $canViewMonitor    = Session::hasPermission('mail_monitor.view') || $isSystemAdmin;
        $canManageQueue    = Session::hasPermission('mail_queue.manage') && !$isRevisor;

        // Bestimme Default-Tab basierend auf Berechtigungen (Teamlead mit mail_monitor.view landet direkt im Monitor)
        $defaultTab = 'overview';
        if (!$canViewMonitor && !$canManageMail && $canViewAccounts) {
            $defaultTab = 'accounts';
        } elseif ($canViewMonitor && !$canManageMail && !$canManageAccounts && !$isRevisor && !$isSystemAdmin) {
            $defaultTab = 'queue';
        }

        $activeTab = (string) $request->input('tab', $defaultTab);
        if ($activeTab === 'ingest') {
            $activeTab = 'queue';
            $queueSubtab = 'ingest';
        } else {
            $queueSubtab = (string) $request->input('subtab', 'queue');
            if ($queueSubtab !== 'ingest') {
                $queueSubtab = 'queue';
            }
        }

        $validTabs = ['overview', 'accounts', 'center-profiles', 'templates', 'queue', 'settings'];
        if (!in_array($activeTab, $validTabs, true)) {
            $activeTab = $defaultTab;
        }
        if ($activeTab === 'queue' && !$canViewMonitor) {
            $activeTab = $defaultTab;
        }

        $canViewTemplates = $canManageMail || $isRevisor || $isSystemAdmin;

        // Filter & Scoping für Queue/Ingest inkl. strikter Isolation vertraulicher Service-Center
        $rawStatus          = (string) $request->input('status', '');
        $actionTaken        = (string) $request->input('action', '');
        $search             = trim((string) $request->input('search', '')) ?: null;
        $page               = max(1, (int) $request->input('page', 1));
        $serviceCenterIdRaw = $request->input('service_center_id');
        $serviceCenterId    = ($serviceCenterIdRaw !== null && $serviceCenterIdRaw !== '') ? (int) $serviceCenterIdRaw : null;

        $hasGlobalCenterView = $isSystemAdmin || $isRevisor || Session::hasPermission('service_center.view_all');
        $allCenters          = $this->serviceCenterRepository->findAll();
        $userCenters         = $this->serviceCenterRepository->findCentersForUser($userId);
        $leadCenters         = $this->scopeService !== null
            ? $this->scopeService->resolveLeadCenters($userId, $userRole, $isRevisor)
            : $this->serviceCenterRepository->findLeadCentersForUser($userId);
        $memberCenterIds     = array_values(array_map(static fn($c) => (int) $c->id, $userCenters));
        $leadCenterIds       = array_values(array_map(static fn($c) => (int) $c->id, $leadCenters));

        $allowedServiceCenterIds    = null;
        $restrictConfidential       = false;
        $includeUnscopedSystemMails = $isSystemAdmin || $isRevisor;

        if (!$hasGlobalCenterView) {
            // F-095 Fail-Closed: Nicht-Admin ohne service_center.view_all sieht im Mail-Monitor ausschließlich seine SC-Lead-Center
            $allowedCenters = $leadCenters;
            $allowedServiceCenterIds = $leadCenterIds;
            $includeUnscopedSystemMails = false;
            if ($leadCenterIds === []) {
                $serviceCenterId = null;
            } elseif ($serviceCenterId === null || !in_array($serviceCenterId, $leadCenterIds, true)) {
                $serviceCenterId = $leadCenterIds[0];
            }
        } else {
            $allowedCenters = $allCenters;
        }

        $statusEnum = null;
        if ($rawStatus !== '') {
            $statusEnum = \App\Enums\MailQueueStatus::tryFrom($rawStatus);
        }

        $stats = $canViewMonitor
            ? $this->mailMonitorService->getStats(
                serviceCenterId:            $serviceCenterId,
                allowedServiceCenterIds:    $allowedServiceCenterIds,
                restrictConfidential:       $restrictConfidential,
                memberServiceCenterIds:     $memberCenterIds,
                includeUnscopedSystemMails: $includeUnscopedSystemMails,
            )
            : new \App\DTOs\MailMonitorStatsDto(0, 0, 0, 0, 0, 0, 0, 0);

        $accounts       = $canViewAccounts ? $this->mailAccountRepository->findAll() : [];
        $serviceCenters = $hasGlobalCenterView ? $allCenters : $allowedCenters;
        $centerProfiles = $this->mailAdminService->getAllCenterProfiles();
        $globalSettings = $this->mailAdminService->getGlobalSettings();

        $senderMailboxCheckView = null;
        if ($canManageMail) {
            $senderCheckResult = $this->mailAdminService->checkSenderInboundMailbox(
                email:             $globalSettings->fallbackSenderEmail,
                preloadedAccounts: $canViewAccounts ? $accounts : null,
            );
            $senderMailboxCheckView = $this->buildSenderMailboxCheckPayload(
                result:            $senderCheckResult,
                canManageAccounts: $canManageAccounts,
                canViewAccounts:   $canViewAccounts,
            );
        }

        $profilesByCenterId = [];
        foreach ($centerProfiles as $cp) {
            $profilesByCenterId[$cp->serviceCenterId] = $cp;
        }

        $queueItems = [];
        $ingestLogs = [];
        $totalItems = 0;
        $pagination = null;

        if ($canViewMonitor) {
            if ($queueSubtab === 'ingest') {
                $totalItems = $this->mailMonitorService->countIngestLogs(
                    actionTaken:                $actionTaken !== '' ? $actionTaken : null,
                    serviceCenterId:            $serviceCenterId,
                    search:                     $search,
                    allowedServiceCenterIds:    $allowedServiceCenterIds,
                    restrictConfidential:       $restrictConfidential,
                    memberServiceCenterIds:     $memberCenterIds,
                    includeUnscopedSystemMails: $includeUnscopedSystemMails,
                );
                $pagination = PaginationDto::fromRequest(
                    request:     $request,
                    totalItems:  $totalItems,
                    basePath:    '/admin/mail',
                    queryParams: [
                        'tab'               => 'queue',
                        'subtab'            => $queueSubtab,
                        'service_center_id' => $serviceCenterId,
                        'status'            => $rawStatus,
                        'action'            => $actionTaken,
                        'search'            => $search,
                    ],
                );
                $ingestLogs = $this->mailMonitorService->getIngestLogs(
                    actionTaken:                $actionTaken !== '' ? $actionTaken : null,
                    serviceCenterId:            $serviceCenterId,
                    search:                     $search,
                    limit:                      $pagination->limit(),
                    offset:                     $pagination->offset(),
                    allowedServiceCenterIds:    $allowedServiceCenterIds,
                    restrictConfidential:       $restrictConfidential,
                    memberServiceCenterIds:     $memberCenterIds,
                    includeUnscopedSystemMails: $includeUnscopedSystemMails,
                );
            } else {
                $totalItems = $this->mailMonitorService->countQueueItems(
                    status:                     $statusEnum,
                    serviceCenterId:            $serviceCenterId,
                    search:                     $search,
                    allowedServiceCenterIds:    $allowedServiceCenterIds,
                    restrictConfidential:       $restrictConfidential,
                    memberServiceCenterIds:     $memberCenterIds,
                    includeUnscopedSystemMails: $includeUnscopedSystemMails,
                );
                $pagination = PaginationDto::fromRequest(
                    request:     $request,
                    totalItems:  $totalItems,
                    basePath:    '/admin/mail',
                    queryParams: [
                        'tab'               => 'queue',
                        'subtab'            => $queueSubtab,
                        'service_center_id' => $serviceCenterId,
                        'status'            => $rawStatus,
                        'action'            => $actionTaken,
                        'search'            => $search,
                    ],
                );
                $queueItems = $this->mailMonitorService->getQueueItems(
                    status:                     $statusEnum,
                    serviceCenterId:            $serviceCenterId,
                    search:                     $search,
                    limit:                      $pagination->limit(),
                    offset:                     $pagination->offset(),
                    allowedServiceCenterIds:    $allowedServiceCenterIds,
                    restrictConfidential:       $restrictConfidential,
                    memberServiceCenterIds:     $memberCenterIds,
                    includeUnscopedSystemMails: $includeUnscopedSystemMails,
                );
            }
        }

        $page = $pagination?->page ?? 1;
        $totalPages = $pagination?->totalPages() ?? 1;

        $templateScopeRaw      = (string) $request->input('tpl_sc', '');
        $templateScopeCenterId = ($templateScopeRaw !== '' && ctype_digit($templateScopeRaw) && (int) $templateScopeRaw > 0)
            ? (int) $templateScopeRaw
            : null;

        $allowedCenterIds = array_map(static fn($c) => $c->id, $allowedCenters);
        if ($templateScopeCenterId !== null && $isTeamlead && !in_array($templateScopeCenterId, $allowedCenterIds, true)) {
            $templateScopeCenterId = $allowedCenterIds[0] ?? null;
        }

        $availableTemplateLocales = $this->resolveAvailableTemplateLocales();
        $templateLocaleRaw        = (string) $request->input('tpl_locale', (string) $request->input('locale', ''));
        $templateLocale           = $this->resolveTemplateLocale($templateLocaleRaw, $availableTemplateLocales);
        if (!isset($availableTemplateLocales[$templateLocale])) {
            $manifest = LocaleRegistry::get($templateLocale);
            if ($manifest !== null) {
                $availableTemplateLocales[$templateLocale] = $manifest;
            }
        }

        $templateGroups = $canViewTemplates
            ? $this->emailTemplateService->getTemplatesOverview($templateScopeCenterId, true, $templateLocale)
            : [];
        $templateCount = 0;
        foreach ($templateGroups as $group) {
            $templateCount += count($group['items']);
        }

        View::render('admin/mail/index', [
            'pageTitle'                => Translator::trans('emails.admin.page_title'),
            'activeTab'                => $activeTab,
            'queueSubtab'              => $queueSubtab,
            'stats'                    => $stats,
            'accounts'                 => $accounts,
            'serviceCenters'           => $serviceCenters,
            'centerProfiles'           => $centerProfiles,
            'profilesByCenterId'       => $profilesByCenterId,
            'globalSettings'           => $globalSettings,
            'queueItems'               => $queueItems,
            'ingestLogs'               => $ingestLogs,
            'allowedCenters'           => $allowedCenters,
            'serviceCenterId'          => $serviceCenterId,
            'rawStatus'                => $rawStatus,
            'actionTaken'              => $actionTaken,
            'search'                   => $search,
            'page'                     => $page,
            'totalPages'               => $totalPages,
            'totalItems'               => $totalItems,
            'pagination'               => $pagination,
            'userRole'                 => $userRole,
            'canManageMail'            => $canManageMail,
            'canManageAccounts'        => $canManageAccounts,
            'canViewAccounts'          => $canViewAccounts,
            'canViewMonitor'           => $canViewMonitor,
            'canManageQueue'           => $canManageQueue,
            'canViewTemplates'         => $canViewTemplates,
            'templateGroups'           => $templateGroups,
            'templateCount'            => $templateCount,
            'templateScopeCenterId'    => $templateScopeCenterId,
            'templateLocale'           => $templateLocale,
            'availableTemplateLocales' => $availableTemplateLocales,
            'senderMailboxCheckView'   => $senderMailboxCheckView,
        ]);
    }

    public function centerProfiles(Request $request): void
    {
        Response::redirect('/admin/mail?tab=center-profiles');
    }

    public function editCenterProfile(Request $request): void
    {
        $centerId = (int) $request->param('id');
        $center   = $this->serviceCenterRepository->findById($centerId);

        if ($center === null) {
            Response::abort($request, 404, Translator::trans('emails.admin.messages.service_center_not_found'));
        }

        // SA-L04: Einheitliches SC-Lead-/Admin-Scoping auch für Center-Profile
        $userId = (int) (Session::get('user_id') ?? 0);
        $userRole = (string) (Session::get('role_slug') ?? 'requester');
        if (!$this->canEditTemplateScope($userId, $userRole, $centerId) && !Session::hasPermission('service_center.view_all')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }

        $profile  = $this->mailAdminService->getCenterProfile($centerId);
        $accounts = $this->mailAccountRepository->findAll();

        View::render('admin/mail/center_profile_edit', [
            'pageTitle' => Translator::trans('emails.admin.center_profile_page_title', ['center' => $center->name]),
            'center'    => $center,
            'profile'   => $profile,
            'accounts'  => $accounts,
        ]);
    }

    public function saveCenterProfile(Request $request): void
    {
        $centerId = (int) $request->param('id');
        $center   = $this->serviceCenterRepository->findById($centerId);

        if ($center === null) {
            Response::abort($request, 404, Translator::trans('emails.admin.messages.service_center_not_found'));
        }

        $userId    = (int) (Session::get('user_id') ?? 0);
        $userRole  = (string) (Session::get('role_slug') ?? 'requester');
        // SA-L04: Einheitliches SC-Lead-/Admin-Scoping beim Speichern von Center-Profilen
        if (!$this->canEditTemplateScope($userId, $userRole, $centerId) && !Session::hasPermission('service_center.view_all')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $inboundRaw  = $request->input('inbound_account_id');
        $outboundRaw = $request->input('outbound_account_id');
        $transferModeRaw = trim((string) $request->input('transfer_notification_mode', TransferNotificationMode::AGENTS->value));
        $transferMode = TransferNotificationMode::tryFrom($transferModeRaw) ?? TransferNotificationMode::AGENTS;
        $transferEmailRaw = trim((string) $request->input('transfer_notification_email', ''));

        $dto = new SaveMailCenterProfileDto(
            serviceCenterId:           $centerId,
            inboundAccountId:          ($inboundRaw !== null && $inboundRaw !== '') ? (int) $inboundRaw : null,
            outboundAccountId:         ($outboundRaw !== null && $outboundRaw !== '') ? (int) $outboundRaw : null,
            senderDisplayName:         trim((string) $request->input('sender_display_name', '')) ?: null,
            emailSignatureHtml:        trim((string) $request->input('email_signature_html', '')) ?: null,
            emailSignatureText:        trim((string) $request->input('email_signature_text', '')) ?: null,
            autoReplyEnabled:          $request->input('auto_reply_enabled') === '1',
            autoReplySubjectTemplate:  trim((string) $request->input('auto_reply_subject_template', '')) ?: Translator::trans('emails.admin.center_edit.subject_default'),
            autoReplyBodyTemplate:     trim((string) $request->input('auto_reply_body_template', '')) ?: null,
            transferNotificationMode:  $transferMode,
            transferNotificationEmail: $transferEmailRaw !== '' ? $transferEmailRaw : null,
        );

        try {
            $this->mailAdminService->saveCenterProfile($dto, $userId, $ipAddress, $userAgent);
            Session::flash('success', Translator::trans('emails.admin.messages.center_profile_saved', ['center' => $center->name]));
            Response::redirect('/admin/mail?tab=center-profiles');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/mail/center-profiles/{$centerId}/edit");
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('emails.admin.messages.center_profile_save_error', ['message' => $e->getMessage()]));
            Response::redirect("/admin/mail/center-profiles/{$centerId}/edit");
        }
    }

    public function settings(Request $request): void
    {
        Response::redirect('/admin/mail?tab=settings');
    }

    public function saveSettings(Request $request): void
    {
        $userId    = (int) (Session::get('user_id') ?? 0);
        $userRole  = (string) (Session::get('role_slug') ?? 'requester');
        // SA-L04: Globale Mail-Einstellungen nur für Administratoren (oder service_center.view_all + mail.manage)
        if (!$this->canEditTemplateScope($userId, $userRole, null) && !Session::hasPermission('service_center.view_all')) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
            return;
        }
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $dto = new SaveGlobalMailSettingsDto(
            rateLimitWindowMinutes:  (int) $request->input('rate_limit_window_minutes', 15),
            rateLimitMaxEmails:      (int) $request->input('rate_limit_max_emails', 5),
            maxAttachmentSizeMb:     (int) $request->input('max_attachment_size_mb', 10),
            globalDisclaimerHtml:    trim((string) $request->input('global_disclaimer_html', '')) ?: null,
            globalDisclaimerText:    trim((string) $request->input('global_disclaimer_text', '')) ?: null,
            fallbackSenderName:      trim((string) $request->input('fallback_sender_name', 'ServiceAnker Service Desk')),
            fallbackSenderEmail:     trim((string) $request->input('fallback_sender_email', 'servicedesk@serviceanker.local')),
            loopProtectionEnabled:   $request->input('loop_protection_enabled') === '1',
            autoReplyEnabled:        $request->input('auto_reply_enabled') === '1',
            quarantineRetentionDays: (int) $request->input('quarantine_retention_days', 30),
        );

        try {
            $this->mailAdminService->saveGlobalSettings($dto, $userId, $ipAddress, $userAgent);
            $mailboxCheck = $this->mailAdminService->checkSenderInboundMailbox($dto->fallbackSenderEmail);

            if ($mailboxCheck->status === SenderMailboxCheckStatus::INACTIVE) {
                Session::flash('warning', Translator::trans('emails.admin.messages.settings_saved_mailbox_inactive', [
                    'email' => $mailboxCheck->email,
                    'name'  => (string) $mailboxCheck->accountName,
                ]));
            } elseif ($mailboxCheck->status === SenderMailboxCheckStatus::MISSING) {
                Session::flash('warning', Translator::trans('emails.admin.messages.settings_saved_mailbox_missing', [
                    'email' => $mailboxCheck->email,
                ]));
            } else {
                Session::flash('success', Translator::trans('emails.admin.messages.settings_saved'));
            }
            Response::redirect('/admin/mail?tab=settings');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/mail?tab=settings');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('emails.admin.messages.settings_save_error', ['message' => $e->getMessage()]));
            Response::redirect('/admin/mail?tab=settings');
        }
    }

    public function checkSenderMailbox(Request $request): void
    {
        $userId = (int) (Session::get('user_id') ?? 0);
        if ($userId <= 0) {
            Response::jsonError(Translator::trans('errors.http.401_message'), 401);
        }

        $userRole  = (string) (Session::get('role_slug') ?? 'requester');
        $isRevisor = Session::isReadOnlyRevisor();
        // SA-L04: Konsistente Zugriffsprüfung analog zu saveSettings()
        if ($isRevisor || (!$this->canEditTemplateScope($userId, $userRole, null) && !Session::hasPermission('service_center.view_all'))) {
            Response::jsonError(Translator::trans('errors.http.403_message'), 403);
        }

        $isSystemAdmin     = ($userRole === 'admin');
        $canManageAccounts = Session::hasPermission('mail_account.manage') && !$isRevisor;
        $canViewAccounts   = Session::hasPermission('mail_account.view') || $canManageAccounts || $isSystemAdmin;

        $email  = trim((string) $request->input('email', ''));
        $result = $this->mailAdminService->checkSenderInboundMailbox($email);

        Response::jsonSuccess($this->buildSenderMailboxCheckPayload(
            result:            $result,
            canManageAccounts: $canManageAccounts,
            canViewAccounts:   $canViewAccounts,
        ));
    }

    public function editTemplate(Request $request): void
    {
        $key      = (string) $request->param('key');
        $template = SystemEmailTemplate::tryFrom($key);
        if ($template === null) {
            Response::abort($request, 404, Translator::trans('emails.admin.messages.template_not_found'));
        }

        $userId   = (int) (Session::get('user_id') ?? 0);
        $userRole = (string) (Session::get('role_slug') ?? 'agent');

        $scRaw           = (string) $request->input('sc', '');
        $serviceCenterId = ($scRaw !== '' && ctype_digit($scRaw) && (int) $scRaw > 0) ? (int) $scRaw : null;

        if ($serviceCenterId !== null && !$template->supportsServiceCenterOverride()) {
            $serviceCenterId = null;
        }

        $serviceCenter = null;
        if ($serviceCenterId !== null) {
            $serviceCenter = $this->serviceCenterRepository->findById($serviceCenterId);
            if ($serviceCenter === null) {
                Response::abort($request, 404, Translator::trans('emails.admin.messages.service_center_not_found'));
            }
            // SA-AUD-M08: Vertrauliches Service-Center vor unberechtigtem Zugriff über ?sc=<id> schützen
            if ($serviceCenter->isConfidential) {
                $hasGlobalCenterView = $userRole === 'admin'
                    || Session::isReadOnlyRevisor()
                    || Session::hasPermission('service_center.view_all');
                if (!$hasGlobalCenterView && ($userId <= 0 || !$this->serviceCenterRepository->isUserAssignedToCenter($serviceCenter->id, $userId))) {
                    Response::abort($request, 403, Translator::trans('errors.http.403_message'));
                }
            }
        }

        $availableTemplateLocales = $this->resolveAvailableTemplateLocales();
        $templateLocale           = $this->resolveTemplateLocale((string) $request->input('locale', ''), $availableTemplateLocales);
        if (!isset($availableTemplateLocales[$templateLocale])) {
            $manifest = LocaleRegistry::get($templateLocale);
            if ($manifest !== null) {
                $availableTemplateLocales[$templateLocale] = $manifest;
            }
        }

        $canEditScope = $this->canEditTemplateScope($userId, $userRole, $serviceCenterId);
        $resolved     = $this->emailTemplateService->resolveEffectiveTemplate($template, $serviceCenterId, $templateLocale);

        View::render('admin/mail/template_edit', [
            'pageTitle'                => Translator::trans('emails.admin.template_edit_page_title', ['template' => $template->label()]),
            'template'                 => $template,
            'resolved'                 => $resolved,
            'serviceCenterId'          => $serviceCenterId,
            'serviceCenter'            => $serviceCenter,
            'canEditScope'             => $canEditScope,
            'placeholders'             => $template->placeholders(),
            'templateLocale'           => $templateLocale,
            'availableTemplateLocales' => $availableTemplateLocales,
        ]);
    }

    public function saveTemplate(Request $request): void
    {
        $key      = (string) $request->param('key');
        $template = SystemEmailTemplate::tryFrom($key);
        if ($template === null) {
            Response::abort($request, 404, Translator::trans('emails.admin.messages.template_not_found'));
        }

        $userId    = (int) (Session::get('user_id') ?? 0);
        $userRole  = (string) (Session::get('role_slug') ?? 'agent');
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $scRaw           = (string) $request->input('service_center_id', '');
        $serviceCenterId = ($scRaw !== '' && ctype_digit($scRaw) && (int) $scRaw > 0) ? (int) $scRaw : null;

        if (!$this->canEditTemplateScope($userId, $userRole, $serviceCenterId)) {
            Response::abort($request, 403, Translator::trans('emails.admin.messages.template_edit_forbidden'));
        }

        $availableTemplateLocales = $this->resolveAvailableTemplateLocales();
        $templateLocale           = $this->resolveTemplateLocale((string) $request->input('locale', ''), $availableTemplateLocales);

        $redirectBase = $this->buildTemplatesOverviewUrl($serviceCenterId, $templateLocale);
        $editUrl      = $this->buildTemplateEditUrl($template, $serviceCenterId, $templateLocale);

        $dto = new SaveEmailNotificationTemplateDto(
            templateKey:     $template,
            serviceCenterId: $serviceCenterId,
            subjectTemplate: (string) $request->input('subject_template', ''),
            bodyTemplate:    (string) $request->input('body_template', ''),
            isActive:        $template->isMandatory() || $request->input('is_active') === '1',
            locale:          $templateLocale,
        );

        try {
            $this->emailTemplateService->saveTemplate($dto, $userId, $ipAddress, $userAgent);
            Session::flash('success', Translator::trans('emails.admin.messages.template_saved', [
                'template' => $template->label(),
                'locale'   => strtoupper($templateLocale),
            ]));
            Response::redirect($redirectBase);
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($editUrl);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('emails.admin.messages.template_save_error', ['message' => $e->getMessage()]));
            Response::redirect($editUrl);
        }
    }

    public function resetTemplate(Request $request): void
    {
        $key      = (string) $request->param('key');
        $template = SystemEmailTemplate::tryFrom($key);
        if ($template === null) {
            Response::abort($request, 404, Translator::trans('emails.admin.messages.template_not_found'));
        }

        $userId    = (int) (Session::get('user_id') ?? 0);
        $userRole  = (string) (Session::get('role_slug') ?? 'agent');
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $scRaw           = (string) $request->input('service_center_id', '');
        $serviceCenterId = ($scRaw !== '' && ctype_digit($scRaw) && (int) $scRaw > 0) ? (int) $scRaw : null;

        if (!$this->canEditTemplateScope($userId, $userRole, $serviceCenterId)) {
            Response::abort($request, 403, Translator::trans('emails.admin.messages.template_reset_forbidden'));
        }

        $availableTemplateLocales = $this->resolveAvailableTemplateLocales();
        $templateLocale           = $this->resolveTemplateLocale((string) $request->input('locale', ''), $availableTemplateLocales);
        $redirectBase             = $this->buildTemplatesOverviewUrl($serviceCenterId, $templateLocale);

        try {
            $deleted = $this->emailTemplateService->resetTemplate(
                $template,
                $serviceCenterId,
                $userId,
                $ipAddress,
                $userAgent,
                $templateLocale,
            );
            if ($deleted) {
                $msgKey = $serviceCenterId !== null
                    ? 'emails.admin.messages.template_reset_center'
                    : 'emails.admin.messages.template_reset_global';
                Session::flash('success', Translator::trans($msgKey, [
                    'template' => $template->label(),
                    'locale'   => strtoupper($templateLocale),
                ]));
            } else {
                Session::flash('info', Translator::trans('emails.admin.messages.template_reset_none'));
            }
            Response::redirect($redirectBase);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('emails.admin.messages.template_reset_error', ['message' => $e->getMessage()]));
            Response::redirect($redirectBase);
        }
    }

    /**
     * @return array<string, LocaleManifestDto>
     */
    private function resolveAvailableTemplateLocales(): array
    {
        try {
            $service = $this->localeService ?? new LocaleService();
            $enabled = $service->getEnabledManifests();
            if ($enabled !== []) {
                return $enabled;
            }
        } catch (Throwable) {
            // Fallback auf alle installierten Sprachpakete
        }

        $installed = LocaleRegistry::all();
        if ($installed !== []) {
            return $installed;
        }

        $fallback = LocaleRegistry::defaultFallbackManifest();
        return [$fallback->code => $fallback];
    }

    /**
     * @param array<string, LocaleManifestDto> $availableManifests
     */
    private function resolveTemplateLocale(string $rawLocale, array $availableManifests): string
    {
        $clean = trim($rawLocale);
        if ($clean !== '' && LocaleRegistry::isValidCode($clean)) {
            if (isset($availableManifests[$clean]) || LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        $current = LocaleContext::current();
        if (isset($availableManifests[$current])) {
            return $current;
        }

        $first = array_key_first($availableManifests);
        return is_string($first) ? $first : LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }

    private function buildTemplatesOverviewUrl(?int $serviceCenterId, string $locale): string
    {
        $query = ['tab' => 'templates', 'tpl_locale' => $locale];
        if ($serviceCenterId !== null) {
            $query['tpl_sc'] = $serviceCenterId;
        }

        return '/admin/mail?' . http_build_query($query);
    }

    private function buildTemplateEditUrl(SystemEmailTemplate $template, ?int $serviceCenterId, string $locale): string
    {
        $query = ['locale' => $locale];
        if ($serviceCenterId !== null) {
            $query['sc'] = $serviceCenterId;
        }

        return '/admin/mail/templates/' . rawurlencode($template->value) . '/edit?' . http_build_query($query);
    }

    private function canEditTemplateScope(int $userId, string $userRole, ?int $serviceCenterId): bool
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('mail.manage')) {
            return false;
        }

        if ($userRole !== 'admin') {
            if ($serviceCenterId === null) {
                return false;
            }
            if ($this->scopeService !== null) {
                return $this->scopeService->canLeadCenter($userId, $userRole, $serviceCenterId, false);
            }
            return $this->serviceCenterRepository->isUserLeadOfCenter($serviceCenterId, $userId);
        }

        return true;
    }

    /**
     * Erzeugt das lokalisierte Diagnose-Payload für SSR-Ansicht und Live-API-Endpunkt aus einer Quelle.
     *
     * @return array<string, mixed>
     */
    private function buildSenderMailboxCheckPayload(
        SenderMailboxCheckResultDto $result,
        bool $canManageAccounts,
        bool $canViewAccounts,
    ): array {
        $ingestModulesActive = $this->areInboundModulesActive();

        $actionType = null;
        $actionUrl  = null;
        if ($canManageAccounts) {
            if ($result->accountId !== null) {
                $actionUrl  = '/admin/mail-accounts/' . $result->accountId . '/edit';
                $actionType = $result->status === SenderMailboxCheckStatus::ACTIVE ? 'edit_open' : 'edit_enable';
            } elseif ($result->status === SenderMailboxCheckStatus::MISSING) {
                $actionUrl  = '/admin/mail-accounts/create?email=' . rawurlencode($result->email);
                $actionType = 'create';
            }
        } elseif ($canViewAccounts && $result->status !== SenderMailboxCheckStatus::INVALID) {
            $actionType = 'switch_accounts';
        }

        $title = match ($result->status) {
            SenderMailboxCheckStatus::ACTIVE   => Translator::trans('emails.admin.settings.sender_check_active_title'),
            SenderMailboxCheckStatus::INACTIVE => Translator::trans('emails.admin.settings.sender_check_inactive_title'),
            SenderMailboxCheckStatus::MISSING  => Translator::trans('emails.admin.settings.sender_check_missing_title'),
            SenderMailboxCheckStatus::INVALID  => Translator::trans('emails.admin.settings.sender_check_invalid_title'),
        };

        $message = match ($result->status) {
            SenderMailboxCheckStatus::ACTIVE => Translator::trans(
                $result->matchedViaGraphUpn
                    ? 'emails.admin.settings.sender_check_active_upn_msg'
                    : 'emails.admin.settings.sender_check_active_msg',
                [
                    'email'    => $result->email,
                    'name'     => (string) $result->accountName,
                    'provider' => (string) $result->providerLabel,
                ],
            ),
            SenderMailboxCheckStatus::INACTIVE => Translator::trans(
                $result->matchedViaGraphUpn
                    ? 'emails.admin.settings.sender_check_inactive_upn_msg'
                    : 'emails.admin.settings.sender_check_inactive_msg',
                [
                    'email'    => $result->email,
                    'name'     => (string) $result->accountName,
                    'provider' => (string) $result->providerLabel,
                ],
            ),
            SenderMailboxCheckStatus::MISSING => Translator::trans('emails.admin.settings.sender_check_missing_msg', [
                'email' => $result->email,
            ]),
            SenderMailboxCheckStatus::INVALID => Translator::trans('emails.admin.settings.sender_check_invalid_msg'),
        };

        $subNotes = [];
        if ($result->status === SenderMailboxCheckStatus::ACTIVE && $result->lastPollStatus === 'failed') {
            $subNotes[] = Translator::trans('emails.admin.settings.sender_check_poll_failed_note');
        }
        if ($result->status === SenderMailboxCheckStatus::ACTIVE && !$ingestModulesActive) {
            $subNotes[] = Translator::trans('emails.admin.settings.sender_check_ingest_paused_note');
        }

        $actionLabel = match ($actionType) {
            'edit_open'       => Translator::trans('emails.admin.settings.sender_check_action_open'),
            'edit_enable'     => Translator::trans('emails.admin.settings.sender_check_action_enable'),
            'create'          => Translator::trans('emails.admin.settings.sender_check_action_create'),
            'switch_accounts' => Translator::trans('emails.admin.settings.sender_check_action_accounts'),
            default           => null,
        };

        return array_merge($result->toArray(), [
            'ingest_modules_active' => $ingestModulesActive,
            'title'                 => $title,
            'message'               => $message,
            'sub_note'              => $subNotes !== [] ? implode(' ', $subNotes) : null,
            'action_type'           => $actionType,
            'action_url'            => $actionUrl,
            'action_label'          => $actionLabel,
        ]);
    }

    private function areInboundModulesActive(): bool
    {
        try {
            $moduleService = new ModuleManagementService();
            return $moduleService->isEnabled(SystemModule::TICKETING)
                || $moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT)
                || $moduleService->isEnabled(SystemModule::APP_PROCUREMENT);
        } catch (Throwable) {
            return false;
        }
    }
}
