<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AuditLogFilterDto;
use App\Enums\IrmEntitlementStatus;
use App\Enums\SystemModule;
use App\Repositories\IrmRepository;
use App\Services\AuditLoggerService;
use App\Services\AuthService;
use App\Services\ModuleManagementService;
use App\Services\StatusPageService;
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
    ) {}

    public function index(Request $request): void
    {
        $userId     = (int) Session::get('user_id', 0);
        $canViewAll = Session::hasPermission('ticket.view.all');
        $roleSlug   = (string) Session::get('role_slug', 'requester');

        $recentAuditLogs = Session::hasPermission('audit.view')
            ? $this->auditLoggerService->getLogs(new AuditLogFilterDto(limit: 8))
            : [];

        $activeBanners = $this->statusPageService !== null
            ? $this->statusPageService->getActivePortalBanners()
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
                // Defensive Fallback falls IRM-Tabellen noch nicht initialisiert sind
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
        if ($moduleService->isEnabled(SystemModule::TICKETING) && $userId > 0) {
            try {
                $involvementCounts = $this->ticketService->getInvolvementCountsForUser($userId, $roleSlug);
            } catch (Throwable) {
            }
        }

        $vulnStats = null;
        if (
            $moduleService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT)
            && $userId > 0
            && (
                $roleSlug === 'admin'
                || $roleSlug === 'revisor'
                || Session::hasPermission('vulnerability.view')
                || Session::hasPermission('vulnerability.view_own_assets')
                || Session::hasPermission('vulnerability.view_all')
            )
        ) {
            try {
                $pdo = Database::getConnection();
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $accessSvc = new \App\Services\VulnerabilityAccessService(
                    new \App\Repositories\ServiceCenterRepository($pdo),
                    new \App\Repositories\CmdbRepository($pdo)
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
                ];
            } catch (Throwable) {
                $vulnStats = null;
            }
        }

        View::render('dashboard/index', [
            'pageTitle'         => Translator::trans('portal.page_titles.dashboard'),
            'activeUserCount'   => $this->authService->countActiveUsers(),
            'auditLogCount'     => $this->auditLoggerService->countAll(),
            'ticketStats'       => $this->ticketService->getSummaryStatsForUser($userId, $canViewAll, null, $roleSlug),
            'involvementCounts' => $involvementCounts,
            'recentAuditLogs'   => $recentAuditLogs,
            'activeBanners'     => $activeBanners,
            'irmStats'          => $irmStats,
            'vulnStats'         => $vulnStats,
        ]);
    }
}
