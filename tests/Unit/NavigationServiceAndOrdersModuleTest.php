<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\Navigation\NavigationGroupDto;
use App\DTOs\Navigation\NavigationItemDto;
use App\Enums\SystemModule;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für NavigationService & Modul „self_service_orders“ (F-054).
 */
final class NavigationServiceAndOrdersModuleTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testNavigationGroupDtoMethods();
        $this->testOrdersVisibleWhenTicketingDisabledAndOrdersEnabled();
        $this->testOrdersHiddenWhenOrdersDisabled();
        $this->testOrdersHiddenWhenTicketingEnabled();
        $this->testDashboardFilterExcludesStartseite();
        $this->testDashboardFilterExcludesEmptyGroups();
        $this->testRbacFilteringInNavigation();
        $this->testCmdbNavigationAndRouteRbacForRequesterAndRoles();

        echo "[OK] NavigationServiceAndOrdersModuleTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testNavigationGroupDtoMethods(): void
    {
        $item1 = new NavigationItemDto('A', '/a', false);
        $item2 = new NavigationItemDto('B', '/b', true);
        $group = new NavigationGroupDto('test', 'Test Group', 'grid', [$item1, $item2]);

        $this->assert($group->hasActiveItem(), 'Gruppe erkennt aktive Items');

        $filtered = $group->withoutHrefs(['/b']);
        $this->assert(count($filtered->items) === 1, 'withoutHrefs filtert genau das angegebene Item heraus');
        $this->assert($filtered->items[0]->href === '/a', 'Verbleibendes Item ist /a');
        $this->assert(!$filtered->hasActiveItem(), 'Gefilterte Gruppe hat kein aktives Item mehr');
    }

    private function testOrdersVisibleWhenTicketingDisabledAndOrdersEnabled(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';
        $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED'] = 'true';
        $_ENV['MODULE_IRM_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        $service = new NavigationService(
            permissionChecker: static fn (string $perm): bool => true
        );

        $ctx = new NavigationContextDto('/', '', 'requester', 1);
        $groups = $service->buildForContext($ctx);

        $groupMap = [];
        foreach ($groups as $g) {
            $groupMap[$g->id] = $g;
        }

        $this->assert(!isset($groupMap['ticketing']), 'Ticketing-Gruppe existiert nicht wenn Ticketing deaktiviert');
        $this->assert(isset($groupMap['orders']), 'Aufträge-Gruppe existiert wenn Ticketing inaktiv & Orders aktiv');
        
        $orderHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $groupMap['orders']->items);
        $this->assert(in_array('/orders', $orderHrefs, true), 'Gruppe Aufträge enthält /orders');
        $this->assert(in_array('/irm/request', $orderHrefs, true), 'Gruppe Aufträge enthält /irm/request bei aktiver IRM-Berechtigung');

        unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED'], $_ENV['MODULE_IRM_ENABLED']);
        ModuleManagementService::clearCache();
    }

    private function testOrdersHiddenWhenOrdersDisabled(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';
        $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED'] = 'false';
        ModuleManagementService::clearCache();

        $service = new NavigationService(
            permissionChecker: static fn (string $perm): bool => true
        );

        $ctx = new NavigationContextDto('/', '', 'requester', 1);
        $groups = $service->buildForContext($ctx);

        $groupMap = [];
        foreach ($groups as $g) {
            $groupMap[$g->id] = $g;
        }

        $this->assert(!isset($groupMap['ticketing']), 'Ticketing existiert nicht');
        $this->assert(!isset($groupMap['orders']), 'Aufträge-Gruppe existiert NICHT wenn self_service_orders deaktiviert ist');

        unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED']);
        ModuleManagementService::clearCache();
    }

    private function testOrdersHiddenWhenTicketingEnabled(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED'] = 'true';
        $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        $service = new NavigationService(
            permissionChecker: static fn (string $perm): bool => true
        );

        $ctx = new NavigationContextDto('/', '', 'requester', 1);
        $groups = $service->buildForContext($ctx);

        $groupMap = [];
        foreach ($groups as $g) {
            $groupMap[$g->id] = $g;
        }

        $this->assert(isset($groupMap['ticketing']), 'Ticketing existiert');
        $this->assert(!isset($groupMap['orders']), 'Aufträge existiert nicht wenn Ticketing aktiv ist');

        unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED']);
        ModuleManagementService::clearCache();
    }

    private function testDashboardFilterExcludesStartseite(): void
    {
        $_ENV['MODULE_STATUS_PAGE_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        $service = new NavigationService(
            permissionChecker: static fn (string $perm): bool => false
        );

        $ctx = new NavigationContextDto('/', '', 'requester', 1);
        $groups = $service->buildForContext($ctx);

        $dashboardGroups = $service->filterForDashboard($groups);
        
        $overviewGroup = null;
        foreach ($dashboardGroups as $g) {
            if ($g->id === 'overview') {
                $overviewGroup = $g;
                break;
            }
        }

        $this->assert($overviewGroup !== null, 'Übersichtsgruppe existiert im Dashboard (da Systemstatus aktiv)');
        $hrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $overviewGroup->items);
        $this->assert(!in_array('/', $hrefs, true), 'Startseite (/) ist im Dashboard-Widget ausgeschlossen');
        $this->assert(in_array('/status', $hrefs, true), 'Systemstatus verbleibt in der Kachel');

        unset($_ENV['MODULE_STATUS_PAGE_ENABLED']);
        ModuleManagementService::clearCache();
    }

    private function testDashboardFilterExcludesEmptyGroups(): void
    {
        $_ENV['MODULE_STATUS_PAGE_ENABLED'] = 'false';
        ModuleManagementService::clearCache();

        $service = new NavigationService(
            permissionChecker: static fn (string $perm): bool => false
        );

        $ctx = new NavigationContextDto('/', '', 'requester', 1);
        $groups = $service->buildForContext($ctx);

        $dashboardGroups = $service->filterForDashboard($groups);
        
        $overviewGroup = null;
        foreach ($dashboardGroups as $g) {
            if ($g->id === 'overview') {
                $overviewGroup = $g;
                break;
            }
        }

        $this->assert($overviewGroup === null, 'Übersichtsgruppe wird aus Dashboard-Tiles entfernt, wenn sie nur aus / bestand und leer wurde');

        unset($_ENV['MODULE_STATUS_PAGE_ENABLED']);
        ModuleManagementService::clearCache();
    }

    private function testRbacFilteringInNavigation(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        $serviceNoPerms = new NavigationService(
            permissionChecker: static fn (string $perm): bool => false
        );

        $ctx = new NavigationContextDto('/tickets', '', 'requester', 1);
        $groups = $serviceNoPerms->buildForContext($ctx);

        $ticketing = null;
        foreach ($groups as $g) {
            if ($g->id === 'ticketing') {
                $ticketing = $g;
                break;
            }
        }

        $this->assert($ticketing !== null, 'Ticketing-Gruppe existiert');
        $hrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $ticketing->items);
        $this->assert(in_array('/tickets', $hrefs, true), 'Alle Tickets sichtbar');
        $this->assert(!in_array('/tickets/create-incident', $hrefs, true), 'Störung melden ohne ticket.create nicht sichtbar');

        unset($_ENV['MODULE_TICKETING_ENABLED']);
        ModuleManagementService::clearCache();
    }

    private function testCmdbNavigationAndRouteRbacForRequesterAndRoles(): void
    {
        $_ENV['MODULE_CMDB_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        try {
            // 1. Requester ohne CMDB-Berechtigungen darf keinerlei CMDB-Navigationsgruppe sehen
            $requesterNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => in_array($perm, ['ticket.create', 'ticket.view.own', 'kb.view', 'deflection.use', 'irm.catalog.request'], true)
            );
            $reqGroups = $requesterNav->buildForContext(new NavigationContextDto('/', '', 'requester', 5));
            $reqGroupMap = [];
            foreach ($reqGroups as $g) {
                $reqGroupMap[$g->id] = $g;
            }
            $this->assert(!isset($reqGroupMap['cmdb']), 'Requester sieht keine CMDB-Gruppe in der Sidebar');

            // 2. Agent mit cmdb.view, cmdb.manage, cmdb.drift_view sieht Inventar, Baselines, Drift-Cockpit, Health & Policies (lesend, F-113) & Vorlagen
            $agentPerms = ['cmdb.view', 'cmdb.manage', 'cmdb.drift_view', 'cmdb.topology_view'];
            $agentNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => in_array($perm, $agentPerms, true)
            );
            $agentGroups = $agentNav->buildForContext(new NavigationContextDto('/cmdb', '', 'agent', 2));
            $agentCmdb = null;
            foreach ($agentGroups as $g) {
                if ($g->id === 'cmdb') {
                    $agentCmdb = $g;
                    break;
                }
            }
            $this->assert($agentCmdb !== null, 'Agent sieht CMDB-Gruppe');
            $agentHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $agentCmdb->items);
            $this->assert(in_array('/cmdb', $agentHrefs, true), 'Agent sieht Inventar (/cmdb)');
            $this->assert(in_array('/cmdb/baselines', $agentHrefs, true), 'Agent sieht Baselines (/cmdb/baselines)');
            $this->assert(in_array('/cmdb/drifts', $agentHrefs, true), 'Agent sieht Drift-Cockpit (/cmdb/drifts)');
            $this->assert(in_array('/cmdb/health', $agentHrefs, true), 'Agent mit cmdb.view sieht Health & Policies lesend (/cmdb/health, F-113)');
            $this->assert(in_array('/admin/cmdb/templates', $agentHrefs, true), 'Agent mit cmdb.manage sieht CMDB-Vorlagen');

            // 3. Approver mit cmdb.view & cmdb.baseline_manage sieht kein Drift-Cockpit, aber Health & Policies lesend (F-113)
            $approverNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => in_array($perm, ['cmdb.view', 'cmdb.baseline_manage'], true)
            );
            $approverGroups = $approverNav->buildForContext(new NavigationContextDto('/', '', 'approver', 3));
            $approverCmdb = null;
            foreach ($approverGroups as $g) {
                if ($g->id === 'cmdb') {
                    $approverCmdb = $g;
                    break;
                }
            }
            $this->assert($approverCmdb !== null, 'Approver mit cmdb.view sieht CMDB-Gruppe');
            $approverHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $approverCmdb->items);
            $this->assert(in_array('/cmdb', $approverHrefs, true), 'Approver sieht Inventar');
            $this->assert(in_array('/cmdb/baselines', $approverHrefs, true), 'Approver sieht Baselines');
            $this->assert(!in_array('/cmdb/drifts', $approverHrefs, true), 'Approver ohne cmdb.drift_view sieht Drift-Cockpit NICHT');
            $this->assert(in_array('/cmdb/health', $approverHrefs, true), 'Approver mit cmdb.view sieht Health & Policies lesend (/cmdb/health, F-113)');

            // 4. Admin sieht alle CMDB-Einträge inkl. Health & Policies
            $adminNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => true
            );
            $adminGroups = $adminNav->buildForContext(new NavigationContextDto('/', '', 'admin', 1));
            $adminCmdb = null;
            foreach ($adminGroups as $g) {
                if ($g->id === 'cmdb') {
                    $adminCmdb = $g;
                    break;
                }
            }
            $this->assert($adminCmdb !== null, 'Admin sieht CMDB-Gruppe');
            $adminHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $adminCmdb->items);
            $this->assert(in_array('/cmdb/health', $adminHrefs, true), 'Admin sieht Health & Policies (/cmdb/health)');

            // 5. Routen-Middleware in routes.php schützt GET /cmdb per can:cmdb.view,cmdb.manage
            $routesContent = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Config/routes.php');
            $this->assert(
                str_contains($routesContent, "\$router->get('/cmdb', [CmdbController::class, 'index'], [AuthMiddleware::class, 'can:cmdb.view,cmdb.manage', 'module:cmdb']);"),
                'GET /cmdb ist per RBAC-Middleware can:cmdb.view,cmdb.manage geschützt'
            );

            // 6. CmdbController::index() blockiert Requester zusätzlich per Defense-in-Depth (HTTP 403)
            $_SESSION = [];
            \App\Core\Session::set('user_id', 99);
            \App\Core\Session::set('role_slug', 'requester');
            \App\Core\Session::set('base_role', 'requester');
            \App\Core\Session::set('permissions', ['ticket.create', 'ticket.view.own']);

            $capturedStatus = 0;
            \App\Core\Response::$jsonHandler = static function (array $payload, int $status) use (&$capturedStatus): never {
                $capturedStatus = $status;
                throw new RuntimeException('HTTP_ABORT_' . $status);
            };

            try {
                $ref = new \ReflectionClass(\App\Controllers\CmdbController::class);
                /** @var \App\Controllers\CmdbController $ctrl */
                $ctrl = $ref->newInstanceWithoutConstructor();
                $_SERVER['REQUEST_METHOD'] = 'GET';
                $_SERVER['REQUEST_URI']    = '/cmdb';
                $_SERVER['HTTP_ACCEPT']    = 'application/json';
                $req = new \App\Core\Request();
                try {
                    $ctrl->index($req);
                } catch (RuntimeException $e) {
                    $this->assert($e->getMessage() === 'HTTP_ABORT_403', 'CmdbController::index() bricht für Requester mit HTTP 403 ab');
                }
                $this->assert($capturedStatus === 403, 'HTTP-Statuscode für Requester auf /cmdb ist 403');
            } finally {
                \App\Core\Response::$jsonHandler = null;
                unset($_SERVER['HTTP_ACCEPT']);
                $_SESSION = [];
            }
        } finally {
            unset($_ENV['MODULE_CMDB_ENABLED']);
            ModuleManagementService::clearCache();
        }
    }
}
