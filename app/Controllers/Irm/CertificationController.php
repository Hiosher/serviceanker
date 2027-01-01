<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\CsvSafetyHelper;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\SystemClock;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CaptureSollEntitlementDto;
use App\DTOs\CertificationScheduleOverviewRowDto;
use App\DTOs\CertificationScheduleSettingsDto;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\PaginationDto;
use App\DTOs\RegularizeCertificationItemDto;
use App\DTOs\SaveCertificationScheduleDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignPhase;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmCertificationInterval;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Enums\IrmScheduleComplianceStatus;
use App\Enums\IrmSollCaptureProvisionMode;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmCertificationScheduleRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\IrmCertificationScheduleService;
use App\Services\IrmService;
use Throwable;

final readonly class CertificationController
{
    public function __construct(
        private IrmService $irmService,
        private IrmRepository $irmRepository,
        private CmdbRepository $cmdbRepository,
        private UserRepository $userRepository,
        private ?IrmTargetSystemRepository $targetSystemRepository = null,
        private ?IrmCertificationScheduleService $scheduleService = null,
    ) {}

    public function index(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRevisor = Session::isReadOnlyRevisor();
        $permissions = $this->resolveCurrentPermissions();
        // Nur Audit-/Admin-Rollen sehen fremde Kampagnen; reine Prüfer sehen nur ihre eigenen Kampagnen.
        $canViewAllCampaigns = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.admin');
        $canCreateCampaign = !$isRevisor
            && ($roleSlug === 'admin'
                || Session::hasPermission('irm.certification.review')
                || Session::hasPermission('irm.admin'));
        $canViewSchedules = $canViewAllCampaigns
            || $canCreateCampaign
            || Session::hasPermission('irm.entitlements.manage')
            || Session::hasPermission('irm.ci.manage_entitlements');
        $canEditGlobalSettings = !$isRevisor
            && ($roleSlug === 'admin' || Session::hasPermission('irm.admin'));
        $canExportSchedules = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.reports.export')
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage')
            || Session::hasPermission('irm.ci.manage_entitlements');

        $requestedTab = trim((string) $request->input('tab', 'campaigns'));
        $activeTab = ($requestedTab === 'schedules' && $canViewSchedules) ? 'schedules' : 'campaigns';

        if ($canViewAllCampaigns) {
            $campaigns = $this->irmRepository->findAllCampaigns();
        } else {
            $campaigns = $this->irmRepository->findCampaignsForReviewer($currentUserId);
            if ($campaigns === [] && !$canCreateCampaign && !$canViewSchedules) {
                Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
                return;
            }
        }

        $scheduleService = $this->getScheduleService();
        $allScheduleRows = $canViewSchedules
            ? $scheduleService->buildOverviewRows($currentUserId, $roleSlug, $permissions, $isRevisor)
            : [];
        $scheduleSettings = $scheduleService->getGlobalSettings();

        $scheduleSummary = [
            'total'           => 0,
            'scheduled'       => 0,
            'due_soon'        => 0,
            'overdue_blocked' => 0,
            'active'          => 0,
        ];
        foreach ($allScheduleRows as $row) {
            if ($row->ci->accessControlStatus->allowsRecertification()) {
                $scheduleSummary['total']++;
            }
            if ($row->schedule !== null && $row->schedule->intervalType->isScheduled()) {
                $scheduleSummary['scheduled']++;
            }
            if ($row->complianceStatus === IrmScheduleComplianceStatus::DUE_SOON) {
                $scheduleSummary['due_soon']++;
            }
            if (in_array($row->complianceStatus, [
                IrmScheduleComplianceStatus::OVERDUE,
                IrmScheduleComplianceStatus::BLOCKED,
                IrmScheduleComplianceStatus::AWAITING_SNAPSHOT,
            ], true)) {
                $scheduleSummary['overdue_blocked']++;
            }
            if ($row->complianceStatus === IrmScheduleComplianceStatus::ACTIVE_CAMPAIGN) {
                $scheduleSummary['active']++;
            }
        }

        $rawAcFilter = trim((string) $request->input('access_control', 'relevant'));
        $allowedAcFilters = ['relevant', 'yes', 'unknown', 'no', 'all'];
        $acFilter = in_array($rawAcFilter, $allowedAcFilters, true) ? $rawAcFilter : 'relevant';

        $scheduleFilters = [
            'q'              => trim((string) $request->input('q', '')),
            'status'         => trim((string) $request->input('status', '')),
            'interval'       => trim((string) $request->input('interval', '')),
            'type'           => trim((string) $request->input('type', '')),
            'access_control' => $acFilter,
        ];

        $filteredScheduleRows = $activeTab === 'schedules'
            ? $this->filterScheduleRows($allScheduleRows, $scheduleFilters)
            : $allScheduleRows;

        $loadCreateOptions = $canViewAllCampaigns || $canCreateCampaign || $canViewSchedules;
        $allCisRaw = $loadCreateOptions ? $this->cmdbRepository->findAll() : [];
        $cis = array_values(array_filter(
            $allCisRaw,
            static fn(\App\Models\ConfigurationItem $c): bool => $c->accessControlStatus->allowsRecertification()
        ));
        $users = $loadCreateOptions ? $this->userRepository->findAll() : [];
        $activeUsers = $loadCreateOptions ? $this->userRepository->findAllActive() : [];
        $canEditAccessControlGlobal = !$isRevisor && (
            $roleSlug === 'admin'
            || Session::hasPermission('cmdb.manage')
            || Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage')
        );

        $snapshots = [];
        if ($loadCreateOptions && $this->targetSystemRepository !== null) {
            $snapshots = $this->targetSystemRepository->findSnapshots();
        }

        $pagedCampaigns = PaginationDto::paginateArray(
            allItems:        $campaigns,
            request:         $request,
            basePath:        '/irm/certification',
            queryParams:     [],
            autoModeEnabled: true,
            viewportKey:     'irm_certification',
        );

        $scheduleQueryParams = array_filter([
            'tab'            => 'schedules',
            'q'              => $scheduleFilters['q'] !== '' ? $scheduleFilters['q'] : null,
            'status'         => $scheduleFilters['status'] !== '' ? $scheduleFilters['status'] : null,
            'interval'       => $scheduleFilters['interval'] !== '' ? $scheduleFilters['interval'] : null,
            'type'           => $scheduleFilters['type'] !== '' ? $scheduleFilters['type'] : null,
            'access_control' => $scheduleFilters['access_control'] !== 'relevant' ? $scheduleFilters['access_control'] : null,
        ], static fn($v): bool => $v !== null);

        $pagedSchedules = PaginationDto::paginateArray(
            allItems:        $filteredScheduleRows,
            request:         $request,
            basePath:        '/irm/certification',
            queryParams:     $scheduleQueryParams,
            autoModeEnabled: true,
            viewportKey:     'irm_certification_schedules',
        );

        View::render('irm/certification_index', [
            'activeTab'                  => $activeTab,
            'campaigns'                  => $pagedCampaigns['items'],
            'campaignsTotalCount'        => count($campaigns),
            'pagination'                 => $activeTab === 'schedules' ? $pagedSchedules['pagination'] : $pagedCampaigns['pagination'],
            'scheduleRows'               => $pagedSchedules['items'],
            'scheduleSummary'            => $scheduleSummary,
            'scheduleFilters'            => $scheduleFilters,
            'scheduleSettings'           => $scheduleSettings,
            'scheduleIntervals'          => IrmCertificationInterval::cases(),
            'scheduleStatuses'           => IrmScheduleComplianceStatus::cases(),
            'scheduleCampaignTypes'      => IrmCampaignType::cases(),
            'accessControlStatuses'      => CiAccessControlStatus::cases(),
            'canEditAccessControlGlobal' => $canEditAccessControlGlobal,
            'canViewSchedules'           => $canViewSchedules,
            'canEditGlobalSettings'      => $canEditGlobalSettings,
            'canExportSchedules'         => $canExportSchedules,
            'cis'                        => $cis,
            'users'                      => $users,
            'activeUsers'                => $activeUsers,
            'snapshots'                  => $snapshots,
            'canReview'                  => $canCreateCampaign,
            'canViewActualImports'       => Session::hasPermission('irm.target_systems.import') || Session::hasPermission('irm.audit.view'),
            'canViewEntitlements'        => Session::hasPermission('irm.ci.manage_entitlements') || Session::hasPermission('irm.audit.view'),
            'canViewPositions'           => Session::hasPermission('irm.positions.manage') || Session::hasPermission('irm.audit.view') || Session::hasPermission('system.settings'),
            'preSelectedCiId'            => (int) $request->query('ci_id', 0),
            'preSelectedSnapshotId'      => (int) $request->query('snapshot_id', 0),
            'preSelectedType'            => (string) $request->query('type', 'soll_soll'),
            'pageTitle'                  => Translator::trans('irm.page_titles.certification_index'),
        ]);
    }

    /**
     * Speichert oder aktualisiert den Rezertifizierungs-Turnus eines CIs (F-105).
     */
    public function saveSchedule(Request $request, string $ciId): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.schedules.error_forbidden'));
            return;
        }

        $targetCiId = (int) $ciId;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $returnTo = trim((string) $request->input('return_to', 'schedules'));
        $redirectUrl = $returnTo === 'cmdb' && $targetCiId > 0
            ? '/cmdb/' . $targetCiId
            : '/irm/certification?tab=schedules';

        $interval = IrmCertificationInterval::tryFrom(trim((string) $request->input('interval_type', 'none')))
            ?? IrmCertificationInterval::NONE;
        $campaignType = IrmCampaignType::tryFrom(trim((string) $request->input('campaign_type', 'soll_soll')))
            ?? IrmCampaignType::SOLL_SOLL;

        $nextDueRaw = trim((string) $request->input('next_due_date', ''));
        $reviewerRaw = $request->input('default_reviewer_id');
        $defaultReviewerId = ($reviewerRaw !== null && $reviewerRaw !== '' && (int) $reviewerRaw > 0)
            ? (int) $reviewerRaw
            : null;
        $deadlineRaw = $request->input('deadline_days_override');
        $deadlineOverride = ($deadlineRaw !== null && trim((string) $deadlineRaw) !== '')
            ? (int) $deadlineRaw
            : null;
        $autoStart = filter_var($request->input('auto_start_on_fresh_snapshot', '0'), FILTER_VALIDATE_BOOL);
        $changeReasonRaw = trim((string) $request->input('change_reason', ''));

        $dto = new SaveCertificationScheduleDto(
            ciId:                     $targetCiId,
            intervalType:             $interval,
            campaignType:             $campaignType,
            nextDueDate:              $nextDueRaw !== '' ? $nextDueRaw : null,
            defaultReviewerId:        $defaultReviewerId,
            deadlineDaysOverride:     $deadlineOverride,
            autoStartOnFreshSnapshot: $autoStart,
            changeReason:             $changeReasonRaw !== '' ? $changeReasonRaw : null,
        );

        try {
            $roleSlug = (string) Session::get('role_slug', 'requester');
            $permissions = $this->resolveCurrentPermissions();
            $this->getScheduleService()->saveSchedule(
                dto:               $dto,
                actorUserId:       $actorUserId,
                actorRoleSlug:     $roleSlug,
                actorPermissions:  $permissions,
                isReadOnlyRevisor: false,
                ipAddress:         $request->ip(),
                userAgent:         $request->userAgent(),
            );
            $ci = $this->cmdbRepository->findById($targetCiId);
            Session::flash('success', Translator::trans('irm.schedules.msg_saved', [
                'ci' => $ci !== null ? $ci->name : ('#' . $targetCiId),
            ]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirectUrl);
    }

    /**
     * 1-Klick-Start einer Rezertifizierungs-Kampagne direkt aus der Turnus-Planung (F-105).
     */
    public function startScheduledCampaign(Request $request, string $ciId): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $targetCiId = (int) $ciId;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $returnTo = trim((string) $request->input('return_to', 'schedules'));
        $fallbackUrl = $returnTo === 'cmdb' && $targetCiId > 0
            ? '/cmdb/' . $targetCiId
            : '/irm/certification?tab=schedules';

        try {
            $campaign = $this->getScheduleService()->startCampaignFromSchedule(
                ciId:        $targetCiId,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.schedules.msg_quick_started', [
                'name' => $campaign->name,
            ]));
            Response::redirect('/irm/certification/' . $campaign->id);
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($fallbackUrl);
    }

    /**
     * Speichert die globalen Standardwerte für Rezertifizierungs-Turnusse (`system_settings`, nur `irm.admin`).
     */
    public function saveScheduleSettings(Request $request): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.schedules.error_settings_forbidden'));
            return;
        }

        $actorUserId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($actorUserId <= 0 || ($roleSlug !== 'admin' && !Session::hasPermission('irm.admin'))) {
            Response::abort($request, 403, Translator::trans('irm.schedules.error_settings_forbidden'));
            return;
        }

        $dto = new CertificationScheduleSettingsDto(
            defaultDeadlineDays:         (int) $request->input('default_deadline_days', 14),
            sollIstReminderDays:         (int) $request->input('soll_ist_reminder_days', 14),
            snapshotFreshnessDays:       (int) $request->input('snapshot_freshness_days', 14),
            deadlineWarningDays:         (int) $request->input('deadline_warning_days', 3),
            allowBusinessOwnerSelfGrant: filter_var($request->input('allow_business_owner_self_grant', '0'), FILTER_VALIDATE_BOOL),
        );

        try {
            $this->getScheduleService()->saveGlobalSettings(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.schedules.msg_settings_saved'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        $returnTab = trim((string) $request->input('return_tab', 'schedules'));
        $redirectUrl = $returnTab === 'campaigns'
            ? '/irm/certification'
            : '/irm/certification?tab=schedules';

        Response::redirect($redirectUrl);
    }

    /**
     * Revisionssicherer CSV-Export der Rezertifizierungs-Turnus-Planung (F-105).
     */
    public function exportSchedulesCsv(Request $request): void
    {
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRevisor = Session::isReadOnlyRevisor();
        $permissions = $this->resolveCurrentPermissions();
        $canExport = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.reports.export')
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage')
            || Session::hasPermission('irm.ci.manage_entitlements');

        if (!$canExport) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $allRows = $this->getScheduleService()->buildOverviewRows($currentUserId, $roleSlug, $permissions, $isRevisor);
        $rawAcFilter = trim((string) $request->input('access_control', 'relevant'));
        $allowedAcFilters = ['relevant', 'yes', 'unknown', 'no', 'all'];
        $acFilter = in_array($rawAcFilter, $allowedAcFilters, true) ? $rawAcFilter : 'relevant';
        $filters = [
            'q'              => trim((string) $request->input('q', '')),
            'status'         => trim((string) $request->input('status', '')),
            'interval'       => trim((string) $request->input('interval', '')),
            'type'           => trim((string) $request->input('type', '')),
            'access_control' => $acFilter,
        ];
        $rows = $this->filterScheduleRows($allRows, $filters);

        $filename = 'irm_certification_schedules_' . gmdate('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            return;
        }
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, CsvSafetyHelper::sanitizeRow([
            Translator::trans('irm.schedules.csv_col_ci_number'),
            Translator::trans('irm.schedules.csv_col_ci_name'),
            Translator::trans('irm.schedules.csv_col_ci_status'),
            Translator::trans('irm.schedules.csv_col_access_control'),
            Translator::trans('irm.schedules.csv_col_interval'),
            Translator::trans('irm.schedules.csv_col_campaign_type'),
            Translator::trans('irm.schedules.csv_col_next_due'),
            Translator::trans('irm.schedules.csv_col_deadline_days'),
            Translator::trans('irm.schedules.csv_col_reviewer'),
            Translator::trans('irm.schedules.csv_col_active_entitlements'),
            Translator::trans('irm.schedules.csv_col_last_completed'),
            Translator::trans('irm.schedules.csv_col_compliance'),
            Translator::trans('irm.schedules.csv_col_blocker'),
        ]), ';', '"', '');

        foreach ($rows as $row) {
            $interval = $row->schedule?->intervalType ?? IrmCertificationInterval::NONE;
            $typeLabel = $interval->isScheduled() && $row->schedule !== null
                ? $row->schedule->campaignType->shortLabel()
                : '';
            $lastDone = $row->latestCompletedCampaign !== null
                ? ($row->latestCompletedCampaign->completedAt ?? $row->latestCompletedCampaign->createdAt)->format('Y-m-d H:i:s') . ' UTC'
                : ($row->schedule?->lastCompletedAt !== null ? $row->schedule->lastCompletedAt->format('Y-m-d H:i:s') . ' UTC' : '');

            fputcsv($out, CsvSafetyHelper::sanitizeRow([
                $row->ci->ciNumber,
                $row->ci->name,
                $row->ci->status->label(),
                $row->ci->accessControlStatus->shortLabel(),
                $interval->label(),
                $typeLabel,
                (string) ($row->schedule?->nextDueDate ?? ''),
                $interval->isScheduled() ? (string) $row->effectiveDeadlineDays : '',
                (string) ($row->effectiveReviewerName ?? ''),
                (string) $row->activeEntitlementCount,
                $lastDone,
                $row->complianceStatus->label(),
                (string) ($row->blockerMessage ?? ''),
            ]), ';', '"', '');
        }

        fclose($out);
        exit;
    }

    public function show(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            Session::flash('error', Translator::trans('irm.messages.campaign_not_found', ['id' => $campaignId]));
            Response::redirect('/irm/certification');
            return;
        }

        $items = $this->irmRepository->findCertificationItems($campaignId);
        $currentUserId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRevisor = Session::isReadOnlyRevisor();
        $canViewAny = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.audit.view');
        $reviewerAuth = $this->irmService->resolveCertificationReviewerAuthorization($campaign, $currentUserId);

        if ($currentUserId <= 0 || (!$canViewAny && !$reviewerAuth['authorized'])) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $canReviewCampaign = !$isRevisor
            && $reviewerAuth['authorized']
            && $campaign->status === IrmCampaignStatus::ACTIVE;
        $canExportCsv = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.reports.export')
            || Session::hasPermission('irm.audit.view');

        $ci = $this->cmdbRepository->findById($campaign->ciId);
        $ciEntitlements = $this->irmRepository->findEntitlementsByCiId($campaign->ciId, onlyActive: true);
        $ciPositionEntitlements = $this->irmRepository->findPositionEntitlementsByCiId($campaign->ciId);
        $positions = $canReviewCampaign ? $this->irmRepository->findAllPositions(onlyActive: true) : [];
        $activeUsers = $canReviewCampaign ? $this->userRepository->findAllActive() : [];
        $allowBusinessOwnerSelfGrant = $canReviewCampaign && $this->irmService->isBusinessOwnerSelfGrantAllowed();
        $selfPositionIds = [];
        if ($canReviewCampaign && $currentUserId > 0) {
            try {
                foreach ($this->irmRepository->findUserPositions($currentUserId, onlyActive: true) as $up) {
                    $selfPositionIds[] = $up->positionId;
                }
            } catch (Throwable) {
                $selfPositionIds = [];
            }
        }
        $ciAccessManagerStatus = ($canReviewCampaign && $ci !== null)
            ? $this->irmService->resolveAccessManagerStatusForSelfGrant($ci, $currentUserId)
            : ['configured' => false, 'distinct_user_id' => null, 'is_same_as_actor' => false];
        $ciSnapshots = ($this->targetSystemRepository !== null && $campaign->campaignType->requiresSnapshot())
            ? $this->targetSystemRepository->findSnapshots($campaign->ciId)
            : [];
        $phase1CompletedByName = $campaign->phase1CompletedByName;
        if ($phase1CompletedByName === null && $campaign->phase1CompletedBy !== null) {
            $p1User = $this->userRepository->findById($campaign->phase1CompletedBy);
            $phase1CompletedByName = $p1User?->fullName();
        }

        $isCombined = $campaign->campaignType === IrmCampaignType::COMBINED;
        $isStandaloneSollIst = $campaign->campaignType === IrmCampaignType::SOLL_IST;
        $isShowingSollIst = $isStandaloneSollIst || ($isCombined && $campaign->currentPhase === IrmCampaignPhase::SOLL_IST);
        $conformBucket = [];
        $standardBucket = [];
        if ($isShowingSollIst) {
            foreach ($items as $it) {
                if ((!$isCombined || $it->reviewPhase === IrmCampaignPhase::SOLL_IST) && $it->deltaStatus === IrmDeltaStatus::CONFORM) {
                    $conformBucket[] = $it;
                }
            }
        } else {
            foreach ($items as $it) {
                if ((!$isCombined || $it->reviewPhase !== IrmCampaignPhase::SOLL_IST) && $it->assignmentType !== IrmAssignmentType::DIRECT_EXCEPTION) {
                    $standardBucket[] = $it;
                }
            }
        }
        $pagedConform = PaginationDto::paginateArray(
            allItems:     $conformBucket,
            request:      $request,
            basePath:     '/irm/certification/' . $campaignId,
            pageParam:    'conform_page',
            perPageParam: 'conform_per_page',
            fragment:     'cert-sec-conform',
        );
        $pagedStandard = PaginationDto::paginateArray(
            allItems:     $standardBucket,
            request:      $request,
            basePath:     '/irm/certification/' . $campaignId,
            pageParam:    'standard_page',
            perPageParam: 'standard_per_page',
            fragment:     'cert-sec-standard',
        );

        View::render('irm/certification_show', [
            'campaign'               => $campaign,
            'ci'                     => $ci,
            'items'                  => $items,
            'conformItemsPaged'      => $pagedConform['items'],
            'conformPagination'      => $pagedConform['pagination'],
            'standardItemsPaged'     => $pagedStandard['items'],
            'standardPagination'     => $pagedStandard['pagination'],
            'ciEntitlements'         => $ciEntitlements,
            'ciPositionEntitlements' => $ciPositionEntitlements,
            'positions'              => $positions,
            'activeUsers'            => $activeUsers,
            'ciSnapshots'            => $ciSnapshots,
            'phase1CompletedByName'  => $phase1CompletedByName,
            'provisionModes'         => IrmSollCaptureProvisionMode::cases(),
            'riskLevels'             => IrmRiskLevel::cases(),
            'provisioningTypes'      => IrmProvisioningType::cases(),
            'currentUserId'                => $currentUserId,
            'canReviewCampaign'            => $canReviewCampaign,
            'isOverrideReviewer'           => $reviewerAuth['is_override'],
            'canExportCsv'                 => $canExportCsv,
            'allowBusinessOwnerSelfGrant'  => $allowBusinessOwnerSelfGrant,
            'selfPositionIds'              => array_values(array_unique($selfPositionIds)),
            'ciAccessManagerStatus'        => $ciAccessManagerStatus,
            'pageTitle'              => Translator::trans('irm.page_titles.certification_show', [
                'name' => $campaign->name,
                'ci'   => (string) ($campaign->ciName ?? ''),
            ]),
        ]);
    }

    /**
     * Revisionssicherer CSV-Export einer IRM-Rezertifizierungskampagne (F-094).
     */
    public function exportCsv(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            Response::abort($request, 404, Translator::trans('irm.messages.campaign_not_found', ['id' => $campaignId]));
            return;
        }

        $currentUserId = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRevisor = Session::isReadOnlyRevisor();
        $canViewAny = $roleSlug === 'admin'
            || $isRevisor
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.reports.export');
        $reviewerAuth = $this->irmService->resolveCertificationReviewerAuthorization($campaign, $currentUserId);

        if ($currentUserId <= 0 || (!$canViewAny && !$reviewerAuth['authorized'])) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $items = $this->irmRepository->findCertificationItems($campaignId);
        $filename = 'irm_certification_' . $campaign->id . '_' . gmdate('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            return;
        }
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, CsvSafetyHelper::sanitizeRow([
            Translator::trans('irm.certification_show.csv_col_campaign'),
            Translator::trans('irm.certification_show.csv_col_ci'),
            Translator::trans('irm.certification_show.csv_col_phase'),
            Translator::trans('irm.certification_show.col_employee_account'),
            Translator::trans('irm.certification_show.csv_col_email'),
            Translator::trans('irm.certification_show.col_target_entitlement'),
            Translator::trans('irm.certification_show.csv_col_identifier'),
            Translator::trans('irm.common.col_status'),
            Translator::trans('irm.certification_show.col_decision'),
            Translator::trans('irm.certification_show.csv_col_captured'),
            Translator::trans('irm.certification_show.csv_col_auto_resolved'),
            Translator::trans('irm.certification_show.csv_col_override'),
            Translator::trans('irm.certification_show.csv_col_comment'),
            Translator::trans('irm.certification_show.csv_col_decided_at'),
        ]), ';', '"', '');

        foreach ($items as $item) {
            fputcsv($out, CsvSafetyHelper::sanitizeRow([
                $campaign->name,
                (string) ($campaign->ciName ?? ''),
                $item->reviewPhase->shortLabel(),
                (string) ($item->userName ?? $item->targetAccountName ?? $item->targetUserIdentifier ?? ''),
                (string) ($item->userEmail ?? ''),
                (string) ($item->entitlementName ?? $item->targetEntitlementIdentifier ?? ''),
                (string) ($item->entitlementIdentifier ?? $item->targetEntitlementIdentifier ?? ''),
                $item->deltaStatus->label(),
                $item->decision->label(),
                $item->isCapturedInReview ? '1' : '0',
                $item->isAutoResolved ? '1' : '0',
                $item->isOverride ? '1' : '0',
                (string) ($item->comment ?? ''),
                $item->decidedAt !== null ? $item->decidedAt->format('Y-m-d H:i:s') . ' UTC' : '',
            ]), ';', '"', '');
        }

        fclose($out);
        exit;
    }

    /**
     * Gebündelte Prüfung mehrerer ausstehender Rezertifizierungseinträge (F-094).
     * Delegiert jeden einzelnen Eintrag an IrmService::decideCertificationItem() (inkl. 4AP-Selbstsperre & Audit-Log).
     */
    public function bulkDecide(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $campaignId = (int) $id;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $decisionRaw = trim((string) $request->input('decision', ''));
        $decision = IrmDecision::tryFrom($decisionRaw);
        if ($decision === null || !in_array($decision, [IrmDecision::CONFIRMED, IrmDecision::REVOKED], true)) {
            Session::flash('error', Translator::trans('irm.messages.invalid_decision'));
            Response::redirect('/irm/certification/' . $campaignId);
            return;
        }

        $rawIds = $request->input('item_ids', []);
        $itemIds = [];
        if (is_array($rawIds)) {
            $itemIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn(int $v): bool => $v > 0)));
        }
        if ($itemIds === []) {
            Session::flash('error', Translator::trans('irm.messages.bulk_select_required'));
            Response::redirect('/irm/certification/' . $campaignId);
            return;
        }

        $commentRaw = trim((string) $request->input('comment', ''));
        $comment = $commentRaw !== '' ? $commentRaw : null;

        $processed = 0;
        $skipped = 0;
        foreach ($itemIds as $itemId) {
            try {
                $this->irmService->decideCertificationItem(new DecideCertificationItemDto(
                    campaignId: $campaignId,
                    itemId:     $itemId,
                    reviewerId: $currentUserId,
                    decision:   $decision,
                    comment:    $comment,
                    ipAddress:  $request->ip(),
                    userAgent:  $request->userAgent(),
                ));
                $processed++;
            } catch (Throwable) {
                $skipped++;
            }
        }

        if ($processed > 0) {
            Session::flash('success', Translator::trans('irm.messages.bulk_decided', [
                'processed' => $processed,
                'skipped'   => $skipped,
            ]));
        } else {
            Session::flash('error', Translator::trans('irm.messages.bulk_none_processed'));
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    public function store(Request $request): void
    {
        $ciId = (int) $request->input('ci_id', 0);
        $reviewerId = (int) $request->input('reviewer_id', 0);
        $name = (string) $request->input('name', '');
        $deadline = (string) $request->input('deadline', '');

        $typeRaw = (string) $request->input('campaign_type', 'soll_soll');
        $campaignType = IrmCampaignType::tryFrom($typeRaw) ?? IrmCampaignType::SOLL_SOLL;

        $snapshotIdRaw = $request->input('target_snapshot_id');
        $targetSnapshotId = ($snapshotIdRaw !== null && $snapshotIdRaw !== '' && (int) $snapshotIdRaw > 0)
            ? (int) $snapshotIdRaw
            : null;

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        // SA-C02: Nicht-IRM-Admins dürfen manuelle Kampagnen nur für CIs starten, für die sie verantwortlich sind
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $permissions = $this->resolveCurrentPermissions();
        $ci = $ciId > 0 ? $this->cmdbRepository->findById($ciId) : null;
        if ($ci !== null) {
            $canManageCi = ($roleSlug === 'admin')
                || in_array('irm.admin', $permissions, true)
                || in_array('irm.entitlements.manage', $permissions, true);
            if (!$canManageCi) {
                $schedSvc = $this->scheduleService;
                if ($schedSvc !== null) {
                    $canManageCi = $schedSvc->canManageScheduleForCi($ci, $actorUserId, $roleSlug, $permissions, false);
                } else {
                    $canManageCi = ($ci->ownerId === $actorUserId || $ci->businessOwnerId === $actorUserId);
                }
            }
            if (!$canManageCi) {
                Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
                return;
            }
        }

        $dto = new CreateCertificationCampaignDto(
            name:             $name,
            ciId:             $ciId,
            reviewerId:       $reviewerId,
            deadline:         $deadline,
            campaignType:     $campaignType,
            targetSnapshotId: $targetSnapshotId,
        );

        try {
            $campaign = $this->irmService->createCampaign(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.campaign_started', ['name' => $campaign->name]));
            Response::redirect('/irm/certification/' . $campaign->id);
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification');
    }

    public function decide(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $itemId = (int) $request->input('item_id', 0);
        $decisionRaw = (string) $request->input('decision', '');
        $comment = $request->input('comment') ? (string) $request->input('comment') : null;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $decision = IrmDecision::tryFrom($decisionRaw);
        if ($decision === null) {
            Session::flash('error', Translator::trans('irm.messages.invalid_decision'));
            Response::redirect('/irm/certification/' . $campaignId);
            return;
        }

        $dto = new DecideCertificationItemDto(
            campaignId: $campaignId,
            itemId:     $itemId,
            reviewerId: $currentUserId,
            decision:   $decision,
            comment:    $comment,
            ipAddress:  $request->ip(),
            userAgent:  $request->userAgent(),
        );

        try {
            $this->irmService->decideCertificationItem($dto);
            if ($decision === IrmDecision::PENDING) {
                Session::flash('success', Translator::trans('irm.messages.decision_reset'));
            } else {
                Session::flash('success', Translator::trans('irm.messages.decision_recorded', ['decision' => $decision->label()]));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    public function regularize(Request $request, string $id): void
    {
        $campaignId = (int) $id;
        $itemId = (int) $request->input('item_id', 0);
        $validUntil = $request->input('valid_until') ? trim((string) $request->input('valid_until')) : null;
        if ($validUntil === '') {
            $validUntil = null;
        }
        $justification = trim((string) $request->input('justification', ''));
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $dto = new RegularizeCertificationItemDto(
            campaignId:    $campaignId,
            itemId:        $itemId,
            reviewerId:    $currentUserId,
            validUntil:    $validUntil,
            justification: $justification,
            ipAddress:     $request->ip(),
            userAgent:     $request->userAgent(),
        );

        try {
            $this->irmService->regularizeCertificationItem($dto);
            Session::flash('success', Translator::trans('irm.messages.entitlement_regularized'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    /**
     * Erfasst eine fehlende Soll-Berechtigung direkt während Phase 1 (Soll-Soll) (F-106).
     */
    public function captureSoll(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $campaignId = (int) $id;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $recipientType = trim((string) $request->input('recipient_type', 'position')) === 'user' ? 'user' : 'position';
        $targetPositionId = $request->input('target_position_id') ? (int) $request->input('target_position_id') : null;
        $targetUserId = $request->input('target_user_id') ? (int) $request->input('target_user_id') : null;
        $entitlementId = (int) $request->input('entitlement_id', 0);
        $provisionMode = IrmSollCaptureProvisionMode::tryFrom(trim((string) $request->input('provision_mode', 'document_only')))
            ?? IrmSollCaptureProvisionMode::DOCUMENT_ONLY;
        $validUntilRaw = trim((string) $request->input('valid_until', ''));
        $justification = trim((string) $request->input('justification', ''));

        $dto = new CaptureSollEntitlementDto(
            campaignId:       $campaignId,
            reviewerId:       $currentUserId,
            recipientType:    $recipientType,
            entitlementId:    $entitlementId,
            provisionMode:    $provisionMode,
            justification:    $justification,
            targetPositionId: $targetPositionId,
            targetUserId:     $targetUserId,
            validUntil:       $validUntilRaw !== '' ? $validUntilRaw : null,
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
            actorPermissions: $this->resolveCurrentPermissions(),
            actorRoleSlug:    (string) Session::get('role_slug', 'requester'),
        );

        try {
            $res = $this->irmService->captureSollEntitlementInCampaign($dto);
            $forcedManual = (int) ($res['forced_manual_tickets'] ?? 0);
            $isSelfCapture = (bool) ($res['is_self_capture'] ?? false);
            if ($forcedManual > 0) {
                Session::flash('success', Translator::trans('irm.self_grant.flash_soll_captured_forced_manual', [
                    'items' => (int) ($res['created_items'] ?? 0),
                ]));
            } elseif ($isSelfCapture) {
                Session::flash('success', Translator::trans('irm.self_grant.flash_soll_captured_self_doc', [
                    'items' => (int) ($res['created_items'] ?? 0),
                ]));
            } elseif ($recipientType === 'user') {
                Session::flash('success', Translator::trans('irm.combined.msg_soll_captured_user'));
            } else {
                Session::flash('success', Translator::trans('irm.combined.msg_soll_captured_position', [
                    'items' => $res['created_items'],
                ]));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    /**
     * Legt eine fehlende CI-Berechtigung direkt aus Phase 1 einer Rezertifizierungs-Kampagne an (F-106).
     */
    public function addEntitlement(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $campaignId = (int) $id;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $name = trim((string) $request->input('name', ''));
        $identifier = trim((string) $request->input('identifier', ''));
        $descriptionRaw = trim((string) $request->input('description', ''));
        $riskLevel = IrmRiskLevel::tryFrom(trim((string) $request->input('risk_level', 'low'))) ?? IrmRiskLevel::LOW;
        $provType = IrmProvisioningType::tryFrom(trim((string) $request->input('provisioning_type', 'manual_ticket')))
            ?? IrmProvisioningType::MANUAL_TICKET;
        $provTargetRaw = trim((string) $request->input('provisioning_target', ''));

        // SA-C02: Aus Phase 1 sind ausschließlich manuelle Katalog-Berechtigungen zulässig
        if ($provType !== IrmProvisioningType::MANUAL_TICKET || $provTargetRaw !== '') {
            Response::abort($request, 403, 'Automatisierte Provisionierungsziele (LDAP-Gruppe / Webhook) dürfen nicht aus einer Rezertifizierungs-Kampagne angelegt werden.');
            return;
        }

        $dto = new CreateIrmEntitlementDto(
            ciId:                0, // wird im Service strikt aus der Kampagne gesetzt
            name:                $name,
            identifier:          $identifier,
            description:         $descriptionRaw !== '' ? $descriptionRaw : null,
            riskLevel:           $riskLevel,
            isAutoProvisionable: false,
            provisioningType:    IrmProvisioningType::MANUAL_TICKET,
            provisioningTarget:  null,
        );

        try {
            $ent = $this->irmService->createEntitlementInCampaign(
                campaignId: $campaignId,
                reviewerId: $currentUserId,
                dto:        $dto,
                ipAddress:  $request->ip(),
                userAgent:  $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.combined.msg_entitlement_added', [
                'name' => $ent->name,
            ]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    /**
     * Bestätigt bei einer leeren Phase-1-Kampagne begründet "Null-Soll" (F-106).
     */
    public function confirmZeroSoll(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $campaignId = (int) $id;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $justification = trim((string) $request->input('justification', ''));
        $snapshotRaw = $request->input('target_snapshot_id');
        $overrideSnapshotId = ($snapshotRaw !== null && $snapshotRaw !== '' && (int) $snapshotRaw > 0)
            ? (int) $snapshotRaw
            : null;

        try {
            $updated = $this->irmService->confirmZeroSoll(
                campaignId:         $campaignId,
                reviewerId:         $currentUserId,
                justification:      $justification,
                overrideSnapshotId: $overrideSnapshotId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
            );
            if ($updated->campaignType === IrmCampaignType::COMBINED) {
                Session::flash('success', $updated->status === IrmCampaignStatus::COMPLETED
                    ? Translator::trans('irm.combined.msg_phase2_auto_completed')
                    : Translator::trans('irm.combined.msg_zero_soll_advanced'));
            } else {
                Session::flash('success', Translator::trans('irm.combined.msg_zero_soll_completed'));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    /**
     * Schließt eine aktive reine Soll-Soll-Kampagne explizit ab (F-106).
     */
    public function completeSollSoll(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $campaignId = (int) $id;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        try {
            $this->irmService->completeSollSollCampaign(
                campaignId: $campaignId,
                reviewerId: $currentUserId,
                ipAddress:  $request->ip(),
                userAgent:  $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.combined.msg_soll_soll_completed'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    /**
     * Schließt Phase 1 (Soll-Soll) einer Kombi-Kampagne ab und startet Phase 2 (Soll-Ist) (F-106).
     */
    public function advancePhase(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('irm.messages.campaign_forbidden'));
            return;
        }

        $campaignId = (int) $id;
        $currentUserId = (int) Session::get('user_id', 0);
        if ($currentUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.missing_login'));
            return;
        }

        $snapshotRaw = $request->input('target_snapshot_id');
        $overrideSnapshotId = ($snapshotRaw !== null && $snapshotRaw !== '' && (int) $snapshotRaw > 0)
            ? (int) $snapshotRaw
            : null;

        try {
            $updated = $this->irmService->advanceCombinedCampaignToPhase2(
                campaignId:         $campaignId,
                reviewerId:         $currentUserId,
                overrideSnapshotId: $overrideSnapshotId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
            );
            Session::flash('success', $updated->status === IrmCampaignStatus::COMPLETED
                ? Translator::trans('irm.combined.msg_phase2_auto_completed')
                : Translator::trans('irm.combined.msg_phase2_started'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/certification/' . $campaignId);
    }

    private function getScheduleService(): IrmCertificationScheduleService
    {
        if ($this->scheduleService !== null) {
            return $this->scheduleService;
        }

        $pdo = Database::getConnection();
        $clock = new SystemClock();
        return new IrmCertificationScheduleService(
            pdo:                $pdo,
            scheduleRepository: new IrmCertificationScheduleRepository($pdo),
            irmRepository:      $this->irmRepository,
            cmdbRepository:     $this->cmdbRepository,
            userRepository:     $this->userRepository,
            auditLogger:        new AuditLoggerService(new AuditLogRepository($pdo), $clock),
            clock:              $clock,
            irmService:         $this->irmService,
        );
    }

    /**
     * @return list<string>
     */
    private function resolveCurrentPermissions(): array
    {
        $raw = Session::get('permissions', []);
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_map('strval', $raw));
    }

    /**
     * @param list<CertificationScheduleOverviewRowDto> $rows
     * @param array{q: string, status: string, interval: string, type: string, access_control?: string} $filters
     * @return list<CertificationScheduleOverviewRowDto>
     */
    private function filterScheduleRows(array $rows, array $filters): array
    {
        $toLower = static fn(string $v): string => function_exists('mb_strtolower') ? mb_strtolower($v) : strtolower($v);
        $q = $toLower($filters['q']);
        $statusFilter = $filters['status'];
        $intervalFilter = $filters['interval'];
        $typeFilter = $filters['type'];
        $acFilter = $filters['access_control'] ?? 'relevant';

        $filtered = [];
        foreach ($rows as $row) {
            $acVal = $row->ci->accessControlStatus->value;
            if ($acFilter === 'relevant' && !$row->ci->accessControlStatus->allowsRecertification()) {
                continue;
            }
            if (in_array($acFilter, ['yes', 'unknown', 'no'], true) && $acVal !== $acFilter) {
                continue;
            }
            if ($statusFilter !== '' && $row->complianceStatus->value !== $statusFilter) {
                continue;
            }
            $rowInterval = ($row->schedule?->intervalType ?? IrmCertificationInterval::NONE)->value;
            if ($intervalFilter !== '' && $rowInterval !== $intervalFilter) {
                continue;
            }
            if ($typeFilter !== '') {
                if ($row->schedule === null || !$row->schedule->intervalType->isScheduled()) {
                    continue;
                }
                if ($row->schedule->campaignType->value !== $typeFilter) {
                    continue;
                }
            }
            if ($q !== '') {
                $haystack = $toLower(
                    $row->ci->name . ' ' . $row->ci->ciNumber . ' ' . (string) ($row->effectiveReviewerName ?? '')
                );
                if (!str_contains($haystack, $q)) {
                    continue;
                }
            }
            $filtered[] = $row;
        }

        return $filtered;
    }
}
