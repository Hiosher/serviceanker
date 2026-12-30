<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\DashboardController;
use App\Core\Autoloader;
use App\Core\Session;
use App\DTOs\Approval\ApprovalHubSummaryDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\Navigation\NavigationItemDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\LicenseModel;
use App\Models\ConfigurationItem;
use App\Models\ServiceIncidentBroadcast;
use App\Models\SoftwareLicense;
use App\Repositories\CmdbRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\AssetLabelService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use App\Services\VulnerabilityAccessService;
use DateTimeImmutable;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));
require_once __DIR__ . '/VulnerabilityTestHarness.php';

/**
 * Regressionstests für F-092: Rollenadaptive Startseite, Zentraler Genehmigungs-Hub,
 * Asset-Manager-Berechtigungsausbau (Migration 086), Revisor-Erkennung sowie
 * Phase-0-/Phase-1-Usability- und RBAC-Parität.
 */
final class RoleAdaptiveDashboardAndUxParityTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testMigration086AndAssetManagerParity();
        $this->testSessionAndViewRevisorHelperParity();
        $this->testDashboardRoleProfileResolution();
        $this->testApprovalHubSummaryDtoCounts();
        $this->testNavigationServiceRoleAndApprovalHubParity();
        $this->testAssetLabelDynamicQrViewBoxAndUtf8Name();
        $this->testSoftwareLicenseExpiryAndComplianceStatus();
        $this->testServiceIncidentBroadcastPublicFlagDefaultAndOverride();
        $this->testVulnerabilityAccessServiceApproverNonConfidentialScope();
        $this->testPhase0AndPhase1ViewAndControllerRegressions();

        echo "[OK] RoleAdaptiveDashboardAndUxParityTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testMigration086AndAssetManagerParity(): void
    {
        $migrationPaths = [
            $this->rootDir . '/database/migrations/086_expand_asset_manager_role_permissions.sql',
            $this->rootDir . '/database/migrations/mysql/086_expand_asset_manager_role_permissions.sql',
            $this->rootDir . '/database/migrations/pgsql/086_expand_asset_manager_role_permissions.sql',
            $this->rootDir . '/database/migrations/sqlsrv/086_expand_asset_manager_role_permissions.sql',
        ];

        $requiredSlugs = [
            'cmdb.baseline_manage',
            'cmdb.drift_view',
            'cmdb.drift_manage',
            'contract.create',
            'license.assign',
            'asset.dispose',
            'data.cmdb.import',
            'data.cmdb.export',
            'procurement.transition',
            'ticket.create',
        ];

        foreach ($migrationPaths as $path) {
            $this->assert(file_exists($path), "Migration 086 existiert unter {$path}");
            $sql = (string) file_get_contents($path);
            foreach ($requiredSlugs as $slug) {
                $this->assert(
                    str_contains($sql, "'{$slug}'"),
                    "Migration {$path} enthält asset_manager-Slug '{$slug}'"
                );
            }
        }

        $seeder = (string) file_get_contents($this->rootDir . '/database/seeds/DatabaseSeeder.php');
        foreach ($requiredSlugs as $slug) {
            $this->assert(
                str_contains($seeder, "'{$slug}'"),
                "DatabaseSeeder.php enthält erweiterten asset_manager-Slug '{$slug}'"
            );
        }

        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assert(
            str_contains($routes, 'can:cmdb.manage,ticket.work'),
            'routes.php öffnet CMDB-Schreibrouten für asset_manager (can:cmdb.manage,ticket.work)'
        );
        $this->assert(
            str_contains($routes, '/api/cmdb/{id}/attributes') && str_contains($routes, 'can:cmdb.view,ticket.work,ticket.create'),
            'routes.php erlaubt /api/cmdb/{id}/attributes für Melder im Service-Katalog'
        );
        $this->assert(
            str_contains($routes, "'/reports'") && str_contains($routes, 'can:report.view'),
            'routes.php prüft /reports über can:report.view statt pauschal audit.view'
        );
    }

    private function testSessionAndViewRevisorHelperParity(): void
    {
        $prevSession = $_SESSION ?? [];

        $_SESSION = ['role_slug' => 'revisor', 'base_role' => 'revisor'];
        $this->assert(Session::isReadOnlyRevisor() === true, 'Systemrolle revisor wird als Read-Only-Revisor erkannt');
        $this->assert(\is_revisor() === true, 'View-Helper is_revisor() erkennt Systemrolle revisor');

        $_SESSION = ['role_slug' => 'ext_iso_auditor', 'base_role' => 'revisor'];
        $this->assert(Session::isReadOnlyRevisor() === true, 'Custom-Rolle mit base_role=revisor wird als Read-Only-Revisor erkannt');
        $this->assert(\is_revisor() === true, 'View-Helper is_revisor() erkennt Custom-Rolle mit base_role=revisor');

        $_SESSION = ['role_slug' => 'agent', 'base_role' => 'agent'];
        $this->assert(Session::isReadOnlyRevisor() === false, 'Agent ist kein Read-Only-Revisor');
        $this->assert(\is_revisor() === false, 'View-Helper is_revisor() ist false für Agent');

        $_SESSION = ['role_slug' => 'admin', 'base_role' => 'admin'];
        $this->assert(Session::isReadOnlyRevisor() === false, 'Admin ist kein Read-Only-Revisor');

        $_SESSION = $prevSession;
    }

    private function testDashboardRoleProfileResolution(): void
    {
        $this->assert(
            DashboardController::resolveRoleProfile('requester', 'requester', false) === 'requester',
            'Requester -> requester'
        );
        $this->assert(
            DashboardController::resolveRoleProfile('agent', 'agent', false) === 'agent',
            'Agent -> agent'
        );
        $this->assert(
            DashboardController::resolveRoleProfile('teamlead', 'teamlead', false) === 'teamlead',
            'Teamlead -> teamlead'
        );
        $this->assert(
            DashboardController::resolveRoleProfile('approver', 'approver', false) === 'approver',
            'Approver -> approver'
        );
        $this->assert(
            DashboardController::resolveRoleProfile('asset_manager', 'asset_manager', false) === 'asset_manager',
            'Asset Manager -> asset_manager'
        );
        $this->assert(
            DashboardController::resolveRoleProfile('admin', 'admin', false) === 'admin',
            'System-Admin (role_slug=admin) -> admin'
        );
        $this->assert(
            DashboardController::resolveRoleProfile('revisor', 'revisor', true) === 'revisor',
            'Revisor -> revisor'
        );
        $this->assert(
            DashboardController::resolveRoleProfile('ext_auditor', 'revisor', false) === 'revisor',
            'Custom-Revisor (base_role=revisor) -> revisor'
        );
        $this->assert(
            DashboardController::resolveRoleProfile('custom_org_admin', 'admin', false) === 'teamlead',
            'Custom-Rolle mit base_role=admin erhält NICHT das System-Admin-Profil (fail-safe -> teamlead)'
        );
    }

    private function testApprovalHubSummaryDtoCounts(): void
    {
        $empty = new ApprovalHubSummaryDto();
        $this->assert($empty->totalCount() === 0, 'Leerer ApprovalHubSummaryDto hat totalCount=0');
        $this->assert($empty->isEmpty() === true, 'Leerer ApprovalHubSummaryDto ist isEmpty=true');
        $this->assert($empty->counts()['total'] === 0, 'counts()[total] ist 0');

        $populated = new ApprovalHubSummaryDto(
            ticketApprovals: ['t1', 't2'],
            changeApprovals: ['c1'],
            procurementRequests: ['p1', 'p2', 'p3'],
            vulnerabilityExceptions: ['v1'],
            irmCampaigns: ['i1', 'i2'],
        );
        $counts = $populated->counts();
        $this->assert($populated->totalCount() === 9, 'ApprovalHubSummaryDto summiert alle 5 Domänen korrekt (9)');
        $this->assert($populated->isEmpty() === false, 'Befüllter ApprovalHubSummaryDto ist nicht leer');
        $this->assert($counts['tickets'] === 2 && $counts['changes'] === 1 && $counts['procurement'] === 3 && $counts['vulnerabilities'] === 1 && $counts['irm'] === 2, 'Einzelzähler je Genehmigungsdomäne stimmen');
    }

    private function testNavigationServiceRoleAndApprovalHubParity(): void
    {
        $envBackup = [
            'MODULE_TICKETING_ENABLED'            => $_ENV['MODULE_TICKETING_ENABLED'] ?? null,
            'MODULE_SELF_SERVICE_ORDERS_ENABLED'  => $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED'] ?? null,
            'MODULE_REPORTING_CSAT_ENABLED'       => $_ENV['MODULE_REPORTING_CSAT_ENABLED'] ?? null,
            'MODULE_CMDB_ENABLED'                 => $_ENV['MODULE_CMDB_ENABLED'] ?? null,
            'MODULE_APP_PROCUREMENT_ENABLED'      => $_ENV['MODULE_APP_PROCUREMENT_ENABLED'] ?? null,
            'MODULE_CHANGE_MANAGEMENT_ENABLED'    => $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] ?? null,
            'MODULE_PROBLEM_MANAGEMENT_ENABLED'   => $_ENV['MODULE_PROBLEM_MANAGEMENT_ENABLED'] ?? null,
        ];

        try {
            $_ENV['MODULE_TICKETING_ENABLED']           = 'true';
            $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED'] = 'true';
            $_ENV['MODULE_REPORTING_CSAT_ENABLED']      = 'true';
            $_ENV['MODULE_CMDB_ENABLED']                = 'true';
            $_ENV['MODULE_APP_PROCUREMENT_ENABLED']     = 'true';
            $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED']   = 'true';
            $_ENV['MODULE_PROBLEM_MANAGEMENT_ENABLED']  = 'true';
            ModuleManagementService::clearCache();

            // 1. Approver bei aktivem Ticketing: sieht /orders?tab=approvals in overview, aber KEINE orders-Gruppe
            $approverNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => in_array($perm, ['approval.decide', 'ticket.view.own'], true)
            );
            $approverGroups = $approverNav->buildForContext(new NavigationContextDto('/orders', 'tab=approvals', 'approver', 10, false));
            $approverMap = [];
            foreach ($approverGroups as $g) {
                $approverMap[$g->id] = $g;
            }
            $this->assert(!isset($approverMap['orders']), 'orders-Gruppe bleibt bei aktivem Ticketing ausgeblendet (F-054)');
            $this->assert(isset($approverMap['overview']), 'overview-Gruppe existiert für Approver');
            $overviewHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $approverMap['overview']->items);
            $this->assert(in_array('/orders?tab=approvals', $overviewHrefs, true), 'Approver sieht „Meine Genehmigungen“ (/orders?tab=approvals) in overview');

            // 2. Teamlead (report.view + csat.view, OHNE audit.view) sieht reporting-revision mit /reports & /admin/csat, aber ohne /revisor oder /audit
            $teamleadNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => in_array($perm, ['report.view', 'csat.view', 'cmdb.external.sync'], true)
            );
            $teamleadGroups = $teamleadNav->buildForContext(new NavigationContextDto('/reports', '', 'teamlead', 11, false));
            $teamleadMap = [];
            foreach ($teamleadGroups as $g) {
                $teamleadMap[$g->id] = $g;
            }
            $this->assert(isset($teamleadMap['reporting-revision']), 'Teamlead sieht reporting-revision ohne audit.view');
            $repHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $teamleadMap['reporting-revision']->items);
            $this->assert(in_array('/reports', $repHrefs, true), 'Teamlead sieht /reports');
            $this->assert(in_array('/admin/csat', $repHrefs, true), 'Teamlead sieht /admin/csat');
            $this->assert(!in_array('/revisor', $repHrefs, true), 'Teamlead ohne audit.view sieht /revisor nicht');
            $this->assert(!in_array('/audit', $repHrefs, true), 'Teamlead ohne audit.view sieht /audit nicht');
            $cmdbTeamleadHrefs = isset($teamleadMap['cmdb'])
                ? array_map(static fn (NavigationItemDto $i): string => $i->href, $teamleadMap['cmdb']->items)
                : [];
            $this->assert(in_array('/admin/cmdb/external', $cmdbTeamleadHrefs, true), 'cmdb.external.sync zeigt /admin/cmdb/external in CMDB-Gruppe');

            // 3. Revisor (Custom-Revisor via isReadOnlyRevisor=true): keine Schreib- oder Import-Einstiege
            $revisorNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => true
            );
            $revisorGroups = $revisorNav->buildForContext(new NavigationContextDto('/revisor', '', 'ext_auditor', 12, true));
            $allRevisorHrefs = [];
            foreach ($revisorGroups as $g) {
                foreach ($g->items as $item) {
                    $allRevisorHrefs[] = $item->href;
                }
            }
            $this->assert(!in_array('/data/import', $allRevisorHrefs, true), 'Revisor sieht /data/import nicht');
            $this->assert(!in_array('/changes/create', $allRevisorHrefs, true), 'Revisor sieht /changes/create nicht');
            $this->assert(!in_array('/problems/create', $allRevisorHrefs, true), 'Revisor sieht /problems/create nicht');
            $this->assert(!in_array('/app-procurement/create', $allRevisorHrefs, true), 'Revisor sieht /app-procurement/create nicht');
            $this->assert(!in_array('/orders?tab=approvals', $allRevisorHrefs, true), 'Revisor sieht /orders?tab=approvals nicht');

            // 4. Asset Manager / Procurement Reporting Links
            $assetNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => in_array($perm, ['cmdb.view', 'cmdb.manage', 'procurement.view', 'procurement.reporting'], true)
            );
            $assetGroups = $assetNav->buildForContext(new NavigationContextDto('/cmdb', '', 'asset_manager', 13, false));
            $assetMap = [];
            foreach ($assetGroups as $g) {
                $assetMap[$g->id] = $g;
            }
            $cmdbHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $assetMap['cmdb']->items);
            $this->assert(in_array('/admin/cmdb/api-keys', $cmdbHrefs, true), 'cmdb.manage zeigt /admin/cmdb/api-keys in CMDB-Gruppe');
            $procHrefs = array_map(static fn (NavigationItemDto $i): string => $i->href, $assetMap['app-procurement']->items);
            $this->assert(in_array('/app-procurement/reporting', $procHrefs, true), 'procurement.reporting zeigt /app-procurement/reporting in Beschaffungsgruppe');

            // 5. Approver ohne Manage/Triage/Admin-Rechte sieht weder Scanner-Import/Shadow-IT noch die Admin-Gruppe service-config
            $_ENV['MODULE_VULNERABILITY_MANAGEMENT_ENABLED'] = 'true';
            ModuleManagementService::clearCache();
            $approverCleanNav = new NavigationService(
                permissionChecker: static fn (string $perm): bool => in_array($perm, ['vulnerability.view', 'vulnerability.exception.approve', 'category.view', 'approval.decide'], true)
            );
            $approverCleanGroups = $approverCleanNav->buildForContext(new NavigationContextDto('/vulnerabilities/exceptions', '', 'approver', 14, false));
            $approverCleanMap = [];
            foreach ($approverCleanGroups as $g) {
                $approverCleanMap[$g->id] = $g;
            }
            $this->assert(!isset($approverCleanMap['service-config']), 'Approver mit reinem category.view sieht die Admin-Gruppe service-config nicht');
            $vulnHrefs = isset($approverCleanMap['vulnerabilities'])
                ? array_map(static fn (NavigationItemDto $i): string => $i->href, $approverCleanMap['vulnerabilities']->items)
                : [];
            $this->assert(in_array('/vulnerabilities/exceptions', $vulnHrefs, true), 'Approver sieht /vulnerabilities/exceptions');
            $this->assert(!in_array('/vulnerabilities/imports', $vulnHrefs, true), 'Approver ohne Manage-Recht sieht /vulnerabilities/imports nicht');
            $this->assert(!in_array('/vulnerabilities/shadow-it', $vulnHrefs, true), 'Approver ohne Manage/Triage-Recht sieht /vulnerabilities/shadow-it nicht');
            unset($_ENV['MODULE_VULNERABILITY_MANAGEMENT_ENABLED']);
        } finally {
            foreach ($envBackup as $k => $v) {
                if ($v === null) {
                    unset($_ENV[$k]);
                } else {
                    $_ENV[$k] = $v;
                }
            }
            ModuleManagementService::clearCache();
        }
    }

    private function testAssetLabelDynamicQrViewBoxAndUtf8Name(): void
    {
        $now = new DateTimeImmutable('2026-12-21T08:00:00Z');
        $ci = new ConfigurationItem(
            id: 42,
            ciNumber: 'CI-2026-0042',
            name: 'Überlangen-Arbeitsplatz-München-Östlich-01',
            type: CiType::WORKSTATION,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            ownerName: null,
            location: 'München',
            ipAddress: null,
            attributes: null,
            createdAt: $now,
            updatedAt: $now,
            assetTag: 'AT-MUC-2026-LONG-TAG-0042',
        );

        $service = new AssetLabelService();
        $longBaseUrl = 'https://serviceanker.enterprise-organization.internal.example.org';
        $svg = $service->generateAssetLabelSvg($ci, $longBaseUrl);

        $this->assert(str_contains($svg, '<svg'), 'Asset-Label ist gültiges SVG');
        $this->assert(
            !str_contains($svg, 'width="96" height="96" viewBox="0 0 96 96"'),
            'QR-Container nutzt dynamische viewBox statt starrer 0 0 96 96 bei URLs > 50 Zeichen'
        );
        $this->assert(
            preg_match('/width="96" height="96" viewBox="0 0 (\d+) \1"/', $svg, $m) === 1 && (int) $m[1] > 96,
            'Dynamische QR-viewBox überschreitet 96px sauber für QR-Version >= 4'
        );
        $this->assert(
            preg_match('//u', $svg) === 1 && str_contains($svg, 'Überlangen-Arbeitspla...'),
            'UTF-8-Umlautnamen werden ohne Byte-Bruch gekürzt'
        );
    }

    private function testSoftwareLicenseExpiryAndComplianceStatus(): void
    {
        $ref = new DateTimeImmutable('2026-06-15T12:00:00Z');
        $make = static fn (int $total, int $assigned, ?string $expiry): SoftwareLicense => new SoftwareLicense(
            id: 1,
            name: 'Test License',
            publisher: 'Vendor',
            licenseModel: LicenseModel::NAMED_USER,
            totalQuantity: $total,
            contractId: null,
            expiryDate: $expiry !== null ? new DateTimeImmutable($expiry) : null,
            createdAt: $ref,
            updatedAt: $ref,
            assignedCount: $assigned,
        );

        $expired = $make(10, 5, '2026-06-01');
        $this->assert($expired->isExpired($ref) === true, 'Abgelaufene Lizenz wird als isExpired=true erkannt');
        $this->assert($expired->isExpiringSoon(30, $ref) === false, 'Bereits abgelaufene Lizenz ist nicht isExpiringSoon');
        $this->assert($expired->getComplianceStatus($ref) === 'expired', 'Abgelaufene Lizenz hat Status expired');

        $expiringSoon = $make(10, 2, '2026-07-01');
        $this->assert($expiringSoon->isExpired($ref) === false, 'In 16 Tagen ablaufende Lizenz ist noch nicht abgelaufen');
        $this->assert($expiringSoon->isExpiringSoon(30, $ref) === true, 'In 16 Tagen ablaufende Lizenz ist isExpiringSoon=true');
        $this->assert($expiringSoon->getComplianceStatus($ref) === 'warning', 'Bald ablaufende Lizenz hat Status warning');

        $overbooked = $make(10, 12, '2027-01-01');
        $this->assert($overbooked->isOverbooked() === true, 'Überbuchte Lizenz wird erkannt');
        $this->assert($overbooked->getComplianceStatus($ref) === 'underlicensed', 'Überbuchte Lizenz hat Status underlicensed');

        $compliant = $make(10, 4, '2027-01-01');
        $this->assert($compliant->getComplianceStatus($ref) === 'compliant', 'Reguläre Lizenz hat Status compliant');
    }

    private function testServiceIncidentBroadcastPublicFlagDefaultAndOverride(): void
    {
        $now = new DateTimeImmutable('2026-12-21T08:00:00Z');
        $publicBroadcast = new ServiceIncidentBroadcast(
            id: 1,
            serviceId: 1,
            title: 'Öffentliche Wartung',
            message: 'Details',
            severity: \App\Enums\BroadcastSeverity::INFO,
            status: \App\Enums\BroadcastStatus::INVESTIGATING,
            startTime: $now,
            endTime: null,
            pauseSla: false,
            showBannerInPortal: true,
            createdByUserId: 1,
            createdAt: $now,
            updatedAt: $now,
            isPublic: true,
        );
        $internalBroadcast = new ServiceIncidentBroadcast(
            id: 2,
            serviceId: 2,
            title: 'Interne Störung',
            message: 'Intern',
            severity: \App\Enums\BroadcastSeverity::CRITICAL,
            status: \App\Enums\BroadcastStatus::INVESTIGATING,
            startTime: $now,
            endTime: null,
            pauseSla: false,
            showBannerInPortal: true,
            createdByUserId: 1,
            createdAt: $now,
            updatedAt: $now,
            isPublic: false,
        );

        $this->assert($publicBroadcast->isPublic === true, 'Öffentlicher Broadcast hat isPublic=true');
        $this->assert($internalBroadcast->isPublic === false, 'Interner Broadcast hat isPublic=false');
    }

    private function testVulnerabilityAccessServiceApproverNonConfidentialScope(): void
    {
        $pdo = new VulnerabilityInMemoryPdo();
        $now = '2026-01-01 00:00:00';
        $pdo->seedRow('service_centers', ['id' => 1, 'name' => 'IT Betrieb', 'slug' => 'it', 'is_default' => 1, 'is_active' => 1, 'is_confidential' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('service_centers', ['id' => 2, 'name' => 'HR', 'slug' => 'hr', 'is_default' => 0, 'is_active' => 1, 'is_confidential' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $pdo->seedRow('service_centers', ['id' => 3, 'name' => 'SOC Confidential', 'slug' => 'soc', 'is_default' => 0, 'is_active' => 1, 'is_confidential' => 1, 'created_at' => $now, 'updated_at' => $now]);

        $access = new VulnerabilityAccessService(
            new ServiceCenterRepository($pdo),
            new CmdbRepository($pdo),
        );

        // Approver ohne service_center_users-Eintrag, aber mit vulnerability.exception.approve
        $allowed = $access->resolveAllowedServiceCenterIds(99, 'approver', ['vulnerability.exception.approve']);
        $this->assert(is_array($allowed), 'Approver erhält explizite Center-ID-Liste (nicht null)');
        $this->assert(in_array(1, $allowed, true) && in_array(2, $allowed, true), 'Approver darf nicht-vertrauliche Center (1, 2) für 4AP-Ausnahmen sehen');
        $this->assert(!in_array(3, $allowed, true), 'Vertrauliches Security-Service-Center (3) bleibt für Approver strikt isoliert');
    }

    private function testPhase0AndPhase1ViewAndControllerRegressions(): void
    {
        $dataCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/DataManagementController.php');
        $this->assert(str_contains($dataCtrl, '->getTemplate('), 'DataManagementController ruft getTemplate() auf');
        $this->assert(!str_contains($dataCtrl, 'getTemplateById('), 'DataManagementController enthält kein undefiniertes getTemplateById() mehr');

        $pwCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/PasswordResetController.php');
        $this->assert(!str_contains($pwCtrl, "'/forgot-password'"), 'PasswordResetController leitet nicht mehr auf das tote /forgot-password um');
        $this->assert(str_contains($pwCtrl, "'/password-reset'"), 'PasswordResetController leitet korrekt auf /password-reset um');

        $layout = (string) file_get_contents($this->rootDir . '/views/layouts/app.php');
        $this->assert(str_contains($layout, 'id="sidebar-mobile-toggle"'), 'Layout enthält mobilen Sidebar-Toggle #sidebar-mobile-toggle');
        $this->assert(str_contains($layout, 'is_revisor()'), 'Layout prüft Read-Only-Revisor über is_revisor()');

        $vulnRep = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/reports.php');
        $this->assert(substr_count($vulnRep, 'id="ovex_from"') === 1, 'views/vulnerabilities/reports.php enthält keine duplizierten VEX-Formular-IDs');

        $tplIdx = (string) file_get_contents($this->rootDir . '/views/admin/templates/index.php');
        $this->assert(!str_contains($tplIdx, '?type=change'), 'views/admin/templates/index.php verlinkt nicht mehr auf ?type=change');
        $this->assert(str_contains($tplIdx, '/admin/change-templates'), 'views/admin/templates/index.php verlinkt auf /admin/change-templates');

        $gdprView = (string) file_get_contents($this->rootDir . '/views/admin/gdpr.php');
        $this->assert(str_contains($gdprView, 'data-confirm='), 'DSGVO-Ausführung in views/admin/gdpr.php ist per data-confirm abgesichert');

        $ticketShow = (string) file_get_contents($this->rootDir . '/views/tickets/show.php');
        $this->assert(str_contains($ticketShow, 'data-collision-enabled='), 'Ticket-Detailansicht steuert Collision-Detection über data-collision-enabled');
        $this->assert(str_contains($ticketShow, 'is_revisor()'), 'Ticket-Detailansicht respektiert is_revisor()');

        $ordersView = (string) file_get_contents($this->rootDir . '/views/orders/index.php');
        $this->assert(!str_contains($ordersView, 'deadlineDate'), 'views/orders/index.php enthält kein fehlerhaftes ->deadlineDate mehr');
        $this->assert(!str_contains($ordersView, 'targetSystemName'), 'views/orders/index.php enthält kein fehlerhaftes ->targetSystemName mehr');

        $dashboardView = (string) file_get_contents($this->rootDir . '/views/dashboard/index.php');
        $this->assert(str_contains($dashboardView, 'dashboard-role-hero'), 'Startseite rendert das rollenadaptive Cockpit');
        $this->assert(!str_contains($dashboardView, 'DashboardController::'), 'Startseiten-View bleibt frei von direkten Controller-/Service-Aufrufen');

        // Vollständige Phase-1-Parität (Custom-Revisor, Admin-Guards, 4AP, No-JS-Prio, Approver-Kommentar)
        foreach ([
            'views/irm/certification_show.php',
            'views/data/templates_import.php',
            'views/data/templates_export.php',
            'views/contracts/index.php',
            'views/cmdb/health.php',
            'views/admin/sla_profiles.php',
            'views/admin/routing_rules.php',
            'views/admin/cmdb_api_keys.php',
            'views/admin/change_templates/index.php',
            'views/admin/procurement_blueprints/index.php',
        ] as $relView) {
            $src = (string) file_get_contents($this->rootDir . '/' . $relView);
            $this->assert(str_contains($src, 'is_revisor()'), "{$relView} nutzt zentrales is_revisor()");
            $this->assert(!str_contains($src, "Session::get('role_slug') !== 'revisor'"), "{$relView} nutzt keine rohe role_slug-Revisor-Prüfung mehr");
        }

        $procShow = (string) file_get_contents($this->rootDir . '/views/procurement/show.php');
        $this->assert(!str_contains($procShow, 'id="adhoc_assignee_value" value="revisor"'), 'Ad-hoc-Gate-Dialog setzt nicht mehr die schreibgeschützte Rolle revisor als Default');

        $vulnCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/VulnerabilityController.php');
        $this->assert(!str_contains($vulnCtrl, "\$roleSlug !== 'revisor'") && !str_contains($vulnCtrl, "\$roleSlug === 'revisor'"), 'VulnerabilityController prüft Revisor durchgängig über Session::isReadOnlyRevisor()');

        $mailCtrl = (string) file_get_contents($this->rootDir . '/app/Controllers/Admin/MailAdministrationController.php');
        $this->assert(str_contains($mailCtrl, "\$defaultTab = 'queue';"), 'MailAdministrationController landet für Teamlead (mail_monitor.view) direkt im Queue-Monitor');

        $vulnExc = (string) file_get_contents($this->rootDir . '/views/vulnerabilities/exceptions.php');
        $this->assert(str_contains($vulnExc, 'vulnerabilities.exceptions.badge_self_locked'), 'views/vulnerabilities/exceptions.php visualisiert die 4AP-Selbstsperre verständlich');

        $rolePerms = (string) file_get_contents($this->rootDir . '/views/admin/role_permissions.php');
        $roleDc    = (string) file_get_contents($this->rootDir . '/views/admin/role_dual_control.php');
        $rolesView = (string) file_get_contents($this->rootDir . '/views/admin/roles.php');
        $this->assert(str_contains($rolePerms, "'vulnerability'") && str_contains($roleDc, "'vulnerability'"), 'Rollen- und 4AP-Matrizen lokalisieren das Modul vulnerability');
        $this->assert(str_contains($rolesView, 'admin.roles.pending.confirm_approve'), '4AP-Freigaben in views/admin/roles.php sind per data-confirm abgesichert');

        $incCreate = (string) file_get_contents($this->rootDir . '/views/tickets/create_incident.php');
        $this->assert(str_contains($incCreate, 'id="impact" name="impact"') && str_contains($incCreate, 'id="urgency" name="urgency"'), 'create_incident.php erfasst Auswirkung und Dringlichkeit direkt über objektive Fragen ohne No-JS-Downgrade');

        $ticketService = (string) file_get_contents($this->rootDir . '/app/Services/TicketService.php');
        $this->assert(str_contains($ticketService, '$isActiveApprover') && str_contains($ticketShow, '|| $isActiveApprover'), 'Aktive Genehmiger dürfen interne Rückfragen am Ticket kommentieren');
    }
}
