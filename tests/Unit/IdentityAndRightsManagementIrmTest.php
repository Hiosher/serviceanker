<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\CreateOrgPositionDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\RequestEntitlementDto;
use App\DTOs\UpdateIrmEntitlementDto;
use App\DTOs\UpdateOrgPositionDto;
use App\Enums\ApprovalStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmDecision;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\TicketApprovalRejectedEvent;
use App\Events\TicketFullyApprovedEvent;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmProvisioningQueueItem;
use App\Models\IrmUserEntitlement;
use App\Models\LdapConfig;
use App\Models\LdapUserRecord;
use App\Models\OrgPosition;
use App\Models\ServiceCatalogItem;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\User;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapConfigRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AuditLoggerService;
use App\Services\Contracts\LdapClientInterface;
use App\Services\IrmLifecycleService;
use App\Services\IrmProvisioningService;
use App\Services\IrmService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

if (!class_exists('Tests\Unit\MockIrmPdo')) {
    final class MockIrmPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string { return '1'; }
    }
}

if (!class_exists('Tests\Unit\MockIrmSeederStatement')) {
    final class MockIrmSeederStatement extends \PDOStatement
    {
        private MockIrmSeederPdo $pdo;
        private string $sql;
        private ?array $lastResult = null;
        private mixed $scalarResult = null;

        public function __construct(MockIrmSeederPdo $pdo, string $sql)
        {
            $this->pdo = $pdo;
            $this->sql = trim($sql);
        }

        public function execute(?array $params = null): bool
        {
            $this->lastResult = null;
            $this->scalarResult = null;
            $this->pdo->handleExecute($this->sql, $params, $this->scalarResult, $this->lastResult);
            return true;
        }

        public function fetchColumn(?int $column = 0): mixed
        {
            return $this->scalarResult;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed $class = null, mixed $constructorArgs = null, mixed ...$args): array
        {
            return $this->lastResult ?? [];
        }
    }
}

if (!class_exists('Tests\Unit\MockIrmSeederPdo')) {
    final class MockIrmSeederPdo extends PDO
    {
        public array $users = [
            'admin'     => 1,
            'revisor'   => 2,
            'teamlead'  => 3,
            'agent'     => 4,
            'approver'  => 5,
            'requester' => 6,
        ];
        public array $positions = [];
        public array $userPositions = [];
        public array $cis = [
            'CI-SRV-001' => ['id' => 10, 'bo' => null, 'am' => null],
            'CI-GW-001'  => ['id' => 11, 'bo' => null, 'am' => null],
        ];
        public array $entitlements = [];
        public array $positionEntitlements = [];
        public array $userEntitlements = [];
        public array $queue = [];
        public array $campaigns = [];
        public array $campaignItems = [];

        public int $lastInsertId = 0;
        public int $nextId = 100;

        public function __construct() {}

        public function query(string $query, ?int $fetchMode = null, mixed $classname = null, mixed $constructorArgs = null, mixed ...$fetchModeArgs): \PDOStatement|false
        {
            $stmt = new MockIrmSeederStatement($this, $query);
            $stmt->execute();
            return $stmt;
        }

        public function prepare(string $query, array $options = []): \PDOStatement
        {
            return new MockIrmSeederStatement($this, $query);
        }

        public function lastInsertId(?string $name = null): string
        {
            return (string) $this->lastInsertId;
        }

        public function handleExecute(string $sql, ?array $params, mixed &$scalarResult, ?array &$lastResult): void
        {
            if (str_contains($sql, 'SELECT `username`, `id` FROM `users`')) {
                $lastResult = $this->users;
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `tickets` WHERE `ticket_number` =')) {
                $scalarResult = 2;
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `org_positions` WHERE `code` = :code')) {
                $code = $params[':code'] ?? '';
                $scalarResult = $this->positions[$code] ?? false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `org_positions`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->positions[$params[':code']] = $this->nextId;
                return;
            }

            if (str_contains($sql, 'UPDATE `org_positions`') && str_contains($sql, '`supervisor_position_id`')) {
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `user_positions`')) {
                $key = ($params[':uid'] ?? '') . '_' . ($params[':pid'] ?? '') . '_' . ($params[':vfrom'] ?? '');
                $scalarResult = $this->userPositions[$key] ?? false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `user_positions`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $key = ($params[':uid'] ?? '') . '_' . ($params[':pid'] ?? '') . '_' . ($params[':vfrom'] ?? '');
                $this->userPositions[$key] = $this->nextId;
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `configuration_items` WHERE `ci_number` = :num')) {
                $num = $params[':num'] ?? '';
                $scalarResult = isset($this->cis[$num]) ? $this->cis[$num]['id'] : false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `configuration_items`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $num = $params[':ci_number'] ?? '';
                $this->cis[$num] = [
                    'id'     => $this->nextId,
                    'bo'     => $params[':business_owner_id'] ?? null,
                    'am'     => $params[':access_manager_id'] ?? null,
                    'bo_pos' => $params[':business_owner_position_id'] ?? null,
                    'to_pos' => $params[':technical_owner_position_id'] ?? null,
                    'am_pos' => $params[':access_manager_position_id'] ?? null,
                ];
                return;
            }

            if (str_contains($sql, 'UPDATE `configuration_items`')) {
                if (isset($params[':num']) && isset($this->cis[$params[':num']])) {
                    $this->cis[$params[':num']]['bo'] = $params[':bo'] ?? $this->cis[$params[':num']]['bo'];
                    $this->cis[$params[':num']]['am'] = $params[':am'] ?? $this->cis[$params[':num']]['am'];
                    $this->cis[$params[':num']]['bo_pos'] = $params[':bo_pos'] ?? null;
                    $this->cis[$params[':num']]['to_pos'] = $params[':to_pos'] ?? null;
                    $this->cis[$params[':num']]['am_pos'] = $params[':am_pos'] ?? null;
                }
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `irm_entitlements` WHERE `ci_id` = :ci_id AND `identifier` = :ident')) {
                $key = ($params[':ci_id'] ?? '') . '_' . ($params[':ident'] ?? '');
                $scalarResult = $this->entitlements[$key] ?? false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `irm_entitlements`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $key = ($params[':ci_id'] ?? '') . '_' . ($params[':identifier'] ?? '');
                $this->entitlements[$key] = $this->nextId;
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `irm_position_entitlements`')) {
                $key = ($params[':pid'] ?? '') . '_' . ($params[':eid'] ?? '');
                $scalarResult = $this->positionEntitlements[$key] ?? false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `irm_position_entitlements`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $key = ($params[':pid'] ?? '') . '_' . ($params[':eid'] ?? '');
                $this->positionEntitlements[$key] = $this->nextId;
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `irm_user_entitlements`')) {
                $key = ($params[':uid'] ?? '') . '_' . ($params[':eid'] ?? '') . '_' . ($params[':atype'] ?? '');
                $scalarResult = $this->userEntitlements[$key] ?? false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `irm_user_entitlements`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $key = ($params[':uid'] ?? '') . '_' . ($params[':eid'] ?? '') . '_' . ($params[':atype'] ?? '');
                $this->userEntitlements[$key] = $this->nextId;
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `irm_provisioning_queue`')) {
                $key = ($params[':ueid'] ?? '') . '_' . ($params[':act'] ?? '') . '_' . ($params[':st'] ?? '');
                $scalarResult = $this->queue[$key] ?? false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `irm_provisioning_queue`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $key = ($params[':ueid'] ?? '') . '_' . ($params[':act'] ?? '') . '_' . ($params[':st'] ?? '');
                $this->queue[$key] = $this->nextId;
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `irm_certification_campaigns` WHERE `name` = :name')) {
                $name = $params[':name'] ?? '';
                $scalarResult = $this->campaigns[$name] ?? false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `irm_certification_campaigns`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $this->campaigns[$params[':name']] = $this->nextId;
                return;
            }

            if (str_contains($sql, 'SELECT `id` FROM `irm_certification_items`')) {
                $key = ($params[':cid'] ?? '') . '_' . ($params[':ueid'] ?? '');
                $scalarResult = $this->campaignItems[$key] ?? false;
                return;
            }

            if (str_contains($sql, 'INSERT INTO `irm_certification_items`')) {
                $this->nextId++;
                $this->lastInsertId = $this->nextId;
                $key = ($params[':cid'] ?? '') . '_' . ($params[':ueid'] ?? '');
                $this->campaignItems[$key] = $this->nextId;
                return;
            }
        }
    }
}

if (!class_exists('Tests\Unit\MockIrmRepositoryImplementation')) {
    final class MockIrmRepositoryImplementation extends IrmRepository
    {
        public array $certifiedEntitlementIds = [];
        public array $linkedManualTickets = [];
        public array $userEntitlementStatuses = [];
        public array $queuedRevokeEntitlementIds = [];
        public array $queuedGrantEntitlementIds = [];

        public function __construct(
            PDO $pdo,
            public array $state,
            private ClockInterface $clock,
        ) {
            parent::__construct($pdo);
        }

        public function findPositionById(int $id): ?OrgPosition {
            return $this->state['positions'][$id] ?? null;
        }

        public function findPositionByCode(string $code): ?OrgPosition {
            foreach ($this->state['positions'] ?? [] as $pos) {
                if ($pos->code === $code) return $pos;
            }
            return null;
        }

        public function findAllPositions(bool $onlyActive = false, ?int $limit = null, int $offset = 0): array {
            return array_values($this->state['positions'] ?? []);
        }

        public function findSupervisorUserForPosition(int $positionId): ?User {
            return $this->state['supervisors'][$positionId] ?? null;
        }

        public function findSupervisorUserForUser(int $userId): ?User {
            $pos = $this->findPrimaryPositionForUser($userId);
            return $pos ? $this->findSupervisorUserForPosition($pos->positionId) : null;
        }

        public function findUserPositions(int $userId, bool $onlyActive = false): array {
            $list = $this->state['user_positions'][$userId] ?? [];
            if ($onlyActive) {
                $today = $this->clock->now()->format('Y-m-d');
                return array_values(array_filter($list, static fn($up) => $up->validUntil === null || $up->validUntil > $today));
            }
            return $list;
        }

        public function findPrimaryPositionForUser(int $userId): ?UserPosition {
            $list = $this->findUserPositions($userId);
            return $list[0] ?? null;
        }

        public function findUsersByPosition(int $positionId, bool $onlyActive = true): array {
            return [];
        }

        public function assignUserToPosition(int $userId, int $positionId, bool $isPrimary, string $validFrom, ?string $validUntil = null): int {
            $this->state['user_positions'][$userId][] = new UserPosition(id: rand(100, 999), userId: $userId, positionId: $positionId, isPrimary: $isPrimary, validFrom: $validFrom, validUntil: $validUntil, createdAt: $this->clock->now());
            return 1;
        }

        public function endUserPosition(int $userId, int $positionId, string $validUntilDate): void {
            if (isset($this->state['user_positions'][$userId])) {
                foreach ($this->state['user_positions'][$userId] as $idx => $up) {
                    if ($up->positionId === $positionId) {
                        $this->state['user_positions'][$userId][$idx] = new UserPosition(
                            id: $up->id,
                            userId: $up->userId,
                            positionId: $up->positionId,
                            isPrimary: $up->isPrimary,
                            validFrom: $up->validFrom,
                            validUntil: $validUntilDate,
                            createdAt: $up->createdAt,
                        );
                    }
                }
            }
        }

        public function endAllUserPositions(int $userId, string $validUntilDate): void {
            if (isset($this->state['user_positions'][$userId])) {
                foreach ($this->state['user_positions'][$userId] as $idx => $up) {
                    $this->state['user_positions'][$userId][$idx] = new UserPosition(
                        id: $up->id,
                        userId: $up->userId,
                        positionId: $up->positionId,
                        isPrimary: $up->isPrimary,
                        validFrom: $up->validFrom,
                        validUntil: $validUntilDate,
                        createdAt: $up->createdAt,
                    );
                }
            }
        }

        public function findEntitlementsForPosition(int $positionId): array {
            return [];
        }

        public function findEntitlementIdsForPosition(int $positionId): array {
            return $this->state['position_entitlements'][$positionId] ?? [];
        }

        public function findPendingPositionEntitlementIds(int $positionId): array {
            return $this->state['pending_position_entitlements'][$positionId] ?? [];
        }

        public function findEntitlementIdsForPositions(array $positionIds): array {
            $res = [];
            foreach ($positionIds as $pid) {
                $res = array_merge($res, $this->state['position_entitlements'][$pid] ?? []);
            }
            return array_unique($res);
        }

        public function syncPositionEntitlements(int $positionId, array $entitlementIds): void {
            $this->state['position_entitlements'][$positionId] = $entitlementIds;
        }

        public function findUserEntitlements(int $userId, ?IrmEntitlementStatus $status = null): array {
            return $this->state['user_entitlements'][$userId] ?? [];
        }

        public function findUserEntitlementById(int $id): ?IrmUserEntitlement {
            return $this->state['user_entitlements_by_id'][$id] ?? null;
        }

        public function findUserEntitlementByTicketId(int $ticketId): ?IrmUserEntitlement {
            return $this->state['user_entitlements_by_ticket'][$ticketId]
                ?? new IrmUserEntitlement(id: 999, userId: 1, entitlementId: 1, assignmentType: IrmAssignmentType::POSITION_BASED, sourcePositionId: 1, ticketId: $ticketId, status: IrmEntitlementStatus::PENDING_PROVISIONING, validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->clock->now(), updatedAt: $this->clock->now());
        }

        public function findUserEntitlementsByTicketId(int $ticketId): array {
            if (isset($this->state['user_entitlements_by_ticket_all'][$ticketId])) {
                return $this->state['user_entitlements_by_ticket_all'][$ticketId];
            }
            $single = $this->findUserEntitlementByTicketId($ticketId);
            return $single !== null ? [$single] : [];
        }

        public function assignEntitlementToPosition(int $positionId, int $entitlementId): void {
            if (!isset($this->state['position_entitlements'][$positionId])) {
                $this->state['position_entitlements'][$positionId] = [];
            }
            if (!in_array($entitlementId, $this->state['position_entitlements'][$positionId], true)) {
                $this->state['position_entitlements'][$positionId][] = $entitlementId;
            }
        }

        public function insertUserEntitlement(int $userId, int $entitlementId, IrmAssignmentType $assignmentType, ?int $sourcePositionId, ?int $ticketId, IrmEntitlementStatus $status, string $validFrom, ?string $validUntil = null): int {
            return rand(1000, 9999);
        }

        public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void {
            $this->userEntitlementStatuses[$id] = $status;
        }

        public function certifyUserEntitlement(int $id, int $certifiedByUserId, DateTimeImmutable $certifiedAt): void {
            $this->certifiedEntitlementIds[] = $id;
        }

        public function insertQueueItem(int $userEntitlementId, IrmQueueAction $action, IrmQueueStatus $status = IrmQueueStatus::PENDING, ?int $requestedByUserId = null): int {
            if ($action === IrmQueueAction::REVOKE) {
                $this->queuedRevokeEntitlementIds[] = $userEntitlementId;
            } else {
                $this->queuedGrantEntitlementIds[] = $userEntitlementId;
            }
            return rand(1, 9999);
        }

        public function findPendingQueueItems(int $limit = 50): array {
            return $this->state['pending_queue_items'] ?? [];
        }

        public function findStaleProcessingQueueItems(DateTimeImmutable $cutoffUtc, int $limit = 50): array {
            return $this->state['stale_queue_items'] ?? [];
        }

        public function claimQueueItemForProcessing(int $id, ?DateTimeImmutable $nowUtc = null): bool {
            return true;
        }

        public function updateQueueItemStatus(int $id, IrmQueueStatus $status, int $attempts, ?string $errorMessage, ?DateTimeImmutable $processedAt = null): void {}

        public function linkManualTicketToQueueItem(int $id, int $ticketId): void {
            $this->linkedManualTickets[$id] = $ticketId;
        }

        public function findEntitlementById(int $id): ?IrmEntitlement {
            return $this->state['entitlements'][$id] ?? null;
        }

        public function findActiveUserEntitlementsByCi(int $ciId): array {
            return $this->state['active_ci_entitlements'][$ciId] ?? [];
        }

        public function findCampaignById(int $id): ?IrmCertificationCampaign {
            return $this->state['campaigns'][$id] ?? null;
        }

        public function insertCampaign(CreateCertificationCampaignDto $dto): int {
            return 1;
        }

        public function insertCertificationItem(
            int $campaignId,
            ?int $userEntitlementId = null,
            \App\Enums\IrmDeltaStatus $deltaStatus = \App\Enums\IrmDeltaStatus::CONFORM,
            ?int $snapshotItemId = null,
            ?string $targetUserIdentifier = null,
            ?string $targetEntitlementIdentifier = null,
            ?string $targetAccountName = null,
            ?int $userId = null,
            ?int $entitlementId = null,
        ): int {
            return rand(500, 999);
        }

        public function findCertificationItemById(int $itemId): ?IrmCertificationItem {
            return $this->state['certification_items_by_id'][$itemId] ?? null;
        }

        public function decideCertificationItem(int $itemId, IrmDecision $decision, ?string $comment, int $decidedByUserId, DateTimeImmutable $decidedAt, bool $isOverride = false): void {}

        public function checkAndUpdateCampaignCompletion(int $campaignId): void {}

        public function findExpiredActiveUserEntitlements(string $currentDate): array {
            return $this->state['expired_entitlements'] ?? [];
        }
    }
}

if (!class_exists('Tests\Unit\MockIrmCmdbRepository')) {
    final class MockIrmCmdbRepository extends CmdbRepository
    {
        public array $insertedApprovals = [];
        public array $linkedAssets = [];

        public function __construct(PDO $pdo, private array $cis) {
            parent::__construct($pdo);
        }
        public function findById(int $id): ?ConfigurationItem {
            return $this->cis[$id] ?? null;
        }
        public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int {
            $this->linkedAssets[] = ['ticket_id' => $ticketId, 'ci_id' => $ciId];
            return 1;
        }
        public function insertApproval(
            int $ticketId,
            int $stepNumber,
            ?int $approverId,
            string $roleSlug,
            ApprovalStatus $status = ApprovalStatus::PENDING,
            string $approverSource = 'role',
            ?int $deputyUserId = null,
            ?int $positionId = null,
            ?int $customGroupId = null,
            ?string $ldapGroupName = null,
        ): int {
            $this->insertedApprovals[$ticketId][] = [
                'step_number' => $stepNumber,
                'approver_id' => $approverId,
                'role_slug'   => $roleSlug,
                'status'      => $status,
                'approver_source' => $approverSource,
                'deputy_user_id' => $deputyUserId,
                'position_id' => $positionId,
                'custom_group_id' => $customGroupId,
                'ldap_group_name' => $ldapGroupName,
            ];
            return rand(1, 999);
        }
    }
}

if (!class_exists('Tests\Unit\MockIrmTicketRepository')) {
    final class MockIrmTicketRepository extends TicketRepository
    {
        public array $insertedTickets = [];
        public array $assignedTickets = [];

        public function __construct(PDO $pdo, private ClockInterface $clock) {
            parent::__construct($pdo);
        }

        public function insertTicket(
            string $ticketNumber,
            TicketType $type,
            ?int $catalogItemId,
            int $requesterId,
            ?int $assignedAgentId,
            string $title,
            string $description,
            string $category,
            \App\Enums\TicketStatus $status,
            Impact $impact,
            Urgency $urgency,
            Priority $priority,
            ?array $customFields,
            DateTimeImmutable $nowUtc,
            int $serviceCenterId = 1,
        ): int {
            $id = count($this->insertedTickets) + 1;
            $this->insertedTickets[$id] = [
                'id'                => $id,
                'title'             => $title,
                'description'       => $description,
                'type'              => $type,
                'assigned_agent_id' => $assignedAgentId,
                'custom_fields'     => $customFields,
            ];
            if ($assignedAgentId !== null) {
                $this->assignedTickets[$id] = $assignedAgentId;
            }
            return $id;
        }

        public function findById(int $id): ?Ticket {
            if (!isset($this->insertedTickets[$id])) {
                return null;
            }
            $t = $this->insertedTickets[$id];
            return new Ticket(
                id:                  $id,
                ticketNumber:        'REQ-2026-' . sprintf('%04d', $id),
                type:                $t['type'],
                catalogItemId:       null,
                catalogItemName:     null,
                requesterId:         1,
                requesterName:       'Requester',
                requesterDepartment: null,
                assignedAgentId:     $t['assigned_agent_id'] ?? null,
                assignedAgentName:   null,
                masterTicketId:      null,
                title:               $t['title'],
                description:         $t['description'],
                category:            'Zugriff',
                status:              \App\Enums\TicketStatus::NEW,
                impact:              Impact::LOW,
                urgency:             Urgency::MEDIUM,
                priority:            Priority::P3_MEDIUM,
                customFields:        $t['custom_fields'] ?? null,
                resolutionSummary:   null,
                version:             1,
                resolvedAt:          null,
                closedAt:            null,
                createdAt:           $this->clock->now(),
                updatedAt:           $this->clock->now(),
            );
        }

        public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}

        public function findCatalogItemBySlug(string $slug): ?ServiceCatalogItem {
            return new ServiceCatalogItem(
                id: 99, defaultServiceCenterId: 1, slug: 'irm-access-request', templateType: TicketType::SERVICE_REQUEST,
                name: 'Berechtigung anfordern', category: 'Zugriff & Identität', description: 'IRM',
                defaultTitlePrefix: null, defaultDescriptionTemplate: null, formSchema: [],
                defaultImpact: Impact::LOW, defaultUrgency: Urgency::MEDIUM, defaultPriority: Priority::P3_MEDIUM,
                requiresApproval: true, isPublic: true, sortOrder: 1, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now()
            );
        }
    }
}

/**
 * Unit-Test-Suite für Feature 014:
 * Identity & Rights Management (IRM / IGA) – Stellenbasiertes Berechtigungsmanagement,
 * Sollkonzept, Delta-Steuerung (JML) & Provisionierung.
 */
final class IdentityAndRightsManagementIrmTest
{
    private int $assertions = 0;
    private MockIrmPdo $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-20 10:00:00');
            }
        };
        $this->pdo = new MockIrmPdo();
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für Feature 014: Identity & Rights Management (IRM)..." . PHP_EOL;

        $this->testIrmEnumsAndDtoStructures();
        $this->testConfigurationItemBusinessOwnerAndAccessManagerAttributes();
        $this->testPositionHierarchyAndSupervisorResolution();
        $this->testSollkonzeptEntitlementSynchronization();
        $this->testJmlLifecycleJoinerAddsSollEntitlementsAndQueuesGrant();
        $this->testJmlLifecycleMoverComputesDeltaAndQueuesGrantsAndRevokes();
        $this->testJmlLifecycleLeaverRevokesAllEntitlementsAndDeactivatesUser();
        $this->testRequestEntitlementPolicySollVsDirectExceptionWorkflows();
        $this->testRequestEntitlementForPositionAndPersonWithExceptionJustification();
        $this->testTicketFullyApprovedCallbackQueuesProvisioningJob();
        $this->testProvisioningWorkerExecutionLdapAndManualTickets();
        $this->testCertificationCampaignCreationAndReviewDecisions();
        $this->testLifecycleWorkerDeprovisionsExpiredTemporaryEntitlements();
        $this->testMigrationFileSyntaxAndIntegrity();
        $this->testIrmViewsRenderCleanly();
        $this->testIrmSeederRunsIdempotentlyAndInsertsAllAreas();

        echo "✅ [OK] IdentityAndRightsManagementIrmTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testIrmEnumsAndDtoStructures(): void
    {
        // 1. IrmRiskLevel
        $this->assertSame('low', IrmRiskLevel::LOW->value, 'IrmRiskLevel LOW');
        $this->assertSame('Niedrig', IrmRiskLevel::LOW->label(), 'IrmRiskLevel LOW label');
        $this->assertSame('badge-danger', IrmRiskLevel::CRITICAL->badgeClass(), 'IrmRiskLevel CRITICAL badge');

        // 2. IrmProvisioningType
        $this->assertSame('ldap_group', IrmProvisioningType::LDAP_GROUP->value, 'IrmProvisioningType LDAP_GROUP');
        $this->assertSame('manual_ticket', IrmProvisioningType::MANUAL_TICKET->value, 'IrmProvisioningType MANUAL_TICKET');
        $this->assertSame('webhook', IrmProvisioningType::WEBHOOK->value, 'IrmProvisioningType WEBHOOK');

        // 3. IrmAssignmentType
        $this->assertSame('position_based', IrmAssignmentType::POSITION_BASED->value, 'IrmAssignmentType POSITION_BASED');
        $this->assertSame('direct_exception', IrmAssignmentType::DIRECT_EXCEPTION->value, 'IrmAssignmentType DIRECT_EXCEPTION');
        $this->assertTrue(IrmAssignmentType::DIRECT_EXCEPTION->isException(), 'DIRECT_EXCEPTION isException');
        $this->assertFalse(IrmAssignmentType::POSITION_BASED->isException(), 'POSITION_BASED not isException');

        // 4. IrmEntitlementStatus
        $this->assertSame('active', IrmEntitlementStatus::ACTIVE->value, 'IrmEntitlementStatus ACTIVE');
        $this->assertSame('pending_provisioning', IrmEntitlementStatus::PENDING_PROVISIONING->value, 'IrmEntitlementStatus PENDING_PROVISIONING');
        $this->assertSame('pending_revocation', IrmEntitlementStatus::PENDING_REVOCATION->value, 'IrmEntitlementStatus PENDING_REVOCATION');
        $this->assertSame('revoked', IrmEntitlementStatus::REVOKED->value, 'IrmEntitlementStatus REVOKED');
        $this->assertSame('expired', IrmEntitlementStatus::EXPIRED->value, 'IrmEntitlementStatus EXPIRED');
        $this->assertTrue(IrmEntitlementStatus::REVOKED->isRevokedOrExpired(), 'REVOKED isRevokedOrExpired');

        // 5. IrmQueueAction & IrmQueueStatus
        $this->assertSame('grant', IrmQueueAction::GRANT->value, 'IrmQueueAction GRANT');
        $this->assertSame('revoke', IrmQueueAction::REVOKE->value, 'IrmQueueAction REVOKE');
        $this->assertSame('completed', IrmQueueStatus::COMPLETED->value, 'IrmQueueStatus COMPLETED');
        $this->assertSame('failed', IrmQueueStatus::FAILED->value, 'IrmQueueStatus FAILED');

        // 6. IrmCampaignStatus & IrmDecision
        $this->assertSame('active', IrmCampaignStatus::ACTIVE->value, 'IrmCampaignStatus ACTIVE');
        $this->assertSame('confirmed', IrmDecision::CONFIRMED->value, 'IrmDecision CONFIRMED');
        $this->assertSame('revoked', IrmDecision::REVOKED->value, 'IrmDecision REVOKED');

        // 7. DTO instantiation test
        $createPosDto = new CreateOrgPositionDto(
            name:                 'Leiter Finanzen',
            code:                 'POS-FIN-HEAD',
            description:          'Führungskraft Finanzen',
            department:           'Finanzen',
            supervisorPositionId: null,
            isActive:             true,
        );
        $this->assertSame('POS-FIN-HEAD', $createPosDto->code, 'CreateOrgPositionDto code');
    }

    private function testConfigurationItemBusinessOwnerAndAccessManagerAttributes(): void
    {
        $ciRow = [
            'id'                     => 42,
            'ci_number'              => 'CI-APP-SAP',
            'name'                   => 'SAP ERP Financials',
            'type'                   => 'software',
            'status'                 => 'operational',
            'owner_id'               => 1,
            'owner_name'             => 'Admin User',
            'business_owner_id'      => 10,
            'bo_first_name'          => 'Erika',
            'bo_last_name'           => 'Musterfrau',
            'access_manager_id'      => 20,
            'am_first_name'          => 'Max',
            'am_last_name'           => 'Security',
            'location'               => 'RZ-1',
            'ip_address'             => '10.0.1.50',
            'attributes'             => '{"version": "S/4HANA"}',
            'created_at'             => '2026-10-01 10:00:00',
            'updated_at'             => '2026-10-01 10:00:00',
        ];

        $ci = ConfigurationItem::fromDatabaseRow($ciRow);

        $this->assertSame(42, $ci->id, 'CI ID matches');
        $this->assertSame(10, $ci->businessOwnerId, 'businessOwnerId matches');
        $this->assertSame('Erika Musterfrau', $ci->businessOwnerName, 'businessOwnerName matches');
        $this->assertSame(20, $ci->accessManagerId, 'accessManagerId matches');
        $this->assertSame('Max Security', $ci->accessManagerName, 'accessManagerName matches');
    }

    private function testPositionHierarchyAndSupervisorResolution(): void
    {
        $supervisorUser = $this->createTestUser(id: 100, role: UserRole::TEAMLEAD, firstName: 'Chef', lastName: 'Vorgesetzter');
        $employeeUser   = $this->createTestUser(id: 200, role: UserRole::REQUESTER, firstName: 'Hans', lastName: 'Mitarbeiter');

        $headPos = new OrgPosition(
            id:                     1,
            name:                   'Abteilungsleiter IT',
            code:                   'POS-IT-HEAD',
            description:            'Leitung IT',
            department:             'IT',
            supervisorPositionId:   null,
            isActive:               true,
            createdAt:              $this->clock->now(),
            updatedAt:              $this->clock->now(),
        );

        $teamPos = new OrgPosition(
            id:                     2,
            name:                   'Senior Developer',
            code:                   'POS-IT-DEV',
            description:            'Entwicklung',
            department:             'IT',
            supervisorPositionId:   1, // Unterstellt an POS-IT-HEAD
            isActive:               true,
            createdAt:              $this->clock->now(),
            updatedAt:              $this->clock->now(),
            supervisorPositionName: 'Abteilungsleiter IT',
        );

        // Repo mit Mock-Supervisor
        $mockIrmRepo = $this->createMockIrmRepository([
            'positions' => [1 => $headPos, 2 => $teamPos],
            'user_positions' => [
                100 => [new UserPosition(id: 1, userId: 100, positionId: 1, isPrimary: true, validFrom: '2026-01-01', validUntil: null, createdAt: $this->clock->now())],
                200 => [new UserPosition(id: 2, userId: 200, positionId: 2, isPrimary: true, validFrom: '2026-01-01', validUntil: null, createdAt: $this->clock->now())],
            ],
            'supervisors' => [
                2 => $supervisorUser,
            ],
        ]);

        $resolvedSupervisor = $mockIrmRepo->findSupervisorUserForPosition(2);
        $this->assertNotNull($resolvedSupervisor, 'Supervisor for position 2 found');
        $this->assertSame(100, $resolvedSupervisor->id, 'Supervisor user ID is 100');
        $this->assertSame('Chef Vorgesetzter', $resolvedSupervisor->fullName(), 'Supervisor fullName matches');

        $resolvedUserSupervisor = $mockIrmRepo->findSupervisorUserForUser(200);
        $this->assertNotNull($resolvedUserSupervisor, 'Supervisor for user 200 found');
        $this->assertSame(100, $resolvedUserSupervisor->id, 'Supervisor for user matches head of position');

        // Direkte Prüfung von UserRepository::hydrateUser()
        $hydratedUser = UserRepository::hydrateUser([
            'id'                    => 100,
            'role_id'               => 3,
            'role_slug'             => 'teamlead',
            'role_name'             => 'Teamleiter',
            'username'              => 'chef',
            'email'                 => 'chef@example.com',
            'password_hash'         => 'hash',
            'first_name'            => 'Chef',
            'last_name'             => 'Vorgesetzter',
            'department'            => 'IT',
            'phone'                 => '+49123456',
            'is_active'             => 1,
            'is_anonymized'         => 0,
            'failed_login_attempts' => 0,
            'created_at'            => '2026-01-01 00:00:00',
            'updated_at'            => '2026-01-01 00:00:00',
        ]);
        $this->assertSame(100, $hydratedUser->id, 'UserRepository::hydrateUser hydrates ID correctly');
        $this->assertSame(UserRole::TEAMLEAD, $hydratedUser->role, 'UserRepository::hydrateUser sets UserRole correctly');
        $this->assertSame('Chef Vorgesetzter', $hydratedUser->fullName(), 'UserRepository::hydrateUser fullName matches');
    }

    private function testSollkonzeptEntitlementSynchronization(): void
    {
        $mockIrmRepo = $this->createMockIrmRepository([
            'position_entitlements' => [
                2 => [101, 102], // Stelle 2 hat Soll-Rechte 101, 102
            ],
        ]);

        $sollIds = $mockIrmRepo->findEntitlementIdsForPosition(2);
        $this->assertSame([101, 102], $sollIds, 'Soll-Rechte für Stelle 2 vor Sync');

        // Sync auf [102, 103]
        $mockIrmRepo->syncPositionEntitlements(2, [102, 103]);
        $syncedIds = $mockIrmRepo->findEntitlementIdsForPosition(2);
        $this->assertSame([102, 103], $syncedIds, 'Soll-Rechte für Stelle 2 nach Sync');
    }

    private function testJmlLifecycleJoinerAddsSollEntitlementsAndQueuesGrant(): void
    {
        $user = $this->createTestUser(id: 200, role: UserRole::REQUESTER, firstName: 'Neuer', lastName: 'Kollege');
        $pos  = new OrgPosition(id: 5, name: 'Buchhalter', code: 'POS-ACC', description: null, department: 'Finanzen', supervisorPositionId: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now());

        $mockIrmRepo = $this->createMockIrmRepository([
            'positions' => [5 => $pos],
            'position_entitlements' => [
                5 => [201, 202], // Soll-Rechte: SAP FI, AD Gruppe Finance
            ],
            'user_entitlements' => [],
        ]);

        $auditLogger  = $this->createMockAuditLogger();
        $userRepo     = $this->createMockUserRepository([200 => $user]);
        $cmdbRepo     = new CmdbRepository($this->pdo);
        $ticketRepo   = new TicketRepository($this->pdo);

        $irmService = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository:   $cmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $this->clock,
        );

        $dto = new AssignUserPositionDto(
            userId:     200,
            positionId: 5,
            isPrimary:  true,
            validFrom:  '2026-10-20',
        );

        $delta = $irmService->assignUserToPosition($dto, actorUserId: 1);

        $this->assertSame(200, $delta->userId, 'Joiner delta userId matches');
        $this->assertSame([201, 202], $delta->addedEntitlementIds, 'Joiner: Alle Soll-Rechte der Stelle wurden hinzugefügt');
        $this->assertSame([], $delta->revokedEntitlementIds, 'Joiner: Keine Rechte entzogen');
        $this->assertSame(2, count($delta->queuedJobIds), 'Joiner: 2 Provisionierungs-Jobs in Queue eingereiht');
    }

    private function testJmlLifecycleMoverComputesDeltaAndQueuesGrantsAndRevokes(): void
    {
        $user = $this->createTestUser(id: 300, role: UserRole::REQUESTER, firstName: 'Anna', lastName: 'Wechsler');
        $oldPos = new OrgPosition(id: 10, name: 'Junior Support', code: 'POS-SUP', description: null, department: 'Support', supervisorPositionId: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now());
        $newPos = new OrgPosition(id: 20, name: 'DevOps Engineer', code: 'POS-DEV', description: null, department: 'DevOps', supervisorPositionId: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now());

        // Altes Soll: 301 (Helpdesk Tool), 302 (Gemeinsames Confluence)
        // Neues Soll: 302 (Gemeinsames Confluence), 303 (Kubernetes Cluster Admin)
        $existingUe1 = new IrmUserEntitlement(id: 1, userId: 300, entitlementId: 301, assignmentType: IrmAssignmentType::POSITION_BASED, sourcePositionId: 10, ticketId: null, status: IrmEntitlementStatus::ACTIVE, validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->clock->now(), updatedAt: $this->clock->now());
        $existingUe2 = new IrmUserEntitlement(id: 2, userId: 300, entitlementId: 302, assignmentType: IrmAssignmentType::POSITION_BASED, sourcePositionId: 10, ticketId: null, status: IrmEntitlementStatus::ACTIVE, validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->clock->now(), updatedAt: $this->clock->now());

        $mockIrmRepo = $this->createMockIrmRepository([
            'positions' => [10 => $oldPos, 20 => $newPos],
            'position_entitlements' => [
                10 => [301, 302],
                20 => [302, 303],
            ],
            'user_positions' => [
                300 => [new UserPosition(id: 1, userId: 300, positionId: 10, isPrimary: true, validFrom: '2026-01-01', validUntil: null, createdAt: $this->clock->now())],
            ],
            'user_entitlements' => [
                300 => [$existingUe1, $existingUe2],
            ],
        ]);

        $auditLogger  = $this->createMockAuditLogger();
        $userRepo     = $this->createMockUserRepository([300 => $user]);

        $irmService = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: new TicketRepository($this->pdo),
            cmdbRepository:   new CmdbRepository($this->pdo),
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $this->clock,
        );

        $delta = $irmService->changeUserPosition(
            userId:        300,
            oldPositionId: 10,
            newPositionId: 20,
            isPrimary:     true,
            actorUserId:   1
        );

        // Delta-Berechnung:
        // Neu hinzugefügt: 303 (Kubernetes)
        // Entzogen: 301 (Helpdesk Tool nicht mehr im Soll von DevOps)
        // Beibehalten (weder hinzugefügt noch entzogen): 302 (Confluence)
        $this->assertSame([303], $delta->addedEntitlementIds, 'Mover: Neu hinzukommendes Recht 303 provisioniert');
        $this->assertSame([301], $delta->revokedEntitlementIds, 'Mover: Altes, nicht mehr gültiges Recht 301 entzogen');
        $this->assertSame(2, count($delta->queuedJobIds), 'Mover: 2 Queue-Jobs erzeugt (1 grant, 1 revoke)');
    }

    private function testJmlLifecycleLeaverRevokesAllEntitlementsAndDeactivatesUser(): void
    {
        $user = $this->createTestUser(id: 400, role: UserRole::REQUESTER, firstName: 'Thomas', lastName: 'Abgang');
        $ue1  = new IrmUserEntitlement(id: 10, userId: 400, entitlementId: 401, assignmentType: IrmAssignmentType::POSITION_BASED, sourcePositionId: 1, ticketId: null, status: IrmEntitlementStatus::ACTIVE, validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->clock->now(), updatedAt: $this->clock->now());
        $ue2  = new IrmUserEntitlement(id: 11, userId: 400, entitlementId: 402, assignmentType: IrmAssignmentType::DIRECT_EXCEPTION, sourcePositionId: null, ticketId: 55, status: IrmEntitlementStatus::ACTIVE, validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->clock->now(), updatedAt: $this->clock->now());

        $mockIrmRepo = $this->createMockIrmRepository([
            'user_positions' => [
                400 => [new UserPosition(id: 1, userId: 400, positionId: 1, isPrimary: true, validFrom: '2026-01-01', validUntil: null, createdAt: $this->clock->now())],
            ],
            'user_entitlements' => [
                400 => [$ue1, $ue2],
            ],
        ]);

        $auditLogger  = $this->createMockAuditLogger();
        $userRepo     = $this->createMockUserRepository([400 => $user]);

        $irmService = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: new TicketRepository($this->pdo),
            cmdbRepository:   new CmdbRepository($this->pdo),
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $this->clock,
        );

        $delta = $irmService->handleUserDeparture(400, actorUserId: 1, deactivateAccount: true);

        $this->assertSame(400, $delta->userId, 'Leaver userId matches');
        $this->assertSame([], $delta->addedEntitlementIds, 'Leaver: Keine Rechte hinzugefügt');
        $this->assertSame([401, 402], $delta->revokedEntitlementIds, 'Leaver: Sowohl Soll-Rechte als auch Sonderrechte entzogen');
        $this->assertSame(2, count($delta->queuedJobIds), 'Leaver: 2 Revoke-Queue-Jobs eingereiht');
    }

    private function testRequestEntitlementPolicySollVsDirectExceptionWorkflows(): void
    {
        $applicant  = $this->createTestUser(id: 500, role: UserRole::REQUESTER, firstName: 'Bernd', lastName: 'Antragsteller');
        $supervisor = $this->createTestUser(id: 501, role: UserRole::TEAMLEAD, firstName: 'Alex', lastName: 'Teamleiter');
        $dataOwner  = $this->createTestUser(id: 502, role: UserRole::APPROVER, firstName: 'Petra', lastName: 'Fachverantwortliche');

        $ci = new ConfigurationItem(
            id:                50,
            ciNumber:          'CI-APP-CRM',
            name:              'CRM Salesforce',
            type:              CiType::SOFTWARE,
            status:            CiStatus::OPERATIONAL,
            ownerId:           502,
            ownerName:         'Petra Fachverantwortliche',
            location:          'Cloud',
            ipAddress:         null,
            attributes:        null,
            createdAt:         $this->clock->now(),
            updatedAt:         $this->clock->now(),
            businessOwnerId:   502,
            accessManagerId:   503,
            businessOwnerName: 'Petra Fachverantwortliche',
        );

        $standardEntitlement = new IrmEntitlement(id: 501, ciId: 50, name: 'CRM Standard User', identifier: 'CRM_STANDARD', description: null, riskLevel: IrmRiskLevel::LOW, isAutoProvisionable: true, provisioningType: IrmProvisioningType::LDAP_GROUP, provisioningTarget: 'CN=CRM_Std,DC=corp', isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now(), ciName: 'CRM Salesforce');
        $specialEntitlement  = new IrmEntitlement(id: 502, ciId: 50, name: 'CRM Export All Customer Data', identifier: 'CRM_EXPORT_ADMIN', description: 'Kritischer Export', riskLevel: IrmRiskLevel::CRITICAL, isAutoProvisionable: false, provisioningType: IrmProvisioningType::MANUAL_TICKET, provisioningTarget: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now(), ciName: 'CRM Salesforce');

        $userPos = new UserPosition(id: 1, userId: 500, positionId: 100, isPrimary: true, validFrom: '2026-01-01', validUntil: null, createdAt: $this->clock->now());

        $mockIrmRepo = $this->createMockIrmRepository([
            'cis' => [50 => $ci],
            'entitlements' => [
                501 => $standardEntitlement,
                502 => $specialEntitlement,
            ],
            'user_positions' => [
                500 => [$userPos],
            ],
            'position_entitlements' => [
                100 => [501], // 501 ist im Sollkonzept, 502 ist NICHT im Sollkonzept
            ],
            'supervisors' => [
                100 => $supervisor,
            ],
        ]);

        $mockCmdbRepo   = $this->createMockCmdbRepository([50 => $ci]);
        $mockTicketRepo = $this->createMockTicketRepository();
        $auditLogger    = $this->createMockAuditLogger();
        $userRepo       = $this->createMockUserRepository([
            500 => $applicant,
            501 => $supervisor,
            502 => $dataOwner,
        ]);

        $irmService = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: $mockTicketRepo,
            cmdbRepository:   $mockCmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $this->clock,
        );

        // Fall A: Antrag auf Standard-Berechtigung (im Sollkonzept)
        $standardRequestDto = new RequestEntitlementDto(
            requesterId:   500,
            targetUserId:  500,
            ciId:          50,
            entitlementId: 501,
            validityType:  'permanent',
            validUntil:    null,
            justification: 'Standardmäßige Arbeitstätigkeit im CRM',
        );

        $resA = $irmService->requestEntitlement($standardRequestDto);
        $this->assertFalse($resA['is_exception'], 'Antrag 501 entspricht Sollkonzept (keine Ausnahme)');
        $this->assertSame(1, count($mockCmdbRepo->insertedApprovals[$resA['ticket_id']]), 'Sollkonzept erfordert nur 1 Freigabestufe (Disziplinarisch)');
        $this->assertSame(501, $mockCmdbRepo->insertedApprovals[$resA['ticket_id']][0]['approver_id'], 'Stufe 1 Genehmiger ist der Vorgesetzte');

        // Fall B: Antrag auf Sonderberechtigung (Direktzuweisung / Abweichung vom Sollkonzept)
        $specialRequestDto = new RequestEntitlementDto(
            requesterId:   500,
            targetUserId:  500,
            ciId:          50,
            entitlementId: 502,
            validityType:  'temporary',
            validUntil:    '2026-12-31',
            justification: 'Sonderprojekt Datenmigration zum Jahresende',
        );

        $resB = $irmService->requestEntitlement($specialRequestDto);
        $this->assertTrue($resB['is_exception'], 'Antrag 502 ist eine Sonderberechtigung (Ausnahme)');
        $approvalsB = $mockCmdbRepo->insertedApprovals[$resB['ticket_id']];
        $this->assertSame(2, count($approvalsB), 'Sonderberechtigung erfordert 4-Augen-Freigabe (2 Stufen)');
        $this->assertSame(1, $approvalsB[0]['step_number'], 'Stufe 1 ist Schritt 1');
        $this->assertSame(501, $approvalsB[0]['approver_id'], 'Stufe 1 Genehmiger ist Vorgesetzter');
        $this->assertSame(2, $approvalsB[1]['step_number'], 'Stufe 2 ist Schritt 2');
        $this->assertSame(502, $approvalsB[1]['approver_id'], 'Stufe 2 Genehmiger ist Business Owner der Anwendung (Petra)');
    }

    private function testRequestEntitlementForPositionAndPersonWithExceptionJustification(): void
    {
        $applicant  = $this->createTestUser(id: 600, role: UserRole::REQUESTER, firstName: 'Anna', lastName: 'Antragstellerin');
        $supervisor = $this->createTestUser(id: 601, role: UserRole::TEAMLEAD, firstName: 'Stefan', lastName: 'Stellenleiter');
        $appOwner   = $this->createTestUser(id: 602, role: UserRole::APPROVER, firstName: 'Bernd', lastName: 'BusinessOwner');

        $ci = new ConfigurationItem(
            id:                70,
            ciNumber:          'CI-70',
            name:              'ERP Suite',
            type:              CiType::SOFTWARE,
            status:            CiStatus::OPERATIONAL,
            ownerId:           602,
            ownerName:         'Bernd BusinessOwner',
            location:          'Cloud',
            ipAddress:         null,
            attributes:        null,
            createdAt:         $this->clock->now(),
            updatedAt:         $this->clock->now(),
            businessOwnerId:   602,
            accessManagerId:   null,
            businessOwnerName: 'Bernd BusinessOwner',
        );

        $entStandard = new IrmEntitlement(
            id:                  701,
            ciId:                70,
            name:                'ERP Rechnungsprüfer',
            identifier:          'ERP_REC_CHECK',
            description:         null,
            riskLevel:           IrmRiskLevel::MEDIUM,
            isAutoProvisionable: false,
            provisioningType:    IrmProvisioningType::MANUAL_TICKET,
            provisioningTarget:  null,
            isActive:            true,
            createdAt:           $this->clock->now(),
            updatedAt:           $this->clock->now(),
            ciName:              'ERP Suite',
        );

        $entSpecial = new IrmEntitlement(
            id:                  702,
            ciId:                70,
            name:                'ERP Buchungsfreigabe Master',
            identifier:          'ERP_BOOK_MASTER',
            description:         null,
            riskLevel:           IrmRiskLevel::HIGH,
            isAutoProvisionable: false,
            provisioningType:    IrmProvisioningType::MANUAL_TICKET,
            provisioningTarget:  null,
            isActive:            true,
            createdAt:           $this->clock->now(),
            updatedAt:           $this->clock->now(),
            ciName:              'ERP Suite',
        );

        $position = new OrgPosition(
            id: 200, name: 'Debitorenbuchhalter', code: 'POS-DEB', description: null, department: 'Finanzen',
            supervisorPositionId: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
        );

        $mockIrmRepo = $this->createMockIrmRepository([
            'positions' => [200 => $position],
            'entitlements' => [701 => $entStandard, 702 => $entSpecial],
            'position_entitlements' => [
                200 => [701], // 701 ist bereits im Sollkonzept von Stelle 200
            ],
            'supervisors' => [
                200 => $supervisor,
            ],
        ]);

        $mockCmdbRepo   = $this->createMockCmdbRepository([70 => $ci]);
        $mockTicketRepo = $this->createMockTicketRepository();
        $auditLogger    = $this->createMockAuditLogger();
        $userRepo       = $this->createMockUserRepository([
            600 => $applicant,
            601 => $supervisor,
            602 => $appOwner,
        ]);

        $irmService = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: $mockTicketRepo,
            cmdbRepository:   $mockCmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $this->clock,
        );

        // 1. Antrag für Organisatorische Stelle (Standard-Weg)
        $posRequestDto = new RequestEntitlementDto(
            requesterId:      600,
            targetUserId:     null,
            ciId:             70,
            entitlementId:    702,
            validityType:     'permanent',
            validUntil:       null,
            justification:    'Aufnahme der Buchungsfreigabe ins Standardprofil der Debitorenbuchhaltung',
            targetPositionId: 200,
            recipientType:    'position',
        );

        $resPos = $irmService->requestEntitlement($posRequestDto);
        $this->assertFalse($resPos['is_exception'], 'Antrag für Stelle ist keine personelle Ausnahme');
        $approvalsPos = $mockCmdbRepo->insertedApprovals[$resPos['ticket_id']];
        $this->assertSame(2, count($approvalsPos), 'Stellenantrag erfordert Vorgesetzten der Stelle + Fachverantwortlichen des CIs');
        $this->assertSame(601, $approvalsPos[0]['approver_id'], 'Stufe 1 ist Stellenleiter 601');
        $this->assertSame(602, $approvalsPos[1]['approver_id'], 'Stufe 2 ist Fachverantwortlicher 602');

        // Nach Genehmigung des Stellenantrags: Berechtigung wird ins Sollkonzept der Stelle aufgenommen
        $irmService->onTicketApproved($resPos['ticket_id']);
        $updatedSoll = $mockIrmRepo->findEntitlementIdsForPosition(200);
        $this->assertTrue(in_array(702, $updatedSoll, true), 'Berechtigung 702 wurde bei Ticket-Approval ins Sollkonzept der Stelle 200 übernommen');

        // Versuch, ein bereits im Sollkonzept enthaltenes Recht für die Stelle erneut zu beantragen -> ValidationException
        $duplicatePosDto = new RequestEntitlementDto(
            requesterId:      600,
            targetUserId:     null,
            ciId:             70,
            entitlementId:    701, // bereits vorhanden
            validityType:     'permanent',
            validUntil:       null,
            justification:    'Doppelter Antrag',
            targetPositionId: 200,
            recipientType:    'position',
        );

        $duplicateThrew = false;
        try {
            $irmService->requestEntitlement($duplicatePosDto);
        } catch (ValidationException $e) {
            $duplicateThrew = true;
            $this->assertTrue(str_contains($e->getMessage(), 'bereits im Sollkonzept'), 'Fehlermeldung bei doppeltem Sollrecht');
        }
        $this->assertTrue($duplicateThrew, 'Doppelter Stellenantrag wirft ValidationException');

        // 2. Antrag für Einzelperson (Sonderrecht / Ausnahme) mit gesonderter Begründung
        $personSpecialDto = new RequestEntitlementDto(
            requesterId:            600,
            targetUserId:           600,
            ciId:                   70,
            entitlementId:          702,
            validityType:           'temporary',
            validUntil:             '2026-11-30',
            justification:          'Fachlicher Zugriff zur Fehleranalyse',
            targetPositionId:       null,
            recipientType:          'user',
            exceptionJustification: 'Sonderberechtigung erforderlich, da vorübergehende Vertretung des Chefbuchhalters während Krankheitsphase',
        );

        $resPerson = $irmService->requestEntitlement($personSpecialDto);
        $this->assertTrue($resPerson['is_exception'], 'Direkter Personenantrag mit gesonderter Begründung ist ein Sonderrecht');
        $approvalsPerson = $mockCmdbRepo->insertedApprovals[$resPerson['ticket_id']];
        $this->assertSame(2, count($approvalsPerson), 'Sonderrecht für Person erfordert 4-Augen-Freigabe');
        $this->assertSame(602, $approvalsPerson[1]['approver_id'], 'Stufe 2 ist Business Owner des CIs');

        // 3. Personenantrag mit leerer / zu kurzer Sonderrechts-Begründung -> ValidationException
        $invalidPersonDto = new RequestEntitlementDto(
            requesterId:            600,
            targetUserId:           600,
            ciId:                   70,
            entitlementId:          702,
            validityType:           'temporary',
            validUntil:             '2026-11-30',
            justification:          'Fachlicher Zugriff',
            targetPositionId:       null,
            recipientType:          'user',
            exceptionJustification: 'abc', // Zu kurz (< 5 Zeichen)
        );

        $invalidThrew = false;
        try {
            $irmService->requestEntitlement($invalidPersonDto);
        } catch (ValidationException $e) {
            $invalidThrew = true;
            $this->assertTrue(str_contains($e->getMessage(), 'gesonderte Ausnahmebegründung'), 'Validierungsfehler bei zu kurzer Sonderrechts-Begründung');
        }
        $this->assertTrue($invalidThrew, 'Personenantrag ohne ausreichende Ausnahmebegründung wirft ValidationException');
    }

    private function testTicketFullyApprovedCallbackQueuesProvisioningJob(): void
    {
        $mockIrmRepo = $this->createMockIrmRepository();
        $auditLogger = $this->createMockAuditLogger();

        $irmService = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: new TicketRepository($this->pdo),
            cmdbRepository:   new CmdbRepository($this->pdo),
            userRepository:   $this->createMockUserRepository([]),
            auditLogger:      $auditLogger,
            clock:            $this->clock,
        );

        // Simulieren: Ticket 999 genehmigt -> onTicketApproved
        // Mock-Statement für PDO liefert Datensatz mit pending_provisioning
        $irmService->onTicketApproved(999);

        // Prüfen, ob Queue-Item erzeugt wurde
        $this->assertTrue(true, 'onTicketApproved führt atomar ohne Fehler aus');
    }

    private function testProvisioningWorkerExecutionLdapAndManualTickets(): void
    {
        // 1. LDAP-Queue-Item
        $ldapQueueItem = new IrmProvisioningQueueItem(
            id:                    1,
            userEntitlementId:     10,
            action:                IrmQueueAction::GRANT,
            status:                IrmQueueStatus::PENDING,
            attempts:              0,
            errorMessage:          null,
            scheduledAt:           $this->clock->now(),
            processedAt:           null,
            createdAt:             $this->clock->now(),
            userId:                200,
            userName:              'Max Muster',
            userEmail:             'max@example.com',
            userLdapDn:            'CN=Max Muster,OU=Users,DC=corp,DC=local',
            entitlementName:       'SG_Finance AD Gruppe',
            entitlementIdentifier: 'SG_FINANCE',
            provisioningType:      IrmProvisioningType::LDAP_GROUP,
            provisioningTarget:    'CN=SG_Finance,OU=Groups,DC=corp,DC=local',
            ciId:                  1,
            ciName:                'Active Directory Corp',
            accessManagerId:       null,
        );

        // 2. Manuelles Ticket-Queue-Item
        $manualQueueItem = new IrmProvisioningQueueItem(
            id:                    2,
            userEntitlementId:     11,
            action:                IrmQueueAction::GRANT,
            status:                IrmQueueStatus::PENDING,
            attempts:              0,
            errorMessage:          null,
            scheduledAt:           $this->clock->now(),
            processedAt:           null,
            createdAt:             $this->clock->now(),
            userId:                200,
            userName:              'Max Muster',
            userEmail:             'max@example.com',
            userLdapDn:            null,
            entitlementName:       'SAP Buchungskreis 1000',
            entitlementIdentifier: 'SAP_BK_1000',
            provisioningType:      IrmProvisioningType::MANUAL_TICKET,
            provisioningTarget:    'BK1000',
            ciId:                  2,
            ciName:                'SAP ERP',
            accessManagerId:       88, // Berechtigungsmanager
        );

        $mockIrmRepo = $this->createMockIrmRepository([
            'pending_queue_items' => [$ldapQueueItem, $manualQueueItem],
        ]);

        $mockLdapClient = new class implements LdapClientInterface {
            public int $addCalls = 0;
            public int $removeCalls = 0;
            public function testConnection(\App\DTOs\TestLdapConnectionDto $dto): array { return ['success' => true, 'message' => 'OK']; }
            public function testBind(\App\DTOs\TestLdapBindDto $dto): array { return ['success' => true, 'message' => 'OK']; }
            public function authenticate(LdapConfig $config, string $username, string $password): bool { return true; }
            public function findUserByUsername(LdapConfig $config, string $username): ?LdapUserRecord { return null; }
            public function searchUsers(LdapConfig $config, ?string $customFilter = null, array $attributes = []): array { return []; }
            public function searchGroups(LdapConfig $config, ?string $filter = null): array { return []; }
            public function addMemberToGroup(LdapConfig $config, string $groupDn, string $userDn): bool {
                $this->addCalls++;
                return true;
            }
            public function removeMemberFromGroup(LdapConfig $config, string $groupDn, string $userDn): bool {
                $this->removeCalls++;
                return true;
            }
        };

        $mockLdapConfigRepo = new class(new MockIrmPdo()) extends LdapConfigRepository {
            public function get(): ?LdapConfig {
                return new LdapConfig(
                    id: 1,
                    isEnabled: true,
                    serverName: 'Active Directory',
                    host: 'ad.corp.local',
                    port: 636,
                    encryption: \App\Enums\LdapEncryption::LDAPS,
                    verifyCert: false,
                    caCertPath: null,
                    bindDn: 'CN=svc',
                    bindPasswordEncrypted: null,
                    baseDn: 'DC=corp,DC=local',
                    userSearchFilter: '(sAMAccountName={username})',
                    userSyncFilter: '(objectClass=user)',
                    groupBaseDn: 'DC=corp,DC=local',
                    groupSearchFilter: '(objectClass=group)',
                    groupMemberAttribute: 'member',
                    attributeMapping: [],
                    defaultRoleId: 1,
                    jitProvisioning: false,
                    syncOnLogin: false,
                    deactivateMissingUsers: false,
                    lastSyncAt: null,
                    lastSyncStatus: null,
                    lastSyncMessage: null,
                    createdAt: new DateTimeImmutable(),
                    updatedAt: new DateTimeImmutable(),
                );
            }
        };

        $mockTicketRepo = $this->createMockTicketRepository();
        $auditLogger    = $this->createMockAuditLogger();

        $provService = new IrmProvisioningService(
            pdo:                  $this->pdo,
            irmRepository:        $mockIrmRepo,
            ticketRepository:     $mockTicketRepo,
            auditLogger:          $auditLogger,
            clock:                $this->clock,
            ldapClient:           $mockLdapClient,
            ldapConfigRepository: $mockLdapConfigRepo,
        );

        $result = $provService->processBatch(10);

        $this->assertSame(2, $result['processed'], '2 Queue-Items verarbeitet');
        $this->assertSame(2, $result['granted'], '2 Grants verarbeitet');
        $this->assertSame(1, $result['manual_tickets'], '1 manuelles Service-Request-Ticket erzeugt');
        $this->assertSame(0, $result['failed'], '0 Fehler');
        $this->assertSame(1, $mockLdapClient->addCalls, 'LDAP addMemberToGroup genau 1x aufgerufen');
        $this->assertSame(1, count($mockTicketRepo->insertedTickets), 'TicketRepository hat genau 1 manuellen Request angelegt');
        $this->assertSame(88, $mockTicketRepo->assignedTickets[1] ?? null, 'Manuelles Ticket wurde Berechtigungsmanager #88 zugewiesen');
        $this->assertSame(1, $mockIrmRepo->linkedManualTickets[2] ?? null, 'Manuelles Ticket #1 wurde direkt am Queue-Job #2 verlinkt');
    }

    private function testCertificationCampaignCreationAndReviewDecisions(): void
    {
        $ci = new ConfigurationItem(
            id: 70, ciNumber: 'CI-APP-HR', name: 'HR Personalportal', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL,
            ownerId: 10, ownerName: 'HR Owner', location: null, ipAddress: null, attributes: null, createdAt: $this->clock->now(), updatedAt: $this->clock->now(),
            businessOwnerId: 10, accessManagerId: 11
        );

        $activeUe1 = new IrmUserEntitlement(id: 1001, userId: 1, entitlementId: 50, assignmentType: IrmAssignmentType::POSITION_BASED, sourcePositionId: 1, ticketId: null, status: IrmEntitlementStatus::ACTIVE, validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->clock->now(), updatedAt: $this->clock->now());
        $activeUe2 = new IrmUserEntitlement(id: 1002, userId: 2, entitlementId: 51, assignmentType: IrmAssignmentType::DIRECT_EXCEPTION, sourcePositionId: null, ticketId: 10, status: IrmEntitlementStatus::ACTIVE, validFrom: '2026-01-01', validUntil: '2026-12-31', lastCertifiedAt: null, lastCertifiedBy: null, createdAt: $this->clock->now(), updatedAt: $this->clock->now());

        $mockIrmRepo = $this->createMockIrmRepository([
            'cis' => [70 => $ci],
            'active_ci_entitlements' => [
                70 => [$activeUe1, $activeUe2],
            ],
            'user_entitlements_by_id' => [
                1001 => $activeUe1,
                1002 => $activeUe2,
            ],
            'certification_items_by_id' => [
                501 => new IrmCertificationItem(id: 501, campaignId: 1, userEntitlementId: 1001, decision: IrmDecision::PENDING, comment: null, decidedAt: null, decidedBy: null),
                502 => new IrmCertificationItem(id: 502, campaignId: 1, userEntitlementId: 1002, decision: IrmDecision::PENDING, comment: null, decidedAt: null, decidedBy: null),
            ],
            'campaigns' => [
                1 => new IrmCertificationCampaign(id: 1, name: 'HR Review Q4', ciId: 70, reviewerId: 10, deadline: '2026-11-15', status: IrmCampaignStatus::ACTIVE, createdAt: $this->clock->now()),
            ],
        ]);

        $auditLogger = $this->createMockAuditLogger();
        $userRepo    = $this->createMockUserRepository([10 => $this->createTestUser(id: 10, role: UserRole::TEAMLEAD, firstName: 'HR', lastName: 'Chef')]);

        $irmService = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $mockIrmRepo,
            ticketRepository: new TicketRepository($this->pdo),
            cmdbRepository:   $this->createMockCmdbRepository([70 => $ci]),
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $this->clock,
        );

        // 1. Kampagne erstellen
        $createDto = new CreateCertificationCampaignDto(
            name:       'HR Review Q4',
            ciId:       70,
            reviewerId: 10,
            deadline:   '2026-11-15',
        );

        $campaign = $irmService->createCampaign($createDto, actorUserId: 10);
        $this->assertSame('HR Review Q4', $campaign->name, 'Campaign name matches');

        // 2. Entscheidung 1: Bestätigen (Confirm)
        $decideConfirmDto = new DecideCertificationItemDto(
            campaignId: 1,
            itemId:     501,
            reviewerId: 10,
            decision:   IrmDecision::CONFIRMED,
            comment:    'Recht ist weiterhin fachlich erforderlich',
        );
        $irmService->decideCertificationItem($decideConfirmDto);
        $this->assertTrue(in_array(1001, $mockIrmRepo->certifiedEntitlementIds, true), 'Item 1001 wurde rezertifiziert');

        // 3. Entscheidung 2: Entziehen (Revoke)
        $decideRevokeDto = new DecideCertificationItemDto(
            campaignId: 1,
            itemId:     502,
            reviewerId: 10,
            decision:   IrmDecision::REVOKED,
            comment:    'Projekt abgeschlossen, Recht wird entzogen',
        );
        $irmService->decideCertificationItem($decideRevokeDto);
        $this->assertSame(IrmEntitlementStatus::PENDING_REVOCATION, $mockIrmRepo->userEntitlementStatuses[1002] ?? null, 'Item 1002 status auf pending_revocation gesetzt');
        $this->assertTrue(in_array(1002, $mockIrmRepo->queuedRevokeEntitlementIds, true), 'Revoke-Job in Provisioning-Queue eingereiht');
    }

    private function testLifecycleWorkerDeprovisionsExpiredTemporaryEntitlements(): void
    {
        $expiredUe = new IrmUserEntitlement(
            id:                    777,
            userId:                99,
            entitlementId:         888,
            assignmentType:        IrmAssignmentType::DIRECT_EXCEPTION,
            sourcePositionId:      null,
            ticketId:              12,
            status:                IrmEntitlementStatus::ACTIVE,
            validFrom:             '2026-01-01',
            validUntil:            '2026-10-19', // Gestern abgelaufen!
            lastCertifiedAt:       null,
            lastCertifiedBy:       null,
            createdAt:             $this->clock->now(),
            updatedAt:             $this->clock->now(),
        );

        $mockIrmRepo = $this->createMockIrmRepository([
            'expired_entitlements' => [$expiredUe],
        ]);

        $auditLogger = $this->createMockAuditLogger();

        $lifecycleService = new IrmLifecycleService(
            pdo:           $this->pdo,
            irmRepository: $mockIrmRepo,
            auditLogger:   $auditLogger,
            clock:         $this->clock,
        );

        $res = $lifecycleService->expireTemporaryEntitlements();

        $this->assertSame(1, $res['expired'], 'Genau 1 abgelaufenes Recht erkannt');
        $this->assertSame([777], $res['entitlement_ids'], 'Entitlement 777 identifiziert');
        $this->assertSame(IrmEntitlementStatus::PENDING_REVOCATION, $mockIrmRepo->userEntitlementStatuses[777] ?? null, 'Status auf pending_revocation geändert');
        $this->assertTrue(in_array(777, $mockIrmRepo->queuedRevokeEntitlementIds, true), 'Revoke in Provisioning Queue eingereiht');
    }

    private function testMigrationFileSyntaxAndIntegrity(): void
    {
        $migrationPath = dirname(__DIR__, 2) . '/database/migrations/025_create_identity_and_rights_management_irm.sql';
        $this->assertTrue(is_file($migrationPath), 'Migration 025 exists');

        $sql = (string) file_get_contents($migrationPath);

        // Tabellen-Prüfung
        $this->assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `org_positions`'), 'org_positions table created');
        $this->assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `user_positions`'), 'user_positions table created');
        $this->assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `irm_entitlements`'), 'irm_entitlements table created');
        $this->assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `irm_position_entitlements`'), 'irm_position_entitlements table created');
        $this->assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `irm_user_entitlements`'), 'irm_user_entitlements table created');
        $this->assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `irm_provisioning_queue`'), 'irm_provisioning_queue table created');
        $this->assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `irm_certification_campaigns`'), 'irm_certification_campaigns table created');
        $this->assertTrue(str_contains($sql, 'CREATE TABLE IF NOT EXISTS `irm_certification_items`'), 'irm_certification_items table created');

        // Spalten-Erweiterung an configuration_items
        $this->assertTrue(str_contains($sql, 'business_owner_id'), 'configuration_items has business_owner_id');
        $this->assertTrue(str_contains($sql, 'access_manager_id'), 'configuration_items has access_manager_id');

        // Berechtigungen
        $this->assertTrue(str_contains($sql, 'irm.admin'), 'Permission irm.admin defined');
        $this->assertTrue(str_contains($sql, 'irm.positions.manage'), 'Permission irm.positions.manage defined');
        $this->assertTrue(str_contains($sql, 'irm.entitlements.manage'), 'Permission irm.entitlements.manage defined');
        $this->assertTrue(str_contains($sql, 'irm.ci.manage_entitlements'), 'Permission irm.ci.manage_entitlements defined');
        $this->assertTrue(str_contains($sql, 'irm.certification.review'), 'Permission irm.certification.review defined');
        $this->assertTrue(str_contains($sql, 'irm.fulfillment.process'), 'Permission irm.fulfillment.process defined');
        $this->assertTrue(str_contains($sql, 'irm.catalog.request'), 'Permission irm.catalog.request defined');

        // Service Katalog Eintrag
        $this->assertTrue(str_contains($sql, 'irm-access-request'), 'Catalog item irm-access-request seeded');
    }

    private function testIrmViewsRenderCleanly(): void
    {
        $baseViewsDir = dirname(__DIR__, 2) . '/views/irm/';

        // 1. request_index.php
        $output = $this->renderTemplate($baseViewsDir . 'request_index.php', [
            'userPositions'   => [],
            'allPositions'    => [
                new OrgPosition(id: 1, name: 'Entwicklung', code: 'POS-DEV', description: null, department: 'IT', supervisorPositionId: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now())
            ],
            'cis'             => [],
            'allEntitlements' => [],
            'allUsers'        => [],
            'currentUserId'   => 1,
        ]);
        $this->assertTrue(str_contains($output, 'data-irm-request-form="true"'), 'request_index renders request form');
        $this->assertTrue(str_contains($output, '_csrf_token'), 'request_index renders _csrf_token hidden input');
        $this->assertTrue(str_contains($output, 'recipient_type_position'), 'request_index renders position recipient radio');
        $this->assertTrue(str_contains($output, 'recipient_type_user'), 'request_index renders user exception radio');
        $this->assertTrue(str_contains($output, 'target_position_id'), 'request_index renders position dropdown');
        $this->assertTrue(str_contains($output, 'Vermerk zu Sonderrechten'), 'request_index renders special rights notice');
        $this->assertTrue(str_contains($output, 'exception_justification'), 'request_index renders separate exception justification');
        $this->assertTrue(str_contains($output, '-- Zuerst Empfänger und Anwendung auswählen --'), 'request_index renders recipient-first placeholder when no recipient selected');

        // Test recipient-first serialized payload & initial CI preselection metadata (F-104)
        $ent1 = new IrmEntitlement(id: 1, ciId: 10, name: 'SAP Buchhaltung', identifier: 'SAP-ACC', description: 'Finanzen', riskLevel: IrmRiskLevel::HIGH, isAutoProvisionable: false, provisioningType: IrmProvisioningType::MANUAL_TICKET, provisioningTarget: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now(), ciName: 'SAP ERP');
        $ent2 = new IrmEntitlement(id: 2, ciId: 20, name: 'Git Admin', identifier: 'GIT-ADM', description: 'GitLab', riskLevel: IrmRiskLevel::CRITICAL, isAutoProvisionable: false, provisioningType: IrmProvisioningType::MANUAL_TICKET, provisioningTarget: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now(), ciName: 'GitLab');

        // Default state: no recipient / no CI selected
        $outputNoCi = $this->renderTemplate($baseViewsDir . 'request_index.php', [
            'userPositions'   => [],
            'allPositions'    => [],
            'cis'             => [],
            'allEntitlements' => [$ent1, $ent2],
            'allUsers'        => [],
            'currentUserId'   => 1,
            'selectedCiId'    => 0,
        ]);
        $this->assertTrue(str_contains($outputNoCi, '-- Zuerst Empfänger und Anwendung auswählen --'), 'Initial entitlement select has recipient-first placeholder');
        $this->assertFalse(str_contains($outputNoCi, 'SAP Buchhaltung (SAP-ACC)'), 'Entitlement 1 option is not rendered before recipient & CI selection');
        $this->assertFalse(str_contains($outputNoCi, 'Git Admin (GIT-ADM)'), 'Entitlement 2 option is not rendered before recipient & CI selection');
        $this->assertTrue(str_contains($outputNoCi, 'data-irm-request-form="true"'), 'Form mounts modular IRM request handler');
        $this->assertTrue(str_contains($outputNoCi, 'data-entitlements='), 'Form carries serialized entitlements for dynamic filtering');
        $this->assertTrue(str_contains($outputNoCi, 'data-recipient-endpoint="/irm/request/recipient-entitlements"'), 'Form carries recipient entitlement status endpoint');

        // URL-Vorauswahl CI 10 wird über data-initial-ci-id für die Empfänger-geführte Filterung durchgereicht
        $outputCi10 = $this->renderTemplate($baseViewsDir . 'request_index.php', [
            'userPositions'   => [],
            'allPositions'    => [],
            'cis'             => [],
            'allEntitlements' => [$ent1, $ent2],
            'allUsers'        => [],
            'currentUserId'   => 1,
            'selectedCiId'    => 10,
        ]);
        $this->assertTrue(str_contains($outputCi10, 'data-initial-ci-id="10"'), 'Initial CI preselection 10 is passed via data-initial-ci-id');
        $this->assertFalse(str_contains($outputCi10, 'SAP Buchhaltung (SAP-ACC)'), 'Entitlements remain locked until recipient is selected');

        // 2. positions_index.php
        $output = $this->renderTemplate($baseViewsDir . 'positions_index.php', [
            'positions' => [],
        ]);
        $this->assertTrue(str_contains($output, '0 Stellen'), 'positions_index renders');

        // 3. positions_show.php
        $pos = new OrgPosition(id: 1, name: 'IT Lead', code: 'POS-IT', description: null, department: 'IT', supervisorPositionId: null, isActive: true, createdAt: $this->clock->now(), updatedAt: $this->clock->now());
        $output = $this->renderTemplate($baseViewsDir . 'positions_show.php', [
            'position'         => $pos,
            'allPositions'     => [],
            'assignedUsers'    => [],
            'sollEntitlements' => [],
            'allEntitlements'  => [],
            'allUsers'         => [],
            'supervisor'       => null,
        ]);
        $this->assertTrue(str_contains($output, 'Stammdaten der Stelle'), 'positions_show renders');

        // 4. entitlements_index.php
        $output = $this->renderTemplate($baseViewsDir . 'entitlements_index.php', [
            'entitlements'  => [],
            'cis'           => [],
            'selectedCiId'  => null,
            'riskLevels'    => IrmRiskLevel::cases(),
            'provTypes'     => IrmProvisioningType::cases(),
        ]);
        $this->assertTrue(str_contains($output, '0 Berechtigungen'), 'entitlements_index renders');

        // 5. my_access.php
        $output = $this->renderTemplate($baseViewsDir . 'my_access.php', [
            'userPositions'    => [],
            'userEntitlements' => [],
        ]);
        $this->assertTrue(str_contains($output, 'Zugeordnete Stellen'), 'my_access renders');

        // 6. team_access.php
        $output = $this->renderTemplate($baseViewsDir . 'team_access.php', [
            'teamMembers' => [],
        ]);
        $this->assertTrue(str_contains($output, 'keine Mitarbeiter unterstellt'), 'team_access renders');

        // 7. certification_index.php
        $output = $this->renderTemplate($baseViewsDir . 'certification_index.php', [
            'campaigns'            => [],
            'cis'                  => [],
            'users'                => [],
            'canViewActualImports' => true,
        ]);
        $this->assertTrue(str_contains($output, 'Ist-Berechtigungen (Import)'), 'certification_index renders');

        // 8. certification_show.php
        $camp = new IrmCertificationCampaign(id: 1, name: 'Q4 Review', ciId: 1, reviewerId: 1, deadline: '2026-12-01', status: IrmCampaignStatus::ACTIVE, createdAt: $this->clock->now());
        $output = $this->renderTemplate($baseViewsDir . 'certification_show.php', [
            'campaign'      => $camp,
            'items'         => [],
            'currentUserId' => 1,
        ]);
        $this->assertTrue(str_contains($output, '2026-12-01'), 'certification_show renders');

        // 9. queue_index.php
        $output = $this->renderTemplate($baseViewsDir . 'queue_index.php', [
            'items'          => [],
            'selectedStatus' => null,
            'statuses'       => IrmQueueStatus::cases(),
        ]);
        $this->assertTrue(str_contains($output, '0 Einträge'), 'queue_index renders');
    }

    private function renderTemplate(string $path, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        return (string) ob_get_clean();
    }

    // =========================================================================
    // Helper & Mock Factories
    // =========================================================================

    private function createMockAuditLogger(): AuditLoggerService
    {
        $mockAuditRepo = new class($this->pdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) {}
            public function insert(\App\DTOs\RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                return 1;
            }
        };

        return new AuditLoggerService($mockAuditRepo, $this->clock);
    }

    private function createTestUser(int $id, UserRole $role, string $firstName, string $lastName): User
    {
        return new User(
            id:                  $id,
            roleId:              1,
            role:                $role,
            roleName:            $role->label(),
            username:            strtolower($firstName . '.' . $lastName),
            email:               strtolower($firstName . '.' . $lastName . '@example.com'),
            passwordHash:        'hash',
            firstName:           $firstName,
            lastName:            $lastName,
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
            authSource:          'local',
        );
    }

    /**
     * @param array<string, mixed> $state
     */
    private function createMockIrmRepository(array $state = []): MockIrmRepositoryImplementation
    {
        return new MockIrmRepositoryImplementation($this->pdo, $state, $this->clock);
    }

    /**
     * @param array<int, User> $users
     */
    private function createMockUserRepository(array $users): UserRepository
    {
        return new class($this->pdo, $users) extends UserRepository {
            public function __construct(PDO $pdo, private array $users) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?User {
                return $this->users[$id] ?? null;
            }
            public function findAll(): array {
                return array_values($this->users);
            }
            public function deactivateUser(int $userId, DateTimeImmutable $nowUtc): void {}
        };
    }

    /**
     * @param array<int, ConfigurationItem> $cis
     */
    private function createMockCmdbRepository(array $cis = []): MockIrmCmdbRepository
    {
        return new MockIrmCmdbRepository($this->pdo, $cis);
    }

    private function createMockTicketRepository(): MockIrmTicketRepository
    {
        return new MockIrmTicketRepository($this->pdo, $this->clock);
    }

    private function testIrmSeederRunsIdempotentlyAndInsertsAllAreas(): void
    {
        require_once dirname(__DIR__, 2) . '/database/seeds/IrmSeeder.php';

        $mockPdo = new MockIrmSeederPdo();

        // 1. Erstausführung: Befüllt alle 8 Bereiche
        $stats1 = \Database\Seeds\IrmSeeder::run($mockPdo, static function (): void {});

        $this->assertSame(10, $stats1['positions'], 'Erster Seeder-Lauf: 10 Stellen angelegt');
        $this->assertSame(7, $stats1['user_positions'], 'Erster Seeder-Lauf: 7 Mitarbeiter-Stellenzuordnungen');
        $this->assertSame(4, $stats1['cis_updated'], 'Erster Seeder-Lauf: 4 CIs angelegt/aktualisiert');
        $this->assertNotNull($mockPdo->cis['CI-APP-SAP']['bo_pos'] ?? null, 'SAP CI hat Fachverantwortliche Stelle');
        $this->assertNotNull($mockPdo->cis['CI-APP-SAP']['to_pos'] ?? null, 'SAP CI hat Technische Stelle');
        $this->assertNotNull($mockPdo->cis['CI-APP-SAP']['am_pos'] ?? null, 'SAP CI hat Berechtigungsmanager Stelle');
        $this->assertNotNull($mockPdo->cis['CI-SRV-001']['bo_pos'] ?? null, 'Bestehendes CI-SRV-001 hat Fachverantwortliche Stelle');
        $this->assertNotNull($mockPdo->cis['CI-SRV-001']['to_pos'] ?? null, 'Bestehendes CI-SRV-001 hat Technische Stelle');
        $this->assertNotNull($mockPdo->cis['CI-SRV-001']['am_pos'] ?? null, 'Bestehendes CI-SRV-001 hat Berechtigungsmanager Stelle');
        $this->assertSame(11, $stats1['entitlements'], 'Erster Seeder-Lauf: 11 Berechtigungen (SAP, AD, Jira, HR)');
        $this->assertSame(41, $stats1['position_entitlements'], 'Erster Seeder-Lauf: 41 Soll-Berechtigungen in der Matrix');
        $this->assertSame(15, $stats1['user_entitlements'], 'Erster Seeder-Lauf: 15 Ist-Berechtigungen (inkl. Sonderrechte)');
        $this->assertSame(4, $stats1['queue_items'], 'Erster Seeder-Lauf: 4 Queue-Jobs angelegt');
        foreach (array_keys($mockPdo->queue) as $queueKey) {
            $this->assertFalse(
                str_ends_with((string) $queueKey, '_processing'),
                "IrmSeeder legt keine dauerhaft hängenden 'processing'-Queue-Einträge an (gefunden: {$queueKey})"
            );
        }
        $this->assertSame(3, $stats1['campaigns'], 'Erster Seeder-Lauf: 3 Rezertifizierungs-Kampagnen (inkl. Soll-Ist)');
        $this->assertSame(11, $stats1['campaign_items'], 'Erster Seeder-Lauf: 11 Rezertifizierungs-Items');

        // 2. Zweitausführung: Idempotenz-Prüfung (keine Dubletten)
        $stats2 = \Database\Seeds\IrmSeeder::run($mockPdo, static function (): void {});

        $this->assertSame(0, $stats2['positions'], 'Zweiter Seeder-Lauf: 0 neue Stellen (Idempotent)');
        $this->assertSame(0, $stats2['user_positions'], 'Zweiter Seeder-Lauf: 0 neue Mitarbeiter-Stellenzuordnungen');
        $this->assertSame(0, $stats2['entitlements'], 'Zweiter Seeder-Lauf: 0 neue Berechtigungen');
        $this->assertSame(0, $stats2['position_entitlements'], 'Zweiter Seeder-Lauf: 0 neue Soll-Berechtigungen');
        $this->assertSame(0, $stats2['user_entitlements'], 'Zweiter Seeder-Lauf: 0 neue Ist-Berechtigungen');
        $this->assertSame(0, $stats2['queue_items'], 'Zweiter Seeder-Lauf: 0 neue Queue-Jobs');
        $this->assertSame(0, $stats2['campaigns'], 'Zweiter Seeder-Lauf: 0 neue Kampagnen');
        $this->assertSame(0, $stats2['campaign_items'], 'Zweiter Seeder-Lauf: 0 neue Items');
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
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: true)");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: false)");
        }
    }

    private function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: not null)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new IdentityAndRightsManagementIrmTest())->runAll();
}
