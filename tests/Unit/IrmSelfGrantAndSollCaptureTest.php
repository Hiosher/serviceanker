<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\DTOs\CaptureSollEntitlementDto;
use App\DTOs\CertificationScheduleSettingsDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\RequestEntitlementDto;
use App\Enums\ApprovalStatus;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignPhase;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\IrmSollCaptureProvisionMode;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmProvisioningQueueItem;
use App\Models\IrmUserEntitlement;
use App\Models\OrgPosition;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmCertificationScheduleRepository;
use App\Repositories\IrmRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\IrmCertificationScheduleService;
use App\Services\IrmProvisioningService;
use App\Services\IrmService;
use App\Services\Contracts\LdapClientInterface;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\F133FakeStatement')) {
    final class F133FakeStatement extends PDOStatement
    {
        private int $cursor = 0;

        /**
         * @param list<array<string, mixed>> $rows
         * @param ?callable $onExecute
         */
        public function __construct(
            private array $rows = [],
            private mixed $onExecute = null,
        ) {}

        public function execute(?array $params = null): bool
        {
            $this->cursor = 0;
            if (is_callable($this->onExecute)) {
                $res = ($this->onExecute)($params ?? []);
                if (is_array($res)) {
                    $this->rows = $res;
                }
            }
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
            if ($mode === PDO::FETCH_KEY_PAIR) {
                $pairs = [];
                foreach ($this->rows as $row) {
                    $vals = array_values($row);
                    if (count($vals) >= 2) {
                        $pairs[$vals[0]] = $vals[1];
                    }
                }
                return $pairs;
            }
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            $vals = array_values($this->rows[$this->cursor++]);
            return $vals[$column] ?? false;
        }
    }
}

if (!class_exists('Tests\Unit\F133FakePdo')) {
    final class F133FakePdo extends PDO
    {
        /** @var callable */
        private mixed $responder;
        private bool $inTx = false;
        private int $seq = 1;

        public function __construct(callable $responder)
        {
            $this->responder = $responder;
        }

        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string|false { return (string) (++$this->seq); }

        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
        {
            $rows = ($this->responder)($query, []);
            return new F133FakeStatement(is_array($rows) ? $rows : []);
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new F133FakeStatement([], function (array $params) use ($query): array {
                $rows = ($this->responder)($query, $params);
                return is_array($rows) ? $rows : [];
            });
        }
    }
}

/**
 * Unit- & Integrationstests für F-133:
 * Zentral steuerbare Fachverantwortlichen-Selbstvergabe mit erzwungenem manuellem Auftrag
 * an den personenverschiedenen Berechtigungsmanager sowie Soll-Soll-Nachdokumentation.
 */
final class IrmSelfGrantAndSollCaptureTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2027-01-01 12:00:00', new DateTimeZone('UTC'));
    }

    public function runAll(): void
    {
        LocaleContext::set('de');

        $this->testGlobalSettingDefaultFailClosedAndAudit();
        $this->testAccessRequestSelfGrantPolicySodAndForcedManualTicket();
        $this->testSollSollCaptureDocumentOnlyAndProvisionSelfGrant();
        $this->testProvisioningWorkerEnforcesManualTicketAndSod();
        $this->testMigrationsViewsAndJsI18nInvariants();

        echo "✅ [OK] IrmSelfGrantAndSollCaptureTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                "Assertion failed: {$message} (erwartet: " . var_export($expected, true) . ", erhalten: " . var_export($actual, true) . ')'
            );
        }
    }

    private function createClock(): ClockInterface
    {
        $now = $this->now;
        return new class($now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildHarness(bool $allowSelfGrant = false): array
    {
        $now = $this->now;
        $clock = $this->createClock();

        $settings = [];
        if ($allowSelfGrant) {
            $settings[IrmCertificationScheduleService::SETTING_ALLOW_BUSINESS_OWNER_SELF_GRANT] = '1';
        }

        $auditLogs = [];
        $makeUser = static fn(int $id, string $username, string $first, string $last, UserRole $role = UserRole::TEAMLEAD, string $roleSlug = 'teamlead', bool $active = true): User => new User(
            id:                  $id,
            roleId:              $id,
            role:                $role,
            roleName:            $role->label(),
            username:            $username,
            email:               $username . '@example.test',
            passwordHash:        'x',
            firstName:           $first,
            lastName:            $last,
            department:          'IT',
            phone:               null,
            isActive:            $active,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            roleSlug:            $roleSlug,
        );

        /** @var array<int, User> $users */
        $users = [
            1 => $makeUser(1, 'admin', 'Sys', 'Admin', UserRole::ADMIN, 'admin'),
            2 => $makeUser(2, 'bo_alice', 'Alice', 'Fachverantwortliche', UserRole::TEAMLEAD, 'teamlead'),
            3 => $makeUser(3, 'am_bob', 'Bob', 'Berechtigungsmanager', UserRole::AGENT, 'agent'),
            4 => $makeUser(4, 'sup_carol', 'Carol', 'Vorgesetzte', UserRole::TEAMLEAD, 'teamlead'),
            5 => $makeUser(5, 'emp_dave', 'Dave', 'Mitarbeiter', UserRole::REQUESTER, 'requester'),
            6 => $makeUser(6, 'am_inactive', 'Inaktiv', 'Manager', UserRole::AGENT, 'agent', false),
        ];

        $pdo = new F133FakePdo(static function (string $sql, array $params) use (&$settings, &$users, &$auditLogs): array {
            $norm = str_replace('`', '', preg_replace('/\s+/', ' ', trim($sql)) ?? $sql);

            if (str_contains($norm, 'INSERT INTO audit_logs')) {
                $auditLogs[] = [
                    'entity_type' => $params[':entity_type'] ?? '',
                    'entity_id'   => $params[':entity_id'] ?? null,
                    'action'      => $params[':action'] ?? '',
                    'new_values'  => isset($params[':new_values']) ? json_decode((string) $params[':new_values'], true) : null,
                ];
                return [];
            }

            if (str_contains($norm, 'SELECT setting_key, setting_value FROM system_settings')) {
                $rows = [];
                foreach ($params as $k) {
                    $sk = (string) $k;
                    if (array_key_exists($sk, $settings)) {
                        $rows[] = ['setting_key' => $sk, 'setting_value' => $settings[$sk]];
                    }
                }
                return $rows;
            }
            if (str_contains($norm, 'SELECT setting_value FROM system_settings WHERE setting_key = :key')) {
                $sk = (string) ($params[':key'] ?? '');
                return array_key_exists($sk, $settings) ? [['setting_value' => $settings[$sk]]] : [];
            }
            if (str_contains($norm, 'SELECT COUNT(*) FROM system_settings WHERE setting_key = :key')) {
                $sk = (string) ($params[':key'] ?? '');
                return [['cnt' => array_key_exists($sk, $settings) ? 1 : 0]];
            }
            if (str_contains($norm, 'UPDATE system_settings SET setting_value = :val')) {
                $settings[(string) $params[':key']] = (string) $params[':val'];
                return [];
            }
            if (str_contains($norm, 'INSERT INTO system_settings')) {
                $settings[(string) $params[':key']] = (string) $params[':val'];
                return [];
            }
            if (str_contains($norm, 'SELECT is_active, is_anonymized FROM users WHERE id = :id')) {
                $uid = (int) ($params[':id'] ?? 0);
                if (!isset($users[$uid])) {
                    return [];
                }
                return [[
                    'is_active'     => $users[$uid]->isActive ? 1 : 0,
                    'is_anonymized' => $users[$uid]->isAnonymized ? 1 : 0,
                ]];
            }

            return [];
        });

        /** @var array<int, ConfigurationItem> $cis */
        $cis = [
            // CI 100: Business Owner = Alice (2), distinct active Access Manager = Bob (3)
            100 => new ConfigurationItem(
                id: 100, ciNumber: 'CI-ERP-01', name: 'ERP Finanzen', type: CiType::SOFTWARE,
                status: CiStatus::OPERATIONAL, ownerId: 2, ownerName: 'Alice Fachverantwortliche',
                location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now,
                businessOwnerId: 2, accessManagerId: 3, businessOwnerName: 'Alice Fachverantwortliche',
                accessManagerName: 'Bob Berechtigungsmanager', accessControlStatus: CiAccessControlStatus::YES,
            ),
            // CI 101: Business Owner = Alice (2), NO Access Manager configured
            101 => new ConfigurationItem(
                id: 101, ciNumber: 'CI-NO-AM', name: 'Legacy Tool', type: CiType::SOFTWARE,
                status: CiStatus::OPERATIONAL, ownerId: 2, ownerName: 'Alice Fachverantwortliche',
                location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now,
                businessOwnerId: 2, accessManagerId: null, accessControlStatus: CiAccessControlStatus::YES,
            ),
            // CI 102: Business Owner = Alice (2) AND Access Manager = Alice (2) -> SoD conflict!
            102 => new ConfigurationItem(
                id: 102, ciNumber: 'CI-SAME-AM', name: 'Eigenbau App', type: CiType::SOFTWARE,
                status: CiStatus::OPERATIONAL, ownerId: 2, ownerName: 'Alice Fachverantwortliche',
                location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now,
                businessOwnerId: 2, accessManagerId: 2, accessControlStatus: CiAccessControlStatus::YES,
            ),
            // CI 103: Position-based Business Owner (Pos 10 held by Alice) & Position-based Access Manager (Pos 30 held by Bob)
            103 => new ConfigurationItem(
                id: 103, ciNumber: 'CI-POS-01', name: 'HR Suite', type: CiType::SOFTWARE,
                status: CiStatus::OPERATIONAL, ownerId: 1, ownerName: 'Sys Admin',
                location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now,
                businessOwnerPositionId: 10, accessManagerPositionId: 30, accessControlStatus: CiAccessControlStatus::YES,
            ),
        ];

        $positions = [
            10 => new OrgPosition(10, 'Fachleitung ERP', 'POS-BO-10', 'IT', null, 20, true, $now, $now),
            20 => new OrgPosition(20, 'Bereichsleitung', 'POS-SUP-20', 'IT', null, null, true, $now, $now),
            30 => new OrgPosition(30, 'Berechtigungsmanagement', 'POS-AM-30', 'IT', null, 20, true, $now, $now),
        ];

        $userPositions = [
            new UserPosition(1, 2, 10, true, '2026-01-01', null, $now, 'Alice Fachverantwortliche', 'Fachleitung ERP', 'POS-BO-10'),
            new UserPosition(2, 5, 10, false, '2026-01-01', null, $now, 'Dave Mitarbeiter', 'Fachleitung ERP', 'POS-BO-10'),
            new UserPosition(3, 4, 20, true, '2026-01-01', null, $now, 'Carol Vorgesetzte', 'Bereichsleitung', 'POS-SUP-20'),
            new UserPosition(4, 3, 30, true, '2026-01-01', null, $now, 'Bob Berechtigungsmanager', 'Berechtigungsmanagement', 'POS-AM-30'),
        ];

        $entitlements = [
            // Normal LDAP entitlement on CI 100
            10 => new IrmEntitlement(10, 100, 'ERP Buchung', 'ERP_BOOK', null, IrmRiskLevel::MEDIUM, true, IrmProvisioningType::LDAP_GROUP, 'CN=ERP_BOOK,OU=Groups,DC=example,DC=test', true, $now, $now),
            // Privileged 4AP ServiceAnker role on CI 100 (must NEVER be self-granted!)
            11 => new IrmEntitlement(11, 100, 'SA System-Admin', 'role:admin', null, IrmRiskLevel::CRITICAL, true, IrmProvisioningType::INTERNAL_SERVICEANKER, 'role:admin', true, $now, $now),
            // Normal Webhook entitlement on CI 101 (no AM)
            12 => new IrmEntitlement(12, 101, 'Legacy Write', 'LEG_W', null, IrmRiskLevel::LOW, true, IrmProvisioningType::WEBHOOK, 'leg_w', true, $now, $now),
            // Normal entitlement on CI 102 (same BO & AM)
            13 => new IrmEntitlement(13, 102, 'App Admin', 'APP_A', null, IrmRiskLevel::HIGH, true, IrmProvisioningType::LDAP_GROUP, 'CN=APP_A', true, $now, $now),
            // Normal entitlement on CI 103 (position-based BO & AM)
            14 => new IrmEntitlement(14, 103, 'HR Lesen', 'HR_READ', null, IrmRiskLevel::LOW, true, IrmProvisioningType::LDAP_GROUP, 'CN=HR_READ', true, $now, $now),
        ];

        $approvalsInserted = [];
        $ticketsStore = [];
        $ticketSeq = 500;

        $cmdbRepo = new class($pdo, $cis, $approvalsInserted) extends CmdbRepository {
            /** @var array<int, ConfigurationItem> */
            public array $cis;
            /** @var list<array<string, mixed>> */
            public array $approvals = [];

            /** @param array<int, ConfigurationItem> $cis */
            public function __construct(PDO $pdo, array &$cis, array &$approvals)
            {
                parent::__construct($pdo);
                $this->cis = &$cis;
                $this->approvals = &$approvals;
            }

            public function findById(int $id): ?ConfigurationItem { return $this->cis[$id] ?? null; }
            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int { return 1; }
            public function insertApproval(int $ticketId, int $stepNumber, ?int $approverId, string $roleSlug, ApprovalStatus $status = ApprovalStatus::PENDING, string $approverSource = 'role', ?int $deputyUserId = null, ?int $positionId = null, ?int $customGroupId = null, ?string $ldapGroupName = null): int
            {
                $this->approvals[] = [
                    'ticket_id'   => $ticketId,
                    'step_number' => $stepNumber,
                    'approver_id' => $approverId,
                    'role_slug'   => $roleSlug,
                ];
                return count($this->approvals);
            }
        };

        $ticketRepo = new class($pdo, $ticketsStore, $ticketSeq, $now) extends TicketRepository {
            /** @var array<int, array<string, mixed>> */
            public array $tickets;
            public int $seq;
            private DateTimeImmutable $now;

            public function __construct(PDO $pdo, array &$tickets, int &$seq, DateTimeImmutable $now)
            {
                parent::__construct($pdo);
                $this->tickets = &$tickets;
                $this->seq = &$seq;
                $this->now = $now;
            }

            public function findCatalogItemBySlug(string $slug): ?\App\Models\ServiceCatalogItem { return null; }

            public function insertTicket(
                string $ticketNumber,
                TicketType $type,
                ?int $catalogItemId,
                int $requesterId,
                ?int $assignedAgentId,
                string $title,
                string $description,
                string $category,
                TicketStatus $status,
                \App\Enums\Impact $impact,
                \App\Enums\Urgency $urgency,
                Priority $priority,
                ?array $customFields,
                DateTimeImmutable $nowUtc,
                int $serviceCenterId = 1,
            ): int {
                $id = ++$this->seq;
                $this->tickets[$id] = [
                    'id'                => $id,
                    'ticket_number'     => $ticketNumber,
                    'requester_id'      => $requesterId,
                    'assigned_agent_id' => $assignedAgentId,
                    'title'             => $title,
                    'description'       => $description,
                    'custom_fields'     => $customFields ?? [],
                ];
                return $id;
            }

            public function assignUniqueTicketNumber(int $ticketId, string $prefix, DateTimeImmutable $date, int $maxRetries = 12): string
            {
                $num = sprintf('%s#%d', $prefix, $ticketId);
                if (isset($this->tickets[$ticketId])) {
                    $this->tickets[$ticketId]['ticket_number'] = $num;
                }
                return $num;
            }

            public function findById(int $id): ?Ticket
            {
                if (!isset($this->tickets[$id])) {
                    return null;
                }
                $t = $this->tickets[$id];
                return new Ticket(
                    id: $id,
                    ticketNumber: (string) $t['ticket_number'],
                    type: TicketType::SERVICE_REQUEST,
                    catalogItemId: null,
                    catalogItemName: null,
                    requesterId: (int) $t['requester_id'],
                    requesterName: 'Alice Fachverantwortliche',
                    requesterDepartment: 'IT',
                    assignedAgentId: $t['assigned_agent_id'],
                    assignedAgentName: null,
                    masterTicketId: null,
                    title: (string) $t['title'],
                    description: (string) $t['description'],
                    category: 'Zugriff & Identität',
                    status: TicketStatus::NEW,
                    impact: \App\Enums\Impact::LOW,
                    urgency: \App\Enums\Urgency::MEDIUM,
                    priority: Priority::P3_MEDIUM,
                    customFields: $t['custom_fields'],
                    resolutionSummary: null,
                    version: 1,
                    resolvedAt: null,
                    closedAt: null,
                    createdAt: $this->now,
                    updatedAt: $this->now,
                );
            }
        };

        $userRepo = new class($pdo, $users) extends UserRepository {
            /** @var array<int, User> */
            public array $users;

            /** @param array<int, User> $users */
            public function __construct(PDO $pdo, array &$users)
            {
                parent::__construct($pdo);
                $this->users = &$users;
            }

            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return []; }
        };

        $irmRepo = new class($pdo, $positions, $userPositions, $entitlements, $users, $now) extends IrmRepository {
            /** @var array<int, OrgPosition> */
            public array $positions;
            /** @var list<UserPosition> */
            public array $userPositions;
            /** @var array<int, IrmEntitlement> */
            public array $entitlements;
            /** @var array<int, User> */
            public array $users;
            /** @var array<int, list<int>> */
            public array $posEnts = [];
            /** @var array<int, IrmUserEntitlement> */
            public array $userEnts = [];
            /** @var array<int, array<string, mixed>> */
            public array $queue = [];
            /** @var array<int, IrmCertificationCampaign> */
            public array $campaigns = [];
            /** @var array<int, IrmCertificationItem> */
            public array $certItems = [];
            public int $ueSeq = 100;
            public int $qSeq = 200;
            public int $ciSeq = 300;
            private DateTimeImmutable $now;

            public function __construct(PDO $pdo, array &$positions, array &$userPositions, array &$entitlements, array &$users, DateTimeImmutable $now)
            {
                parent::__construct($pdo);
                $this->positions = &$positions;
                $this->userPositions = &$userPositions;
                $this->entitlements = &$entitlements;
                $this->users = &$users;
                $this->now = $now;
            }

            public function findPositionById(int $id): ?OrgPosition { return $this->positions[$id] ?? null; }
            public function findEntitlementById(int $id): ?IrmEntitlement { return $this->entitlements[$id] ?? null; }
            public function findEntitlementIdsForPosition(int $positionId): array { return $this->posEnts[$positionId] ?? []; }
            public function findEntitlementIdsForPositions(array $positionIds): array
            {
                $out = [];
                foreach ($positionIds as $pid) {
                    foreach ($this->posEnts[$pid] ?? [] as $eid) {
                        $out[$eid] = $eid;
                    }
                }
                return array_values($out);
            }
            public function findPendingPositionEntitlementIds(int $positionId): array { return []; }
            public function findUserPositions(int $userId, bool $onlyActive = true): array
            {
                return array_values(array_filter($this->userPositions, static fn(UserPosition $up): bool => $up->userId === $userId));
            }
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array
            {
                return array_values(array_filter($this->userPositions, static fn(UserPosition $up): bool => $up->positionId === $positionId));
            }
            public function isUserActiveHolderOfPosition(int $userId, int $positionId, string $referenceDateYmd): bool
            {
                foreach ($this->userPositions as $up) {
                    if ($up->userId === $userId && $up->positionId === $positionId) {
                        return true;
                    }
                }
                return false;
            }
            public function findSupervisorUserForPosition(int $positionId): ?User { return $this->users[4] ?? null; }
            public function findSupervisorUserForUser(int $userId): ?User { return $this->users[4] ?? null; }
            public function findPrimaryPositionForUser(int $userId): ?UserPosition
            {
                foreach ($this->userPositions as $up) {
                    if ($up->userId === $userId && $up->isPrimary) {
                        return $up;
                    }
                }
                return null;
            }
            public function findActiveOrPendingEntitlementStatusesForUser(int $userId): array
            {
                $map = [];
                foreach ($this->userEnts as $ue) {
                    if ($ue->userId === $userId && in_array($ue->status, [IrmEntitlementStatus::ACTIVE, IrmEntitlementStatus::PENDING_PROVISIONING], true)) {
                        $map[$ue->entitlementId] = $ue->status === IrmEntitlementStatus::ACTIVE ? 'active' : 'pending';
                    }
                }
                return $map;
            }
            public function insertUserEntitlement(
                int $userId,
                int $entitlementId,
                IrmAssignmentType $assignmentType,
                ?int $sourcePositionId,
                ?int $ticketId,
                IrmEntitlementStatus $status,
                string $validFrom,
                ?string $validUntil = null,
            ): int {
                $id = ++$this->ueSeq;
                $this->userEnts[$id] = new IrmUserEntitlement(
                    id: $id, userId: $userId, entitlementId: $entitlementId,
                    assignmentType: $assignmentType, sourcePositionId: $sourcePositionId,
                    ticketId: $ticketId, status: $status, validFrom: $validFrom, validUntil: $validUntil,
                    lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->now, updatedAt: $this->now,
                );
                return $id;
            }
            public function findUserEntitlementById(int $id): ?IrmUserEntitlement { return $this->userEnts[$id] ?? null; }
            public function findUserEntitlementsByTicketId(int $ticketId): array
            {
                return array_values(array_filter($this->userEnts, static fn(IrmUserEntitlement $ue): bool => $ue->ticketId === $ticketId));
            }
            public function findUserEntitlementByTicketId(int $ticketId): ?IrmUserEntitlement
            {
                $all = $this->findUserEntitlementsByTicketId($ticketId);
                return $all[0] ?? null;
            }
            public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void
            {
                if (isset($this->userEnts[$id])) {
                    $old = $this->userEnts[$id];
                    $this->userEnts[$id] = new IrmUserEntitlement(
                        id: $old->id, userId: $old->userId, entitlementId: $old->entitlementId,
                        assignmentType: $old->assignmentType, sourcePositionId: $old->sourcePositionId,
                        ticketId: $old->ticketId, status: $status, validFrom: $old->validFrom,
                        validUntil: $old->validUntil, lastCertifiedAt: $old->lastCertifiedAt,
                        lastCertifiedBy: $old->lastCertifiedBy, createdAt: $old->createdAt, updatedAt: $this->now,
                    );
                }
            }
            public function assignEntitlementToPosition(int $positionId, int $entitlementId): void
            {
                $this->posEnts[$positionId][] = $entitlementId;
                $this->posEnts[$positionId] = array_values(array_unique($this->posEnts[$positionId]));
            }
            public function addPositionEntitlement(int $positionId, int $entitlementId): bool
            {
                if (in_array($entitlementId, $this->posEnts[$positionId] ?? [], true)) {
                    return false;
                }
                $this->posEnts[$positionId][] = $entitlementId;
                return true;
            }
            public function certifyUserEntitlement(int $id, int $certifiedBy, DateTimeImmutable $certifiedAt): void {}
            public function insertQueueItem(
                int $userEntitlementId,
                IrmQueueAction $action,
                IrmQueueStatus $status = IrmQueueStatus::PENDING,
                ?int $requestedByUserId = null,
            ): int {
                $id = ++$this->qSeq;
                $this->queue[$id] = [
                    'id'                   => $id,
                    'user_entitlement_id'  => $userEntitlementId,
                    'action'               => $action,
                    'status'               => $status,
                    'requested_by_user_id' => $requestedByUserId,
                    'force_manual_ticket'  => false,
                    'manual_ticket_reason' => null,
                    'manual_ticket_id'     => null,
                    'error_message'        => null,
                ];
                return $id;
            }
            public function markQueueItemForceManualTicket(int $id, string $reason): void
            {
                if (isset($this->queue[$id])) {
                    $this->queue[$id]['force_manual_ticket'] = true;
                    $this->queue[$id]['manual_ticket_reason'] = $reason;
                }
            }
            public function findCampaignById(int $id): ?IrmCertificationCampaign { return $this->campaigns[$id] ?? null; }
            public function insertCertificationItemForPhase(
                int $campaignId,
                IrmCampaignPhase $reviewPhase,
                ?int $userEntitlementId = null,
                IrmDeltaStatus $deltaStatus = IrmDeltaStatus::CONFORM,
                ?int $snapshotItemId = null,
                ?string $targetUserIdentifier = null,
                ?string $targetEntitlementIdentifier = null,
                ?string $targetAccountName = null,
                ?int $userId = null,
                ?int $entitlementId = null,
                IrmDecision $decision = IrmDecision::PENDING,
                ?string $comment = null,
                ?int $decidedBy = null,
                ?DateTimeImmutable $decidedAt = null,
                bool $isAutoResolved = false,
                bool $isCapturedInReview = false,
            ): int {
                $id = ++$this->ciSeq;
                $this->certItems[$id] = new IrmCertificationItem(
                    id: $id, campaignId: $campaignId, userEntitlementId: $userEntitlementId,
                    decision: $decision, comment: $comment, decidedBy: $decidedBy, decidedAt: $decidedAt,
                    deltaStatus: $deltaStatus, userId: $userId, entitlementId: $entitlementId,
                    reviewPhase: $reviewPhase, isAutoResolved: $isAutoResolved, isCapturedInReview: $isCapturedInReview,
                );
                return $id;
            }
            public function findCertificationItemById(int $id): ?IrmCertificationItem { return $this->certItems[$id] ?? null; }
        };

        $auditLogger = new AuditLoggerService(new AuditLogRepository($pdo), $clock);
        $irmService = new IrmService(
            pdo:              $pdo,
            irmRepository:    $irmRepo,
            cmdbRepository:   $cmdbRepo,
            ticketRepository: $ticketRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
        );

        $scheduleService = new IrmCertificationScheduleService(
            pdo:                $pdo,
            scheduleRepository: new IrmCertificationScheduleRepository($pdo),
            irmRepository:      $irmRepo,
            cmdbRepository:     $cmdbRepo,
            userRepository:     $userRepo,
            auditLogger:        $auditLogger,
            clock:              $clock,
            irmService:         $irmService,
        );

        return [
            'pdo'             => $pdo,
            'clock'           => $clock,
            'settings'        => &$settings,
            'auditLogs'       => &$auditLogs,
            'users'           => &$users,
            'cis'             => &$cis,
            'irmRepo'         => $irmRepo,
            'cmdbRepo'        => $cmdbRepo,
            'ticketRepo'      => $ticketRepo,
            'userRepo'        => $userRepo,
            'auditLogger'     => $auditLogger,
            'irmService'      => $irmService,
            'scheduleService' => $scheduleService,
        ];
    }

    private function testGlobalSettingDefaultFailClosedAndAudit(): void
    {
        $h = $this->buildHarness(allowSelfGrant: false);
        /** @var IrmCertificationScheduleService $scheduleService */
        $scheduleService = $h['scheduleService'];
        /** @var IrmService $irmService */
        $irmService = $h['irmService'];

        $defaultSettings = $scheduleService->getGlobalSettings();
        $this->assertSame(false, $defaultSettings->allowBusinessOwnerSelfGrant, 'Default von allowBusinessOwnerSelfGrant ist strikt fail-closed (false)');
        $this->assertSame(false, $irmService->isBusinessOwnerSelfGrantAllowed(), 'IrmService::isBusinessOwnerSelfGrantAllowed() liefert standardmäßig false');

        $saved = $scheduleService->saveGlobalSettings(
            new CertificationScheduleSettingsDto(14, 14, 14, 3, true),
            actorUserId: 1,
        );
        $this->assertSame(true, $saved->allowBusinessOwnerSelfGrant, 'Aktivierte Selbstvergabe-Einstellung wird gespeichert');
        $this->assertSame(true, $irmService->isBusinessOwnerSelfGrantAllowed(), 'IrmService erkennt aktivierte Selbstvergabe-Einstellung sofort');

        $lastAudit = end($h['auditLogs']);
        $this->assertSame('irm_certification_schedule_settings_updated', $lastAudit['action'] ?? null, 'Einstellungsänderung wird auditiert');
        $this->assertSame(true, $lastAudit['new_values']['allow_business_owner_self_grant'] ?? null, 'Audit-Log dokumentiert allow_business_owner_self_grant = true');
    }

    private function testAccessRequestSelfGrantPolicySodAndForcedManualTicket(): void
    {
        // 1. Policy AUS (Default): Selbstvergabe durch Fachverantwortliche (Person & eigene Stelle) blockiert!
        $hOff = $this->buildHarness(allowSelfGrant: false);
        /** @var IrmService $irmOff */
        $irmOff = $hOff['irmService'];

        $blockedUserOff = false;
        try {
            $irmOff->requestEntitlement(new RequestEntitlementDto(
                requesterId: 2, targetUserId: 2, ciId: 100, entitlementId: 10,
                validityType: 'permanent', validUntil: null, justification: 'Eigenbedarf als Fachverantwortliche',
                recipientType: 'user', exceptionJustification: 'Sonderrecht für Wartung',
            ));
        } catch (AuthorizationException) {
            $blockedUserOff = true;
        }
        $this->assert($blockedUserOff, 'Policy AUS blockiert Selbstvergabe-Antrag (Einzelperson) durch Fachverantwortliche');

        $blockedPosOff = false;
        try {
            $irmOff->requestEntitlement(new RequestEntitlementDto(
                requesterId: 2, targetUserId: null, ciId: 100, entitlementId: 10,
                validityType: 'permanent', validUntil: null, justification: 'Sollkonzept eigene Stelle',
                targetPositionId: 10, recipientType: 'position',
            ));
        } catch (AuthorizationException) {
            $blockedPosOff = true;
        }
        $this->assert($blockedPosOff, 'Policy AUS blockiert Selbstvergabe-Antrag (eigene Stelle) durch Fachverantwortliche');

        // Auch positionsbasierter Business Owner (CI 103) wird bei Policy AUS erkannt und blockiert
        $blockedPosBoOff = false;
        try {
            $irmOff->requestEntitlement(new RequestEntitlementDto(
                requesterId: 2, targetUserId: 2, ciId: 103, entitlementId: 14,
                validityType: 'permanent', validUntil: null, justification: 'Positionsbasierter BO Selbstantrag',
                recipientType: 'user', exceptionJustification: 'Sonderrecht HR',
            ));
        } catch (AuthorizationException) {
            $blockedPosBoOff = true;
        }
        $this->assert($blockedPosBoOff, 'Policy AUS erkennt auch stellenbasierten Fachverantwortlichen (business_owner_position_id)');

        // 2. Policy EIN: SoD-Leitplanken (fehlender AM, personenidentischer AM, 4AP-ServiceAnker-Rolle)
        $hOn = $this->buildHarness(allowSelfGrant: true);
        /** @var IrmService $irmOn */
        $irmOn = $hOn['irmService'];

        $blockedNoAm = false;
        try {
            $irmOn->requestEntitlement(new RequestEntitlementDto(
                requesterId: 2, targetUserId: 2, ciId: 101, entitlementId: 12,
                validityType: 'permanent', validUntil: null, justification: 'Kein AM konfiguriert',
                recipientType: 'user', exceptionJustification: 'Test ohne AM',
            ));
        } catch (ValidationException) {
            $blockedNoAm = true;
        }
        $this->assert($blockedNoAm, 'Policy EIN blockiert Selbstvergabe, wenn am CI kein Berechtigungsmanager hinterlegt ist');

        $blockedSameAm = false;
        try {
            $irmOn->requestEntitlement(new RequestEntitlementDto(
                requesterId: 2, targetUserId: 2, ciId: 102, entitlementId: 13,
                validityType: 'permanent', validUntil: null, justification: 'BO = AM',
                recipientType: 'user', exceptionJustification: 'SoD Verstoß',
            ));
        } catch (AuthorizationException) {
            $blockedSameAm = true;
        }
        $this->assert($blockedSameAm, 'Policy EIN blockiert Selbstvergabe bei Personenidentität Fachverantwortlicher = Berechtigungsmanager');

        $blocked4ap = false;
        try {
            $irmOn->requestEntitlement(new RequestEntitlementDto(
                requesterId: 2, targetUserId: 2, ciId: 100, entitlementId: 11,
                validityType: 'permanent', validUntil: null, justification: 'Versuch Admin-Rolle',
                recipientType: 'user', exceptionJustification: 'Darf nie durchgehen',
            ));
        } catch (AuthorizationException) {
            $blocked4ap = true;
        }
        $this->assert($blocked4ap, 'Policy EIN schließt 4AP-ServiceAnker-Rollen (role:admin) strikt von der Selbstvergabe aus');

        // 3. Policy EIN + personenverschiedener Berechtigungsmanager (Bob=3 auf CI 100):
        //    Antrag erfolgreich, nur Stufe 1 (Vorgesetzte Carol), Ticket trägt force_manual_ticket = true,
        //    und onTicketApproved() markiert den Queue-Job mit force_manual_ticket = true!
        $resUser = $irmOn->requestEntitlement(new RequestEntitlementDto(
            requesterId: 2, targetUserId: 2, ciId: 100, entitlementId: 10,
            validityType: 'permanent', validUntil: null, justification: 'Regulärer Fachbedarf',
            recipientType: 'user', exceptionJustification: 'Prüfung Monatsabschluss',
        ));
        $this->assertSame(true, $resUser['business_owner_self_grant'] ?? false, 'Rückgabe markiert business_owner_self_grant');
        $this->assertSame(true, $resUser['force_manual_ticket'] ?? false, 'Rückgabe markiert force_manual_ticket');

        $tid = (int) $resUser['ticket_id'];
        $ticketApprovals = array_values(array_filter(
            $hOn['cmdbRepo']->approvals,
            static fn(array $a): bool => $a['ticket_id'] === $tid
        ));
        $this->assertSame(1, count($ticketApprovals), 'Bei zugelassener BO-Selbstvergabe wird nur Stufe 1 (Vorgesetzter) angelegt, keine blockierte Stufe 2 (BO)');
        $this->assertSame(1, $ticketApprovals[0]['step_number'], 'Angelegter Genehmigungsschritt ist Stufe 1');
        $this->assertSame(4, $ticketApprovals[0]['approver_id'], 'Stufe 1 geht an die disziplinarische Vorgesetzte Carol (User 4)');

        $ticketCf = $hOn['ticketRepo']->tickets[$tid]['custom_fields'];
        $this->assertSame(true, $ticketCf['force_manual_ticket'] ?? false, 'Antragsticket speichert force_manual_ticket = true');
        $this->assertSame(3, $ticketCf['forced_access_manager_id'] ?? null, 'Antragsticket referenziert den personenverschiedenen Berechtigungsmanager Bob (3)');

        $irmOn->onTicketApproved($tid);
        $this->assertSame(1, count($hOn['irmRepo']->queue), 'onTicketApproved legt genau 1 Queue-Job an');
        $qJob = reset($hOn['irmRepo']->queue);
        $this->assertSame(true, $qJob['force_manual_ticket'], 'onTicketApproved markiert Queue-Job mit force_manual_ticket = true');
        $this->assertSame('business_owner_self_grant', $qJob['manual_ticket_reason'], 'Queue-Job trägt manual_ticket_reason = business_owner_self_grant');

        // 4. Auch für eigene Position (Pos 10 auf CI 103 mit stellenbasiertem BO=Pos10 & AM=Pos30/Bob)
        $resPos = $irmOn->requestEntitlement(new RequestEntitlementDto(
            requesterId: 2, targetUserId: null, ciId: 103, entitlementId: 14,
            validityType: 'permanent', validUntil: null, justification: 'Stellenbedarf HR Suite',
            targetPositionId: 10, recipientType: 'position',
        ));
        $this->assertSame(true, $resPos['force_manual_ticket'] ?? false, 'Positions-Selbstvergabe mit stellenbasiertem BO/AM erzwingt manuellen Auftrag');
        $irmOn->onTicketApproved((int) $resPos['ticket_id']);
        $forcedCount = 0;
        foreach ($hOn['irmRepo']->queue as $q) {
            if ($q['force_manual_ticket'] === true) {
                $forcedCount++;
            }
        }
        $this->assert($forcedCount >= 3, 'Alle durch die Positions-Selbstvergabe ausgelösten Queue-Jobs tragen force_manual_ticket = true');
    }

    private function testSollSollCaptureDocumentOnlyAndProvisionSelfGrant(): void
    {
        // 1. Policy AUS: document_only für sich selbst UND eigene Stelle ist STETS zulässig (vollständiges Sollkonzept)!
        $hOff = $this->buildHarness(allowSelfGrant: false);
        /** @var IrmService $irmOff */
        $irmOff = $hOff['irmService'];
        $campId = 700;
        $hOff['irmRepo']->campaigns[$campId] = new IrmCertificationCampaign(
            id: $campId, name: 'Soll-Soll ERP 2027', ciId: 100, reviewerId: 2,
            deadline: '2027-02-01', status: IrmCampaignStatus::ACTIVE,
            createdAt: $this->now,
            campaignType: IrmCampaignType::SOLL_SOLL, currentPhase: IrmCampaignPhase::SOLL_SOLL,
        );

        // 1a. Einzelperson = Reviewer (Alice=2) im Modus document_only -> ZULÄSSIG!
        $resSelfDoc = $irmOff->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
            campaignId: $campId, reviewerId: 2, recipientType: 'user',
            entitlementId: 10, provisionMode: IrmSollCaptureProvisionMode::DOCUMENT_ONLY,
            justification: 'Bestehendes ERP-Recht für vollständiges Sollkonzept nachdokumentiert',
            targetUserId: 2,
        ));
        $this->assertSame(1, $resSelfDoc['created_items'], 'Soll-Soll document_only für sich selbst erstellt 1 bestätigten Eintrag');
        $this->assertSame(0, $resSelfDoc['queued_grants'], 'document_only erzeugt 0 Provisionierungs-Jobs');
        $this->assertSame(true, $resSelfDoc['is_self_capture'], 'Rückgabe kennzeichnet is_self_capture = true');
        $this->assertSame(0, count($hOff['irmRepo']->queue), 'Queue bleibt bei document_only leer');

        // 1b. Eigene aktive Stelle (Pos 10, besetzt von Alice=2 & Dave=5) im Modus document_only auf CI 103 -> ZULÄSSIG inkl. eigenem Entitlement!
        $campPosId = 701;
        $hOff['irmRepo']->campaigns[$campPosId] = new IrmCertificationCampaign(
            id: $campPosId, name: 'Soll-Soll HR 2027', ciId: 103, reviewerId: 2,
            deadline: '2027-02-01', status: IrmCampaignStatus::ACTIVE,
            createdAt: $this->now,
            campaignType: IrmCampaignType::SOLL_SOLL, currentPhase: IrmCampaignPhase::SOLL_SOLL,
        );
        $resPosDoc = $irmOff->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
            campaignId: $campPosId, reviewerId: 2, recipientType: 'position',
            entitlementId: 14, provisionMode: IrmSollCaptureProvisionMode::DOCUMENT_ONLY,
            justification: 'Stellen-Sollkonzept vollständig inkl. eigener Stelle dokumentiert',
            targetPositionId: 10, actorPermissions: ['irm.positions.manage'], actorRoleSlug: 'teamlead',
        ));
        $this->assertSame(true, $resPosDoc['added_position_blueprint'], 'Stellen-Sollkonzept wird bei document_only für eigene Stelle ergänzt');
        $this->assertSame(2, $resPosDoc['created_items'], 'Beide Stelleninhaber (inkl. Reviewer Alice=2 und Dave=5) werden im Sollkonzept erfasst');
        $this->assertSame(0, $resPosDoc['queued_grants'], 'Keine Queue-Jobs im document_only-Modus');
        $this->assertSame(true, $resPosDoc['is_self_capture'], 'Position-Selbst-Nacherfassung markiert is_self_capture = true');

        // 1c. Reguläre Selbst-Rezertifizierung eines bestehenden Review-Items bleibt STRIKT blockiert (4AP)!
        $selfItemId = null;
        foreach ($hOff['irmRepo']->certItems as $cid => $item) {
            if ($item->campaignId === $campPosId && $item->userId === 2) {
                $selfItemId = $cid;
                break;
            }
        }
        $this->assert($selfItemId !== null, 'Nacherfasstes Review-Item für Alice vorhanden');
        $selfReviewBlocked = false;
        try {
            $irmOff->decideCertificationItem(new DecideCertificationItemDto(
                campaignId: $campPosId, itemId: (int) $selfItemId, reviewerId: 2, decision: IrmDecision::CONFIRMED, comment: 'Selbstbestätigung',
            ));
        } catch (AuthorizationException) {
            $selfReviewBlocked = true;
        }
        $this->assert($selfReviewBlocked, 'Reguläre Selbst-Rezertifizierung über decideCertificationItem bleibt trotz F-133 strikt blockiert');

        // 2. Policy AUS: PROVISION für sich selbst / eigene Stelle ist blockiert!
        $selfProvOffBlocked = false;
        try {
            $irmOff->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId: $campId, reviewerId: 2, recipientType: 'user',
                entitlementId: 10, provisionMode: IrmSollCaptureProvisionMode::PROVISION,
                justification: 'Versuch Neu-Bereitstellung bei Policy AUS',
                targetUserId: 2, actorPermissions: ['irm.entitlements.manage'], actorRoleSlug: 'teamlead',
            ));
        } catch (AuthorizationException) {
            $selfProvOffBlocked = true;
        }
        $this->assert($selfProvOffBlocked, 'Policy AUS blockiert Soll-Soll PROVISION für eigene Person');

        // 3. Policy EIN: PROVISION für sich selbst / eigene Stelle erzwingt force_manual_ticket = true (und blockiert 4AP & SoD-Konflikte)
        $hOn = $this->buildHarness(allowSelfGrant: true);
        /** @var IrmService $irmOn */
        $irmOn = $hOn['irmService'];
        $hOn['irmRepo']->campaigns[710] = new IrmCertificationCampaign(
            id: 710, name: 'Soll-Soll ERP ON', ciId: 100, reviewerId: 2,
            deadline: '2027-02-01', status: IrmCampaignStatus::ACTIVE,
            createdAt: $this->now,
            campaignType: IrmCampaignType::SOLL_SOLL, currentPhase: IrmCampaignPhase::SOLL_SOLL,
        );
        $hOn['irmRepo']->campaigns[711] = new IrmCertificationCampaign(
            id: 711, name: 'Soll-Soll Same AM', ciId: 102, reviewerId: 2,
            deadline: '2027-02-01', status: IrmCampaignStatus::ACTIVE,
            createdAt: $this->now,
            campaignType: IrmCampaignType::SOLL_SOLL, currentPhase: IrmCampaignPhase::SOLL_SOLL,
        );

        // 3a. 4AP-ServiceAnker-Rolle im PROVISION-Modus blockiert
        $selfProv4apBlocked = false;
        try {
            $irmOn->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId: 710, reviewerId: 2, recipientType: 'user',
                entitlementId: 11, provisionMode: IrmSollCaptureProvisionMode::PROVISION,
                justification: 'Admin-Rolle per Soll-Soll',
                targetUserId: 2, actorPermissions: ['irm.admin'], actorRoleSlug: 'admin',
            ));
        } catch (AuthorizationException) {
            $selfProv4apBlocked = true;
        }
        $this->assert($selfProv4apBlocked, 'Soll-Soll PROVISION blockiert 4AP-ServiceAnker-Rollen auch bei aktivierter Selbstvergabe');

        // 3b. Personenidentischer Berechtigungsmanager blockiert
        $selfProvSameAmBlocked = false;
        try {
            $irmOn->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
                campaignId: 711, reviewerId: 2, recipientType: 'user',
                entitlementId: 13, provisionMode: IrmSollCaptureProvisionMode::PROVISION,
                justification: 'SoD Konflikt im Soll-Soll',
                targetUserId: 2, actorPermissions: ['irm.entitlements.manage'], actorRoleSlug: 'teamlead',
            ));
        } catch (AuthorizationException) {
            $selfProvSameAmBlocked = true;
        }
        $this->assert($selfProvSameAmBlocked, 'Soll-Soll PROVISION blockiert bei Personenidentität BO = AM');

        // 3c. Personenverschiedener AM (Bob=3 auf CI 100) -> erlaubt & setzt force_manual_ticket = true!
        $resSelfProv = $irmOn->captureSollEntitlementInCampaign(new CaptureSollEntitlementDto(
            campaignId: 710, reviewerId: 2, recipientType: 'user',
            entitlementId: 10, provisionMode: IrmSollCaptureProvisionMode::PROVISION,
            justification: 'Bereitstellung mit manuellem Auftrag an Berechtigungsmanager',
            targetUserId: 2, actorPermissions: ['irm.entitlements.manage'], actorRoleSlug: 'teamlead',
        ));
        $this->assertSame(1, $resSelfProv['queued_grants'], 'Soll-Soll PROVISION erzeugt 1 Queue-Job');
        $this->assertSame(1, $resSelfProv['forced_manual_tickets'], 'Soll-Soll PROVISION zählt 1 erzwungenen manuellen Auftrag');
        $qItem = reset($hOn['irmRepo']->queue);
        $this->assertSame(true, $qItem['force_manual_ticket'], 'Queue-Job aus Soll-Soll Selbst-PROVISION hat force_manual_ticket = true');
        $this->assertSame('business_owner_self_grant', $qItem['manual_ticket_reason'], 'Queue-Job trägt Grund business_owner_self_grant');
    }

    private function testProvisioningWorkerEnforcesManualTicketAndSod(): void
    {
        $h = $this->buildHarness(allowSelfGrant: true);
        $now = $this->now;
        $clock = $h['clock'];
        $pdo = $h['pdo'];
        $ticketRepo = $h['ticketRepo'];
        $cmdbRepo = $h['cmdbRepo'];
        $auditLogger = $h['auditLogger'];

        // LDAP-Mock darf bei force_manual_ticket = true NIEMALS aufgerufen werden!
        $ldapCalls = 0;
        $ldapMock = new class($ldapCalls) implements LdapClientInterface {
            public function __construct(private int &$calls) {}
            public function testConnection(\App\DTOs\TestLdapConnectionDto $dto): array { return ['success' => true, 'message' => 'ok']; }
            public function testBind(\App\DTOs\TestLdapBindDto $dto): array { return ['success' => true, 'message' => 'ok']; }
            public function authenticate(\App\Models\LdapConfig $config, string $username, string $password): bool { return false; }
            public function findUserByUsername(\App\Models\LdapConfig $config, string $username): ?\App\Models\LdapUserRecord { return null; }
            public function searchUsers(\App\Models\LdapConfig $config, ?string $customFilter = null, array $attributes = []): array { return []; }
            public function searchGroups(\App\Models\LdapConfig $config, ?string $filter = null): array { return []; }
            public function addMemberToGroup(\App\Models\LdapConfig $config, string $groupDn, string $userDn): bool { $this->calls++; return true; }
            public function removeMemberFromGroup(\App\Models\LdapConfig $config, string $groupDn, string $userDn): bool { $this->calls++; return true; }
        };

        $queueItemsToProcess = [
            // Job 1: LDAP_GROUP entitlement, force_manual_ticket = true, requestedBy=Alice(2), target=Alice(2), AM=Bob(3) -> MUSS manuelles Ticket an Bob(3) erzeugen, KEIN LDAP!
            new IrmProvisioningQueueItem(
                id: 901, userEntitlementId: 101, action: IrmQueueAction::GRANT, status: IrmQueueStatus::PENDING,
                attempts: 0, errorMessage: null, scheduledAt: $now, processedAt: null, createdAt: $now,
                userId: 2, userName: 'Alice Fachverantwortliche', userEmail: 'bo_alice@example.test',
                userLdapDn: 'CN=Alice,DC=example,DC=test', entitlementName: 'ERP Buchung',
                entitlementIdentifier: 'ERP_BOOK', provisioningType: IrmProvisioningType::LDAP_GROUP,
                provisioningTarget: 'CN=ERP_BOOK,DC=example,DC=test', ciId: 100, ciName: 'ERP Finanzen',
                accessManagerId: 3, accessManagerPositionId: null, requestedByUserId: 2,
                forceManualTicket: true, manualTicketReason: 'business_owner_self_grant',
            ),
            // Job 2: force_manual_ticket = true, aber AM = Alice(2) (= requestedBy & userId) -> Fail-Closed FAILED, KEIN Ticket!
            new IrmProvisioningQueueItem(
                id: 902, userEntitlementId: 102, action: IrmQueueAction::GRANT, status: IrmQueueStatus::PENDING,
                attempts: 0, errorMessage: null, scheduledAt: $now, processedAt: null, createdAt: $now,
                userId: 2, userName: 'Alice Fachverantwortliche', userEmail: 'bo_alice@example.test',
                userLdapDn: null, entitlementName: 'App Admin', entitlementIdentifier: 'APP_A',
                provisioningType: IrmProvisioningType::WEBHOOK, provisioningTarget: 'app_a',
                ciId: 102, ciName: 'Eigenbau App', accessManagerId: 2, accessManagerPositionId: null,
                requestedByUserId: 2, forceManualTicket: true, manualTicketReason: 'business_owner_self_grant',
            ),
            // Job 3: force_manual_ticket = true, aber AM = User 6 (DEAKTIVIERT!) -> Fail-Closed FAILED, KEIN Ticket!
            new IrmProvisioningQueueItem(
                id: 903, userEntitlementId: 103, action: IrmQueueAction::GRANT, status: IrmQueueStatus::PENDING,
                attempts: 0, errorMessage: null, scheduledAt: $now, processedAt: null, createdAt: $now,
                userId: 2, userName: 'Alice Fachverantwortliche', userEmail: 'bo_alice@example.test',
                userLdapDn: null, entitlementName: 'Legacy Write', entitlementIdentifier: 'LEG_W',
                provisioningType: IrmProvisioningType::INTERNAL_SERVICEANKER, provisioningTarget: 'group:ops',
                ciId: 101, ciName: 'Legacy Tool', accessManagerId: 6, accessManagerPositionId: null,
                requestedByUserId: 2, forceManualTicket: true, manualTicketReason: 'business_owner_self_grant',
            ),
        ];

        $workerRepo = new class($pdo, $queueItemsToProcess, $now) extends IrmRepository {
            /** @var list<IrmProvisioningQueueItem> */
            public array $pending;
            /** @var array<int, array<string, mixed>> */
            public array $statusUpdates = [];
            /** @var array<int, int> */
            public array $linkedTickets = [];
            private DateTimeImmutable $now;

            public function __construct(PDO $pdo, array $pending, DateTimeImmutable $now)
            {
                parent::__construct($pdo);
                $this->pending = $pending;
                $this->now = $now;
            }

            public function findStaleProcessingQueueItems(DateTimeImmutable $cutoffUtc, int $limit = 50): array { return []; }
            public function findPendingQueueItems(int $limit = 50): array { return $this->pending; }
            public function claimQueueItemForProcessing(int $id, ?DateTimeImmutable $nowUtc = null): bool { return true; }
            public function findUserEntitlementById(int $id): ?IrmUserEntitlement
            {
                return new IrmUserEntitlement(
                    id: $id, userId: 2, entitlementId: 10, assignmentType: IrmAssignmentType::DIRECT_EXCEPTION,
                    sourcePositionId: null, ticketId: null, status: IrmEntitlementStatus::PENDING_PROVISIONING,
                    validFrom: '2027-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
                    createdAt: $this->now, updatedAt: $this->now,
                );
            }
            public function updateQueueItemStatus(int $id, IrmQueueStatus $status, int $attempts, ?string $errorMessage = null, ?DateTimeImmutable $processedAt = null): void
            {
                $this->statusUpdates[$id] = ['status' => $status, 'attempts' => $attempts, 'error' => $errorMessage];
            }
            public function linkManualTicketToQueueItem(int $id, int $ticketId): void { $this->linkedTickets[$id] = $ticketId; }
            public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void {}
        };

        $provService = new IrmProvisioningService(
            pdo:              $pdo,
            irmRepository:    $workerRepo,
            ticketRepository: $ticketRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
            ldapClient:       $ldapMock,
            cmdbRepository:   $cmdbRepo,
        );

        $counts = $provService->processBatch(10);

        $this->assertSame(0, $ldapCalls, 'LDAP-Konnektor wird bei force_manual_ticket = true NIEMALS ausgeführt');
        $this->assertSame(1, $counts['granted'], 'Genau 1 gültiger Selbstvergabe-Job erfolgreich als manueller Auftrag verbucht');
        $this->assertSame(1, $counts['manual_tickets'], 'Genau 1 manueller Auftrag an den Berechtigungsmanager erzeugt');
        $this->assertSame(2, $counts['failed'], 'Beide SoD-Verletzungen (AM = BO und AM inaktiv) scheitern fail-closed');

        // Prüfe erzeugtes Ticket für Job 901
        $this->assert(isset($workerRepo->linkedTickets[901]), 'Job 901 verknüpft erzeugtes manuelles Ticket');
        $manualTid = $workerRepo->linkedTickets[901];
        $manualTicket = $ticketRepo->tickets[$manualTid];
        $this->assertSame(3, $manualTicket['assigned_agent_id'], 'Manueller Auftrag ist zwingend dem personenverschiedenen Berechtigungsmanager Bob (3) zugewiesen');
        $this->assert(str_contains($manualTicket['title'], 'Selbstvergabe Fachverantwortlicher'), 'Ticket-Titel kennzeichnet Selbstvergabe Fachverantwortlicher eindeutig');
        $this->assertSame(true, $manualTicket['custom_fields']['forced_manual_self_grant'] ?? false, 'Ticket-Metadaten markieren forced_manual_self_grant = true');
        $this->assertSame('ldap_group', $manualTicket['custom_fields']['original_provisioning_type'] ?? null, 'Ticket-Metadaten dokumentieren umgangenen Konnektor-Typ ldap_group');

        // Prüfe Fail-Closed-Abbruch für Jobs 902 & 903
        $this->assertSame(IrmQueueStatus::FAILED, $workerRepo->statusUpdates[902]['status'] ?? null, 'Job 902 (AM = BO) auf FAILED gesetzt');
        $this->assertSame(IrmQueueStatus::FAILED, $workerRepo->statusUpdates[903]['status'] ?? null, 'Job 903 (AM inaktiv) auf FAILED gesetzt');
        $this->assert(!isset($workerRepo->linkedTickets[902]) && !isset($workerRepo->linkedTickets[903]), 'Bei SoD-Blockade werden keine manuellen Tickets erzeugt');

        $sodAudits = array_filter($h['auditLogs'], static fn(array $a): bool => ($a['action'] ?? '') === 'irm_provisioning_sod_blocked');
        $this->assertSame(2, count($sodAudits), 'Beide SoD-Blockaden im Worker werden als irm_provisioning_sod_blocked auditiert');
    }

    private function testMigrationsViewsAndJsI18nInvariants(): void
    {
        $root = dirname(__DIR__, 2);

        foreach ([
            'database/migrations/110_add_irm_queue_force_manual_ticket.sql',
            'database/migrations/mysql/110_add_irm_queue_force_manual_ticket.sql',
            'database/migrations/pgsql/110_add_irm_queue_force_manual_ticket.sql',
            'database/migrations/sqlsrv/110_add_irm_queue_force_manual_ticket.sql',
        ] as $migRel) {
            $path = $root . '/' . $migRel;
            $this->assert(is_file($path), "Migration existiert: {$migRel}");
            $sql = (string) file_get_contents($path);
            $this->assert(str_contains($sql, 'force_manual_ticket') && str_contains($sql, 'manual_ticket_reason'), "Migration enthält beide Spalten: {$migRel}");
        }

        $certIndex = (string) file_get_contents($root . '/views/irm/certification_index.php');
        $this->assert(str_contains($certIndex, 'name="allow_business_owner_self_grant"'), 'certification_index.php enthält zentrale Governance-Checkbox');
        $posSchedulesIf = strpos($certIndex, "if (\$activeTab === 'schedules' && \$canViewSchedules)");
        $posGlobalBtn = strpos($certIndex, 'data-modal-open="modal-irm-schedule-settings"');
        $posGlobalModal = strpos($certIndex, 'id="modal-irm-schedule-settings"');
        $posElseCampaigns = strpos($certIndex, '<?php else: ?>');
        $this->assert(
            $posSchedulesIf !== false && $posGlobalBtn !== false && $posGlobalModal !== false && $posElseCampaigns !== false
            && $posGlobalBtn < $posSchedulesIf
            && $posGlobalModal > $posElseCampaigns,
            'Button und Modal "Globale Vorgaben" sind auf beiden Tabs (/irm/certification & ?tab=schedules) verfügbar'
        );

        $certShow = (string) file_get_contents($root . '/views/irm/certification_show.php');
        $this->assert(!str_contains($certShow, 'if ($u->id === $currentUserId) { continue; }'), 'certification_show.php erlaubt Selbstauswahl im Soll-Soll-Nacherfassungsmodal');
        $this->assert(str_contains($certShow, 'id="capture-soll-self-notice"'), 'certification_show.php enthält Live-Hinweisbox für Selbst-Nacherfassung');

        $reqView = (string) file_get_contents($root . '/views/irm/request_index.php');
        $this->assert(str_contains($reqView, 'id="irm-self-grant-notice"') && str_contains($reqView, 'data-bo-ci-meta='), 'request_index.php enthält Live-Hinweisbox und BO-Metadaten');

        $queueView = (string) file_get_contents($root . '/views/irm/queue_index.php');
        $this->assert(str_contains($queueView, '$item->forceManualTicket') && str_contains($queueView, 'irm.self_grant.queue_forced_manual_badge'), 'queue_index.php zeigt Badge für erzwungenen manuellen Auftrag');

        // Alle neuen t('irm.self_grant_*') / t('irm.soll_self_capture_*') Keys in irm.js existieren in lang/{de,en}/js.php
        $irmJs = (string) file_get_contents($root . '/public/assets/js/modules/irm.js');
        $jsDe = require $root . '/lang/de/js.php';
        $jsEn = require $root . '/lang/en/js.php';
        preg_match_all("/\bt\(\s*'(irm\.(?:self_grant_|soll_self_capture_)[^']+)'/", $irmJs, $m);
        $usedKeys = array_values(array_unique($m[1] ?? []));
        $this->assertSame(7, count($usedKeys), 'irm.js referenziert alle 7 neuen F-133-JS-i18n-Schlüssel');
        foreach ($usedKeys as $dotKey) {
            $parts = explode('.', $dotKey);
            $valDe = $jsDe;
            $valEn = $jsEn;
            foreach ($parts as $p) {
                $valDe = is_array($valDe) && array_key_exists($p, $valDe) ? $valDe[$p] : null;
                $valEn = is_array($valEn) && array_key_exists($p, $valEn) ? $valEn[$p] : null;
            }
            $this->assert(is_string($valDe) && $valDe !== '', "JS-Key '{$dotKey}' existiert in lang/de/js.php");
            $this->assert(is_string($valEn) && $valEn !== '', "JS-Key '{$dotKey}' existiert in lang/en/js.php");
        }
    }
}
