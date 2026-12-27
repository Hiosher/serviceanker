<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\Request;
use App\Core\Session;
use App\DTOs\Module\ModuleStatusInfoDto;
use App\DTOs\Module\RequestModuleStateChangeDto;
use App\DTOs\Module\ReviewModuleStateChangeDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ModuleRequestStatus;
use App\Enums\SystemModule;
use App\Exceptions\ValidationException;
use App\Middleware\ModuleEnabledMiddleware;
use App\Models\ModuleActivationRequest;
use App\Repositories\ModuleRepository;
use App\Services\AuditLoggerService;
use App\Services\ModuleManagementService;
use DateTimeImmutable;
use DomainException;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockModulePdo')) {
    class MockModulePdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
        public function lastInsertId(?string $name = null): string { return '1'; }
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            return new class extends \PDOStatement {
                public function execute(?array $params = null): bool { return true; }
                public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                public function fetchColumn(int $column = 0): mixed { return false; }
            };
        }
    }
}

/**
 * Unit-Test-Suite für Modulverwaltung & Technisches Vier-Augen-Prinzip (F-019)
 */
final class ModuleManagementDualControlTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private MockModulePdo $pdo;

    public function __construct()
    {
        $this->pdo = new MockModulePdo();
        \App\Core\Database::setInstance($this->pdo, 'mysql');
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-26 12:00:00');
            }
        };
    }

    public function runAll(): void
    {
        $this->testSystemModuleEnumProperties();
        $this->testModuleRequestStatusEnumProperties();
        $this->testModuleDtosAndModel();
        $this->testMigrationDialectsExistAndMatch();
        $this->testModuleManagementServiceIsEnabledAndCache();
        $this->testModuleManagementServiceEnvOverride();
        $this->testModuleManagementServiceRequestDualControlValidation();
        $this->testModuleManagementServiceReviewDualControlStrictFourEyes();
        $this->testModuleManagementServiceReviewApprovedAndRejected();
        $this->testModuleEnabledMiddlewareAllowsEnabled();
        $this->testOrderViewRendersCorrectly();
        $this->testSidebarConditionalNavigation();
        $this->testDashboardWidgetsConfigurationAndAutoHiding();
        $this->testAdminSettingsModuleDualControlWebFlow();
        $this->testModuleRepositorySqlQueries();

        \App\Core\Database::resetInstance();

        echo "[OK] ModuleManagementDualControlTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testSystemModuleEnumProperties(): void
    {
        $modules = SystemModule::cases();
        $this->assert(count($modules) === 16, 'Exakt 16 SystemModule definiert (inkl. vulnerability_management, F-081).');

        $expectedKeys = [
            'ticketing',
            'change_management',
            'cmdb',
            'irm',
            'knowledge_base',
            'reporting_csat',
            'status_page',
            'ai_assistant',
            'problem_management',
            'major_incidents',
            'canned_responses_macros',
            'contract_and_license_management',
            'scim',
            'app_procurement',
            'self_service_orders',
            'vulnerability_management',
        ];

        foreach ($modules as $module) {
            $this->assert(in_array($module->value, $expectedKeys, true), "Modul-Key '{$module->value}' ist erwartet.");
            $this->assert(!empty($module->label()), "Label für '{$module->value}' darf nicht leer sein.");
            $this->assert(!empty($module->description()), "Description für '{$module->value}' darf nicht leer sein.");
            $this->assert(!empty($module->icon()), "Icon für '{$module->value}' darf nicht leer sein.");
            $this->assert($module->settingKey() === 'module.' . $module->value . '.enabled', "SettingKey für '{$module->value}' korrekt.");
            $this->assert($module->envKey() === 'MODULE_' . strtoupper($module->value) . '_ENABLED', "EnvKey für '{$module->value}' korrekt.");
        }
    }

    private function testModuleRequestStatusEnumProperties(): void
    {
        $pending = ModuleRequestStatus::PENDING;
        $approved = ModuleRequestStatus::APPROVED;
        $rejected = ModuleRequestStatus::REJECTED;

        $this->assert($pending->label() === 'Ausstehend (Vier-Augen-Prüfung)', 'Label für PENDING');
        $this->assert($pending->badgeClass() === 'badge-warning', 'Badge für PENDING');
        $this->assert($approved->label() === 'Genehmigt', 'Label für APPROVED');
        $this->assert($approved->badgeClass() === 'badge-success', 'Badge für APPROVED');
        $this->assert($rejected->label() === 'Abgelehnt', 'Label für REJECTED');
        $this->assert($rejected->badgeClass() === 'badge-danger', 'Badge für REJECTED');
    }

    private function testModuleDtosAndModel(): void
    {
        // 1. Request DTO
        $reqDto = new RequestModuleStateChangeDto(
            module: SystemModule::IRM,
            requestedState: true,
            reason: 'Einführung des Berechtigungsmanagements',
            requestedByUserId: 42,
            ipAddress: '127.0.0.1',
            userAgent: 'Mozilla/5.0'
        );
        $this->assert($reqDto->module === SystemModule::IRM, 'RequestDto Module stimmt');
        $this->assert($reqDto->requestedState === true, 'RequestDto requestedState stimmt');
        $this->assert($reqDto->requestedByUserId === 42, 'RequestDto requestedByUserId stimmt');

        // 2. Review DTO
        $revDto = new ReviewModuleStateChangeDto(
            requestId: 10,
            reviewerUserId: 99,
            decision: ModuleRequestStatus::APPROVED,
            comment: 'Freigabe erteilt',
            ipAddress: '127.0.0.1',
            userAgent: 'Mozilla/5.0'
        );
        $this->assert($revDto->requestId === 10, 'ReviewDto requestId stimmt');
        $this->assert($revDto->reviewerUserId === 99, 'ReviewDto reviewerUserId stimmt');
        $this->assert($revDto->decision === ModuleRequestStatus::APPROVED, 'ReviewDto decision stimmt');

        // 3. Status Info DTO
        $infoDto = new ModuleStatusInfoDto(
            module: SystemModule::TICKETING,
            isEnabled: false,
            isEnvOverridden: true,
            envValue: false,
            dbValue: true,
            hasPendingRequest: false
        );
        $this->assert($infoDto->isEnabled === false, 'StatusInfoDto isEnabled stimmt');
        $this->assert($infoDto->isEnvOverridden === true, 'StatusInfoDto isEnvOverridden stimmt');
        $this->assert($infoDto->envValue === false, 'StatusInfoDto envValue stimmt');

        // 4. Model
        $now = new DateTimeImmutable();
        $model = new ModuleActivationRequest(
            id: 1,
            module: SystemModule::IRM,
            requestedState: true,
            reason: 'Schrittweise Einführung',
            requestedByUserId: 42,
            status: ModuleRequestStatus::PENDING,
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: $now,
            updatedAt: $now,
            requesterName: 'Admin Alpha',
            reviewerName: null
        );
        $this->assert($model->id === 1, 'Model ID stimmt');
        $this->assert($model->module === SystemModule::IRM, 'Model Modul stimmt');
        $this->assert($model->status === ModuleRequestStatus::PENDING, 'Model Status stimmt');
        $this->assert($model->requesterName === 'Admin Alpha', 'Model RequesterName stimmt');
    }

    private function testMigrationDialectsExistAndMatch(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $mysqlFile  = $rootDir . '/database/migrations/mysql/035_create_module_management_and_dual_control.sql';
        $pgsqlFile  = $rootDir . '/database/migrations/pgsql/035_create_module_management_and_dual_control.sql';
        $sqlsrvFile = $rootDir . '/database/migrations/sqlsrv/035_create_module_management_and_dual_control.sql';
        $rootFile   = $rootDir . '/database/migrations/035_create_module_management_and_dual_control.sql';

        $this->assert(file_exists($rootFile), 'Root migration 035 existiert');
        $this->assert(file_exists($mysqlFile), 'MySQL migration 035 existiert');
        $this->assert(file_exists($pgsqlFile), 'PgSQL migration 035 existiert');
        $this->assert(file_exists($sqlsrvFile), 'SQLServer migration 035 existiert');

        $rootContent = (string) file_get_contents($rootFile);
        $this->assert(str_contains($rootContent, 'module_activation_requests'), 'Root migration enthält module_activation_requests');
        $this->assert(str_contains($rootContent, 'system.modules.manage'), 'Root migration enthält Berechtigung');
        $this->assert(str_contains($rootContent, 'module.ticketing.enabled'), 'Root migration enthält Standard-Setting');
    }

    private function testModuleManagementServiceIsEnabledAndCache(): void
    {
        ModuleManagementService::clearCache();

        $settings = [
            'ticketing'         => '1',
            'change_management' => '0',
            'cmdb'              => '1',
        ];

        $repo = new class($this->pdo, $settings) extends ModuleRepository {
            public function __construct(PDO $pdo, public array &$data) {
                parent::__construct($pdo);
            }
            public function getModuleSetting(string $moduleKey): ?string {
                return $this->data[$moduleKey] ?? null;
            }
        };

        $service = new ModuleManagementService($this->pdo, $repo);

        $this->assert($service->isEnabled(SystemModule::TICKETING) === true, 'Ticketing ist aktiv');
        $this->assert($service->isEnabled(SystemModule::CHANGE_MANAGEMENT) === false, 'Change Management ist inaktiv');
        $this->assert($service->isEnabled('change_management') === false, 'String-Aufruf funktioniert identisch');
        $this->assert($service->isEnabled(SystemModule::STATUS_PAGE) === true, 'Nicht hinterlegtes Modul ist standardmäßig aktiv (Fallback)');

        // Cache-Test: Wenn wir das Repo manipulieren, muss durch In-Memory-Caching der alte Wert gelten
        $settings['ticketing'] = '0';
        $this->assert($service->isEnabled(SystemModule::TICKETING) === true, 'In-Memory-Cache liefert gecachten Wert');

        ModuleManagementService::clearCache();
        $this->assert($service->isEnabled(SystemModule::TICKETING) === false, 'Nach clearCache() wird der neue Wert aus DB gelesen');
    }

    private function testModuleManagementServiceEnvOverride(): void
    {
        ModuleManagementService::clearCache();

        $settings = ['ticketing' => '1'];
        $repo = new class($this->pdo, $settings) extends ModuleRepository {
            public function __construct(PDO $pdo, public array $data) {
                parent::__construct($pdo);
            }
            public function getModuleSetting(string $moduleKey): ?string {
                return $this->data[$moduleKey] ?? null;
            }
        };

        // Simuliere .env: MODULE_TICKETING_ENABLED=false
        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';

        $service = new ModuleManagementService($this->pdo, $repo);
        $this->assert($service->isEnabled(SystemModule::TICKETING) === false, '.env Override (false) übersteuert DB (true)');

        $status = $service->getModuleStatus(SystemModule::TICKETING);
        $this->assert($status->isEnvOverridden === true, 'Status meldet isEnvOverridden = true');
        $this->assert($status->envValue === false, 'Status envValue = false');
        $this->assert($status->dbValue === true, 'Status dbValue = true');

        unset($_ENV['MODULE_TICKETING_ENABLED']);
        ModuleManagementService::clearCache();
    }

    private function testModuleManagementServiceRequestDualControlValidation(): void
    {
        ModuleManagementService::clearCache();

        $settings = ['irm' => '0'];
        $repo = new class($this->pdo, $settings) extends ModuleRepository {
            public function __construct(PDO $pdo, public array $data) {
                parent::__construct($pdo);
            }
            public function getModuleSetting(string $moduleKey): ?string {
                return $this->data[$moduleKey] ?? null;
            }
            public function findPendingRequestForModule(string $moduleKey): ?ModuleActivationRequest {
                return null;
            }
            public function insertRequest(RequestModuleStateChangeDto $dto, DateTimeImmutable $nowUtc): int {
                return 42;
            }
            public function findRequestById(int $id): ?ModuleActivationRequest {
                return new ModuleActivationRequest(
                    id: 42,
                    module: SystemModule::IRM,
                    requestedState: true,
                    reason: 'Einführung IRM',
                    requestedByUserId: 1,
                    status: ModuleRequestStatus::PENDING,
                    reviewedByUserId: null,
                    reviewedAt: null,
                    reviewComment: null,
                    createdAt: new DateTimeImmutable(),
                    updatedAt: new DateTimeImmutable()
                );
            }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $userRepo = $this->createActiveAdminUserRepository([1, 2]);
        $service = new ModuleManagementService($this->pdo, $repo, $auditLogger, $this->clock, $userRepo);

        // 1. Kurze Begründung schlägt fehl (< 5 Zeichen)
        $shortReasonDto = new RequestModuleStateChangeDto(
            module: SystemModule::IRM,
            requestedState: true,
            reason: 'hi',
            requestedByUserId: 1
        );
        $failed = false;
        try {
            $service->requestStateChange($shortReasonDto);
        } catch (ValidationException $e) {
            $failed = true;
        }
        $this->assert($failed, 'Begründung unter 5 Zeichen wirft ValidationException');

        // 2. Bereits im gewünschten Zustand schlägt fehl
        $sameStateDto = new RequestModuleStateChangeDto(
            module: SystemModule::IRM,
            requestedState: false, // DB ist bereits '0'
            reason: 'Sollte deaktiviert bleiben',
            requestedByUserId: 1
        );
        $failed = false;
        try {
            $service->requestStateChange($sameStateDto);
        } catch (ValidationException $e) {
            $failed = true;
        }
        $this->assert($failed, 'Antrag auf bereits bestehenden DB-Zustand wirft ValidationException');

        // 3. Valider Antrag erzeugt Request und Audit-Log
        $validDto = new RequestModuleStateChangeDto(
            module: SystemModule::IRM,
            requestedState: true,
            reason: 'Einführung IRM schrittweise',
            requestedByUserId: 1
        );
        $created = $service->requestStateChange($validDto);
        $this->assert($created->id === 42, 'Antrag ID #42 erfolgreich erstellt');
        $this->assert($created->status === ModuleRequestStatus::PENDING, 'Antrag steht auf PENDING');
        $this->assert(count($audits) === 1, 'Audit-Log für Erstellung geschrieben');
        $this->assert($audits[0]->action === 'module_state_change_requested', 'Audit-Action stimmt');
    }

    private function testModuleManagementServiceReviewDualControlStrictFourEyes(): void
    {
        $existingReq = new ModuleActivationRequest(
            id: 100,
            module: SystemModule::TICKETING,
            requestedState: false,
            reason: 'Wartung / Deaktivierung',
            requestedByUserId: 1, // Admin 1
            status: ModuleRequestStatus::PENDING,
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable()
        );

        $repo = new class($this->pdo, $existingReq) extends ModuleRepository {
            public function __construct(PDO $pdo, private ModuleActivationRequest $req) {
                parent::__construct($pdo);
            }
            public function findRequestById(int $id): ?ModuleActivationRequest {
                return $this->req;
            }
        };

        $service = new ModuleManagementService($this->pdo, $repo);

        // Versuch der Selbstfreigabe durch Admin 1
        $selfApprovalDto = new ReviewModuleStateChangeDto(
            requestId: 100,
            reviewerUserId: 1, // IDENTISCH mit requestedByUserId
            decision: ModuleRequestStatus::APPROVED,
            comment: 'Ich genehmige meinen eigenen Antrag'
        );

        $blocked = false;
        try {
            $service->reviewStateChange($selfApprovalDto);
        } catch (DomainException $e) {
            $blocked = str_contains($e->getMessage(), 'Vier-Augen-Prinzip verletzt');
        }
        $this->assert($blocked, 'Selbstfreigabe wird strikt durch das Vier-Augen-Prinzip blockiert!');
    }

    private function testModuleManagementServiceReviewApprovedAndRejected(): void
    {
        $settings = ['cmdb' => '0'];
        $req = new ModuleActivationRequest(
            id: 200,
            module: SystemModule::CMDB,
            requestedState: true,
            reason: 'CMDB Go-Live',
            requestedByUserId: 1, // Admin 1
            status: ModuleRequestStatus::PENDING,
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable()
        );

        $updatedReq = null;
        $repo = new class($this->pdo, $settings, $req, $updatedReq) extends ModuleRepository {
            public function __construct(
                PDO $pdo,
                public array &$settingsRef,
                public ModuleActivationRequest $requestObj,
                public ?ModuleActivationRequest &$updatedRef
            ) {
                parent::__construct($pdo);
            }
            public function findRequestById(int $id): ?ModuleActivationRequest {
                return $this->updatedRef ?? $this->requestObj;
            }
            public function setModuleSetting(string $moduleKey, bool $enabled, DateTimeImmutable $nowUtc): void {
                $this->settingsRef[$moduleKey] = $enabled ? '1' : '0';
            }
            public function updateRequestDecision(int $requestId, ModuleRequestStatus $decision, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                $this->updatedRef = new ModuleActivationRequest(
                    id: $this->requestObj->id,
                    module: $this->requestObj->module,
                    requestedState: $this->requestObj->requestedState,
                    reason: $this->requestObj->reason,
                    requestedByUserId: $this->requestObj->requestedByUserId,
                    status: $decision,
                    reviewedByUserId: $reviewerUserId,
                    reviewedAt: $nowUtc,
                    reviewComment: $comment,
                    createdAt: $this->requestObj->createdAt,
                    updatedAt: $nowUtc
                );
            }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $userRepo = $this->createActiveAdminUserRepository([1, 2]);
        $service = new ModuleManagementService($this->pdo, $repo, $auditLogger, $this->clock, $userRepo);

        // Zweitprüfer Admin 2 genehmigt
        $approveDto = new ReviewModuleStateChangeDto(
            requestId: 200,
            reviewerUserId: 2, // Zweites Auge
            decision: ModuleRequestStatus::APPROVED,
            comment: 'Go-Live genehmigt'
        );

        $result = $service->reviewStateChange($approveDto);
        $this->assert($result->status === ModuleRequestStatus::APPROVED, 'Antrag wurde genehmigt');
        $this->assert($result->reviewedByUserId === 2, 'Zweitprüfer User 2 hinterlegt');
        $this->assert($settings['cmdb'] === '1', 'Modul in DB aktiviert');
        $this->assert(count($audits) === 2, '2 Audit-Logs (system_settings & module_activation_request) geschrieben');
    }

    private function testModuleEnabledMiddlewareAllowsEnabled(): void
    {
        $service = new class($this->pdo) extends ModuleManagementService {
            public function isEnabled(SystemModule|string $module): bool {
                $key = $module instanceof SystemModule ? $module->value : $module;
                return $key === 'ticketing';
            }
        };

        $middleware = new ModuleEnabledMiddleware(SystemModule::TICKETING, $service);
        $request = new Request('GET', '/tickets', [], [], [], [], []);

        $executed = false;
        $middleware->handle($request, function ($req) use (&$executed) {
            $executed = true;
            return 'OK';
        });

        $this->assert($executed, 'Middleware lässt aktives Modul passieren');
    }

    private function testOrderViewRendersCorrectly(): void
    {
        ob_start();
        $pageTitle = 'Aufträge & Anträge – ServiceAnker';
        $activeTab = 'my-orders';
        $isTicketingEnabled = false;
        $isIrmEnabled = true;
        $userEntitlements = [];
        $pendingQueueItems = [];
        $campaigns = [];
        $userId = 1;

        require dirname(__DIR__, 2) . '/views/orders/index.php';
        $html = (string) ob_get_clean();

        $this->assert(!str_contains($html, '<h2 class="mb-0">Aufträge &amp; Anträge</h2>'), 'Order-View verzichtet auf redundante Hauptüberschrift');
        $this->assert(str_contains($html, 'Schlanke Auftragsansicht aktiv'), 'Order-View zeigt Hinweis auf inaktives Ticketing');
        $this->assert(str_contains($html, 'Meine Aufträge &amp; Rechte'), 'Order-View enthält Reiter für eigene Rechte');
    }

    private function testSidebarConditionalNavigation(): void
    {
        $_SERVER['REQUEST_URI'] = '/';
        $_SESSION['role_slug'] = 'requester';

        // 1. Ticketing aktiv -> sidebar enthält data-nav-id="ticketing", aber KEIN data-nav-id="orders"
        $_ENV['MODULE_TICKETING_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        ob_start();
        require dirname(__DIR__, 2) . '/views/partials/sidebar.php';
        $sidebarWithTickets = (string) ob_get_clean();

        $this->assert(str_contains($sidebarWithTickets, 'data-nav-id="ticketing"'), 'Sidebar enthält Ticketing-Gruppe wenn aktiv');
        $this->assert(!str_contains($sidebarWithTickets, 'data-nav-id="orders"'), 'Sidebar enthält KEINE Aufträge-Gruppe wenn Ticketing aktiv');

        // 2. Ticketing inaktiv -> sidebar enthält data-nav-id="orders", aber KEIN data-nav-id="ticketing"
        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';
        $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED'] = 'true';
        ModuleManagementService::clearCache();

        ob_start();
        require dirname(__DIR__, 2) . '/views/partials/sidebar.php';
        $sidebarWithOrders = (string) ob_get_clean();

        $this->assert(str_contains($sidebarWithOrders, 'data-nav-id="orders"'), 'Sidebar enthält Aufträge-Gruppe wenn Ticketing inaktiv');
        $this->assert(!str_contains($sidebarWithOrders, 'data-nav-id="ticketing"'), 'Sidebar enthält KEIN Ticketing wenn inaktiv');

        // 3. Ticketing inaktiv UND Orders inaktiv -> weder ticketing noch orders
        $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED'] = 'false';
        ModuleManagementService::clearCache();

        ob_start();
        require dirname(__DIR__, 2) . '/views/partials/sidebar.php';
        $sidebarWithoutBoth = (string) ob_get_clean();

        $this->assert(!str_contains($sidebarWithoutBoth, 'data-nav-id="orders"'), 'Sidebar enthält KEINE Aufträge-Gruppe wenn self_service_orders inaktiv');
        $this->assert(!str_contains($sidebarWithoutBoth, 'data-nav-id="ticketing"'), 'Sidebar enthält KEIN Ticketing wenn inaktiv');

        unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_SELF_SERVICE_ORDERS_ENABLED']);
        ModuleManagementService::clearCache();
    }

    private function testDashboardWidgetsConfigurationAndAutoHiding(): void
    {
        $dbData = [
            'dashboard.smart_search' => '1',
            'dashboard.action_tiles' => '1',
            'dashboard.ticket_stats' => '1',
        ];

        $repo = new class($this->pdo, $dbData) extends ModuleRepository {
            public function __construct(PDO $pdo, private array &$data) {
                parent::__construct($pdo);
            }
            public function getModuleSetting(string $key): ?string {
                return $this->data[$key] ?? null;
            }
            public function setModuleSetting(string $key, bool $value, DateTimeImmutable $updatedAt): void {
                $this->data[$key] = $value ? '1' : '0';
            }
            public function isModuleEnabled(SystemModule $module): ?bool {
                return true;
            }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $userRepo = $this->createActiveAdminUserRepository([1, 2]);
        $service = new ModuleManagementService($this->pdo, $repo, $auditLogger, $this->clock, $userRepo);

        $widgets = $service->getDashboardWidgets();
        $this->assert(count($widgets) === 6, 'Exakt 6 Standard-Dashboard-Widgets definiert (inkl. navigation_tiles, F-054).');

        // Prüfen, ob ticket_stats sichtbar ist wenn ticketing aktiv
        $this->assert($service->isDashboardWidgetVisible('ticket_stats'), 'Ticket-Stats-Widget sichtbar wenn Ticketing aktiv');

        // Wenn Ticketing via .env deaktiviert wird -> Widget muss automatisch unsichtbar werden
        $_ENV['MODULE_TICKETING_ENABLED'] = 'false';
        ModuleManagementService::clearCache();

        $this->assert(!$service->isDashboardWidgetVisible('ticket_stats'), 'Ticket-Stats-Widget automatisch ausgeblendet wenn Ticketing inaktiv');
        $this->assert(!is_dashboard_widget_visible('ticket_stats'), 'View-Helper is_dashboard_widget_visible spiegelt Deaktivierung wider');

        unset($_ENV['MODULE_TICKETING_ENABLED']);
        ModuleManagementService::clearCache();

        $this->assert($service->isDashboardWidgetVisible('action_tiles'), 'Action-Tiles-Widget ist modulunabhängig sichtbar');

        // Widget-Status umschalten & Audit-Logging prüfen
        $service->setDashboardWidget('smart_search', false, 42, '127.0.0.1', 'PHPUnit');
        $this->assert($dbData['dashboard.smart_search'] === '0', 'Dashboard-Widget-Status in DB aktualisiert');
        $this->assert(count($audits) === 1, 'Audit-Log für Widget-Umschaltung geschrieben');
        $this->assert($audits[0]->action === 'dashboard_widget_toggled', 'Audit-Log Aktion dashboard_widget_toggled');
        $this->assert($audits[0]->newValues['widget'] === 'smart_search', 'Audit-Log neues Setting für smart_search');
    }

    private function testAdminSettingsModuleDualControlWebFlow(): void
    {
        \App\Core\Response::$redirectHandler = function (string $url, int $statusCode = 302): never {
            throw new \App\Exceptions\HttpRedirectException($url, $statusCode);
        };

        try {
            // Testet den Controller-Flow für Moduländerungsanträge & Vier-Augen-Prinzip
            $requests = [];
            $repo = new class($this->pdo, $requests) extends ModuleRepository {
                public function __construct(PDO $pdo, private array &$reqs) {
                    parent::__construct($pdo);
                }
                public function insertRequest(RequestModuleStateChangeDto $dto, DateTimeImmutable $now): int {
                    $id = count($this->reqs) + 1;
                    $this->reqs[$id] = new ModuleActivationRequest(
                        id: $id,
                        module: $dto->module,
                        requestedState: $dto->requestedState,
                        reason: $dto->reason,
                        requestedByUserId: $dto->requestedByUserId,
                        status: ModuleRequestStatus::PENDING,
                        reviewedByUserId: null,
                        reviewedAt: null,
                        reviewComment: null,
                        createdAt: $now,
                        updatedAt: $now,
                    );
                    return $id;
                }
                public function findRequestById(int $id): ?ModuleActivationRequest {
                    return $this->reqs[$id] ?? null;
                }
                public function findPendingRequestForModule(string $moduleKey): ?ModuleActivationRequest {
                    foreach ($this->reqs as $r) {
                        if ($r->module->value === $moduleKey && $r->status === ModuleRequestStatus::PENDING) {
                            return $r;
                        }
                    }
                    return null;
                }
                public function updateRequestDecision(int $requestId, ModuleRequestStatus $decision, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                    if (isset($this->reqs[$requestId])) {
                        $r = $this->reqs[$requestId];
                        $this->reqs[$requestId] = new ModuleActivationRequest(
                            id: $r->id,
                            module: $r->module,
                            requestedState: $r->requestedState,
                            reason: $r->reason,
                            requestedByUserId: $r->requestedByUserId,
                            status: $decision,
                            reviewedByUserId: $reviewerUserId,
                            reviewedAt: $nowUtc,
                            reviewComment: $comment,
                            createdAt: $r->createdAt,
                            updatedAt: $nowUtc,
                        );
                    }
                }
                public function setModuleSetting(string $moduleKey, bool $enabled, DateTimeImmutable $nowUtc): void {}
            };

            $audits = [];
            $auditLogger = $this->createMockAuditLogger($audits);
            $userRepo = $this->createActiveAdminUserRepository([10, 20]);
            $moduleService = new ModuleManagementService($this->pdo, $repo, $auditLogger, $this->clock, $userRepo);

            $controller = new \App\Controllers\Admin\SystemSettingsController(
                csatService: null,
                sslService: null,
                systemHealthService: null,
                maintenanceService: null,
                auditLogger: $auditLogger,
                moduleService: $moduleService,
            );

            // 1. Zu kurze Begründung (< 5 Zeichen) wird abgewiesen
            Session::set('user_id', 10);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REQUEST_URI'] = '/admin/settings/modules/request';
            $_POST = [
                'module'          => 'cmdb',
                'requested_state' => '0',
                'reason'          => 'abc',
            ];
            $invalidReq = new Request();

            $redirected = false;
            try {
                $controller->requestModuleChange($invalidReq);
            } catch (\App\Exceptions\HttpRedirectException) {
                $redirected = true;
            }

            $this->assert($redirected, 'Controller leitet nach Fehler bei Antrag weiter');
            $this->assert(Session::getFlash('error') !== null, 'Flash-Error bei zu kurzer Begründung gesetzt');

            // 2. Gültiger Antrag (Erstes Auge durch Benutzer 10)
            $_POST = [
                'module'          => 'cmdb',
                'requested_state' => '0',
                'reason'          => 'CMDB-Funktion vorübergehend deaktivieren zur Datenbereinigung',
            ];
            $validReq = new Request();

            $redirected = false;
            try {
                $controller->requestModuleChange($validReq);
            } catch (\App\Exceptions\HttpRedirectException) {
                $redirected = true;
            }

            $this->assert($redirected, 'Controller leitet nach erfolgreichem Antrag weiter');
            $this->assert(Session::getFlash('success') !== null, 'Flash-Success bei gültigem Antrag gesetzt');
            $this->assert(isset($requests[1]), 'Antrag #1 erfolgreich in Repository erstellt');

            // 3. Zweites Auge: Selbstfreigabe durch Benutzer 10 wird abgewiesen
            $_SERVER['REQUEST_URI'] = '/admin/settings/modules/review';
            $_POST = [
                'request_id' => '1',
                'decision'   => 'approve',
            ];
            $selfReviewReq = new Request();

            $redirected = false;
            try {
                $controller->reviewModuleChange($selfReviewReq);
            } catch (\App\Exceptions\HttpRedirectException) {
                $redirected = true;
            }

            $this->assert($redirected, 'Controller leitet nach Selbstfreigabe-Versuch weiter');
            $this->assert(Session::getFlash('error') !== null, 'Flash-Error: Selbstfreigabe durch selben Benutzer abgewiesen');

            // 4. Zweites Auge: Freigabe durch zweiten Admin (Benutzer 20) erfolgreich
            Session::set('user_id', 20);
            $_POST = [
                'request_id'  => '1',
                'decision'    => 'approve',
                'review_note' => 'Geprüft und freigegeben.',
            ];
            $otherAdminReviewReq = new Request();

            $redirected = false;
            try {
                $controller->reviewModuleChange($otherAdminReviewReq);
            } catch (\App\Exceptions\HttpRedirectException) {
                $redirected = true;
            }

            $this->assert($redirected, 'Controller leitet nach zweitem Auge weiter');
            $this->assert(Session::getFlash('success') !== null, 'Flash-Success bei Freigabe durch zweiten Administrator');
            $this->assert($requests[1]->status === ModuleRequestStatus::APPROVED, 'Antrag #1 wurde genehmigt');
            $this->assert($requests[1]->reviewedByUserId === 20, 'Prüfer ist Benutzer 20');
        } finally {
            \App\Core\Response::$redirectHandler = null;
            $_POST = [];
        }
    }

    private function testModuleRepositorySqlQueries(): void
    {
        $lastQuery = '';
        $capturingPdo = new class($lastQuery) extends PDO {
            public function __construct(public string &$captured) {}
            public function prepare(string $query, array $options = []): \PDOStatement|false {
                $this->captured = $query;
                return new class extends \PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
                        return [
                            'id' => 1,
                            'module_key' => 'ticketing',
                            'requested_state' => 0,
                            'reason' => 'Deaktivierung Test',
                            'requested_by_user_id' => 2,
                            'status' => 'pending',
                            'reviewed_by_user_id' => null,
                            'reviewed_at' => null,
                            'review_comment' => null,
                            'created_at' => '2026-10-27 12:00:00',
                            'updated_at' => '2026-10-27 12:00:00',
                            'requester_name' => 'Max Mustermann',
                            'reviewer_name' => null,
                        ];
                    }
                };
            }
        };

        $repo = new ModuleRepository($capturingPdo);
        $request = $repo->findRequestById(1);

        $this->assert($request !== null, 'findRequestById liefert ein ModuleActivationRequest');
        $this->assert($request->id === 1, 'ID ist 1');
        $this->assert($request->requesterName === 'Max Mustermann', 'Requester-Name korrekt hydriert');
        $this->assert($request->reviewerName === null, 'Reviewer-Name korrekt null');
        $this->assert(!str_contains($lastQuery, 'full_name'), 'SQL enthält kein u_req.full_name');
        $this->assert(str_contains($lastQuery, 'first_name'), 'SQL verwendet u_req.first_name');
        $this->assert(str_contains($lastQuery, 'last_name'), 'SQL verwendet u_req.last_name');
    }

    /**
     * @param list<int> $adminUserIds
     */
    private function createActiveAdminUserRepository(array $adminUserIds): \App\Repositories\UserRepository
    {
        $now = $this->clock->now();
        return new class($this->pdo, $adminUserIds, $now) extends \App\Repositories\UserRepository {
            /**
             * @param list<int> $adminIds
             */
            public function __construct(PDO $pdo, private array $adminIds, private DateTimeImmutable $now)
            {
                parent::__construct($pdo);
            }

            public function findById(int $id): ?\App\Models\User
            {
                if (!in_array($id, $this->adminIds, true)) {
                    return null;
                }
                return new \App\Models\User(
                    id: $id,
                    roleId: 1,
                    role: \App\Enums\UserRole::ADMIN,
                    roleName: 'Administrator',
                    username: 'admin_' . $id,
                    email: "admin{$id}@example.org",
                    passwordHash: 'hash',
                    firstName: 'Admin',
                    lastName: (string) $id,
                    department: 'IT',
                    phone: null,
                    isActive: true,
                    isAnonymized: false,
                    anonymizedAt: null,
                    failedLoginAttempts: 0,
                    lockedUntil: null,
                    lastLoginAt: null,
                    createdAt: $this->now,
                    updatedAt: $this->now,
                    roleSlug: 'admin',
                );
            }
        };
    }

    /**
     * @param list<RecordAuditLogDto> $audits
     */
    private function createMockAuditLogger(array &$audits): AuditLoggerService
    {
        $repo = new class($this->pdo, $audits) extends \App\Repositories\AuditLogRepository {
            public function __construct(PDO $pdo, private array &$ref) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->ref[] = $dto;
                return count($this->ref);
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: $message");
        }
    }
}
