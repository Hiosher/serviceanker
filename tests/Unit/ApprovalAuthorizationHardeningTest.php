<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Session;
use App\DTOs\DecideApprovalDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\DecideChangeApprovalDto;
use App\DTOs\Procurement\SubmitGateDecisionDto;
use App\DTOs\Procurement\SubmitGateVoteDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestEntitlementDto;
use App\DTOs\RequestPermissionGrantDto;
use App\DTOs\UpdateDualControlPermissionsDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ApprovalStatus;
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmProvisioningAction;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Enums\Priority;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementGateVote;
use App\Models\AppProcurementRequest;
use App\Models\ChangeApproval;
use App\Models\ChangeRequest;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmUserEntitlement;
use App\Models\Permission;
use App\Models\PermissionGrantRequest;
use App\Models\Role;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketApprovalVote;
use App\Models\User;
use App\Models\UserDeputy;
use App\Models\UserPosition;
use App\Repositories\AppProcurementBlueprintRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementAccessService;
use App\Services\AppProcurementService;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use App\Services\ChangeWorkflowService;
use App\Services\IrmService;
use App\Services\RoleService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\F079MockPdo')) {
    /**
     * Zero-Dependency In-Memory PDO für F-079-Tests:
     * Bedient echte PermissionRepository-, UserDeputyRepository-, ChangeWorkflowRepository- und IrmRepository-Abfragen
     * ohne externe PDO-Erweiterungen.
     */
    final class F079MockPdo extends PDO
    {
        public bool $inTx = false;
        /** @var array<int, list<string>> role_id => permission slugs */
        public array $rolePermissions = [];
        /** @var array<int, User> */
        public array $users = [];
        /** @var list<array<string, mixed>> */
        public array $deputyRows = [];
        /** @var list<array{sql: string, params: array<string, mixed>}> */
        public array $executedQueries = [];

        public function __construct() {}
        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string { return '1'; }
        public function getAttribute(int $attribute): mixed
        {
            return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : null;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new class($this, $query) extends PDOStatement {
                /** @var list<array<string, mixed>> */
                private array $rows = [];
                private int $idx = 0;

                public function __construct(private F079MockPdo $pdo, private string $sql) {}

                public function execute(?array $params = null): bool
                {
                    $bound = $params ?? [];
                    $this->pdo->executedQueries[] = ['sql' => $this->sql, 'params' => $bound];
                    $this->rows = [];
                    $this->idx = 0;

                    // PermissionRepository::findSlugsByRoleId() / direct role_permissions query
                    if (str_contains($this->sql, 'role_permissions') && str_contains($this->sql, 'permissions')) {
                        $roleId = (int) ($bound[':role_id'] ?? $bound[':rid'] ?? $bound[0] ?? 0);
                        $slugs = $this->pdo->rolePermissions[$roleId] ?? [];
                        if (str_contains($this->sql, 'approval.override') || isset($bound[':slug'])) {
                            $targetSlug = (string) ($bound[':slug'] ?? 'approval.override');
                            if (in_array($targetSlug, $slugs, true)) {
                                $this->rows = [['slug' => $targetSlug, 'cnt' => 1, '1' => 1]];
                            }
                        } else {
                            foreach ($slugs as $slug) {
                                $this->rows[] = ['slug' => $slug];
                            }
                        }
                        return true;
                    }

                    // UserRepository::findById() inside services when constructed ad-hoc from PDO
                    if (str_contains($this->sql, 'FROM `users`') && str_contains($this->sql, 'WHERE u.`id` = :id')) {
                        $uid = (int) ($bound[':id'] ?? 0);
                        $u = $this->pdo->users[$uid] ?? null;
                        if ($u !== null) {
                            $this->rows[] = [
                                'id'                    => $u->id,
                                'role_id'               => $u->roleId,
                                'role_slug'             => $u->roleSlug,
                                'base_role'             => $u->role->value,
                                'role_name'             => $u->roleName,
                                'username'              => $u->username,
                                'email'                 => $u->email,
                                'password_hash'         => $u->passwordHash,
                                'first_name'            => $u->firstName,
                                'last_name'             => $u->lastName,
                                'department'            => $u->department,
                                'phone'                 => $u->phone,
                                'is_active'             => $u->isActive ? 1 : 0,
                                'is_anonymized'         => $u->isAnonymized ? 1 : 0,
                                'anonymized_at'         => null,
                                'failed_login_attempts' => 0,
                                'locked_until'          => null,
                                'last_login_at'         => null,
                                'must_change_password'  => 0,
                                'mfa_totp_enabled'      => 0,
                                'mfa_totp_secret'       => null,
                                'mfa_recovery_codes'    => null,
                                'preferred_locale'      => null,
                                'ui_preferences'        => null,
                                'created_at'            => '2026-12-01 00:00:00',
                                'updated_at'            => '2026-12-01 00:00:00',
                            ];
                        }
                        return true;
                    }

                    // UserDeputyRepository::findDeputiesForUser() / findPrincipalsForDeputy() / findByPair()
                    if (str_contains($this->sql, 'user_deputies')) {
                        $filterUserId = isset($bound[':user_id']) ? (int) $bound[':user_id'] : null;
                        $filterDeputyId = isset($bound[':deputy_user_id']) ? (int) $bound[':deputy_user_id'] : null;
                        foreach ($this->pdo->deputyRows as $row) {
                            if ($filterUserId !== null && (int) $row['user_id'] !== $filterUserId) {
                                continue;
                            }
                            if ($filterDeputyId !== null && (int) $row['deputy_user_id'] !== $filterDeputyId) {
                                continue;
                            }
                            $this->rows[] = $row;
                        }
                        return true;
                    }

                    return true;
                }

                public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                {
                    if (!isset($this->rows[$this->idx])) {
                        return false;
                    }
                    $row = $this->rows[$this->idx++];
                    if ($mode === PDO::FETCH_COLUMN) {
                        return array_values($row)[0] ?? false;
                    }
                    return $row;
                }

                public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                {
                    if ($mode === PDO::FETCH_COLUMN) {
                        return array_map(static fn(array $r) => array_values($r)[0] ?? null, $this->rows);
                    }
                    return $this->rows;
                }

                public function fetchColumn(int $column = 0): mixed
                {
                    if (!isset($this->rows[$this->idx])) {
                        return false;
                    }
                    $row = array_values($this->rows[$this->idx++]);
                    return $row[$column] ?? false;
                }

                public function rowCount(): int
                {
                    return count($this->rows);
                }
            };
        }
    }
}

/**
 * Umfassende Unit-Test-Suite für Feature F-079:
 * - Strikte Zuweisungspflicht bei Genehmigungen (Entfall von Admin-/Teamlead-/Manage-Pauschal-Overrides)
 * - Optionales, nicht standardmäßig vergebenes 4AP-Sonderrecht `approval.override` (STRICT_PERMISSIONS & DUAL_CONTROL_PERMISSIONS)
 * - Pflichtbegründung, Selbstgenehmigungs-Sperre, vertrauliche Service-Center-Isolation, Mehr-Augen-Quorum (Einzelstimme),
 *   persistentes `is_override`-Flag & Audit-Tagging über alle 4 Domänen:
 *   1) Tickets & Service Requests (inkl. Ad-hoc & IRM-Fallback ohne admin)
 *   2) Change Management / CAB (inkl. user_deputies in Repo & Service)
 *   3) Anwendungsbeschaffung / Prüf-Gates (AccessService & Service)
 *   4) IRM-Rezertifizierungskampagnen (inkl. user_deputies in Repo & Service)
 */
final class ApprovalAuthorizationHardeningTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-12 12:00:00', new DateTimeZone('UTC'));
        $fixedNow = $this->now;
        $this->clock = new class($fixedNow) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    public function runAll(): void
    {
        $this->testStrictPermissionAndDualControlFoundation();
        $this->testTicketApprovalsStrictAssignmentDeputiesAndOverride();
        $this->testIrmAccessRequestFallbacksWithoutAdmin();
        $this->testChangeApprovalsStrictAssignmentDeputiesAndOverride();
        $this->testProcurementGateStrictAssignmentAndOverride();
        $this->testIrmCertificationStrictReviewerDeputiesAndOverride();
        $this->testRouteHarmonizationAndMultiDbmsMigrationParity();

        echo "✅ [OK] ApprovalAuthorizationHardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    // =========================================================================
    // 1. Core RBAC, STRICT_PERMISSIONS & 4AP-Grundlagen
    // =========================================================================

    private function testStrictPermissionAndDualControlFoundation(): void
    {
        $this->assertTrue(in_array('approval.override', Session::STRICT_PERMISSIONS, true), 'approval.override ist in Session::STRICT_PERMISSIONS registriert');
        $this->assertTrue(in_array('approval.override', RoleService::DUAL_CONTROL_PERMISSIONS, true), 'approval.override ist in RoleService::DUAL_CONTROL_PERMISSIONS registriert');

        $_SESSION = [
            'user_id'     => 1,
            'role_slug'   => 'admin',
            'permissions' => ['user.manage', 'role.manage', 'system.settings', 'approval.decide'],
        ];
        $this->assertFalse(Session::hasPermission('approval.override'), 'Admin erhält approval.override nicht per Wildcard');

        $_SESSION['permissions'][] = 'approval.override';
        $this->assertTrue(Session::hasPermission('approval.override'), 'Admin mit explizitem approval.override besitzt das Recht');

        $_SESSION = [
            'user_id'     => 9,
            'role_slug'   => 'revisor',
            'permissions' => ['approval.decide'],
        ];
        $this->assertFalse(Session::hasPermission('approval.override'), 'Revisor ohne approval.override besitzt das Recht nicht');
        $_SESSION = [];

        // RoleService: 4AP-Entfernung auf approval.override wird blockiert; Vergabe erzeugt 4AP-Antrag
        $pdo = $this->createFixturePdo();
        $adminRole = new Role(1, 'admin', 'Administrator', null, true, UserRole::ADMIN, $this->now, ['user.manage', 'role.manage', 'system.settings', 'approval.decide']);
        $overridePerm = new Permission(5, 'approval.override', 'approval', 'Übergeordnet genehmigen (4AP)', $this->now, true);

        $syncedIds = null;
        $roleRepo = new class($pdo, $adminRole, $syncedIds) extends RoleRepository {
            public function __construct(PDO $p, private Role $r, public ?array &$synced) { parent::__construct($p); }
            public function findById(int $id): ?Role { return $id === 1 ? $this->r : null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->r->permissionSlugs; }
            public function syncPermissions(int $roleId, array $permissionIds): void { $this->synced = $permissionIds; }
        };

        $permRepo = new class($pdo, $overridePerm, $this->now) extends PermissionRepository {
            public function __construct(PDO $p, private Permission $ov, private DateTimeImmutable $now) { parent::__construct($p); }
            public function findAll(): array {
                return [
                    new Permission(1, 'user.manage', 'admin', 'Benutzer', $this->now, true),
                    new Permission(2, 'role.manage', 'admin', 'Rollen', $this->now, true),
                    new Permission(3, 'system.settings', 'admin', 'Einstellungen', $this->now, true),
                    new Permission(4, 'approval.decide', 'approval', 'Genehmigen', $this->now, false),
                    $this->ov,
                    new Permission(6, 'audit.view_ip', 'audit', 'IP', $this->now, true),
                ];
            }
            public function findById(int $id): ?Permission { return $id === 5 ? $this->ov : null; }
            public function findBySlug(string $slug): ?Permission { return $slug === 'approval.override' ? $this->ov : null; }
            public function findDualControlSlugs(): array { return ['audit.view_ip', 'approval.override', 'user.manage', 'role.manage', 'system.settings']; }
            public function findIdsBySlugs(array $slugs): array {
                $map = ['user.manage' => 1, 'role.manage' => 2, 'system.settings' => 3, 'approval.decide' => 4, 'approval.override' => 5];
                $out = [];
                foreach ($slugs as $s) {
                    if (isset($map[$s])) {
                        $out[] = $map[$s];
                    }
                }
                return $out;
            }
        };

        $grantRequests = [];
        $grantRepo = new class($pdo, $grantRequests) extends PermissionGrantRequestRepository {
            public function __construct(PDO $p, public array &$reqs) { parent::__construct($p); }
            public function findPendingByRoleAndPermission(int $roleId, string $permissionSlug): ?PermissionGrantRequest { return null; }
            public function insert(RequestPermissionGrantDto $dto, DateTimeImmutable $nowUtc): int {
                $this->reqs[] = $dto;
                return count($this->reqs);
            }
        };

        $userRepo = $this->createUserRepo($pdo);
        $audits = [];
        $auditLogger = $this->createAuditLogger($pdo, $audits);
        $roleService = new RoleService($pdo, $roleRepo, $permRepo, $auditLogger, $this->clock, $grantRepo, $userRepo);

        // 4AP-Flag von approval.override darf nicht entfernt werden
        $blockedRemoval = false;
        try {
            $roleService->updateDualControlPermissions(new UpdateDualControlPermissionsDto(
                actorUserId: 1,
                dualControlSlugs: ['audit.view_ip', 'user.manage', 'role.manage', 'system.settings'],
                ipAddress: '127.0.0.1',
                userAgent: 'UnitTest',
            ));
        } catch (ValidationException) {
            $blockedRemoval = true;
        }
        $this->assertTrue($blockedRemoval, 'Entfernen der 4AP-Pflicht für approval.override wird durch RoleService blockiert');

        // Vergabe an admin erzeugt pending 4AP-Antrag und synct ID 5 NICHT direkt
        $roleService->updatePermissions(new UpdateRolePermissionsDto(
            roleId: 1,
            permissionSlugs: ['user.manage', 'role.manage', 'system.settings', 'approval.decide', 'approval.override'],
            actorUserId: 1,
            ipAddress: '127.0.0.1',
            userAgent: 'UnitTest',
            actorBaseRole: UserRole::ADMIN,
        ));
        $this->assertTrue(count($grantRequests) === 1 && $grantRequests[0]->permissionSlug === 'approval.override', 'Vergabe von approval.override erzeugt einen 4AP-Freigabeantrag');
        $this->assertFalse(in_array(5, $syncedIds ?? [], true), 'approval.override wird vor 4AP-Zweitfreigabe nicht direkt zugewiesen');
    }

    // =========================================================================
    // 2. Tickets & Service Requests (ApprovalWorkflowService)
    // =========================================================================

    private function testTicketApprovalsStrictAssignmentDeputiesAndOverride(): void
    {
        $pdo = $this->createFixturePdo();
        $now = $this->now;

        $tickets = [
            100 => $this->makeTicket(100, 'SRQ#2026-000100', requesterId: 4, serviceCenterId: 1),
            101 => $this->makeTicket(101, 'SRQ#2026-000101', requesterId: 6, serviceCenterId: 1),
            102 => $this->makeTicket(102, 'HR#2026-000102', requesterId: 4, serviceCenterId: 2),
        ];

        $approvals = [
            1 => new TicketApproval(
                id: 1, ticketId: 100, stepNumber: 1, approverId: 2, approverName: 'Alice Approver',
                roleSlug: 'approver', status: ApprovalStatus::PENDING, comment: null, decidedAt: null,
                createdAt: $now, approverSource: 'user', requiredApprovalsCount: 1,
            ),
            2 => new TicketApproval(
                id: 2, ticketId: 101, stepNumber: 1, approverId: 2, approverName: 'Alice Approver',
                roleSlug: 'approver', status: ApprovalStatus::PENDING, comment: null, decidedAt: null,
                createdAt: $now, approverSource: 'user', requiredApprovalsCount: 1,
            ),
            3 => new TicketApproval(
                id: 3, ticketId: 100, stepNumber: 2, approverId: 2, approverName: 'Alice Approver',
                roleSlug: 'approver', status: ApprovalStatus::PENDING, comment: null, decidedAt: null,
                createdAt: $now, approverSource: 'user', isAdhoc: true, requestedByUserId: 6,
                requiredApprovalsCount: 1,
            ),
            4 => new TicketApproval(
                id: 4, ticketId: 102, stepNumber: 1, approverId: 2, approverName: 'Alice Approver',
                roleSlug: 'approver', status: ApprovalStatus::PENDING, comment: null, decidedAt: null,
                createdAt: $now, approverSource: 'user', requiredApprovalsCount: 1,
            ),
            5 => new TicketApproval(
                id: 5, ticketId: 100, stepNumber: 3, approverId: null, approverName: null,
                roleSlug: 'approver', status: ApprovalStatus::PENDING, comment: null, decidedAt: null,
                createdAt: $now, approverSource: 'custom_group', customGroupId: 1, customGroupName: 'Einkauf-Gremium',
                isAdhoc: true, requiredApprovalsCount: 2,
            ),
        ];
        $votes = [];

        $cmdbRepo = new class($pdo, $approvals, $votes) extends CmdbRepository {
            public function __construct(PDO $p, public array &$approvals, public array &$votes) { parent::__construct($p); }
            public function findApprovalById(int $id): ?TicketApproval {
                $a = $this->approvals[$id] ?? null;
                if ($a === null) return null;
                $v = $this->votes[$id] ?? [];
                $approvedCount = count(array_filter($v, static fn(TicketApprovalVote $x) => $x->decision === ApprovalStatus::APPROVED));
                return new TicketApproval(
                    id: $a->id, ticketId: $a->ticketId, stepNumber: $a->stepNumber,
                    approverId: $a->approverId, approverName: $a->approverName, roleSlug: $a->roleSlug,
                    status: $a->status, comment: $a->comment, decidedAt: $a->decidedAt, createdAt: $a->createdAt,
                    approverSource: $a->approverSource, deputyUserId: $a->deputyUserId, deputyName: $a->deputyName,
                    decidedByUserId: $a->decidedByUserId, decidedByName: $a->decidedByName,
                    positionId: $a->positionId, customGroupId: $a->customGroupId, customGroupName: $a->customGroupName,
                    ldapGroupName: $a->ldapGroupName, isAdhoc: $a->isAdhoc, title: $a->title,
                    requestReason: $a->requestReason, requestedByUserId: $a->requestedByUserId,
                    requiredApprovalsCount: $a->requiredApprovalsCount, approvedVotesCount: $approvedCount,
                    votes: $v, confidentialAcknowledged: $a->confidentialAcknowledged, isOverride: $a->isOverride,
                );
            }
            public function findApprovalsByTicketId(int $ticketId): array {
                $out = [];
                foreach ($this->approvals as $id => $a) {
                    if ($a->ticketId === $ticketId) {
                        $out[] = $this->findApprovalById($id);
                    }
                }
                return $out;
            }
            public function findAllPendingApprovals(): array {
                $out = [];
                foreach ($this->approvals as $id => $a) {
                    if ($a->status === ApprovalStatus::PENDING) {
                        $out[] = $this->findApprovalById($id);
                    }
                }
                return $out;
            }
            public function hasUserVotedOnApproval(int $approvalId, int $userId): bool {
                foreach ($this->votes[$approvalId] ?? [] as $v) {
                    if ($v->voterUserId === $userId) return true;
                }
                return false;
            }
            public function insertApprovalVote(int $approvalId, int $voterUserId, ApprovalStatus $decision, ?string $comment, bool $isDeputyDecision, ?string $deputyType, DateTimeImmutable $decidedAtUtc, bool $isOverride = false): int {
                $id = count($this->votes[$approvalId] ?? []) + 1;
                $this->votes[$approvalId][] = new TicketApprovalVote(
                    id: $id, approvalId: $approvalId, voterUserId: $voterUserId, voterName: 'User ' . $voterUserId,
                    decision: $decision, comment: $comment, isDeputyDecision: $isDeputyDecision,
                    deputyType: $deputyType, decidedAt: $decidedAtUtc, isOverride: $isOverride,
                );
                return $id;
            }
            public function countApprovedVotesForApproval(int $approvalId): int {
                return count(array_filter($this->votes[$approvalId] ?? [], static fn(TicketApprovalVote $v) => $v->decision === ApprovalStatus::APPROVED));
            }
            public function updateApprovalDecision(int $approvalId, ApprovalStatus $status, ?string $comment, ?int $approverId, DateTimeImmutable $decidedAtUtc, ?int $decidedByUserId = null, bool $isOverride = false): void {
                $a = $this->approvals[$approvalId];
                $this->approvals[$approvalId] = new TicketApproval(
                    id: $a->id, ticketId: $a->ticketId, stepNumber: $a->stepNumber,
                    approverId: $approverId, approverName: $a->approverName, roleSlug: $a->roleSlug,
                    status: $status, comment: $comment, decidedAt: $decidedAtUtc, createdAt: $a->createdAt,
                    approverSource: $a->approverSource, deputyUserId: $a->deputyUserId, deputyName: $a->deputyName,
                    decidedByUserId: $decidedByUserId, positionId: $a->positionId, customGroupId: $a->customGroupId,
                    customGroupName: $a->customGroupName, ldapGroupName: $a->ldapGroupName, isAdhoc: $a->isAdhoc,
                    requestedByUserId: $a->requestedByUserId, requiredApprovalsCount: $a->requiredApprovalsCount,
                    isOverride: $isOverride,
                );
            }
        };

        $ticketRepo = new class($pdo, $tickets) extends TicketRepository {
            public function __construct(PDO $p, public array &$tickets) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $this->tickets[$id] ?? null; }
            public function updateStatus(int $ticketId, TicketStatus $status, DateTimeImmutable $now): void {}
            public function insertComment(int $ticketId, ?int $userId, string $body, bool $isInternal, DateTimeImmutable $now): int { return 1; }
        };

        $userCenterAccess = [6 => [1]]; // User 6 hat zunächst nur Zugriff auf SC 1 (nicht vertrauliches SC 2)
        $scRepo = $this->createServiceCenterRepo($pdo, $userCenterAccess);
        $deputyRepo = new UserDeputyRepository($pdo);
        $customGroupRepo = new class($pdo) extends CustomGroupRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findMemberUserIds(int $groupId): array { return $groupId === 1 ? [7] : []; }
            public function isUserInGroup(int $groupId, int $userId): bool { return $groupId === 1 && $userId === 7; }
            public function getUserGroupIds(int $userId): array { return $userId === 7 ? [1] : []; }
        };
        $audits = [];
        $auditLogger = $this->createAuditLogger($pdo, $audits);
        $userRepo = $this->createUserRepo($pdo);

        $service = new ApprovalWorkflowService(
            pdo:                     $pdo,
            cmdbRepository:          $cmdbRepo,
            ticketRepository:        $ticketRepo,
            auditLogger:             $auditLogger,
            clock:                   $this->clock,
            deputyRepository:        $deputyRepo,
            customGroupRepository:   $customGroupRepo,
            userRepository:          $userRepo,
            serviceCenterRepository: $scRepo,
        );

        $appr1 = $cmdbRepo->findApprovalById(1);
        $this->assertFalse($service->canUserDecideApprovalRegular($appr1, 1, 'admin'), 'Admin ohne Zuweisung ist kein regulärer Genehmiger');
        $this->assertFalse($service->canUserOverrideApproval($appr1, 1), 'Admin ohne approval.override darf nicht übersteuern');
        $this->assertFalse($service->canUserDecideApproval($appr1, 1, 'admin'), 'Admin ohne approval.override darf Ticket-Genehmigung nicht entscheiden');

        $adminDenied = false;
        try {
            $service->decide(new DecideApprovalDto(approvalId: 1, decision: ApprovalStatus::APPROVED, comment: 'Admin-Versuch', userId: 1, userRoleSlug: 'admin'));
        } catch (AuthorizationException) {
            $adminDenied = true;
        }
        $this->assertTrue($adminDenied, 'ApprovalWorkflowService::decide() lehnt Admin ohne approval.override mit AuthorizationException ab');

        // Zugewiesener Genehmiger (2) und aktiver Stellvertreter (3) dürfen regulär
        $this->assertTrue($service->canUserDecideApprovalRegular($appr1, 2, 'approver'), 'Zugewiesener Genehmiger darf regulär entscheiden');
        $this->assertTrue($service->canUserDecideApprovalRegular($appr1, 3, 'requester'), 'Aktiver persönlicher Stellvertreter darf regulär entscheiden');

        // Revisor (9) trotz approval.override blockiert (Read-Only)
        $this->assertFalse($service->canUserOverrideApproval($appr1, 9), 'Revisor darf trotz approval.override nicht übersteuern');

        // Override-User (6): nicht regulär, aber per Override berechtigt; Liste "Offene Genehmigungen" bleibt sauber
        $this->assertFalse($service->canUserDecideApprovalRegular($appr1, 6, 'override_admin'), 'Override-Inhaber ist kein regulärer Genehmiger');
        $this->assertTrue($service->canUserOverrideApproval($appr1, 6), 'Override-Inhaber darf zugängliche Fremdgenehmigung übersteuern');
        $this->assertTrue($service->canUserDecideApproval($appr1, 6, 'override_admin'), 'canUserDecideApproval erlaubt Override');

        $pendingOverride = $service->findTicketIdsWithPendingApprovalsForUser(6, 'override_admin');
        $this->assertFalse(in_array(100, $pendingOverride, true), 'Persönliche Genehmigungsliste enthält keine fremden Override-Tickets');
        $pendingDeputy = $service->findTicketIdsWithPendingApprovalsForUser(3, 'requester');
        $this->assertTrue(in_array(100, $pendingDeputy, true), 'Persönliche Genehmigungsliste enthält aktive Stellvertreter-Tickets');

        // Pflichtbegründung bei Override-Genehmigung
        $noCommentBlocked = false;
        try {
            $service->decide(new DecideApprovalDto(approvalId: 1, decision: ApprovalStatus::APPROVED, comment: '  ', userId: 6, userRoleSlug: 'override_admin'));
        } catch (ValidationException) {
            $noCommentBlocked = true;
        }
        $this->assertTrue($noCommentBlocked, 'Übergeordnete Ticket-Freigabe ohne Begründung wird mit ValidationException abgelehnt');

        // Erfolg mit Begründung -> is_override = true, approverId unverändert, kein falsches Stellvertreter-Flag, Audit sauber
        $service->decide(new DecideApprovalDto(approvalId: 1, decision: ApprovalStatus::APPROVED, comment: 'Eilfreigabe nach Abwesenheit beider Prüfer', userId: 6, userRoleSlug: 'override_admin'));
        $decided1 = $cmdbRepo->findApprovalById(1);
        $this->assertTrue($decided1->status === ApprovalStatus::APPROVED, 'Ticket-Genehmigung 1 per Override genehmigt');
        $this->assertTrue($decided1->isOverride === true, 'TicketApproval::$isOverride ist true');
        $this->assertTrue($decided1->approverId === 2, 'Ursprünglicher approver_id bleibt unverändert erhalten');
        $this->assertTrue($decided1->decidedByUserId === 6, 'decided_by_user_id dokumentiert den handelnden Override-Benutzer');

        $lastAudit = end($audits);
        $this->assertTrue($lastAudit instanceof RecordAuditLogDto && ($lastAudit->newValues['is_override'] ?? false) === true, 'Audit-Log markiert Ticket-Override mit is_override=true');
        $this->assertTrue(($lastAudit->newValues['decision_mode'] ?? '') === 'override', 'Audit-Log dokumentiert decision_mode=override');
        $this->assertTrue(($lastAudit->newValues['is_deputy_decision'] ?? true) === false, 'Audit-Log dokumentiert is_deputy_decision=false');

        // Selbstgenehmigungs-Sperre (Melder = 6 und anfordernder Bearbeiter = 6) bleibt aktiv
        $this->assertFalse($service->canUserOverrideApproval($cmdbRepo->findApprovalById(2), 6), 'Selbstgenehmigung als Melder bleibt trotz approval.override gesperrt');
        $this->assertFalse($service->canUserOverrideApproval($cmdbRepo->findApprovalById(3), 6), 'Selbstgenehmigung als anfordernder Bearbeiter bleibt trotz approval.override gesperrt');

        // Vertrauliches Service-Center (SC 2) blockiert Override ohne Zugang, erlaubt mit Zugang
        $this->assertFalse($service->canUserOverrideApproval($cmdbRepo->findApprovalById(4), 6), 'Vertrauliches Service-Center blockiert approval.override ohne Center-Zugang');
        $userCenterAccess[6][] = 2;
        $this->assertTrue($service->canUserOverrideApproval($cmdbRepo->findApprovalById(4), 6), 'Mit Zugang zum vertraulichen Service-Center ist approval.override zulässig');

        // Custom-Group-Pool-Regel & 2-Augen-Quorum
        $appr5 = $cmdbRepo->findApprovalById(5);
        $this->assertTrue($service->canUserDecideApprovalRegular($appr5, 7, 'requester'), 'Custom-Group-Mitglied darf Gruppen-Genehmigung entscheiden');
        $this->assertFalse($service->canUserDecideApprovalRegular($appr5, 8, 'requester'), 'Persönlicher Stellvertreter eines Gruppenmitglieds erbt keine Gruppen-Genehmigung');

        $service->decide(new DecideApprovalDto(approvalId: 5, decision: ApprovalStatus::APPROVED, comment: 'Erste Quorum-Stimme via Override', userId: 6, userRoleSlug: 'override_admin'));
        $appr5Mid = $cmdbRepo->findApprovalById(5);
        $this->assertTrue($appr5Mid->status === ApprovalStatus::PENDING, 'Einzelne Override-Stimme erfüllt ein 2-Augen-Quorum nicht im Alleingang');
        $this->assertTrue($appr5Mid->approvedVotesCount === 1, 'Override-Stimme zählt als genau 1 Quorum-Stimme');
        $this->assertTrue(count($appr5Mid->votes) === 1 && $appr5Mid->votes[0]->isOverride === true, 'Quorum-Einzelstimme trägt is_override=true');

        $doubleBlocked = false;
        try {
            $service->decide(new DecideApprovalDto(approvalId: 5, decision: ApprovalStatus::APPROVED, comment: 'Zweite Stimme Versuch', userId: 6, userRoleSlug: 'override_admin'));
        } catch (AuthorizationException|ValidationException) {
            $doubleBlocked = true;
        }
        $this->assertTrue($doubleBlocked, 'Doppelabstimmung im Quorum ist auch mit approval.override ausgeschlossen');

        $service->decide(new DecideApprovalDto(approvalId: 5, decision: ApprovalStatus::APPROVED, comment: 'Zweite reguläre Stimme', userId: 7, userRoleSlug: 'requester'));
        $this->assertTrue($cmdbRepo->findApprovalById(5)->status === ApprovalStatus::APPROVED, 'Zweite unabhängige Stimme schließt 2-Augen-Quorum ab');
    }

    // =========================================================================
    // 3. IRM-Anträge: Fallback-Rollen ohne admin
    // =========================================================================

    private function testIrmAccessRequestFallbacksWithoutAdmin(): void
    {
        $pdo = $this->createFixturePdo();

        $entitlement = new IrmEntitlement(
            id: 50, ciId: 10, name: 'SAP_FI_READ', identifier: 'SAP_FI_READ',
            description: 'Read FI', riskLevel: IrmRiskLevel::HIGH,
            isAutoProvisionable: false, provisioningType: IrmProvisioningType::MANUAL_TICKET,
            provisioningTarget: null, isActive: true,
            createdAt: $this->now, updatedAt: $this->now,
        );
        $ciWithoutOwner = new ConfigurationItem(
            id: 10, ciNumber: 'CI-SAP-01', name: 'SAP ERP', type: CiType::SOFTWARE,
            status: CiStatus::OPERATIONAL, ownerId: null, ownerName: null,
            location: 'RZ1', ipAddress: null, attributes: [],
            createdAt: $this->now, updatedAt: $this->now,
        );
        $targetUser = $pdo->users[4];

        $irmRepo = new class($pdo, $entitlement) extends IrmRepository {
            public function __construct(PDO $p, private IrmEntitlement $ent) { parent::__construct($p); }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $this->ent; }
            public function findUserPosition(int $userId): ?UserPosition { return null; }
            public function findUserEntitlements(int $userId, ?\App\Enums\IrmEntitlementStatus $status = null): array { return []; }
            public function insertProvisioningQueueItem(int $ticketId, int $ciId, IrmProvisioningAction $action, string $payloadJson, DateTimeImmutable $now, ?string $targetAccountName = null, ?int $userId = null, ?int $entitlementId = null): int { return 1; }
        };

        $insertedApprovals = [];
        $cmdbRepo = new class($pdo, $ciWithoutOwner, $insertedApprovals) extends CmdbRepository {
            public function __construct(PDO $p, private ConfigurationItem $ci, public array &$approvals) { parent::__construct($p); }
            public function findById(int $id): ?ConfigurationItem { return $this->ci; }
            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int { return 1; }
            public function insertApproval(
                int $ticketId, int $stepNumber, ?int $approverId, string $roleSlug,
                ApprovalStatus $status = ApprovalStatus::PENDING, string $approverSource = 'role',
                ?int $deputyUserId = null, ?int $positionId = null, ?int $customGroupId = null, ?string $ldapGroupName = null
            ): int {
                $this->approvals[] = ['step' => $stepNumber, 'approver_id' => $approverId, 'role_slug' => $roleSlug];
                return count($this->approvals);
            }
        };

        $ticketRepo = new class($pdo) extends TicketRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId,
                ?int $assignedAgentId, string $title, string $description, string $category,
                TicketStatus $status, Impact $impact, Urgency $urgency, Priority $priority,
                ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1
            ): int { return 700; }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
        };

        $userRepo = $this->createUserRepo($pdo);
        $audits = [];
        $irmService = new IrmService(
            pdo: $pdo,
            irmRepository: $irmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository: $cmdbRepo,
            userRepository: $userRepo,
            auditLogger: $this->createAuditLogger($pdo, $audits),
            clock: $this->clock,
        );

        $irmService->requestEntitlement(new RequestEntitlementDto(
            requesterId: $targetUser->id,
            targetUserId: $targetUser->id,
            ciId: 10,
            entitlementId: 50,
            justification: 'Jahresabschluss',
        ));

        $this->assertTrue(count($insertedApprovals) === 2, 'IRM-Antrag erzeugt 2 Genehmigungsstufen (Vorgesetzter + Owner)');
        $this->assertTrue($insertedApprovals[0]['role_slug'] === 'teamlead', 'Fehlender Vorgesetzter fällt auf teamlead zurück (nicht admin)');
        $this->assertTrue($insertedApprovals[1]['role_slug'] === 'approver', 'Fehlender CI-Owner fällt auf approver zurück (nicht admin)');
    }

    // =========================================================================
    // 4. Change Management / CAB (ChangeWorkflowService & Repository)
    // =========================================================================

    private function testChangeApprovalsStrictAssignmentDeputiesAndOverride(): void
    {
        $pdo = $this->createFixturePdo();
        $now = $this->now;

        $changes = [
            200 => $this->makeChange(200, 'CHG#2026-000200', requesterId: 4, serviceCenterId: 1),
            201 => $this->makeChange(201, 'CHG#2026-000201', requesterId: 6, serviceCenterId: 1),
            202 => $this->makeChange(202, 'CHG#2026-000202', requesterId: 4, serviceCenterId: 2),
        ];

        $approvals = [
            10 => new ChangeApproval(10, 200, 1, 'Fachfreigabe Netz', null, 2, 'Alice Approver', 'user', null, null, null, ApprovalStatus::PENDING, null, null, null, null, $now, false),
            11 => new ChangeApproval(11, 201, 1, 'CAB', 'approver', null, null, 'role', null, null, null, ApprovalStatus::PENDING, null, null, null, null, $now, false),
            12 => new ChangeApproval(12, 202, 1, 'HR-CAB', null, 2, 'Alice Approver', 'user', null, null, null, ApprovalStatus::PENDING, null, null, null, null, $now, false),
        ];

        $workflowRepo = new class($pdo, $approvals) extends ChangeWorkflowRepository {
            public function __construct(PDO $p, public array &$approvals) { parent::__construct($p); }
            public function findApprovalById(int $approvalId): ?ChangeApproval { return $this->approvals[$approvalId] ?? null; }
            public function findApprovalsByChangeId(int $changeId): array {
                return array_values(array_filter($this->approvals, static fn(ChangeApproval $a) => $a->changeId === $changeId));
            }
            public function decideApproval(int $approvalId, ApprovalStatus $decision, ?string $comment, int $decidedByUserId, DateTimeImmutable $now, bool $isOverride = false): void {
                $a = $this->approvals[$approvalId];
                $this->approvals[$approvalId] = new ChangeApproval(
                    $a->id, $a->changeId, $a->stepOrder, $a->stepName, $a->approverRole, $a->approverId,
                    $a->approverName, $a->approverSource, $a->approverSourceRef, $a->deputyUserId, $a->deputyName,
                    $decision, $comment, $decidedByUserId, null, $now, $a->createdAt, $isOverride
                );
            }
            public function findWorkflowStepByLinkedApproval(int $approvalId): ?\App\Models\ChangeWorkflowStep { return null; }
            public function findWorkflowStepsByChangeId(int $changeId, bool $onlyVisibleToRequester = false): array { return []; }
        };

        $changeRepo = new class($pdo, $changes) extends ChangeManagementRepository {
            public function __construct(PDO $p, public array &$changes) { parent::__construct($p); }
            public function findById(int $id): ?ChangeRequest { return $this->changes[$id] ?? null; }
            public function updatePhase(int $changeId, ChangePhase $newPhase, DateTimeImmutable $now, ?DateTimeImmutable $actualStart = null, ?DateTimeImmutable $actualEnd = null): void {}
            public function insertComment(int $changeId, int $userId, string $body, bool $isInternal, DateTimeImmutable $now): int { return 1; }
        };

        $audits = [];
        $auditRepo = $this->createAuditRepo($pdo, $audits);
        $userCenterAccess = [6 => [1]];
        $scRepo = $this->createServiceCenterRepo($pdo, $userCenterAccess);

        $service = new ChangeWorkflowService(
            pdo:                     $pdo,
            workflowRepository:      $workflowRepo,
            changeRepository:        $changeRepo,
            auditLogRepository:      $auditRepo,
            clock:                   $this->clock,
            userRepository:          $this->createUserRepo($pdo),
            deputyRepository:        new UserDeputyRepository($pdo),
            serviceCenterRepository: $scRepo,
        );

        $appr10 = $workflowRepo->findApprovalById(10);

        // Admin, Teamlead und fremder Approver dürfen NICHT pauschal entscheiden
        $this->assertFalse($service->canUserDecideApproval($appr10, 1, 'admin'), 'Admin ohne approval.override darf Change-Genehmigung nicht entscheiden');
        $this->assertFalse($service->canUserDecideApproval($appr10, 11, 'teamlead'), 'Teamlead hat keinen pauschalen Change-Override mehr');
        $this->assertFalse($service->canUserDecideApproval($appr10, 12, 'approver'), 'Fremder Approver darf personengebundene Change-Genehmigung nicht entscheiden');

        // Zugewiesener User (2) & aktiver persönlicher user_deputies-Stellvertreter (3) dürfen regulär
        $this->assertTrue($service->canUserDecideApprovalRegular($appr10, 2, 'approver'), 'Zugewiesener Change-Genehmiger darf regulär entscheiden');
        $this->assertTrue($service->canUserDecideApprovalRegular($appr10, 3, 'requester'), 'Aktiver persönlicher Stellvertreter (user_deputies) darf Change-Genehmigung regulär entscheiden');

        // Verify SQL generated by ChangeWorkflowRepository::findPendingApprovalsForUser() binds active principal (2) for deputy (3) & excludes requester
        $pdo->executedQueries = [];
        $realChangeRepo = new ChangeWorkflowRepository($pdo);
        $realChangeRepo->findPendingApprovalsForUser(3, 'requester', false, null, $this->now);
        $mainQuery = end($pdo->executedQueries);
        $this->assertTrue(str_contains($mainQuery['sql'], 'c.`requester_id` <> :excl_req_uid'), 'Change-Pending-SQL schließt eigene Changes (requester_id) aus');
        $this->assertTrue(str_contains($mainQuery['sql'], 'ca.`approver_id` IN (:dep_princ_0)'), 'Change-Pending-SQL löst aktive persönliche Stellvertretungen (user_deputies) auf');
        $this->assertTrue(($mainQuery['params'][':dep_princ_0'] ?? null) === 2, 'Change-Pending-SQL bindet korrekten Vertretenen (User 2)');

        // Override-User (6): Pflichtbegründung -> Erfolg + is_override = true + Audit
        $noCommentBlocked = false;
        try {
            $service->decideApproval(new DecideChangeApprovalDto(10, 6, 'override_admin', ApprovalStatus::APPROVED, ''));
        } catch (ValidationException) {
            $noCommentBlocked = true;
        }
        $this->assertTrue($noCommentBlocked, 'Change-Override ohne Pflichtbegründung wird abgelehnt');

        $service->decideApproval(new DecideChangeApprovalDto(10, 6, 'override_admin', ApprovalStatus::APPROVED, 'Notfall-Freigabe nach Abwesenheit des CAB-Prüfers'));
        $decided10 = $workflowRepo->findApprovalById(10);
        $this->assertTrue($decided10->status === ApprovalStatus::APPROVED && $decided10->isOverride === true, 'Change-Genehmigung 10 per Override mit is_override=true entschieden');

        $lastAudit = end($audits);
        $this->assertTrue(($lastAudit->newValues['is_override'] ?? false) === true && ($lastAudit->newValues['decision_mode'] ?? '') === 'override', 'Change-Audit-Log dokumentiert Override sauber');

        // Selbstgenehmigung & vertrauliches SC blockieren Override
        $selfBlocked = false;
        try {
            $service->decideApproval(new DecideChangeApprovalDto(11, 6, 'override_admin', ApprovalStatus::APPROVED, 'Selbstfreigabe-Versuch'));
        } catch (AuthorizationException) {
            $selfBlocked = true;
        }
        $this->assertTrue($selfBlocked, 'Selbstgenehmigung eigener Changes bleibt trotz approval.override gesperrt');

        $confBlocked = false;
        try {
            $service->decideApproval(new DecideChangeApprovalDto(12, 6, 'override_admin', ApprovalStatus::APPROVED, 'Vertraulicher Change'));
        } catch (AuthorizationException) {
            $confBlocked = true;
        }
        $this->assertTrue($confBlocked, 'Vertrauliches Service-Center blockiert Change-Override ohne Center-Zugang');
    }

    // =========================================================================
    // 5. Anwendungsbeschaffung / Prüf-Gates (AccessService & Service)
    // =========================================================================

    private function testProcurementGateStrictAssignmentAndOverride(): void
    {
        $pdo = $this->createFixturePdo();
        $now = $this->now;

        $userCenterAccess = [6 => [1]];
        $scRepo = $this->createServiceCenterRepo($pdo, $userCenterAccess);
        $roleRepo = $this->createRoleRepo($pdo);
        $permRepo = new PermissionRepository($pdo);
        $irmRepo = new class($pdo) extends IrmRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findAllPositionsForUser(int $userId): array { return []; }
        };

        $accessService = new AppProcurementAccessService(
            pdo:                     $pdo,
            userRepository:          $this->createUserRepo($pdo),
            roleRepository:          $roleRepo,
            serviceCenterRepository: $scRepo,
            irmRepository:           $irmRepo,
            userDeputyRepository:    new UserDeputyRepository($pdo),
            clock:                   $this->clock,
        );

        $procOpen = $this->makeProcurement(300, 'APP#2026-000300', requesterUserId: 4, serviceCenterId: 1);
        $procConf = $this->makeProcurement(301, 'APP#2026-000301', requesterUserId: 4, serviceCenterId: 2);
        $procOwn  = $this->makeProcurement(302, 'APP#2026-000302', requesterUserId: 6, serviceCenterId: 1);

        $gateUser2 = new AppProcurementGateInstance(
            id: 400, procurementId: 300, stageKey: 'stage_1', stageTitle: 'Fachprüfung', stageOrder: 1,
            gateKey: 'gate_isb', gateTitle: 'ISB-Prüfung', gateOrder: 1, dependsOnGateKeys: [],
            assigneeType: 'user', assigneeValue: '2', status: ProcurementGateStatus::PENDING,
            formSchema: [], formData: [], conditionsText: null, decisionComment: null,
            aiAssisted: false, aiSourceAttachmentIds: [], decidedByUserId: null, onBehalfOfUserId: null,
            activatedAt: $now, decidedAt: null, createdAt: $now, updatedAt: $now,
        );
        $gateQuorum = new AppProcurementGateInstance(
            id: 401, procurementId: 300, stageKey: 'stage_1', stageTitle: 'Fachprüfung', stageOrder: 1,
            gateKey: 'gate_quorum', gateTitle: 'Quorum-Gate', gateOrder: 2, dependsOnGateKeys: [],
            assigneeType: 'role', assigneeValue: 'approver', status: ProcurementGateStatus::PENDING,
            formSchema: [], formData: [], conditionsText: null, decisionComment: null,
            aiAssisted: false, aiSourceAttachmentIds: [], decidedByUserId: null, onBehalfOfUserId: null,
            activatedAt: $now, decidedAt: null, createdAt: $now, updatedAt: $now,
            requiredApprovalsCount: 2, approvalsReceivedCount: 0,
        );

        // Admin (1) mit procurement.manage & procurement.gate.decide, OHNE approval.override
        $adminCtx = $accessService->buildContext(1, 'admin', ['procurement.view.all', 'procurement.manage', 'procurement.gate.decide']);
        $this->assertFalse($adminCtx->hasGlobalGateDecidePermission, 'hasGlobalGateDecidePermission ist nach F-079 stets false');
        $this->assertFalse($adminCtx->hasApprovalOverridePermission, 'Admin ohne approval.override hat kein Override-Recht im ProcurementContext');
        $this->assertFalse($accessService->isAuthorizedForGate($gateUser2, $procOpen, $adminCtx), 'Admin/procurement.manage darf fremdes Prüf-Gate nicht regulär entscheiden');
        $this->assertFalse($accessService->canOverrideGate($gateUser2, $procOpen, $adminCtx), 'Admin ohne approval.override darf Prüf-Gate nicht übersteuern');

        $adminSql = $accessService->buildGateAccessSqlClause($adminCtx, 'g', 'p', 'adm');
        $this->assertFalse(str_contains($adminSql['sql'], '1 = 1'), 'buildGateAccessSqlClause enthält für Admin keinen 1 = 1 Bypass mehr');

        // Aktiver Stellvertreter (3) von User 2 darf regulär entscheiden
        $deputyCtx = $accessService->buildContext(3, 'requester', []);
        $this->assertTrue($accessService->isAuthorizedForGate($gateUser2, $procOpen, $deputyCtx), 'Aktiver Stellvertreter darf zugewiesenes Prüf-Gate regulär entscheiden');

        // Override-User (6) mit DB-Recht approval.override
        $overrideCtx = $accessService->buildContext(6, 'override_admin', ['procurement.view.all']);
        $this->assertTrue($overrideCtx->hasApprovalOverridePermission, 'Override-User erhält hasApprovalOverridePermission aus DB');
        $this->assertFalse($accessService->isAuthorizedForGate($gateUser2, $procOpen, $overrideCtx), 'Override-User ist kein regulärer Gate-Zuständiger');
        $this->assertTrue($accessService->canOverrideGate($gateUser2, $procOpen, $overrideCtx), 'Override-User darf zugängliches Fremd-Gate übersteuern');
        $this->assertFalse($accessService->canOverrideGate($gateUser2, $procConf, $overrideCtx), 'Vertrauliches Service-Center blockiert Gate-Override ohne Center-Zugang');
        $this->assertFalse($accessService->canOverrideGate($gateUser2, $procOwn, $overrideCtx), 'Antragsteller darf eigene Beschaffung auch mit approval.override nicht übersteuern');

        // AppProcurementService::submitGateDecision & submitGateVote
        $gates = [400 => $gateUser2, 401 => $gateQuorum];
        $gateVotes = [];
        $gateRepo = new class($pdo, $gates, $gateVotes) extends AppProcurementGateRepository {
            public function __construct(PDO $p, public array &$gates, public array &$votes) { parent::__construct($p); }
            public function findById(int $id): ?AppProcurementGateInstance { return $this->gates[$id] ?? null; }
            public function findByProcurementId(int $procurementId): array { return array_values($this->gates); }
            public function updateDecision(
                int $id, ProcurementGateStatus $status, array $formData, ?string $conditionsText,
                ?string $decisionComment, bool $aiAssisted, array $aiSourceAttachmentIds,
                ?int $decidedByUserId, ?int $onBehalfOfUserId, ?string $decidedAt, string $updatedAt,
                int $approvalsReceivedCount = 1, bool $isOverride = false
            ): void {
                $g = $this->gates[$id];
                $utc = new DateTimeZone('UTC');
                $this->gates[$id] = new AppProcurementGateInstance(
                    id: $g->id, procurementId: $g->procurementId, stageKey: $g->stageKey, stageTitle: $g->stageTitle,
                    stageOrder: $g->stageOrder, gateKey: $g->gateKey, gateTitle: $g->gateTitle, gateOrder: $g->gateOrder,
                    dependsOnGateKeys: $g->dependsOnGateKeys, assigneeType: $g->assigneeType, assigneeValue: $g->assigneeValue,
                    status: $status, formSchema: $g->formSchema, formData: $formData, conditionsText: $conditionsText,
                    decisionComment: $decisionComment, aiAssisted: $aiAssisted, aiSourceAttachmentIds: $aiSourceAttachmentIds,
                    decidedByUserId: $decidedByUserId, onBehalfOfUserId: $onBehalfOfUserId, activatedAt: $g->activatedAt,
                    decidedAt: $decidedAt !== null ? new DateTimeImmutable($decidedAt, $utc) : null,
                    createdAt: $g->createdAt, updatedAt: new DateTimeImmutable($updatedAt, $utc),
                    requiredApprovalsCount: $g->requiredApprovalsCount, approvalsReceivedCount: $approvalsReceivedCount,
                    isOverride: $isOverride,
                );
            }
            public function hasUserVotedOnGate(int $gateInstanceId, int $userId, ?int $onBehalfOfUserId = null, ?DateTimeImmutable $since = null): bool {
                foreach ($this->votes[$gateInstanceId] ?? [] as $v) {
                    if ($v->userId === $userId) return true;
                }
                return false;
            }
            public function insertVote(
                int $procurementId, int $gateInstanceId, int $userId, ?int $onBehalfOfUserId,
                ProcurementGateStatus $voteStatus, ?string $conditionsText, ?string $decisionComment,
                array $formData, bool $aiAssisted, array $aiSourceAttachmentIds, string $createdAt, bool $isOverride = false
            ): int {
                $id = count($this->votes[$gateInstanceId] ?? []) + 1;
                $this->votes[$gateInstanceId][] = new AppProcurementGateVote(
                    id: $id, procurementId: $procurementId, gateInstanceId: $gateInstanceId,
                    userId: $userId, onBehalfOfUserId: $onBehalfOfUserId, voteStatus: $voteStatus,
                    conditionsText: $conditionsText, decisionComment: $decisionComment, formData: $formData,
                    aiAssisted: $aiAssisted, aiSourceAttachmentIds: $aiSourceAttachmentIds,
                    createdAt: new DateTimeImmutable($createdAt, new DateTimeZone('UTC')), isOverride: $isOverride,
                );
                return $id;
            }
            public function countApprovalsForGate(int $gateInstanceId, ?DateTimeImmutable $since = null): int {
                return count(array_filter($this->votes[$gateInstanceId] ?? [], static fn(AppProcurementGateVote $v) => $v->voteStatus === ProcurementGateStatus::APPROVED || $v->voteStatus === ProcurementGateStatus::APPROVED_WITH_CONDITIONS));
            }
            public function updateApprovalsCount(int $id, int $count, string $updatedAt, ?ProcurementGateStatus $status = null): void {
                $g = $this->gates[$id];
                $this->gates[$id] = new AppProcurementGateInstance(
                    id: $g->id, procurementId: $g->procurementId, stageKey: $g->stageKey, stageTitle: $g->stageTitle,
                    stageOrder: $g->stageOrder, gateKey: $g->gateKey, gateTitle: $g->gateTitle, gateOrder: $g->gateOrder,
                    dependsOnGateKeys: $g->dependsOnGateKeys, assigneeType: $g->assigneeType, assigneeValue: $g->assigneeValue,
                    status: $status ?? $g->status, formSchema: $g->formSchema, formData: $g->formData, conditionsText: $g->conditionsText,
                    decisionComment: $g->decisionComment, aiAssisted: $g->aiAssisted, aiSourceAttachmentIds: $g->aiSourceAttachmentIds,
                    decidedByUserId: $g->decidedByUserId, onBehalfOfUserId: $g->onBehalfOfUserId, activatedAt: $g->activatedAt,
                    decidedAt: $g->decidedAt, createdAt: $g->createdAt,
                    updatedAt: new DateTimeImmutable($updatedAt, new DateTimeZone('UTC')),
                    requiredApprovalsCount: $g->requiredApprovalsCount, approvalsReceivedCount: $count,
                    isOverride: $g->isOverride,
                );
            }
            public function findVotesByGateId(int $gateId): array { return $this->votes[$gateId] ?? []; }
        };

        $procRepo = new class($pdo, $procOpen) extends AppProcurementRepository {
            public function __construct(PDO $p, private AppProcurementRequest $req) { parent::__construct($p); }
            public function findById(int $id): ?AppProcurementRequest { return $id === 300 ? $this->req : null; }
            public function updateStatusAndStage(int $id, ProcurementStatus $status, ?string $currentStageKey, ?string $compiledConditionsText, ?string $completedAt, string $updatedAt): void {}
            public function insertComment(int $procurementId, ?int $gateInstanceId, int $userId, string $commentType, bool $isInternal, string $body, string $createdAt): int { return 1; }
        };

        $audits = [];
        $procService = new AppProcurementService(
            pdo:                   $pdo,
            procurementRepository: $procRepo,
            gateRepository:        $gateRepo,
            blueprintRepository:   new AppProcurementBlueprintRepository($pdo),
            auditLogRepository:    $this->createAuditRepo($pdo, $audits),
            clock:                 $this->clock,
        );

        // Admin (1) ohne DB-Recht darf isOverride: true nicht erzwingen
        $fakeOverrideBlocked = false;
        try {
            $procService->submitGateDecision(new SubmitGateDecisionDto(
                procurementId: 300, gateInstanceId: 400, actorUserId: 1, decisionStatus: ProcurementGateStatus::APPROVED,
                formData: [], conditionsText: null, decisionComment: 'Unberechtigter Override',
                aiAssisted: false, aiSourceAttachmentIds: [], isOverride: true,
            ));
        } catch (AuthorizationException|ValidationException) {
            $fakeOverrideBlocked = true;
        }
        $this->assertTrue($fakeOverrideBlocked, 'AppProcurementService prüft approval.override serverseitig gegen DB');

        // Override ohne Begründung abgelehnt
        $procNoComment = false;
        try {
            $procService->submitGateDecision(new SubmitGateDecisionDto(
                procurementId: 300, gateInstanceId: 400, actorUserId: 6, decisionStatus: ProcurementGateStatus::APPROVED,
                formData: [], conditionsText: null, decisionComment: '   ',
                aiAssisted: false, aiSourceAttachmentIds: [], isOverride: true,
            ));
        } catch (ValidationException) {
            $procNoComment = true;
        }
        $this->assertTrue($procNoComment, 'Gate-Override ohne Pflichtbegründung wird abgelehnt');

        // Override MIT Begründung klappt, setzt isOverride = true, nullt onBehalfOfUserId
        $procService->submitGateDecision(new SubmitGateDecisionDto(
            procurementId: 300, gateInstanceId: 400, actorUserId: 6, decisionStatus: ProcurementGateStatus::APPROVED,
            formData: [], conditionsText: null, decisionComment: 'Vorstands-Eilfreigabe dokumentiert',
            aiAssisted: false, aiSourceAttachmentIds: [], onBehalfOfUserId: 2, isOverride: true,
        ));
        $decidedGate = $gateRepo->findById(400);
        $this->assertTrue($decidedGate !== null && $decidedGate->status === ProcurementGateStatus::APPROVED, 'Prüf-Gate 400 per Override freigegeben');
        $this->assertTrue($decidedGate->isOverride === true, 'AppProcurementGateInstance::$isOverride ist true');
        $this->assertTrue($decidedGate->onBehalfOfUserId === null, 'Override-Gate wird nicht fälschlich als Stellvertretung markiert');

        // Quorum-Gate (2 Stimmen): Override-Stimme zählt genau 1 Stimme, keine Doppelstimme
        $procService->submitGateVote(new SubmitGateVoteDto(
            procurementId: 300, gateInstanceId: 401, actorUserId: 6, voteStatus: ProcurementGateStatus::APPROVED,
            formData: [], conditionsText: null, decisionComment: 'Erste Quorum-Stimme via Override',
            aiAssisted: false, aiSourceAttachmentIds: [], isOverride: true,
        ));
        $quorumGate = $gateRepo->findById(401);
        $quorumVotes = $gateRepo->findVotesByGateId(401);
        $this->assertTrue($quorumGate !== null && $quorumGate->status === ProcurementGateStatus::IN_PROGRESS, 'Quorum-Gate bleibt nach 1 Override-Stimme offen (IN_PROGRESS, nicht genehmigt)');
        $this->assertTrue($quorumGate->approvalsReceivedCount === 1, 'Override-Stimme zählt als genau 1 Quorum-Stimme im Beschaffungs-Gate');
        $this->assertTrue(count($quorumVotes) === 1 && $quorumVotes[0]->isOverride === true, 'AppProcurementGateVote::$isOverride ist true');

        $doubleGateVote = false;
        try {
            $procService->submitGateVote(new SubmitGateVoteDto(
                procurementId: 300, gateInstanceId: 401, voteStatus: ProcurementGateStatus::APPROVED,
                formData: [], conditionsText: null, decisionComment: 'Zweite Stimme Versuch',
                aiAssisted: false, aiSourceAttachmentIds: [], actorUserId: 6, isOverride: true,
            ));
        } catch (ValidationException) {
            $doubleGateVote = true;
        }
        $this->assertTrue($doubleGateVote, 'Doppelabstimmung auf Quorum-Gate bleibt auch bei Override gesperrt');
    }

    // =========================================================================
    // 6. IRM-Rezertifizierungen (IrmService & IrmRepository)
    // =========================================================================

    private function testIrmCertificationStrictReviewerDeputiesAndOverride(): void
    {
        $pdo = $this->createFixturePdo();
        $now = $this->now;

        $campaign = new IrmCertificationCampaign(500, 'Jahresrezertifizierung CRM', 10, 2, '2026-12-31', IrmCampaignStatus::ACTIVE, $now);
        $items = [
            600 => new IrmCertificationItem(
                id: 600, campaignId: 500, userEntitlementId: 700, decision: IrmDecision::PENDING,
                comment: null, decidedAt: null, decidedBy: null, userId: 4, userName: 'Erika Muster',
                userEmail: 'erika@example.test', entitlementName: 'CRM_EXPORT', entitlementIdentifier: 'CRM_EXPORT',
                deltaStatus: IrmDeltaStatus::CONFORM, entitlementId: 50,
            ),
            601 => new IrmCertificationItem(
                id: 601, campaignId: 500, userEntitlementId: 701, decision: IrmDecision::PENDING,
                comment: null, decidedAt: null, decidedBy: null, userId: 6, userName: 'Otto Override',
                userEmail: 'override1@example.test', entitlementName: 'CRM_EXPORT', entitlementIdentifier: 'CRM_EXPORT',
                deltaStatus: IrmDeltaStatus::CONFORM, entitlementId: 50,
            ),
        ];

        $irmRepo = new class($pdo, $campaign, $items) extends IrmRepository {
            public function __construct(PDO $p, private IrmCertificationCampaign $c, public array &$items) { parent::__construct($p); }
            public function findCampaignById(int $id): ?IrmCertificationCampaign { return $id === 500 ? $this->c : null; }
            public function findCertificationItemById(int $itemId): ?IrmCertificationItem { return $this->items[$itemId] ?? null; }
            public function decideCertificationItem(int $itemId, IrmDecision $decision, ?string $comment, int $decidedByUserId, DateTimeImmutable $decidedAt, bool $isOverride = false): void {
                $i = $this->items[$itemId];
                $this->items[$itemId] = new IrmCertificationItem(
                    id: $i->id, campaignId: $i->campaignId, userEntitlementId: $i->userEntitlementId,
                    decision: $decision, comment: $comment, decidedAt: $decidedAt, decidedBy: $decidedByUserId,
                    userId: $i->userId, userName: $i->userName, userEmail: $i->userEmail,
                    entitlementName: $i->entitlementName, entitlementIdentifier: $i->entitlementIdentifier,
                    deltaStatus: $i->deltaStatus, entitlementId: $i->entitlementId, isOverride: $isOverride,
                );
            }
            public function findUserEntitlementById(int $id): ?IrmUserEntitlement {
                $now = new DateTimeImmutable('2026-12-12 12:00:00', new DateTimeZone('UTC'));
                if ($id === 700 || $id === 701) {
                    return new IrmUserEntitlement(
                        id: $id, userId: $id === 700 ? 4 : 6, entitlementId: 50,
                        assignmentType: \App\Enums\IrmAssignmentType::DIRECT_EXCEPTION, sourcePositionId: null,
                        ticketId: null, status: \App\Enums\IrmEntitlementStatus::ACTIVE,
                        validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
                        createdAt: $now, updatedAt: $now,
                    );
                }
                return null;
            }
            public function markUserEntitlementCertified(int $userEntitlementId, int $certifiedByUserId, DateTimeImmutable $certifiedAt): void {}
            public function checkAndUpdateCampaignCompletion(int $campaignId): void {}
        };

        $audits = [];
        $irmService = new IrmService(
            pdo:              $pdo,
            irmRepository:    $irmRepo,
            ticketRepository: new TicketRepository($pdo),
            cmdbRepository:   new CmdbRepository($pdo),
            userRepository:   $this->createUserRepo($pdo),
            auditLogger:      $this->createAuditLogger($pdo, $audits),
            clock:            $this->clock,
        );

        // Verify SQL generated by IrmRepository::findCampaignsForReviewer() binds active principal (2) for deputy (3)
        $pdo->executedQueries = [];
        $realIrmRepo = new IrmRepository($pdo);
        $realIrmRepo->findCampaignsForReviewer(3, $this->now);
        $irmQuery = end($pdo->executedQueries);
        $this->assertTrue(str_contains($irmQuery['sql'], 'c.reviewer_id IN (:rev_0, :rev_1)'), 'findCampaignsForReviewer erweitert Abfrage um aktive Stellvertreter-Vertretene');
        $this->assertTrue(($irmQuery['params'][':rev_0'] ?? null) === 3 && ($irmQuery['params'][':rev_1'] ?? null) === 2, 'findCampaignsForReviewer bindet Prüfer + aktiven Vertretenen');

        // Admin (1) ohne approval.override wird blockiert
        $adminIrmBlocked = false;
        try {
            $irmService->decideCertificationItem(new DecideCertificationItemDto(
                campaignId: 500, itemId: 600, reviewerId: 1, decision: IrmDecision::CONFIRMED, comment: 'Admin-Versuch',
            ));
        } catch (AuthorizationException) {
            $adminIrmBlocked = true;
        }
        $this->assertTrue($adminIrmBlocked, 'Admin ohne approval.override darf fremde IRM-Rezertifizierung nicht entscheiden');

        // Selbst-Rezertifizierung (Item 601 gehört User 6) bleibt auch mit approval.override gesperrt
        $selfReviewBlocked = false;
        try {
            $irmService->decideCertificationItem(new DecideCertificationItemDto(
                campaignId: 500, itemId: 601, reviewerId: 6, decision: IrmDecision::CONFIRMED, comment: 'Selbstprüfung',
            ));
        } catch (AuthorizationException) {
            $selfReviewBlocked = true;
        }
        $this->assertTrue($selfReviewBlocked, 'Selbst-Rezertifizierung bleibt auch mit approval.override gesperrt');

        // Override-User (6) ohne Begründung -> ValidationException
        $irmNoComment = false;
        try {
            $irmService->decideCertificationItem(new DecideCertificationItemDto(
                campaignId: 500, itemId: 600, reviewerId: 6, decision: IrmDecision::CONFIRMED, comment: '   ',
            ));
        } catch (ValidationException) {
            $irmNoComment = true;
        }
        $this->assertTrue($irmNoComment, 'IRM-Rezertifizierungs-Override ohne Pflichtbegründung wird abgelehnt');

        // Override-User (6) MIT Begründung entscheidet Item 600 -> is_override = true + Audit
        $irmService->decideCertificationItem(new DecideCertificationItemDto(
            campaignId: 500, itemId: 600, reviewerId: 6, decision: IrmDecision::CONFIRMED, comment: 'Geprüfte Sonderfreigabe im Jahresaudit',
        ));
        $item600 = $irmRepo->findCertificationItemById(600);
        $this->assertTrue($item600->decision === IrmDecision::CONFIRMED && $item600->isOverride === true, 'IRM-Rezertifizierung 600 per Override mit is_override=true bestätigt');

        $lastAudit = end($audits);
        $this->assertTrue(($lastAudit->newValues['is_override'] ?? false) === true && ($lastAudit->newValues['decision_mode'] ?? '') === 'override', 'IRM-Audit-Log dokumentiert Override sauber');

        // Aktiver Stellvertreter (3) von Reviewer (2) darf Item 601 regulär (is_override = false) entscheiden
        $irmService->decideCertificationItem(new DecideCertificationItemDto(
            campaignId: 500, itemId: 601, reviewerId: 3, decision: IrmDecision::CONFIRMED, comment: null,
        ));
        $item601 = $irmRepo->findCertificationItemById(601);
        $this->assertTrue($item601->decision === IrmDecision::CONFIRMED && $item601->isOverride === false, 'Aktiver persönlicher Stellvertreter darf IRM-Rezertifizierung regulär ohne Override-Flag entscheiden');
    }

    // =========================================================================
    // 7. Routen-Harmonisierung & Multi-DBMS-Migrationsparität
    // =========================================================================

    private function testRouteHarmonizationAndMultiDbmsMigrationParity(): void
    {
        $root = dirname(__DIR__, 2);
        $routes = (string) file_get_contents($root . '/app/Config/routes.php');

        $this->assertTrue(
            str_contains($routes, "\$router->post('/changes/{id}/approvals/decide', [ChangeController::class, 'decideApproval'], [AuthMiddleware::class, 'module:change_management']);"),
            'Route /changes/{id}/approvals/decide blockiert Stellvertreter nicht per can:change.approve'
        );
        $this->assertTrue(
            str_contains($routes, "\$router->post('/irm/certification/{id}/decide', [\\App\\Controllers\\Irm\\CertificationController::class, 'decide'], [AuthMiddleware::class, 'module:irm']);"),
            'Route /irm/certification/{id}/decide blockiert Stellvertreter nicht per can:irm.certification.review'
        );

        $migrationPaths = [
            $root . '/database/migrations/075_harden_approval_authorization_and_override.sql',
            $root . '/database/migrations/mysql/075_harden_approval_authorization_and_override.sql',
            $root . '/database/migrations/pgsql/075_harden_approval_authorization_and_override.sql',
            $root . '/database/migrations/sqlsrv/075_harden_approval_authorization_and_override.sql',
        ];
        $tables = [
            'ticket_approvals',
            'ticket_approval_votes',
            'change_approvals',
            'app_procurement_gate_instances',
            'app_procurement_gate_votes',
            'irm_certification_items',
        ];

        foreach ($migrationPaths as $path) {
            $this->assertTrue(is_file($path), 'Migration 075 existiert: ' . basename(dirname($path)) . '/' . basename($path));
            $sql = (string) file_get_contents($path);
            $this->assertTrue(str_contains($sql, 'approval.override'), 'Migration 075 registriert approval.override: ' . $path);
            foreach ($tables as $tbl) {
                $this->assertTrue(str_contains($sql, $tbl) && str_contains($sql, 'is_override'), "Migration 075 ergänzt is_override für {$tbl}");
            }
        }
    }

    // =========================================================================
    // Hilfs-Fixtures
    // =========================================================================

    private function createFixturePdo(): F079MockPdo
    {
        $pdo = new F079MockPdo();
        $now = $this->now;

        $pdo->rolePermissions = [
            1 => ['user.manage', 'role.manage', 'system.settings', 'approval.decide', 'service_center.view_all', 'procurement.manage', 'procurement.gate.decide'],
            2 => ['ticket.work'],
            3 => ['change.approve', 'procurement.manage'],
            4 => ['approval.decide', 'change.approve'],
            5 => ['audit.view', 'approval.decide'],
            6 => ['ticket.create'],
            7 => ['approval.decide', 'approval.override'],
            8 => ['audit.view', 'approval.decide', 'approval.override'],
        ];

        $makeUser = fn(int $id, int $roleId, UserRole $baseRole, string $roleSlug, string $username): User => new User(
            id: $id, roleId: $roleId, role: $baseRole, roleName: ucfirst($roleSlug),
            username: $username, email: $username . '@example.test', passwordHash: 'x',
            firstName: ucfirst($username), lastName: 'Test', department: 'IT', phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $now, updatedAt: $now, roleSlug: $roleSlug,
        );

        $pdo->users = [
            1  => $makeUser(1, 1, UserRole::ADMIN, 'admin', 'admin'),
            2  => $makeUser(2, 4, UserRole::APPROVER, 'approver', 'approver1'),
            3  => $makeUser(3, 6, UserRole::REQUESTER, 'requester', 'deputy1'),
            4  => $makeUser(4, 6, UserRole::REQUESTER, 'requester', 'requester1'),
            5  => $makeUser(5, 2, UserRole::AGENT, 'agent', 'agent1'),
            6  => $makeUser(6, 7, UserRole::APPROVER, 'override_admin', 'override1'),
            7  => $makeUser(7, 6, UserRole::REQUESTER, 'requester', 'groupmember1'),
            8  => $makeUser(8, 6, UserRole::REQUESTER, 'requester', 'groupdeputy1'),
            9  => $makeUser(9, 8, UserRole::REVISOR, 'revisor_override', 'revoverride'),
            11 => $makeUser(11, 3, UserRole::TEAMLEAD, 'teamlead', 'tl1'),
            12 => $makeUser(12, 4, UserRole::APPROVER, 'approver', 'appr2'),
        ];

        $pdo->deputyRows = [
            [
                'id' => 1, 'user_id' => 2, 'deputy_user_id' => 3,
                'valid_from' => '2026-12-01', 'valid_until' => '2026-12-31', 'is_active' => 1,
                'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
            ],
            [
                'id' => 2, 'user_id' => 7, 'deputy_user_id' => 8,
                'valid_from' => '2026-12-01', 'valid_until' => '2026-12-31', 'is_active' => 1,
                'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
            ],
        ];

        return $pdo;
    }

    private function createUserRepo(F079MockPdo $pdo): UserRepository
    {
        return new class($pdo) extends UserRepository {
            public function __construct(private F079MockPdo $mp) { parent::__construct($mp); }
            public function findById(int $id): ?User { return $this->mp->users[$id] ?? null; }
            public function findAll(): array { return array_values($this->mp->users); }
        };
    }

    private function createRoleRepo(F079MockPdo $pdo): RoleRepository
    {
        $now = $this->now;
        $roles = [
            1 => new Role(1, 'admin', 'Administrator', null, true, UserRole::ADMIN, $now),
            2 => new Role(2, 'agent', 'Bearbeiter', null, true, UserRole::AGENT, $now),
            3 => new Role(3, 'teamlead', 'Teamleitung', null, true, UserRole::TEAMLEAD, $now),
            4 => new Role(4, 'approver', 'Genehmiger', null, true, UserRole::APPROVER, $now),
            5 => new Role(5, 'revisor', 'Prüfer', null, true, UserRole::REVISOR, $now),
            6 => new Role(6, 'requester', 'Melder', null, true, UserRole::REQUESTER, $now),
            7 => new Role(7, 'override_admin', 'Sonder-Genehmiger', null, false, UserRole::APPROVER, $now),
            8 => new Role(8, 'revisor_override', 'Prüfer-Test', null, false, UserRole::REVISOR, $now),
        ];
        return new class($pdo, $roles) extends RoleRepository {
            public function __construct(PDO $p, private array $roles) { parent::__construct($p); }
            public function findById(int $id): ?Role { return $this->roles[$id] ?? null; }
        };
    }

    /** @param array<int, list<int>> $userCenterAccess */
    private function createServiceCenterRepo(F079MockPdo $pdo, array &$userCenterAccess): ServiceCenterRepository
    {
        $now = $this->now;
        $centers = [
            1 => new ServiceCenter(id: 1, slug: 'it', codePrefix: 'IT', name: 'IT-Service', isConfidential: false, isActive: true, createdAt: $now, updatedAt: $now),
            2 => new ServiceCenter(id: 2, slug: 'hr', codePrefix: 'HR', name: 'Personal (Vertraulich)', isConfidential: true, isActive: true, createdAt: $now, updatedAt: $now),
        ];
        return new class($pdo, $centers, $userCenterAccess) extends ServiceCenterRepository {
            public function __construct(PDO $p, private array $centers, public array &$access) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter { return $this->centers[$id] ?? null; }
            public function findAll(bool $onlyActive = false): array { return array_values($this->centers); }
            public function findCentersForUser(int $userId): array {
                $ids = $this->access[$userId] ?? [];
                $out = [];
                foreach ($ids as $id) {
                    if (isset($this->centers[$id])) {
                        $out[] = $this->centers[$id];
                    }
                }
                return $out;
            }
            public function findCenterIdsForUser(int $userId): array { return $this->access[$userId] ?? []; }
            public function findCenterIdsForUserViaGroups(int $userId): array { return []; }
            public function findVisibleCenterIdsForUser(int $userId, bool $canViewAll): array {
                if ($canViewAll) {
                    return array_keys($this->centers);
                }
                $assigned = $this->access[$userId] ?? [];
                $visible = [];
                foreach ($this->centers as $id => $c) {
                    if (!$c->isConfidential || in_array($id, $assigned, true)) {
                        $visible[] = $id;
                    }
                }
                return $visible;
            }
        };
    }

    /** @param list<RecordAuditLogDto> $audits */
    private function createAuditRepo(F079MockPdo $pdo, array &$audits): AuditLogRepository
    {
        return new class($pdo, $audits) extends AuditLogRepository {
            public function __construct(PDO $p, public array &$logs) { parent::__construct($p); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };
    }

    /** @param list<RecordAuditLogDto> $audits */
    private function createAuditLogger(F079MockPdo $pdo, array &$audits): AuditLoggerService
    {
        return new AuditLoggerService($this->createAuditRepo($pdo, $audits), $this->clock);
    }

    private function makeTicket(int $id, string $number, int $requesterId, int $serviceCenterId): Ticket
    {
        return new Ticket(
            id: $id, ticketNumber: $number, type: TicketType::SERVICE_REQUEST, catalogItemId: null,
            catalogItemName: null, requesterId: $requesterId, requesterName: 'Requester',
            requesterDepartment: 'IT', assignedAgentId: 5, assignedAgentName: 'Agent',
            masterTicketId: null, title: 'Test-Ticket #' . $id, description: 'Beschreibung',
            category: 'Software', status: TicketStatus::IN_PROGRESS,
            impact: Impact::LOW, urgency: Urgency::LOW, priority: Priority::P4_LOW,
            customFields: null, resolutionSummary: null, version: 1,
            resolvedAt: null, closedAt: null, createdAt: $this->now, updatedAt: $this->now,
            serviceCenterId: $serviceCenterId,
        );
    }

    private function makeChange(int $id, string $number, int $requesterId, int $serviceCenterId): ChangeRequest
    {
        return new ChangeRequest(
            id: $id, changeNumber: $number, templateId: null, serviceCenterId: $serviceCenterId,
            requesterId: $requesterId, assignedUserId: 5, title: 'Test-Change #' . $id,
            description: 'Beschreibung', changeCategory: ChangeCategory::UPDATE,
            targetType: ChangeTargetType::CMDB_ASSETS, deploymentTypeId: null,
            riskLevel: ChangeRiskLevel::MEDIUM, impact: Impact::MEDIUM, urgency: Urgency::MEDIUM,
            priority: Priority::P3_MEDIUM, changePhase: ChangePhase::CAB_REVIEW,
            isEmergencyFastTrack: false, emergencyJustification: null,
            plannedStartAt: $this->now, plannedEndAt: $this->now,
            actualStartAt: null, actualEndAt: null, requiresDowntime: false, estimatedDowntimeMinutes: 0,
            implementationPlan: 'Plan', rollbackPlan: 'Rollback', testPlan: null, communicationPlan: null,
            customFields: null, publishMaintenanceWindow: false, monitoredServiceId: null, broadcastId: null,
            relatedProblemId: null, relatedKnownErrorId: null, pirSummary: null, outcome: null,
            pirCompletedByUserId: null, pirCompletedAt: null, createdAt: $this->now, updatedAt: $this->now,
        );
    }

    private function makeProcurement(int $id, string $number, int $requesterUserId, int $serviceCenterId): AppProcurementRequest
    {
        return new AppProcurementRequest(
            id: $id, requestNumber: $number, blueprintId: 1, title: 'App #' . $id,
            applicationName: 'CRM App #' . $id, vendorName: 'Acme', targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS, status: ProcurementStatus::IN_REVIEW,
            currentStageKey: 'stage_1', requesterUserId: $requesterUserId, businessOwnerUserId: null,
            technicalOwnerUserId: null, serviceCenterId: $serviceCenterId, costCenter: null,
            estimatedUsersCount: 25, estimatedOneTimeCost: 0.0, estimatedAnnualCost: 5000.0,
            currency: 'EUR', intakeData: [], blueprintSnapshot: [], finalDecisionSummary: null,
            compiledConditionsText: null, linkedCmdbCiId: null, linkedContractId: null,
            linkedLicenseId: null, linkedChangeTicketId: null, finalPdfStoragePath: null,
            finalPdfSha256: null, submittedAt: $this->now, completedAt: null,
            createdAt: $this->now, updatedAt: $this->now,
        );
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ApprovalAuthorizationHardeningTest())->runAll();
}
