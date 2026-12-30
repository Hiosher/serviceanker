<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Env;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\SystemClock;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AssignCiUserDto;
use App\DTOs\Contract\RecordAssetDisposalDto;
use App\DTOs\CreateCiRelationshipDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\PaginationDto;
use App\DTOs\UnassignCiUserDto;
use App\DTOs\UpdateCiAccessControlDto;
use App\DTOs\UpdateConfigurationItemDto;
use App\DTOs\UpdateConfigurationItemStatusDto;
use App\DTOs\Vulnerability\CiSoftwareComponentDto;
use App\DTOs\Vulnerability\CiSoftwareComponentFilterDto;
use App\DTOs\Vulnerability\VulnerabilityFindingFilterDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiNetworkExposure;
use App\Enums\CiRelationType;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\IrmCampaignType;
use App\Enums\IrmCertificationInterval;
use App\Enums\SoftwareComponentSource;
use App\Enums\SystemModule;
use App\Enums\VulnerabilityFeedProvider;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CiBaselineRepository;
use App\Repositories\CiDriftRepository;
use App\Repositories\CiSoftwareComponentRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\EmailNotificationTemplateRepository;
use App\Repositories\IrmCertificationScheduleRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SoftwareLicenseRepository;
use App\Repositories\UserRepository;
use App\Repositories\VulnerabilityAdvisoryRepository;
use App\Repositories\VulnerabilityCampaignRepository;
use App\Repositories\VulnerabilityCorrelationRunRepository;
use App\Repositories\VulnerabilityExclusionRuleRepository;
use App\Repositories\VulnerabilityFeedRepository;
use App\Repositories\VulnerabilityFindingRepository;
use App\Repositories\VulnerabilitySlaPolicyRepository;
use App\Services\AssetDisposalService;
use App\Services\AssetLabelService;
use App\Services\AuditLoggerService;
use App\Services\CiAssignmentService;
use App\Services\CiDriftDetectionService;
use App\Services\CmdbService;
use App\Services\ContractService;
use App\Services\EmailTemplateService;
use App\Services\IncidentIntakeService;
use App\Services\IrmCertificationScheduleService;
use App\Services\LocationService;
use App\Services\ModuleManagementService;
use App\Services\NotificationPreferenceService;
use App\Services\SbomImportService;
use App\Services\Vulnerability\VulnerabilityFeedAdapterFactory;
use App\Services\VulnerabilityAccessService;
use App\Services\VulnerabilityCorrelationService;
use App\Services\VulnerabilityExclusionService;
use App\Services\VulnerabilityFeedSyncService;
use App\Services\VulnerabilityNotificationService;
use App\Services\VulnerabilityRiskScoringService;
use App\Services\VulnerabilityService;
use DateTimeImmutable;
use PDO;
use Throwable;

final readonly class CmdbController
{
    public function __construct(
        private CmdbService $cmdbService,
        private ?AssetLabelService $assetLabelService = null,
        private ?AssetDisposalService $disposalService = null,
        private ?ContractService $contractService = null,
        private ?SoftwareLicenseRepository $licenseRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?SbomImportService $sbomImportService = null,
        private ?VulnerabilityFeedSyncService $feedSyncService = null,
    ) {}

    public function index(Request $request): void
    {
        if (!Session::hasPermission('cmdb.view') && !Session::hasPermission('cmdb.manage')) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.ci_access_denied'));
            return;
        }

        $typeRaw       = trim((string) $request->input('type', ''));
        $statusRaw     = trim((string) $request->input('status', ''));
        $search        = trim((string) $request->input('q', ''));
        $locationRaw   = trim((string) $request->input('location_id', ''));
        $assignmentRaw = trim((string) $request->input('assignment', ''));

        $type   = $typeRaw !== '' ? $this->cmdbService->resolveCiType($typeRaw) : null;
        $status = $statusRaw !== '' ? CiStatus::tryFrom($statusRaw) : null;
        $locationId = ($locationRaw !== '' && is_numeric($locationRaw) && (int) $locationRaw > 0) ? (int) $locationRaw : null;

        $assignedUserId = null;
        $assignmentStatus = null;
        if ($assignmentRaw === 'assigned' || $assignmentRaw === 'unassigned') {
            $assignmentStatus = $assignmentRaw;
        } elseif (str_starts_with($assignmentRaw, 'user:')) {
            $uPart = substr($assignmentRaw, 5);
            if (is_numeric($uPart) && (int) $uPart > 0) {
                $assignedUserId = (int) $uPart;
            }
        }

        $totalCis = $this->cmdbService->countCis(
            type:             $type,
            status:           $status,
            search:           $search !== '' ? $search : null,
            locationId:       $locationId,
            assignedUserId:   $assignedUserId,
            assignmentStatus: $assignmentStatus,
        );
        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalCis,
            basePath:        '/cmdb',
            queryParams:     [
                'type'        => $typeRaw,
                'status'      => $statusRaw,
                'q'           => $search,
                'location_id' => $locationId !== null ? (string) $locationId : '',
                'assignment'  => $assignmentRaw,
            ],
            autoModeEnabled: true,
            viewportKey:     'cmdb',
        );

        $cis = $this->cmdbService->getAllCis(
            type:             $type,
            status:           $status,
            search:           $search !== '' ? $search : null,
            limit:            $pagination->limit(),
            offset:           $pagination->offset(),
            locationId:       $locationId,
            assignedUserId:   $assignedUserId,
            assignmentStatus: $assignmentStatus,
        );
        $positions = $this->cmdbService->getAllOrgPositions();
        $typeTemplates = $this->cmdbService->getAllTypeTemplates();
        $numberPreviews = $this->cmdbService->getAllNumberPreviews();

        $locations = [];
        $activeUsers = [];
        $serviceCenters = [];
        try {
            $pdo = Database::getConnection();
            $locations = (new LocationService($pdo))->listTree(onlyActive: true, includeUsageCounts: false);
            $activeUsers = (new UserRepository($pdo))->findAllActive();
            $serviceCenters = (new ServiceCenterRepository($pdo))->findAllActive();
        } catch (Throwable) {
            // Tolerant
        }

        View::render('cmdb/index', [
            'pageTitle'             => Translator::trans('cmdb.page_titles.index'),
            'cis'                   => $cis,
            'totalCis'              => $totalCis,
            'pagination'            => $pagination,
            'selectedType'          => $typeRaw,
            'selectedStatus'        => $statusRaw,
            'selectedLocationId'    => $locationId,
            'selectedAssignment'    => $assignmentRaw,
            'search'                => $search,
            'ciTypes'               => $this->cmdbService->getAvailableCiTypes(),
            'ciStatuses'            => CiStatus::cases(),
            'accessControlStatuses' => CiAccessControlStatus::cases(),
            'positions'             => $positions,
            'locations'             => $locations,
            'activeUsers'           => $activeUsers,
            'serviceCenters'        => $serviceCenters,
            'typeTemplates'         => $typeTemplates,
            'numberPreviews'        => $numberPreviews,
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $id = (int) $id;
        $ci = $this->cmdbService->getCiById($id);

        if ($ci === null) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_not_found'));
            Response::redirect('/cmdb');
            return;
        }
        if (!$this->canAccessCi($ci)) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.ci_access_denied'));
            return;
        }

        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isGlobalPrivileged = $roleSlug === 'admin' || Session::isReadOnlyRevisor();
        $canViewFullCmdb = $isGlobalPrivileged
            || Session::hasPermission('cmdb.view')
            || Session::hasPermission('cmdb.manage')
            || Session::hasPermission('ticket.work');
        $canEditCi = !Session::isReadOnlyRevisor()
            && (Session::hasPermission('cmdb.manage') || Session::hasPermission('ticket.work'));
        $canViewContracts = $isGlobalPrivileged
            || Session::hasPermission('contract.view')
            || Session::hasPermission('contract.manage');
        $canViewLicenses = $isGlobalPrivileged
            || Session::hasPermission('license.view')
            || Session::hasPermission('license.manage');

        $showAllTickets     = (string) $request->input('all_tickets', '') === '1';
        $showAllChanges     = (string) $request->input('all_changes', '') === '1';
        $showAllAssignments = (string) $request->input('all_assignments', '') === '1';
        $showAllRelations   = (string) $request->input('all_relations', '') === '1';
        $showAllContracts   = (string) $request->input('all_contracts', '') === '1';
        $expandSection      = trim((string) $request->input('expand', ''));

        $relationships = $this->cmdbService->getCiRelationships($id);
        $allCis        = $canEditCi ? $this->cmdbService->getCiSelectionOptions(excludeCiId: $id) : [];
        [$allowedScIds, $onlyRequesterId, $viewerUserId] = $this->resolveTicketVisibilityScope();
        $recentTicketsLimit = $showAllTickets ? 200 : 10;
        $recentTickets = $this->cmdbService->getRecentTicketsForCi($id, $recentTicketsLimit, $allowedScIds, $onlyRequesterId, $viewerUserId);
        $totalTicketsCount = $this->cmdbService->countRecentTicketsForCi($id, $allowedScIds, $onlyRequesterId, $viewerUserId);
        $positions     = $canEditCi ? $this->cmdbService->getAllOrgPositions() : [];
        $typeTemplates = $this->cmdbService->getAllTypeTemplates();

        $locations = [];
        $activeUsers = [];
        $serviceCenters = [];
        $effectiveCiRouting = null;
        $activeAssignment = null;
        $assignmentHistory = [];
        $assignmentTotalCount = 0;
        $assignedUserLocationPath = null;
        try {
            $pdo = Database::getConnection();
            if ($canEditCi) {
                $locations = (new LocationService($pdo))->listTree(onlyActive: true, includeUsageCounts: false);
            }
            $serviceCenters = (new ServiceCenterRepository($pdo))->findAllActive();
            $centersById = [];
            foreach ($serviceCenters as $scItem) {
                $centersById[$scItem->id] = $scItem;
            }
            $effectiveCiRouting = (new IncidentIntakeService($pdo))->resolveEffectiveCiRouting(
                $ci,
                $typeTemplates,
                $centersById
            );
            $userRepoForCi = new UserRepository($pdo);
            if ($canViewFullCmdb) {
                if ($canEditCi) {
                    $activeUsers = $userRepoForCi->findAllActive();
                }
                $assignService = new CiAssignmentService($pdo);
                $activeAssignment = $assignService->getActiveAssignment($id);
                $assignmentTotalCount = $assignService->countHistory($id);
                $assignmentHistory = $assignService->getHistory($id, $showAllAssignments ? 500 : 10, 0);
                if ($ci->assignedUserId !== null) {
                    $assignedUserLocationPath = $userRepoForCi->findById($ci->assignedUserId)?->locationPath;
                }
            }
        } catch (Throwable) {
            // Tolerant
        }

        $modService = $this->moduleService ?? new ModuleManagementService();
        $isContractModuleActive = $modService->isEnabled(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT);
        $linkedContracts = [];
        $assignedLicenses = [];
        if ($isContractModuleActive) {
            if ($canViewContracts) {
                $contractService = $this->contractService ?? new ContractService();
                $linkedContracts = $contractService->getContractsForCi($id);
            }
            if ($canViewLicenses) {
                $licRepo = $this->licenseRepository ?? new SoftwareLicenseRepository(Database::getConnection());
                $assignedLicenses = $licRepo->getAssignmentsForCi($id);
            }
        }

        $dispService = $this->disposalService ?? new AssetDisposalService();
        $disposal = $dispService->getDisposalForCi($id);

        $isChangeModuleActive = $modService->isEnabled(SystemModule::CHANGE_MANAGEMENT);
        $canViewAllChanges = $isGlobalPrivileged
            || Session::hasPermission('change.view')
            || Session::hasPermission('change.edit')
            || Session::hasPermission('change.manage');
        $canViewChanges = $isChangeModuleActive && ($canViewAllChanges || Session::hasPermission('change.create'));
        $linkedChanges = [];
        $totalChangesCount = 0;
        if ($canViewChanges) {
            try {
                $pdo = Database::getConnection();
                $changeAllowedSc = $this->resolveChangeVisibilityScope($viewerUserId, $roleSlug);
                $changeRepo = new ChangeManagementRepository($pdo);
                $linkedChanges = $changeRepo->findChangesForCi(
                    ciId:                    $id,
                    limit:                   $showAllChanges ? 200 : 10,
                    allowedServiceCenterIds: $changeAllowedSc,
                    viewerUserId:            $viewerUserId,
                    onlyRequester:           !$canViewAllChanges
                );
                $totalChangesCount = $changeRepo->countChangesForCi(
                    ciId:                    $id,
                    allowedServiceCenterIds: $changeAllowedSc,
                    viewerUserId:            $viewerUserId,
                    onlyRequester:           !$canViewAllChanges
                );
            } catch (Throwable) {
                $linkedChanges = [];
                $totalChangesCount = 0;
            }
        }

        $isVulnModuleActive = $modService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT);
        $canManageSbom = !Session::isReadOnlyRevisor() && (Session::hasPermission('cmdb.sbom.manage') || Session::hasPermission('cmdb.manage'));
        $canViewVulnerabilities = $isVulnModuleActive && (
            $isGlobalPrivileged
            || Session::hasPermission('vulnerability.view')
            || Session::hasPermission('vulnerability.view_own_assets')
            || Session::hasPermission('vulnerability.view_all')
        );
        $softwareComponents = [];
        $sbomDocuments = [];
        $sbomEcosystems = [];
        $sbomTotalCount = 0;
        $sbomPagination = null;
        $sbomSearch = trim((string) $request->input('sbom_q', ''));
        $sbomEco = trim((string) $request->input('sbom_eco', ''));
        $sbomDoc = trim((string) $request->input('sbom_doc', ''));
        $hasEnabledOsvFeed = false;
        $openVulnerabilities = [];
        $openVulnTotalCount = 0;
        try {
            $pdo = Database::getConnection();
            $compRepo = new CiSoftwareComponentRepository($pdo);
            $sbomTotalCount = $compRepo->countByCiId($id);
            $sbomDocuments = $compRepo->findDocumentSummariesByCiId($id);
            $sbomEcosystems = $compRepo->findDistinctEcosystemsByCiId($id);

            $sbomPerPage = PaginationDto::resolvePerPage($request, 25, [25, 50, 100], 'sbom_per_page');
            $sbomPage = PaginationDto::resolvePage($request, 'sbom_page');
            $sbomSearchRes = $compRepo->searchByCiId(new CiSoftwareComponentFilterDto(
                ciId:         $id,
                search:       $sbomSearch !== '' ? $sbomSearch : null,
                ecosystem:    $sbomEco !== '' ? $sbomEco : null,
                documentName: $sbomDoc !== '' ? $sbomDoc : null,
                page:         $sbomPage,
                perPage:      $sbomPerPage,
            ));
            $sbomFilteredTotal = $sbomSearchRes['total'];
            $sbomPagination = PaginationDto::fromRequest(
                request:         $request,
                totalItems:      $sbomFilteredTotal,
                basePath:        '/cmdb/' . $id,
                queryParams:     [
                    'sbom_q'   => $sbomSearch,
                    'sbom_eco' => $sbomEco,
                    'sbom_doc' => $sbomDoc,
                ],
                defaultPerPage:  25,
                allowedPerPages: [25, 50, 100],
                pageParam:       'sbom_page',
                perPageParam:    'sbom_per_page',
                fragment:        'ci-security-sbom',
            );
            if ($sbomPagination->page !== $sbomPage && $sbomFilteredTotal > 0) {
                $sbomSearchRes = $compRepo->searchByCiId(new CiSoftwareComponentFilterDto(
                    ciId:         $id,
                    search:       $sbomSearch !== '' ? $sbomSearch : null,
                    ecosystem:    $sbomEco !== '' ? $sbomEco : null,
                    documentName: $sbomDoc !== '' ? $sbomDoc : null,
                    page:         $sbomPagination->page,
                    perPage:      $sbomPagination->perPage,
                ));
            }
            $softwareComponents = $sbomSearchRes['items'];

            if ($isVulnModuleActive) {
                try {
                    foreach ((new VulnerabilityFeedRepository($pdo))->findEnabledSources() as $feedSrc) {
                        if ($feedSrc->providerType === VulnerabilityFeedProvider::OSV_API) {
                            $hasEnabledOsvFeed = true;
                            break;
                        }
                    }
                } catch (Throwable) {
                }
            }

            if ($canViewVulnerabilities) {
                $userId = (int) Session::get('user_id', 0);
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $vulnAccess = new VulnerabilityAccessService(new ServiceCenterRepository($pdo), new CmdbRepository($pdo));
                $allowedSc = $vulnAccess->resolveAllowedServiceCenterIds($userId, $roleSlug, $perms);
                $ownedCis = $vulnAccess->resolveOwnedCiIdsForScope($userId, $roleSlug, $perms);
                $vulnSearchRes = (new VulnerabilityFindingRepository($pdo))->search(
                    new VulnerabilityFindingFilterDto(status: 'active', ciId: $id, page: 1, perPage: 10),
                    $allowedSc,
                    $ownedCis
                );
                $openVulnerabilities = $vulnSearchRes['items'];
                $openVulnTotalCount = (int) ($vulnSearchRes['total'] ?? count($openVulnerabilities));
            }
        } catch (Throwable) {
            $softwareComponents = [];
            $sbomDocuments = [];
            $sbomEcosystems = [];
            $sbomTotalCount = 0;
            $sbomPagination = null;
            $openVulnerabilities = [];
        }

        $canSyncCiOsv = $isVulnModuleActive
            && $hasEnabledOsvFeed
            && $sbomTotalCount > 0
            && !Session::isReadOnlyRevisor()
            && (
                $roleSlug === 'admin'
                || Session::hasPermission('cmdb.sbom.manage')
                || Session::hasPermission('cmdb.manage')
                || Session::hasPermission('vulnerability.triage')
                || Session::hasPermission('vulnerability.settings.manage')
            );
        $sbomBaseUrl = rtrim(trim((string) Env::get('APP_URL', '')), '/');
        if ($sbomBaseUrl === '') {
            $sbomBaseUrl = 'https://serviceanker.example.local';
        }

        $isIrmModuleActive = $modService->isEnabled(SystemModule::IRM);
        $canViewIrmConnectors = $isIrmModuleActive && (
            $isGlobalPrivileged
            || Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage')
            || Session::hasPermission('irm.ci.manage_entitlements')
            || Session::hasPermission('webhook.manage')
            || Session::hasPermission('irm.audit.view')
        );
        $canManageIrmConnectors = $isIrmModuleActive && !Session::isReadOnlyRevisor() && (
            $roleSlug === 'admin'
            || Session::hasPermission('irm.admin')
            || Session::hasPermission('webhook.manage')
        );
        $irmConnectors = [];
        if ($canViewIrmConnectors) {
            try {
                $pdo = Database::getConnection();
                $irmConnectors = (new IrmProvisioningConnectorRepository($pdo))->findDirectlyBoundToCi($id);
            } catch (Throwable) {
                $irmConnectors = [];
            }
        }

        $irmCertScheduleRow = null;
        $irmCertScheduleSettings = null;
        $irmActiveUsers = [];
        $canViewIrmCertPlanning = $isIrmModuleActive && (
            $roleSlug === 'admin'
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage')
            || Session::hasPermission('irm.ci.manage_entitlements')
            || Session::hasPermission('irm.certification.review')
        );
        if ($isIrmModuleActive) {
            try {
                $pdo = Database::getConnection();
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $userRepo = new UserRepository($pdo);
                $clock = new SystemClock();
                $scheduleService = new IrmCertificationScheduleService(
                    pdo:                $pdo,
                    scheduleRepository: new IrmCertificationScheduleRepository($pdo),
                    irmRepository:      new IrmRepository($pdo),
                    cmdbRepository:     new CmdbRepository($pdo),
                    userRepository:     $userRepo,
                    auditLogger:        new AuditLoggerService(new AuditLogRepository($pdo), $clock),
                    clock:              $clock,
                );
                $irmCertScheduleRow = $scheduleService->buildOverviewRowForCi(
                    ciId:              $id,
                    actorUserId:       $viewerUserId,
                    actorRoleSlug:     $roleSlug,
                    actorPermissions:  $perms,
                    isReadOnlyRevisor: Session::isReadOnlyRevisor(),
                );
                $irmCertScheduleSettings = $scheduleService->getGlobalSettings();
                if ($irmCertScheduleRow !== null && $irmCertScheduleRow->canEdit) {
                    $irmActiveUsers = $activeUsers !== [] ? $activeUsers : $userRepo->findAllActive();
                }
            } catch (Throwable) {
                $irmCertScheduleRow = null;
            }
        }

        View::render('cmdb/show', [
            'pageTitle'                => Translator::trans('cmdb.page_titles.show', ['name' => $ci->name, 'ci_number' => $ci->ciNumber]),
            'ci'                       => $ci,
            'relationships'            => $relationships,
            'allCis'                   => $allCis,
            'recentTickets'            => $recentTickets,
            'totalTicketsCount'        => $totalTicketsCount,
            'showAllTickets'           => $showAllTickets,
            'locations'                => $locations,
            'activeUsers'              => $activeUsers,
            'serviceCenters'           => $serviceCenters,
            'effectiveCiRouting'       => $effectiveCiRouting,
            'activeAssignment'         => $activeAssignment,
            'assignmentHistory'        => $assignmentHistory,
            'assignmentTotalCount'     => $assignmentTotalCount,
            'showAllAssignments'       => $showAllAssignments,
            'assignedUserLocationPath' => $assignedUserLocationPath,
            'showAllRelations'         => $showAllRelations,
            'showAllContracts'         => $showAllContracts,
            'expandSection'            => $expandSection,
            'relationTypes'            => CiRelationType::cases(),
            'ciTypes'                  => $this->cmdbService->getAvailableCiTypes(),
            'ciStatuses'               => CiStatus::cases(),
            'positions'                => $positions,
            'typeTemplates'            => $typeTemplates,
            'isContractModuleActive'   => $isContractModuleActive,
            'canViewContracts'         => $canViewContracts,
            'canViewLicenses'          => $canViewLicenses,
            'linkedContracts'          => $linkedContracts,
            'assignedLicenses'         => $assignedLicenses,
            'disposal'                 => $disposal,
            'isChangeModuleActive'     => $isChangeModuleActive,
            'canViewChanges'           => $canViewChanges,
            'linkedChanges'            => $linkedChanges,
            'totalChangesCount'        => $totalChangesCount,
            'showAllChanges'           => $showAllChanges,
            'isVulnModuleActive'       => $isVulnModuleActive,
            'canManageSbom'            => $canManageSbom,
            'canViewVulnerabilities'   => $canViewVulnerabilities,
            'canSyncCiOsv'             => $canSyncCiOsv,
            'hasEnabledOsvFeed'        => $hasEnabledOsvFeed,
            'sbomBaseUrl'              => $sbomBaseUrl,
            'softwareComponents'       => $softwareComponents,
            'sbomDocuments'            => $sbomDocuments,
            'sbomEcosystems'           => $sbomEcosystems,
            'sbomTotalCount'           => $sbomTotalCount,
            'sbomPagination'           => $sbomPagination,
            'sbomSearch'               => $sbomSearch,
            'sbomEco'                  => $sbomEco,
            'sbomDoc'                  => $sbomDoc,
            'openVulnerabilities'      => $openVulnerabilities,
            'openVulnTotalCount'       => $openVulnTotalCount,
            'canViewFullCmdb'          => $canViewFullCmdb,
            'isIrmModuleActive'        => $isIrmModuleActive,
            'canViewIrmConnectors'     => $canViewIrmConnectors,
            'canManageIrmConnectors'   => $canManageIrmConnectors,
            'irmConnectors'            => $irmConnectors,
            'irmCertScheduleRow'       => $irmCertScheduleRow,
            'irmCertScheduleSettings'  => $irmCertScheduleSettings,
            'irmCertScheduleIntervals' => IrmCertificationInterval::cases(),
            'irmCertCampaignTypes'     => IrmCampaignType::cases(),
            'irmActiveUsers'           => $irmActiveUsers,
            'canViewIrmCertPlanning'   => $canViewIrmCertPlanning,
            'accessControlStatuses'    => CiAccessControlStatus::cases(),
            'canEditAccessControl'     => !Session::isReadOnlyRevisor() && (
                $roleSlug === 'admin'
                || Session::hasPermission('cmdb.manage')
                || Session::hasPermission('irm.admin')
                || Session::hasPermission('irm.entitlements.manage')
                || ($irmCertScheduleRow !== null && $irmCertScheduleRow->canEdit)
            ),
            'securityCriticalities'    => CiSecurityCriticality::cases(),
            'networkExposures'         => CiNetworkExposure::cases(),
        ]);
    }

    public function dispose(Request $request, string $id): void
    {
        $ciId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.ci_access_denied'));
            return;
        }

        try {
            $disposalCompany   = trim((string) $request->input('disposal_company', ''));
            $certificateNumber = trim((string) $request->input('certificate_number', ''));
            $securityLevel     = trim((string) $request->input('security_level', 'H-5'));
            $disposalDateStr   = trim((string) $request->input('disposal_date', ''));

            $disposalDate = $disposalDateStr !== '' ? new DateTimeImmutable($disposalDateStr) : new DateTimeImmutable('now');

            $dto = new RecordAssetDisposalDto(
                ciItemId:          $ciId,
                disposalDate:      $disposalDate,
                disposalCompany:   $disposalCompany,
                securityLevel:     $securityLevel,
                certificateNumber: $certificateNumber,
                disposedByUserId:  $actorUserId,
            );

            $service = $this->disposalService ?? new AssetDisposalService();
            $service->recordDisposal($dto, $actorUserId, $request->ip(), $request->userAgent());

            Session::flash('success', Translator::trans('cmdb.messages.ci_disposed'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_dispose_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/cmdb/' . $ciId);
    }

    public function updateSecurityClassification(Request $request, string $id): void
    {
        $ciId = (int) $id;
        $actorId = (int) Session::get('user_id', 0);
        try {
            $crit = CiSecurityCriticality::tryFrom((string) $request->input('security_criticality', 'normal')) ?? CiSecurityCriticality::NORMAL;
            $exp = CiNetworkExposure::tryFrom((string) $request->input('network_exposure', 'internal')) ?? CiNetworkExposure::INTERNAL;
            $recalculated = $this->createSbomService()->updateSecurityClassification($ciId, $crit, $exp, $actorId);
            $msg = Translator::trans('cmdb.messages.security_classification_saved');
            if ($recalculated > 0) {
                $msg .= ' ' . Translator::trans('cmdb.messages.security_classification_recalculated', ['count' => $recalculated]);
            }
            Session::flash('success', $msg);
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/cmdb/' . $ciId);
    }

    public function uploadSbom(Request $request, string $id): void
    {
        $ciId = (int) $id;
        $actorId = (int) Session::get('user_id', 0);
        try {
            $file = $request->file('sbom_file');
            if ($file === null || !$file->isValidUpload() || !is_readable($file->tmpPath)) {
                throw new ValidationException(Translator::trans('cmdb.messages.sbom_file_required'));
            }
            $filename = basename($file->originalName);
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if ($ext !== 'json') {
                throw new ValidationException(Translator::trans('cmdb.messages.sbom_json_only'));
            }
            // SA-M18: Pre-Read-Größenprüfung (max. 20 MB) vor vollständigem Einlesen in den RAM
            $maxSbomBytes = 20 * 1024 * 1024;
            $fileSize = (int) (@filesize($file->tmpPath) ?: 0);
            if ($fileSize <= 0 || $fileSize > $maxSbomBytes) {
                throw new ValidationException('Die SBOM-Datei ist leer oder überschreitet das Limit von 20 MB.');
            }
            $raw = (string) file_get_contents($file->tmpPath, false, null, 0, $maxSbomBytes + 1);
            if (strlen($raw) > $maxSbomBytes) {
                throw new ValidationException('Die SBOM-Datei überschreitet das Limit von 20 MB.');
            }
            $syncOs = $request->input('sync_os_metadata', '0') === '1';
            $res = Session::withUnlockedSession(
                fn() => $this->createSbomService()->importSbomJson($ciId, $raw, $filename, $actorId, true, $syncOs)
            );
            $msg = Translator::trans('cmdb.messages.sbom_imported', [
                'parsed'   => $res->componentsParsed,
                'inserted' => $res->componentsInserted,
                'updated'  => $res->componentsUpdated,
            ]);
            if ($res->osMetadataUpdated) {
                $msg .= ' ' . Translator::trans('cmdb.messages.sbom_os_synced');
            }
            if ($res->recorrelation !== null && ($res->recorrelation->matchesCreated > 0 || $res->recorrelation->advisoriesReopened > 0)) {
                $msg .= ' ' . Translator::trans('vulnerabilities.messages.recorrelate_completed', [
                    'scanned'   => $res->recorrelation->advisoriesScanned,
                    'matches'   => $res->recorrelation->matchesCreated,
                    'stale'     => $res->recorrelation->staleMatchesRemoved,
                    'reopened'  => $res->recorrelation->advisoriesReopened,
                    'affected'  => $res->recorrelation->affectedNewMatches,
                    'conflicts' => $res->recorrelation->exclusionConflictsFlagged,
                ]);
            }
            Session::flash('success', $msg);
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/cmdb/' . $ciId . '#ci-security-sbom');
    }

    /**
     * Liefert das statische, abhängigkeitsfreie Linux-SBOM-Generator-Skript mit striktem Pfad-Containment & Sandbox-CSP aus (F-108).
     */
    public function downloadLinuxSbomScript(Request $request): void
    {
        $binDir = realpath(dirname(__DIR__, 2) . '/bin');
        $scriptPath = $binDir !== false ? realpath($binDir . '/serviceanker-linux-sbom.sh') : false;

        if ($binDir === false || $scriptPath === false || !str_starts_with($scriptPath, $binDir . DIRECTORY_SEPARATOR) || !is_file($scriptPath) || !is_readable($scriptPath)) {
            Response::abort($request, 404, Translator::trans('cmdb.messages.linux_sbom_script_missing'));
            return;
        }

        $size = (int) filesize($scriptPath);
        header('Content-Type: text/x-shellscript; charset=utf-8');
        header('Content-Disposition: attachment; filename="serviceanker-linux-sbom.sh"');
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        header('Cache-Control: private, no-store');
        readfile($scriptPath);
    }

    /**
     * Entfernt sämtliche Komponenten eines einzelnen importierten SBOM-Dokuments an einem CI (F-108).
     */
    public function deleteSbomDocument(Request $request, string $id): void
    {
        $ciId = (int) $id;
        $actorId = (int) Session::get('user_id', 0);
        try {
            $sourceType = SoftwareComponentSource::tryFrom((string) $request->input('source_type', ''));
            $documentName = trim((string) $request->input('document_name', ''));
            if ($sourceType === null || $documentName === '') {
                throw new ValidationException(Translator::trans('cmdb.messages.sbom_document_invalid'));
            }
            $res = Session::withUnlockedSession(
                fn() => $this->createSbomService()->deleteSbomDocument($ciId, $sourceType, $documentName, $actorId)
            );
            $msg = Translator::trans('cmdb.messages.sbom_document_deleted', [
                'name'  => $documentName,
                'count' => $res['removed'],
            ]);
            $rec = $res['recorrelation'];
            if ($rec !== null && $rec->staleMatchesRemoved > 0) {
                $msg .= ' ' . Translator::trans('vulnerabilities.messages.recorrelate_completed', [
                    'scanned'   => $rec->advisoriesScanned,
                    'matches'   => $rec->matchesCreated,
                    'stale'     => $rec->staleMatchesRemoved,
                    'reopened'  => $rec->advisoriesReopened,
                    'affected'  => $rec->affectedNewMatches,
                    'conflicts' => $rec->exclusionConflictsFlagged,
                ]);
            }
            Session::flash('success', $msg);
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/cmdb/' . $ciId . '#ci-security-sbom');
    }

    /**
     * Stößt einen gezielten OSV.dev-Abgleich ausschließlich für die PURLs dieses CIs an (F-108).
     */
    public function syncCiOsv(Request $request, string $id): void
    {
        $ciId = (int) $id;
        $actorId = (int) Session::get('user_id', 0);
        if ($actorId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.ci_access_denied'));
            return;
        }

        $rl = RateLimiter::attempt('cmdb_ci_osv_sync', (string) $actorId, 10, 300);
        if (!$rl['allowed']) {
            Session::flash('error', Translator::trans('cmdb.messages.sbom_osv_rate_limited'));
            Response::redirect('/cmdb/' . $ciId . '#ci-security-sbom');
            return;
        }

        try {
            $res = Session::withUnlockedSession(
                fn() => $this->createFeedSyncService()->syncOsvForCi($ciId, $actorId)
            );
            if ($res->remainingUnhydrated > 0) {
                Session::flash('success', Translator::trans('cmdb.messages.sbom_osv_synced_partial', [
                    'fetched'   => $res->advisoriesFetched,
                    'created'   => $res->advisoriesCreated,
                    'matches'   => $res->matchesDetected,
                    'remaining' => $res->remainingUnhydrated,
                ]));
            } elseif ($res->partialBudgetReached) {
                Session::flash('success', Translator::trans('cmdb.messages.sbom_osv_synced_budget', [
                    'fetched' => $res->advisoriesFetched,
                    'created' => $res->advisoriesCreated,
                    'matches' => $res->matchesDetected,
                ]));
            } else {
                Session::flash('success', Translator::trans('cmdb.messages.sbom_osv_synced', [
                    'fetched' => $res->advisoriesFetched,
                    'created' => $res->advisoriesCreated,
                    'matches' => $res->matchesDetected,
                ]));
            }
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/cmdb/' . $ciId . '#ci-security-sbom');
    }

    public function addSoftwareComponent(Request $request, string $id): void
    {
        $ciId = (int) $id;
        $actorId = (int) Session::get('user_id', 0);
        try {
            $product = trim((string) $request->input('product', ''));
            $vendor = trim((string) $request->input('vendor', '')) ?: null;
            $version = trim((string) $request->input('version', '')) ?: null;
            $cpe23 = trim((string) $request->input('cpe23', '')) ?: null;
            $purl = trim((string) $request->input('purl', '')) ?: null;
            $eco = $purl !== null ? SbomImportService::extractEcosystemFromPurl($purl) : (trim((string) $request->input('ecosystem', '')) ?: null);

            $saved = $this->createSbomService()->addManualComponentWithRecorrelation(new CiSoftwareComponentDto(
                ciId:       $ciId,
                product:    $product,
                vendor:     $vendor,
                version:    $version,
                cpe23:      $cpe23,
                purl:       $purl,
                ecosystem:  $eco,
                sourceType: SoftwareComponentSource::MANUAL,
            ), $actorId);
            $msg = Translator::trans('cmdb.messages.component_saved');
            $rec = $saved['recorrelation'];
            if ($rec !== null && ($rec->matchesCreated > 0 || $rec->advisoriesReopened > 0 || $rec->staleMatchesRemoved > 0)) {
                $msg .= ' ' . Translator::trans('vulnerabilities.messages.recorrelate_completed', [
                    'scanned'   => $rec->advisoriesScanned,
                    'matches'   => $rec->matchesCreated,
                    'stale'     => $rec->staleMatchesRemoved,
                    'reopened'  => $rec->advisoriesReopened,
                    'affected'  => $rec->affectedNewMatches,
                    'conflicts' => $rec->exclusionConflictsFlagged,
                ]);
            }
            Session::flash('success', $msg);
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/cmdb/' . $ciId);
    }

    public function deleteSoftwareComponent(Request $request, string $id, string $componentId): void
    {
        $ciId = (int) $id;
        $actorId = (int) Session::get('user_id', 0);
        try {
            $rec = $this->createSbomService()->deleteComponentWithRecorrelation($ciId, (int) $componentId, $actorId);
            $msg = Translator::trans('cmdb.messages.component_deleted');
            if ($rec !== null && $rec->staleMatchesRemoved > 0) {
                $msg .= ' ' . Translator::trans('vulnerabilities.messages.recorrelate_completed', [
                    'scanned'   => $rec->advisoriesScanned,
                    'matches'   => $rec->matchesCreated,
                    'stale'     => $rec->staleMatchesRemoved,
                    'reopened'  => $rec->advisoriesReopened,
                    'affected'  => $rec->affectedNewMatches,
                    'conflicts' => $rec->exclusionConflictsFlagged,
                ]);
            }
            Session::flash('success', $msg);
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/cmdb/' . $ciId);
    }

    private function createSbomService(?PDO $pdo = null): SbomImportService
    {
        if ($pdo === null && $this->sbomImportService !== null) {
            return $this->sbomImportService;
        }

        $pdo ??= Database::getConnection();
        $clock = new SystemClock();
        $auditRepo = new AuditLogRepository($pdo);
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $cmdbRepo = new CmdbRepository($pdo);
        $compRepo = new CiSoftwareComponentRepository($pdo);
        $scRepo = new ServiceCenterRepository($pdo);
        [$notifSvc, $vulnNotifSvc] = $this->createVulnerabilityNotificationServices($pdo, $clock, $auditRepo, $auditLogger, $scRepo);

        $advRepo = new VulnerabilityAdvisoryRepository($pdo);
        $corrSvc = new VulnerabilityCorrelationService(
            pdo:                           $pdo,
            advisoryRepository:            $advRepo,
            feedRepository:                new VulnerabilityFeedRepository($pdo),
            componentRepository:           $compRepo,
            cmdbRepository:                $cmdbRepo,
            clock:                         $clock,
            runRepository:                 new VulnerabilityCorrelationRunRepository($pdo),
            exclusionRuleRepository:       new VulnerabilityExclusionRuleRepository($pdo),
            auditLogger:                   $auditLogger,
            notificationPreferenceService: $notifSvc,
            notificationService:           $vulnNotifSvc,
        );

        $modService = $this->moduleService ?? new ModuleManagementService($pdo);
        $vulnSvc = new VulnerabilityService(
            pdo:                 $pdo,
            advisoryRepository:  $advRepo,
            findingRepository:   new VulnerabilityFindingRepository($pdo),
            slaPolicyRepository: new VulnerabilitySlaPolicyRepository($pdo),
            cmdbRepository:      $cmdbRepo,
            riskScoringService:  new VulnerabilityRiskScoringService(),
            auditLogger:         $auditLogger,
            clock:               $clock,
            accessService:       new VulnerabilityAccessService($scRepo, $cmdbRepo),
            campaignRepository:  new VulnerabilityCampaignRepository($pdo),
            notificationService: $vulnNotifSvc,
        );

        $driftSvc = new CiDriftDetectionService(
            new CiDriftRepository($pdo),
            new CiBaselineRepository($pdo),
            $cmdbRepo,
            $auditRepo,
            $pdo
        );

        return new SbomImportService(
            $pdo,
            $cmdbRepo,
            $compRepo,
            $auditLogger,
            $clock,
            $corrSvc,
            $vulnSvc,
            $modService,
            $driftSvc,
        );
    }

    private function createFeedSyncService(?PDO $pdo = null): VulnerabilityFeedSyncService
    {
        if ($pdo === null && $this->feedSyncService !== null) {
            return $this->feedSyncService;
        }

        $pdo ??= Database::getConnection();
        $clock = new SystemClock();
        $auditRepo = new AuditLogRepository($pdo);
        $auditLogger = new AuditLoggerService($auditRepo, $clock);
        $cmdbRepo = new CmdbRepository($pdo);
        $compRepo = new CiSoftwareComponentRepository($pdo);
        $advRepo = new VulnerabilityAdvisoryRepository($pdo);
        $feedRepo = new VulnerabilityFeedRepository($pdo);
        $scRepo = new ServiceCenterRepository($pdo);
        $exclRuleRepo = new VulnerabilityExclusionRuleRepository($pdo);

        [$notifSvc, $vulnNotifSvc] = $this->createVulnerabilityNotificationServices($pdo, $clock, $auditRepo, $auditLogger, $scRepo);

        $vulnSvc = new VulnerabilityService(
            pdo:                 $pdo,
            advisoryRepository:  $advRepo,
            findingRepository:   new VulnerabilityFindingRepository($pdo),
            slaPolicyRepository: new VulnerabilitySlaPolicyRepository($pdo),
            cmdbRepository:      $cmdbRepo,
            riskScoringService:  new VulnerabilityRiskScoringService(),
            auditLogger:         $auditLogger,
            clock:               $clock,
            accessService:       new VulnerabilityAccessService($scRepo, $cmdbRepo),
            campaignRepository:  new VulnerabilityCampaignRepository($pdo),
            notificationService: $vulnNotifSvc,
        );

        $corrSvc = new VulnerabilityCorrelationService(
            pdo:                           $pdo,
            advisoryRepository:            $advRepo,
            feedRepository:                $feedRepo,
            componentRepository:           $compRepo,
            cmdbRepository:                $cmdbRepo,
            clock:                         $clock,
            runRepository:                 new VulnerabilityCorrelationRunRepository($pdo),
            exclusionRuleRepository:       $exclRuleRepo,
            auditLogger:                   $auditLogger,
            notificationPreferenceService: $notifSvc,
            notificationService:           $vulnNotifSvc,
        );

        $exclSvc = new VulnerabilityExclusionService(
            pdo:                $pdo,
            ruleRepository:     $exclRuleRepo,
            advisoryRepository: $advRepo,
            feedRepository:     $feedRepo,
            auditLogger:        $auditLogger,
            clock:              $clock,
        );

        return new VulnerabilityFeedSyncService(
            pdo:                 $pdo,
            feedRepository:      $feedRepo,
            advisoryRepository:  $advRepo,
            componentRepository: $compRepo,
            vulnerabilityService:$vulnSvc,
            correlationService:  $corrSvc,
            adapterFactory:      new VulnerabilityFeedAdapterFactory(),
            auditLogger:         $auditLogger,
            clock:               $clock,
            exclusionService:    $exclSvc,
        );
    }

    /**
     * @return array{0: NotificationPreferenceService, 1: VulnerabilityNotificationService}
     */
    private function createVulnerabilityNotificationServices(
        PDO $pdo,
        SystemClock $clock,
        AuditLogRepository $auditRepo,
        AuditLoggerService $auditLogger,
        ServiceCenterRepository $scRepo,
    ): array {
        $notifSvc = new NotificationPreferenceService(
            new NotificationPreferenceRepository($pdo),
            new UserRepository($pdo),
            $auditRepo,
            $pdo
        );
        $emailTplSvc = new EmailTemplateService(
            repository:              new EmailNotificationTemplateRepository($pdo),
            auditLogger:             $auditLogger,
            clock:                   $clock,
            pdo:                     $pdo,
            serviceCenterRepository: $scRepo,
        );
        $vulnNotifSvc = new VulnerabilityNotificationService(
            $pdo,
            $clock,
            $emailTplSvc,
            $notifSvc,
            $scRepo
        );

        return [$notifSvc, $vulnNotifSvc];
    }

    public function edit(Request $request, string $id): void
    {
        $id = (int) $id;
        $ci = $this->cmdbService->getCiById($id);

        if ($ci === null) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_not_found'));
            Response::redirect('/cmdb');
            return;
        }

        $positions = $this->cmdbService->getAllOrgPositions();
        $typeTemplates = $this->cmdbService->getAllTypeTemplates();
        $numberPreviews = $this->cmdbService->getAllNumberPreviews();
        $locations = [];
        $activeUsers = [];
        $serviceCenters = [];
        try {
            $pdo = Database::getConnection();
            $locations = (new LocationService($pdo))->listTree(onlyActive: true, includeUsageCounts: false);
            $activeUsers = (new UserRepository($pdo))->findAllActive();
            $serviceCenters = (new ServiceCenterRepository($pdo))->findAllActive();
        } catch (Throwable) {
            // Tolerant
        }

        View::render('cmdb/edit', [
            'pageTitle'             => Translator::trans('cmdb.page_titles.edit', ['name' => $ci->name]),
            'ci'                    => $ci,
            'ciTypes'               => $this->cmdbService->getAvailableCiTypes(),
            'ciStatuses'            => CiStatus::cases(),
            'accessControlStatuses' => CiAccessControlStatus::cases(),
            'positions'             => $positions,
            'locations'             => $locations,
            'activeUsers'           => $activeUsers,
            'serviceCenters'        => $serviceCenters,
            'typeTemplates'         => $typeTemplates,
            'numberPreviews'        => $numberPreviews,
        ]);
    }

    public function store(Request $request): void
    {
        $userId = (int) Session::get('user_id', 0);

        try {
            $typeStr = trim((string) $request->input('type', ''));
            $type = $typeStr === ''
                ? CiType::SERVER
                : ($this->cmdbService->resolveCiType($typeStr) ?? throw new ValidationException(Translator::trans('cmdb.messages.invalid_ci_type')));

            $statusStr = (string) $request->input('status', 'operational');
            $status = CiStatus::tryFrom($statusStr) ?? CiStatus::OPERATIONAL;

            $structuredAttrs = $request->input('attribute_fields', []);
            $rawAttrsInput   = $request->input('attributes', '');
            $attrs = null;
            if (is_array($structuredAttrs) && !empty($structuredAttrs)) {
                $attrs = $this->cmdbService->prepareAttributesForCi(
                    $type,
                    $structuredAttrs,
                    is_string($rawAttrsInput) ? $rawAttrsInput : null
                );
            } elseif (is_string($rawAttrsInput) && trim($rawAttrsInput) !== '') {
                $decoded = json_decode(trim($rawAttrsInput), true);
                if (is_array($decoded)) {
                    $attrs = $decoded;
                }
            } elseif (is_array($rawAttrsInput)) {
                $attrs = $rawAttrsInput;
            }

            $boPosId = $request->input('business_owner_position_id') ? (int) $request->input('business_owner_position_id') : null;
            $toPosId = $request->input('technical_owner_position_id') ? (int) $request->input('technical_owner_position_id') : null;
            $amPosId = $request->input('access_manager_position_id') ? (int) $request->input('access_manager_position_id') : null;

            $acStatus = CiAccessControlStatus::tryFrom(trim((string) $request->input('access_control_status', 'unknown')))
                ?? CiAccessControlStatus::UNKNOWN;

            $locRaw = $request->input('location_id');
            $locationId = ($locRaw !== null && $locRaw !== '' && is_numeric($locRaw) && (int) $locRaw > 0) ? (int) $locRaw : null;
            $assignedRaw = $request->input('assigned_user_id');
            $assignedUserId = ($assignedRaw !== null && $assignedRaw !== '' && is_numeric($assignedRaw) && (int) $assignedRaw > 0) ? (int) $assignedRaw : null;
            $assignmentNote = trim((string) $request->input('assignment_note', '')) ?: null;

            $firstScRaw = $request->input('first_level_service_center_id');
            $firstLevelScId = ($firstScRaw !== null && $firstScRaw !== '' && is_numeric($firstScRaw) && (int) $firstScRaw > 0) ? (int) $firstScRaw : null;
            $secondScRaw = $request->input('second_level_service_center_id');
            $secondLevelScId = ($secondScRaw !== null && $secondScRaw !== '' && is_numeric($secondScRaw) && (int) $secondScRaw > 0) ? (int) $secondScRaw : null;
            $incSelRaw = $request->input('incident_selectable');
            $incidentSelectable = match (is_scalar($incSelRaw) ? trim((string) $incSelRaw) : '') {
                '1'     => true,
                '0'     => false,
                default => null,
            };

            $dto = new CreateConfigurationItemDto(
                ciNumber:                  trim((string) $request->input('ci_number', '')),
                name:                      trim((string) $request->input('name', '')),
                type:                      $type,
                status:                    $status,
                ownerId:                   $request->input('owner_id') ? (int) $request->input('owner_id') : null,
                location:                  trim((string) $request->input('location', '')) ?: null,
                ipAddress:                 trim((string) $request->input('ip_address', '')) ?: null,
                attributes:                $attrs,
                assetTag:                  trim((string) $request->input('asset_tag', '')) ?: null,
                barcodeData:               trim((string) $request->input('barcode_data', '')) ?: null,
                businessOwnerPositionId:   $boPosId,
                technicalOwnerPositionId:  $toPosId,
                accessManagerPositionId:   $amPosId,
                accessControlStatus:       $acStatus,
                locationId:                $locationId,
                assignedUserId:            $assignedUserId,
                assignmentNote:            $assignmentNote,
                firstLevelServiceCenterId: $firstLevelScId,
                secondLevelServiceCenterId:$secondLevelScId,
                incidentSelectable:        $incidentSelectable,
            );

            $createdRes = Session::withUnlockedSession(
                fn(): array => $this->cmdbService->createCiWithRecorrelation($dto, $userId)
            );
            $ci = $createdRes['ci'];
            $msg = Translator::trans('cmdb.messages.ci_created', ['ci_number' => $ci->ciNumber]);
            $msg .= $this->formatRecorrelationSuffix($createdRes['recorrelation']);
            Session::flash('success', $msg);
            Response::redirect("/cmdb/{$ci->id}");
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/cmdb');
        }
    }

    public function update(Request $request, string $id): void
    {
        $ciId   = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        try {
            $typeStr = trim((string) $request->input('type', ''));
            $type = $typeStr === ''
                ? CiType::SERVER
                : ($this->cmdbService->resolveCiType($typeStr) ?? throw new ValidationException(Translator::trans('cmdb.messages.invalid_ci_type')));

            $statusStr = (string) $request->input('status', 'operational');
            $status = CiStatus::tryFrom($statusStr) ?? CiStatus::OPERATIONAL;

            $structuredAttrs = $request->input('attribute_fields', []);
            $rawAttrsInput   = $request->input('attributes', '');
            $attrs = null;
            if (is_array($structuredAttrs) && !empty($structuredAttrs)) {
                $attrs = $this->cmdbService->prepareAttributesForCi(
                    $type,
                    $structuredAttrs,
                    is_string($rawAttrsInput) ? $rawAttrsInput : null
                );
            } elseif (is_string($rawAttrsInput) && trim($rawAttrsInput) !== '') {
                $decoded = json_decode(trim($rawAttrsInput), true);
                if (is_array($decoded)) {
                    $attrs = $decoded;
                }
            } elseif (is_array($rawAttrsInput)) {
                $attrs = $rawAttrsInput;
            }

            $boPosId = $request->input('business_owner_position_id') ? (int) $request->input('business_owner_position_id') : null;
            $toPosId = $request->input('technical_owner_position_id') ? (int) $request->input('technical_owner_position_id') : null;
            $amPosId = $request->input('access_manager_position_id') ? (int) $request->input('access_manager_position_id') : null;

            $acRaw = $request->input('access_control_status');
            $acStatus = ($acRaw !== null && trim((string) $acRaw) !== '')
                ? CiAccessControlStatus::tryFrom(trim((string) $acRaw))
                : null;
            $acReasonRaw = trim((string) $request->input('access_control_change_reason', ''));
            $generateAssetTag = (string) $request->input('generate_asset_tag', '') === '1';

            $locRaw = $request->input('location_id');
            $locationIdProvided = $request->has('location_id');
            $locationId = ($locRaw !== null && $locRaw !== '' && is_numeric($locRaw) && (int) $locRaw > 0) ? (int) $locRaw : null;
            $assignedRaw = $request->input('assigned_user_id');
            $assignedUserIdProvided = $request->has('assigned_user_id');
            $assignedUserId = ($assignedRaw !== null && $assignedRaw !== '' && is_numeric($assignedRaw) && (int) $assignedRaw > 0) ? (int) $assignedRaw : null;
            $assignmentNote = trim((string) $request->input('assignment_note', '')) ?: null;

            $routingFieldsProvided = $request->has('first_level_service_center_id')
                || $request->has('second_level_service_center_id')
                || $request->has('incident_selectable');
            $firstScRaw = $request->input('first_level_service_center_id');
            $firstLevelScId = ($firstScRaw !== null && $firstScRaw !== '' && is_numeric($firstScRaw) && (int) $firstScRaw > 0) ? (int) $firstScRaw : null;
            $secondScRaw = $request->input('second_level_service_center_id');
            $secondLevelScId = ($secondScRaw !== null && $secondScRaw !== '' && is_numeric($secondScRaw) && (int) $secondScRaw > 0) ? (int) $secondScRaw : null;
            $incSelRaw = $request->input('incident_selectable');
            $incidentSelectable = match (is_scalar($incSelRaw) ? trim((string) $incSelRaw) : '') {
                '1'     => true,
                '0'     => false,
                default => null,
            };

            $dto = new UpdateConfigurationItemDto(
                id:                         $ciId,
                ciNumber:                   trim((string) $request->input('ci_number', '')),
                name:                       trim((string) $request->input('name', '')),
                type:                       $type,
                status:                     $status,
                location:                   trim((string) $request->input('location', '')) ?: null,
                ipAddress:                  trim((string) $request->input('ip_address', '')) ?: null,
                attributes:                 $attrs,
                assetTag:                   trim((string) $request->input('asset_tag', '')) ?: null,
                barcodeData:                trim((string) $request->input('barcode_data', '')) ?: null,
                businessOwnerPositionId:    $boPosId,
                technicalOwnerPositionId:   $toPosId,
                accessManagerPositionId:    $amPosId,
                accessControlStatus:        $acStatus,
                accessControlChangeReason:  $acReasonRaw !== '' ? $acReasonRaw : null,
                generateAssetTag:           $generateAssetTag,
                locationId:                 $locationId,
                locationIdProvided:         $locationIdProvided,
                assignedUserId:             $assignedUserId,
                assignedUserIdProvided:     $assignedUserIdProvided,
                assignmentNote:             $assignmentNote,
                firstLevelServiceCenterId:  $firstLevelScId,
                secondLevelServiceCenterId: $secondLevelScId,
                incidentSelectable:         $incidentSelectable,
                routingFieldsProvided:      $routingFieldsProvided,
            );

            $updatedRes = Session::withUnlockedSession(
                fn(): array => $this->cmdbService->updateCiWithRecorrelation($dto, $userId)
            );
            $msg = Translator::trans('cmdb.messages.ci_updated', ['ci_number' => $dto->ciNumber]);
            $msg .= $this->formatRecorrelationSuffix($updatedRes['recorrelation']);
            Session::flash('success', $msg);
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_update_error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/cmdb/{$ciId}");
    }

    /**
     * Weist ein CI persönlich einem aktiven Benutzer zu oder weist es atomar um (F-126).
     */
    public function assignUser(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('cmdb.manage')) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.ci_access_denied'));
            return;
        }

        $ciId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $targetUserId = (int) $request->input('assigned_user_id', 0);
        $note = trim((string) $request->input('assignment_note', '')) ?: null;

        try {
            $assignService = new CiAssignmentService(Database::getConnection());
            $assignment = $assignService->assignCiToUser(new AssignCiUserDto(
                ciId:        $ciId,
                userId:      $targetUserId,
                note:        $note,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('cmdb.assignments.messages.assigned', [
                'user' => $assignment->userDisplayName,
            ]));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.assignments.messages.error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/cmdb/{$ciId}?expand=ci-personal-assignment#ci-personal-assignment");
    }

    /**
     * Erfasst die Rücknahme einer persönlichen CI-Zuordnung (F-126).
     */
    public function unassignUser(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor() || !Session::hasPermission('cmdb.manage')) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.ci_access_denied'));
            return;
        }

        $ciId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $note = trim((string) $request->input('return_note', '')) ?: null;

        try {
            $assignService = new CiAssignmentService(Database::getConnection());
            $assignService->unassignCiUser(new UnassignCiUserDto(
                ciId:        $ciId,
                note:        $note,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            ));
            Session::flash('success', Translator::trans('cmdb.assignments.messages.unassigned'));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.assignments.messages.error', ['message' => $e->getMessage()]));
        }

        Response::redirect("/cmdb/{$ciId}?expand=ci-personal-assignment#ci-personal-assignment");
    }

    /**
     * Aktualisiert das CI-Merkmal "Verfügt über Berechtigungssystem" (unknown / yes / no)
     * für CMDB-Pfleger (`cmdb.manage`) und IRM-Berechtigte (`irm.admin`, `irm.entitlements.manage`,
     * `irm.ci.manage_entitlements` für eigene CIs) (F-106).
     */
    public function updateAccessControl(Request $request, string $id): void
    {
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.access_control_forbidden'));
            return;
        }

        $ciId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.not_authenticated'));
            return;
        }

        $returnTo = trim((string) $request->input('return_to', 'cmdb'));
        $redirectUrl = $returnTo === 'schedules'
            ? '/irm/certification?tab=schedules'
            : '/cmdb/' . $ciId;

        $ci = $this->cmdbService->getCiById($ciId);
        if ($ci === null) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_not_found'));
            Response::redirect($returnTo === 'schedules' ? '/irm/certification?tab=schedules' : '/cmdb');
            return;
        }

        $roleSlug = (string) Session::get('role_slug', 'requester');
        $rawPerms = Session::get('permissions', []);
        $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];

        $canManage = $roleSlug === 'admin'
            || Session::hasPermission('cmdb.manage')
            || Session::hasPermission('irm.admin')
            || Session::hasPermission('irm.entitlements.manage');

        if (!$canManage && Session::hasPermission('irm.ci.manage_entitlements')) {
            try {
                $pdo = Database::getConnection();
                $clock = new SystemClock();
                $scheduleService = new IrmCertificationScheduleService(
                    pdo:                $pdo,
                    scheduleRepository: new IrmCertificationScheduleRepository($pdo),
                    irmRepository:      new IrmRepository($pdo),
                    cmdbRepository:     new CmdbRepository($pdo),
                    userRepository:     new UserRepository($pdo),
                    auditLogger:        new AuditLoggerService(new AuditLogRepository($pdo), $clock),
                    clock:              $clock,
                );
                $canManage = $scheduleService->canManageScheduleForCi($ci, $actorUserId, $roleSlug, $perms, false);
            } catch (Throwable) {
                $canManage = false;
            }
        }

        if (!$canManage) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.access_control_forbidden'));
            return;
        }

        $status = CiAccessControlStatus::tryFrom(trim((string) $request->input('access_control_status', '')))
            ?? $ci->accessControlStatus;
        $reasonRaw = trim((string) $request->input('reason', ''));

        try {
            $updated = $this->cmdbService->updateAccessControlStatus(
                dto:         new UpdateCiAccessControlDto(
                    ciId:   $ciId,
                    status: $status,
                    reason: $reasonRaw !== '' ? $reasonRaw : null,
                ),
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('cmdb.messages.access_control_updated', [
                'ci_number' => $updated->ciNumber,
            ]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirectUrl);
    }

    public function updateStatus(Request $request, string $id): void
    {
        $ciId   = (int) $id;
        $userId = (int) Session::get('user_id', 0);

        $statusStr = (string) $request->input('status', '');
        $status    = CiStatus::tryFrom($statusStr);
        $reason    = trim((string) $request->input('reason', ''));

        if ($status === null) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_status_invalid'));
            Response::redirect("/cmdb/{$ciId}");
            return;
        }

        try {
            $rec = Session::withUnlockedSession(
                fn() => $this->cmdbService->updateCiStatusWithRecorrelation(new UpdateConfigurationItemStatusDto(
                    ciId:   $ciId,
                    status: $status,
                    reason: $reason !== '' ? $reason : null,
                    userId: $userId,
                ))
            );
            $msg = Translator::trans('cmdb.messages.ci_status_updated');
            $msg .= $this->formatRecorrelationSuffix($rec);
            Session::flash('success', $msg);
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        $redirectTo = trim((string) $request->input('redirect_to', ''));
        if ($redirectTo !== '' && \App\Middleware\AuthMiddleware::isSafeRedirectUrl($redirectTo)) {
            Response::redirect($redirectTo);
            return;
        }

        Response::redirect("/cmdb/{$ciId}");
    }

    public function addRelationship(Request $request, string $id): void
    {
        $parentCiId = (int) $id;
        $userId     = (int) Session::get('user_id', 0);

        $childCiId  = (int) $request->input('child_ci_id', 0);
        $relTypeStr = (string) $request->input('relation_type', '');
        $relType    = CiRelationType::tryFrom($relTypeStr);

        if ($relType === null || $childCiId <= 0) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_relation_invalid'));
            Response::redirect("/cmdb/{$parentCiId}");
            return;
        }

        try {
            $this->cmdbService->createRelationship(new CreateCiRelationshipDto(
                parentCiId:   $parentCiId,
                childCiId:    $childCiId,
                relationType: $relType,
                userId:       $userId,
            ));
            Session::flash('success', Translator::trans('cmdb.messages.ci_relation_created'));
        } catch (ValidationException|NotFoundException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect("/cmdb/{$parentCiId}");
    }

    /**
     * Druckansicht für das Barcode- / QR-Code-Asset-Etikett (F-010).
     */
    public function showLabel(Request $request, string $id): void
    {
        $id = (int) $id;
        $ci = $this->cmdbService->getCiById($id);

        if ($ci === null) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_not_found'));
            Response::redirect('/cmdb');
            return;
        }
        if (!$this->canAccessCi($ci)) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.ci_label_access_denied'));
            return;
        }

        $labelService = $this->assetLabelService ?? new AssetLabelService();

        $configuredBase = rtrim((string) \App\Core\Env::get('APP_URL', ''), '/');
        $baseUrl = $configuredBase !== '' ? $configuredBase : ($request->scheme() . '://' . $request->host());

        $labelSvg = $labelService->generateAssetLabelSvg($ci, $baseUrl);
        $scanUrl = $labelService->getScanUrl($ci, $baseUrl);
        $qrSvg = $labelService->generateQrCodeSvg($scanUrl, moduleSize: 4, margin: 2);
        $barcodeVal = $ci->barcodeData ?: ($ci->assetTag ?: $ci->ciNumber);
        $barcodeSvg = $labelService->generateBarcodeSvg($barcodeVal, height: 36, barWidth: 2);

        if ($request->input('format') === 'svg') {
            $safeCiNumber = preg_replace('/[^a-zA-Z0-9._-]/', '_', $ci->ciNumber) ?: 'label';
            header('Content-Type: image/svg+xml; charset=utf-8');
            header('Content-Disposition: inline; filename="asset-label-' . $safeCiNumber . '.svg"');
            header('X-Content-Type-Options: nosniff');
            header('Content-Security-Policy: sandbox');
            header('Cache-Control: private, no-store, must-revalidate');
            echo $labelSvg;
            exit;
        }

        View::render('cmdb/label', [
            'pageTitle'  => Translator::trans('cmdb.page_titles.label', ['name' => $ci->name]),
            'ci'         => $ci,
            'labelSvg'   => $labelSvg,
            'scanUrl'    => $scanUrl,
            'qrSvg'      => $qrSvg,
            'barcodeSvg' => $barcodeSvg,
            'barcodeVal' => $barcodeVal,
        ]);
    }

    /**
     * Mobile Schnellerfassung (Kamera-Scan / QR-Code Link) (F-010).
     */
    public function mobileScan(Request $request, string $assetTag): void
    {
        $ci = $this->cmdbService->getCiByAssetTag($assetTag);

        if ($ci === null) {
            Session::flash('error', Translator::trans('cmdb.messages.ci_scan_not_found', ['asset_tag' => $assetTag]));
            Response::redirect('/cmdb');
            return;
        }
        if (!$this->canAccessCi($ci)) {
            Response::abort($request, 403, Translator::trans('cmdb.messages.ci_access_denied'));
            return;
        }

        [$allowedScIds, $onlyRequesterId, $viewerUserId] = $this->resolveTicketVisibilityScope();
        $recentTickets = $this->cmdbService->getRecentTicketsForCi($ci->id, 10, $allowedScIds, $onlyRequesterId, $viewerUserId);

        View::render('cmdb/mobile_scan', [
            'pageTitle'     => Translator::trans('cmdb.page_titles.mobile_scan', ['name' => $ci->name]),
            'ci'            => $ci,
            'recentTickets' => $recentTickets,
            'ciStatuses'    => CiStatus::cases(),
        ]);
    }

    /**
     * Liefert seiteneffektfrei die Vorschau der nächsten CI- und Inventarnummer je CI-Typ (F-107).
     * GET /cmdb/number-preview?type={server|workstation|...}
     */
    public function numberPreview(Request $request): void
    {
        $typeRaw = trim((string) $request->input('type', ''));
        if ($typeRaw !== '') {
            $type = $this->cmdbService->resolveCiType($typeRaw);
            if ($type === null) {
                Response::jsonError(Translator::trans('cmdb.messages.invalid_ci_type'), 400);
                return;
            }
            Response::jsonSuccess($this->cmdbService->getNumberPreviewForType($type)->toArray());
            return;
        }

        $all = $this->cmdbService->getAllNumberPreviews();
        $data = [];
        foreach ($all as $key => $preview) {
            $data[$key] = $preview->toArray();
        }
        Response::jsonSuccess($data);
    }

    /**
     * Liefert schlanke Liste aller aktiven CIs (F-015).
     * GET /api/cmdb/options?type={software|server|...}
     */
    public function options(Request $request): void
    {
        $typeRaw = trim((string) $request->input('type', ''));
        $type = $typeRaw !== '' ? $this->cmdbService->resolveCiType($typeRaw) : null;

        $cis = $this->cmdbService->getAllCis($type, CiStatus::OPERATIONAL);

        $data = array_map(fn($ci): array => [
            'id'        => $ci->id,
            'ci_number' => $ci->ciNumber,
            'name'      => $ci->name,
            'asset_tag' => $ci->assetTag,
            'type'      => $ci->type->value,
        ], $cis);

        Response::jsonSuccess($data);
    }

    /**
     * Liefert Details für Auto-Fill eines gewählten CIs (F-015).
     * GET /api/cmdb/{id}/attributes
     */
    public function attributes(Request $request, string|int $id): void
    {
        $ciId = (int) $id;
        $ci = $this->cmdbService->getCiById($ciId);

        if ($ci === null) {
            Response::jsonError(Translator::trans('cmdb.messages.ci_not_found_id', ['id' => $ciId]), 404);
            return;
        }

        // Melder ohne CMDB-Leserecht erhalten beim Service-Katalog-Auto-Fill eine sichere Projektion ohne interne IP/Roh-Metadaten (F-092)
        $hasFullCiAccess = $this->canAccessCi($ci);

        Response::jsonSuccess([
            'id'                             => $ci->id,
            'ci_number'                      => $ci->ciNumber,
            'name'                           => $ci->name,
            'type'                           => $ci->type->value,
            'owner_id'                       => $hasFullCiAccess ? $ci->ownerId : null,
            'owner_name'                     => $ci->ownerName,
            'business_owner_position_id'     => $ci->businessOwnerPositionId,
            'business_owner_position_name'   => $ci->businessOwnerPositionName,
            'technical_owner_position_id'    => $ci->technicalOwnerPositionId,
            'technical_owner_position_name'  => $ci->technicalOwnerPositionName,
            'access_manager_position_id'     => $ci->accessManagerPositionId,
            'access_manager_position_name'   => $ci->accessManagerPositionName,
            'fachverantwortlicher'           => $ci->getFachverantwortlicherLabel(),
            'technischer_verantwortlicher'   => $ci->getTechnischerVerantwortlicherLabel(),
            'berechtigungsmanager'           => $ci->getBerechtigungsmanagerLabel(),
            'location'                       => $ci->location,
            'ip_address'                     => $hasFullCiAccess ? $ci->ipAddress : null,
            'asset_tag'                      => $ci->assetTag,
            'attributes'                     => $hasFullCiAccess ? $ci->attributes : [],
        ]);
    }

    private function canAccessCi(\App\Models\ConfigurationItem $ci): bool
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $baseRole = (string) Session::get('base_role', $roleSlug);
        if ($roleSlug === 'admin' || $roleSlug === 'revisor' || $baseRole === 'revisor') {
            return true;
        }
        if (Session::hasPermission('cmdb.view') || Session::hasPermission('cmdb.manage') || Session::hasPermission('ticket.work')) {
            return true;
        }
        $userId = (int) Session::get('user_id', 0);
        return $userId > 0 && ($ci->ownerId === $userId || $ci->assignedUserId === $userId);
    }

    /**
     * Ermittelt die Ticket-Sichtbarkeit für CMDB-Detailansichten (vertrauliche Service-Center & Melder-Isolation).
     *
     * @return array{0: list<int>|null, 1: int|null, 2: int}
     */
    private function resolveTicketVisibilityScope(): array
    {
        $userId   = (int) Session::get('user_id', 0);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $hasStaffTicketRead = $roleSlug === 'admin'
            || Session::isReadOnlyRevisor()
            || Session::hasPermission('ticket.view.all')
            || Session::hasPermission('ticket.work');

        if (!$hasStaffTicketRead) {
            return [null, max(0, $userId), $userId];
        }

        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return [null, null, $userId];
        }

        try {
            $scRepo = new \App\Repositories\ServiceCenterRepository(Database::getConnection());
            $visible = [];
            foreach ($scRepo->findAllActive() as $sc) {
                if (!$sc->isConfidential) {
                    $visible[(int) $sc->id] = true;
                }
            }
            if ($userId > 0) {
                foreach ($scRepo->findCentersForUser($userId) as $sc) {
                    $visible[(int) $sc->id] = true;
                }
            }
            return [array_values(array_map('intval', array_keys($visible))), null, $userId];
        } catch (Throwable) {
            return [[], null, $userId];
        }
    }

    /**
     * Ermittelt die sichtbaren Service-Center-IDs für Change-Listen am CI (fail-closed, F-090).
     *
     * @return list<int>|null
     */
    private function resolveChangeVisibilityScope(int $userId, string $roleSlug): ?array
    {
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('service_center.view_all')) {
            return null;
        }
        try {
            $scRepo = new ServiceCenterRepository(Database::getConnection());
            $visible = [];
            foreach ($scRepo->findAllActive() as $sc) {
                if (!$sc->isConfidential) {
                    $visible[(int) $sc->id] = true;
                }
            }
            if ($userId > 0) {
                foreach ($scRepo->findCentersForUser($userId) as $sc) {
                    $visible[(int) $sc->id] = true;
                }
            }
            return array_values(array_map('intval', array_keys($visible)));
        } catch (Throwable) {
            return [];
        }
    }

    private function formatRecorrelationSuffix(?\App\DTOs\Vulnerability\RecorrelationResultDto $rec): string
    {
        if ($rec === null) {
            return '';
        }
        if ($rec->matchesCreated <= 0 && $rec->advisoriesReopened <= 0 && $rec->staleMatchesRemoved <= 0) {
            return '';
        }
        return ' ' . Translator::trans('vulnerabilities.messages.recorrelate_completed', [
            'scanned'   => $rec->advisoriesScanned,
            'matches'   => $rec->matchesCreated,
            'stale'     => $rec->staleMatchesRemoved,
            'reopened'  => $rec->advisoriesReopened,
            'affected'  => $rec->affectedNewMatches,
            'conflicts' => $rec->exclusionConflictsFlagged,
        ]);
    }
}
