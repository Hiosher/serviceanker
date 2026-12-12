<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\DecideApprovalDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveUserDeputyDto;
use App\DTOs\WorkflowStepDefinitionDto;
use App\Enums\ApprovalStatus;
use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowStepStatus;
use App\Enums\WorkflowStepType;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\CustomGroup;
use App\Models\LdapGroupMapping;
use App\Models\OrgPosition;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketWorkflowStep;
use App\Models\User;
use App\Models\UserDeputy;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Repositories\WorkflowRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use App\Services\UserDeputyService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockExtendedApprovalPdo')) {
    final class MockExtendedApprovalPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public int $ddlExecCalls = 0;
        public int $ddlInTransactionCalls = 0;
        public bool $inTx = false;
        public int $nextInsertId = 1;

        public array $users = [];
        public array $userDeputies = [];
        public array $ticketApprovals = [];
        public array $ticketWorkflowSteps = [];
        public array $orgPositions = [];
        public array $userPositions = [];
        public array $customGroups = [];
        public array $customGroupMembers = [];
        public array $ldapMappings = [];
        public array $auditLogs = [];

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool
        {
            if (!$this->inTx) {
                throw new \PDOException('There is no active transaction');
            }
            $this->commitCalls++;
            $this->inTx = false;
            return true;
        }
        public function rollBack(): bool
        {
            if (!$this->inTx) {
                throw new \PDOException('There is no active transaction');
            }
            $this->rollBackCalls++;
            $this->inTx = false;
            return true;
        }
        public function inTransaction(): bool { return $this->inTx; }
        public function exec(string $statement): int|false
        {
            if (preg_match('/^\s*(CREATE|ALTER|DROP)\b/i', $statement) === 1) {
                $this->ddlExecCalls++;
                // Simuliert das reale MySQL-/MariaDB-Verhalten: DDL erzwingt ein implizites COMMIT.
                if ($this->inTx) {
                    $this->ddlInTransactionCalls++;
                    $this->inTx = false;
                }
            }
            return 0;
        }
        public function lastInsertId(?string $name = null): string { return (string) $this->nextInsertId; }
        public function getAttribute(int $attribute): mixed {
            if ($attribute === PDO::ATTR_DRIVER_NAME) {
                return 'mysql';
            }
            return null;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new class($this, $query) extends PDOStatement {
                private array $rows = [];
                private int $cursor = 0;
                private int $affectedRows = 0;

                public function __construct(private MockExtendedApprovalPdo $pdo, private string $query) {}

                public function rowCount(): int
                {
                    return $this->affectedRows;
                }

                public function execute(?array $params = null): bool
                {
                    $params = $params ?? [];
                    $q = $this->query;

                    // --- user_deputies ---
                    if (str_contains($q, 'INSERT INTO user_deputies') || str_contains($q, 'INSERT INTO `user_deputies`')) {
                        $id = ++$this->pdo->nextInsertId;
                        $this->pdo->userDeputies[$id] = [
                            'id'             => $id,
                            'user_id'        => (int) ($params[':user_id'] ?? 0),
                            'deputy_user_id' => (int) ($params[':deputy_user_id'] ?? 0),
                            'valid_from'     => $params[':valid_from'] ?? null,
                            'valid_until'    => $params[':valid_until'] ?? null,
                            'is_active'      => (int) ($params[':is_active'] ?? 1),
                            'created_at'     => $params[':created_at'] ?? '2026-11-02 12:00:00',
                            'updated_at'     => $params[':updated_at'] ?? '2026-11-02 12:00:00',
                        ];
                        $this->affectedRows = 1;
                        return true;
                    }

                    if (str_contains($q, 'UPDATE user_deputies') || str_contains($q, 'UPDATE `user_deputies`')) {
                        $id = (int) ($params[':id'] ?? 0);
                        if (isset($this->pdo->userDeputies[$id])) {
                            if (isset($params[':is_active'])) {
                                $this->pdo->userDeputies[$id]['is_active'] = (int) $params[':is_active'];
                            }
                            if (isset($params[':valid_from'])) {
                                $this->pdo->userDeputies[$id]['valid_from'] = $params[':valid_from'];
                            }
                            if (isset($params[':valid_until'])) {
                                $this->pdo->userDeputies[$id]['valid_until'] = $params[':valid_until'];
                            }
                            $this->affectedRows = 1;
                        }
                        return true;
                    }

                    if (str_contains($q, 'DELETE FROM user_deputies') || str_contains($q, 'DELETE FROM `user_deputies`')) {
                        $id = (int) ($params[':id'] ?? 0);
                        if (isset($this->pdo->userDeputies[$id])) {
                            unset($this->pdo->userDeputies[$id]);
                            $this->affectedRows = 1;
                        }
                        return true;
                    }

                    if (str_contains($q, 'FROM user_deputies') || str_contains($q, 'FROM `user_deputies`')) {
                        $this->rows = [];
                        foreach ($this->pdo->userDeputies as $ud) {
                            $match = true;
                            if (isset($params[':id']) && (int) $params[':id'] !== $ud['id']) $match = false;
                            if (isset($params[':user_id']) && (int) $params[':user_id'] !== $ud['user_id']) $match = false;
                            if (isset($params[':deputy_user_id']) && (int) $params[':deputy_user_id'] !== $ud['deputy_user_id']) $match = false;
                            if (str_contains($q, 'ud.is_active = 1') && (int) $ud['is_active'] !== 1) $match = false;

                            if ($match) {
                                $u = $this->pdo->users[$ud['user_id']] ?? [];
                                $dep = $this->pdo->users[$ud['deputy_user_id']] ?? [];
                                $this->rows[] = array_merge($ud, [
                                    'user_first_name'   => $u['first_name'] ?? null,
                                    'user_last_name'    => $u['last_name'] ?? null,
                                    'user_email'        => $u['email'] ?? null,
                                    'deputy_first_name' => $dep['first_name'] ?? null,
                                    'deputy_last_name'  => $dep['last_name'] ?? null,
                                    'deputy_email'      => $dep['email'] ?? null,
                                ]);
                            }
                        }
                        return true;
                    }

                    // --- ticket_approvals ---
                    if (str_contains($q, 'INSERT INTO `ticket_approvals`') || str_contains($q, 'INSERT INTO ticket_approvals')) {
                        $id = ++$this->pdo->nextInsertId;
                        $this->pdo->ticketApprovals[$id] = [
                            'id'                 => $id,
                            'ticket_id'          => (int) ($params[':ticket_id'] ?? 0),
                            'step_number'        => (int) ($params[':step_number'] ?? 1),
                            'approver_id'        => isset($params[':approver_id']) && $params[':approver_id'] !== null ? (int) $params[':approver_id'] : null,
                            'role_slug'          => (string) ($params[':role_slug'] ?? 'approver'),
                            'status'             => (string) ($params[':status'] ?? 'pending'),
                            'comment'            => null,
                            'approver_source'    => (string) ($params[':approver_source'] ?? 'role'),
                            'deputy_user_id'     => isset($params[':deputy_user_id']) && $params[':deputy_user_id'] !== null ? (int) $params[':deputy_user_id'] : null,
                            'decided_by_user_id' => null,
                            'position_id'        => isset($params[':position_id']) && $params[':position_id'] !== null ? (int) $params[':position_id'] : null,
                            'custom_group_id'    => isset($params[':custom_group_id']) && $params[':custom_group_id'] !== null ? (int) $params[':custom_group_id'] : null,
                            'ldap_group_name'    => $params[':ldap_group_name'] ?? null,
                            'decided_at'         => null,
                            'created_at'         => '2026-11-02 12:00:00',
                        ];
                        $this->affectedRows = 1;
                        return true;
                    }

                    if (str_contains($q, 'UPDATE `ticket_approvals`') || str_contains($q, 'UPDATE ticket_approvals')) {
                        $id = (int) ($params[':id'] ?? 0);
                        if (isset($this->pdo->ticketApprovals[$id])) {
                            $this->pdo->ticketApprovals[$id]['status'] = $params[':status'] ?? $this->pdo->ticketApprovals[$id]['status'];
                            $this->pdo->ticketApprovals[$id]['comment'] = $params[':comment'] ?? $this->pdo->ticketApprovals[$id]['comment'];
                            if (isset($params[':approver_id'])) {
                                $this->pdo->ticketApprovals[$id]['approver_id'] = (int) $params[':approver_id'];
                            }
                            if (isset($params[':decided_by_user_id'])) {
                                $this->pdo->ticketApprovals[$id]['decided_by_user_id'] = (int) $params[':decided_by_user_id'];
                            }
                            if (isset($params[':decided_at'])) {
                                $this->pdo->ticketApprovals[$id]['decided_at'] = $params[':decided_at'];
                            }
                            $this->affectedRows = 1;
                        }
                        return true;
                    }

                    if (str_contains($q, 'FROM `ticket_approvals`') || str_contains($q, 'FROM ticket_approvals')) {
                        $this->rows = [];
                        foreach ($this->pdo->ticketApprovals as $ta) {
                            $match = true;
                            if (isset($params[':id']) && (int) $params[':id'] !== $ta['id']) $match = false;
                            if (isset($params[':ticket_id']) && (int) $params[':ticket_id'] !== $ta['ticket_id']) $match = false;

                            if ($match) {
                                $u = $ta['approver_id'] ? ($this->pdo->users[$ta['approver_id']] ?? []) : [];
                                $dep = $ta['deputy_user_id'] ? ($this->pdo->users[$ta['deputy_user_id']] ?? []) : [];
                                $dec = $ta['decided_by_user_id'] ? ($this->pdo->users[$ta['decided_by_user_id']] ?? []) : [];
                                $pos = $ta['position_id'] ? ($this->pdo->orgPositions[$ta['position_id']] ?? []) : [];
                                $cg = $ta['custom_group_id'] ? ($this->pdo->customGroups[$ta['custom_group_id']] ?? []) : [];

                                $this->rows[] = array_merge($ta, [
                                    'first_name'         => $u['first_name'] ?? null,
                                    'last_name'          => $u['last_name'] ?? null,
                                    'deputy_first_name'  => $dep['first_name'] ?? null,
                                    'deputy_last_name'   => $dep['last_name'] ?? null,
                                    'decider_first_name' => $dec['first_name'] ?? null,
                                    'decider_last_name'  => $dec['last_name'] ?? null,
                                    'position_name'      => $pos['name'] ?? null,
                                    'custom_group_name'  => $cg['name'] ?? null,
                                ]);
                            }
                        }
                        return true;
                    }

                    // --- audit_logs ---
                    if (str_contains($q, 'INSERT INTO `audit_logs`') || str_contains($q, 'INSERT INTO audit_logs')) {
                        $id = ++$this->pdo->nextInsertId;
                        $this->pdo->auditLogs[$id] = [
                            'id'            => $id,
                            'actor_user_id' => $params[':actor_user_id'] ?? null,
                            'entity_type'   => $params[':entity_type'] ?? '',
                            'entity_id'     => $params[':entity_id'] ?? 0,
                            'action'        => $params[':action'] ?? '',
                            'old_values'    => $params[':old_values'] ?? null,
                            'new_values'    => $params[':new_values'] ?? null,
                            'ip_address'    => $params[':ip_address'] ?? '127.0.0.1',
                            'user_agent'    => $params[':user_agent'] ?? 'CLI',
                            'created_at'    => '2026-11-02 12:00:00',
                        ];
                        $this->affectedRows = 1;
                        return true;
                    }

                    if (str_contains($q, 'FROM `audit_logs`') || str_contains($q, 'FROM audit_logs')) {
                        $this->rows = [];
                        foreach ($this->pdo->auditLogs as $al) {
                            $match = true;
                            if (isset($params[':entity_type']) && $params[':entity_type'] !== $al['entity_type']) $match = false;
                            if (isset($params[':entity_id']) && (int) $params[':entity_id'] !== (int) $al['entity_id']) $match = false;
                            if ($match) {
                                $this->rows[] = $al;
                            }
                        }
                        return true;
                    }

                    // --- users ---
                    if (str_contains($q, 'FROM `users`') || str_contains($q, 'FROM users')) {
                        $this->rows = [];
                        foreach ($this->pdo->users as $u) {
                            $match = true;
                            if (isset($params[':id']) && (int) $params[':id'] !== (int) $u['id']) $match = false;
                            if ($match) {
                                $this->rows[] = array_merge($u, [
                                    'role_name'        => 'Approver',
                                    'role_slug'        => 'approver',
                                    'role_description' => '',
                                ]);
                            }
                        }
                        return true;
                    }

                    // --- tickets ---
                    if (str_contains($q, 'FROM `tickets`') || str_contains($q, 'FROM tickets')) {
                        $this->rows = [[
                            'id'                 => 101,
                            'ticket_number'      => 'SRQ-101',
                            'title'              => 'Test Ticket',
                            'description'        => 'Test Ticket Description',
                            'category'           => 'hardware',
                            'type'               => 'service_request',
                            'status'             => 'new',
                            'requester_id'       => 6,
                            'requester_name'     => 'Eve Requester',
                            'service_center_id'  => 1,
                            'catalog_item_id'    => null,
                            'custom_fields'      => '{}',
                            'impact'             => 'low',
                            'urgency'            => 'low',
                            'priority'           => 'p4_low',
                            'version'            => 1,
                            'created_at'         => '2026-11-02 12:00:00',
                            'updated_at'         => '2026-11-02 12:00:00',
                        ]];
                        return true;
                    }

                    return true;
                }

                public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                {
                    if ($this->cursor < count($this->rows)) {
                        return $this->rows[$this->cursor++];
                    }
                    return false;
                }

                public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                {
                    return $this->rows;
                }

                public function fetchColumn(int $column = 0): mixed
                {
                    $row = $this->fetch();
                    if ($row && is_array($row)) {
                        $values = array_values($row);
                        return $values[$column] ?? false;
                    }
                    return false;
                }
            };
        }
    }
}

final class ExtendedApprovalsAndDeputiesTest
{
    private int $assertions = 0;
    private MockExtendedApprovalPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-11-02 12:00:00');
            }
        };

        $this->pdo = new MockExtendedApprovalPdo();
        $this->seedDatabase();
    }

    private function seedDatabase(): void
    {
        $this->pdo->users = [
            1 => ['id' => 1, 'username' => 'admin', 'email' => 'admin@example.com', 'first_name' => 'System', 'last_name' => 'Admin', 'role_id' => 1, 'is_active' => 1, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
            2 => ['id' => 2, 'username' => 'alice', 'email' => 'alice@example.com', 'first_name' => 'Alice', 'last_name' => 'Approver', 'role_id' => 4, 'is_active' => 1, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
            3 => ['id' => 3, 'username' => 'bob', 'email' => 'bob@example.com', 'first_name' => 'Bob', 'last_name' => 'Deputy', 'role_id' => 4, 'is_active' => 1, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
            4 => ['id' => 4, 'username' => 'charlie', 'email' => 'charlie@example.com', 'first_name' => 'Charlie', 'last_name' => 'PositionHolder', 'role_id' => 4, 'is_active' => 1, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
            5 => ['id' => 5, 'username' => 'dave', 'email' => 'dave@example.com', 'first_name' => 'Dave', 'last_name' => 'GroupMember', 'role_id' => 4, 'is_active' => 1, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
            6 => ['id' => 6, 'username' => 'eve', 'email' => 'eve@example.com', 'first_name' => 'Eve', 'last_name' => 'Requester', 'role_id' => 5, 'is_active' => 1, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
        ];

        $this->pdo->orgPositions = [
            10 => ['id' => 10, 'code' => 'IT-LEITUNG', 'name' => 'IT-Leitung', 'department' => 'IT', 'is_active' => 1],
        ];

        $this->pdo->userPositions = [
            1 => ['id' => 1, 'user_id' => 4, 'position_id' => 10, 'is_primary' => 1, 'valid_from' => '2026-01-01', 'valid_until' => null, 'is_active' => 1],
        ];

        $this->pdo->customGroups = [
            20 => ['id' => 20, 'slug' => 'sec-team', 'name' => 'Security Team', 'description' => '', 'is_active' => 1, 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
        ];

        $this->pdo->customGroupMembers = [
            20 => [5],
        ];
    }

    public function runAll(): void
    {
        $this->testWorkflowApproverSourceEnum();
        $this->testWorkflowStepDefinitionDto();
        $this->testUserDeputyModelValidity();
        $this->testUserDeputyRepositoryCrud();
        $this->testUserDeputyServiceBusinessRules();
        $this->testMysqlImplicitCommitRegressionForDeputiesAndSelfHealing();
        $this->testApprovalWorkflowStepActivationWithSources();
        $this->testApprovalWorkflowAuthorizationMatrix();
        $this->testApprovalWorkflowDecideWithDeputyLogging();

        echo "[OK] ExtendedApprovalsAndDeputiesTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testWorkflowApproverSourceEnum(): void
    {
        $this->assertSame('role', WorkflowApproverSource::ROLE->value, 'Source role value');
        $this->assertSame('ci_owner', WorkflowApproverSource::CI_OWNER->value, 'Source ci_owner value');
        $this->assertSame('user', WorkflowApproverSource::USER->value, 'Source user value');
        $this->assertSame('irm_position', WorkflowApproverSource::IRM_POSITION->value, 'Source irm_position value');
        $this->assertSame('custom_group', WorkflowApproverSource::CUSTOM_GROUP->value, 'Source custom_group value');
        $this->assertSame('ldap_group', WorkflowApproverSource::LDAP_GROUP->value, 'Source ldap_group value');

        $this->assertSame('IRM-Stelle (Organisatorische Stelle)', WorkflowApproverSource::IRM_POSITION->label(), 'Source position label');
        $this->assertSame('Berechtigungsgruppe (ServiceAnker)', WorkflowApproverSource::CUSTOM_GROUP->label(), 'Source custom group label');
        $this->assertSame('LDAP-Gruppe', WorkflowApproverSource::LDAP_GROUP->label(), 'Source ldap group label');
    }

    private function testWorkflowStepDefinitionDto(): void
    {
        $data = [
            'step_number'                 => 1,
            'name'                        => 'Stellenfreigabe',
            'step_type'                   => 'approval',
            'approver_source'             => 'irm_position',
            'position_id'                 => 12,
            'custom_group_id'             => 34,
            'ldap_group_name'             => 'SG_ITSM_CAB',
            'user_id'                     => 42,
            'deputy_user_id'              => 99,
            'auto_approve_if_requester'   => true,
        ];

        $dto = WorkflowStepDefinitionDto::fromArray($data);

        $this->assertSame(WorkflowApproverSource::IRM_POSITION, $dto->approverSource, 'DTO approverSource');
        $this->assertSame(12, $dto->positionId, 'DTO positionId');
        $this->assertSame(34, $dto->customGroupId, 'DTO customGroupId');
        $this->assertSame('SG_ITSM_CAB', $dto->ldapGroupName, 'DTO ldapGroupName');
        $this->assertSame(42, $dto->userId, 'DTO userId');
        $this->assertSame(99, $dto->deputyUserId, 'DTO deputyUserId');
        $this->assertTrue($dto->autoApproveIfRequester, 'DTO autoApprove');

        $arr = $dto->toArray();
        $this->assertSame('irm_position', $arr['approver_source'], 'toArray approver_source');
        $this->assertSame(12, $arr['position_id'], 'toArray position_id');
        $this->assertSame(34, $arr['custom_group_id'], 'toArray custom_group_id');
        $this->assertSame('SG_ITSM_CAB', $arr['ldap_group_name'], 'toArray ldap_group_name');
        $this->assertSame(42, $arr['user_id'], 'toArray user_id');
        $this->assertSame(99, $arr['deputy_user_id'], 'toArray deputy_user_id');
    }

    private function testUserDeputyModelValidity(): void
    {
        $now = new DateTimeImmutable('2026-11-02 12:00:00');

        // Unbefristet und aktiv
        $d1 = new UserDeputy(
            id: 1, userId: 2, deputyUserId: 3,
            validFrom: null, validUntil: null, isActive: true,
            createdAt: $now, updatedAt: $now
        );
        $this->assertTrue($d1->isCurrentlyValid($now), 'Unbefristet aktiv');

        // Deaktiviert
        $d2 = new UserDeputy(
            id: 2, userId: 2, deputyUserId: 3,
            validFrom: null, validUntil: null, isActive: false,
            createdAt: $now, updatedAt: $now
        );
        $this->assertFalse($d2->isCurrentlyValid($now), 'Inaktiv ist nicht gültig');

        // Im Zeitraum
        $d3 = new UserDeputy(
            id: 3, userId: 2, deputyUserId: 3,
            validFrom: '2026-11-01', validUntil: '2026-11-10', isActive: true,
            createdAt: $now, updatedAt: $now
        );
        $this->assertTrue($d3->isCurrentlyValid($now), 'Im Zeitraum gültig');

        // Vor Zeitraum
        $d4 = new UserDeputy(
            id: 4, userId: 2, deputyUserId: 3,
            validFrom: '2026-11-05', validUntil: '2026-11-10', isActive: true,
            createdAt: $now, updatedAt: $now
        );
        $this->assertFalse($d4->isCurrentlyValid($now), 'Vor Zeitraum ungültig');

        // Nach Zeitraum
        $d5 = new UserDeputy(
            id: 5, userId: 2, deputyUserId: 3,
            validFrom: '2026-10-01', validUntil: '2026-10-31', isActive: true,
            createdAt: $now, updatedAt: $now
        );
        $this->assertFalse($d5->isCurrentlyValid($now), 'Nach Zeitraum ungültig');
    }

    private function testUserDeputyRepositoryCrud(): void
    {
        $repo = new UserDeputyRepository($this->pdo);
        $now = $this->clock->now();

        // Insert
        $dto = new SaveUserDeputyDto(userId: 2, deputyUserId: 3, validFrom: '2026-11-01', validUntil: '2026-11-15', isActive: true);
        $id = $repo->insert($dto, $now);
        $this->assertTrue($id > 0, 'Insert deputy returns ID');

        // Find by ID
        $found = $repo->findById($id);
        $this->assertSame(2, $found?->userId, 'Found user_id');
        $this->assertSame(3, $found?->deputyUserId, 'Found deputy_user_id');

        // isDeputyFor
        $this->assertTrue($repo->isDeputyFor(2, 3, $now), '3 is deputy for 2');
        $this->assertFalse($repo->isDeputyFor(3, 2, $now), '2 is not deputy for 3');
        $this->assertFalse($repo->isDeputyFor(2, 999, $now), '999 is not deputy for 2');

        // Toggle / SetActive
        $repo->setActive($id, 2, false, $now);
        $this->assertFalse($repo->isDeputyFor(2, 3, $now), 'Deputy inactive after toggle');

        $repo->setActive($id, 2, true, $now);
        $this->assertTrue($repo->isDeputyFor(2, 3, $now), 'Deputy active after re-toggle');

        // Delete
        $deleted = $repo->delete($id, 2);
        $this->assertTrue($deleted, 'Deputy deleted successfully');
        $this->assertFalse($repo->isDeputyFor(2, 3, $now), 'Deputy not found after deletion');
    }

    private function testUserDeputyServiceBusinessRules(): void
    {
        $repo = new UserDeputyRepository($this->pdo);
        $userRepo = new UserRepository($this->pdo);
        $auditRepo = new AuditLogRepository($this->pdo);
        $auditService = new AuditLoggerService($auditRepo, $this->clock);
        $service = new UserDeputyService($repo, $userRepo, $auditService, $this->clock, $this->pdo);

        // 1. Selbst-Vertretung verbieten
        $failedSelf = false;
        try {
            $service->addDeputy(new SaveUserDeputyDto(userId: 2, deputyUserId: 2), actorUserId: 2);
        } catch (ValidationException $e) {
            $failedSelf = true;
            $this->assertStringContains('sich nicht selbst', $e->getMessage(), 'Self-deputy error message');
        }
        $this->assertTrue($failedSelf, 'Self deputy blocked');

        // 2. Ungültige Datenreihenfolge (valid_from > valid_until)
        $failedDates = false;
        try {
            $service->addDeputy(new SaveUserDeputyDto(userId: 2, deputyUserId: 3, validFrom: '2026-11-20', validUntil: '2026-11-10'), actorUserId: 2);
        } catch (ValidationException $e) {
            $failedDates = true;
            $this->assertStringContains('Gültigkeitsende', $e->getMessage(), 'Invalid dates error message');
        }
        $this->assertTrue($failedDates, 'Invalid dates blocked');

        // 3. Erfolgreiches Anlegen mit Audit-Trail
        $dep = $service->addDeputy(new SaveUserDeputyDto(userId: 2, deputyUserId: 3, validFrom: '2026-11-01', validUntil: '2026-11-30'), actorUserId: 2);
        $this->assertSame(3, $dep->deputyUserId, 'Deputy created via service');

        $auditLogs = $auditRepo->findByFilter(new AuditLogFilterDto(entityType: 'user_deputy', entityId: $dep->id));
        $this->assertSame(1, count($auditLogs), 'Audit log written for deputy creation');
        $this->assertSame('user_deputy_created', $auditLogs[0]->action, 'Audit action user_deputy_created');

        // 4. Toggle mit Audit-Trail
        $service->toggleDeputy($dep->id, 2, actorUserId: 2);
        $auditLogs2 = $auditRepo->findByFilter(new AuditLogFilterDto(entityType: 'user_deputy', entityId: $dep->id));
        $this->assertSame(2, count($auditLogs2), 'Audit log for toggle written');

        // 5. Delete mit Audit-Trail
        $service->deleteDeputy($dep->id, 2, actorUserId: 2);
        $auditLogs3 = $auditRepo->findByFilter(new AuditLogFilterDto(entityType: 'user_deputy', entityId: $dep->id));
        $this->assertSame(3, count($auditLogs3), 'Audit log for deletion written');
    }

    private function testMysqlImplicitCommitRegressionForDeputiesAndSelfHealing(): void
    {
        $repo = new UserDeputyRepository($this->pdo);
        $userRepo = new UserRepository($this->pdo);
        $auditRepo = new AuditLogRepository($this->pdo);
        $auditService = new AuditLoggerService($auditRepo, $this->clock);
        $service = new UserDeputyService($repo, $userRepo, $auditService, $this->clock, $this->pdo);

        $ddlBefore = $this->pdo->ddlExecCalls;
        $ddlInTxBefore = $this->pdo->ddlInTransactionCalls;
        $commitsBefore = $this->pdo->commitCalls;

        // 1. Add, Toggle, Delete dürfen unter MySQL kein DDL ausführen und müssen atomar committen (#10)
        $created = $service->addDeputy(
            new SaveUserDeputyDto(userId: 2, deputyUserId: 3, validFrom: '2026-11-01', validUntil: '2026-11-30'),
            actorUserId: 2
        );
        $service->toggleDeputy($created->id, 2, actorUserId: 2);
        $service->deleteDeputy($created->id, 2, actorUserId: 2);

        $this->assertSame($ddlBefore, $this->pdo->ddlExecCalls, 'No DDL executed during deputy write operations');
        $this->assertSame($ddlInTxBefore, $this->pdo->ddlInTransactionCalls, 'Zero DDL inside active transaction');
        $this->assertSame($commitsBefore + 3, $this->pdo->commitCalls, 'All 3 deputy transactions committed cleanly');
        $this->assertFalse($this->pdo->inTransaction(), 'No dangling transaction after deputy operations');

        // 2. Direkter Aufruf von UserDeputyRepository::ensureTableExists() in aktiver Transaktion ist ein No-Op
        $this->pdo->beginTransaction();
        $repo->ensureTableExists();
        $this->assertTrue($this->pdo->inTransaction(), 'UserDeputyRepository::ensureTableExists preserves active transaction');
        $this->assertSame($ddlInTxBefore, $this->pdo->ddlInTransactionCalls, 'ensureTableExists skipped DDL inside transaction');
        $this->pdo->commit();

        // 3. NotificationPreferenceRepository::savePreferences() führt bei Fehler in aktiver Transaktion kein DDL aus
        $failingTxPdo = new class extends PDO {
            public bool $inTx = false;
            public int $ddlCalls = 0;

            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function inTransaction(): bool { return $this->inTx; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function getAttribute(int $attribute): mixed { return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : null; }
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                throw new \PDOException('Simulated DB error inside transaction');
            }
            public function exec(string $statement): int|false
            {
                $this->ddlCalls++;
                $this->inTx = false;
                return 0;
            }
        };

        $prefRepo = new \App\Repositories\NotificationPreferenceRepository($failingTxPdo);
        $failingTxPdo->beginTransaction();
        $caughtPrefError = false;
        try {
            $prefRepo->savePreferences(2, ['ticket.assigned' => true]);
        } catch (\PDOException) {
            $caughtPrefError = true;
        }
        $this->assertTrue($caughtPrefError, 'NotificationPreferenceRepository rethrows error inside active transaction');
        $this->assertSame(0, $failingTxPdo->ddlCalls, 'NotificationPreferenceRepository executed no DDL inside active transaction');
        $this->assertTrue($failingTxPdo->inTransaction(), 'Transaction remains intact for rollback in NotificationPreferenceRepository');
        $failingTxPdo->rollBack();

        // 4. AppProcurementRepository::ensureEnterpriseGovernanceSchema() führt in aktiver Transaktion kein DDL aus
        $refProp = new \ReflectionProperty(\App\Repositories\AppProcurementRepository::class, 'enterpriseSchemaEnsured');
        $previousEnsured = (bool) $refProp->getValue();
        $refProp->setValue(null, false);
        try {
            $failingTxPdo->beginTransaction();
            $procRepo = new \App\Repositories\AppProcurementRepository($failingTxPdo);
            $procRepo->ensureEnterpriseGovernanceSchema();
            $this->assertSame(0, $failingTxPdo->ddlCalls, 'AppProcurementRepository skipped DDL inside active transaction');
            $this->assertTrue($failingTxPdo->inTransaction(), 'Transaction remains intact in AppProcurementRepository');
            $failingTxPdo->rollBack();
        } finally {
            $refProp->setValue(null, $previousEnsured);
        }
    }

    private function testApprovalWorkflowStepActivationWithSources(): void
    {
        $auditRepo = new AuditLogRepository($this->pdo);
        $auditService = new AuditLoggerService($auditRepo, $this->clock);
        $cmdbRepo = new CmdbRepository($this->pdo);
        $ticketRepo = new TicketRepository($this->pdo);
        $deputyRepo = new UserDeputyRepository($this->pdo);

        // Mock IRM Repo
        $irmRepo = new class($this->pdo) extends IrmRepository {
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array {
                if ($positionId === 10) {
                    return [new UserPosition(
                        id: 1,
                        userId: 4,
                        positionId: 10,
                        isPrimary: true,
                        validFrom: '2026-01-01',
                        validUntil: null,
                        createdAt: new DateTimeImmutable('2026-01-01 00:00:00')
                    )];
                }
                return [];
            }
        };

        // Mock CustomGroup Repo
        $cgRepo = new class($this->pdo) extends CustomGroupRepository {
            public function findMemberUserIds(int $groupId): array {
                if ($groupId === 20) return [5];
                return [];
            }
        };

        $lgRepo = new LdapGroupMappingRepository($this->pdo);

        $service = new ApprovalWorkflowService(
            pdo: $this->pdo,
            cmdbRepository: $cmdbRepo,
            ticketRepository: $ticketRepo,
            auditLogger: $auditService,
            clock: $this->clock,
            deputyRepository: $deputyRepo,
            irmRepository: $irmRepo,
            customGroupRepository: $cgRepo,
            ldapGroupMappingRepository: $lgRepo,
        );

        $ticketId = 101;

        // Test Schritt 1: IRM Position
        $step1 = new TicketWorkflowStep(
            id: 1, ticketId: $ticketId, stepKey: 'step_pos', name: 'Stellen-Freigabe',
            stepType: WorkflowStepType::APPROVAL, status: WorkflowStepStatus::WAITING,
            dependsOn: [], isVisibleToRequester: true,
            config: [
                'approver_source' => 'irm_position',
                'position_id'     => 10,
                'step_number'     => 1,
            ]
        );
        $service->activateStep($step1);

        $apprs = $cmdbRepo->findApprovalsByTicketId($ticketId);
        $this->assertSame(1, count($apprs), 'One approval created for position');
        $this->assertSame('irm_position', $apprs[0]->approverSource, 'Approval source irm_position');
        $this->assertSame(10, $apprs[0]->positionId, 'Approval position_id');
        $this->assertSame('IT-Leitung', $apprs[0]->positionName, 'Approval positionName hydrated');

        // Test Schritt 2: Custom Group
        $step2 = new TicketWorkflowStep(
            id: 2, ticketId: $ticketId, stepKey: 'step_cg', name: 'Gruppen-Freigabe',
            stepType: WorkflowStepType::APPROVAL, status: WorkflowStepStatus::WAITING,
            dependsOn: [], isVisibleToRequester: true,
            config: [
                'approver_source' => 'custom_group',
                'custom_group_id' => 20,
                'step_number'     => 2,
            ]
        );
        $service->activateStep($step2);

        $apprs2 = $cmdbRepo->findApprovalsByTicketId($ticketId);
        $this->assertSame(2, count($apprs2), 'Two approvals created');
        $this->assertSame('custom_group', $apprs2[1]->approverSource, 'Approval source custom_group');
        $this->assertSame(20, $apprs2[1]->customGroupId, 'Approval custom_group_id');
        $this->assertSame('Security Team', $apprs2[1]->customGroupName, 'Approval customGroupName hydrated');

        // Test Schritt 3: Person mit Schritt-Stellvertreter
        $step3 = new TicketWorkflowStep(
            id: 3, ticketId: $ticketId, stepKey: 'step_usr', name: 'Personen-Freigabe mit Stellvertreter',
            stepType: WorkflowStepType::APPROVAL, status: WorkflowStepStatus::WAITING,
            dependsOn: [], isVisibleToRequester: true,
            config: [
                'approver_source' => 'user',
                'user_id'         => 2,
                'deputy_user_id'  => 3,
                'step_number'     => 3,
            ]
        );
        $service->activateStep($step3);

        $apprs3 = $cmdbRepo->findApprovalsByTicketId($ticketId);
        $this->assertSame(3, count($apprs3), 'Three approvals created');
        $this->assertSame('user', $apprs3[2]->approverSource, 'Approval source user');
        $this->assertSame(2, $apprs3[2]->approverId, 'Approver Alice (2)');
        $this->assertSame(3, $apprs3[2]->deputyUserId, 'Deputy Bob (3)');
        $this->assertStringContains('Bob', (string) $apprs3[2]->deputyName, 'Deputy Bob name hydrated');
    }

    private function testApprovalWorkflowAuthorizationMatrix(): void
    {
        $cmdbRepo = new CmdbRepository($this->pdo);
        $auditService = new AuditLoggerService(new AuditLogRepository($this->pdo), $this->clock);
        $deputyRepo = new UserDeputyRepository($this->pdo);

        $irmRepo = new class($this->pdo) extends IrmRepository {
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array {
                if ($positionId === 10) {
                    return [new UserPosition(
                        id: 1,
                        userId: 4,
                        positionId: 10,
                        isPrimary: true,
                        validFrom: '2026-01-01',
                        validUntil: null,
                        createdAt: new DateTimeImmutable('2026-01-01 00:00:00')
                    )];
                }
                return [];
            }
        };

        $cgRepo = new class($this->pdo) extends CustomGroupRepository {
            public function findMemberUserIds(int $groupId): array {
                if ($groupId === 20) return [5];
                return [];
            }
        };

        $lgRepo = new LdapGroupMappingRepository($this->pdo);

        $service = new ApprovalWorkflowService(
            pdo: $this->pdo,
            cmdbRepository: $cmdbRepo,
            ticketRepository: new TicketRepository($this->pdo),
            auditLogger: $auditService,
            clock: $this->clock,
            deputyRepository: $deputyRepo,
            irmRepository: $irmRepo,
            customGroupRepository: $cgRepo,
            ldapGroupMappingRepository: $lgRepo,
        );

        $now = $this->clock->now();

        // Approval A: Zugewiesen an Benutzer 2 (Alice), Schritt-Stellvertreter Benutzer 3 (Bob)
        $apprA = new TicketApproval(
            id: 10, ticketId: 101, stepNumber: 1,
            approverId: 2, approverName: 'Alice Approver',
            roleSlug: 'approver', status: ApprovalStatus::PENDING,
            comment: null, decidedAt: null, createdAt: $now,
            approverSource: 'user', deputyUserId: 3, deputyName: 'Bob Deputy'
        );

        // 1. Admin ohne approval.override darf fremde personengebundene Genehmigung NICHT entscheiden (F-079)
        $this->assertFalse($service->canUserDecideApproval($apprA, 1, 'admin'), 'Admin without approval.override cannot decide foreign approval');
        // 2. Alice (Hauptgenehmiger) darf
        $this->assertTrue($service->canUserDecideApproval($apprA, 2, 'approver'), 'Alice (principal) can decide');
        // 3. Bob (Schritt-Stellvertreter) darf
        $this->assertTrue($service->canUserDecideApproval($apprA, 3, 'approver'), 'Bob (step deputy) can decide');
        // 4. Eve (Requester) darf nicht
        $this->assertFalse($service->canUserDecideApproval($apprA, 6, 'requester'), 'Eve cannot decide');

        // Approval B: Zugewiesen an Benutzer 2 (Alice) OHNE Schritt-Stellvertreter, aber Bob ist als persönlicher Stellvertreter hinterlegt
        $deputyRepo->insert(new SaveUserDeputyDto(userId: 2, deputyUserId: 3, validFrom: '2026-11-01', validUntil: '2026-11-30'), $now);

        $apprB = new TicketApproval(
            id: 11, ticketId: 101, stepNumber: 1,
            approverId: 2, approverName: 'Alice Approver',
            roleSlug: 'approver', status: ApprovalStatus::PENDING,
            comment: null, decidedAt: null, createdAt: $now,
            approverSource: 'user', deputyUserId: null
        );

        // Bob darf durch persönliche Profil-Stellvertretung entscheiden
        $this->assertTrue($service->canUserDecideApproval($apprB, 3, 'approver'), 'Bob (profile deputy) can decide');
        // Dave darf nicht
        $this->assertFalse($service->canUserDecideApproval($apprB, 5, 'approver'), 'Dave is not deputy');

        // Approval C: IRM-Stelle 10 (Charlie Benutzer 4 ist Inhaber)
        $apprC = new TicketApproval(
            id: 12, ticketId: 101, stepNumber: 1,
            approverId: null, approverName: null,
            roleSlug: 'position', status: ApprovalStatus::PENDING,
            comment: null, decidedAt: null, createdAt: $now,
            approverSource: 'irm_position', positionId: 10, positionName: 'IT-Leitung'
        );

        $this->assertTrue($service->canUserDecideApproval($apprC, 4, 'approver'), 'Charlie (position holder) can decide');
        $this->assertFalse($service->canUserDecideApproval($apprC, 5, 'approver'), 'Dave (not in position) cannot decide');

        // Approval D: Custom Group 20 (Dave Benutzer 5 ist Mitglied)
        $apprD = new TicketApproval(
            id: 13, ticketId: 101, stepNumber: 1,
            approverId: null, approverName: null,
            roleSlug: 'group', status: ApprovalStatus::PENDING,
            comment: null, decidedAt: null, createdAt: $now,
            approverSource: 'custom_group', customGroupId: 20, customGroupName: 'Security Team'
        );

        $this->assertTrue($service->canUserDecideApproval($apprD, 5, 'approver'), 'Dave (group member) can decide');
        $this->assertFalse($service->canUserDecideApproval($apprD, 4, 'approver'), 'Charlie (not in group) cannot decide');
    }

    private function testApprovalWorkflowDecideWithDeputyLogging(): void
    {
        $auditRepo = new AuditLogRepository($this->pdo);
        $auditService = new AuditLoggerService($auditRepo, $this->clock);
        $cmdbRepo = new CmdbRepository($this->pdo);
        $ticketRepo = new TicketRepository($this->pdo);
        $deputyRepo = new UserDeputyRepository($this->pdo);
        $irmRepo = new IrmRepository($this->pdo);
        $cgRepo = new CustomGroupRepository($this->pdo);
        $lgRepo = new LdapGroupMappingRepository($this->pdo);

        $service = new ApprovalWorkflowService(
            pdo: $this->pdo,
            cmdbRepository: $cmdbRepo,
            ticketRepository: $ticketRepo,
            auditLogger: $auditService,
            clock: $this->clock,
            deputyRepository: $deputyRepo,
            irmRepository: $irmRepo,
            customGroupRepository: $cgRepo,
            ldapGroupMappingRepository: $lgRepo,
        );

        $ticketId = 101;
        // Schritt anlegen in ticket_approvals
        $apprId = $cmdbRepo->insertApproval(
            ticketId:       $ticketId,
            stepNumber:     1,
            approverId:     2, // Alice
            roleSlug:       'approver',
            status:         ApprovalStatus::PENDING,
            approverSource: 'user',
            deputyUserId:   3, // Bob
        );

        // Bob entscheidet stellvertretend für Alice
        $dto = new DecideApprovalDto(
            approvalId:   $apprId,
            decision:     ApprovalStatus::APPROVED,
            comment:      'Freigabe erteilt in Vertretung während Urlaub',
            userId:       3, // Bob
            userRoleSlug: 'approver'
        );

        $service->decide($dto);

        // Prüfen des gespeicherten Datensatzes
        $decidedAppr = $cmdbRepo->findApprovalById($apprId);
        $this->assertSame(ApprovalStatus::APPROVED, $decidedAppr?->status, 'Approval status APPROVED');
        $this->assertSame(2, $decidedAppr?->approverId, 'Original approver Alice retained');
        $this->assertSame(3, $decidedAppr?->decidedByUserId, 'decided_by_user_id set to Bob');

        // Audit-Log prüfen
        $logs = $auditRepo->findByFilter(new AuditLogFilterDto(entityType: 'ticket_approval', entityId: $apprId));
        $this->assertTrue(count($logs) >= 1, 'Audit log created for decision');
        $lastLog = end($logs);
        $this->assertSame('ticket_approval_decided', $lastLog->action, 'Action ticket_approval_decided');
        $this->assertSame(3, $lastLog->actorUserId, 'Actor was Bob (3)');
        $this->assertTrue(!empty($lastLog->newValues['is_deputy_decision']), 'Audit marked is_deputy_decision true');
        $this->assertSame('Schritt-Stellvertreter', $lastLog->newValues['deputy_type'], 'Deputy type recorded');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: " . var_export($expected, true) . ", Erhalten: " . var_export($actual, true) . ")");
        }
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
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} ('{$needle}' nicht enthalten in '{$haystack}')");
        }
    }
}
