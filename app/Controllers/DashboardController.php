<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\RequestCache;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AuditLogFilterDto;
use App\Enums\IrmEntitlementStatus;
use App\Enums\SystemModule;
use App\Repositories\CiDriftRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ContractRepository;
use App\Repositories\IrmRepository;
use App\Repositories\MajorIncidentRepository;
use App\Repositories\ModuleRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\SoftwareLicenseRepository;
use App\Services\ApprovalHubService;
use App\Services\AuditLoggerService;
use App\Services\AuthService;
use App\Services\ModuleManagementService;
use App\Services\StatusPageService;
use App\Services\TicketFollowUpService;
use App\Services\TicketService;
use Throwable;

final readonly class DashboardController
{
    public function __construct(
        private AuthService $authService,
        private AuditLoggerService $auditLoggerService,
        private TicketService $ticketService,
        private ?StatusPageService $statusPageService = null,
        private ?IrmRepository $irmRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ApprovalHubService $approvalHubService = null,
        private ?TicketFollowUpService $ticketFollowUpService = null,
    ) {}

    /**
     * Ordnet der aktuellen Benutzersitzung ein klares ITIL-Dashboard-Profil zu (F-092).
     * Hinweis zur Sicherheit (Architekturregel): Nur der Systemadministrator (`role_slug === 'admin'`)
     * erhält das Admin-Profil; benutzerdefinierte Rollen mit `base_role = admin` fallen fail-safe auf `teamlead` zurück.
     */
    public static function resolveRoleProfile(string $roleSlug, string $baseRole, bool $isReadOnlyRevisor): string
    {
        if ($isReadOnlyRevisor || $roleSlug === 'revisor' || $baseRole === 'revisor') {
            return 'revisor';
        }
        if ($roleSlug === 'admin') {
            return 'admin';
        }

        $effectiveBase = $baseRole !== '' ? $baseRole : $roleSlug;
        return match ($effectiveBase) {
            'admin', 'teamlead' => 'teamlead',
            'agent'             => 'agent',
            'approver'          => 'approver',
            'asset_manager'     => 'asset_manager',
            default             => 'requester',
        };
    }

    public function index(Request $request): void
    {
        $userId            = (int) Session::get('user_id', 0);
        $canViewAll        = Session::hasPermission('ticket.view.all');
        $roleSlug          = (string) Session::get('role_slug', 'requester');
        $baseRole          = (string) Session::get('base_role', $roleSlug);
        $isReadOnlyRevisor = Session::isReadOnlyRevisor();
        $dashboardProfile  = self::resolveRoleProfile($roleSlug, $baseRole, $isReadOnlyRevisor);

        $recentAuditLogs = Session::hasPermission('audit.view')
            ? $this->auditLoggerService->getLogs(new AuditLogFilterDto(limit: 8))
            : [];

        $rawPerms = Session::get('permissions', []);
        $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
        $activeBanners = $this->statusPageService !== null
            ? $this->statusPageService->getActivePortalBanners(
                false,
                $this->statusPageService->resolveAllowedServiceCenterIdsForUser(
                    $userId,
                    $roleSlug,
                    $perms,
                    $isReadOnlyRevisor
                )
            )
            : [];

        $irmStats = [
            'active_entitlements' => 0,
            'assigned_positions'  => 0,
        ];

        $moduleService = $this->moduleService ?? new ModuleManagementService();
        if ($moduleService->isEnabled(SystemModule::IRM)) {
            try {
                $irmRepo = $this->irmRepository ?? new IrmRepository();
                $entitlements = $irmRepo->findUserEntitlements($userId, IrmEntitlementStatus::ACTIVE);
                $positions = $irmRepo->findUserPositions($userId, onlyActive: true);
                $irmStats['active_entitlements'] = count($entitlements);
                $irmStats['assigned_positions']  = count($positions);
            } catch (Throwable) {
                $irmStats = [
                    'active_entitlements' => 0,
                    'assigned_positions'  => 0,
                ];
            }
        }

        $involvementCounts = [
            'collaborations'      => 0,
            'open_collaborations' => 0,
            'pending_approvals'   => 0,
        ];
        $dueFollowUpsCount = 0;
        if ($moduleService->isEnabled(SystemModule::TICKETING) && $userId > 0) {
            try {
                $involvementCounts = $this->ticketService->getInvolvementCountsForUser($userId, $roleSlug);
            } catch (Throwable) {
            }
            if (!$isReadOnlyRevisor && ($roleSlug === 'admin' || Session::hasPermission('ticket.work') || $canViewAll)) {
                try {
                    $pdo = Database::getConnection();
                    $dueFollowUpsCount = (int) RequestCache::remember(
                        $pdo,
                        'nav.due_follow_ups_count.' . $userId,
                        function () use ($pdo, $userId): int {
                            $fuSvc = $this->ticketFollowUpService ?? new TicketFollowUpService(pdo: $pdo);
                            $allowedScIds = $this->ticketService->getAllowedServiceCenterIdsForUser($userId, true);
                            return $fuSvc->countDueForStaffUser($userId, $allowedScIds, includeAllInCenter: false);
                        }
                    );
                } catch (Throwable) {
                    $dueFollowUpsCount = 0;
                }
            }
        }

        // Modulübergreifende Genehmigungs-Kennzahlen für Genehmiger, Teamleads, Admins & aktive Approver
        $approvalCounts = [
            'tickets'         => 0,
            'changes'         => 0,
            'procurement'     => 0,
            'vulnerabilities' => 0,
            'irm'             => 0,
            'total'           => 0,
        ];
        $hasApprovalCapability = !$isReadOnlyRevisor && (
            $roleSlug === 'admin'
            || in_array($dashboardProfile, ['approver', 'teamlead'], true)
            || Session::hasPermission('approval.decide')
            || Session::hasPermission('change.approve')
            || Session::hasPermission('irm.certification.review')
            || Session::hasPermission('procurement.gate.decide')
            || Session::hasPermission('vulnerability.exception.approve')
        );
        if ($hasApprovalCapability && $userId > 0) {
            try {
                $hubService = $this->approvalHubService ?? new ApprovalHubService(
                    moduleService: $moduleService,
                    irmRepository: $this->irmRepository,
                );
                $approvalCounts = $hubService->getPendingApprovalsForUser($userId, $roleSlug, false, 50)->counts();
            } catch (Throwable) {
            }
        }

        // Operative Major-Incident-Kennzahl
        $activeMajorIncidentsCount = 0;
        if (
            $moduleService->isEnabled(SystemModule::MAJOR_INCIDENTS)
            && ($roleSlug === 'admin' || Session::hasPermission('major_incident.view'))
        ) {
            try {
                $pdo = Database::getConnection();
                $miRepo = new MajorIncidentRepository($pdo);
                $activeMis = $miRepo->findActiveIncidents();
                $hasGlobalMimSc = $roleSlug === 'admin'
                    || Session::isReadOnlyRevisor()
                    || Session::hasPermission('service_center.view_all');
                if ($hasGlobalMimSc) {
                    $activeMajorIncidentsCount = count($activeMis);
                } else {
                    $scRepo = new \App\Repositories\ServiceCenterRepository($pdo);
                    $tRepo = new \App\Repositories\TicketRepository($pdo);
                    $visibleCount = 0;
                    foreach ($activeMis as $mi) {
                        $t = $tRepo->findById($mi->ticketId);
                        if ($t === null) {
                            continue;
                        }
                        $sc = $t->serviceCenterId > 0 ? $scRepo->findById($t->serviceCenterId) : null;
                        if ($sc === null || !$sc->isConfidential || $scRepo->isUserAssignedToCenter($sc->id, $userId) || $miRepo->findResponder($mi->id, $userId) !== null) {
                            $visibleCount++;
                        }
                    }
                    $activeMajorIncidentsCount = $visibleCount;
                }
            } catch (Throwable) {
                $activeMajorIncidentsCount = 0;
            }
        }

        // CMDB-, SACM- & SAM-Kennzahlen (Asset-Manager, Admin, Revisor)
        $assetStats = null;
        if (in_array($dashboardProfile, ['asset_manager', 'admin', 'revisor'], true)) {
            $hasCmdb = $moduleService->isEnabled(SystemModule::CMDB)
                && ($roleSlug === 'admin' || Session::hasPermission('cmdb.view') || Session::hasPermission('cmdb.manage'));
            $hasContracts = $moduleService->isEnabled(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT)
                && ($roleSlug === 'admin' || Session::hasPermission('contract.view'));
            $hasLicenses = $moduleService->isEnabled(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT)
                && ($roleSlug === 'admin' || Session::hasPermission('license.view'));

            if ($hasCmdb || $hasContracts || $hasLicenses) {
                $assetStats = [
                    'has_cmdb'           => $hasCmdb,
                    'has_drifts'         => $hasCmdb && ($roleSlug === 'admin' || Session::hasPermission('cmdb.drift_view') || Session::hasPermission('cmdb.drift_manage')),
                    'has_contracts'      => $hasContracts,
                    'has_licenses'       => $hasLicenses,
                    'total_cis'          => 0,
                    'open_drifts'        => 0,
                    'expiring_contracts' => 0,
                    'license_alerts'     => 0,
                ];
                try {
                    $pdo = Database::getConnection();
                    if ($hasCmdb) {
                        $assetStats['total_cis'] = (new CmdbRepository($pdo))->countAll();
                        if ($assetStats['has_drifts']) {
                            $assetStats['open_drifts'] = (new CiDriftRepository($pdo))->countOpen();
                        }
                    }
                    if ($hasContracts) {
                        $assetStats['expiring_contracts'] = (new ContractRepository($pdo))->countExpiringActiveContracts();
                    }
                    if ($hasLicenses) {
                        $assetStats['license_alerts'] = (new SoftwareLicenseRepository($pdo))->countAlertLicenses();
                    }
                } catch (Throwable) {
                    // Fail-safe auf 0 bei Teil-Migrationen
                }
            }
        }

        // Admin-4-Augen-Prinzip-Banner (nur für Systemadministratoren / berechtigte Prüfer, niemals für Revisoren)
        $adminDualControlStats = null;
        if (!$isReadOnlyRevisor && ($roleSlug === 'admin' || Session::hasPermission('role.manage') || Session::hasPermission('system.settings'))) {
            $pendingPermGrants = 0;
            $pendingModuleReqs = 0;
            try {
                $pdo = Database::getConnection();
                if ($roleSlug === 'admin' || Session::hasPermission('role.manage')) {
                    $pendingPermGrants = (int) RequestCache::remember(
                        $pdo,
                        'nav.pending_dual_control_count',
                        static fn (): int => (new PermissionGrantRequestRepository($pdo))->countPending()
                    );
                }
                if ($roleSlug === 'admin' || Session::hasPermission('system.settings')) {
                    $pendingModuleReqs = (new ModuleRepository($pdo))->countPendingRequests();
                }
            } catch (Throwable) {
            }
            $adminDualControlStats = [
                'pending_permission_grants' => $pendingPermGrants,
                'pending_module_requests'   => $pendingModuleReqs,
                'total'                     => $pendingPermGrants + $pendingModuleReqs,
            ];
        }

        // Schwachstellen-Kennzahlen (mit sauberer Trennung zwischen Cockpit- und Triage-Sicht)
        $vulnStats = null;
        $canViewVulnTriage = $roleSlug === 'admin'
            || $isReadOnlyRevisor
            || Session::hasPermission('vulnerability.view')
            || Session::hasPermission('vulnerability.triage')
            || Session::hasPermission('vulnerability.view_all');
        if (
            $moduleService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT)
            && $userId > 0
            && (
                $canViewVulnTriage
                || Session::hasPermission('vulnerability.view_own_assets')
            )
        ) {
            try {
                $pdo = Database::getConnection();
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $accessSvc = new \App\Services\VulnerabilityAccessService(
                    new \App\Repositories\ServiceCenterRepository($pdo),
                    new CmdbRepository($pdo)
                );
                $allowedSc = $accessSvc->resolveAllowedServiceCenterIds($userId, $roleSlug, $perms);
                $ownedCis = $accessSvc->resolveOwnedCiIdsForScope($userId, $roleSlug, $perms);
                $reportingSvc = new \App\Services\VulnerabilityReportingService(
                    new \App\Repositories\VulnerabilityFindingRepository($pdo),
                    new \App\Repositories\VulnerabilityAdvisoryRepository($pdo),
                    new \App\Repositories\VulnerabilityExceptionRepository($pdo),
                    new \App\Repositories\VulnerabilityScannerRepository($pdo),
                );
                $kpis = $reportingSvc->getDashboardKpis($allowedSc, $ownedCis);
                $vulnStats = [
                    'open_total'     => $kpis->openTotal,
                    'critical_open'  => $kpis->criticalOpen,
                    'high_open'      => $kpis->highOpen,
                    'kev_open'       => $kpis->kevOpen,
                    'sla_breached'   => $kpis->slaBreached,
                    'pending_triage' => $kpis->pendingTriageAdvisories,
                    'can_triage'     => $canViewVulnTriage,
                ];
            } catch (Throwable) {
                $vulnStats = null;
            }
        }

        View::render('dashboard/index', [
            'pageTitle'                 => Translator::trans('portal.page_titles.dashboard'),
            'dashboardProfile'          => $dashboardProfile,
            'activeUserCount'           => $this->authService->countActiveUsers(),
            'auditLogCount'             => $this->auditLoggerService->countAll(),
            'ticketStats'               => $this->ticketService->getSummaryStatsForUser($userId, $canViewAll, null, $roleSlug),
            'involvementCounts'         => $involvementCounts,
            'dueFollowUpsCount'         => $dueFollowUpsCount,
            'approvalCounts'            => $approvalCounts,
            'activeMajorIncidentsCount' => $activeMajorIncidentsCount,
            'assetStats'                => $assetStats,
            'adminDualControlStats'     => $adminDualControlStats,
            'recentAuditLogs'           => $recentAuditLogs,
            'activeBanners'             => $activeBanners,
            'irmStats'                  => $irmStats,
            'vulnStats'                 => $vulnStats,
        ]);
    }
}
