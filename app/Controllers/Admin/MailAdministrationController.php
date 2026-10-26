<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\SaveGlobalMailSettingsDto;
use App\DTOs\SaveMailCenterProfileDto;
use App\Exceptions\ValidationException;
use App\Repositories\MailAccountRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\MailAdministrationService;
use App\Services\MailMonitorService;
use Throwable;

final readonly class MailAdministrationController
{
    public function __construct(
        private MailAdministrationService $mailAdminService,
        private MailMonitorService $mailMonitorService,
        private MailAccountRepository $mailAccountRepository,
        private ServiceCenterRepository $serviceCenterRepository,
    ) {}

    public function index(Request $request): void
    {
        $userId   = (int) (Session::get('user_id') ?? 1);
        $userRole = (string) (Session::get('role_slug') ?? 'agent');

        $canManageMail     = Session::hasPermission('mail.manage') && $userRole !== 'revisor';
        $canManageAccounts = Session::hasPermission('mail_account.manage') && $userRole !== 'revisor';
        $canViewAccounts   = Session::hasPermission('mail_account.view') || $canManageAccounts || $userRole === 'admin';
        $canViewMonitor    = Session::hasPermission('mail_monitor.view') || $userRole === 'admin';
        $canManageQueue    = Session::hasPermission('mail_queue.manage') && $userRole !== 'revisor';

        // Bestimme Default-Tab basierend auf Berechtigungen
        $defaultTab = 'overview';
        if (!$canViewMonitor && !$canManageMail && $canViewAccounts) {
            $defaultTab = 'accounts';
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

        $validTabs = ['overview', 'accounts', 'center-profiles', 'queue', 'settings'];
        if (!in_array($activeTab, $validTabs, true)) {
            $activeTab = $defaultTab;
        }

        // Filter & Scoping für Queue/Ingest
        $rawStatus          = (string) $request->input('status', '');
        $actionTaken        = (string) $request->input('action', '');
        $search             = trim((string) $request->input('search', '')) ?: null;
        $page               = max(1, (int) $request->input('page', 1));
        $serviceCenterIdRaw = $request->input('service_center_id');
        $serviceCenterId    = ($serviceCenterIdRaw !== null && $serviceCenterIdRaw !== '') ? (int) $serviceCenterIdRaw : null;

        $allowedCenters = $this->serviceCenterRepository->findAll();
        if ($userRole === 'teamlead') {
            $userCenters = $this->serviceCenterRepository->findCentersForUser($userId);
            if (!empty($userCenters)) {
                $allowedCenterIds = array_map(static fn($c) => $c->id, $userCenters);
                if ($serviceCenterId === null || !in_array($serviceCenterId, $allowedCenterIds, true)) {
                    $serviceCenterId = $userCenters[0]->id;
                }
                $allowedCenters = $userCenters;
            }
        }

        $statusEnum = null;
        if ($rawStatus !== '') {
            $statusEnum = \App\Enums\MailQueueStatus::tryFrom($rawStatus);
        }

        $stats          = $this->mailMonitorService->getStats($serviceCenterId);
        $accounts       = $this->mailAccountRepository->findAll();
        $serviceCenters = $this->serviceCenterRepository->findAll();
        $centerProfiles = $this->mailAdminService->getAllCenterProfiles();
        $globalSettings = $this->mailAdminService->getGlobalSettings();

        $profilesByCenterId = [];
        foreach ($centerProfiles as $cp) {
            $profilesByCenterId[$cp->serviceCenterId] = $cp;
        }

        $offset = ($page - 1) * 25;
        $queueItems = [];
        $ingestLogs = [];
        $totalItems = 0;

        if ($queueSubtab === 'ingest') {
            $ingestLogs = $this->mailMonitorService->getIngestLogs(
                actionTaken:     $actionTaken !== '' ? $actionTaken : null,
                serviceCenterId: $serviceCenterId,
                search:          $search,
                limit:           25,
                offset:          $offset,
            );
            $totalItems = $this->mailMonitorService->countIngestLogs(
                actionTaken:     $actionTaken !== '' ? $actionTaken : null,
                serviceCenterId: $serviceCenterId,
                search:          $search,
            );
        } else {
            $queueItems = $this->mailMonitorService->getQueueItems(
                status:          $statusEnum,
                serviceCenterId: $serviceCenterId,
                search:          $search,
                limit:           25,
                offset:          $offset,
            );
            $totalItems = $this->mailMonitorService->countQueueItems(
                status:          $statusEnum,
                serviceCenterId: $serviceCenterId,
                search:          $search,
            );
        }

        $totalPages = max(1, (int) ceil($totalItems / 25));

        View::render('admin/mail/index', [
            'pageTitle'          => 'Zentrale E-Mail-Administration – ServiceAnker',
            'activeTab'          => $activeTab,
            'queueSubtab'        => $queueSubtab,
            'stats'              => $stats,
            'accounts'           => $accounts,
            'serviceCenters'     => $serviceCenters,
            'centerProfiles'     => $centerProfiles,
            'profilesByCenterId' => $profilesByCenterId,
            'globalSettings'     => $globalSettings,
            'queueItems'         => $queueItems,
            'ingestLogs'         => $ingestLogs,
            'allowedCenters'     => $allowedCenters,
            'serviceCenterId'    => $serviceCenterId,
            'rawStatus'          => $rawStatus,
            'actionTaken'        => $actionTaken,
            'search'             => $search,
            'page'               => $page,
            'totalPages'         => $totalPages,
            'totalItems'         => $totalItems,
            'userRole'           => $userRole,
            'canManageMail'      => $canManageMail,
            'canManageAccounts'  => $canManageAccounts,
            'canViewAccounts'    => $canViewAccounts,
            'canViewMonitor'     => $canViewMonitor,
            'canManageQueue'     => $canManageQueue,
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
            Response::abort($request, 404, 'Service-Center nicht gefunden.');
        }

        $profile  = $this->mailAdminService->getCenterProfile($centerId);
        $accounts = $this->mailAccountRepository->findAll();

        View::render('admin/mail/center_profile_edit', [
            'pageTitle' => "Mail-Profil: {$center->name} – ServiceAnker",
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
            Response::abort($request, 404, 'Service-Center nicht gefunden.');
        }

        $userId    = (int) (Session::get('user_id') ?? 1);
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $inboundRaw  = $request->input('inbound_account_id');
        $outboundRaw = $request->input('outbound_account_id');

        $dto = new SaveMailCenterProfileDto(
            serviceCenterId:          $centerId,
            inboundAccountId:         ($inboundRaw !== null && $inboundRaw !== '') ? (int) $inboundRaw : null,
            outboundAccountId:        ($outboundRaw !== null && $outboundRaw !== '') ? (int) $outboundRaw : null,
            senderDisplayName:        trim((string) $request->input('sender_display_name', '')) ?: null,
            emailSignatureHtml:       trim((string) $request->input('email_signature_html', '')) ?: null,
            emailSignatureText:       trim((string) $request->input('email_signature_text', '')) ?: null,
            autoReplyEnabled:         $request->input('auto_reply_enabled') === '1',
            autoReplySubjectTemplate: trim((string) $request->input('auto_reply_subject_template', '')) ?: 'Eingangsbestätigung: [{ticket_number}] {subject}',
            autoReplyBodyTemplate:    trim((string) $request->input('auto_reply_body_template', '')) ?: null,
        );

        try {
            $this->mailAdminService->saveCenterProfile($dto, $userId, $ipAddress, $userAgent);
            Session::flash('success', "Das E-Mail-Profil für Service-Center '{$center->name}' wurde erfolgreich gespeichert.");
            Response::redirect('/admin/mail?tab=center-profiles');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/mail/center-profiles/{$centerId}/edit");
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern des Profils: ' . $e->getMessage());
            Response::redirect("/admin/mail/center-profiles/{$centerId}/edit");
        }
    }

    public function settings(Request $request): void
    {
        Response::redirect('/admin/mail?tab=settings');
    }

    public function saveSettings(Request $request): void
    {
        $userId    = (int) (Session::get('user_id') ?? 1);
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        $dto = new SaveGlobalMailSettingsDto(
            rateLimitWindowMinutes: (int) $request->input('rate_limit_window_minutes', 15),
            rateLimitMaxEmails:     (int) $request->input('rate_limit_max_emails', 5),
            maxAttachmentSizeMb:    (int) $request->input('max_attachment_size_mb', 10),
            globalDisclaimerHtml:   trim((string) $request->input('global_disclaimer_html', '')) ?: null,
            globalDisclaimerText:   trim((string) $request->input('global_disclaimer_text', '')) ?: null,
            fallbackSenderName:     trim((string) $request->input('fallback_sender_name', 'ServiceAnker Service Desk')),
            fallbackSenderEmail:    trim((string) $request->input('fallback_sender_email', 'servicedesk@serviceanker.local')),
            loopProtectionEnabled:  $request->input('loop_protection_enabled') === '1',
            autoReplyEnabled:       $request->input('auto_reply_enabled') === '1',
        );

        try {
            $this->mailAdminService->saveGlobalSettings($dto, $userId, $ipAddress, $userAgent);
            Session::flash('success', 'Die globalen Mailing-Einstellungen wurden erfolgreich aktualisiert.');
            Response::redirect('/admin/mail?tab=settings');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/mail?tab=settings');
        } catch (Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern der Einstellungen: ' . $e->getMessage());
            Response::redirect('/admin/mail?tab=settings');
        }
    }
}
