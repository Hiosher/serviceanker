<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\SystemSettingsController;
use App\Controllers\DocumentationController;
use App\Core\Autoloader;
use App\Core\SystemClock;
use App\Core\View;
use App\DTOs\Documentation\SaveDocumentationVisibilityDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\SystemModule;
use App\Repositories\AuditLogRepository;
use App\Repositories\ModuleRepository;
use App\Services\AuditLoggerService;
use App\Services\DocumentationVisibilityService;
use App\Services\ModuleManagementService;
use DateTimeImmutable;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Unit- und Integrationstests für F-067: Konfigurierbare Sichtbarkeit der Benutzer-Handbücher.
 */
final class DocumentationVisibilityServiceTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testDefaultVisibilityAndCatalogCount();
        $this->testChangelogRoleAccessAndFooterResolution();
        $this->testHideModuleAndMasterDocsPersistsAndAudits();
        $this->testDisabledModuleActsAsUpperBound();
        $this->testZeroVisibleDocsForRequester();
        $this->testUserManualFilteringRespectsAdminVisibility();
        $this->testWiringInRoutesControllersAndViews();

        echo "[OK] DocumentationVisibilityServiceTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    /**
     * @return array{0: ModuleRepository, 1: \ArrayObject<int, RecordAuditLogDto>, 2: ModuleManagementService, 3: DocumentationVisibilityService}
     */
    private function createStack(): array
    {
        ModuleManagementService::clearCache();
        DocumentationVisibilityService::clearCache();

        $store = new \ArrayObject();
        $repo = new class($store) extends ModuleRepository {
            /** @var \ArrayObject<string, string> */
            private \ArrayObject $store;

            /** @param \ArrayObject<string, string> $store */
            public function __construct(\ArrayObject $store)
            {
                $this->store = $store;
            }

            public function getModuleSetting(string $moduleKey): ?string
            {
                $key = str_contains($moduleKey, '.') ? $moduleKey : 'module.' . $moduleKey . '.enabled';
                return isset($this->store[$key]) ? (string) $this->store[$key] : null;
            }

            public function setModuleSetting(string $moduleKey, bool $enabled, DateTimeImmutable $nowUtc): void
            {
                $key = str_contains($moduleKey, '.') ? $moduleKey : 'module.' . $moduleKey . '.enabled';
                $this->store[$key] = $enabled ? '1' : '0';
            }

            public function getRawSetting(string $settingKey): ?string
            {
                return isset($this->store[$settingKey]) ? (string) $this->store[$settingKey] : null;
            }

            public function setRawSetting(string $settingKey, string $value, DateTimeImmutable $nowUtc): void
            {
                $this->store[$settingKey] = $value;
            }
        };

        /** @var \ArrayObject<int, RecordAuditLogDto> $auditLogs */
        $auditLogs = new \ArrayObject();
        $auditRepo = new class($auditLogs) extends AuditLogRepository {
            /** @var \ArrayObject<int, RecordAuditLogDto> */
            private \ArrayObject $logs;

            /** @param \ArrayObject<int, RecordAuditLogDto> $logs */
            public function __construct(\ArrayObject $logs)
            {
                $this->logs = $logs;
            }

            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->logs->append($dto);
                return $this->logs->count();
            }
        };

        $clock         = new SystemClock();
        $auditLogger   = new AuditLoggerService($auditRepo, $clock);
        $moduleService = new ModuleManagementService(null, $repo, $auditLogger, $clock);
        $visService    = new DocumentationVisibilityService(null, $repo, $moduleService, $auditLogger, $clock);

        // Alle Module für deterministische Tests aktivieren (inkl. SCIM)
        $now = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach (SystemModule::cases() as $mod) {
            $repo->setModuleSetting($mod->value, true, $now);
        }
        ModuleManagementService::clearCache();

        return [$repo, $auditLogs, $moduleService, $visService];
    }

    private function assert(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
        $this->assertions++;
    }

    private function testDefaultVisibilityAndCatalogCount(): void
    {
        [, , , $service] = $this->createStack();

        $items = $service->getConfigurableItems();
        $this->assert(count($items) === 25, 'Erwartet 25 konfigurierbare Anwender-Dokumente (4 Master + 4 Rollen + 17 Module), erhalten: ' . count($items));

        $changelogItem = null;
        $roadmapItem = null;
        foreach ($items as $item) {
            $this->assert($item->adminEnabled === true, "Default adminEnabled für {$item->path} muss true sein.");
            $this->assert($item->effectiveVisible === true, "Default effectiveVisible für {$item->path} muss true sein.");
            if ($item->path === 'CHANGELOG.md') {
                $changelogItem = $item;
            } elseif ($item->path === 'roadmap.md') {
                $roadmapItem = $item;
            }
        }

        $this->assert($changelogItem !== null && $changelogItem->displayPath() === 'CHANGELOG.md', 'CHANGELOG.md zeigt Root-Anzeigepfad ohne docs/-Präfix.');
        $this->assert($roadmapItem !== null && $roadmapItem->displayPath() === 'docs/roadmap.md', 'roadmap.md zeigt weiterhin docs/roadmap.md an.');

        $this->assert($service->isModuleUserManualVisible(SystemModule::IRM) === true, 'IRM-Handbuch muss standardmäßig sichtbar sein.');
        $this->assert($service->hasAnyVisibleDocsForRole('requester') === true, 'Requester muss standardmäßig sichtbare Dokumente haben.');
    }

    private function testChangelogRoleAccessAndFooterResolution(): void
    {
        [, , , $service] = $this->createStack();

        // Melder haben keinen Zugriff auf CHANGELOG.md (analog roadmap.md)
        $this->assert($service->canRoleAccessDoc('CHANGELOG.md', 'requester', false) === false, 'Requester darf CHANGELOG.md nicht sehen.');
        $this->assert(
            View::resolveFooterChangelogUrl('requester', false, $this->rootDir . '/docs', $service) === null,
            'Footer verlinkt Changelog für Requester nicht.'
        );

        // Interne Rollen (Bearbeiter, Teamlead, Genehmiger, Asset Manager, Revisor, Admin) erhalten Zugriff & Footer-Link
        foreach (['agent', 'teamlead', 'approver', 'asset_manager', 'revisor', 'admin'] as $internalRole) {
            $this->assert(
                $service->canRoleAccessDoc('CHANGELOG.md', $internalRole, false) === true,
                "Rolle '{$internalRole}' muss standardmäßig Zugriff auf CHANGELOG.md haben."
            );
            $this->assert(
                View::resolveFooterChangelogUrl($internalRole, false, $this->rootDir . '/docs', $service) === '/documentation?doc=CHANGELOG.md',
                "Footer verlinkt Changelog für '{$internalRole}' auf /documentation?doc=CHANGELOG.md."
            );
        }

        // Blendet ein Admin CHANGELOG.md über die Sichtbarkeitssteuerung aus, entfällt der Link für Nicht-Admins/Nicht-Revisoren
        $visibilityMap = [];
        foreach ($service->getConfigurableDefinitions() as $def) {
            $visibilityMap[$def['path']] = true;
        }
        $visibilityMap['CHANGELOG.md'] = false;
        $service->saveVisibility(new SaveDocumentationVisibilityDto(
            visibilityMap: $visibilityMap,
            actorUserId:   1,
        ));

        $this->assert($service->canRoleAccessDoc('CHANGELOG.md', 'agent', false) === false, 'Ausgeblendetes CHANGELOG.md ist für Agent gesperrt.');
        $this->assert(
            View::resolveFooterChangelogUrl('agent', false, $this->rootDir . '/docs', $service) === null,
            'Footer entfernt Changelog-Link für Agent bei Ausblendung.'
        );
        $this->assert($service->canRoleAccessDoc('CHANGELOG.md', 'revisor', false) === true, 'Revisor behält Zugriff auf CHANGELOG.md.');
        $this->assert($service->canRoleAccessDoc('CHANGELOG.md', 'admin', false) === true, 'Admin behält Zugriff auf CHANGELOG.md.');
        $this->assert(
            View::resolveFooterChangelogUrl('admin', false, $this->rootDir . '/docs', $service) === '/documentation?doc=CHANGELOG.md',
            'Admin behält Footer-Changelog-Link auch bei Benutzer-Ausblendung.'
        );

        // Fehlt CHANGELOG.md lokal (z. B. minimales Verzeichnis ohne Root-Datei), arbeitet resolveFooterChangelogUrl() fail-closed
        $tmpDir = sys_get_temp_dir() . '/sa_footer_missing_changelog_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/docs', 0777, true);
        try {
            $this->assert(
                View::resolveFooterChangelogUrl('admin', true, $tmpDir . '/docs', $service) === null,
                'Fehlende CHANGELOG.md ergibt null im Footer (fail-closed).'
            );
        } finally {
            @rmdir($tmpDir . '/docs');
            @rmdir($tmpDir);
        }
    }

    private function testHideModuleAndMasterDocsPersistsAndAudits(): void
    {
        [, $auditLogs, , $service] = $this->createStack();

        $visibilityMap = [];
        foreach ($service->getConfigurableDefinitions() as $def) {
            $visibilityMap[$def['path']] = true;
        }
        $visibilityMap['modules/user/04_irm.md'] = false;
        $visibilityMap['roadmap.md'] = false;

        $service->saveVisibility(new SaveDocumentationVisibilityDto(
            visibilityMap: $visibilityMap,
            actorUserId:   42,
            ipAddress:     '127.0.0.1',
            userAgent:     'UnitTest',
        ));

        $this->assert($service->isDocumentVisibleForUsers('modules/user/04_irm.md') === false, 'Ausgeblendetes IRM-Handbuch darf nicht sichtbar sein.');
        $this->assert($service->isModuleUserManualVisible(SystemModule::IRM) === false, 'isModuleUserManualVisible(IRM) muss false liefern.');
        $this->assert($service->isDocumentVisibleForUsers('roadmap.md') === false, 'Ausgeblendete roadmap.md darf nicht sichtbar sein.');
        $this->assert($service->isDocumentVisibleForUsers('USER_MANUAL.md') === true, 'USER_MANUAL.md muss weiterhin sichtbar sein.');

        $requesterDocs = $service->getAllowedDocsForRole('requester');
        $this->assert(is_array($requesterDocs) && !in_array('modules/user/04_irm.md', $requesterDocs, true), 'Requester darf ausgeblendetes IRM-Handbuch nicht sehen.');

        $agentDocs = $service->getAllowedDocsForRole('agent');
        $this->assert(is_array($agentDocs) && !in_array('modules/user/04_irm.md', $agentDocs, true), 'Agent darf ausgeblendetes IRM-Handbuch nicht sehen.');
        $this->assert(is_array($agentDocs) && !in_array('roadmap.md', $agentDocs, true), 'Agent darf ausgeblendete roadmap.md nicht sehen.');

        $adminDocs = $service->getAllowedDocsForRole('admin');
        $this->assert($adminDocs === null, 'Admin muss weiterhin uneingeschränkten Vollzugriff (null) haben.');

        $revisorDocs = $service->getAllowedDocsForRole('revisor');
        $this->assert(is_array($revisorDocs) && in_array('modules/user/04_irm.md', $revisorDocs, true), 'Revisor muss ausgeblendetes IRM-Handbuch weiterhin sehen.');
        $this->assert(is_array($revisorDocs) && in_array('roadmap.md', $revisorDocs, true), 'Revisor muss ausgeblendete roadmap.md weiterhin sehen.');

        $this->assert($auditLogs->count() === 1, 'Genau ein Audit-Log-Eintrag erwartet.');
        /** @var RecordAuditLogDto $log */
        $log = $auditLogs[0];
        $this->assert($log->action === 'documentation_visibility_updated', 'Audit-Log-Action muss documentation_visibility_updated sein.');
        $this->assert($log->actorUserId === 42, 'Audit-Log actorUserId muss 42 sein.');
        $this->assert(
            is_array($log->newValues['hidden_docs'] ?? null) && in_array('modules/user/04_irm.md', $log->newValues['hidden_docs'], true),
            'Audit-Log newValues muss ausgeblendetes IRM-Handbuch enthalten.'
        );
    }

    private function testDisabledModuleActsAsUpperBound(): void
    {
        [$repo, , , $service] = $this->createStack();

        $now = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $repo->setModuleSetting(SystemModule::CHANGE_MANAGEMENT->value, false, $now);
        ModuleManagementService::clearCache();

        $this->assert($service->isDocumentVisibleForUsers('modules/user/02_change_management.md') === false, 'Deaktiviertes Modul muss Handbuch automatisch ausblenden.');
        $this->assert($service->isModuleUserManualVisible(SystemModule::CHANGE_MANAGEMENT) === false, 'isModuleUserManualVisible(CHANGE_MANAGEMENT) muss false sein.');

        $items = $service->getConfigurableItems();
        $changeItem = null;
        foreach ($items as $item) {
            if ($item->path === 'modules/user/02_change_management.md') {
                $changeItem = $item;
                break;
            }
        }
        $this->assert($changeItem !== null, 'Change-Management-Handbuch muss im Katalog enthalten sein.');
        $this->assert($changeItem->adminEnabled === true, 'Admin-Schalter bleibt unverändert true.');
        $this->assert($changeItem->isModuleActive === false, 'isModuleActive muss false sein.');
        $this->assert($changeItem->effectiveVisible === false, 'effectiveVisible muss bei inaktivem Modul false sein.');
    }

    private function testZeroVisibleDocsForRequester(): void
    {
        [, , , $service] = $this->createStack();

        $visibilityMap = [];
        foreach ($service->getConfigurableDefinitions() as $def) {
            $visibilityMap[$def['path']] = false;
        }

        $service->saveVisibility(new SaveDocumentationVisibilityDto(
            visibilityMap: $visibilityMap,
            actorUserId:   1,
        ));

        $this->assert($service->getAllowedDocsForRole('requester') === [], 'Requester muss 0 sichtbare Dokumente erhalten.');
        $this->assert($service->hasAnyVisibleDocsForRole('requester') === false, 'hasAnyVisibleDocsForRole(requester) muss false liefern.');
        $this->assert($service->hasAnyVisibleDocsForRole('admin') === true, 'Admin behält Vollzugriff.');
        $this->assert($service->hasAnyVisibleDocsForRole('revisor') === true, 'Revisor behält Vollzugriff.');
    }

    private function testUserManualFilteringRespectsAdminVisibility(): void
    {
        [, , , $service] = $this->createStack();

        $visibilityMap = [];
        foreach ($service->getConfigurableDefinitions() as $def) {
            $visibilityMap[$def['path']] = true;
        }
        $visibilityMap['modules/user/04_irm.md'] = false;

        $service->saveVisibility(new SaveDocumentationVisibilityDto(
            visibilityMap: $visibilityMap,
            actorUserId:   1,
        ));

        $controller = new DocumentationController($service);
        $ref = new ReflectionClass(DocumentationController::class);
        $filterMethod = $ref->getMethod('filterUserManualByEnabledModules');
        $filterMethod->setAccessible(true);

        $rawManual = (string) file_get_contents($this->rootDir . '/docs/USER_MANUAL.md');
        $filtered  = (string) $filterMethod->invoke($controller, $rawManual);

        $this->assert(!str_contains($filtered, '### 2.10 Neue Berechtigungen beantragen (IRM)'), 'IRM-Kapitel 2.10 muss aus USER_MANUAL.md entfernt werden, wenn IRM-Handbuch ausgeblendet ist.');
        $this->assert(!str_contains($filtered, '### 4.3 Rezertifizierung von Berechtigungen (IRM Kampagnen)'), 'IRM-Kapitel 4.3 muss aus USER_MANUAL.md entfernt werden, wenn IRM-Handbuch ausgeblendet ist.');
        $this->assert(str_contains($filtered, '## 5. Enterprise Change Management (ECM)'), 'Sichtbare Module (Change Management) müssen in USER_MANUAL.md erhalten bleiben.');
    }

    private function testWiringInRoutesControllersAndViews(): void
    {
        $routes = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assert(str_contains($routes, '/admin/settings/documentation/visibility'), 'Route /admin/settings/documentation/visibility fehlt.');

        $ref = new ReflectionClass(SystemSettingsController::class);
        $this->assert($ref->hasMethod('saveDocumentationVisibility'), 'SystemSettingsController::saveDocumentationVisibility() fehlt.');

        $settingsView = (string) file_get_contents($this->rootDir . '/views/admin/settings/platform.php');
        $this->assert(str_contains($settingsView, '/admin/settings/documentation/visibility'), 'Formular für Handbuch-Sichtbarkeit in views/admin/settings/platform.php fehlt.');

        $sidebarView = (string) file_get_contents($this->rootDir . '/views/partials/sidebar.php');
        $this->assert(str_contains($sidebarView, 'has_visible_documentation()'), 'Sidebar muss has_visible_documentation() prüfen.');

        $kbView = (string) file_get_contents($this->rootDir . '/views/kb/index.php');
        $this->assert(str_contains($kbView, 'has_visible_documentation()'), 'KB-View muss has_visible_documentation() prüfen.');
    }
}
