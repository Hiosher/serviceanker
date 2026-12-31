<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\CsvSafetyHelper;
use App\Core\DatabaseConnection;
use App\Core\MarkdownHelper;
use App\DTOs\GdprAnonymizationResultDto;
use App\DTOs\LinkBroadcastTicketDto;
use App\DTOs\RequestEntitlementDto;
use App\DTOs\SaveLdapGroupMappingDto;
use App\DTOs\Scim\CreateScimGroupMappingDto;
use App\DTOs\SubscribeBroadcastDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ApprovalStatus;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Enums\Priority;
use App\Enums\ProcurementGateStatus;
use App\Enums\ProcurementStatus;
use App\Enums\ServiceCenterMemberRole;
use App\Enums\ServiceHealthStatus;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\ChangeApproval;
use App\Models\ChangeRequest;
use App\Models\ConfigurationItem;
use App\Models\IrmEntitlement;
use App\Models\LlmConfiguration;
use App\Models\MonitoredService;
use App\Models\Role;
use App\Models\ScimGroupMapping;
use App\Models\ServiceCenter;
use App\Models\ServiceIncidentBroadcast;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\User;
use App\Repositories\AiTaskConfigurationRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\ChangeWorkflowRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\ReportingRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ScimMappingRepository;
use App\Repositories\ScimTokenRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Services\AiConfigurationService;
use App\Services\AppProcurementAccessService;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use App\Services\ChangeWorkflowService;
use App\Services\IrmService;
use App\Services\IrmServiceAnkerConnectorService;
use App\Services\LdapSyncService;
use App\Services\Llm\OllamaClient;
use App\Services\ModuleManagementService;
use App\Services\ProblemService;
use App\Services\RoleService;
use App\Services\ScimProvisioningService;
use App\Services\ServiceCenterScopeService;
use App\Services\StatusPageService;
use App\Services\TicketAiAssistantService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\\Unit\\Phase1CapturingStatement')) {
    final class Phase1CapturingStatement extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows;
        private int $cursor = 0;

        /**
         * @param list<array<string, mixed>> $rows
         * @param array<int, array{sql: string, params: array<mixed>}> $log
         * @param \Closure|null $onExecute
         */
        public function __construct(
            private string $sql,
            array $rows,
            private array &$log,
            private ?\Closure $onExecute = null,
        ) {
            $this->rows = $rows;
        }

        public function execute(?array $params = null): bool
        {
            $p = $params ?? [];
            $this->log[] = ['sql' => $this->sql, 'params' => $p];
            if ($this->onExecute !== null) {
                $res = ($this->onExecute)($this->sql, $p);
                if (is_array($res)) {
                    $this->rows = $res;
                }
            }
            $this->cursor = 0;
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            return $this->rows[$this->cursor++];
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            if ($mode === PDO::FETCH_COLUMN) {
                $out = [];
                foreach ($this->rows as $r) {
                    $vals = array_values($r);
                    $out[] = $vals[0] ?? null;
                }
                return $out;
            }
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            $row = array_values($this->rows[$this->cursor++]);
            return $row[$column] ?? false;
        }
    }
}

if (!class_exists('Tests\\Unit\\Phase1FakeDatabaseConnection')) {
    /**
     * Erbt von App\Core\DatabaseConnection (Produktions-Subklasse von PDO), ohne DB-Treiber zu benötigen.
     */
    final class Phase1FakeDatabaseConnection extends DatabaseConnection
    {
        /** @var list<array{sql: string, params: array<mixed>}> */
        public array $executed = [];
        public bool $inTx = false;

        /** @param \Closure|null $resolver */
        public function __construct(
            private ?\Closure $resolver = null,
            private bool $throwOnPrepare = false,
        ) {}

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            if ($this->throwOnPrepare) {
                throw new RuntimeException('Simulated production DB error on DatabaseConnection');
            }
            return new Phase1CapturingStatement($query, [], $this->executed, $this->resolver);
        }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            if ($this->throwOnPrepare) {
                throw new RuntimeException('Simulated production DB error on DatabaseConnection');
            }
            $rows = [];
            $this->executed[] = ['sql' => $query, 'params' => []];
            if ($this->resolver !== null) {
                $res = ($this->resolver)($query, []);
                if (is_array($res)) {
                    $rows = $res;
                }
            }
            return new Phase1CapturingStatement($query, $rows, $this->executed, null);
        }
    }
}

/**
 * Security-Audit v1.6.1 – Phase 1 Regressionstests (SA-AUD-H01 bis SA-AUD-H09).
 */
final class SecurityAuditV161Phase1Test
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-31 12:00:00', new DateTimeZone('UTC'));
        $now = $this->now;
        $this->clock = new readonly class($now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    public function runAll(): void
    {
        $this->testH01ConfidentialApprovalPools();
        $this->testH02ConfidentialProcurementAndRequesterInternalNotes();
        $this->testH03ConfidentialScBlockedInLdapScimIrm();
        $this->testH04StatusPageConfidentialIsolation();
        $this->testH05DatabaseConnectionFailClosedChecks();
        $this->testH06CsvSafetyHelperMalformedUtf8();
        $this->testH07MarkdownHelperAttributeBreakout();
        $this->testH08TicketAiTriagePriorityAuthorization();
        $this->testH09GdprArt17ScrubbingAndControllerDto();

        echo "✅ [OK] SecurityAuditV161Phase1Test: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assertTrue(bool $cond, string $msg): void
    {
        $this->assertions++;
        if (!$cond) {
            throw new RuntimeException("Assertion failed: {$msg}");
        }
    }

    private function assertFalse(bool $cond, string $msg): void
    {
        $this->assertTrue(!$cond, $msg);
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion failed: {$msg} (Expected: " . var_export($expected, true) . ', Actual: ' . var_export($actual, true) . ')'
            );
        }
    }

    /** @return array<int, User> */
    private function buildUsers(): array
    {
        $mk = fn(int $id, int $roleId, UserRole $role, string $roleSlug, string $username): User => new User(
            id: $id, roleId: $roleId, role: $role, roleName: ucfirst($roleSlug),
            username: $username, email: $username . '@example.test', passwordHash: 'x',
            firstName: ucfirst($username), lastName: 'Test', department: 'IT', phone: null,
            isActive: true, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $this->now, updatedAt: $this->now, roleSlug: $roleSlug,
        );

        return [
            1 => $mk(1, 1, UserRole::ADMIN, 'admin', 'sysadmin'),
            2 => $mk(2, 4, UserRole::APPROVER, 'approver', 'ext_approver'),
            3 => $mk(3, 4, UserRole::APPROVER, 'approver', 'hr_approver'),
            4 => $mk(4, 2, UserRole::TEAMLEAD, 'teamlead', 'ext_lead'),
            5 => $mk(5, 2, UserRole::TEAMLEAD, 'teamlead', 'hr_lead'),
            6 => $mk(6, 3, UserRole::AGENT, 'agent', 'it_agent'),
            7 => $mk(7, 5, UserRole::REQUESTER, 'requester', 'enduser'),
            8 => $mk(8, 6, UserRole::REVISOR, 'revisor', 'auditor'),
        ];
    }

    /** @return array<int, ServiceCenter> */
    private function buildCenters(): array
    {
        return [
            1 => new ServiceCenter(id: 1, slug: 'it', codePrefix: 'IT', name: 'IT Support', isActive: true, isConfidential: false, aiEnabled: true, createdAt: $this->now, updatedAt: $this->now),
            2 => new ServiceCenter(id: 2, slug: 'hr-secret', codePrefix: 'HR', name: 'HR Vertraulich', isActive: true, isConfidential: true, aiEnabled: true, createdAt: $this->now, updatedAt: $this->now),
        ];
    }

    private function createUserRepo(PDO $pdo, array $users, array $rolePerms = []): UserRepository
    {
        return new class($pdo, $users, $rolePerms) extends UserRepository {
            /**
             * @param array<int, User> $users
             * @param array<int, list<string>> $rolePerms
             */
            public function __construct(PDO $p, private array $users, private array $rolePerms) { parent::__construct($p); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->rolePerms[$roleId] ?? []; }
        };
    }

    /**
     * @param array<int, ServiceCenter> $centers
     * @param array<int, list<int>> $userCenterIds
     * @param array<int, list<int>> $leadCenterIds
     */
    private function createScRepo(PDO $pdo, array $centers, array $userCenterIds, array $leadCenterIds = []): ServiceCenterRepository
    {
        return new class($pdo, $centers, $userCenterIds, $leadCenterIds) extends ServiceCenterRepository {
            /**
             * @param array<int, ServiceCenter> $centers
             * @param array<int, list<int>> $userCenterIds
             * @param array<int, list<int>> $leadCenterIds
             */
            public function __construct(PDO $p, private array $centers, private array $userCenterIds, private array $leadCenterIds) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter { return $this->centers[$id] ?? null; }
            public function findBySlug(string $slug): ?ServiceCenter
            {
                foreach ($this->centers as $c) {
                    if (strtolower($c->slug) === strtolower($slug)) {
                        return $c;
                    }
                }
                return null;
            }
            public function findAllActive(): array { return array_values($this->centers); }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool
            {
                return in_array($centerId, $this->userCenterIds[$userId] ?? [], true);
            }
            public function isUserLeadOfCenter(int $centerId, int $userId): bool
            {
                return in_array($centerId, $this->leadCenterIds[$userId] ?? [], true);
            }
            public function findCentersForUser(int $userId): array
            {
                $out = [];
                foreach ($this->userCenterIds[$userId] ?? [] as $cid) {
                    if (isset($this->centers[$cid])) {
                        $out[] = $this->centers[$cid];
                    }
                }
                return $out;
            }
            public function findLeadCentersForUser(int $userId): array
            {
                $out = [];
                foreach ($this->leadCenterIds[$userId] ?? [] as $cid) {
                    if (isset($this->centers[$cid])) {
                        $out[] = $this->centers[$cid];
                    }
                }
                return $out;
            }
            public function findLeadUsersForCenter(int $centerId): array { return []; }
            public function findUserCenterAssignment(int $centerId, int $userId): ?array
            {
                if (!$this->isUserAssignedToCenter($centerId, $userId)) {
                    return null;
                }
                $role = $this->isUserLeadOfCenter($centerId, $userId) ? 'lead' : 'agent';
                return ['service_center_id' => $centerId, 'user_id' => $userId, 'member_role' => $role, 'source' => 'manual'];
            }
        };
    }

    // =========================================================================
    // SA-AUD-H01: Vertrauliche Service-Center in Ticket- & Change-Genehmigungspools
    // =========================================================================
    private function testH01ConfidentialApprovalPools(): void
    {
        $users = $this->buildUsers();
        $centers = $this->buildCenters();
        $pdo = new Phase1FakeDatabaseConnection(static function (string $sql, array $params): array {
            if (str_contains($sql, 'INNER JOIN `roles` r') && ($params[':role_slug'] ?? '') === 'approver') {
                return [['id' => 2], ['id' => 3]];
            }
            return [];
        });

        $userRepo = $this->createUserRepo($pdo, $users, [2 => ['sla.override']]);
        // User 3 ist Mitglied in vertraulichem SC 2; User 2 & User 4 sind NUR außerhalb von SC 2
        $scRepo = $this->createScRepo($pdo, $centers, [3 => [2], 4 => [1], 6 => [1]], [4 => [1]]);
        $scopeSvc = new ServiceCenterScopeService($scRepo, $userRepo);
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int { return 1; }
        }, $this->clock);

        $ticketConf = new Ticket(
            id: 100, ticketNumber: 'SR#2026-0100', type: TicketType::SERVICE_REQUEST,
            catalogItemId: null, catalogItemName: null, requesterId: 7, requesterName: 'Enduser',
            requesterDepartment: 'HR', assignedAgentId: null, assignedAgentName: null, masterTicketId: null,
            title: 'Vertrauliche Gehaltsanpassung', description: 'Geheim', category: 'HR',
            status: TicketStatus::IN_PROGRESS, impact: Impact::MEDIUM, urgency: Urgency::MEDIUM, priority: Priority::P3_MEDIUM,
            customFields: null, resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
            createdAt: $this->now, updatedAt: $this->now, slaProfileId: 1, serviceCenterId: 2, lastActivityAt: $this->now,
        );
        $ticketOpen = new Ticket(
            id: 101, ticketNumber: 'SR#2026-0101', type: TicketType::SERVICE_REQUEST,
            catalogItemId: null, catalogItemName: null, requesterId: 7, requesterName: 'Enduser',
            requesterDepartment: 'IT', assignedAgentId: null, assignedAgentName: null, masterTicketId: null,
            title: 'Monitorbestellung', description: 'Normal', category: 'IT',
            status: TicketStatus::IN_PROGRESS, impact: Impact::LOW, urgency: Urgency::LOW, priority: Priority::P4_LOW,
            customFields: null, resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
            createdAt: $this->now, updatedAt: $this->now, slaProfileId: 1, serviceCenterId: 1, lastActivityAt: $this->now,
        );

        $ticketRepo = new class($pdo, [100 => $ticketConf, 101 => $ticketOpen]) extends TicketRepository {
            /** @param array<int, Ticket> $map */
            public function __construct(PDO $p, private array $map) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $this->map[$id] ?? null; }
        };

        $confApprApprover = new TicketApproval(
            id: 500, ticketId: 100, stepNumber: 1, approverId: null, approverName: null,
            roleSlug: 'approver', status: ApprovalStatus::PENDING, comment: null,
            decidedAt: null, createdAt: $this->now, approverSource: 'role',
        );
        $confApprTeamlead = new TicketApproval(
            id: 501, ticketId: 100, stepNumber: 2, approverId: null, approverName: null,
            roleSlug: 'teamlead', status: ApprovalStatus::PENDING, comment: null,
            decidedAt: null, createdAt: $this->now, approverSource: 'role',
        );
        $openApprApprover = new TicketApproval(
            id: 502, ticketId: 101, stepNumber: 1, approverId: null, approverName: null,
            roleSlug: 'approver', status: ApprovalStatus::PENDING, comment: null,
            decidedAt: null, createdAt: $this->now, approverSource: 'role',
        );

        $cmdbRepo = new class($pdo, [100 => [$confApprApprover, $confApprTeamlead], 101 => [$openApprApprover]]) extends CmdbRepository {
            /** @param array<int, list<TicketApproval>> $byTicket */
            public function __construct(PDO $p, private array $byTicket) { parent::__construct($p); }
            public function findApprovalsByTicketId(int $ticketId): array { return $this->byTicket[$ticketId] ?? []; }
            public function hasUserVotedOnApproval(int $approvalId, int $userId): bool { return false; }
        };
        $deputyRepo = new class($pdo) extends UserDeputyRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isDeputyFor(int $principalUserId, int $deputyUserId, ?DateTimeImmutable $atDate = null): bool { return false; }
            public function findDeputiesForUser(int $userId, bool $onlyActive = true): array { return []; }
        };
        $coReqRepo = new class($pdo) extends \App\Repositories\TicketCoRequesterRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findUserIdsByTicketId(int $ticketId): array { return []; }
        };

        $approvalSvc = new ApprovalWorkflowService(
            pdo:                     $pdo,
            cmdbRepository:          $cmdbRepo,
            ticketRepository:        $ticketRepo,
            auditLogger:             $auditLogger,
            clock:                   $this->clock,
            deputyRepository:        $deputyRepo,
            userRepository:          $userRepo,
            serviceCenterRepository: $scRepo,
            scopeService:            $scopeSvc,
            coRequesterRepository:   $coReqRepo,
        );

        $this->assertFalse(
            $approvalSvc->canUserDecideApprovalRegular($confApprApprover, 2, 'approver'),
            'SA-AUD-H01: Externer Approver darf rollenbasierte Genehmigung auf vertraulichem SC nicht entscheiden'
        );
        $this->assertFalse(
            $approvalSvc->isUserAuthorizedApproverForTicket(100, 2, 'approver'),
            'SA-AUD-H01: Externer Approver erhält keinen Sonder-Lesezugriff (inkl. is_internal) auf vertrauliches Ticket'
        );
        $this->assertFalse(
            $approvalSvc->canUserDecideApprovalRegular($confApprTeamlead, 4, 'teamlead'),
            'SA-AUD-H01: Externer Teamlead darf vertrauliches SC ohne SC-Leads nicht via Rollenpool entscheiden'
        );
        $this->assertTrue(
            $approvalSvc->canUserDecideApprovalRegular($confApprApprover, 3, 'approver'),
            'SA-AUD-H01: Mitglied des vertraulichen SC (#3) mit Rolle approver darf entscheiden'
        );
        $this->assertTrue(
            $approvalSvc->canUserDecideApprovalRegular($openApprApprover, 2, 'approver'),
            'SA-AUD-H01: Nicht-vertrauliches Ticket bleibt für reguläre Approver entscheidbar'
        );

        $recipients = $approvalSvc->resolveApprovalRecipientUsers($confApprApprover);
        $recipientIds = array_map(static fn(User $u): int => $u->id, $recipients);
        $this->assertFalse(in_array(2, $recipientIds, true), 'SA-AUD-H01: Externer Approver (#2) erhält keine Mail zu vertraulichem Ticket');
        $this->assertTrue(in_array(3, $recipientIds, true), 'SA-AUD-H01: Internes SC-Mitglied (#3) erhält Genehmigungs-Mail');

        // ChangeWorkflowService
        $mkChange = fn(int $id, string $num, string $title, int $scId): ChangeRequest => new ChangeRequest(
            id: $id, changeNumber: $num, templateId: null, serviceCenterId: $scId,
            requesterId: 7, assignedUserId: 3, title: $title, description: 'Beschreibung',
            changeCategory: ChangeCategory::UPDATE, targetType: ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId: null, riskLevel: ChangeRiskLevel::HIGH, impact: Impact::HIGH,
            urgency: Urgency::MEDIUM, priority: Priority::P2_HIGH, changePhase: ChangePhase::CAB_REVIEW,
            isEmergencyFastTrack: false, emergencyJustification: null,
            plannedStartAt: $this->now, plannedEndAt: $this->now->modify('+2 hours'),
            actualStartAt: null, actualEndAt: null, requiresDowntime: false, estimatedDowntimeMinutes: 0,
            implementationPlan: 'Plan', rollbackPlan: 'Rollback', testPlan: null, communicationPlan: null,
            customFields: null, publishMaintenanceWindow: false, monitoredServiceId: null,
            broadcastId: null, relatedProblemId: null, relatedKnownErrorId: null,
            pirSummary: null, outcome: null, pirCompletedByUserId: null, pirCompletedAt: null,
            createdAt: $this->now, updatedAt: $this->now,
        );
        $confChange = $mkChange(700, 'CHG#2026-0700', 'HR-Lohnsystem', 2);
        $openChange = $mkChange(701, 'CHG#2026-0701', 'Switch-Firmware', 1);
        $changeRepo = new class($pdo, [700 => $confChange, 701 => $openChange]) extends ChangeManagementRepository {
            /** @param array<int, ChangeRequest> $map */
            public function __construct(PDO $p, private array $map) { parent::__construct($p); }
            public function findById(int $id): ?ChangeRequest { return $this->map[$id] ?? null; }
        };
        $changeWfSvc = new ChangeWorkflowService(
            pdo:                     $pdo,
            workflowRepository:      new ChangeWorkflowRepository($pdo),
            changeRepository:        $changeRepo,
            auditLogRepository:      new AuditLogRepository($pdo),
            clock:                   $this->clock,
            deputyRepository:        $deputyRepo,
            serviceCenterRepository: $scRepo,
            userRepository:          $userRepo,
            scopeService:            $scopeSvc,
        );
        $confChangeAppr = new ChangeApproval(
            id: 800, changeId: 700, stepOrder: 1, stepName: 'CAB',
            approverRole: 'approver', approverId: null, approverName: null,
            approverSource: 'role', approverSourceRef: null, deputyUserId: null, deputyName: null,
            status: ApprovalStatus::PENDING, decisionComment: null,
            decidedByUserId: null, decidedByName: null, decidedAt: null, createdAt: $this->now,
        );
        $openChangeAppr = new ChangeApproval(
            id: 801, changeId: 701, stepOrder: 1, stepName: 'CAB',
            approverRole: 'approver', approverId: null, approverName: null,
            approverSource: 'role', approverSourceRef: null, deputyUserId: null, deputyName: null,
            status: ApprovalStatus::PENDING, decisionComment: null,
            decidedByUserId: null, decidedByName: null, decidedAt: null, createdAt: $this->now,
        );

        $this->assertFalse(
            $changeWfSvc->canUserDecideApprovalRegular($confChangeAppr, 2, 'approver'),
            'SA-AUD-H01: Externer Approver darf CAB-Genehmigung eines vertraulichen Changes nicht entscheiden'
        );
        $this->assertTrue(
            $changeWfSvc->canUserDecideApprovalRegular($confChangeAppr, 3, 'approver'),
            'SA-AUD-H01: Mitglied des vertraulichen SC darf CAB-Genehmigung entscheiden'
        );
        $this->assertTrue(
            $changeWfSvc->canUserDecideApprovalRegular($openChangeAppr, 2, 'approver'),
            'SA-AUD-H01: Externer Approver darf regulären Change weiterhin entscheiden'
        );

        $hubSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/ApprovalHubService.php');
        $this->assertTrue(str_contains($hubSrc, '$allowedScIds !== null') && str_contains($hubSrc, '$isRolePool'), 'SA-AUD-H01: ApprovalHubService wendet SC-Isolation auch auf Ticket-Approvals an');
    }

    // =========================================================================
    // SA-AUD-H02: Vertrauliche SCs & is_internal = 1 in der Anwendungsbeschaffung
    // =========================================================================
    private function testH02ConfidentialProcurementAndRequesterInternalNotes(): void
    {
        $pdo = new Phase1FakeDatabaseConnection();
        $users = $this->buildUsers();
        $centers = $this->buildCenters();
        $roles = [
            1 => new Role(1, 'admin', 'Admin', null, true, UserRole::ADMIN, $this->now),
            3 => new Role(3, 'agent', 'Agent', null, true, UserRole::AGENT, $this->now),
            4 => new Role(4, 'approver', 'Approver', null, true, UserRole::APPROVER, $this->now),
            5 => new Role(5, 'requester', 'Requester', null, true, UserRole::REQUESTER, $this->now),
        ];

        $userRepo = $this->createUserRepo($pdo, $users);
        $roleRepo = new class($pdo, $roles) extends RoleRepository {
            /** @param array<int, Role> $roles */
            public function __construct(PDO $p, private array $roles) { parent::__construct($p); }
            public function findById(int $id): ?Role { return $this->roles[$id] ?? null; }
        };
        $scRepo = $this->createScRepo($pdo, $centers, [3 => [2], 6 => [1]]);
        $irmRepo = new class($pdo) extends IrmRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findUserPositions(int $userId, bool $onlyActive = false): array { return []; }
        };
        $depRepo = new class($pdo) extends UserDeputyRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findPrincipalsForDeputy(int $deputyUserId, bool $onlyActive = false): array { return []; }
        };

        $accessSvc = new AppProcurementAccessService($pdo, $userRepo, $roleRepo, $scRepo, $irmRepo, $depRepo, $this->clock);

        $procConf = new AppProcurementRequest(
            id: 200, requestNumber: 'APP#2026-0200', blueprintId: 1, title: 'Vertrauliche HR-Suite',
            applicationName: 'HRSecret', vendorName: 'Vendor', targetVersion: '1.0',
            deploymentModel: ApplicationDeploymentModel::SAAS, status: ProcurementStatus::IN_REVIEW,
            currentStageKey: 's1', requesterUserId: 7, businessOwnerUserId: null, technicalOwnerUserId: null,
            serviceCenterId: 2, costCenter: null, estimatedUsersCount: 5, estimatedOneTimeCost: null,
            estimatedAnnualCost: null, currency: 'EUR', intakeData: [], blueprintSnapshot: [],
            finalDecisionSummary: null, compiledConditionsText: null, linkedCmdbCiId: null,
            linkedContractId: null, linkedLicenseId: null, linkedChangeTicketId: null,
            finalPdfStoragePath: null, finalPdfSha256: null, submittedAt: $this->now,
            completedAt: null, createdAt: $this->now, updatedAt: $this->now,
        );
        $roleGate = new AppProcurementGateInstance(
            id: 300, procurementId: 200, stageKey: 's1', stageTitle: 'Prüfung', stageOrder: 1,
            gateKey: 'g_role', gateTitle: 'Rollen-Gate', gateOrder: 1, dependsOnGateKeys: [],
            assigneeType: 'role', assigneeValue: 'approver', status: ProcurementGateStatus::PENDING,
            formSchema: [], formData: [], conditionsText: null, decisionComment: null,
            aiAssisted: false, aiSourceAttachmentIds: [], decidedByUserId: null, onBehalfOfUserId: null,
            activatedAt: $this->now, decidedAt: null, createdAt: $this->now, updatedAt: $this->now,
        );
        $requesterGate = new AppProcurementGateInstance(
            id: 301, procurementId: 200, stageKey: 's1', stageTitle: 'Bestätigung', stageOrder: 1,
            gateKey: 'g_req', gateTitle: 'Antragsteller-Bestätigung', gateOrder: 2, dependsOnGateKeys: [],
            assigneeType: 'requester', assigneeValue: '7', status: ProcurementGateStatus::PENDING,
            formSchema: [], formData: [], conditionsText: null, decisionComment: null,
            aiAssisted: false, aiSourceAttachmentIds: [], decidedByUserId: null, onBehalfOfUserId: null,
            activatedAt: $this->now, decidedAt: null, createdAt: $this->now, updatedAt: $this->now,
        );

        $extApproverCtx = $accessSvc->buildContext(2, 'approver', []);
        $hrApproverCtx  = $accessSvc->buildContext(3, 'approver', []);
        $requesterCtx   = $accessSvc->buildContext(7, 'requester', []);
        $outsiderMgrCtx = $accessSvc->buildContext(6, 'agent', ['procurement.view.all', 'procurement.manage']);

        $this->assertFalse($accessSvc->isAuthorizedForGate($roleGate, $procConf, $extApproverCtx), 'SA-AUD-H02: Externer Approver darf role-Gate auf vertraulichem SC nicht übernehmen');
        $this->assertFalse($accessSvc->canViewProcurement($procConf, [$roleGate], $extApproverCtx), 'SA-AUD-H02: Externer Approver darf vertrauliche Beschaffungsakte nicht über role-Gate öffnen');
        $this->assertTrue($accessSvc->isAuthorizedForGate($roleGate, $procConf, $hrApproverCtx), 'SA-AUD-H02: Mitglied des vertraulichen SC darf role-Gate entscheiden');
        $this->assertFalse($accessSvc->canSeeInternalEntries($procConf, [$requesterGate], $requesterCtx), 'SA-AUD-H02: Antragsteller mit requester-Gate darf KEINE is_internal=1 Einträge sehen');
        $this->assertTrue($accessSvc->canSeeInternalEntries($procConf, [$roleGate, $requesterGate], $hrApproverCtx), 'SA-AUD-H02: Fachprüfer eines nicht-requester-Gates darf interne Einträge sehen');
        $this->assertFalse($accessSvc->canSeeInternalEntries($procConf, [], $outsiderMgrCtx), 'SA-AUD-H02: Globaler Procurement-Manager ohne SC-Mitgliedschaft sieht keine internen Einträge auf vertraulichem SC');
        $this->assertFalse($accessSvc->canSelectServiceCenterForRequest(2, $requesterCtx), 'SA-AUD-H02: Unberechtigter Antragsteller darf vertrauliches SC nicht für Antrag auswählen');
        $this->assertTrue($accessSvc->canSelectServiceCenterForRequest(1, $requesterCtx), 'SA-AUD-H02: Nicht-vertrauliches SC bleibt frei wählbar');

        $sqlClause = $accessSvc->buildGateAccessSqlClause($extApproverCtx, 'g', 'r', 'h02');
        $this->assertTrue(str_contains($sqlClause['sql'], 'is_confidential = 1'), 'SA-AUD-H02: buildGateAccessSqlClause filtert vertrauliche SCs bei role-Gates im SQL');

        $gsSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/GlobalSearchService.php');
        $this->assertTrue(str_contains($gsSrc, 'sc_gsp.is_confidential = 1'), 'SA-AUD-H02: GlobalSearchService filtert vertrauliche SCs im Procurement-Role-Fallback');
    }

    // =========================================================================
    // SA-AUD-H03: Vertrauliche SCs in LDAP, SCIM & IRM-ServiceAnker-Konnektor
    // =========================================================================
    private function testH03ConfidentialScBlockedInLdapScimIrm(): void
    {
        $users = $this->buildUsers();
        $centers = $this->buildCenters();
        $roles = [
            1 => new Role(1, 'admin', 'Admin', null, true, UserRole::ADMIN, $this->now),
            3 => new Role(3, 'agent', 'Agent', null, true, UserRole::AGENT, $this->now),
        ];

        $pdo = new Phase1FakeDatabaseConnection(static function (string $sql, array $params): array {
            if (str_contains($sql, 'FROM `service_centers`') || str_contains($sql, 'FROM service_centers')) {
                $id = (int) ($params[':id'] ?? $params['id'] ?? $params[':sc_id'] ?? 0);
                if ($id === 2) {
                    return [[
                        'id' => 2, 'slug' => 'hr-secret', 'code_prefix' => 'HR', 'name' => 'HR Vertraulich',
                        'is_active' => 1, 'is_confidential' => 1, 'ai_enabled' => 1,
                        'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
                    ]];
                }
            }
            return [];
        });

        $userRepo = $this->createUserRepo($pdo, $users);
        $roleRepo = new class($pdo, $roles) extends RoleRepository {
            /** @param array<int, Role> $roles */
            public function __construct(PDO $p, private array $roles) { parent::__construct($p); }
            public function findById(int $id): ?Role { return $this->roles[$id] ?? null; }
            public function findBySlug(string $slug): ?Role
            {
                foreach ($this->roles as $r) {
                    if ($r->slug === $slug) {
                        return $r;
                    }
                }
                return null;
            }
        };
        $permRepo = new class($pdo) extends PermissionRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findDualControlPermissionSlugsByRoleId(int $roleId): array { return []; }
        };
        $scRepo = $this->createScRepo($pdo, $centers, [3 => [2]]);
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int { return 1; }
        }, $this->clock);

        // 1. LDAP saveMapping blockiert vertrauliches SC #2
        $ldapClientStub = new class implements \App\Services\Contracts\LdapClientInterface {
            public function testConnection(\App\DTOs\TestLdapConnectionDto $dto): array { return ['success' => false, 'message' => '']; }
            public function testBind(\App\DTOs\TestLdapBindDto $dto): array { return ['success' => false, 'message' => '']; }
            public function authenticate(\App\Models\LdapConfig $config, string $username, string $password): bool { return false; }
            public function findUserByUsername(\App\Models\LdapConfig $config, string $username): ?\App\Models\LdapUserRecord { return null; }
            public function searchUsers(\App\Models\LdapConfig $config, ?string $customFilter = null, array $attributes = []): array { return []; }
            public function searchGroups(\App\Models\LdapConfig $config, ?string $filter = null): array { return []; }
            public function addMemberToGroup(\App\Models\LdapConfig $config, string $groupDn, string $userDn): bool { return false; }
            public function removeMemberFromGroup(\App\Models\LdapConfig $config, string $groupDn, string $userDn): bool { return false; }
        };
        $ldapSvc = new LdapSyncService(
            pdo:                    $pdo,
            configRepository:       new LdapConfigRepository($pdo),
            groupMappingRepository: new LdapGroupMappingRepository($pdo),
            userRepository:         $userRepo,
            auditLogger:            $auditLogger,
            ldapClient:             $ldapClientStub,
            clock:                  $this->clock,
            roleRepository:         $roleRepo,
        );
        $ldapBlocked = false;
        try {
            $ldapSvc->saveMapping(new SaveLdapGroupMappingDto(
                ldapConfigId:          1,
                groupDn:               'CN=HR-Secret,DC=corp,DC=local',
                groupName:             'HR-Secret',
                targetRoleId:          3,
                targetServiceCenterId: 2,
                priority:              10,
                targetMemberRole:      ServiceCenterMemberRole::AGENT,
            ), null, 1);
        } catch (ValidationException) {
            $ldapBlocked = true;
        }
        $this->assertTrue($ldapBlocked, 'SA-AUD-H03: LdapSyncService::saveMapping blockiert vertrauliches Ziel-Service-Center');

        // 2. SCIM createGroupMapping blockiert vertrauliches SC #2
        $scimMappingRepo = new class($pdo) extends ScimMappingRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findByGroupName(string $groupName): ?ScimGroupMapping { return null; }
        };
        $scimSvc = new ScimProvisioningService(
            pdo:                   $pdo,
            scimTokenRepository:   new ScimTokenRepository($pdo),
            scimMappingRepository: $scimMappingRepo,
            userRepository:        $userRepo,
            roleRepository:        $roleRepo,
            auditLogger:           $auditLogger,
            clock:                 $this->clock,
        );
        $scimBlocked = false;
        try {
            $scimSvc->createGroupMapping(new CreateScimGroupMappingDto(
                scimGroupName:         'ENTRA_HR_CONFIDENTIAL',
                targetRoleId:          3,
                targetServiceCenterId: 2,
            ), 1);
        } catch (ValidationException) {
            $scimBlocked = true;
        }
        $this->assertTrue($scimBlocked, 'SA-AUD-H03: ScimProvisioningService::createGroupMapping blockiert vertrauliches Ziel-Service-Center');

        // 3. IRM Internal ServiceAnker Connector + IrmService
        $roleSvc = new RoleService($pdo, $roleRepo, $permRepo, $auditLogger, $this->clock);
        $internalConn = new IrmServiceAnkerConnectorService(
            pdo:                     $pdo,
            connectorRepository:     new \App\Repositories\IrmProvisioningConnectorRepository($pdo),
            irmRepository:           new IrmRepository($pdo),
            targetSystemRepository:  new \App\Repositories\IrmTargetSystemRepository($pdo),
            cmdbRepository:          new CmdbRepository($pdo),
            userRepository:          $userRepo,
            roleRepository:          $roleRepo,
            serviceCenterRepository: $scRepo,
            customGroupRepository:   new CustomGroupRepository($pdo),
            roleService:             $roleSvc,
            auditLogger:             $auditLogger,
            clock:                   $this->clock,
        );

        $validatedHr = $internalConn->validateTargetOrFail('service_center:hr-secret:agent');
        $this->assertSame(true, $validatedHr['requires_dual_control'], 'SA-AUD-H03: Vertrauliches SC-Target wird als 4AP-pflichtig markiert');
        $validatedIt = $internalConn->validateTargetOrFail('service_center:it:agent');
        $this->assertSame(false, $validatedIt['requires_dual_control'], 'SA-AUD-H03: Nicht-vertrauliches SC-Target bleibt regulär');

        $entConfHr = new IrmEntitlement(
            id: 901, ciId: 10, name: 'HR Vertraulich (Bearbeiter)', identifier: 'service_center:hr-secret:agent',
            description: 'Vertraulich', riskLevel: IrmRiskLevel::HIGH, isAutoProvisionable: true,
            provisioningType: IrmProvisioningType::INTERNAL_SERVICEANKER,
            provisioningTarget: 'service_center:hr-secret:agent', isActive: true,
            createdAt: $this->now, updatedAt: $this->now,
        );
        $entOpenIt = new IrmEntitlement(
            id: 902, ciId: 10, name: 'IT Support (Bearbeiter)', identifier: 'service_center:it:agent',
            description: 'Normal', riskLevel: IrmRiskLevel::MEDIUM, isAutoProvisionable: true,
            provisioningType: IrmProvisioningType::INTERNAL_SERVICEANKER,
            provisioningTarget: 'service_center:it:agent', isActive: true,
            createdAt: $this->now, updatedAt: $this->now,
        );

        $cmdbStub = new class($pdo, $this->now) extends CmdbRepository {
            public function __construct(PDO $p, private DateTimeImmutable $now) { parent::__construct($p); }
            public function findById(int $id): ?ConfigurationItem
            {
                return new ConfigurationItem(
                    id: $id, ciNumber: 'CI-010', name: 'ServiceAnker Portal',
                    type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL,
                    ownerId: 1, ownerName: 'Sys Admin', location: null,
                    ipAddress: null, attributes: [],
                    createdAt: $this->now, updatedAt: $this->now,
                );
            }
        };
        $irmStub = new class($pdo, [901 => $entConfHr, 902 => $entOpenIt]) extends IrmRepository {
            /** @param array<int, IrmEntitlement> $ents */
            public function __construct(PDO $p, private array $ents) { parent::__construct($p); }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $this->ents[$id] ?? null; }
        };

        $irmSvc = new IrmService(
            pdo:                      $pdo,
            irmRepository:            $irmStub,
            ticketRepository:         new TicketRepository($pdo),
            cmdbRepository:           $cmdbStub,
            userRepository:           $userRepo,
            auditLogger:              $auditLogger,
            clock:                    $this->clock,
            roleRepository:           $roleRepo,
            internalConnectorService: $internalConn,
        );

        $this->assertTrue($irmSvc->isPrivilegedServiceAnkerEntitlement($entConfHr), 'SA-AUD-H03: Vertrauliches SC-Entitlement gilt für Sollkonzepte als privilegiert');
        $this->assertFalse($irmSvc->isPrivilegedServiceAnkerEntitlement($entOpenIt), 'SA-AUD-H03: Normales SC-Entitlement gilt nicht als privilegiert');

        $this->assertFalse($irmSvc->canUserAccessEntitlementInCatalog($entConfHr, 7, 'requester', false), 'SA-AUD-H03: Endanwender sieht vertrauliches SC-Entitlement nicht im Katalog');
        $this->assertTrue($irmSvc->canUserAccessEntitlementInCatalog($entConfHr, 3, 'approver', false), 'SA-AUD-H03: Mitglied des vertraulichen SC sieht SC-Entitlement im Katalog');
        $this->assertTrue($irmSvc->canUserAccessEntitlementInCatalog($entConfHr, 1, 'admin', false), 'SA-AUD-H03: System-Admin sieht SC-Entitlement im Katalog');
        $this->assertTrue($irmSvc->canUserAccessEntitlementInCatalog($entOpenIt, 7, 'requester', false), 'SA-AUD-H03: Normales SC-Entitlement bleibt im Katalog sichtbar');

        $selfReqBlocked = false;
        try {
            $irmSvc->requestEntitlement(new RequestEntitlementDto(
                requesterId:   7,
                targetUserId:  7,
                ciId:          10,
                entitlementId: 901,
                justification: 'Unberechtigte Anfrage auf HR',
            ));
        } catch (AuthorizationException) {
            $selfReqBlocked = true;
        }
        $this->assertTrue($selfReqBlocked, 'SA-AUD-H03: Unberechtigter Endanwender kann vertrauliches SC-Entitlement nicht selbst beantragen');
    }

    // =========================================================================
    // SA-AUD-H04: Status-Page, Portal-Banner & Broadcast-Abos für vertrauliche SCs
    // =========================================================================
    private function testH04StatusPageConfidentialIsolation(): void
    {
        $pdo = new Phase1FakeDatabaseConnection();
        $repo = new StatusPageRepository($pdo);

        // 1. SQL-Scoping in StatusPageRepository prüfen
        $repo->findAllServices(publicOnly: true, allowedServiceCenterIds: []);
        $repo->findAllServices(publicOnly: false, allowedServiceCenterIds: [1]);
        $repo->findAllBroadcasts(activeOnly: true, allowedServiceCenterIds: [1]);
        $repo->findActivePortalBanners(publicOnly: false, allowedServiceCenterIds: [1]);

        $this->assertTrue(str_contains($pdo->executed[0]['sql'], 'COALESCE(sc.is_confidential, 0) = 0'), 'SA-AUD-H04: findAllServices(publicOnly) schließt vertrauliche SCs aus');
        $this->assertTrue(str_contains($pdo->executed[1]['sql'], 'COALESCE(sc.is_confidential, 0) = 0 OR ms.service_center_id IN (:svc_sc_0)'), 'SA-AUD-H04: findAllServices wendet allowedServiceCenterIds an');
        $this->assertTrue(str_contains($pdo->executed[2]['sql'], 'COALESCE(sc.is_confidential, 0) = 0 OR ms.service_center_id IN (:bc_sc_0)'), 'SA-AUD-H04: findAllBroadcasts wendet allowedServiceCenterIds an');
        $this->assertTrue(str_contains($pdo->executed[3]['sql'], 'COALESCE(sc.is_confidential, 0) = 0 OR ms.service_center_id IN (:bn_sc_0)'), 'SA-AUD-H04: findActivePortalBanners wendet allowedServiceCenterIds an');
        $this->assertFalse(str_contains($pdo->executed[3]['sql'], "sib.severity = 'critical' DESC"), 'SA-AUD-H04/M15: findActivePortalBanners nutzt ANSI-portables CASE WHEN statt MySQL-ORDER-BY');

        // 2. subscribe() Vertraulichkeitsprüfung für angemeldete Außenstehende & Anonyme
        $users = $this->buildUsers();
        $centers = $this->buildCenters();
        $userRepo = $this->createUserRepo($pdo, $users);
        $scRepo = $this->createScRepo($pdo, $centers, [3 => [2]]);
        $scopeSvc = new ServiceCenterScopeService($scRepo, $userRepo);
        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $this->clock);

        $svcConf = new MonitoredService(
            id: 2, serviceCenterId: 2, serviceCenterName: 'HR Vertraulich',
            name: 'HR Gehalt', description: null, currentStatus: ServiceHealthStatus::MAJOR_OUTAGE,
            ciId: null, ciName: null, ciNumber: null, displayOrder: 1,
            isVisiblePublic: true, createdAt: $this->now, updatedAt: $this->now,
        );
        $bcConf = new ServiceIncidentBroadcast(
            id: 12, serviceId: 2, serviceName: 'HR Gehalt', title: 'HR Ausfall',
            message: 'Geheim', severity: BroadcastSeverity::CRITICAL, status: BroadcastStatus::INVESTIGATING,
            startTime: $this->now, endTime: null, pauseSla: false, showBannerInPortal: true,
            createdByUserId: 1, createdAt: $this->now, updatedAt: $this->now, isPublic: true,
        );

        $subscribedEmails = [];
        $spRepoStub = new class($pdo, $svcConf, $bcConf, $subscribedEmails) extends StatusPageRepository {
            /** @param list<string> $subscribedEmails */
            public function __construct(PDO $p, private MonitoredService $svc, private ServiceIncidentBroadcast $bc, public array &$subscribedEmails) { parent::__construct($p); }
            public function findServiceById(int $id): ?MonitoredService { return $id === 2 ? $this->svc : null; }
            public function findBroadcastById(int $id): ?ServiceIncidentBroadcast { return $id === 12 ? $this->bc : null; }
            public function addSubscriber(int $broadcastId, ?int $userId, string $email, DateTimeImmutable $now): void
            {
                $this->subscribedEmails[] = $email;
            }
        };

        $spSvc = new StatusPageService(
            repository:              $spRepoStub,
            auditLogger:             $auditLogger,
            clock:                   $this->clock,
            pdo:                     $pdo,
            userRepository:          $userRepo,
            serviceCenterRepository: $scRepo,
            scopeService:            $scopeSvc,
        );

        // Angemeldeter Außenstehender (#7) blockiert
        $outsiderBlocked = false;
        try {
            $spSvc->subscribe(new SubscribeBroadcastDto(broadcastId: 12, userId: 7, email: 'enduser@example.test'));
        } catch (ValidationException) {
            $outsiderBlocked = true;
        }
        $this->assertTrue($outsiderBlocked, 'SA-AUD-H04: Angemeldeter Außenstehender kann vertraulichen Broadcast nicht abonnieren');

        // Anonymer Aufrufer blockiert
        $anonBlocked = false;
        try {
            $spSvc->subscribe(new SubscribeBroadcastDto(broadcastId: 12, userId: null, email: 'anon@example.test'));
        } catch (ValidationException) {
            $anonBlocked = true;
        }
        $this->assertTrue($anonBlocked, 'SA-AUD-H04: Anonymer Nutzer kann vertraulichen Broadcast trotz isPublic nicht abonnieren');

        // SC-2-Mitglied (#3) erlaubt
        $this->assertTrue(
            $spSvc->subscribe(new SubscribeBroadcastDto(broadcastId: 12, userId: 3, email: 'hr.approver@example.test')),
            'SA-AUD-H04: Mitglied des vertraulichen SC darf dessen Broadcast abonnieren'
        );
        $this->assertSame(['hr.approver@example.test'], $subscribedEmails, 'SA-AUD-H04: Nur berechtigter Abonnent wurde persistiert');

        // resolveAllowedServiceCenterIdsForUser
        $this->assertSame([], $spSvc->resolveAllowedServiceCenterIdsForUser(0, 'requester', [], false), 'SA-AUD-H04: Anonym -> []');
        $this->assertSame(null, $spSvc->resolveAllowedServiceCenterIdsForUser(1, 'admin', [], false), 'SA-AUD-H04: System-Admin -> null');
        $this->assertSame([2], $spSvc->resolveAllowedServiceCenterIdsForUser(3, 'approver', [], false), 'SA-AUD-H04: SC-2-Mitglied -> [2]');
    }

    // =========================================================================
    // SA-AUD-H05: Fail-Closed statt get_class($this->pdo) === PDO::class
    // =========================================================================
    private function testH05DatabaseConnectionFailClosedChecks(): void
    {
        $realPdo = (new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
        $dbConn = new Phase1FakeDatabaseConnection(throwOnPrepare: true);
        $mockPdo = new class extends PDO {
            public function __construct() {}
        };

        $this->assertTrue(DatabaseConnection::isRealConnection($realPdo), 'SA-AUD-H05: Direktes PDO wird als reale Verbindung erkannt');
        $this->assertTrue(DatabaseConnection::isRealConnection($dbConn), 'SA-AUD-H05: DatabaseConnection-Subklasse wird als reale Verbindung erkannt');
        $this->assertFalse(DatabaseConnection::isRealConnection($mockPdo), 'SA-AUD-H05: Anonyme Mock-PDO-Subklasse wird korrekt abgegrenzt');

        $root = dirname(__DIR__, 2);
        foreach ([
            '/app/Services/ProblemService.php',
            '/app/Services/StatusPageService.php',
            '/app/Services/ChangeWorkflowService.php',
        ] as $rel) {
            $src = (string) file_get_contents($root . $rel);
            $this->assertFalse(str_contains($src, 'PDO::class'), "SA-AUD-H05: {$rel} nutzt kein brüchiges get_class(...) ===/!== PDO::class mehr");
        }

        // Verhaltenstest: StatusPageService::linkTicket auf DatabaseConnection mit DB-Fehler -> MUSS fail-closed werfen!
        $broadcast = new ServiceIncidentBroadcast(
            id: 1, serviceId: 1, serviceName: 'Svc', title: 'Ausfall', message: 'Text',
            severity: BroadcastSeverity::CRITICAL, status: BroadcastStatus::INVESTIGATING,
            startTime: $this->now, endTime: null, pauseSla: false, showBannerInPortal: true,
            createdByUserId: 1, createdAt: $this->now, updatedAt: $this->now,
        );
        $spRepoStub = new class($dbConn, $broadcast) extends StatusPageRepository {
            public function __construct(PDO $p, private ServiceIncidentBroadcast $b) { parent::__construct($p); }
            public function findBroadcastById(int $id): ?ServiceIncidentBroadcast { return $this->b; }
        };
        $spSvc = new StatusPageService(
            repository:  $spRepoStub,
            auditLogger: new AuditLoggerService(new AuditLogRepository($dbConn), $this->clock),
            clock:       $this->clock,
            pdo:         $dbConn,
        );
        $failedClosed = false;
        try {
            $spSvc->linkTicket(new LinkBroadcastTicketDto(broadcastId: 1, ticketId: 99, userId: 2));
        } catch (AuthorizationException) {
            $failedClosed = true;
        }
        $this->assertTrue($failedClosed, 'SA-AUD-H05: StatusPageService::linkTicket scheitert bei DB-Fehler auf DatabaseConnection fail-closed');

        // ProblemService::hasPendingTicketApprovals auf DatabaseConnection mit DB-Fehler -> true (fail-closed)
        $probSvc = new ProblemService(
            pdo:                   $dbConn,
            problemRepository:     new \App\Repositories\ProblemRepository($dbConn),
            problemLinkRepository: new \App\Repositories\ProblemLinkRepository($dbConn),
            auditLogRepository:    new AuditLogRepository($dbConn),
            cmdbRepository:        new CmdbRepository($dbConn),
            clock:                 $this->clock,
        );
        $hasPendingMethod = new ReflectionMethod(ProblemService::class, 'hasPendingTicketApprovals');
        $this->assertSame(
            true,
            $hasPendingMethod->invoke($probSvc, 99),
            'SA-AUD-H05: ProblemService::hasPendingTicketApprovals liefert bei DB-Fehler auf DatabaseConnection fail-closed true'
        );
    }

    // =========================================================================
    // SA-AUD-H06: CsvSafetyHelper mit ungültigen UTF-8-Bytes
    // =========================================================================
    private function testH06CsvSafetyHelperMalformedUtf8(): void
    {
        $malformedPayloads = [
            " =CMD()|\xFF",
            " +1+1\x80",
            " -2+3\xFE",
            " @SUM(A1:A2)\xC0\xAF",
            "\xFF=HYPERLINK(\"https://evil.example\")",
            "\xEF\xBB\xBF=1+1",
        ];

        foreach ($malformedPayloads as $idx => $payload) {
            $sanitized = CsvSafetyHelper::sanitizeCell($payload);
            $this->assertTrue(
                str_starts_with($sanitized, "'"),
                "SA-AUD-H06: Malformed/UTF-8-Payload #{$idx} wird mit führendem Apostroph neutralisiert"
            );
        }

        $this->assertSame('Müller & Söhne 100 €', CsvSafetyHelper::sanitizeCell('Müller & Söhne 100 €'), 'SA-AUD-H06: Reguläres UTF-8 bleibt unverändert');
    }

    // =========================================================================
    // SA-AUD-H07: MarkdownHelper Attribut-Breakout in Step 16
    // =========================================================================
    private function testH07MarkdownHelperAttributeBreakout(): void
    {
        $expandMethod = new ReflectionMethod(MarkdownHelper::class, 'expandCodeBlocksOutsideTags');
        $placeholder = '___CODEBLOCK_deadbeef01234567_0___';
        $codeHtml = '<div class="code-block-wrapper"><pre><code>SAFE</code></pre></div>';

        $domSerializedHtml = '<a title="x > ' . $placeholder . '" href="https://example.com">Link</a> ' . $placeholder;
        $expanded = (string) $expandMethod->invoke(null, $domSerializedHtml, [$placeholder => $codeHtml]);

        $this->assertTrue(
            str_starts_with($expanded, '<a title="x > ' . $placeholder . '" href="https://example.com">Link</a> '),
            'SA-AUD-H07: Platzhalter nach literalem `>` innerhalb eines Attributwerts wird niemals expandiert'
        );
        $this->assertTrue(
            str_ends_with($expanded, $codeHtml),
            'SA-AUD-H07: Platzhalter außerhalb von HTML-Tags wird regulär expandiert'
        );

        $md = "<a title=\"foo >\n```txt\nhello\n```\n\" href=\"https://example.com\" onclick=\"alert(1)\">Click</a>";
        $rendered = MarkdownHelper::render($md, '/documentation/user', 'USER_MANUAL.md');

        $this->assertFalse(str_contains($rendered, '___CODEBLOCK_'), 'SA-AUD-H07: Keine rohen Codeblock-Platzhalter verbleiben in Attributen');
        $this->assertFalse(str_contains(strtolower($rendered), 'onclick'), 'SA-AUD-H07: Nachgelagerter Event-Handler bleibt vollständig entfernt');
        $this->assertFalse(str_contains($rendered, 'title="foo >' . "\n" . '<div'), 'SA-AUD-H07: Kein <div-Attribut-Breakout innerhalb von title');
    }

    // =========================================================================
    // SA-AUD-H08: TicketAiAssistantService::applyTriage() Prioritäts-Autorisierung
    // =========================================================================
    private function testH08TicketAiTriagePriorityAuthorization(): void
    {
        $pdo = new Phase1FakeDatabaseConnection();
        $users = $this->buildUsers();
        $centers = $this->buildCenters();
        $userRepo = $this->createUserRepo($pdo, $users, [2 => ['sla.override']]);
        $scRepo = $this->createScRepo($pdo, $centers, [4 => [1], 6 => [1]], [4 => [1]]);
        $scopeSvc = new ServiceCenterScopeService($scRepo, $userRepo);
        $auditLogger = new AuditLoggerService(new class($pdo) extends AuditLogRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int { return 1; }
        }, $this->clock);

        $ticket = new Ticket(
            id: 50, ticketNumber: 'INC#2026-0050', type: TicketType::INCIDENT,
            catalogItemId: null, catalogItemName: null, requesterId: 7, requesterName: 'Enduser',
            requesterDepartment: 'IT', assignedAgentId: 6, assignedAgentName: 'IT Agent',
            masterTicketId: null, title: 'Drucker offline', description: 'Problem',
            category: 'Hardware', status: TicketStatus::IN_PROGRESS,
            impact: Impact::MEDIUM, urgency: Urgency::MEDIUM, priority: Priority::P3_MEDIUM,
            customFields: null, resolutionSummary: null, version: 1,
            resolvedAt: null, closedAt: null, createdAt: $this->now, updatedAt: $this->now,
            slaProfileId: 1, serviceCenterId: 1, lastActivityAt: $this->now,
        );

        $updateCalls = 0;
        $ticketRepo = new class($pdo, $ticket, $updateCalls) extends TicketRepository {
            public function __construct(PDO $p, private Ticket $t, public int &$calls) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $id === $this->t->id ? $this->t : null; }
            public function updateTriage(int $ticketId, ?TicketType $type, ?Priority $priority, ?string $category, int $expectedVersion, DateTimeImmutable $nowUtc): bool
            {
                $this->calls++;
                return true;
            }
        };

        $aiConfigRepo = new class($pdo) extends AiTaskConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
        };
        $globalLlmRepo = new class($pdo) extends LlmConfigurationRepository {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function findConfig(): ?LlmConfiguration { return null; }
        };
        $moduleSvc = new class($pdo) extends ModuleManagementService {
            public function __construct(PDO $p) { parent::__construct($p); }
            public function isEnabled(SystemModule|string $module): bool { return true; }
        };
        $aiConfigSvc = new AiConfigurationService($pdo, $aiConfigRepo, $globalLlmRepo, new OllamaClient(), $auditLogger, $moduleSvc, $this->clock);

        $aiSvc = new TicketAiAssistantService(
            aiConfigService:         $aiConfigSvc,
            ticketRepository:        $ticketRepo,
            serviceCenterRepository: $scRepo,
            auditLogger:             $auditLogger,
            clock:                   $this->clock,
            llmClient:               new OllamaClient(),
            pdo:                     $pdo,
            userRepository:          $userRepo,
            scopeService:            $scopeSvc,
        );

        // 1. Revisor (#8) -> AuthorizationException (kein TypeError)
        $revisorBlocked = false;
        try {
            $aiSvc->applyTriage(50, null, Priority::P2_HIGH, null, 8, 1);
        } catch (AuthorizationException) {
            $revisorBlocked = true;
        }
        $this->assertTrue($revisorBlocked, 'SA-AUD-H08: Revisor wird bei KI-Prioritätswechsel mit AuthorizationException blockiert');

        // 2. Agent ohne sla.override (#6) -> AuthorizationException (kein TypeError)
        $agentBlocked = false;
        try {
            $aiSvc->applyTriage(50, null, Priority::P2_HIGH, null, 6, 1);
        } catch (AuthorizationException) {
            $agentBlocked = true;
        }
        $this->assertTrue($agentBlocked, 'SA-AUD-H08: Agent ohne sla.override wird bei KI-Prioritätswechsel blockiert');

        // 3. System-Admin (#1) -> erfolgreich ohne TypeError
        $okAdmin = $aiSvc->applyTriage(50, null, Priority::P2_HIGH, null, 1, 1);
        $this->assertTrue($okAdmin && $updateCalls === 1, 'SA-AUD-H08: System-Admin darf KI-Prioritätswechsel fehlerfrei übernehmen');

        // 4. SC-Lead (#4, Mitglied & Lead in SC 1 + sla.override) -> erfolgreich ohne TypeError
        $okLead = $aiSvc->applyTriage(50, null, Priority::P2_HIGH, null, 4, 1);
        $this->assertTrue($okLead && $updateCalls === 2, 'SA-AUD-H08: Berechtigter SC-Lead mit sla.override darf KI-Prioritätswechsel übernehmen');
    }

    // =========================================================================
    // SA-AUD-H09: DSGVO-Art.-17-Anonymisierung & GdprController DTO-Fix
    // =========================================================================
    private function testH09GdprArt17ScrubbingAndControllerDto(): void
    {
        $pdo = new Phase1FakeDatabaseConnection(static function (string $sql, array $params): array {
            if (str_contains($sql, 'SELECT `email` FROM `users`')) {
                return [['email' => 'enduser@example.test']];
            }
            return [];
        });

        $repo = new ReportingRepository($pdo);
        $repo->anonymizeUser(7);
        $repo->scrubTicketDetails(500);

        $allSql = implode("\n", array_map(static fn(array $e): string => $e['sql'], $pdo->executed));

        // Prüfen, ob alle fehlenden DSGVO-Tabellen/-Spalten in anonymizeUser & scrubTicketDetails erfasst sind
        $this->assertTrue(str_contains($allSql, 'UPDATE `password_resets` SET `ip_address` = NULL, `user_agent` = NULL'), 'SA-AUD-H09: password_resets PII bereinigt');
        $this->assertTrue(str_contains($allSql, 'DELETE FROM `service_broadcast_subscribers` WHERE `user_id` = :uid'), 'SA-AUD-H09: service_broadcast_subscribers nach user_id entfernt');
        $this->assertTrue(str_contains($allSql, 'DELETE FROM `service_broadcast_subscribers` WHERE `email` = :old_email'), 'SA-AUD-H09: service_broadcast_subscribers nach email entfernt');
        $this->assertTrue(str_contains($allSql, 'UPDATE `ticket_emails` SET `recipient_email` = :pseudo'), 'SA-AUD-H09: ticket_emails.recipient_email pseudonymisiert');
        $this->assertTrue(str_contains($allSql, 'UPDATE `ticket_emails` SET `cc_emails` = NULL'), 'SA-AUD-H09: ticket_emails.cc_emails bereinigt');
        $this->assertTrue(str_contains($allSql, "UPDATE `mail_queue` SET `recipient_email` = :pseudo, `recipient_name` = '[DSGVO-Bereinigt]', `subject` = '[DSGVO-Bereinigt]', `body_text` = '[DSGVO-Bereinigt]'"), 'SA-AUD-H09: mail_queue vollständig bereinigt');
        $this->assertTrue(str_contains($allSql, '`raw_headers` = NULL, `quarantine_from_name` = NULL, `quarantine_cc_emails` = NULL, `quarantine_body_text` = NULL'), 'SA-AUD-H09: mail_ingest_logs inkl. Quarantäne-Spalten bereinigt');
        $this->assertTrue(str_contains($allSql, 'UPDATE `change_emails` SET `to_email` = :pseudo'), 'SA-AUD-H09: change_emails bereinigt');
        $this->assertTrue(str_contains($allSql, 'UPDATE `app_procurement_emails` SET `from_email` = :pseudo'), 'SA-AUD-H09: app_procurement_emails bereinigt');
        $this->assertTrue(str_contains($allSql, 'SET `ai_summary` = NULL'), 'SA-AUD-H09: tickets.ai_summary bereinigt');
        $this->assertTrue(str_contains($allSql, 'UPDATE `ticket_collaborations`'), 'SA-AUD-H09: ticket_collaborations bereinigt');
        $this->assertTrue(str_contains($allSql, 'UPDATE `ticket_follow_ups`'), 'SA-AUD-H09: ticket_follow_ups bereinigt');
        $this->assertTrue(str_contains($allSql, 'UPDATE `ticket_approvals`'), 'SA-AUD-H09: ticket_approvals bereinigt');

        // GdprController prüft reale DTO-Properties statt nicht existierender Eigenschaften
        $gdprCtrlSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Controllers/Admin/GdprController.php');
        $this->assertFalse(str_contains($gdprCtrlSrc, '$result->dryRun'), 'SA-AUD-H09: GdprController liest kein nicht existierendes $result->dryRun');
        $this->assertFalse(str_contains($gdprCtrlSrc, '$result->anonymizedUsersCount'), 'SA-AUD-H09: GdprController liest kein nicht existierendes $result->anonymizedUsersCount');
        $this->assertFalse(str_contains($gdprCtrlSrc, '$result->scrubbedTicketsCount'), 'SA-AUD-H09: GdprController liest kein nicht existierendes $result->scrubbedTicketsCount');
        $this->assertFalse(str_contains($gdprCtrlSrc, '$result->deletedAttachmentsCount'), 'SA-AUD-H09: GdprController liest kein nicht existierendes $result->deletedAttachmentsCount');
        $this->assertTrue(str_contains($gdprCtrlSrc, '$result->usersAnonymized'), 'SA-AUD-H09: GdprController nutzt $result->usersAnonymized');
        $this->assertTrue(str_contains($gdprCtrlSrc, '$result->ticketsScrubbed'), 'SA-AUD-H09: GdprController nutzt $result->ticketsScrubbed');
        $this->assertTrue(str_contains($gdprCtrlSrc, '$result->attachmentsDeleted'), 'SA-AUD-H09: GdprController nutzt $result->attachmentsDeleted');

        $dto = new GdprAnonymizationResultDto(3, 5, 5, 2, true, ['ok']);
        $this->assertSame(3, $dto->usersAnonymized, 'SA-AUD-H09: DTO usersAnonymized konsistent');
    }
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    (new SecurityAuditV161Phase1Test())->runAll();
}
