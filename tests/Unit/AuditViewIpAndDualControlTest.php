<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Session;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\ExportDocumentDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ReportExportRequestDto;
use App\DTOs\RequestPermissionGrantDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\ExportFormat;
use App\Enums\PermissionGrantStatus;
use App\Enums\ReportType;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\PermissionGrantRequest;
use App\Models\Role;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\ReportingRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\ReportingService;
use App\Services\RoleService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(MockPdo::class)) {
    class MockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
    }
}

/**
 * Unit-Test-Suite für die Steuerung der IP-Sichtbarkeit über ein separates Recht (audit.view_ip)
 * sowie die Rechtevergabe über ein technisches Vier-Augen-Prinzip (Dual Control).
 */
final class AuditViewIpAndDualControlTest
{
    private int $assertions = 0;
    private MockPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->pdo = new MockPdo();
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-24 12:00:00');
            }
        };
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für IP-Sichtbarkeit & technisches Vier-Augen-Prinzip (audit.view_ip)...\n";

        $this->testSessionStrictPermissionEnforcement();
        $this->testReportingServiceMasksIpWithoutPermission();
        $this->testReportingServiceRevealsIpWithPermission();
        $this->testRoleServiceCreatesDualControlRequestWhenAddingAuditViewIp();
        $this->testSelfApprovalIsBlockedByFourEyesPrinciple();
        $this->testSecondUserApprovesDualControlRequest();
        $this->testSecondUserRejectsDualControlRequest();
        $this->testRevokingPermissionImmediateAndMarksRevoked();

        echo "✅ [OK] AuditViewIpAndDualControlTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    /**
     * Testet, dass audit.view_ip ein striktes Recht ist:
     * Selbst Admins erhalten es nicht per Wildcard, sondern es muss explizit in Session::permissions aktiv sein.
     */
    public function testSessionStrictPermissionEnforcement(): void
    {
        $_SESSION = [];

        // 1. Nicht eingeloggt -> false
        $this->assertFalse(Session::hasPermission('audit.view_ip'), 'Nicht eingeloggter Nutzer hat keine IP-Sichtbarkeit.');

        // 2. Eingeloggt als Revisor OHNE audit.view_ip
        $_SESSION['user_id'] = 10;
        $_SESSION['role_slug'] = 'revisor';
        $_SESSION['permissions'] = ['audit.view', 'ticket.view.all'];

        $this->assertFalse(Session::hasPermission('audit.view_ip'), 'Revisor ohne audit.view_ip darf keine IPs sehen.');
        $this->assertTrue(Session::hasPermission('audit.view'), 'Revisor mit audit.view hat regulären Revisionszugriff.');

        // 3. Eingeloggt als Revisor MIT audit.view_ip (nach 4-Augen-Freigabe)
        $_SESSION['permissions'] = ['audit.view', 'ticket.view.all', 'audit.view_ip'];
        $this->assertTrue(Session::hasPermission('audit.view_ip'), 'Revisor mit genehmigtem audit.view_ip darf IPs sehen.');

        // 4. Eingeloggt als Admin OHNE audit.view_ip in permissions
        // WICHTIG: Das Vier-Augen-Prinzip erfordert, dass Admins die IP-Sichtbarkeit NICHT pauschal per Wildcard erhalten!
        $_SESSION['role_slug'] = 'admin';
        $_SESSION['permissions'] = ['user.manage', 'role.manage', 'system.settings'];
        $this->assertFalse(Session::hasPermission('audit.view_ip'), 'Admin ohne audit.view_ip wird durch STRICT_PERMISSIONS blockiert.');
        $this->assertTrue(Session::hasPermission('any.random.perm'), 'Admin hat für reguläre Rechte weiterhin Wildcard-Zugriff.');

        // 5. Admin MIT audit.view_ip
        $_SESSION['permissions'][] = 'audit.view_ip';
        $this->assertTrue(Session::hasPermission('audit.view_ip'), 'Admin mit explizit vergebenem audit.view_ip darf IPs sehen.');

        $_SESSION = [];
    }

    /**
     * Testet, dass ReportingService im Audit-Compliance-Export die IP-Adressen auf [Verborgen] maskiert,
     * wenn der anfordernde Nutzer das Recht audit.view_ip nicht besitzt.
     */
    public function testReportingServiceMasksIpWithoutPermission(): void
    {
        $_SESSION = [];
        $_SESSION['user_id'] = 5;
        $_SESSION['role_slug'] = 'revisor';
        $_SESSION['permissions'] = ['audit.view', 'report.export']; // KEIN audit.view_ip

        $reportingRepo = new class($this->pdo) extends ReportingRepository {
            public function findAuditLogsForExport(?string $startDate = null, ?string $endDate = null): array {
                return [
                    [
                        'id' => 101,
                        'created_at' => '2026-10-24 10:00:00',
                        'action' => 'ticket_status_changed',
                        'ip_address' => '192.168.1.100',
                    ],
                ];
            }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $service = new ReportingService($reportingRepo, $auditLogger, $this->clock);

        $dto = new ReportExportRequestDto(
            reportType: ReportType::AUDIT_COMPLIANCE,
            format: ExportFormat::CSV,
            userId: 5,
        );

        $export = $service->generateExport($dto);
        $this->assertFalse(str_contains($export->content, '192.168.1.100'), 'Echte IP darf ohne Recht nicht im Export erscheinen.');
        $this->assertTrue(str_contains($export->content, '[Verborgen]'), 'Maskierung [Verborgen] muss im Export enthalten sein.');

        $_SESSION = [];
    }

    /**
     * Testet, dass ReportingService die IP-Adresse unmaskiert ausgibt, wenn audit.view_ip vorhanden ist.
     */
    public function testReportingServiceRevealsIpWithPermission(): void
    {
        $_SESSION = [];
        $_SESSION['user_id'] = 5;
        $_SESSION['role_slug'] = 'revisor';
        $_SESSION['permissions'] = ['audit.view', 'report.export', 'audit.view_ip'];

        $reportingRepo = new class($this->pdo) extends ReportingRepository {
            public function findAuditLogsForExport(?string $startDate = null, ?string $endDate = null): array {
                return [
                    [
                        'id' => 101,
                        'created_at' => '2026-10-24 10:00:00',
                        'action' => 'ticket_status_changed',
                        'ip_address' => '192.168.1.100',
                    ],
                ];
            }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $service = new ReportingService($reportingRepo, $auditLogger, $this->clock);

        $dto = new ReportExportRequestDto(
            reportType: ReportType::AUDIT_COMPLIANCE,
            format: ExportFormat::CSV,
            userId: 5,
        );

        $export = $service->generateExport($dto);
        $this->assertTrue(str_contains($export->content, '192.168.1.100'), 'Echte IP muss bei vorhandenem Recht exportiert werden.');

        $_SESSION = [];
    }

    /**
     * Testet, dass die Vergabe von audit.view_ip an eine Rolle über updatePermissions
     * nicht sofort aktiv wird, sondern einen 4-Augen-Freigabeantrag erzeugt.
     */
    public function testRoleServiceCreatesDualControlRequestWhenAddingAuditViewIp(): void
    {
        $role = new Role(
            id: 5,
            slug: 'revisor',
            name: 'Revisor',
            description: 'Prüf- und Auditrolle',
            baseRole: UserRole::REVISOR,
            isSystem: true,
            createdAt: $this->clock->now(),
            permissionSlugs: ['audit.view', 'ticket.view.all']
        );

        $syncedPermIds = [];
        $roleRepo = new class($this->pdo, $role, $syncedPermIds) extends RoleRepository {
            public function __construct(PDO $pdo, private Role $role, public array &$syncRef) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?Role {
                return $this->role;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return $this->role->permissionSlugs;
            }
            public function syncPermissions(int $roleId, array $permissionIds): void {
                $this->syncRef = $permissionIds;
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findIdsBySlugs(array $slugs): array {
                // Gibt IDs für übergebene Slugs zurück
                $map = ['audit.view' => 10, 'ticket.view.all' => 11, 'audit.view_ip' => 99];
                $ids = [];
                foreach ($slugs as $s) {
                    if (isset($map[$s])) {
                        $ids[] = $map[$s];
                    }
                }
                return $ids;
            }
        };

        $insertedRequests = [];
        $grantRepo = new class($this->pdo, $insertedRequests) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public array &$reqRef) {
                parent::__construct($pdo);
            }
            public function findPendingByRoleAndPermission(int $roleId, string $permissionSlug): ?PermissionGrantRequest {
                return null; // Bisher kein pendenter Antrag
            }
            public function insert(RequestPermissionGrantDto $dto, DateTimeImmutable $nowUtc): int {
                $this->reqRef[] = $dto;
                return count($this->reqRef);
            }
            public function revokeForRoleAndPermission(int $roleId, string $permissionSlug, DateTimeImmutable $nowUtc): void {}
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $roleService = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo);

        // Versuch, audit.view_ip hinzuzufügen
        $dto = new UpdateRolePermissionsDto(
            roleId: 5,
            permissionSlugs: ['audit.view', 'ticket.view.all', 'audit.view_ip'],
            actorUserId: 1, // Admin 1
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit'
        );

        $result = $roleService->updatePermissions($dto);

        $this->assertTrue($result['dual_control_requested'], 'Rückgabe muss dual_control_requested = true signalisieren.');
        $this->assertSame(['audit.view_ip'], $result['requested_permissions'], 'Angefordertes Recht muss audit.view_ip sein.');

        // In role_permissions dürfen nur die regulären Rechte gelandet sein (NICHT audit.view_ip!)
        $this->assertSame([10, 11], $syncedPermIds, 'audit.view_ip (ID 99) darf NICHT direkt in role_permissions synchronisiert worden sein.');

        // Ein Freigabeantrag muss im Repository erstellt worden sein
        $this->assertSame(1, count($insertedRequests), 'Genau ein Freigabeantrag muss angelegt worden sein.');
        $this->assertSame('audit.view_ip', $insertedRequests[0]->permissionSlug, 'Antrag muss für audit.view_ip sein.');
        $this->assertSame(5, $insertedRequests[0]->roleId, 'Antrag für Rolle 5 (Revisor).');
        $this->assertSame(1, $insertedRequests[0]->requestedByUserId, 'Antragsteller ist Admin 1.');

        // Audit-Trail prüfen
        $actions = array_map(fn($a) => $a->action, $audits);
        $this->assertTrue(in_array('permission_grant_requested', $actions, true), 'Audit-Log für permission_grant_requested muss geschrieben sein.');
    }

    /**
     * Testet die zentrale Regel des Vier-Augen-Prinzips:
     * Der Antragsteller (Erstes Auge) kann seinen eigenen Antrag niemals selbst genehmigen!
     */
    public function testSelfApprovalIsBlockedByFourEyesPrinciple(): void
    {
        $existingRequest = new PermissionGrantRequest(
            id: 42,
            permissionSlug: 'audit.view_ip',
            roleId: 5,
            requestedByUserId: 1, // Beantragt von Admin 1
            status: PermissionGrantStatus::PENDING,
            reason: 'Prüfzwecke',
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: $this->clock->now(),
            updatedAt: $this->clock->now(),
        );

        $grantRepo = new class($this->pdo, $existingRequest) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, private PermissionGrantRequest $req) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?PermissionGrantRequest {
                return $this->req;
            }
        };

        $roleRepo = new class($this->pdo) extends RoleRepository {};
        $permRepo = new class($this->pdo) extends PermissionRepository {};
        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $roleService = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo);

        // Admin 1 versucht, seinen EIGENEN Antrag freizugeben
        $dto = new DecidePermissionGrantDto(
            requestId: 42,
            reviewerUserId: 1, // GLEICHER BENUTZER WIE ANTRAGSTELLER!
            decision: PermissionGrantStatus::APPROVED,
            comment: 'Ich genehmige mir das selbst',
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit'
        );

        $caught = false;
        try {
            $roleService->decidePermissionGrant($dto);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Vier-Augen-Prinzip verletzt'), 'Fehlermeldung muss auf Vier-Augen-Prinzip hinweisen.');
        }

        $this->assertTrue($caught, 'Selbstfreigabe MUSS mit ValidationException abgewiesen werden.');
    }

    /**
     * Testet, dass ein ZWEITER berechtigter Benutzer den Antrag erfolgreich genehmigt
     * und das Recht audit.view_ip anschließend in role_permissions aktiviert wird.
     */
    public function testSecondUserApprovesDualControlRequest(): void
    {
        $existingRequest = new PermissionGrantRequest(
            id: 42,
            permissionSlug: 'audit.view_ip',
            roleId: 5,
            requestedByUserId: 1, // Admin 1
            status: PermissionGrantStatus::PENDING,
            reason: 'Audit',
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: $this->clock->now(),
            updatedAt: $this->clock->now(),
        );

        $updatedStatus = null;
        $updatedReviewer = null;
        $grantRepo = new class($this->pdo, $existingRequest, $updatedStatus, $updatedReviewer) extends PermissionGrantRequestRepository {
            public function __construct(
                PDO $pdo,
                private PermissionGrantRequest $req,
                public ?PermissionGrantStatus &$statusRef,
                public ?int &$reviewerRef
            ) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?PermissionGrantRequest {
                if ($this->statusRef !== null) {
                    return new PermissionGrantRequest(
                        id: 42,
                        permissionSlug: 'audit.view_ip',
                        roleId: 5,
                        requestedByUserId: 1,
                        status: $this->statusRef,
                        reason: 'Audit',
                        reviewedByUserId: $this->reviewerRef,
                        reviewedAt: new DateTimeImmutable('2026-10-24 12:00:00'),
                        reviewComment: 'Freigabe OK',
                        createdAt: new DateTimeImmutable('2026-10-24 12:00:00'),
                        updatedAt: new DateTimeImmutable('2026-10-24 12:00:00'),
                    );
                }
                return $this->req;
            }
            public function updateDecision(int $id, PermissionGrantStatus $status, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                $this->statusRef = $status;
                $this->reviewerRef = $reviewerUserId;
            }
        };

        $assignedPermissions = [];
        $roleRepo = new class($this->pdo, $assignedPermissions) extends RoleRepository {
            public function __construct(PDO $pdo, public array &$assignedRef) {
                parent::__construct($pdo);
            }
            public function assignPermission(int $roleId, int $permissionId): void {
                $this->assignedRef[] = ['role_id' => $roleId, 'permission_id' => $permissionId];
            }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findIdsBySlugs(array $slugs): array {
                return [99]; // ID von audit.view_ip
            }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $userRepo = $this->createMockAdminUserRepo(2);
        $roleService = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo, $userRepo);

        // Admin 2 (Zweites Auge!) genehmigt den Antrag
        $dto = new DecidePermissionGrantDto(
            requestId: 42,
            reviewerUserId: 2, // ANDERER BENUTZER (Admin 2)
            decision: PermissionGrantStatus::APPROVED,
            comment: 'Freigabe nach Prüfung erteilt',
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit'
        );

        $result = $roleService->decidePermissionGrant($dto);

        $this->assertSame(PermissionGrantStatus::APPROVED, $result->status, 'Status muss APPROVED sein.');
        $this->assertSame(2, $result->reviewedByUserId, 'Reviewer muss Admin 2 sein.');
        $this->assertSame([['role_id' => 5, 'permission_id' => 99]], $assignedPermissions, 'Recht 99 muss Rolle 5 zugewiesen worden sein.');

        // Audit-Log prüfen
        $actions = array_map(fn($a) => $a->action, $audits);
        $this->assertTrue(in_array('permission_grant_approved', $actions, true), 'Audit-Log permission_grant_approved muss geschrieben sein.');
    }

    /**
     * Testet, dass ein Zweitprüfer den Antrag ablehnen kann.
     * In diesem Fall wird audit.view_ip der Rolle NICHT zugewiesen.
     */
    public function testSecondUserRejectsDualControlRequest(): void
    {
        $existingRequest = new PermissionGrantRequest(
            id: 42,
            permissionSlug: 'audit.view_ip',
            roleId: 5,
            requestedByUserId: 1, // Admin 1
            status: PermissionGrantStatus::PENDING,
            reason: 'Audit',
            reviewedByUserId: null,
            reviewedAt: null,
            reviewComment: null,
            createdAt: $this->clock->now(),
            updatedAt: $this->clock->now(),
        );

        $updatedStatus = null;
        $grantRepo = new class($this->pdo, $existingRequest, $updatedStatus) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, private PermissionGrantRequest $req, public ?PermissionGrantStatus &$statusRef) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?PermissionGrantRequest {
                if ($this->statusRef !== null) {
                    return new PermissionGrantRequest(
                        id: 42,
                        permissionSlug: 'audit.view_ip',
                        roleId: 5,
                        requestedByUserId: 1,
                        status: $this->statusRef,
                        reason: 'Audit',
                        reviewedByUserId: 2,
                        reviewedAt: new DateTimeImmutable('2026-10-24 12:00:00'),
                        reviewComment: 'Abgelehnt',
                        createdAt: new DateTimeImmutable('2026-10-24 12:00:00'),
                        updatedAt: new DateTimeImmutable('2026-10-24 12:00:00'),
                    );
                }
                return $this->req;
            }
            public function updateDecision(int $id, PermissionGrantStatus $status, int $reviewerUserId, ?string $comment, DateTimeImmutable $nowUtc): void {
                $this->statusRef = $status;
            }
        };

        $assignedPermissions = [];
        $roleRepo = new class($this->pdo, $assignedPermissions) extends RoleRepository {
            public function __construct(PDO $pdo, public array &$assignedRef) { parent::__construct($pdo); }
            public function assignPermission(int $roleId, int $permissionId): void {
                $this->assignedRef[] = $permissionId;
            }
        };
        $permRepo = new class($this->pdo) extends PermissionRepository {};

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $userRepo = $this->createMockAdminUserRepo(2);
        $roleService = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo, $userRepo);

        $dto = new DecidePermissionGrantDto(
            requestId: 42,
            reviewerUserId: 2,
            decision: PermissionGrantStatus::REJECTED,
            comment: 'Keine geschäftliche Notwendigkeit',
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit'
        );

        $result = $roleService->decidePermissionGrant($dto);

        $this->assertSame(PermissionGrantStatus::REJECTED, $result->status, 'Status muss REJECTED sein.');
        $this->assertSame([], $assignedPermissions, 'Bei Ablehnung darf KEINE Zuweisung in role_permissions erfolgen.');

        $actions = array_map(fn($a) => $a->action, $audits);
        $this->assertTrue(in_array('permission_grant_rejected', $actions, true), 'Audit-Log permission_grant_rejected muss geschrieben sein.');
    }

    /**
     * Testet, dass das Entziehen von audit.view_ip sofort wirksam wird und etwaige offene
     * 4-Augen-Anträge auf 'revoked' setzt.
     */
    public function testRevokingPermissionImmediateAndMarksRevoked(): void
    {
        $role = new Role(
            id: 5,
            slug: 'revisor',
            name: 'Revisor',
            description: 'Prüf- und Auditrolle',
            baseRole: UserRole::REVISOR,
            isSystem: true,
            createdAt: $this->clock->now(),
            permissionSlugs: ['audit.view', 'audit.view_ip']
        );

        $syncedIds = [];
        $roleRepo = new class($this->pdo, $role, $syncedIds) extends RoleRepository {
            public function __construct(PDO $pdo, private Role $role, public array &$ref) { parent::__construct($pdo); }
            public function findById(int $id): ?Role { return $this->role; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->role->permissionSlugs; }
            public function syncPermissions(int $roleId, array $permissionIds): void { $this->ref = $permissionIds; }
        };

        $permRepo = new class($this->pdo) extends PermissionRepository {
            public function findIdsBySlugs(array $slugs): array {
                return [10]; // nur noch audit.view
            }
        };

        $revokedCalls = [];
        $grantRepo = new class($this->pdo, $revokedCalls) extends PermissionGrantRequestRepository {
            public function __construct(PDO $pdo, public array &$revRef) { parent::__construct($pdo); }
            public function revokeForRoleAndPermission(int $roleId, string $permissionSlug, DateTimeImmutable $nowUtc): void {
                $this->revRef[] = ['role_id' => $roleId, 'perm' => $permissionSlug];
            }
        };

        $audits = [];
        $auditLogger = $this->createMockAuditLogger($audits);
        $roleService = new RoleService($this->pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo);

        // Entferne audit.view_ip
        $dto = new UpdateRolePermissionsDto(
            roleId: 5,
            permissionSlugs: ['audit.view'], // audit.view_ip weggelassen
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'PHPUnit'
        );

        $result = $roleService->updatePermissions($dto);

        $this->assertFalse($result['dual_control_requested'], 'Kein neuer 4-Augen-Antrag bei Entzug.');
        $this->assertSame([10], $syncedIds, 'Nur noch audit.view aktiv.');
        $this->assertSame([['role_id' => 5, 'perm' => 'audit.view_ip']], $revokedCalls, 'revokeForRoleAndPermission muss aufgerufen worden sein.');
    }

    private function createMockAdminUserRepo(int $adminUserId): UserRepository
    {
        $admin = new User(
            id:                  $adminUserId,
            roleId:              1,
            role:                UserRole::ADMIN,
            roleName:            'Administrator',
            username:            'admin' . $adminUserId,
            email:               "admin{$adminUserId}@example.com",
            passwordHash:        'hash',
            firstName:           'Admin',
            lastName:            'Zwei',
            department:          'IT',
            phone:               null,
            isActive:            true,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $this->clock->now(),
            updatedAt:           $this->clock->now(),
            roleSlug:            'admin',
        );

        return new class($this->pdo, $admin) extends UserRepository {
            public function __construct(PDO $pdo, private User $admin) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                return $id === $this->admin->id ? $this->admin : null;
            }
        };
    }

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

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = is_scalar($expected) ? (string)$expected : json_encode($expected);
            $actStr = is_scalar($actual) ? (string)$actual : json_encode($actual);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new AuditViewIpAndDualControlTest())->runAll();
}
