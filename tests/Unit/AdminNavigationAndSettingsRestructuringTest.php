<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\SystemSettingsController;
use App\Core\Autoloader;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\Csat\CsatMetricsDto;
use App\DTOs\Csat\CsatReportFilterDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\Navigation\NavigationGroupDto;
use App\DTOs\Navigation\NavigationItemDto;
use App\Enums\SystemModule;
use App\Exceptions\HttpRedirectException;
use App\Middleware\MaintenanceModeMiddleware;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für F-099: Strukturierte Admin-Navigation, getrennte Plattform-/Systembetrieb-Einstellungen
 * sowie modulnahe Fachkonfiguration (Statusübergänge, CSAT, Beschaffungs-PDF, Organisatorische Stellen).
 */
final class AdminNavigationAndSettingsRestructuringTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testAdminSidebarGroupsSeparationAndLabels();
        $this->testAdminSidebarActiveStatesAndRbacIsolation();
        $this->testLegacySettingsRedirectSwitch();
        $this->testSplitSettingsViewsAndTransitionsStandalone();
        $this->testCsatAndProcurementBlueprintTabsFailClosedForRevisor();
        $this->testRoutesAndMaintenanceMiddlewareCompatibility();

        echo "✅ [OK] AdminNavigationAndSettingsRestructuringTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testAdminSidebarGroupsSeparationAndLabels(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED']       = 'true';
        $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'true';
        $_ENV['MODULE_APP_PROCUREMENT_ENABLED'] = 'true';
        $_ENV['MODULE_IRM_ENABLED']             = 'true';
        $_ENV['MODULE_SCIM_ENABLED']            = 'true';
        ModuleManagementService::clearCache();

        try {
            $navService = new NavigationService(
                permissionChecker: static fn (string $perm): bool => true,
            );

            $groups = $navService->buildForContext(new NavigationContextDto(
                currentPath:             '/',
                currentTab:              '',
                roleSlug:                'admin',
                userId:                  1,
                pendingDualControlCount: 3,
            ));

            /** @var array<string, NavigationGroupDto> $map */
            $map = [];
            foreach ($groups as $g) {
                $map[$g->id] = $g;
            }

            $this->assert(isset($map['service-config']), 'Gruppe service-config vorhanden');
            $this->assert(isset($map['automation-ai']), 'Gruppe automation-ai vorhanden');
            $this->assert(isset($map['users-access']), 'Neue Gruppe users-access (Benutzer & Zugriff) vorhanden');
            $this->assert(isset($map['administration']), 'Verschlankte Gruppe administration (System & Betrieb) vorhanden');

            // Service-Konfiguration
            $scHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $map['service-config']->items);
            $this->assert(in_array('/admin/transitions', $scHrefs, true), 'Service-Konfiguration verweist direkt auf /admin/transitions');
            $this->assert(!in_array('/admin/settings?tab=transitions', $scHrefs, true), 'Kein Legacy-Link /admin/settings?tab=transitions mehr in der Sidebar');
            $this->assert(in_array('/admin/app-procurement/blueprints', $scHrefs, true), 'Beschaffungs-Konfiguration in Service-Konfiguration vorhanden');

            // Benutzer & Zugriff (bei aktivem IRM ohne Stellen-Fallback, inkl. Zugriffs-Übersicht & Gruppen F-132)
            $uaHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $map['users-access']->items);
            $this->assert($uaHrefs === [
                '/admin/access-overview',
                '/admin/users',
                '/admin/roles',
                '/admin/groups',
                '/admin/ldap',
                '/admin/security/sso',
                '/admin/scim',
            ], 'Benutzer & Zugriff enthält genau Zugriffs-Übersicht, Konten, Rollen, Gruppen, LDAP, SSO/MFA und SCIM');

            $rolesItem = $map['users-access']->items[2];
            $this->assert($rolesItem->badgeCount === 3, '4AP-Zähler-Badge wird an Rollen & Berechtigungen unter Benutzer & Zugriff übergeben');

            // System & Betrieb (verschlankt, ohne Benutzer-Punkte und ohne redundante Dokumentation)
            $sysHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $map['administration']->items);
            $this->assert($sysHrefs === [
                '/admin/mail',
                '/admin/services',
                '/admin/gdpr',
                '/admin/settings/platform',
                '/admin/settings/system',
            ], 'System & Betrieb enthält genau E-Mail, Status-Page, Datenschutz, Plattform & Oberfläche sowie Systembetrieb & Technik');
            $this->assert(!in_array('/admin/documentation', $sysHrefs, true), 'Redundanter Dokumentations-Link unter Administration entfernt');
            $this->assert(!in_array('/admin/settings', $sysHrefs, true), 'Monolithischer /admin/settings-Eintrag durch Plattform & Systembetrieb ersetzt');

            // Wenn IRM deaktiviert ist, erscheint Organisatorische Stellen unter Benutzer & Zugriff
            $_ENV['MODULE_IRM_ENABLED'] = 'false';
            ModuleManagementService::clearCache();
            $groupsIrmOff = $navService->buildForContext(new NavigationContextDto('/', '', 'admin', 1));
            $usersOff = null;
            foreach ($groupsIrmOff as $g) {
                if ($g->id === 'users-access') {
                    $usersOff = $g;
                    break;
                }
            }
            $this->assert($usersOff !== null, 'Gruppe users-access bei inaktivem IRM vorhanden');
            $uaOffHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $usersOff->items);
            $this->assert(in_array('/admin/settings/positions', $uaOffHrefs, true), 'Organisatorische Stellen erscheinen bei inaktivem IRM unter Benutzer & Zugriff');

            // Zweisprachige Labels prüfen
            $this->assert(Translator::trans('navigation.groups.users_access', [], 'de') === 'Benutzer & Zugriff', 'DE-Label Benutzer & Zugriff korrekt');
            $this->assert(Translator::trans('navigation.groups.users_access', [], 'en') === 'Users & Access', 'EN-Label Users & Access korrekt');
            $this->assert(Translator::trans('navigation.groups.administration', [], 'de') === 'System & Betrieb', 'DE-Label System & Betrieb korrekt');
            $this->assert(Translator::trans('navigation.groups.administration', [], 'en') === 'System & Operations', 'EN-Label System & Operations korrekt');
            $this->assert(Translator::trans('navigation.items.status_maintenance', [], 'de') === 'Statusseite & Meldungen', 'Umbenennung Statusseite & Meldungen vermeidet Kollision mit Wartungsmodus');
        } finally {
            unset(
                $_ENV['MODULE_TICKETING_ENABLED'],
                $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'],
                $_ENV['MODULE_APP_PROCUREMENT_ENABLED'],
                $_ENV['MODULE_IRM_ENABLED'],
                $_ENV['MODULE_SCIM_ENABLED']
            );
            ModuleManagementService::clearCache();
        }
    }

    private function testAdminSidebarActiveStatesAndRbacIsolation(): void
    {
        $_ENV['MODULE_TICKETING_ENABLED'] = 'true';
        $_ENV['MODULE_IRM_ENABLED']       = 'true';
        ModuleManagementService::clearCache();

        try {
            $adminNav = new NavigationService(permissionChecker: static fn (string $perm): bool => true);

            // 1. /admin/settings/platform aktiviert Plattform & Oberfläche in System & Betrieb
            $platGroups = $adminNav->buildForContext(new NavigationContextDto('/admin/settings/platform', 'localization', 'admin', 1));
            $adminGrp = $this->findGroup($platGroups, 'administration');
            $this->assert($adminGrp !== null && $adminGrp->isOpen, 'System & Betrieb ist auf /admin/settings/platform geöffnet');
            $this->assert($this->isItemActive($adminGrp, '/admin/settings/platform'), 'Plattform & Oberfläche ist aktiv');
            $this->assert(!$this->isItemActive($adminGrp, '/admin/settings/system'), 'Systembetrieb & Technik ist auf /admin/settings/platform inaktiv');

            // 2. /admin/settings/system aktiviert Systembetrieb & Technik
            $sysGroups = $adminNav->buildForContext(new NavigationContextDto('/admin/settings/system', 'ssl', 'admin', 1));
            $adminGrpSys = $this->findGroup($sysGroups, 'administration');
            $this->assert($adminGrpSys !== null && $adminGrpSys->isOpen, 'System & Betrieb ist auf /admin/settings/system geöffnet');
            $this->assert($this->isItemActive($adminGrpSys, '/admin/settings/system'), 'Systembetrieb & Technik ist aktiv');
            $this->assert(!$this->isItemActive($adminGrpSys, '/admin/settings/platform'), 'Plattform & Oberfläche ist auf /admin/settings/system inaktiv');

            // 3. /admin/transitions aktiviert Ticket-Statusübergänge in Service-Konfiguration
            $transGroups = $adminNav->buildForContext(new NavigationContextDto('/admin/transitions', '', 'admin', 1));
            $scGrp = $this->findGroup($transGroups, 'service-config');
            $this->assert($scGrp !== null && $scGrp->isOpen, 'Service-Konfiguration ist auf /admin/transitions geöffnet');
            $this->assert($this->isItemActive($scGrp, '/admin/transitions'), 'Ticket-Statusübergänge ist aktiv');

            // 4. RBAC-Isolation: Benutzer mit ausschließlich user.view sieht nur users-access, nicht administration
            $userOnlyNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => $perm === 'user.view',
            );
            $userOnlyGroups = $userOnlyNav->buildForContext(new NavigationContextDto('/admin/users', '', 'teamlead', 2));
            $this->assert($this->findGroup($userOnlyGroups, 'users-access') !== null, 'Benutzer mit user.view sieht Benutzer & Zugriff');
            $this->assert($this->findGroup($userOnlyGroups, 'administration') === null, 'Benutzer mit nur user.view sieht System & Betrieb NICHT');

            // 5. RBAC-Isolation: Benutzer mit ausschließlich mail.manage sieht nur administration (E-Mail), nicht users-access
            $mailOnlyNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => $perm === 'mail.manage',
            );
            $mailOnlyGroups = $mailOnlyNav->buildForContext(new NavigationContextDto('/admin/mail', '', 'teamlead', 2));
            $this->assert($this->findGroup($mailOnlyGroups, 'users-access') === null, 'Benutzer mit nur mail.manage sieht Benutzer & Zugriff NICHT');
            $mailGrp = $this->findGroup($mailOnlyGroups, 'administration');
            $this->assert($mailGrp !== null && count($mailGrp->items) === 1 && $mailGrp->items[0]->href === '/admin/mail', 'Benutzer mit nur mail.manage sieht ausschließlich E-Mail unter System & Betrieb');
        } finally {
            unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_IRM_ENABLED']);
            ModuleManagementService::clearCache();
        }
    }

    private function testLegacySettingsRedirectSwitch(): void
    {
        $pdo = new class extends PDO {
            public function __construct() {}
        };
        $moduleIrmOn = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $moduleIrmOff = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function isEnabled(SystemModule|string $module): bool {
                $val = $module instanceof SystemModule ? $module->value : $module;
                return $val !== SystemModule::IRM->value;
            }
        };

        $prevSession = $_SESSION ?? [];
        $prevGet = $_GET ?? [];
        Response::$redirectHandler = static function (string $url, int $statusCode = 302): never {
            throw new HttpRedirectException($url, $statusCode);
        };

        try {
            $_SESSION = [
                'user_id'     => 1,
                'role_slug'   => 'admin',
                'permissions' => ['system.settings'],
            ];

            $ctrlOn = new SystemSettingsController(moduleService: $moduleIrmOn);
            $cases = [
                ''              => '/admin/settings/platform',
                'modules'       => '/admin/settings/platform?tab=modules',
                'appearance'    => '/admin/settings/platform?tab=appearance',
                'localization'  => '/admin/settings/platform?tab=localization',
                'dashboard'     => '/admin/settings/platform?tab=dashboard',
                'documentation' => '/admin/settings/platform?tab=documentation',
                'system'        => '/admin/settings/system?tab=system',
                'maintenance'   => '/admin/settings/system?tab=maintenance',
                'ssl'           => '/admin/settings/system?tab=ssl',
                'database'      => '/admin/settings/system?tab=database',
                'transitions'   => '/admin/transitions',
                'csat'          => '/admin/csat?tab=settings',
                'procurement'   => '/admin/app-procurement/blueprints?tab=pdf',
                'positions'     => '/irm/positions',
            ];

            foreach ($cases as $tab => $expectedUrl) {
                $_SERVER['REQUEST_METHOD'] = 'GET';
                $_SERVER['REQUEST_URI']    = $tab === '' ? '/admin/settings' : ('/admin/settings?tab=' . $tab);
                $_GET                      = $tab === '' ? [] : ['tab' => $tab];
                $actual = null;
                try {
                    $ctrlOn->index(new Request());
                } catch (HttpRedirectException $e) {
                    $actual = $e->url;
                }
                $this->assert($actual === $expectedUrl, "Legacy-Weiche /admin/settings?tab={$tab} leitet auf {$expectedUrl} weiter (erhalten: {$actual})");
            }

            // Bei deaktiviertem IRM leitet ?tab=positions auf /admin/settings/positions weiter
            $ctrlOff = new SystemSettingsController(moduleService: $moduleIrmOff);
            $_SERVER['REQUEST_URI'] = '/admin/settings?tab=positions';
            $_GET = ['tab' => 'positions'];
            $posOffUrl = null;
            try {
                $ctrlOff->index(new Request());
            } catch (HttpRedirectException $e) {
                $posOffUrl = $e->url;
            }
            $this->assert($posOffUrl === '/admin/settings/positions', 'Bei inaktivem IRM leitet /admin/settings?tab=positions auf /admin/settings/positions weiter');
        } finally {
            Response::$redirectHandler = null;
            $_SESSION = $prevSession;
            $_GET = $prevGet;
        }
    }

    private function testSplitSettingsViewsAndTransitionsStandalone(): void
    {
        $this->assert(!file_exists($this->rootDir . '/views/admin/settings/index.php'), 'Alte monolithische views/admin/settings/index.php wurde vollständig entfernt');

        $platformHtml = (string) file_get_contents($this->rootDir . '/views/admin/settings/platform.php');
        foreach (['tab-modules', 'tab-appearance', 'tab-localization', 'tab-dashboard', 'tab-documentation'] as $tabId) {
            $this->assert(str_contains($platformHtml, 'data-tab="' . $tabId . '"'), "platform.php enthält Tab-Button {$tabId}");
            $this->assert(str_contains($platformHtml, 'id="' . $tabId . '"'), "platform.php enthält Tab-Panel {$tabId}");
        }
        $this->assert(str_contains($platformHtml, 'id="system-localization-card"'), 'Lokalisierungs-Karte liegt nun im eigenen Tab unter platform.php');
        $this->assert(!str_contains($platformHtml, 'doc_explorer_sidebar.php'), 'platform.php bettet keinen doppelten Dokumentations-Viewer mehr ein');
        $this->assert(!str_contains($platformHtml, 'tab-transitions') && !str_contains($platformHtml, 'tab-csat') && !str_contains($platformHtml, 'tab-procurement'), 'platform.php enthält keine Fachmodul-Tabs');

        $systemHtml = (string) file_get_contents($this->rootDir . '/views/admin/settings/system.php');
        foreach (['tab-system', 'tab-maintenance', 'tab-ssl', 'tab-database'] as $tabId) {
            $this->assert(str_contains($systemHtml, 'data-tab="' . $tabId . '"'), "system.php enthält Tab-Button {$tabId}");
            $this->assert(str_contains($systemHtml, 'id="' . $tabId . '"'), "system.php enthält Tab-Panel {$tabId}");
        }
        $this->assert(!str_contains($systemHtml, 'system-localization-card'), 'system.php enthält keine Lokalisierungs-Karte mehr');
        $this->assert(str_contains($systemHtml, 'href="/admin/settings/system?tab=ssl"'), 'SSL-Reset-Link verweist auf /admin/settings/system?tab=ssl');

        $transitionsHtml = (string) file_get_contents($this->rootDir . '/views/admin/transitions/index.php');
        $this->assert(str_contains($transitionsHtml, 'data-admin-settings'), 'transitions/index.php bindet admin_settings.js über data-admin-settings ein');
        $this->assert(str_contains($transitionsHtml, 'class="page-toolbar"'), 'transitions/index.php nutzt die verbindliche .page-toolbar');
        $this->assert(str_contains($transitionsHtml, 'action="/admin/settings/transitions"'), 'transitions/index.php sendet an /admin/settings/transitions');
    }

    private function testCsatAndProcurementBlueprintTabsFailClosedForRevisor(): void
    {
        $prevSession = $_SESSION ?? [];

        try {
            // 1. CSAT-View: Admin sieht Settings-Tab und Einstellungsformular bei tab=settings
            $_SESSION = [
                'user_id'     => 1,
                'role_slug'   => 'admin',
                'base_role'   => 'admin',
                'permissions' => ['csat.view', 'csat.manage', 'system.settings', 'report.view'],
                'csrf_token'  => 'test-token',
            ];
            $csatBaseVars = [
                'metrics'           => new CsatMetricsDto(
                    totalInvitations:    10,
                    totalResponses:      5,
                    responseRatePercent: 50.0,
                    averageRating:       4.5,
                    positiveRatePercent: 80.0,
                    netCsatScore:        60.0,
                    ratingBreakdown:     [5 => 4, 4 => 1, 3 => 0, 2 => 0, 1 => 0],
                ),
                'feedbacks'         => [],
                'totalFeedbacks'    => 0,
                'currentPage'       => 1,
                'totalPages'        => 1,
                'filter'            => new CsatReportFilterDto(),
                'dateFromStr'       => '',
                'dateToStr'         => '',
                'serviceCenters'    => [],
                'catalogItems'      => [],
                'agents'            => [],
                'globalConfig'      => new CsatConfigurationDto(true, 7, 14, 100),
                'canManage'         => true,
                'canManageSettings' => true,
                'activeTab'         => 'settings',
            ];
            $csatAdminSettingsHtml = $this->renderView('views/admin/csat/index.php', $csatBaseVars);
            $this->assert(str_contains($csatAdminSettingsHtml, 'action="/admin/csat/settings"'), 'Admin sieht CSAT-Konfigurationsformular im Reiter Einstellungen');

            // 2. CSAT-View: Revisor sieht selbst bei forciertem activeTab=settings kein Formular (fail-closed)
            $_SESSION = [
                'user_id'     => 9,
                'role_slug'   => 'revisor',
                'base_role'   => 'revisor',
                'permissions' => ['csat.view', 'audit.view'],
                'csrf_token'  => 'test-token',
            ];
            $csatRevisorHtml = $this->renderView('views/admin/csat/index.php', array_merge($csatBaseVars, [
                'canManage'         => false,
                'canManageSettings' => false,
                'activeTab'         => 'settings',
            ]));
            $this->assert(!str_contains($csatRevisorHtml, 'action="/admin/csat/settings"'), 'Revisor erhält kein CSAT-Einstellungsformular (fail-closed)');
            $this->assert(!str_contains($csatRevisorHtml, '/admin/csat?tab=settings'), 'Revisor sieht keinen Einstellungs-Tab in /admin/csat');

            // 3. Beschaffungs-Konfiguration: Admin sieht Compliance-PDF-Tab & Formular
            $_SESSION = [
                'user_id'     => 1,
                'role_slug'   => 'admin',
                'base_role'   => 'admin',
                'permissions' => ['procurement.blueprint.manage', 'system.settings'],
                'csrf_token'  => 'test-token',
            ];
            $bpVars = [
                'blueprints'             => [],
                'activeTab'              => 'pdf',
                'canManagePdf'           => true,
                'procurementPdfSettings' => [
                    'document_title'    => 'Test-Dossier',
                    'document_subtitle' => 'Test-Untertitel',
                    'footer_text'       => 'Footer {request_number}',
                ],
            ];
            $bpAdminPdfHtml = $this->renderView('views/admin/procurement_blueprints/index.php', $bpVars);
            $this->assert(str_contains($bpAdminPdfHtml, 'action="/admin/settings/procurement-pdf"'), 'Admin sieht Compliance-PDF-Formular in /admin/app-procurement/blueprints?tab=pdf');
            $this->assert(str_contains($bpAdminPdfHtml, 'value="Test-Dossier"'), 'Gespeicherter PDF-Titel wird im Tab vorausgefüllt');

            // 4. Beschaffungs-Konfiguration: Revisor sieht kein Compliance-PDF-Formular (fail-closed)
            $_SESSION = [
                'user_id'     => 9,
                'role_slug'   => 'revisor',
                'base_role'   => 'revisor',
                'permissions' => ['audit.view'],
                'csrf_token'  => 'test-token',
            ];
            $bpRevisorHtml = $this->renderView('views/admin/procurement_blueprints/index.php', array_merge($bpVars, [
                'canManagePdf' => false,
            ]));
            $this->assert(!str_contains($bpRevisorHtml, 'action="/admin/settings/procurement-pdf"'), 'Revisor erhält kein Compliance-PDF-Formular (fail-closed)');
            $this->assert(!str_contains($bpRevisorHtml, '/admin/app-procurement/blueprints?tab=pdf'), 'Revisor sieht keinen Compliance-PDF-Tab');
        } finally {
            $_SESSION = $prevSession;
        }
    }

    private function testRoutesAndMaintenanceMiddlewareCompatibility(): void
    {
        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assert(str_contains($routes, "\$router->get('/admin/settings/platform', [SystemSettingsController::class, 'platform']"), 'Route GET /admin/settings/platform ist registriert');
        $this->assert(str_contains($routes, "\$router->get('/admin/settings/system', [SystemSettingsController::class, 'system']"), 'Route GET /admin/settings/system ist registriert');
        $this->assert(str_contains($routes, "\$router->get('/admin/transitions', [SystemSettingsController::class, 'transitions']"), 'Route GET /admin/transitions ist registriert');

        // MaintenanceModeMiddleware erlaubt Admins / system.settings-Inhabern Zugriff auf /admin/settings/platform & /admin/settings/system,
        // sperrt aber Unauthentifizierte und Nicht-Admins (inkl. /admin/settings/positions) konsequent (SA-AUD-L06).
        $tmpFlag = sys_get_temp_dir() . '/sa_f099_maint_' . uniqid() . '.flag';
        file_put_contents($tmpFlag, json_encode(['active' => true]));
        $prevSession = $_SESSION ?? [];
        try {
            $mw = new MaintenanceModeMiddleware($tmpFlag);

            $_SESSION = ['user_id' => 1, 'role_slug' => 'admin', 'permissions' => ['system.settings']];
            foreach (['/admin/settings/platform', '/admin/settings/system'] as $path) {
                $_SERVER['REQUEST_METHOD'] = 'GET';
                $_SERVER['REQUEST_URI']    = $path;
                $this->assert($mw->isAllowed(new Request()), "MaintenanceModeMiddleware erlaubt Admin {$path} während Wartung");
            }

            $_SESSION = ['user_id' => 5, 'role_slug' => 'agent', 'permissions' => ['org.positions.manage']];
            foreach (['/admin/settings/platform', '/admin/settings/system', '/admin/settings/positions'] as $path) {
                $_SERVER['REQUEST_METHOD'] = 'GET';
                $_SERVER['REQUEST_URI']    = $path;
                $this->assert(!$mw->isAllowed(new Request()), "MaintenanceModeMiddleware blockiert Nicht-Admin auf {$path} während Wartung");
            }
        } finally {
            @unlink($tmpFlag);
            $_SESSION = $prevSession;
        }
    }

    /**
     * @param list<NavigationGroupDto> $groups
     */
    private function findGroup(array $groups, string $id): ?NavigationGroupDto
    {
        foreach ($groups as $g) {
            if ($g->id === $id) {
                return $g;
            }
        }
        return null;
    }

    private function isItemActive(NavigationGroupDto $group, string $href): bool
    {
        foreach ($group->items as $item) {
            if ($item->href === $href) {
                return $item->isActive;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderView(string $relPath, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require $this->rootDir . '/' . $relPath;
        return (string) ob_get_clean();
    }
}
