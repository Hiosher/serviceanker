<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\RequestCache;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\Navigation\NavigationGroupDto;
use App\DTOs\Navigation\NavigationItemDto;
use App\Enums\SystemModule;
use App\Repositories\ContractPolicyRepository;
use App\Repositories\MajorIncidentRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use Closure;
use Throwable;

/**
 * Zentrale Navigationsdefinition (Single Source of Truth) für Sidebar und
 * Startseiten-Widget „Navigation & Schnellzugriff“ (F-054).
 *
 * Bündelt sämtliche Modul- (SystemModule) und RBAC-Bedingungen der Hauptnavigation.
 * Die Sidebar (views/partials/sidebar.php) und das Dashboard-Widget
 * (views/dashboard/partials/navigation_tiles.php) rendern ausschließlich die hier
 * erzeugten DTOs.
 */
final class NavigationService
{
    /** Navigationsziele, die im Startseiten-Widget nicht erneut angezeigt werden. */
    public const DASHBOARD_EXCLUDED_HREFS = ['/'];

    private ModuleManagementService $moduleService;
    /** @var Closure(string): bool */
    private Closure $permissionChecker;
    /** @var Closure(int): bool */
    private Closure $mimResponderChecker;
    /** @var Closure(): int */
    private Closure $pendingDualControlCounter;
    /** @var Closure(): int */
    private Closure $openContractViolationsCounter;
    /** @var Closure(int, string): int */
    private Closure $dueFollowUpsCounter;

    /** @var array<string, bool> */
    private array $moduleCache = [];

    /**
     * @param (Closure(string): bool)|null $permissionChecker              Prüft eine Berechtigung des aktuellen Benutzers.
     * @param (Closure(int): bool)|null    $mimResponderChecker            Prüft, ob der Benutzer Responder eines offenen Major Incidents ist.
     * @param (Closure(): int)|null        $pendingDualControlCounter      Liefert die Anzahl offener 4-Augen-Freigaben (F-094).
     * @param (Closure(): int)|null        $openContractViolationsCounter  Liefert die Anzahl offener Contract-Policy-Verstöße (F-110).
     * @param (Closure(int, string): int)|null $dueFollowUpsCounter        Liefert die Anzahl eigener & unzugewiesener fälliger Ticket-Wiedervorlagen (F-122).
     */
    public function __construct(
        ?ModuleManagementService $moduleService = null,
        ?Closure $permissionChecker = null,
        ?Closure $mimResponderChecker = null,
        ?Closure $pendingDualControlCounter = null,
        ?Closure $openContractViolationsCounter = null,
        ?Closure $dueFollowUpsCounter = null,
    ) {
        $this->moduleService       = $moduleService ?? new ModuleManagementService();
        $this->permissionChecker   = $permissionChecker ?? static fn (string $permission): bool => Session::hasPermission($permission);
        $this->mimResponderChecker = $mimResponderChecker ?? static function (int $userId): bool {
            try {
                $pdo = Database::getConnection();
                return (bool) RequestCache::remember(
                    $pdo,
                    'nav.is_mim_responder.' . $userId,
                    static fn (): bool => (new MajorIncidentRepository($pdo))->isUserResponderInAnyMajorIncident($userId)
                );
            } catch (Throwable) {
                return false;
            }
        };
        $this->pendingDualControlCounter = $pendingDualControlCounter ?? static function (): int {
            try {
                $pdo = Database::getConnection();
                return (int) RequestCache::remember(
                    $pdo,
                    'nav.pending_dual_control_count',
                    static fn (): int => (new PermissionGrantRequestRepository($pdo))->countPending()
                );
            } catch (Throwable) {
                return 0;
            }
        };
        $this->openContractViolationsCounter = $openContractViolationsCounter ?? static function (): int {
            try {
                $pdo = Database::getConnection();
                return (int) RequestCache::remember(
                    $pdo,
                    'nav.open_contract_violations_count',
                    static fn (): int => (new ContractPolicyRepository($pdo))->countOpenViolations()
                );
            } catch (Throwable) {
                return 0;
            }
        };
        $this->dueFollowUpsCounter = $dueFollowUpsCounter ?? static function (int $userId, string $roleSlug): int {
            try {
                if ($userId <= 0) {
                    return 0;
                }
                $pdo = Database::getConnection();
                return (int) RequestCache::remember(
                    $pdo,
                    'nav.due_follow_ups_count.' . $userId,
                    static function () use ($pdo, $userId): int {
                        $userRepo = new UserRepository($pdo);
                        $liveAuth = RequestCache::get($pdo, 'auth.live_user.' . $userId);
                        if (is_array($liveAuth) && isset($liveAuth['user']) && $liveAuth['user'] instanceof \App\Models\User) {
                            $user = $liveAuth['user'];
                            $perms = is_array($liveAuth['permissions'] ?? null) ? $liveAuth['permissions'] : null;
                        } else {
                            $user = $userRepo->findById($userId);
                            $perms = null;
                        }
                        if ($user === null || !$user->isActive || !$user->role->isStaff() || $user->role->isReadOnly()) {
                            return 0;
                        }
                        $centerRepo = new ServiceCenterRepository($pdo);
                        $allowedCenterIds = null;
                        if (!$user->isSystemAdmin()) {
                            $perms ??= $userRepo->findPermissionSlugsByRoleId($user->roleId);
                            if (!in_array('service_center.view_all', $perms, true)) {
                                $allowedCenterIds = RequestCache::remember(
                                    $pdo,
                                    'user.allowed_service_center_ids.' . $userId,
                                    static fn (): array => array_map(
                                        static fn ($c): int => $c->id,
                                        $centerRepo->findCentersForUser($userId)
                                    )
                                );
                            }
                        }
                        $fuService = new TicketFollowUpService(pdo: $pdo, userRepository: $userRepo, serviceCenterRepository: $centerRepo);
                        return $fuService->countDueForStaffUser($userId, $allowedCenterIds, includeAllInCenter: false);
                    }
                );
            } catch (Throwable) {
                return 0;
            }
        };
    }

    /**
     * Baut die Navigation für den aktuellen HTTP-Request (View-Adapter für Session & Request-URI).
     *
     * @return list<NavigationGroupDto>
     */
    public function buildForCurrentRequest(string $requestUri = '/', string $tab = ''): array
    {
        $path = parse_url($requestUri, PHP_URL_PATH);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        $isRevisor = Session::isReadOnlyRevisor();

        $pendingDualControlCount = 0;
        if (!$isRevisor && ($roleSlug === 'admin' || ($this->permissionChecker)('role.manage') || ($this->permissionChecker)('system.settings'))) {
            $pendingDualControlCount = max(0, ($this->pendingDualControlCounter)());
        }

        $openContractViolationsCount = 0;
        if ($this->module(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT) && ($this->permissionChecker)('contract.view')) {
            $openContractViolationsCount = max(0, ($this->openContractViolationsCounter)());
        }

        $userId = (int) Session::get('user_id', 0);
        $dueFollowUpsCount = 0;
        if (
            !$isRevisor
            && $userId > 0
            && $this->module(SystemModule::TICKETING)
            && ($roleSlug === 'admin' || ($this->permissionChecker)('ticket.work') || ($this->permissionChecker)('ticket.view.all'))
        ) {
            $dueFollowUpsCount = max(0, ($this->dueFollowUpsCounter)($userId, $roleSlug));
        }

        return $this->buildForContext(new NavigationContextDto(
            currentPath:                 is_string($path) && $path !== '' ? $path : '/',
            currentTab:                  is_string($tab) ? $tab : '',
            roleSlug:                    $roleSlug,
            userId:                      $userId,
            isReadOnlyRevisor:           $isRevisor,
            pendingDualControlCount:     $pendingDualControlCount,
            openContractViolationsCount: $openContractViolationsCount,
            dueFollowUpsCount:           $dueFollowUpsCount,
        ));
    }

    /**
     * Liefert die Gruppen für das Startseiten-Widget: alle Sidebar-Gruppen ohne den Punkt „Startseite“,
     * leere Gruppen werden entfernt.
     *
     * @param list<NavigationGroupDto> $groups
     * @return list<NavigationGroupDto>
     */
    public function filterForDashboard(array $groups): array
    {
        $result = [];
        foreach ($groups as $group) {
            $filtered = $group->withoutHrefs(self::DASHBOARD_EXCLUDED_HREFS);
            if ($filtered->items !== []) {
                $result[] = $filtered;
            }
        }
        return $result;
    }

    /**
     * @return list<NavigationGroupDto>
     */
    public function buildForContext(NavigationContextDto $ctx): array
    {
        $this->moduleCache = [];
        $path      = $ctx->currentPath;
        $tab       = $ctx->currentTab;
        $isAdmin   = $ctx->roleSlug === 'admin';
        $isRevisor = $ctx->isReadOnlyRevisor || $ctx->roleSlug === 'revisor';

        $ticketing   = $this->module(SystemModule::TICKETING);
        $change      = $this->module(SystemModule::CHANGE_MANAGEMENT);
        $cmdb        = $this->module(SystemModule::CMDB);
        $irm         = $this->module(SystemModule::IRM);
        $kb          = $this->module(SystemModule::KNOWLEDGE_BASE);
        $reporting   = $this->module(SystemModule::REPORTING_CSAT);
        $status      = $this->module(SystemModule::STATUS_PAGE);
        $problem     = $this->module(SystemModule::PROBLEM_MANAGEMENT);
        $mim         = $this->module(SystemModule::MAJOR_INCIDENTS);
        $canned      = $this->module(SystemModule::CANNED_RESPONSES_MACROS);
        $contracts   = $this->module(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT);
        $procurement = $this->module(SystemModule::APP_PROCUREMENT);
        $scim        = $this->module(SystemModule::SCIM);
        $orders      = $this->module(SystemModule::SELF_SERVICE_ORDERS);
        $vuln        = $this->module(SystemModule::VULNERABILITY_MANAGEMENT);

        $groups = [];

        // Übersicht (inkl. dauerhaftem Approval-Hub für Genehmiger auch bei aktivem Ticketing, F-092)
        $canUseApprovalHub = !$isRevisor && ($isAdmin || $this->can(
            'approval.decide',
            'change.approve',
            'irm.certification.review',
            'procurement.gate.decide',
            'vulnerability.exception.approve'
        ));
        $items = [new NavigationItemDto(Translator::trans('navigation.items.home'), '/', $path === '/')];
        if ($orders && $ticketing && $canUseApprovalHub) {
            $items[] = new NavigationItemDto(
                Translator::trans('navigation.items.my_approvals'),
                '/orders?tab=approvals',
                $path === '/orders' && $tab === 'approvals'
            );
        }
        if ($status) {
            $items[] = new NavigationItemDto(Translator::trans('navigation.items.system_status'), '/status', $path === '/status');
        }
        $groups[] = new NavigationGroupDto('overview', Translator::trans('navigation.groups.overview'), 'grid', $items);

        if ($ticketing) {
            $followUpBadge = (!$isRevisor && $ctx->dueFollowUpsCount > 0) ? $ctx->dueFollowUpsCount : null;
            $followUpTitle = $followUpBadge !== null
                ? Translator::trans('navigation.due_follow_ups_title', ['count' => $followUpBadge])
                : null;
            $items = [new NavigationItemDto(Translator::trans('navigation.items.all_tickets'), '/tickets', $path === '/tickets', $followUpBadge, $followUpTitle)];
            if ($this->can('ticket.create')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.report_incident'), '/tickets/create-incident', $path === '/tickets/create-incident');
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.service_catalog'), '/tickets/create-request', $path === '/tickets/create-request');
            }
            $groups[] = new NavigationGroupDto('ticketing', Translator::trans('navigation.groups.ticketing'), 'ticket', $items);
        } elseif ($orders) {
            // Schlanke Auftragsansicht – nur bei aktivem Modul „Self-Service-Aufträge“ (F-054)
            $items = [new NavigationItemDto(Translator::trans('navigation.items.my_orders'), '/orders', $path === '/orders' && $tab !== 'approvals' && $tab !== 'queue')];
            if ($irm && ($isAdmin || $this->can('irm.catalog.request'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.request_rights'), '/irm/request', $path === '/irm/request');
            }
            if ($canUseApprovalHub) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.approvals'), '/orders?tab=approvals', $path === '/orders' && $tab === 'approvals');
            }
            if (!$isRevisor && ($isAdmin || $this->can('irm.fulfillment.process'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.provisioning'), '/orders?tab=queue', $path === '/orders' && $tab === 'queue');
            }
            $groups[] = new NavigationGroupDto('orders', Translator::trans('navigation.groups.orders'), 'ticket', $items, str_starts_with($path, '/orders'));
        }

        // Eigenständige Navigation für Change Management (F-071 – unabhängig von Ticketing)
        if ($change && ($isAdmin || $this->can('change.view', 'change.create'))) {
            $items = [
                new NavigationItemDto(Translator::trans('navigation.items.change_overview'), '/changes', $path === '/changes'),
                new NavigationItemDto(Translator::trans('navigation.items.change_calendar'), '/changes/calendar', $path === '/changes/calendar'),
            ];
            if ($this->can('change.create') && !$isRevisor) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.plan_change'), '/changes/create', $path === '/changes/create');
            }
            $groups[] = new NavigationGroupDto('changes', Translator::trans('navigation.groups.changes'), 'calendar', $items, str_starts_with($path, '/changes'));
        }

        if ($problem && ($isAdmin || $this->can('problem.view'))) {
            $items = [new NavigationItemDto(Translator::trans('navigation.items.problem_overview'), '/problems', $path === '/problems')];
            if ($this->can('problem.create') && !$isRevisor) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.create_problem'), '/problems/create', $path === '/problems/create');
            }
            $groups[] = new NavigationGroupDto('problems', Translator::trans('navigation.groups.problems'), 'alert-octagon', $items, str_starts_with($path, '/problems'));
        }

        if ($mim && ($isAdmin || $this->can('major_incident.view') || ($ctx->userId > 0 && ($this->mimResponderChecker)($ctx->userId)))) {
            $groups[] = new NavigationGroupDto('major-incidents', Translator::trans('navigation.groups.major_incidents'), 'zap', [
                new NavigationItemDto(Translator::trans('navigation.items.crisis_cockpit'), '/major-incidents', $path === '/major-incidents'),
            ], str_starts_with($path, '/major-incidents'));
        }

        if ($vuln && ($isAdmin || $this->can('vulnerability.view', 'vulnerability.view_own_assets', 'vulnerability.view_all', 'vulnerability.triage', 'vulnerability.manage', 'vulnerability.report'))) {
            $items = [];
            if ($isAdmin || $this->can('vulnerability.view', 'vulnerability.view_own_assets', 'vulnerability.view_all')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.vuln_cockpit'), '/vulnerabilities', $path === '/vulnerabilities' || str_starts_with($path, '/vulnerabilities/findings'));
            }
            if ($isAdmin || $this->can('vulnerability.view', 'vulnerability.triage', 'vulnerability.view_all')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.vuln_triage'), '/vulnerabilities/triage', str_starts_with($path, '/vulnerabilities/triage') || str_starts_with($path, '/vulnerabilities/advisories'));
            }
            if ($isAdmin || $this->can('vulnerability.manage', 'vulnerability.settings.manage', 'audit.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.vuln_imports'), '/vulnerabilities/imports', str_starts_with($path, '/vulnerabilities/imports'));
            }
            if ($isAdmin || $this->can('vulnerability.triage', 'vulnerability.manage', 'audit.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.vuln_shadow_it'), '/vulnerabilities/shadow-it', str_starts_with($path, '/vulnerabilities/shadow-it'));
            }
            if ($isAdmin || $this->can('vulnerability.manage', 'vulnerability.view', 'vulnerability.view_all')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.vuln_campaigns'), '/vulnerabilities/campaigns', str_starts_with($path, '/vulnerabilities/campaigns'));
            }
            if ($isAdmin || $this->can('vulnerability.exception.request', 'vulnerability.exception.approve', 'vulnerability.view', 'vulnerability.view_all')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.vuln_exceptions'), '/vulnerabilities/exceptions', str_starts_with($path, '/vulnerabilities/exceptions'));
            }
            if ($isAdmin || $this->can('vulnerability.report', 'vulnerability.view', 'vulnerability.view_all')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.vuln_reports'), '/vulnerabilities/reports', str_starts_with($path, '/vulnerabilities/reports'));
            }
            if ($items !== []) {
                $groups[] = new NavigationGroupDto('vulnerabilities', Translator::trans('navigation.groups.vulnerabilities'), 'shield-check', $items, str_starts_with($path, '/vulnerabilities'));
            }
        }

        if ($kb) {
            $groups[] = new NavigationGroupDto('knowledge', Translator::trans('navigation.groups.knowledge'), 'book-open', [
                new NavigationItemDto(Translator::trans('navigation.items.knowledge_base'), '/kb', str_starts_with($path, '/kb')),
            ], str_starts_with($path, '/kb'));
        }

        if ($cmdb) {
            $items = [];
            if ($isAdmin || $this->can('cmdb.view', 'cmdb.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.inventory'), '/cmdb', $path === '/cmdb');
            }
            if ($isAdmin || $this->can('cmdb.view', 'cmdb.baseline_manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.baselines'), '/cmdb/baselines', str_starts_with($path, '/cmdb/baselines'));
            }
            if ($isAdmin || $this->can('cmdb.drift_view', 'cmdb.drift_manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.drift_cockpit'), '/cmdb/drifts', str_starts_with($path, '/cmdb/drifts'));
            }
            if ($isAdmin || $this->can('cmdb.view', 'cmdb.policy_manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.health_policies'), '/cmdb/health', str_starts_with($path, '/cmdb/health'));
            }
            if ($isAdmin || $this->can('cmdb.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.cmdb_templates'), '/admin/cmdb/templates', str_starts_with($path, '/admin/cmdb/templates'));
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.cmdb_api_keys'), '/admin/cmdb/api-keys', str_starts_with($path, '/admin/cmdb/api-keys'));
            }
            if ($isAdmin || $this->can('cmdb.external.manage', 'cmdb.external.sync')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.external_cmdb'), '/admin/cmdb/external',
                    $path === '/admin/cmdb/external'
                    || str_starts_with($path, '/admin/cmdb/external/create')
                    || (str_starts_with($path, '/admin/cmdb/external/') && !str_starts_with($path, '/admin/cmdb/external/conflicts'))
                );
            }
            if ($isAdmin || $this->can('cmdb.external.resolve_conflicts')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.cmdb_conflicts'), '/admin/cmdb/external/conflicts', str_starts_with($path, '/admin/cmdb/external/conflicts'));
            }
            if ($items !== []) {
                $groups[] = new NavigationGroupDto('cmdb', Translator::trans('navigation.groups.cmdb'), 'server', $items, str_starts_with($path, '/cmdb') || str_starts_with($path, '/admin/cmdb'));
            }
        }

        // F-126: Eigenständige, modulunabhängige Standortverwaltung (auch für Facility Management ohne CMDB/Admin-Rechte)
        if ($isAdmin || $this->can('location.view', 'location.manage')) {
            $groups[] = new NavigationGroupDto('locations', Translator::trans('navigation.groups.locations'), 'building', [
                new NavigationItemDto(Translator::trans('navigation.items.locations'), '/locations', str_starts_with($path, '/locations')),
            ], str_starts_with($path, '/locations'));
        }

        if ($contracts && $this->can('contract.view', 'license.view')) {
            $items = [];
            if ($this->can('contract.view')) {
                $isContractHealth = str_starts_with($path, '/contracts/health');
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.contracts'), '/contracts', str_starts_with($path, '/contracts') && !$isContractHealth);
                $healthBadge = $ctx->openContractViolationsCount > 0 ? $ctx->openContractViolationsCount : null;
                $healthTitle = $healthBadge !== null
                    ? Translator::trans('navigation.contract_violations_title', ['count' => $healthBadge])
                    : null;
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.contract_health'), '/contracts/health', $isContractHealth, $healthBadge, $healthTitle);
            }
            if ($this->can('license.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.licenses_sam'), '/licenses', str_starts_with($path, '/licenses'));
            }
            $groups[] = new NavigationGroupDto('contracts-licenses', Translator::trans('navigation.groups.contracts_licenses'), 'file-text', $items, str_starts_with($path, '/contracts') || str_starts_with($path, '/licenses'));
        }

        if ($procurement) {
            $items = [new NavigationItemDto(Translator::trans('navigation.items.procurement_dossiers'), '/app-procurement', $path === '/app-procurement')];
            if (!$isRevisor && ($isAdmin || $this->can('procurement.create'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.request_application'), '/app-procurement/create', $path === '/app-procurement/create');
            }
            if ($isAdmin || $this->can('procurement.reporting', 'procurement.manage', 'system.settings')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.procurement_reporting'), '/app-procurement/reporting', str_starts_with($path, '/app-procurement/reporting') || str_starts_with($path, '/procurement/reporting'));
            }
            $groups[] = new NavigationGroupDto('app-procurement', Translator::trans('navigation.groups.app_procurement'), 'layers', $items, str_starts_with($path, '/app-procurement') || str_starts_with($path, '/procurement/reporting'));
        }

        if ($irm && $this->can(
            'irm.positions.manage', 'irm.entitlements.manage', 'irm.ci.manage_entitlements', 'irm.certification.review',
            'irm.team.view_rights', 'irm.fulfillment.process', 'irm.catalog.request', 'irm.target_systems.import',
            'irm.audit.view', 'irm.reports.export'
        )) {
            $items = [new NavigationItemDto(Translator::trans('navigation.items.my_permissions'), '/irm/my-access', $path === '/irm/my-access')];
            if ($this->can('irm.catalog.request')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.request_rights'), '/irm/request', $path === '/irm/request');
            }
            if ($this->can('irm.team.view_rights', 'irm.requests.approve_supervisor')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.team_permissions'), '/irm/team-access', $path === '/irm/team-access');
            }
            if ($this->can('irm.positions.manage', 'irm.audit.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.positions_org'), '/irm/positions', str_starts_with($path, '/irm/positions'));
            }
            if ($this->can('irm.entitlements.manage', 'irm.ci.manage_entitlements', 'irm.audit.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.target_blueprints_cis'), '/irm/entitlements', str_starts_with($path, '/irm/entitlements'));
            }
            if ($this->can('irm.target_systems.import', 'irm.admin', 'irm.audit.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.actual_permissions_import'), '/irm/actual-entitlements', str_starts_with($path, '/irm/actual-entitlements'));
            }
            if ($this->can('irm.certification.review', 'irm.audit.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.recertification'), '/irm/certification', str_starts_with($path, '/irm/certification'));
            }
            if ($this->can('irm.fulfillment.process', 'irm.admin', 'irm.audit.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.provisioning_queue'), '/irm/queue', str_starts_with($path, '/irm/queue'));
            }
            $groups[] = new NavigationGroupDto('irm', Translator::trans('navigation.groups.irm'), 'shield', $items);
        }

        if ($isAdmin || $this->can('audit.view') || ($reporting && $this->can('report.view', 'csat.view'))) {
            $items = [];
            if ($reporting && ($isAdmin || $this->can('report.view', 'audit.view'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.kpis_reports'), '/reports', str_starts_with($path, '/reports'));
            }
            if ($reporting && ($isAdmin || $this->can('csat.view'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.csat'), '/admin/csat', str_starts_with($path, '/admin/csat'));
            }
            if ($isAdmin || $this->can('audit.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.audit_cockpit'), '/revisor', str_starts_with($path, '/revisor'));
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.audit_log'), '/audit', $path === '/audit');
            }
            if ($items !== []) {
                $groups[] = new NavigationGroupDto(
                    'reporting-revision',
                    Translator::trans('navigation.groups.reporting_revision'),
                    'bar-chart',
                    $items,
                    str_starts_with($path, '/reports') || str_starts_with($path, '/admin/csat') || str_starts_with($path, '/revisor') || $path === '/audit'
                );
            }
        }

        $allDataImportPerms = \App\Enums\ImportExportDomain::allImportPermissions();
        $allDataExportPerms = \App\Enums\ImportExportDomain::allExportPermissions();
        $allDataAnyPerms = array_merge(['data.templates.manage', 'data.policies.manage', 'data.history.view'], $allDataImportPerms, $allDataExportPerms);

        if ($isAdmin || $this->can(...$allDataAnyPerms)) {
            $canTemplates = !$isRevisor && ($isAdmin || $this->can('data.templates.manage'));
            $canImport    = !$isRevisor && ($isAdmin || $this->can(...$allDataImportPerms));
            $canExport    = $isAdmin || $this->can(...$allDataExportPerms);
            $canPolicies  = $isAdmin || $isRevisor || $this->can('data.policies.manage');
            $items = [];
            if ($canTemplates) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.import_templates'), '/data/templates/import', $path === '/data' || str_starts_with($path, '/data/templates/import'));
            }
            if ($canImport) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.import_wizard'), '/data/import', str_starts_with($path, '/data/import'));
            }
            if ($canTemplates) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.export_templates'), '/data/templates/export', str_starts_with($path, '/data/templates/export'));
            }
            if ($canExport) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.export'), '/data/export', str_starts_with($path, '/data/export'));
            }
            if ($isAdmin || $this->can('data.history.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.data_history'), '/data/history', str_starts_with($path, '/data/history'));
            }
            if ($canPolicies) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.data_permissions'), '/data/permissions', str_starts_with($path, '/data/permissions'));
            }
            if ($items !== []) {
                $groups[] = new NavigationGroupDto('data-management', Translator::trans('navigation.groups.data_management'), 'database', $items, str_starts_with($path, '/data'));
            }
        }

        $isTransitionsPage = str_starts_with($path, '/admin/transitions')
            || ($path === '/admin/settings' && $tab === 'transitions');

        // Reine category.view (Agent/Approver) öffnet nicht die administrative Service-Konfigurationsgruppe (F-092)
        if ($isAdmin || $this->can('service_center.manage', 'category.manage', 'audit.view', 'template.manage', 'template.view', 'change.manage', 'procurement.blueprint.manage', 'sla.override', 'system.settings', 'vulnerability.settings.manage')) {
            $items = [];
            if ($isAdmin || $this->can('service_center.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.service_centers'), '/admin/service-centers', str_starts_with($path, '/admin/service-centers'));
            }
            if ($isAdmin || $this->can('category.manage') || ($this->can('category.view') && $this->can('audit.view', 'service_center.manage', 'template.manage', 'change.manage', 'sla.override', 'system.settings'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.categories'), '/admin/categories', str_starts_with($path, '/admin/categories'));
            }
            if ($ticketing && ($isAdmin || $this->can('template.manage', 'template.view', 'system.settings'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.ticket_templates'), '/admin/templates', str_starts_with($path, '/admin/templates'));
            }
            if ($ticketing && ($isAdmin || $this->can('system.settings'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.incident_intake_areas'), '/admin/incident-intake-areas', str_starts_with($path, '/admin/incident-intake-areas'));
            }
            if ($ticketing && ($isAdmin || $this->can('system.settings'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.status_transitions'), '/admin/transitions', $isTransitionsPage);
            }
            if ($ticketing && ($isAdmin || $this->can('system.settings', 'sla.override'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.sla_deadlines'), '/admin/sla', str_starts_with($path, '/admin/sla'));
            }
            if ($change && ($isAdmin || $this->can('change.manage'))) {
                $items[] = new NavigationItemDto(
                    Translator::trans('navigation.items.change_configuration'),
                    '/admin/change-templates',
                    str_starts_with($path, '/admin/change-templates') || str_starts_with($path, '/admin/change-deployment-types')
                );
            }
            if ($procurement && ($isAdmin || $this->can('procurement.blueprint.manage', 'system.settings'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.procurement_blueprints'), '/admin/app-procurement/blueprints', str_starts_with($path, '/admin/app-procurement/blueprints'));
            }
            if ($vuln && ($isAdmin || $this->can('vulnerability.settings.manage'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.vuln_admin'), '/admin/vulnerabilities', str_starts_with($path, '/admin/vulnerabilities'));
            }
            if ($items !== []) {
                $groups[] = new NavigationGroupDto('service-config', Translator::trans('navigation.groups.service_config'), 'sliders', $items,
                    str_starts_with($path, '/admin/service-centers')
                    || str_starts_with($path, '/admin/categories')
                    || str_starts_with($path, '/admin/templates')
                    || str_starts_with($path, '/admin/incident-intake-areas')
                    || $isTransitionsPage
                    || str_starts_with($path, '/admin/sla')
                    || str_starts_with($path, '/admin/change-templates')
                    || str_starts_with($path, '/admin/change-deployment-types')
                    || str_starts_with($path, '/admin/app-procurement/blueprints')
                    || str_starts_with($path, '/admin/vulnerabilities')
                );
            }
        }

        $canSeeCanned = $canned && $this->can('canned_response.view', 'canned_response.manage', 'macro.view', 'macro.manage');
        if ($isAdmin || $this->can('system.settings', 'webhook.view', 'webhook.manage', 'llm_config.view', 'llm_config.manage') || $canSeeCanned) {
            $items = [];
            if ($ticketing && ($isAdmin || $this->can('system.settings'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.ticket_routing'), '/admin/routing', str_starts_with($path, '/admin/routing'));
            }
            if ($canned && ($isAdmin || $this->can('canned_response.view', 'canned_response.manage'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.canned_responses'), '/admin/canned-responses', str_starts_with($path, '/admin/canned-responses'));
            }
            if ($canned && ($isAdmin || $this->can('macro.view', 'macro.manage'))) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.action_macros'), '/admin/macros', str_starts_with($path, '/admin/macros'));
            }
            if ($isAdmin || $this->can('llm_config.view', 'llm_config.manage', 'system.settings')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.ai_and_search'), '/admin/llm', str_starts_with($path, '/admin/llm'));
            }
            if ($isAdmin || $this->can('webhook.view', 'webhook.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.interfaces_webhooks'), '/admin/webhooks', str_starts_with($path, '/admin/webhooks'));
            }
            $groups[] = new NavigationGroupDto('automation-ai', Translator::trans('navigation.groups.automation_ai'), 'sparkles', $items,
                str_starts_with($path, '/admin/routing')
                || str_starts_with($path, '/admin/canned-responses')
                || str_starts_with($path, '/admin/macros')
                || str_starts_with($path, '/admin/llm')
                || str_starts_with($path, '/admin/webhooks')
            );
        }

        // F-099 & F-132: Klare Trennung in „Benutzer & Zugriff“ (Zugriffs-Übersicht, Konten, Rollen, Gruppen, Stellen-Fallback, Verzeichnis, SSO, SCIM)
        $canSeeOrgPositionsFallback = !$irm && ($isAdmin || $this->can('irm.positions.manage', 'system.settings', 'irm.audit.view'));
        $canSeeAccessOverview = $isAdmin || $this->can('user.view', 'service_center.manage', 'irm.positions.manage', 'audit.view', 'system.settings');
        $canSeeCustomGroups = $isAdmin || $this->can('service_center.manage', 'user.view', 'audit.view');
        if ($canSeeAccessOverview || $canSeeCustomGroups || $this->can('ldap.view', 'ldap.manage', 'auth_security.view', 'auth_security.manage', 'scim.view', 'scim.manage') || $canSeeOrgPositionsFallback) {
            $isPositionsFallbackPage = str_starts_with($path, '/admin/settings/positions')
                || ($path === '/admin/settings' && $tab === 'positions');
            $items = [];
            if ($canSeeAccessOverview) {
                $items[] = new NavigationItemDto(
                    Translator::trans('navigation.items.access_overview'),
                    '/admin/access-overview',
                    str_starts_with($path, '/admin/access-overview')
                );
            }
            if ($this->can('user.view')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.users'), '/admin/users', str_starts_with($path, '/admin/users'));
                $rolesBadge = (!$isRevisor && $ctx->pendingDualControlCount > 0 && ($isAdmin || $this->can('role.manage', 'system.settings')))
                    ? $ctx->pendingDualControlCount
                    : null;
                $rolesTitle = $rolesBadge !== null
                    ? Translator::trans('navigation.pending_dual_control_title', ['count' => $rolesBadge])
                    : null;
                $items[] = new NavigationItemDto(
                    Translator::trans('navigation.items.roles_permissions'),
                    '/admin/roles',
                    str_starts_with($path, '/admin/roles'),
                    $rolesBadge,
                    $rolesTitle
                );
            }
            if ($canSeeCustomGroups) {
                $items[] = new NavigationItemDto(
                    Translator::trans('navigation.items.custom_groups'),
                    '/admin/groups',
                    str_starts_with($path, '/admin/groups')
                );
            }
            if ($canSeeOrgPositionsFallback) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.org_positions'), '/admin/settings/positions', $isPositionsFallbackPage);
            }
            if ($this->can('ldap.view', 'ldap.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.directory_service'), '/admin/ldap', str_starts_with($path, '/admin/ldap'));
            }
            if ($this->can('auth_security.view', 'auth_security.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.sso_mfa'), '/admin/security/sso', str_starts_with($path, '/admin/security/sso'));
            }
            if ($scim && $this->can('scim.view', 'scim.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.scim_provisioning'), '/admin/scim', str_starts_with($path, '/admin/scim'));
            }
            if ($items !== []) {
                $groups[] = new NavigationGroupDto('users-access', Translator::trans('navigation.groups.users_access'), 'users', $items,
                    str_starts_with($path, '/admin/access-overview')
                    || str_starts_with($path, '/admin/users')
                    || str_starts_with($path, '/admin/roles')
                    || str_starts_with($path, '/admin/groups')
                    || $isPositionsFallbackPage
                    || str_starts_with($path, '/admin/ldap')
                    || str_starts_with($path, '/admin/security/sso')
                    || str_starts_with($path, '/admin/scim')
                );
            }
        }

        // F-065, F-099 & F-128: System & Betrieb (E-Mail, Status-Page, Datenschutz, Plattform & Oberfläche, Systembetrieb & Technik)
        $canSeeMail = $isAdmin || $this->can('mail.manage', 'mail_account.view', 'mail_account.manage', 'mail_monitor.view');
        if ($isAdmin || $this->can('system.settings', 'system.modules.manage', 'system.logs.view', 'gdpr.execute', 'service_status.manage') || $canSeeMail) {
            $isPlatformSettingsPage = str_starts_with($path, '/admin/settings/platform')
                || ($path === '/admin/settings' && in_array($tab, ['', 'modules', 'appearance', 'localization', 'dashboard', 'documentation'], true));
            $isSystemSettingsPage = str_starts_with($path, '/admin/settings/system')
                || ($path === '/admin/settings' && in_array($tab, ['system', 'maintenance', 'ssl', 'database', 'logs'], true));
            $items = [];
            if ($canSeeMail) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.email'), '/admin/mail', str_starts_with($path, '/admin/mail'));
            }
            if ($this->can('service_status.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.status_maintenance'), '/admin/services', str_starts_with($path, '/admin/services'));
            }
            if ($this->can('gdpr.execute', 'system.settings')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.privacy_gdpr'), '/admin/gdpr', str_starts_with($path, '/admin/gdpr'));
            }
            if ($this->can('system.settings', 'system.modules.manage')) {
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.platform_settings'), '/admin/settings/platform', $isPlatformSettingsPage);
            }
            if ($this->can('system.settings', 'system.logs.view')) {
                $systemUrl = $this->can('system.settings') ? '/admin/settings/system' : '/admin/settings/system?tab=logs';
                $items[] = new NavigationItemDto(Translator::trans('navigation.items.system_operations'), $systemUrl, $isSystemSettingsPage);
            }
            if ($items !== []) {
                $groups[] = new NavigationGroupDto('administration', Translator::trans('navigation.groups.administration'), 'settings', $items,
                    str_starts_with($path, '/admin/mail')
                    || str_starts_with($path, '/admin/services')
                    || str_starts_with($path, '/admin/gdpr')
                    || $isPlatformSettingsPage
                    || $isSystemSettingsPage
                );
            }
        }

        return $groups;
    }

    private function module(SystemModule $module): bool
    {
        return $this->moduleCache[$module->value] ??= $this->moduleService->isEnabled($module);
    }

    /**
     * Wahr, wenn der Benutzer mindestens eine der angegebenen Berechtigungen besitzt.
     */
    private function can(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if (($this->permissionChecker)($permission)) {
                return true;
            }
        }
        return false;
    }
}
