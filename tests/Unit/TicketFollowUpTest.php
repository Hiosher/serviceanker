<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\EnqueueMailDto;
use App\DTOs\Macro\CreateTicketMacroDto;
use App\DTOs\Macro\ExecuteMacroDto;
use App\DTOs\Macro\MacroActionDefinitionDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ResolveTicketFollowUpDto;
use App\DTOs\SetTicketFollowUpDto;
use App\DTOs\TicketFilterDto;
use App\DTOs\TicketFollowUpConfigDto;
use App\Enums\Impact;
use App\Enums\MacroActionType;
use App\Enums\NotificationEvent;
use App\Enums\Priority;
use App\Enums\SystemEmailTemplate;
use App\Enums\TicketFollowUpStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\Holiday;
use App\Models\ServiceCenter;
use App\Models\SlaProfile;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketFollowUp;
use App\Models\TicketMacro;
use App\Models\TicketMacroAction;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CannedResponseRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketFollowUpRepository;
use App\Repositories\TicketMacroRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\CannedResponseService;
use App\Services\DatabaseMigrationService;
use App\Services\MacroExecutionService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use App\Services\NotificationPreferenceService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;
use App\Services\TicketFollowUpService;
use App\Services\TicketStateMachine;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\FixedClockF122')) {
    final class FixedClockF122 implements ClockInterface
    {
        public function __construct(private DateTimeImmutable $now) {}

        public function now(): DateTimeImmutable
        {
            return $this->now;
        }

        public function advanceTo(DateTimeImmutable $newNow): void
        {
            $this->now = $newNow;
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryStatementF122')) {
    final class InMemoryStatementF122 extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows = [];
        private int $cursor = 0;
        private int $affected = 0;

        /**
         * @param callable(array<string, mixed>): array{rows: list<array<string, mixed>>, affected: int} $executor
         */
        public function __construct(private $executor) {}

        public function execute(?array $params = null): bool
        {
            $result = ($this->executor)($params ?? []);
            $this->rows = $result['rows'];
            $this->affected = $result['affected'];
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

        public function fetchColumn(int $column = 0): mixed
        {
            if (!isset($this->rows[$this->cursor])) {
                return false;
            }
            $row = array_values($this->rows[$this->cursor++]);
            return $row[$column] ?? false;
        }

        public function rowCount(): int
        {
            return $this->affected;
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryPdoF122')) {
    final class InMemoryPdoF122 extends PDO
    {
        /** @var array<string, string> */
        public array $settings = [];
        public bool $inTx = false;
        /** @var list<array{sql: string, params: array<string, mixed>}> */
        public array $executedQueries = [];

        public function __construct() {}

        public function getAttribute(int $attribute): mixed
        {
            if ($attribute === PDO::ATTR_DRIVER_NAME) {
                return 'mysql';
            }
            return null;
        }

        public function beginTransaction(): bool
        {
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return '1';
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $normalized = preg_replace('/\s+/', ' ', trim($query)) ?? $query;

            return new InMemoryStatementF122(function (array $params) use ($normalized): array {
                $this->executedQueries[] = ['sql' => $normalized, 'params' => $params];

                if (stripos($normalized, 'FROM `system_settings`') !== false && stripos($normalized, 'SELECT COUNT(*)') !== false) {
                    $key = (string) ($params[':key'] ?? '');
                    return ['rows' => [[isset($this->settings[$key]) ? 1 : 0]], 'affected' => 0];
                }

                if (stripos($normalized, 'FROM `system_settings`') !== false && stripos($normalized, 'SELECT `setting_key`') !== false) {
                    $rows = [];
                    foreach ($params as $val) {
                        $k = (string) $val;
                        if (array_key_exists($k, $this->settings)) {
                            $rows[] = ['setting_key' => $k, 'setting_value' => $this->settings[$k]];
                        }
                    }
                    return ['rows' => $rows, 'affected' => count($rows)];
                }

                if (stripos($normalized, 'UPDATE `system_settings`') !== false || stripos($normalized, 'INSERT INTO `system_settings`') !== false) {
                    $key = (string) ($params[':key'] ?? '');
                    $this->settings[$key] = (string) ($params[':val'] ?? '');
                    return ['rows' => [], 'affected' => 1];
                }

                if (stripos($normalized, 'SELECT COUNT(*)') !== false) {
                    return ['rows' => [[0]], 'affected' => 0];
                }

                return ['rows' => [], 'affected' => 0];
            });
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryTicketRepoF122')) {
    final class InMemoryTicketRepoF122 extends TicketRepository
    {
        /** @var array<int, Ticket> */
        public array $tickets = [];
        /** @var array<int, list<TicketComment>> */
        public array $comments = [];
        /** @var list<array{ticket_id: int, author_name: ?string, is_requester: bool}> */
        public array $activities = [];
        /** @var list<array{ticket_id: int, user_id: int}> */
        public array $reads = [];
        public int $nextCommentId = 1;
        public bool $forceVersionConflict = false;

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function findById(int $id): ?Ticket
        {
            return $this->tickets[$id] ?? null;
        }

        public function updateStatusWithOptimisticLock(
            int $ticketId,
            TicketStatus $newStatus,
            ?string $resolutionSummary,
            ?DateTimeImmutable $resolvedAtUtc,
            ?DateTimeImmutable $closedAtUtc,
            int $expectedVersion,
            DateTimeImmutable $nowUtc,
        ): bool {
            if ($this->forceVersionConflict) {
                return false;
            }
            $t = $this->tickets[$ticketId] ?? null;
            if ($t === null || $t->version !== $expectedVersion) {
                return false;
            }
            $this->tickets[$ticketId] = $this->cloneTicket(
                $t,
                status:            $newStatus,
                resolutionSummary: $resolutionSummary,
                resolvedAt:        $resolvedAtUtc,
                closedAt:          $closedAtUtc,
                version:           $t->version + 1,
                updatedAt:         $nowUtc,
            );
            return true;
        }

        public function insertSystemComment(int $ticketId, string $body, DateTimeImmutable $nowUtc, bool $isInternal = false): int
        {
            $id = $this->nextCommentId++;
            $this->comments[$ticketId][] = new TicketComment(
                id:         $id,
                ticketId:   $ticketId,
                authorId:   null,
                authorName: 'System',
                authorRole: UserRole::ADMIN,
                body:       $body,
                isInternal: $isInternal,
                createdAt:  $nowUtc,
            );
            return $id;
        }

        public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void
        {
            $this->activities[] = [
                'ticket_id'    => $ticketId,
                'author_name'  => $authorName,
                'is_requester' => $isRequester,
            ];
        }

        public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void
        {
            $this->reads[] = ['ticket_id' => $ticketId, 'user_id' => $userId];
        }

        public function syncFollowUpFields(
            int $ticketId,
            ?DateTimeImmutable $followUpAtUtc,
            ?TicketFollowUpStatus $followUpStatus,
            ?DateTimeImmutable $followUpSetAtUtc,
        ): void {
            $t = $this->tickets[$ticketId] ?? null;
            if ($t === null) {
                return;
            }
            $this->tickets[$ticketId] = $this->cloneTicket(
                $t,
                followUpAt:     $followUpAtUtc,
                followUpStatus: $followUpStatus,
                followUpSetAt:  $followUpSetAtUtc,
                replaceFollowUp: true,
            );
        }

        private function cloneTicket(
            Ticket $t,
            ?TicketStatus $status = null,
            ?string $resolutionSummary = null,
            ?DateTimeImmutable $resolvedAt = null,
            ?DateTimeImmutable $closedAt = null,
            ?int $version = null,
            ?DateTimeImmutable $updatedAt = null,
            ?DateTimeImmutable $followUpAt = null,
            ?TicketFollowUpStatus $followUpStatus = null,
            ?DateTimeImmutable $followUpSetAt = null,
            bool $replaceFollowUp = false,
        ): Ticket {
            return new Ticket(
                id:                  $t->id,
                ticketNumber:        $t->ticketNumber,
                type:                $t->type,
                catalogItemId:       $t->catalogItemId,
                catalogItemName:     $t->catalogItemName,
                requesterId:         $t->requesterId,
                requesterName:       $t->requesterName,
                requesterDepartment: $t->requesterDepartment,
                assignedAgentId:     $t->assignedAgentId,
                assignedAgentName:   $t->assignedAgentName,
                masterTicketId:      $t->masterTicketId,
                title:               $t->title,
                description:         $t->description,
                category:            $t->category,
                status:              $status ?? $t->status,
                impact:              $t->impact,
                urgency:             $t->urgency,
                priority:            $t->priority,
                customFields:        $t->customFields,
                resolutionSummary:   $resolutionSummary ?? $t->resolutionSummary,
                version:             $version ?? $t->version,
                resolvedAt:          $resolvedAt ?? $t->resolvedAt,
                closedAt:            $closedAt ?? $t->closedAt,
                createdAt:           $t->createdAt,
                updatedAt:           $updatedAt ?? $t->updatedAt,
                slaProfileId:        $t->slaProfileId,
                serviceCenterId:     $t->serviceCenterId,
                serviceCenterName:   $t->serviceCenterName,
                requesterEmail:      $t->requesterEmail,
                followUpAt:          $replaceFollowUp ? $followUpAt : $t->followUpAt,
                followUpStatus:      $replaceFollowUp ? $followUpStatus : $t->followUpStatus,
                followUpSetAt:       $replaceFollowUp ? $followUpSetAt : $t->followUpSetAt,
            );
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryFollowUpRepoF122')) {
    final class InMemoryFollowUpRepoF122 extends TicketFollowUpRepository
    {
        /** @var array<int, TicketFollowUp> */
        public array $rows = [];
        public int $nextId = 1;

        public function __construct(PDO $pdo, private InMemoryTicketRepoF122 $ticketRepo)
        {
            parent::__construct($pdo);
        }

        public function hasTable(): bool
        {
            return true;
        }

        public function hasTicketFollowUpColumns(): bool
        {
            return true;
        }

        public function findById(int $id): ?TicketFollowUp
        {
            return $this->rows[$id] ?? null;
        }

        public function findActiveByTicketId(int $ticketId): ?TicketFollowUp
        {
            $found = null;
            foreach ($this->rows as $row) {
                if ($row->ticketId === $ticketId && $row->isActive()) {
                    if ($found === null || $row->id > $found->id) {
                        $found = $row;
                    }
                }
            }
            return $found;
        }

        public function findActiveByTicketIds(array $ticketIds): array
        {
            $map = [];
            foreach ($ticketIds as $tid) {
                $active = $this->findActiveByTicketId((int) $tid);
                if ($active !== null) {
                    $map[(int) $tid] = $active;
                }
            }
            return $map;
        }

        public function findHistoryByTicketId(int $ticketId, int $limit = 15): array
        {
            $items = array_values(array_filter($this->rows, static fn(TicketFollowUp $f): bool => $f->ticketId === $ticketId));
            usort($items, static fn(TicketFollowUp $a, TicketFollowUp $b): int => $b->id <=> $a->id);
            return array_slice($items, 0, max(1, $limit));
        }

        public function insert(
            int $ticketId,
            DateTimeImmutable $dueAtUtc,
            ?string $note,
            bool $autoResumeOnDue,
            bool $cancelOnReply,
            ?int $createdByUserId,
            string $historyJson,
            DateTimeImmutable $nowUtc,
        ): int {
            $id = $this->nextId++;
            $history = json_decode($historyJson, true);
            $this->rows[$id] = new TicketFollowUp(
                id:               $id,
                ticketId:         $ticketId,
                status:           TicketFollowUpStatus::SCHEDULED,
                dueAt:            $dueAtUtc->setTimezone(new DateTimeZone('UTC')),
                note:             $note,
                autoResumeOnDue:  $autoResumeOnDue,
                cancelOnReply:    $cancelOnReply,
                createdByUserId:  $createdByUserId,
                createdByName:    $createdByUserId !== null ? 'User #' . $createdByUserId : null,
                updatedByUserId:  $createdByUserId,
                updatedByName:    $createdByUserId !== null ? 'User #' . $createdByUserId : null,
                triggeredAt:      null,
                notifiedAt:       null,
                resolvedAt:       null,
                resolvedByUserId: null,
                resolvedByName:   null,
                resolutionReason: null,
                rescheduleCount:  0,
                history:          is_array($history) ? $history : [],
                createdAt:        $nowUtc,
                updatedAt:        $nowUtc,
            );
            return $id;
        }

        public function updateActive(
            int $id,
            DateTimeImmutable $dueAtUtc,
            ?string $note,
            bool $autoResumeOnDue,
            bool $cancelOnReply,
            ?int $updatedByUserId,
            int $rescheduleCount,
            string $historyJson,
            DateTimeImmutable $nowUtc,
        ): bool {
            $cur = $this->rows[$id] ?? null;
            if ($cur === null || !$cur->isActive()) {
                return false;
            }
            $history = json_decode($historyJson, true);
            $this->rows[$id] = new TicketFollowUp(
                id:               $cur->id,
                ticketId:         $cur->ticketId,
                status:           TicketFollowUpStatus::SCHEDULED,
                dueAt:            $dueAtUtc->setTimezone(new DateTimeZone('UTC')),
                note:             $note,
                autoResumeOnDue:  $autoResumeOnDue,
                cancelOnReply:    $cancelOnReply,
                createdByUserId:  $cur->createdByUserId,
                createdByName:    $cur->createdByName,
                updatedByUserId:  $updatedByUserId,
                updatedByName:    $updatedByUserId !== null ? 'User #' . $updatedByUserId : null,
                triggeredAt:      null,
                notifiedAt:       null,
                resolvedAt:       null,
                resolvedByUserId: null,
                resolvedByName:   null,
                resolutionReason: null,
                rescheduleCount:  $rescheduleCount,
                history:          is_array($history) ? $history : [],
                createdAt:        $cur->createdAt,
                updatedAt:        $nowUtc,
            );
            return true;
        }

        public function markResolved(
            int $id,
            TicketFollowUpStatus $targetStatus,
            ?int $resolvedByUserId,
            string $resolutionReason,
            string $historyJson,
            DateTimeImmutable $nowUtc,
        ): bool {
            $cur = $this->rows[$id] ?? null;
            if ($cur === null || !$cur->isActive()) {
                return false;
            }
            $history = json_decode($historyJson, true);
            $this->rows[$id] = new TicketFollowUp(
                id:               $cur->id,
                ticketId:         $cur->ticketId,
                status:           $targetStatus,
                dueAt:            $cur->dueAt,
                note:             $cur->note,
                autoResumeOnDue:  $cur->autoResumeOnDue,
                cancelOnReply:    $cur->cancelOnReply,
                createdByUserId:  $cur->createdByUserId,
                createdByName:    $cur->createdByName,
                updatedByUserId:  $cur->updatedByUserId,
                updatedByName:    $cur->updatedByName,
                triggeredAt:      $cur->triggeredAt,
                notifiedAt:       $cur->notifiedAt,
                resolvedAt:       $nowUtc,
                resolvedByUserId: $resolvedByUserId,
                resolvedByName:   $resolvedByUserId !== null ? 'User #' . $resolvedByUserId : null,
                resolutionReason: $resolutionReason,
                rescheduleCount:  $cur->rescheduleCount,
                history:          is_array($history) ? $history : [],
                createdAt:        $cur->createdAt,
                updatedAt:        $nowUtc,
            );
            return true;
        }

        public function claimScheduledAsDue(int $id, string $historyJson, DateTimeImmutable $nowUtc): bool
        {
            $cur = $this->rows[$id] ?? null;
            if ($cur === null || $cur->status !== TicketFollowUpStatus::SCHEDULED || $cur->triggeredAt !== null) {
                return false;
            }
            $history = json_decode($historyJson, true);
            $this->rows[$id] = new TicketFollowUp(
                id:               $cur->id,
                ticketId:         $cur->ticketId,
                status:           TicketFollowUpStatus::DUE,
                dueAt:            $cur->dueAt,
                note:             $cur->note,
                autoResumeOnDue:  $cur->autoResumeOnDue,
                cancelOnReply:    $cur->cancelOnReply,
                createdByUserId:  $cur->createdByUserId,
                createdByName:    $cur->createdByName,
                updatedByUserId:  $cur->updatedByUserId,
                updatedByName:    $cur->updatedByName,
                triggeredAt:      $nowUtc,
                notifiedAt:       $cur->notifiedAt,
                resolvedAt:       null,
                resolvedByUserId: null,
                resolvedByName:   null,
                resolutionReason: null,
                rescheduleCount:  $cur->rescheduleCount,
                history:          is_array($history) ? $history : [],
                createdAt:        $cur->createdAt,
                updatedAt:        $nowUtc,
            );
            return true;
        }

        public function markNotified(int $id, DateTimeImmutable $nowUtc): void
        {
            $cur = $this->rows[$id] ?? null;
            if ($cur === null || $cur->notifiedAt !== null) {
                return;
            }
            $this->rows[$id] = new TicketFollowUp(
                id:               $cur->id,
                ticketId:         $cur->ticketId,
                status:           $cur->status,
                dueAt:            $cur->dueAt,
                note:             $cur->note,
                autoResumeOnDue:  $cur->autoResumeOnDue,
                cancelOnReply:    $cur->cancelOnReply,
                createdByUserId:  $cur->createdByUserId,
                createdByName:    $cur->createdByName,
                updatedByUserId:  $cur->updatedByUserId,
                updatedByName:    $cur->updatedByName,
                triggeredAt:      $cur->triggeredAt,
                notifiedAt:       $nowUtc,
                resolvedAt:       $cur->resolvedAt,
                resolvedByUserId: $cur->resolvedByUserId,
                resolvedByName:   $cur->resolvedByName,
                resolutionReason: $cur->resolutionReason,
                rescheduleCount:  $cur->rescheduleCount,
                history:          $cur->history,
                createdAt:        $cur->createdAt,
                updatedAt:        $nowUtc,
            );
        }

        public function syncTicketColumns(
            int $ticketId,
            ?DateTimeImmutable $followUpAtUtc,
            ?TicketFollowUpStatus $followUpStatus,
            ?DateTimeImmutable $followUpSetAtUtc,
        ): void {
            $this->ticketRepo->syncFollowUpFields($ticketId, $followUpAtUtc, $followUpStatus, $followUpSetAtUtc);
        }

        public function findScheduledDueBefore(DateTimeImmutable $nowUtc, int $limit = 200): array
        {
            $items = [];
            foreach ($this->rows as $row) {
                if ($row->status === TicketFollowUpStatus::SCHEDULED && $row->triggeredAt === null && $row->dueAt <= $nowUtc) {
                    $items[] = $row;
                }
            }
            usort($items, static fn(TicketFollowUp $a, TicketFollowUp $b): int => [$a->dueAt, $a->id] <=> [$b->dueAt, $b->id]);
            return array_slice($items, 0, max(1, $limit));
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryAuditLogRepoF122')) {
    final class InMemoryAuditLogRepoF122 extends AuditLogRepository
    {
        /** @var list<RecordAuditLogDto> */
        public array $entries = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
        {
            $this->entries[] = $dto;
            return count($this->entries);
        }
    }
}

if (!class_exists('Tests\Unit\InMemorySlaRepoF122')) {
    final class InMemorySlaRepoF122 extends SlaRepository
    {
        /** @var list<EnqueueMailDto> */
        public array $mails = [];
        /** @var array<int, SlaProfile> */
        public array $profiles = [];
        /** @var array<string, list<Holiday>> */
        public array $holidaysByCalendar = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int
        {
            $this->mails[] = $dto;
            return count($this->mails);
        }

        public function findProfileById(int $id): ?SlaProfile
        {
            return $this->profiles[$id] ?? null;
        }

        public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array
        {
            return $this->holidaysByCalendar[$calendarCode] ?? [];
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryUserRepoF122')) {
    final class InMemoryUserRepoF122 extends UserRepository
    {
        /** @var array<int, User> */
        public array $users = [];
        /** @var array<int, list<string>> roleId => permission slugs */
        public array $permissionsByRoleId = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function findById(int $id): ?User
        {
            return $this->users[$id] ?? null;
        }

        public function findPermissionSlugsByRoleId(int $roleId): array
        {
            return $this->permissionsByRoleId[$roleId] ?? [];
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryServiceCenterRepoF122')) {
    final class InMemoryServiceCenterRepoF122 extends ServiceCenterRepository
    {
        /** @var array<int, ServiceCenter> */
        public array $centers = [];
        /** @var array<int, list<int>> centerId => userIds */
        public array $members = [];
        /** @var array<int, list<int>> centerId => leadUserIds */
        public array $leads = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function findById(int $id): ?ServiceCenter
        {
            return $this->centers[$id] ?? null;
        }

        public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool
        {
            return in_array($userId, $this->members[$serviceCenterId] ?? [], true);
        }

        public function isUserLeadOfCenter(int $serviceCenterId, int $userId): bool
        {
            return in_array($userId, $this->leads[$serviceCenterId] ?? [], true);
        }

        public function findLeadUserIds(int $serviceCenterId): array
        {
            return $this->leads[$serviceCenterId] ?? [];
        }

        public function findAssignedUserIds(int $serviceCenterId): array
        {
            return $this->members[$serviceCenterId] ?? [];
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryNotifPrefRepoF122')) {
    final class InMemoryNotifPrefRepoF122 extends NotificationPreferenceRepository
    {
        /** @var array<int, array<string, bool>> */
        public array $prefs = [];

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function isEmailEnabled(int $userId, string $eventKey): ?bool
        {
            return $this->prefs[$userId][$eventKey] ?? null;
        }

        public function findByUserId(int $userId): array
        {
            return $this->prefs[$userId] ?? [];
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryMacroRepoF122')) {
    final class InMemoryMacroRepoF122 extends TicketMacroRepository
    {
        /** @var array<int, TicketMacro> */
        public array $macros = [];
        public int $nextId = 1;

        public function __construct(PDO $pdo)
        {
            parent::__construct($pdo);
        }

        public function insertMacro(?int $serviceCenterId, string $name, ?string $description, bool $isActive, int $createdByUserId, DateTimeImmutable $nowUtc): int
        {
            $id = $this->nextId++;
            $this->macros[$id] = new TicketMacro(
                id:              $id,
                serviceCenterId: $serviceCenterId,
                name:            $name,
                description:     $description,
                isActive:        $isActive,
                createdByUserId: $createdByUserId,
                createdAt:       $nowUtc,
                updatedAt:       $nowUtc,
                actions:         [],
            );
            return $id;
        }

        public function replaceActionsForMacro(int $macroId, array $actions): void
        {
            $cur = $this->macros[$macroId] ?? null;
            if ($cur === null) {
                return;
            }
            $models = [];
            foreach (array_values($actions) as $i => $def) {
                $models[] = new TicketMacroAction(
                    id:          $i + 1,
                    macroId:     $macroId,
                    actionType:  $def->actionType,
                    actionValue: $def->actionValue,
                    sortOrder:   $def->sortOrder,
                );
            }
            $this->macros[$macroId] = new TicketMacro(
                id:              $cur->id,
                serviceCenterId: $cur->serviceCenterId,
                name:            $cur->name,
                description:     $cur->description,
                isActive:        $cur->isActive,
                createdByUserId: $cur->createdByUserId,
                createdAt:       $cur->createdAt,
                updatedAt:       $cur->updatedAt,
                actions:         $models,
            );
        }

        public function findById(int $id): ?TicketMacro
        {
            return $this->macros[$id] ?? null;
        }
    }
}

/**
 * Unit-Test-Suite für F-122: Ticket-Wiedervorlagen (Follow-ups, Snooze & Fristerinnerungen).
 */
final class TicketFollowUpTest
{
    private int $passed = 0;
    private int $failed = 0;

    private function assert(bool $condition, string $label): void
    {
        if ($condition) {
            $this->passed++;
            return;
        }
        $this->failed++;
        echo "  [FAIL] {$label}" . PHP_EOL;
    }

    /**
     * @return array{
     *   pdo: InMemoryPdoF122,
     *   clock: FixedClockF122,
     *   ticketRepo: InMemoryTicketRepoF122,
     *   followUpRepo: InMemoryFollowUpRepoF122,
     *   slaRepo: InMemorySlaRepoF122,
     *   userRepo: InMemoryUserRepoF122,
     *   centerRepo: InMemoryServiceCenterRepoF122,
     *   auditRepo: InMemoryAuditLogRepoF122,
     *   dispatcher: EventDispatcher,
     *   service: TicketFollowUpService
     * }
     */
    private function buildHarness(?DateTimeImmutable $now = null): array
    {
        $nowUtc     = $now ?? new DateTimeImmutable('2026-06-05 08:00:00', new DateTimeZone('UTC')); // Freitag
        $clock      = new FixedClockF122($nowUtc);
        $pdo        = new InMemoryPdoF122();
        $ticketRepo = new InMemoryTicketRepoF122($pdo);
        $followRepo = new InMemoryFollowUpRepoF122($pdo, $ticketRepo);
        $slaRepo    = new InMemorySlaRepoF122($pdo);
        $userRepo   = new InMemoryUserRepoF122($pdo);
        $centerRepo = new InMemoryServiceCenterRepoF122($pdo);
        $auditRepo  = new InMemoryAuditLogRepoF122($pdo);
        $auditLog   = new AuditLoggerService($auditRepo, $clock);
        $dispatcher = new EventDispatcher();

        $userRepo->permissionsByRoleId = [
            1 => ['ticket.work', 'ticket.view.all', 'service_center.view_all', 'macro.manage'],
            2 => ['ticket.work', 'ticket.view.all'],
            3 => ['ticket.work', 'ticket.view.all', 'macro.manage'],
            4 => ['ticket.view.own'],
            5 => ['ticket.view.all'],
            6 => ['ticket.work', 'ticket.view.all', 'service_center.view_all'],
        ];

        $userRepo->users[1]  = $this->makeUser(1, 1, UserRole::ADMIN, 'admin', 'admin@example.test', 'System', 'Admin', true, 'admin');
        $userRepo->users[10] = $this->makeUser(10, 2, UserRole::AGENT, 'agent1', 'agent1@example.test', 'Anna', 'Agent', true, 'agent');
        $userRepo->users[11] = $this->makeUser(11, 2, UserRole::AGENT, 'agent2', 'agent2@example.test', 'Bernd', 'Kollege', true, 'agent');
        $userRepo->users[12] = $this->makeUser(12, 3, UserRole::TEAMLEAD, 'lead1', 'lead1@example.test', 'Clara', 'Lead', true, 'teamlead');
        $userRepo->users[13] = $this->makeUser(13, 2, UserRole::AGENT, 'agent_other', 'other@example.test', 'Dora', 'Fremd', true, 'agent');
        $userRepo->users[14] = $this->makeUser(14, 6, UserRole::AGENT, 'agent_viewall', 'viewall@example.test', 'Emil', 'Global', true, 'agent_global');
        $userRepo->users[15] = $this->makeUser(15, 2, UserRole::AGENT, 'agent_inactive', 'inactive@example.test', 'Fritz', 'Inaktiv', false, 'agent');
        $userRepo->users[20] = $this->makeUser(20, 4, UserRole::REQUESTER, 'req1', 'requester@example.test', 'Max', 'Melder', true, 'requester');
        $userRepo->users[30] = $this->makeUser(30, 5, UserRole::REVISOR, 'rev1', 'revisor@example.test', 'Rita', 'Revisor', true, 'revisor');

        $centerRepo->centers[1] = new ServiceCenter(id: 1, slug: 'it', codePrefix: 'IT', name: 'IT Support', defaultSlaProfileId: 1, isConfidential: false);
        $centerRepo->centers[2] = new ServiceCenter(id: 2, slug: 'hr-secret', codePrefix: 'HR', name: 'HR Vertraulich', defaultSlaProfileId: 1, isConfidential: true);

        $centerRepo->members[1] = [10, 11, 12];
        $centerRepo->leads[1]   = [12];
        $centerRepo->members[2] = [11, 12];
        $centerRepo->leads[2]   = [12];

        $slaRepo->profiles[1] = new SlaProfile(
            id:                      1,
            slug:                    'std-p3',
            name:                    'Standard Mo-Fr',
            priority:                Priority::P3_MEDIUM,
            responseTimeMinutes:     120,
            resolutionTimeMinutes:   480,
            warningThresholdPercent: 80,
            timezone:                'Europe/Berlin',
            calendarCode:            'DE-BUND',
            is24x7:                  false,
            businessDays:            [1, 2, 3, 4, 5],
            workStartTime:           '08:00:00',
            workEndTime:             '17:00:00',
            isActive:                true,
            createdAt:               $nowUtc,
            updatedAt:               $nowUtc,
        );
        $slaRepo->profiles[2] = new SlaProfile(
            id:                      2,
            slug:                    'crit-24x7',
            name:                    '24x7 Betrieb',
            priority:                Priority::P1_CRITICAL,
            responseTimeMinutes:     15,
            resolutionTimeMinutes:   240,
            warningThresholdPercent: 80,
            timezone:                'Europe/Berlin',
            calendarCode:            'DE-BUND',
            is24x7:                  true,
            businessDays:            [1, 2, 3, 4, 5, 6, 7],
            workStartTime:           '00:00:00',
            workEndTime:             '23:59:59',
            isActive:                true,
            createdAt:               $nowUtc,
            updatedAt:               $nowUtc,
        );
        // Montag 2026-06-08 als Ganztags-Feiertag, Dienstag 2026-06-09 als Halbtags-Feiertag (zählt als Werktag)
        $slaRepo->holidaysByCalendar['DE-BUND'] = [
            new Holiday(1, 'DE-BUND', '2026-06-08', 'Test-Feiertag Montag', false, $nowUtc),
            new Holiday(2, 'DE-BUND', '2026-06-09', 'Test-Halbtag Dienstag', true, $nowUtc),
        ];

        $service = new TicketFollowUpService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            followUpRepository:      $followRepo,
            slaRepository:           $slaRepo,
            userRepository:          $userRepo,
            auditLogger:             $auditLog,
            eventDispatcher:         $dispatcher,
            clock:                   $clock,
            serviceCenterRepository: $centerRepo,
        );

        return [
            'pdo'          => $pdo,
            'clock'        => $clock,
            'ticketRepo'   => $ticketRepo,
            'followUpRepo' => $followRepo,
            'slaRepo'      => $slaRepo,
            'userRepo'     => $userRepo,
            'centerRepo'   => $centerRepo,
            'auditRepo'    => $auditRepo,
            'dispatcher'   => $dispatcher,
            'service'      => $service,
        ];
    }

    private function makeUser(
        int $id,
        int $roleId,
        UserRole $role,
        string $username,
        string $email,
        string $firstName,
        string $lastName,
        bool $isActive,
        string $roleSlug,
    ): User {
        $now = new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC'));
        return new User(
            id:                  $id,
            roleId:              $roleId,
            role:                $role,
            roleName:            ucfirst($roleSlug),
            username:            $username,
            email:               $email,
            passwordHash:        'hash',
            firstName:           $firstName,
            lastName:            $lastName,
            department:          'IT',
            phone:               null,
            isActive:            $isActive,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            locale:              'de',
            roleSlug:            $roleSlug,
        );
    }

    private function makeTicket(
        int $id,
        TicketStatus $status = TicketStatus::PENDING_VENDOR,
        ?int $assignedAgentId = 10,
        int $serviceCenterId = 1,
        ?int $slaProfileId = 1,
    ): Ticket {
        $now = new DateTimeImmutable('2026-06-05 07:00:00', new DateTimeZone('UTC'));
        return new Ticket(
            id:                  $id,
            ticketNumber:        sprintf('IT-INC-2026-%04d', $id),
            type:                TicketType::INCIDENT,
            catalogItemId:       null,
            catalogItemName:     null,
            requesterId:         20,
            requesterName:       'Max Melder',
            requesterDepartment: 'Vertrieb',
            assignedAgentId:     $assignedAgentId,
            assignedAgentName:   $assignedAgentId !== null ? 'Agent #' . $assignedAgentId : null,
            masterTicketId:      null,
            title:               'Hersteller-Rückmeldung VPN-Gateway',
            description:         'Anfrage an Hersteller gestellt.',
            category:            'Netzwerk',
            status:              $status,
            impact:              Impact::MEDIUM,
            urgency:             Urgency::MEDIUM,
            priority:            Priority::P3_MEDIUM,
            customFields:        null,
            resolutionSummary:   null,
            version:             2,
            resolvedAt:          $status === TicketStatus::RESOLVED ? $now : null,
            closedAt:            $status === TicketStatus::CLOSED ? $now : null,
            createdAt:           $now,
            updatedAt:           $now,
            slaProfileId:        $slaProfileId,
            serviceCenterId:     $serviceCenterId,
            serviceCenterName:   $serviceCenterId === 2 ? 'HR Vertraulich' : 'IT Support',
            requesterEmail:      'requester@example.test',
        );
    }

    public function runAll(): void
    {
        $this->testConfigurationCrudAndValidation();
        $this->testTimeParsingAndBusinessDayPresets();
        $this->testFollowUpCrudRescheduleValidationAndRbac();
        $this->testWorkerSilentResumeIdempotencyAndNoRequesterMail();
        $this->testWorkerAutoResumeOffClosedCleanupAndDisabled();
        $this->testFailClosedRecipientResolutionAndFallbacks();
        $this->testLifecycleHooksMandatoryOnPendingAndMacros();
        $this->testRepositorySqlSnoozeScopeFailClosedAndNavBadge();
        $this->testMigrationsEnumsNotificationPrefsAndViews();

        echo "TicketFollowUpTest: {$this->passed} bestanden, {$this->failed} fehlgeschlagen." . PHP_EOL;
        if ($this->failed > 0) {
            throw new RuntimeException("TicketFollowUpTest fehlgeschlagen ({$this->failed} Fehler).");
        }
    }

    private function testConfigurationCrudAndValidation(): void
    {
        $h = $this->buildHarness();
        $service = $h['service'];

        $defaults = $service->getConfiguration();
        $this->assert($defaults->enabled === true, 'Default config: enabled = true');
        $this->assert($defaults->defaultTime === '09:00', 'Default config: defaultTime = 09:00');
        $this->assert($defaults->defaultAutoResume === true, 'Default config: defaultAutoResume = true');
        $this->assert($defaults->defaultCancelOnReply === true, 'Default config: defaultCancelOnReply = true');
        $this->assert($defaults->mandatoryOnPending === false, 'Default config: mandatoryOnPending = false');

        $saved = $service->saveConfiguration(new TicketFollowUpConfigDto(
            enabled:              true,
            defaultTime:          '08:30',
            defaultAutoResume:    false,
            defaultCancelOnReply: true,
            mandatoryOnPending:   true,
        ), actorUserId: 1, ipAddress: '127.0.0.1');

        $reloaded = $service->getConfiguration();
        $this->assert($saved->defaultTime === '08:30' && $reloaded->defaultTime === '08:30', 'Saved config defaultTime persisted');
        $this->assert($reloaded->defaultAutoResume === false && $reloaded->mandatoryOnPending === true, 'Saved config flags persisted');
        $this->assert(
            count($h['auditRepo']->entries) === 1 && $h['auditRepo']->entries[0]->action === 'ticket_follow_up_config_updated',
            'Config save records ticket_follow_up_config_updated audit log'
        );

        // Disabling feature automatically turns off mandatoryOnPending
        $disabled = $service->saveConfiguration(new TicketFollowUpConfigDto(
            enabled:              false,
            defaultTime:          '09:00',
            defaultAutoResume:    true,
            defaultCancelOnReply: true,
            mandatoryOnPending:   true,
        ), actorUserId: 1);
        $this->assert($disabled->enabled === false && $disabled->mandatoryOnPending === false, 'Disabling feature clears mandatoryOnPending');

        // Invalid time string rejected
        $threwInvalidTime = false;
        try {
            $service->saveConfiguration(new TicketFollowUpConfigDto(true, '25:99', true, true, false), actorUserId: 1);
        } catch (ValidationException) {
            $threwInvalidTime = true;
        }
        $this->assert($threwInvalidTime, 'Invalid defaultTime 25:99 rejected with ValidationException');
    }

    private function testTimeParsingAndBusinessDayPresets(): void
    {
        // Freitag 2026-06-05 08:00 UTC (= 10:00 Europe/Berlin, CEST UTC+2)
        $h = $this->buildHarness(new DateTimeImmutable('2026-06-05 08:00:00', new DateTimeZone('UTC')));
        $service = $h['service'];

        // Parsing: ISO-8601 Z, datetime-local, date-only, invalid calendar date
        $utcParsed = $service->parseDueAtInput('2026-06-15T10:30:00Z');
        $this->assert($utcParsed->format('Y-m-d H:i:s') === '2026-06-15 10:30:00', 'parseDueAtInput parses ISO-8601 Z to UTC');

        $localParsed = $service->parseDueAtInput('2026-06-15T09:15');
        $this->assert($localParsed->getTimezone()->getName() === 'UTC', 'parseDueAtInput converts datetime-local to UTC');

        $dateOnly = $service->parseDueAtInput('2026-06-15', '10:00');
        $this->assert($dateOnly->getTimezone()->getName() === 'UTC', 'parseDueAtInput combines date-only with fallback time');

        $threwBadDate = false;
        try {
            $service->parseDueAtInput('2026-02-30T09:00');
        } catch (ValidationException) {
            $threwBadDate = true;
        }
        $this->assert($threwBadDate, 'parseDueAtInput rejects invalid calendar date 2026-02-30');

        // Business-day calculation on Mo-Fr SLA profile (Profile #1):
        // Fr 2026-06-05 -> +1 business_day skips Sa 06, So 07 AND full-day holiday Mo 08 -> lands on Di 2026-06-09 09:00 Berlin (07:00 UTC)
        // Di 2026-06-09 is half-day holiday, so it STILL counts as business day!
        $ticketMoFr = $this->makeTicket(1, TicketStatus::PENDING_VENDOR, 10, 1, 1);
        $plus1Biz = $service->calculateRelativeDueAt(1, 'business_days', $ticketMoFr, '09:00');
        $this->assert(
            $plus1Biz->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i') === '2026-06-09 09:00',
            '+1 business_day from Friday skips weekend + full-day Monday holiday -> Tuesday 09:00'
        );

        // +3 business_days from Friday -> Di 09 (1), Mi 10 (2), Do 11 (3)
        $plus3Biz = $service->calculateRelativeDueAt(3, 'business_days', $ticketMoFr, '09:00');
        $this->assert(
            $plus3Biz->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i') === '2026-06-11 09:00',
            '+3 business_days from Friday with Monday holiday -> Thursday 09:00'
        );

        // 24x7 SLA profile (#2): +1 business_day from Friday -> Saturday 2026-06-06 09:00 Berlin
        $ticket24x7 = $this->makeTicket(2, TicketStatus::PENDING_VENDOR, 10, 1, 2);
        $plus1_24x7 = $service->calculateRelativeDueAt(1, 'business_days', $ticket24x7, '09:00');
        $this->assert(
            $plus1_24x7->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i') === '2026-06-06 09:00',
            '24x7 SLA profile does not skip weekends'
        );

        // hours & calendar_days
        $plus2h = $service->calculateRelativeDueAt(2, 'hours', $ticketMoFr);
        $this->assert($plus2h->format('Y-m-d H:i:s') === '2026-06-05 10:00:00', '+2 hours from 08:00 UTC -> 10:00 UTC');

        $plus2Cal = $service->calculateRelativeDueAt(2, 'calendar_days', $ticketMoFr, '09:00');
        $this->assert(
            $plus2Cal->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i') === '2026-06-07 09:00',
            '+2 calendar_days from Friday -> Sunday 09:00'
        );

        // Presets builder returns all 5 keys
        $presets = $service->buildPresetsForTicket($ticketMoFr);
        $presetKeys = array_column($presets, 'key');
        $this->assert(
            $presetKeys === ['plus_2h', 'tomorrow', 'plus_3_business_days', 'plus_1_week', 'plus_2_weeks'],
            'buildPresetsForTicket returns all 5 expected presets in order'
        );
    }

    private function testFollowUpCrudRescheduleValidationAndRbac(): void
    {
        $h = $this->buildHarness();
        $service = $h['service'];
        $h['ticketRepo']->tickets[100] = $this->makeTicket(100, TicketStatus::PENDING_VENDOR, 10, 1);
        $h['ticketRepo']->tickets[101] = $this->makeTicket(101, TicketStatus::RESOLVED, 10, 1);
        $h['ticketRepo']->tickets[102] = $this->makeTicket(102, TicketStatus::IN_PROGRESS, 11, 2); // Confidential center #2

        $due1 = new DateTimeImmutable('2026-06-12 07:00:00', new DateTimeZone('UTC'));
        $due2 = new DateTimeImmutable('2026-06-19 07:00:00', new DateTimeZone('UTC'));

        // 1. Create follow-up
        $created = $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(
            ticketId:        100,
            dueAtUtc:        $due1,
            note:            'Hersteller-Ticket #9981 nachhaken',
            autoResumeOnDue: true,
            cancelOnReply:   true,
            actorUserId:     10,
            actorRole:       UserRole::AGENT,
        ));
        $this->assert($created->status === TicketFollowUpStatus::SCHEDULED, 'New follow-up has status SCHEDULED');
        $this->assert($created->rescheduleCount === 0, 'New follow-up has rescheduleCount = 0');
        $this->assert(count($created->history) === 1 && $created->history[0]['event'] === 'created', 'History contains created entry');
        $this->assert(
            $h['ticketRepo']->tickets[100]->followUpStatus === TicketFollowUpStatus::SCHEDULED
            && $h['ticketRepo']->tickets[100]->followUpAt?->format('Y-m-d H:i:s') === '2026-06-12 07:00:00',
            'Denormalized ticket follow_up columns synced on create'
        );

        // 2. Colleague in same center (user #11) reschedules (vacation coverage) -> stays 1 active record!
        $rescheduled = $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(
            ticketId:        100,
            dueAtUtc:        $due2,
            note:            'Auf nächste Woche geschoben',
            autoResumeOnDue: false,
            cancelOnReply:   true,
            actorUserId:     11,
            actorRole:       UserRole::AGENT,
        ));
        $this->assert($rescheduled->id === $created->id, 'Reschedule updates existing active record (max 1 active)');
        $this->assert($rescheduled->rescheduleCount === 1, 'Reschedule increments rescheduleCount to 1');
        $this->assert(count($rescheduled->history) === 2 && $rescheduled->history[1]['event'] === 'rescheduled', 'History tracks reschedule');
        $this->assert($rescheduled->autoResumeOnDue === false, 'Reschedule updates autoResumeOnDue');

        // 3. Validation errors: past date, > 365 days, > 500 chars note, closed/resolved ticket
        $validationCases = [
            'past_due' => new SetTicketFollowUpDto(100, new DateTimeImmutable('2026-06-05 07:00:00', new DateTimeZone('UTC')), null, true, true, 10, UserRole::AGENT),
            'too_far'  => new SetTicketFollowUpDto(100, new DateTimeImmutable('2027-07-01 07:00:00', new DateTimeZone('UTC')), null, true, true, 10, UserRole::AGENT),
            'long_note'=> new SetTicketFollowUpDto(100, $due2, str_repeat('X', 501), true, true, 10, UserRole::AGENT),
            'resolved' => new SetTicketFollowUpDto(101, $due2, null, true, true, 10, UserRole::AGENT),
        ];
        foreach ($validationCases as $caseName => $dto) {
            $threw = false;
            try {
                $service->setOrUpdateFollowUp($dto);
            } catch (ValidationException) {
                $threw = true;
            }
            $this->assert($threw, "Validation rejects case '{$caseName}'");
        }

        // 4. RBAC & Confidential center isolation
        $authCases = [
            'requester'                => new SetTicketFollowUpDto(100, $due2, null, true, true, 20, UserRole::REQUESTER),
            'revisor'                  => new SetTicketFollowUpDto(100, $due2, null, true, true, 30, UserRole::REVISOR),
            'other_center_agent'       => new SetTicketFollowUpDto(100, $due2, null, true, true, 13, UserRole::AGENT),
            'viewall_on_confidential'  => new SetTicketFollowUpDto(102, $due2, null, true, true, 14, UserRole::AGENT),
            'inactive_agent'           => new SetTicketFollowUpDto(100, $due2, null, true, true, 15, UserRole::AGENT),
        ];
        foreach ($authCases as $caseName => $dto) {
            $threw = false;
            try {
                $service->setOrUpdateFollowUp($dto);
            } catch (AuthorizationException) {
                $threw = true;
            }
            $this->assert($threw, "RBAC/Isolation rejects '{$caseName}'");
        }

        // 5. Manual complete & cancel
        $completed = $service->resolveFollowUp(new ResolveTicketFollowUpDto(
            ticketId:    100,
            actorUserId: 10,
            actorRole:   UserRole::AGENT,
            asCancelled: false,
        ));
        $this->assert($completed->status === TicketFollowUpStatus::COMPLETED && $completed->resolutionReason === 'manual_completed', 'Manual resolve marks COMPLETED');
        $this->assert($h['ticketRepo']->tickets[100]->followUpStatus === null, 'Manual resolve clears ticket follow_up columns');

        // Re-create & cancel
        $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(100, $due2, null, true, true, 10, UserRole::AGENT));
        $cancelled = $service->resolveFollowUp(new ResolveTicketFollowUpDto(
            ticketId:    100,
            asCancelled: true,
            actorUserId: 10,
            actorRole:   UserRole::AGENT,
        ));
        $this->assert($cancelled->status === TicketFollowUpStatus::CANCELLED && $cancelled->resolutionReason === 'manual_cancelled', 'Manual cancel marks CANCELLED');

        $auditActions = array_map(static fn(RecordAuditLogDto $e): string => $e->action, $h['auditRepo']->entries);
        $this->assert(
            in_array('ticket_follow_up_set', $auditActions, true)
            && in_array('ticket_follow_up_rescheduled', $auditActions, true)
            && in_array('ticket_follow_up_completed', $auditActions, true)
            && in_array('ticket_follow_up_cancelled', $auditActions, true),
            'All 4 follow-up CRUD audit actions logged'
        );
    }

    private function testWorkerSilentResumeIdempotencyAndNoRequesterMail(): void
    {
        $h = $this->buildHarness(new DateTimeImmutable('2026-06-05 08:00:00', new DateTimeZone('UTC')));
        $service = $h['service'];
        $h['ticketRepo']->tickets[200] = $this->makeTicket(200, TicketStatus::PENDING_VENDOR, 10, 1);

        // Register real QueueNotificationMailListener to prove requester receives ZERO status mails on silent resume!
        $mailListener = new QueueNotificationMailListener(
            slaRepository:  $h['slaRepo'],
            userRepository: $h['userRepo'],
        );
        $capturedEvents = [];
        $h['dispatcher']->listen(TicketStatusChangedEvent::class, $mailListener);
        $h['dispatcher']->listen(TicketStatusChangedEvent::class, static function (TicketStatusChangedEvent $ev) use (&$capturedEvents): void {
            $capturedEvents[] = $ev;
        });

        $dueAt = new DateTimeImmutable('2026-06-05 09:00:00', new DateTimeZone('UTC'));
        $fu = $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(
            ticketId:        200,
            dueAtUtc:        $dueAt,
            note:            'Rückmeldung Hersteller prüfen',
            autoResumeOnDue: true,
            cancelOnReply:   true,
            actorUserId:     10,
            actorRole:       UserRole::AGENT,
        ));

        // Advance clock past dueAt
        $runNow = new DateTimeImmutable('2026-06-05 09:05:00', new DateTimeZone('UTC'));
        $h['clock']->advanceTo($runNow);

        $result1 = $service->processDueFollowUps($runNow);
        $this->assert($result1->checked === 1 && $result1->triggered === 1, 'Worker triggers 1 due follow-up');
        $this->assert($result1->autoResumed === 1, 'Worker silently resumes pending_vendor -> in_progress');
        $this->assert($result1->emailsQueued === 1, 'Worker queues exactly 1 follow-up due email');

        $updatedTicket = $h['ticketRepo']->tickets[200];
        $updatedFu     = $h['followUpRepo']->findById($fu->id);
        $this->assert($updatedTicket->status === TicketStatus::IN_PROGRESS, 'Ticket status transitioned to IN_PROGRESS');
        $this->assert($updatedTicket->followUpStatus === TicketFollowUpStatus::DUE, 'Ticket follow_up_status updated to DUE');
        $this->assert($updatedFu !== null && $updatedFu->status === TicketFollowUpStatus::DUE && $updatedFu->notifiedAt !== null, 'Follow-up row marked DUE and notified');

        // Verify event had suppressRequesterNotification = true and ONLY the agent got a follow-up mail (0 requester mails!)
        $this->assert(count($capturedEvents) === 1 && $capturedEvents[0]->suppressRequesterNotification === true, 'TicketStatusChangedEvent sets suppressRequesterNotification = true');
        $this->assert(count($h['slaRepo']->mails) === 1, 'Total queued emails = 1 (zero requester status-change mails!)');
        $this->assert(
            $h['slaRepo']->mails[0]->recipientEmail === 'agent1@example.test'
            && $h['slaRepo']->mails[0]->eventName === NotificationEvent::TICKET_FOLLOW_UP_DUE->value,
            'Only assigned agent received ticket.follow_up_due email'
        );

        // Verify internal system comment written (invisible to requester!)
        $comments = $h['ticketRepo']->comments[200] ?? [];
        $this->assert(count($comments) === 1, 'Worker inserted 1 system comment');
        $this->assert($comments[0]->isInternal === true && $comments[0]->authorId === null, 'System comment is strictly internal with author_id = NULL');
        $this->assert(str_contains($comments[0]->body, 'Rückmeldung Hersteller prüfen'), 'System comment includes follow-up note');
        $this->assert(count($h['ticketRepo']->activities) === 1, 'Worker refreshed ticket last_activity_at');

        // Second run is 100% idempotent -> zero duplicate mails or comments!
        $result2 = $service->processDueFollowUps($runNow->modify('+5 minutes'));
        $this->assert($result2->checked === 0 && $result2->triggered === 0 && $result2->emailsQueued === 0, 'Second worker run is strictly idempotent');
        $this->assert(count($h['slaRepo']->mails) === 1 && count($h['ticketRepo']->comments[200]) === 1, 'No duplicate email or comment on re-run');
    }

    private function testWorkerAutoResumeOffClosedCleanupAndDisabled(): void
    {
        $h = $this->buildHarness(new DateTimeImmutable('2026-06-05 08:00:00', new DateTimeZone('UTC')));
        $service = $h['service'];
        $h['ticketRepo']->tickets[210] = $this->makeTicket(210, TicketStatus::PENDING_CUSTOMER, 10, 1);
        $h['ticketRepo']->tickets[211] = $this->makeTicket(211, TicketStatus::IN_PROGRESS, 10, 1);

        $dispatched = 0;
        $h['dispatcher']->listen(TicketStatusChangedEvent::class, static function () use (&$dispatched): void {
            $dispatched++;
        });

        $dueAt = new DateTimeImmutable('2026-06-05 08:30:00', new DateTimeZone('UTC'));
        $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(210, $dueAt, 'Nur erinnern', false, true, 10, UserRole::AGENT));
        $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(211, $dueAt, 'Wird vorher geschlossen', true, true, 10, UserRole::AGENT));

        // Ticket 211 is closed out-of-band before worker runs
        $h['ticketRepo']->tickets[211] = $this->makeTicket(211, TicketStatus::CLOSED, 10, 1);

        $runNow = new DateTimeImmutable('2026-06-05 09:00:00', new DateTimeZone('UTC'));
        $h['clock']->advanceTo($runNow);

        $res = $service->processDueFollowUps($runNow);
        $this->assert($res->checked === 2 && $res->triggered === 1 && $res->autoResumed === 0 && $res->cleanedClosed === 1, 'Worker handles autoResume=false and cleans closed ticket');
        $this->assert($h['ticketRepo']->tickets[210]->status === TicketStatus::PENDING_CUSTOMER, 'autoResume=false keeps ticket in pending_customer');
        $this->assert($dispatched === 0, 'No status event dispatched when autoResume=false');
        $this->assert($res->emailsQueued === 1, 'Closed ticket gets zero emails, open ticket gets 1 email');

        // Disabled feature returns skippedDisabled = 1
        $service->saveConfiguration(new TicketFollowUpConfigDto(false, '09:00', true, true, false), 1);
        $resDisabled = $service->processDueFollowUps($runNow);
        $this->assert($resDisabled->skippedDisabled === 1 && $resDisabled->checked === 0, 'Disabled config skips worker run cleanly');
    }

    private function testFailClosedRecipientResolutionAndFallbacks(): void
    {
        $h = $this->buildHarness();
        $service = $h['service'];

        // 1. Active assigned agent in normal center -> only that agent
        $t1 = $this->makeTicket(300, TicketStatus::IN_PROGRESS, 10, 1);
        $r1 = $service->resolveDueNotificationRecipients($t1);
        $this->assert(count($r1) === 1 && $r1[0]->id === 10, 'Active eligible assigned agent is sole recipient');

        // 2. Deactivated assigned agent (#15) -> falls back to Service Center Teamlead (#12)
        $t2 = $this->makeTicket(301, TicketStatus::IN_PROGRESS, 15, 1);
        $r2 = $service->resolveDueNotificationRecipients($t2);
        $this->assert(count($r2) === 1 && $r2[0]->id === 12, 'Inactive assigned agent falls back to active center teamlead');

        // 3. Confidential center (#2): assigned user #14 has service_center.view_all but is NOT a member of center #2!
        //    Fail-closed: #14 MUST NOT receive mail -> falls back to confidential center lead #12!
        $t3 = $this->makeTicket(302, TicketStatus::IN_PROGRESS, 14, 2);
        $r3 = $service->resolveDueNotificationRecipients($t3);
        $this->assert(count($r3) === 1 && $r3[0]->id === 12, 'Confidential center blocks non-member even with view_all and falls back to center lead');

        // 4. Center without active leads -> falls back to all active staff members (excluding revisor/requester/inactive)
        $h['centerRepo']->leads[1] = [];
        $h['centerRepo']->members[1] = [10, 11, 15, 20, 30]; // includes inactive #15, requester #20, revisor #30
        $t4 = $this->makeTicket(303, TicketStatus::IN_PROGRESS, null, 1);
        $r4 = $service->resolveDueNotificationRecipients($t4);
        $r4Ids = array_map(static fn(User $u): int => $u->id, $r4);
        sort($r4Ids);
        $this->assert($r4Ids === [10, 11], 'Fallback without leads notifies only active staff members (excludes inactive, requester, revisor)');
    }

    private function testLifecycleHooksMandatoryOnPendingAndMacros(): void
    {
        $h = $this->buildHarness(new DateTimeImmutable('2026-06-05 08:00:00', new DateTimeZone('UTC')));
        $service = $h['service'];
        $dueAt = new DateTimeImmutable('2026-06-12 07:00:00', new DateTimeZone('UTC'));

        $t = $this->makeTicket(400, TicketStatus::IN_PROGRESS, 10, 1);
        $h['ticketRepo']->tickets[400] = $t;

        // 1. mandatoryOnPending check
        $service->saveConfiguration(new TicketFollowUpConfigDto(true, '09:00', true, true, true), 1);
        $threwMandatory = false;
        try {
            $service->assertPendingFollowUpRequirement($t, TicketStatus::PENDING_VENDOR, null);
        } catch (ValidationException) {
            $threwMandatory = true;
        }
        $this->assert($threwMandatory, 'mandatoryOnPending blocks transition to pending_vendor without follow-up');

        // Allowed when inline due date is provided
        $service->assertPendingFollowUpRequirement($t, TicketStatus::PENDING_VENDOR, $dueAt);
        $this->assert(true, 'mandatoryOnPending allows transition when inline due date is given');

        // Allowed for non-pending status
        $service->assertPendingFollowUpRequirement($t, TicketStatus::RESOLVED, null);
        $this->assert(true, 'mandatoryOnPending never blocks resolved status');

        // 2. Incoming external reply auto-resolves for requester/co_requester/known_contact, ignores staff & third_party
        $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(400, $dueAt, 'Warte auf Lieferant', true, true, 10, UserRole::AGENT));
        $this->assert($service->handleIncomingExternalReply(400, 10, 'staff') === false, 'Staff note never cancels follow-up');
        $this->assert($service->handleIncomingExternalReply(400, null, 'third_party') === false, 'Quarantined third_party mail never cancels follow-up');
        $this->assert($service->getActiveFollowUpForTicket(400) !== null, 'Follow-up still active after staff/third_party');

        $this->assert($service->handleIncomingExternalReply(400, null, 'known_contact', 'Vendor Support') === true, 'known_contact reply auto-resolves follow-up when cancelOnReply=true');
        $this->assert($service->getActiveFollowUpForTicket(400) === null, 'Active follow-up cleared after known_contact reply');

        // When cancelOnReply = false -> requester reply does NOT cancel it
        $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(400, $dueAt, 'Trotz Antwort behalten', true, false, 10, UserRole::AGENT));
        $this->assert($service->handleIncomingExternalReply(400, 20, 'requester', 'Max Melder') === false, 'cancelOnReply=false preserves follow-up on requester reply');
        $this->assert($service->getActiveFollowUpForTicket(400) !== null, 'Follow-up remains active when cancelOnReply=false');

        // 3. Auto-resolve on ticket closure
        $this->assert($service->autoResolveOnTicketClosure(400, TicketStatus::RESOLVED, 10) === true, 'autoResolveOnTicketClosure completes active follow-up');
        $this->assert($service->getActiveFollowUpForTicket(400) === null, 'Active follow-up cleared on ticket resolution');

        // 4. Service-center transfer removal
        $service->setOrUpdateFollowUp(new SetTicketFollowUpDto(400, $dueAt, 'Vor Transfer', true, true, 10, UserRole::AGENT));
        $this->assert($service->removeForServiceCenterTransfer(400, 10) === true, 'removeForServiceCenterTransfer cancels active follow-up');
        $this->assert($service->getActiveFollowUpForTicket(400) === null, 'Active follow-up cleared on SC transfer');

        // 5. MacroActionType::SET_FOLLOW_UP summary + MacroExecutionService creation & execution
        $actionModel = new TicketMacroAction(1, 1, MacroActionType::SET_FOLLOW_UP, ['offset_amount' => 3, 'offset_unit' => 'business_days']);
        $this->assert($actionModel->summary() === 'Wiedervorlage -> +3 Werktage', 'TicketMacroAction::summary() formats SET_FOLLOW_UP cleanly');

        $auditLogger = new AuditLoggerService($h['auditRepo'], $h['clock']);
        $slaCalc     = new SlaCalculatorService($h['clock'], $h['slaRepo']);
        $macroRepo   = new InMemoryMacroRepoF122($h['pdo']);
        $macroService = new MacroExecutionService(
            pdo:                     $h['pdo'],
            macroRepository:         $macroRepo,
            cannedResponseService:   new CannedResponseService($h['pdo'], new CannedResponseRepository($h['pdo']), $auditLogger, $h['clock']),
            ticketRepository:        $h['ticketRepo'],
            userRepository:          $h['userRepo'],
            stateMachine:            new TicketStateMachine(),
            priorityMatrix:          new PriorityMatrixService($slaCalc, $h['clock'], $h['slaRepo']),
            slaCalculator:           $slaCalc,
            slaRepository:           $h['slaRepo'],
            auditLogger:             $auditLogger,
            eventDispatcher:         $h['dispatcher'],
            clock:                   $h['clock'],
            serviceCenterRepository: $h['centerRepo'],
            followUpService:         $service,
        );

        $macro = $macroService->createMacro(new CreateTicketMacroDto(
            serviceCenterId: 1,
            name:            'Hersteller-Rückfrage +3 WT',
            description:     'Setzt Warten auf Dritte und Wiedervorlage in 3 Werktagen',
            isActive:        true,
            actions:         [
                new MacroActionDefinitionDto(MacroActionType::SET_STATUS, ['status' => 'pending_vendor', 'comment' => 'Rückfrage an Hersteller versendet'], 1),
                new MacroActionDefinitionDto(MacroActionType::SET_FOLLOW_UP, [
                    'offset_amount'      => 3,
                    'offset_unit'        => 'business_days',
                    'time_of_day'        => '09:00',
                    'note'               => 'Makro-Frist',
                    'auto_resume_on_due' => true,
                    'cancel_on_reply'    => true,
                ], 2),
            ],
            actorUserId:     1,
            actorRole:       UserRole::ADMIN,
        ));

        $macroResult = $macroService->executeMacro(new ExecuteMacroDto(
            macroId:          $macro->id,
            ticketId:         400,
            actorUserId:      10,
            actorRole:        UserRole::AGENT,
            actorPermissions: ['ticket.work'],
        ));
        $this->assert($macroResult->status === TicketStatus::PENDING_VENDOR, 'Macro executes SET_STATUS + SET_FOLLOW_UP atomically');
        $activeAfterMacro = $service->getActiveFollowUpForTicket(400);
        $this->assert(
            $activeAfterMacro !== null
            && $activeAfterMacro->note === 'Makro-Frist'
            && $activeAfterMacro->dueAt->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d H:i') === '2026-06-11 09:00',
            'Macro SET_FOLLOW_UP computes business-day due date with holiday awareness'
        );
    }

    private function testRepositorySqlSnoozeScopeFailClosedAndNavBadge(): void
    {
        $pdo = new InMemoryPdoF122();
        $repo = new TicketRepository($pdo);

        // 1. needs_attention snooze SQL
        $repo->countByFilter(new TicketFilterDto(
            activityFilter:         'needs_attention',
            viewerUserId:           10,
            isRequesterPerspective: false,
        ));
        $sqlNeeds = $pdo->executedQueries[count($pdo->executedQueries) - 1]['sql'] ?? '';
        $this->assert(
            str_contains($sqlNeeds, "t.`follow_up_status` = 'due'")
            && str_contains($sqlNeeds, "t.`follow_up_status` <> 'scheduled'")
            && str_contains($sqlNeeds, 't.`follow_up_set_at`'),
            'needs_attention SQL includes due follow-ups and snoozes scheduled unless customer replied after follow_up_set_at'
        );

        // 2. follow_ups tab fail-closed for requester perspective
        $repo->countByFilter(new TicketFilterDto(
            activityFilter:         'follow_ups',
            viewerUserId:           20,
            isRequesterPerspective: true,
        ));
        $sqlReqTab = $pdo->executedQueries[count($pdo->executedQueries) - 1]['sql'] ?? '';
        $this->assert(str_contains($sqlReqTab, '1 = 0'), 'follow_ups tab is fail-closed (1 = 0) in requester perspective');

        // 3. follow_ups tab mine vs center scope
        $repo->countByFilter(new TicketFilterDto(
            activityFilter:         'follow_ups',
            viewerUserId:           10,
            isRequesterPerspective: false,
            followUpScope:          'mine',
        ));
        $sqlMine = $pdo->executedQueries[count($pdo->executedQueries) - 1]['sql'] ?? '';
        $this->assert(str_contains($sqlMine, 't.`assigned_agent_id` = :fu_viewer_uid OR t.`assigned_agent_id` IS NULL'), 'follow_ups mine scope filters to own + unassigned');

        $repo->countByFilter(new TicketFilterDto(
            activityFilter:         'follow_ups',
            viewerUserId:           10,
            isRequesterPerspective: false,
            followUpScope:          'center',
        ));
        $sqlCenter = $pdo->executedQueries[count($pdo->executedQueries) - 1]['sql'] ?? '';
        $this->assert(!str_contains($sqlCenter, ':fu_viewer_uid'), 'follow_ups center scope shows all tickets in allowed centers');

        // 4. hideScheduledFollowUps toggle + follow_up sort order + follow_ups default due-first ordering
        $repo->findByFilter(new TicketFilterDto(
            viewerUserId:           10,
            sortBy:                 'follow_up',
            sortOrder:              'asc',
            isRequesterPerspective: false,
            hideScheduledFollowUps: true,
        ));
        $sqlHideSort = $pdo->executedQueries[count($pdo->executedQueries) - 1]['sql'] ?? '';
        $this->assert(
            str_contains($sqlHideSort, "t.`follow_up_status` <> 'scheduled'")
            && str_contains($sqlHideSort, 'CASE WHEN t.`follow_up_at` IS NULL THEN 1 ELSE 0 END ASC, t.`follow_up_at` ASC'),
            'hideScheduledFollowUps excludes scheduled and sortBy=follow_up uses portable NULLS-LAST ordering'
        );

        $repo->findByFilter(new TicketFilterDto(
            activityFilter:         'follow_ups',
            viewerUserId:           10,
            isRequesterPerspective: false,
        ));
        $sqlDueFirst = $pdo->executedQueries[count($pdo->executedQueries) - 1]['sql'] ?? '';
        $this->assert(
            str_contains($sqlDueFirst, "CASE WHEN t.`follow_up_status` = 'due' THEN 0 ELSE 1 END ASC"),
            'follow_ups tab orders due follow-ups ahead of scheduled follow-ups'
        );

        // 5. TicketFollowUpRepository fail-closed on empty allowedServiceCenterIds
        $fuRepo = new TicketFollowUpRepository($pdo);
        $zeroCounts = $fuRepo->countActiveByStatusForStaffUser(10, []);
        $this->assert($zeroCounts === ['due' => 0, 'scheduled' => 0, 'total' => 0], 'countActiveByStatusForStaffUser returns zeros for empty allowedServiceCenterIds');

        // 6. NavigationService badge & dynamic title on /tickets
        $allModulesOn = new class($pdo) extends ModuleManagementService {
            public function isEnabled(\App\Enums\SystemModule|string $module): bool
            {
                return true;
            }
        };
        $nav = new NavigationService(
            moduleService:       $allModulesOn,
            permissionChecker:   static fn(string $perm): bool => in_array($perm, ['ticket.view.all', 'ticket.work', 'ticket.create'], true),
            mimResponderChecker: static fn(int $uid): bool => false,
        );
        $staffGroups = $nav->buildForContext(new NavigationContextDto(
            currentPath:       '/tickets',
            currentTab:        '',
            roleSlug:          'agent',
            userId:            10,
            isReadOnlyRevisor: false,
            dueFollowUpsCount: 3,
        ));
        $ticketsItem = null;
        foreach ($staffGroups as $g) {
            if ($g->id === 'ticketing') {
                $ticketsItem = $g->items[0] ?? null;
            }
        }
        $this->assert($ticketsItem !== null && $ticketsItem->badgeCount === 3 && $ticketsItem->badgeTitle !== null, 'Sidebar /tickets shows due follow-up badge & dynamic badgeTitle for staff');

        $revisorGroups = $nav->buildForContext(new NavigationContextDto(
            currentPath:       '/tickets',
            currentTab:        '',
            roleSlug:          'revisor',
            userId:            30,
            isReadOnlyRevisor: true,
            dueFollowUpsCount: 3,
        ));
        $revisorTicketsItem = null;
        foreach ($revisorGroups as $g) {
            if ($g->id === 'ticketing') {
                $revisorTicketsItem = $g->items[0] ?? null;
            }
        }
        $this->assert($revisorTicketsItem !== null && $revisorTicketsItem->badgeCount === null, 'Sidebar hides due follow-up badge for read-only revisors');
    }

    private function testMigrationsEnumsNotificationPrefsAndViews(): void
    {
        $root = dirname(__DIR__, 2);

        // 1. All 4 Multi-DBMS migration files exist and are consistent
        $migPaths = [
            $root . '/database/migrations/103_add_ticket_follow_ups.sql',
            $root . '/database/migrations/mysql/103_add_ticket_follow_ups.sql',
            $root . '/database/migrations/pgsql/103_add_ticket_follow_ups.sql',
            $root . '/database/migrations/sqlsrv/103_add_ticket_follow_ups.sql',
        ];
        foreach ($migPaths as $path) {
            $sql = file_exists($path) ? (string) file_get_contents($path) : '';
            $this->assert($sql !== '', 'Migration exists: ' . basename(dirname($path)) . '/' . basename($path));
            $this->assert(
                str_contains($sql, 'ticket_follow_ups')
                && str_contains($sql, 'follow_up_at')
                && str_contains($sql, 'follow_up_status')
                && str_contains($sql, 'follow_up_set_at'),
                'Migration defines table & denormalized columns: ' . basename(dirname($path))
            );
        }
        $sqlsrvSql = (string) file_get_contents($root . '/database/migrations/sqlsrv/103_add_ticket_follow_ups.sql');
        $this->assert(
            str_contains($sqlsrvSql, 'ON DELETE NO ACTION'),
            'SQLSRV migration avoids multiple cascade paths (ON DELETE NO ACTION on user FKs)'
        );

        // 2. TRANSFER_ORDER includes ticket_follow_ups after tickets & users
        $transferOrder = (new \ReflectionClassConstant(DatabaseMigrationService::class, 'TRANSFER_ORDER'))->getValue();
        $posTickets = is_array($transferOrder) ? array_search('tickets', $transferOrder, true) : false;
        $posUsers   = is_array($transferOrder) ? array_search('users', $transferOrder, true) : false;
        $posFu      = is_array($transferOrder) ? array_search('ticket_follow_ups', $transferOrder, true) : false;
        $this->assert(
            is_int($posFu) && is_int($posTickets) && is_int($posUsers) && $posFu > $posTickets && $posFu > $posUsers,
            'DatabaseMigrationService::TRANSFER_ORDER places ticket_follow_ups after tickets and users'
        );

        // 3. Enums & DE/EN templates
        $this->assert(NotificationEvent::TICKET_FOLLOW_UP_DUE->value === 'ticket.follow_up_due', 'NotificationEvent::TICKET_FOLLOW_UP_DUE exists');
        $this->assert(SystemEmailTemplate::TICKET_FOLLOW_UP_DUE->defaultSubject('de') !== '' && SystemEmailTemplate::TICKET_FOLLOW_UP_DUE->defaultSubject('en') !== '', 'SystemEmailTemplate::TICKET_FOLLOW_UP_DUE has DE & EN defaults');
        $placeholderKeys = array_column(SystemEmailTemplate::TICKET_FOLLOW_UP_DUE->placeholders(), 'key');
        $this->assert(
            in_array('follow_up_due_at', $placeholderKeys, true) && in_array('auto_resumed_block', $placeholderKeys, true),
            'SystemEmailTemplate::TICKET_FOLLOW_UP_DUE exposes follow_up_due_at and auto_resumed_block placeholders'
        );

        // 4. NotificationPreferenceService hides ticket.follow_up_due from pure requesters, shows for staff
        $h = $this->buildHarness();
        $prefService = new NotificationPreferenceService(
            preferenceRepository: new InMemoryNotifPrefRepoF122($h['pdo']),
            userRepository:       $h['userRepo'],
            auditLogRepository:   $h['auditRepo'],
            pdo:                  $h['pdo'],
        );
        $reqPrefs   = $prefService->getPreferencesForUser(20, ['ticket.view.own']);
        $staffPrefs = $prefService->getPreferencesForUser(10, ['ticket.work', 'ticket.view.all']);
        $this->assert(!isset($reqPrefs->items['ticket.follow_up_due']), 'ticket.follow_up_due hidden from pure requester preferences');
        $this->assert(isset($staffPrefs->items['ticket.follow_up_due']) && $staffPrefs->items['ticket.follow_up_due']->emailEnabled === true, 'ticket.follow_up_due visible and default ON for staff');

        // 5. View GUI/Security sanity check (no inline scripts/styles/handlers)
        $views = [
            $root . '/views/tickets/index.php',
            $root . '/views/tickets/show.php',
            $root . '/views/admin/transitions/index.php',
            $root . '/views/dashboard/index.php',
            $root . '/views/partials/sidebar.php',
        ];
        foreach ($views as $viewPath) {
            $content = (string) file_get_contents($viewPath);
            $this->assert(
                preg_match('/<script\b|<style\b|\bon[a-z]+\s*=/i', $content) !== 1,
                'No inline script/style/event-handler in ' . basename(dirname($viewPath)) . '/' . basename($viewPath)
            );
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new TicketFollowUpTest())->runAll();
}
