<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\SystemSettingsController;
use App\Controllers\Irm\PositionController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\HttpRedirectException;
use App\Models\OrgPosition;
use App\Models\User;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\IrmService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrations-Tests für F-058:
 * Modulunabhängige Pflege organisatorischer Stellen in den Systemeinstellungen.
 */
final class SystemSettingsOrgPositionsFallbackTest
{
    private int $assertions = 0;
    private PDO $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->pdo = new class extends PDO {
            private bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
        };

        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-11-13 14:00:00');
            }
        };
    }

    public function runAll(): void
    {
        $this->testRedirectsBetweenIrmAndSystemSettings();
        $this->testIrmServiceAssignUserSkipsSollEntitlementsWhenDisabled();
        $this->testViewsAdaptToIrmModuleState();
        $this->testNavigationServiceMarksSettingsActiveForPositionsDetail();
        $this->testAppProcurementLoadsPositionsRegardlessOfIrmModule();

        echo "[OK] SystemSettingsOrgPositionsFallbackTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testRedirectsBetweenIrmAndSystemSettings(): void
    {
        Response::$redirectHandler = static function (string $url, int $statusCode = 302): never {
            throw new HttpRedirectException($url, $statusCode);
        };

        try {
            $samplePos = new OrgPosition(
                id: 7,
                name: 'IT-Architekt',
                code: 'POS-ARC-01',
                description: 'Enterprise Architecture',
                department: 'IT',
                supervisorPositionId: null,
                isActive: true,
                createdAt: new DateTimeImmutable('2026-11-01 10:00:00'),
                updatedAt: new DateTimeImmutable('2026-11-01 10:00:00'),
                assignedUsersCount: 2,
            );

            $irmRepo = new class($this->pdo, $samplePos) extends IrmRepository {
                public function __construct(PDO $pdo, private OrgPosition $pos) {
                    parent::__construct($pdo);
                }
                public function findAllPositions(bool $onlyActive = false, ?int $limit = null, int $offset = 0): array {
                    return [$this->pos];
                }
                public function findPositionById(int $id): ?OrgPosition {
                    return $id === $this->pos->id ? $this->pos : null;
                }
            };

            $userRepo = new class($this->pdo) extends UserRepository {
                public function __construct(PDO $pdo) {
                    parent::__construct($pdo);
                }
            };

            $audits = [];
            $auditLogger = $this->createMockAuditLogger($audits);
            $irmService = new IrmService(
                pdo: $this->pdo,
                irmRepository: $irmRepo,
                ticketRepository: new TicketRepository($this->pdo),
                cmdbRepository: new CmdbRepository($this->pdo),
                userRepository: $userRepo,
                auditLogger: $auditLogger,
                clock: $this->clock,
            );

            // Fall A: IRM-Modul DEAKTIVIERT
            $moduleServiceIrmOff = new class($this->pdo) extends ModuleManagementService {
                public function __construct(PDO $pdo) { parent::__construct($pdo); }
                public function isEnabled(SystemModule|string $module): bool {
                    $val = $module instanceof SystemModule ? $module->value : $module;
                    return $val !== SystemModule::IRM->value;
                }
            };

            $posControllerOff = new PositionController($irmService, $irmRepo, $userRepo, $moduleServiceIrmOff);

            // 1. GET /irm/positions -> Weiterleitung auf /admin/settings/positions
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/irm/positions';
            $redirectUrl = null;
            try {
                $posControllerOff->index(new Request());
            } catch (HttpRedirectException $e) {
                $redirectUrl = $e->url;
            }
            $this->assert($redirectUrl === '/admin/settings/positions', 'Bei deaktiviertem IRM leitet /irm/positions auf /admin/settings/positions weiter');

            // 2. GET /irm/positions/7 -> Weiterleitung auf /admin/settings/positions/7
            $_SERVER['REQUEST_URI'] = '/irm/positions/7';
            $redirectUrl = null;
            try {
                $posControllerOff->show(new Request(), '7');
            } catch (HttpRedirectException $e) {
                $redirectUrl = $e->url;
            }
            $this->assert($redirectUrl === '/admin/settings/positions/7', 'Bei deaktiviertem IRM leitet /irm/positions/7 auf /admin/settings/positions/7 weiter');

            // Fall B: IRM-Modul AKTIVIERT
            $moduleServiceIrmOn = new class($this->pdo) extends ModuleManagementService {
                public function __construct(PDO $pdo) { parent::__construct($pdo); }
                public function isEnabled(SystemModule|string $module): bool {
                    return true;
                }
            };

            $posControllerOn = new PositionController($irmService, $irmRepo, $userRepo, $moduleServiceIrmOn);

            // 3. GET /admin/settings/positions/7 -> Weiterleitung auf /irm/positions/7
            $_SERVER['REQUEST_URI'] = '/admin/settings/positions/7';
            $redirectUrl = null;
            try {
                $posControllerOn->show(new Request(), '7');
            } catch (HttpRedirectException $e) {
                $redirectUrl = $e->url;
            }
            $this->assert($redirectUrl === '/irm/positions/7', 'Bei aktiviertem IRM leitet /admin/settings/positions/7 auf /irm/positions/7 weiter');

            // 4. SystemSettingsController mit ?tab=positions bei aktivem IRM -> Weiterleitung auf /irm/positions
            $settingsCtrlOn = new SystemSettingsController(
                maintenanceService: new \App\Services\MaintenanceModeService($this->pdo, $auditLogger),
                auditLogger: $auditLogger,
                moduleService: $moduleServiceIrmOn,
                ticketStateMachine: new \App\Services\TicketStateMachine($this->pdo, $auditLogger),
                irmRepository: $irmRepo,
            );
            $_SERVER['REQUEST_URI'] = '/admin/settings?tab=positions';
            $_GET = ['tab' => 'positions'];
            $redirectUrl = null;
            try {
                $settingsCtrlOn->index(new Request());
            } catch (HttpRedirectException $e) {
                $redirectUrl = $e->url;
            }
            $this->assert($redirectUrl === '/irm/positions', 'Bei aktiviertem IRM leitet /admin/settings?tab=positions auf /irm/positions weiter');
        } finally {
            Response::$redirectHandler = null;
            $_GET = [];
        }
    }

    private function testIrmServiceAssignUserSkipsSollEntitlementsWhenDisabled(): void
    {
        $samplePos = new OrgPosition(
            id: 5,
            name: 'Controller',
            code: 'POS-FIN-01',
            description: null,
            department: 'Finanzen',
            supervisorPositionId: null,
            isActive: true,
            createdAt: new DateTimeImmutable('2026-11-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-11-01 10:00:00'),
        );

        $sampleUser = new User(
            id: 12,
            roleId: 5,
            role: UserRole::REQUESTER,
            roleName: 'Requester',
            username: 'anna.mueller',
            email: 'anna.mueller@example.com',
            passwordHash: 'hash',
            firstName: 'Anna',
            lastName: 'Müller',
            department: 'Finanzen',
            phone: null,
            isActive: true,
            isAnonymized: false,
            anonymizedAt: null,
            failedLoginAttempts: 0,
            lockedUntil: null,
            lastLoginAt: null,
            createdAt: new DateTimeImmutable('2026-11-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-11-01 10:00:00'),
        );

        $assignedCalls = 0;
        $entitlementChecks = 0;

        $irmRepo = new class($this->pdo, $samplePos, $assignedCalls, $entitlementChecks) extends IrmRepository {
            public function __construct(
                PDO $pdo,
                private OrgPosition $pos,
                private int &$assignedCalls,
                private int &$entitlementChecks,
            ) {
                parent::__construct($pdo);
            }
            public function findPositionById(int $id): ?OrgPosition {
                return $id === $this->pos->id ? $this->pos : null;
            }
            public function assignUserToPosition(int $userId, int $positionId, bool $isPrimary, string $validFrom, ?string $validUntil = null): int {
                $this->assignedCalls++;
                return 101;
            }
            public function findEntitlementIdsForPosition(int $positionId): array {
                $this->entitlementChecks++;
                return [901, 902];
            }
            public function findUserEntitlements(int $userId, ?\App\Enums\IrmEntitlementStatus $status = null): array {
                return [];
            }
            public function insertUserEntitlement(
                int $userId,
                int $entitlementId,
                \App\Enums\IrmAssignmentType $assignmentType,
                ?int $sourcePositionId,
                ?int $ticketId,
                \App\Enums\IrmEntitlementStatus $status,
                string $validFrom,
                ?string $validUntil = null
            ): int {
                return 500 + $entitlementId;
            }
            public function insertQueueItem(
                int $userEntitlementId,
                \App\Enums\IrmQueueAction $action,
                \App\Enums\IrmQueueStatus $status = \App\Enums\IrmQueueStatus::PENDING,
                ?int $requestedByUserId = null
            ): int {
                return 800 + $userEntitlementId;
            }
        };

        $userRepo = new class($this->pdo, $sampleUser) extends UserRepository {
            public function __construct(PDO $pdo, private User $u) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $id === $this->u->id ? $this->u : null; }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $irmService = new IrmService(
            pdo: $this->pdo,
            irmRepository: $irmRepo,
            ticketRepository: new TicketRepository($this->pdo),
            cmdbRepository: new CmdbRepository($this->pdo),
            userRepository: $userRepo,
            auditLogger: $auditLogger,
            clock: $this->clock,
        );

        $dto = new AssignUserPositionDto(
            userId: 12,
            positionId: 5,
            isPrimary: true,
            validFrom: '2026-11-13',
            validUntil: null,
        );

        // 1. Mit evaluateSollEntitlements = false (IRM deaktiviert)
        $deltaOff = $irmService->assignUserToPosition(
            dto: $dto,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'TestRunner',
            evaluateSollEntitlements: false,
        );

        $this->assert($assignedCalls === 1, 'user_positions wurde gespeichert');
        $this->assert($entitlementChecks === 0, 'Sollkonzept wurde bei deaktiviertem IRM nicht abgefragt');
        $this->assert($deltaOff->addedEntitlementIds === [], 'Keine Entitlements zur Provisionierung eingereiht');
        $this->assert(count($audits) === 1 && $audits[0]->action === 'user_assigned_to_position', 'Audit-Log für Stellenzuweisung wurde geschrieben');

        // 2. Mit evaluateSollEntitlements = true (IRM aktiviert)
        $deltaOn = $irmService->assignUserToPosition(
            dto: $dto,
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'TestRunner',
            evaluateSollEntitlements: true,
        );

        $this->assert($assignedCalls === 2, 'user_positions wurde erneut gespeichert');
        $this->assert($entitlementChecks === 1, 'Sollkonzept wurde bei aktiviertem IRM ausgewertet');
        $this->assert(count($deltaOn->addedEntitlementIds) === 2, '2 Entitlements wurden bei aktiviertem IRM eingereiht');
    }

    private function testViewsAdaptToIrmModuleState(): void
    {
        Session::set('user_id', 1);
        Session::set('permissions', ['system.settings']);
        $position = new OrgPosition(
            id: 9,
            name: 'Datenschutzbeauftragter',
            code: 'POS-DSB-01',
            description: 'Stabsstelle Datenschutz',
            department: 'Recht & Compliance',
            supervisorPositionId: null,
            isActive: true,
            createdAt: new DateTimeImmutable('2026-11-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-11-01 10:00:00'),
            assignedUsersCount: 1,
        );

        $positions = [$position];
        $allPositions = [$position];
        $assignedUsers = [
            new UserPosition(
                id: 1,
                userId: 4,
                positionId: 9,
                isPrimary: true,
                validFrom: '2026-01-01',
                validUntil: null,
                createdAt: new DateTimeImmutable('2026-01-01 08:00:00'),
                positionName: 'Datenschutzbeauftragter',
                positionCode: 'POS-DSB-01',
                userName: 'Max Mustermann',
                department: 'Recht & Compliance',
            ),
        ];
        $sollEntitlements = [];
        $allEntitlements = [];
        $allUsers = [];
        $supervisor = null;

        // 1. positions_index.php im Systemeinstellungs-Modus (isIrmEnabled = false)
        $isIrmEnabled = false;
        $basePositionPath = '/admin/settings/positions';
        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_index.php';
        $htmlIndexOff = (string) ob_get_clean();

        $this->assert(str_contains($htmlIndexOff, 'action="/admin/settings/positions"'), 'Inline-Create-Formular zeigt auf /admin/settings/positions');
        $this->assert(str_contains($htmlIndexOff, 'href="/admin/settings/positions/9"'), 'Detail-Link zeigt auf /admin/settings/positions/9');
        $this->assert(str_contains($htmlIndexOff, 'Details &amp; Besetzung'), 'Button-Beschriftung lautet Details & Besetzung');
        $this->assert(!str_contains($htmlIndexOff, '/irm/entitlements'), 'Link zu Sollkonzepten ist bei inaktivem IRM ausgeblendet');

        // 2. positions_show.php im Fallback-Modus (isIrmEnabled = false)
        $listUrl = '/admin/settings/positions';
        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_show.php';
        $htmlShowOff = (string) ob_get_clean();

        $this->assert(str_contains($htmlShowOff, 'href="/admin/settings/positions"'), 'Zurück-Button führt zu /admin/settings/positions');
        $this->assert(str_contains($htmlShowOff, 'action="/admin/settings/positions/9"'), 'Update-Formular zeigt auf /admin/settings/positions/9');
        $this->assert(str_contains($htmlShowOff, 'action="/admin/settings/positions/9/assign"'), 'Zuweisungs-Formular zeigt auf /admin/settings/positions/9/assign');
        $this->assert(!str_contains($htmlShowOff, 'Sollkonzept: Standard-Berechtigungen dieser Stelle'), 'Sollkonzept-Karte ist bei inaktivem IRM ausgeblendet');

        // 3. positions_show.php im IRM-Modus (isIrmEnabled = true)
        $isIrmEnabled = true;
        $basePositionPath = '/irm/positions';
        $listUrl = '/irm/positions';
        ob_start();
        require dirname(__DIR__, 2) . '/views/irm/positions_show.php';
        $htmlShowOn = (string) ob_get_clean();

        $this->assert(str_contains($htmlShowOn, 'Sollkonzept: Standard-Berechtigungen dieser Stelle'), 'Sollkonzept-Karte wird bei aktivem IRM gerendert');
    }

    private function testNavigationServiceMarksSettingsActiveForPositionsDetail(): void
    {
        $_ENV['MODULE_IRM_ENABLED'] = 'false';
        ModuleManagementService::clearCache();

        try {
            $navService = new NavigationService(
                permissionChecker: static fn (string $perm): bool => true
            );

            $ctx = new NavigationContextDto(
                currentPath: '/admin/settings/positions/9',
                currentTab: '',
                roleSlug: 'admin',
                userId: 1,
            );

            $groups = $navService->buildForContext($ctx);
            $usersGroup = null;
            foreach ($groups as $g) {
                if ($g->id === 'users-access') {
                    $usersGroup = $g;
                    break;
                }
            }

            $this->assert($usersGroup !== null, 'Gruppe Benutzer & Zugriff (users-access) vorhanden');
            $this->assert($usersGroup->isOpen, 'Gruppe Benutzer & Zugriff ist auf /admin/settings/positions/9 geöffnet');

            $positionsItemActive = false;
            foreach ($usersGroup->items as $item) {
                if ($item->href === '/admin/settings/positions') {
                    $positionsItemActive = $item->isActive;
                    break;
                }
            }
            $this->assert($positionsItemActive, 'Menüpunkt Organisatorische Stellen ist auf /admin/settings/positions/9 als aktiv markiert');
        } finally {
            unset($_ENV['MODULE_IRM_ENABLED']);
            ModuleManagementService::clearCache();
        }
    }

    private function testAppProcurementLoadsPositionsRegardlessOfIrmModule(): void
    {
        $ctrlContent = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/AppProcurementController.php');
        $this->assert(
            !str_contains($ctrlContent, '$isIrmEnabled ? $this->irmRepository->findAllPositions(true) : []'),
            'AppProcurementController blendet aktive Stellen bei deaktiviertem IRM nicht mehr aus'
        );
    }

    /**
     * @param list<RecordAuditLogDto> $audits
     */
    private function createMockAuditLogger(array &$audits): AuditLoggerService
    {
        $repo = new class($this->pdo, $audits) extends AuditLogRepository {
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
}
