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
}
