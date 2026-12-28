<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\Core\LocaleContext;
use App\DTOs\AddTicketCoRequesterDto;
use App\DTOs\AddTicketCollaborationDto;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\ChangePrimaryRequesterDto;
use App\DTOs\ChangeTicketStatusDto;
use App\DTOs\CreateIncidentDto;
use App\DTOs\CreateServiceRequestDto;
use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\DecideApprovalDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RemoveTicketCoRequesterDto;
use App\DTOs\RequestAdhocApprovalDto;
use App\DTOs\TicketAutoCloseConfigDto;
use App\DTOs\TicketFilterDto;
use App\DTOs\TransferTicketServiceCenterDto;
use App\Enums\ApprovalStatus;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\NotificationEvent;
use App\Enums\Priority;
use App\Enums\SystemEmailTemplate;
use App\Enums\TicketCollaborationStatus;
use App\Enums\TicketCollaborationTargetType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Events\TicketCommentedEvent;
use App\Events\TicketCoRequesterAddedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\CustomGroup;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\TicketApprovalVote;
use App\Models\TicketCollaboration;
use App\Models\TicketComment;
use App\Models\TicketCoRequester;
use App\Models\TicketEmail;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CsatRepository;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketCollaborationRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketEmailRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserDeputyRepository;
use App\Repositories\UserRepository;
use App\Repositories\WorkflowRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\CsatService;
use App\Services\DatabaseMigrationService;
use App\Services\ImapIngestService;
use App\Services\NotificationPreferenceService;
use App\Services\PriorityMatrixService;
use App\Services\ServiceCatalogValidator;
use App\Services\ServiceCenterScopeService;
use App\Services\SlaCalculatorService;
use App\Services\TicketAutoCloseService;
use App\Services\TicketCollaborationService;
use App\Services\TicketCoRequesterService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use App\Services\TicketTransferService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

/**
 * In-Memory-Store für isolierte Integrationstests von F-114 (ohne pdo_sqlite-Abhängigkeit).
 */
final class F114Store
{
    public int $nextId = 100;
    /** @var array<int, User> */
    public array $users = [];
    /** @var array<int, list<string>> */
    public array $rolePermissions = [];
    /** @var array<int, ServiceCenter> */
    public array $centers = [];
    /** @var array<int, list<int>> */
    public array $centerUsers = [];
    /** @var array<int, ServiceCatalogItem> */
    public array $catalogItems = [];
    /** @var array<int, Ticket> */
    public array $tickets = [];
    /** @var array<int, list<TicketCoRequester>> */
    public array $coRequesters = [];
    /** @var array<int, list<TicketComment>> */
    public array $comments = [];
    /** @var array<int, list<TicketCollaboration>> */
    public array $collaborations = [];
    /** @var array<int, TicketApproval> */
    public array $approvals = [];
    /** @var array<int, list<TicketApprovalVote>> */
    public array $votes = [];
    /** @var array<int, CustomGroup> */
    public array $groups = [];
    /** @var array<int, list<int>> */
    public array $groupMembers = [];
    /** @var list<EnqueueMailDto> */
    public array $mails = [];
    /** @var list<array{action: string, entityType: string, entityId: int, actorUserId: ?int, newValues: ?array<string, mixed>, oldValues: ?array<string, mixed>}> */
    public array $auditLogs = [];
    /** @var array<int, TicketEmail> */
    public array $ticketEmails = [];
    /** @var array<string, bool> */
    public array $ingestedMessageIds = [];
    /** @var array<int, array<string, mixed>> */
    public array $csatFeedbacks = [];
}

/**
 * Umfassende Unit- & Integrationstest-Suite für F-114:
 * Mehrere Melder (Mitmelder / Co-Requester) & „Im Auftrag melden“ bei Incidents & Service Requests.
 */
final class TicketCoRequestersTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        LocaleContext::set('de');

        $this->testOnBehalfCreationForEndUserVsStaffAndTemplateRestrictions();
        $this->testCoRequesterCrudLimitsSelfLeaveAndPrimarySwap();
        $this->testPortalLifecycleCommentsStatusAndListFilters();
        $this->testConfidentialServiceCenterAndBiDirectional4ApAndAntiLeak();
        $this->testTransferToConfidentialServiceCenterDecision();
        $this->testNotificationsAutoCloseInboundEmailAndCsatPrimaryOnly();
        $this->testMigrationsRepositorySqlAndTransferOrderParity();

        echo "[OK] TicketCoRequestersTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                sprintf(
                    'Assertion fehlgeschlagen (%s): erwartet=%s, erhalten=%s',
                    $message,
                    var_export($expected, true),
                    var_export($actual, true)
                )
            );
        }
    }

    /**
     * @param callable():void $fn
     */
    private function assertThrows(string $expectedExceptionClass, callable $fn, string $message): void
    {
        $this->assertions++;
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $expectedExceptionClass) {
                return;
            }
            throw new RuntimeException(
                sprintf('Unerwartete Exception (%s): erwartet %s, erhalten %s (%s)', $message, $expectedExceptionClass, $e::class, $e->getMessage())
            );
        }

        throw new RuntimeException(sprintf('Exception erwartet (%s): %s wurde nicht geworfen.', $message, $expectedExceptionClass));
    }

    /**
     * @return array<string, mixed>
     */
    private function createEnv(string $nowIso = '2026-12-26 10:00:00'): array
    {
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable($nowIso, $utc);
        $s = new F114Store();

        $s->rolePermissions = [
            1 => ['ticket.create', 'ticket.view.own', 'ticket.view.all', 'ticket.work', 'ticket.collaborate', 'ticket.approval.request', 'ticket.transfer_center', 'service_center.view_all'],
            2 => ['ticket.create', 'ticket.view.own', 'ticket.view.all', 'ticket.work', 'ticket.collaborate', 'ticket.approval.request', 'ticket.transfer_center'],
            3 => ['ticket.create', 'ticket.view.own'],
            4 => ['ticket.create', 'ticket.view.own', 'ticket.view.all'],
            5 => ['ticket.view.all'],
        ];

        $mkUser = static fn(int $id, int $roleId, UserRole $role, string $roleSlug, string $username, string $email, string $fn, string $ln, string $dept, bool $active = true, string $locale = 'de'): User => new User(
            id:                  $id,
            roleId:              $roleId,
            role:                $role,
            roleName:            ucfirst($roleSlug),
            username:            $username,
            email:               $email,
            passwordHash:        'hash',
            firstName:           $fn,
            lastName:            $ln,
            department:          $dept,
            phone:               null,
            isActive:            $active,
            isAnonymized:        false,
            anonymizedAt:        null,
            failedLoginAttempts: 0,
            lockedUntil:         null,
            lastLoginAt:         null,
            createdAt:           $now,
            updatedAt:           $now,
            locale:              $locale,
            roleSlug:            $roleSlug,
        );

        $s->users = [
            1 => $mkUser(1, 1, UserRole::ADMIN, 'admin', 'admin', 'admin@firma.de', 'Anna', 'Admin', 'IT', true, 'de'),
            2 => $mkUser(2, 2, UserRole::AGENT, 'agent', 'agent_it', 'agent@firma.de', 'Ben', 'Bearbeiter', 'IT', true, 'de'),
            3 => $mkUser(3, 3, UserRole::REQUESTER, 'requester', 'boss', 'boss@firma.de', 'Clara', 'Chefin', 'Vorstand', true, 'de'),
            4 => $mkUser(4, 3, UserRole::REQUESTER, 'requester', 'assist', 'assist@firma.de', 'David', 'Assistenz', 'Vorstand', true, 'en'),
            5 => $mkUser(5, 3, UserRole::REQUESTER, 'requester', 'colleague', 'colleague@firma.de', 'Eva', 'Kollegin', 'Vertrieb', true, 'en'),
            6 => $mkUser(6, 4, UserRole::APPROVER, 'approver', 'approver', 'approver@firma.de', 'Frank', 'Freigeber', 'Finanzen', true, 'de'),
            7 => $mkUser(7, 3, UserRole::REQUESTER, 'requester', 'outsider', 'outsider@firma.de', 'Gerd', 'Extern', 'Logistik', true, 'de'),
            8 => $mkUser(8, 3, UserRole::REQUESTER, 'requester', 'inactive', 'inactive@firma.de', 'Ina', 'Inaktiv', 'Alt', false, 'de'),
            9 => $mkUser(9, 2, UserRole::AGENT, 'agent', 'agent_hr', 'hr-agent@firma.de', 'Hanna', 'HR', 'HR', true, 'de'),
        ];

        $s->centers = [
            1 => new ServiceCenter(id: 1, slug: 'it', codePrefix: 'IT', name: 'IT-Service', isConfidential: false, isActive: true, createdAt: $now, updatedAt: $now, isCsatEnabled: true, allowRequesterCoRequesters: true),
            2 => new ServiceCenter(id: 2, slug: 'hr', codePrefix: 'HR', name: 'Personal & HR', isConfidential: true, isActive: true, createdAt: $now, updatedAt: $now, isCsatEnabled: true, allowRequesterCoRequesters: false),
        ];
        $s->centerUsers = [
            1 => [2],
            2 => [9],
        ];

        $s->catalogItems = [
            1 => new ServiceCatalogItem(
                id: 1, slug: 'std-laptop', name: 'Laptop bestellen', category: 'Hardware', description: 'Standard-Bestellung',
                formSchema: [], defaultImpact: Impact::LOW, defaultUrgency: Urgency::MEDIUM, defaultPriority: Priority::P3_MEDIUM,
                requiresApproval: false, isActive: true, createdAt: $now, updatedAt: $now, defaultServiceCenterId: 1,
                isCsatEnabled: true, allowCoRequesters: true, allowOnBehalfOf: true,
            ),
            2 => new ServiceCatalogItem(
                id: 2, slug: 'sensitive-access', name: 'Sonderberechtigung', category: 'Sicherheit', description: 'Streng vertraulich',
                formSchema: [], defaultImpact: Impact::MEDIUM, defaultUrgency: Urgency::MEDIUM, defaultPriority: Priority::P3_MEDIUM,
                requiresApproval: false, isActive: true, createdAt: $now, updatedAt: $now, defaultServiceCenterId: 1,
                isCsatEnabled: true, allowCoRequesters: false, allowOnBehalfOf: false,
            ),
        ];

        $clock = new class($now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $current) {}
            public function now(): DateTimeImmutable { return $this->current; }
            public function advanceDays(int $days): void { $this->current = $this->current->modify("+{$days} days"); }
        };

        $pdo = new class() extends PDO {
            private bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
        };

        $userRepo = new class($pdo, $s) extends UserRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->s->users[$id] ?? null; }
            public function findByIdentifier(string $identifier): ?User {
                $id = strtolower(trim($identifier));
                foreach ($this->s->users as $u) {
                    if (strtolower($u->email) === $id || strtolower($u->username) === $id) {
                        return $u;
                    }
                }
                return null;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array {
                return $this->s->rolePermissions[$roleId] ?? [];
            }
        };

        $scRepo = new class($pdo, $s) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter { return $this->s->centers[$id] ?? null; }
            public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool {
                return in_array($userId, $this->s->centerUsers[$serviceCenterId] ?? [], true);
            }
            public function findCentersForUser(int $userId): array {
                $out = [];
                foreach ($this->s->centerUsers as $cid => $uids) {
                    if (in_array($userId, $uids, true) && isset($this->s->centers[$cid])) {
                        $out[] = $this->s->centers[$cid];
                    }
                }
                return $out;
            }
            public function findAssignedUserIds(int $serviceCenterId): array {
                return $this->s->centerUsers[$serviceCenterId] ?? [];
            }
        };

        $coReqRepo = new class($pdo, $s) extends TicketCoRequesterRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function findByTicketId(int $ticketId): array { return array_values($this->s->coRequesters[$ticketId] ?? []); }
            public function findUserIdsByTicketId(int $ticketId): array {
                return array_values(array_map(static fn(TicketCoRequester $c): int => $c->userId, $this->s->coRequesters[$ticketId] ?? []));
            }
            public function isCoRequester(int $ticketId, int $userId): bool {
                return in_array($userId, $this->findUserIdsByTicketId($ticketId), true);
            }
            public function isEmailCoRequesterOnTicket(int $ticketId, string $email): bool {
                $needle = strtolower(trim($email));
                foreach ($this->s->coRequesters[$ticketId] ?? [] as $c) {
                    $u = $this->s->users[$c->userId] ?? null;
                    if ($u !== null && $u->isActive && strtolower(trim($u->email)) === $needle) {
                        return true;
                    }
                }
                return false;
            }
            public function countByTicketId(int $ticketId): int { return count($this->s->coRequesters[$ticketId] ?? []); }
            public function findTicketIdsForCoRequesterUser(int $userId): array {
                $tids = [];
                foreach ($this->s->coRequesters as $tid => $list) {
                    foreach ($list as $c) {
                        if ($c->userId === $userId) {
                            $tids[] = (int) $tid;
                            break;
                        }
                    }
                }
                return $tids;
            }
            public function insert(int $ticketId, int $userId, ?int $addedByUserId, bool $confidentialAcknowledged, DateTimeImmutable $nowUtc): int {
                $id = ++$this->s->nextId;
                $u = $this->s->users[$userId] ?? null;
                $ab = $addedByUserId !== null ? ($this->s->users[$addedByUserId] ?? null) : null;
                $this->s->coRequesters[$ticketId][] = new TicketCoRequester(
                    id:                       $id,
                    ticketId:                 $ticketId,
                    userId:                   $userId,
                    userName:                 $u?->fullName() ?? "User #{$userId}",
                    userEmail:                $u?->email ?? '',
                    userDepartment:           $u?->department,
                    addedByUserId:            $addedByUserId,
                    addedByName:              $ab?->fullName(),
                    confidentialAcknowledged: $confidentialAcknowledged,
                    createdAt:                $nowUtc,
                );
                return $id;
            }
            public function deleteByTicketAndUser(int $ticketId, int $userId): bool {
                $before = count($this->s->coRequesters[$ticketId] ?? []);
                $this->s->coRequesters[$ticketId] = array_values(array_filter(
                    $this->s->coRequesters[$ticketId] ?? [],
                    static fn(TicketCoRequester $c): bool => $c->userId !== $userId
                ));
                return count($this->s->coRequesters[$ticketId]) < $before;
            }
            public function deleteAllByTicketId(int $ticketId): int {
                $count = count($this->s->coRequesters[$ticketId] ?? []);
                $this->s->coRequesters[$ticketId] = [];
                return $count;
            }
        };

        $rebuildTicket = static function (Ticket $t, array $overrides = []) use ($s): Ticket {
            $reqId = $overrides['requesterId'] ?? $t->requesterId;
            $reqUser = $s->users[$reqId] ?? null;
            $createdById = array_key_exists('createdByUserId', $overrides) ? $overrides['createdByUserId'] : $t->createdByUserId;
            $createdByUser = $createdById !== null ? ($s->users[$createdById] ?? null) : null;
            $scId = $overrides['serviceCenterId'] ?? $t->serviceCenterId;
            return new Ticket(
                id:                     $t->id,
                ticketNumber:           $overrides['ticketNumber'] ?? $t->ticketNumber,
                type:                   $t->type,
                catalogItemId:          $t->catalogItemId,
                catalogItemName:        $t->catalogItemName,
                requesterId:            $reqId,
                requesterName:          $reqUser?->fullName() ?? $t->requesterName,
                requesterDepartment:    $reqUser?->department ?? $t->requesterDepartment,
                assignedAgentId:        array_key_exists('assignedAgentId', $overrides) ? $overrides['assignedAgentId'] : $t->assignedAgentId,
                assignedAgentName:      $t->assignedAgentName,
                masterTicketId:         $t->masterTicketId,
                title:                  $t->title,
                description:            $t->description,
                category:               $t->category,
                status:                 $overrides['status'] ?? $t->status,
                impact:                 $t->impact,
                urgency:                $t->urgency,
                priority:               $t->priority,
                customFields:           $t->customFields,
                resolutionSummary:      array_key_exists('resolutionSummary', $overrides) ? $overrides['resolutionSummary'] : $t->resolutionSummary,
                version:                $overrides['version'] ?? $t->version,
                resolvedAt:             array_key_exists('resolvedAt', $overrides) ? $overrides['resolvedAt'] : $t->resolvedAt,
                closedAt:               array_key_exists('closedAt', $overrides) ? $overrides['closedAt'] : $t->closedAt,
                createdAt:              $t->createdAt,
                updatedAt:              $overrides['updatedAt'] ?? $t->updatedAt,
                serviceCenterId:        $scId,
                serviceCenterName:      $s->centers[$scId]?->name ?? $t->serviceCenterName,
                requesterEmail:         $reqUser?->email ?? $t->requesterEmail,
                lastActivityAt:         $overrides['lastActivityAt'] ?? $t->lastActivityAt,
                lastActivityAuthorName: $overrides['lastActivityAuthorName'] ?? $t->lastActivityAuthorName,
                lastActivityIsRequester:$overrides['lastActivityIsRequester'] ?? $t->lastActivityIsRequester,
                autoCloseWarningSentAt: array_key_exists('autoCloseWarningSentAt', $overrides) ? $overrides['autoCloseWarningSentAt'] : $t->autoCloseWarningSentAt,
                autoCloseExempt:        $overrides['autoCloseExempt'] ?? $t->autoCloseExempt,
                createdByUserId:        $createdById,
                createdByName:          $createdByUser?->fullName(),
                coRequesterCount:       count($s->coRequesters[$t->id] ?? []),
            );
        };

        $ticketRepo = new class($pdo, $s, $rebuildTicket) extends TicketRepository {
            public function __construct(PDO $pdo, private F114Store $s, private \Closure $rebuild) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket {
                return isset($this->s->tickets[$id]) ? ($this->rebuild)($this->s->tickets[$id]) : null;
            }
            public function findByTicketNumber(string $ticketNumber): ?Ticket {
                foreach ($this->s->tickets as $t) {
                    if (strcasecmp($t->ticketNumber, $ticketNumber) === 0) {
                        return ($this->rebuild)($t);
                    }
                }
                return null;
            }
            public function findCatalogItemById(int $id): ?ServiceCatalogItem {
                return $this->s->catalogItems[$id] ?? null;
            }
            public function findAllActiveCatalogItems(bool $onlyServiceRequests = true): array { return array_values($this->s->catalogItems); }
            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId,
                ?int $assignedAgentId, string $title, string $description, string $category,
                TicketStatus $status, Impact $impact, Urgency $urgency, Priority $priority,
                ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1,
            ): int {
                $id = ++$this->s->nextId;
                $req = $this->s->users[$requesterId] ?? null;
                $this->s->tickets[$id] = new Ticket(
                    id: $id, ticketNumber: $ticketNumber, type: $type,
                    catalogItemId: $catalogItemId, catalogItemName: $catalogItemId !== null ? ($this->s->catalogItems[$catalogItemId]?->name) : null,
                    requesterId: $requesterId, requesterName: $req?->fullName() ?? 'Unknown', requesterDepartment: $req?->department,
                    assignedAgentId: $assignedAgentId, assignedAgentName: null, masterTicketId: null,
                    title: $title, description: $description, category: $category, status: $status,
                    impact: $impact, urgency: $urgency, priority: $priority, customFields: $customFields,
                    resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
                    createdAt: $nowUtc, updatedAt: $nowUtc, serviceCenterId: $serviceCenterId,
                    serviceCenterName: $this->s->centers[$serviceCenterId]?->name, requesterEmail: $req?->email,
                );
                return $id;
            }
            public function setCreatedByUserId(int $ticketId, int $createdByUserId): void {
                if (isset($this->s->tickets[$ticketId])) {
                    $this->s->tickets[$ticketId] = ($this->rebuild)($this->s->tickets[$ticketId], ['createdByUserId' => $createdByUserId]);
                }
            }
            public function updatePrimaryRequester(int $ticketId, int $newRequesterId, DateTimeImmutable $nowUtc): bool {
                if (!isset($this->s->tickets[$ticketId])) { return false; }
                $t = $this->s->tickets[$ticketId];
                $this->s->tickets[$ticketId] = ($this->rebuild)($t, [
                    'requesterId' => $newRequesterId, 'version' => $t->version + 1, 'updatedAt' => $nowUtc,
                ]);
                return true;
            }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $date): string {
                return sprintf('%s#%s-%04d', $prefix, $date->format('Y-m-d'), ++$this->s->nextId);
            }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {
                if (isset($this->s->tickets[$ticketId])) {
                    $this->s->tickets[$ticketId] = ($this->rebuild)($this->s->tickets[$ticketId], ['ticketNumber' => $ticketNumber]);
                }
            }
            public function updateExternalMessageId(int $ticketId, string $externalMessageId): void {}
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {
                if (isset($this->s->tickets[$ticketId])) {
                    $this->s->tickets[$ticketId] = ($this->rebuild)($this->s->tickets[$ticketId], [
                        'lastActivityAt' => $nowUtc, 'lastActivityAuthorName' => $authorName, 'lastActivityIsRequester' => $isRequester,
                    ]);
                }
            }
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {}
            public function insertComment(int $ticketId, ?int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int {
                $id = ++$this->s->nextId;
                $u = $authorId !== null ? ($this->s->users[$authorId] ?? null) : null;
                $this->s->comments[$ticketId][] = new TicketComment(
                    id: $id, ticketId: $ticketId, authorId: $authorId,
                    authorName: $u?->fullName() ?? 'System', authorRole: $u?->role ?? UserRole::REQUESTER,
                    body: $body, isInternal: $isInternal, createdAt: $nowUtc,
                );
                return $id;
            }
            public function insertSystemComment(int $ticketId, string $body, DateTimeImmutable $nowUtc, bool $isInternal = false): int {
                return $this->insertComment($ticketId, null, $body, $isInternal, $nowUtc);
            }
            public function updateCommentEmailId(int $commentId, int $emailId): void {}
            public function markFirstResponded(int $ticketId, DateTimeImmutable $nowUtc): void {}
            public function clearAutoCloseWarningSentAt(int $ticketId): void {
                if (isset($this->s->tickets[$ticketId])) {
                    $this->s->tickets[$ticketId] = ($this->rebuild)($this->s->tickets[$ticketId], ['autoCloseWarningSentAt' => null]);
                }
            }
            public function markAutoCloseWarningSent(int $ticketId, DateTimeImmutable $nowUtc): bool {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null || $t->status !== TicketStatus::RESOLVED || $t->autoCloseWarningSentAt !== null) {
                    return false;
                }
                $this->s->tickets[$ticketId] = ($this->rebuild)($t, ['autoCloseWarningSentAt' => $nowUtc]);
                return true;
            }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array {
                $all = $this->s->comments[$ticketId] ?? [];
                return $includeInternal ? $all : array_values(array_filter($all, static fn(TicketComment $c): bool => !$c->isInternal));
            }
            public function findAttachmentsByTicketId(int $ticketId, bool $includeInternal): array { return []; }
            public function updateStatusWithOptimisticLock(int $ticketId, TicketStatus $newStatus, ?string $resolutionSummary, ?DateTimeImmutable $resolvedAtUtc, ?DateTimeImmutable $closedAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc): bool {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null || $t->version !== $expectedVersion) { return false; }
                $this->s->tickets[$ticketId] = ($this->rebuild)($t, [
                    'status' => $newStatus, 'resolutionSummary' => $resolutionSummary,
                    'resolvedAt' => $resolvedAtUtc, 'closedAt' => $closedAtUtc,
                    'version' => $t->version + 1, 'updatedAt' => $nowUtc,
                ]);
                return true;
            }
            public function transferServiceCenterWithOptimisticLock(int $ticketId, int $targetServiceCenterId, ?int $targetAgentId, TicketStatus $newStatus, int $expectedVersion, DateTimeImmutable $nowUtc): bool {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null || $t->version !== $expectedVersion) { return false; }
                $this->s->tickets[$ticketId] = ($this->rebuild)($t, [
                    'serviceCenterId' => $targetServiceCenterId, 'assignedAgentId' => $targetAgentId,
                    'status' => $newStatus, 'version' => $t->version + 1, 'updatedAt' => $nowUtc,
                ]);
                return true;
            }
            public function findByFilter(TicketFilterDto $filter): array {
                $out = [];
                foreach ($this->s->tickets as $t) {
                    $t = ($this->rebuild)($t);
                    if ($filter->onlyTicketIds !== null) {
                        if (!in_array($t->id, $filter->onlyTicketIds, true)) { continue; }
                    } elseif ($filter->requesterId !== null) {
                        if ($t->requesterId !== $filter->requesterId && !in_array($t->id, $filter->extraVisibleTicketIds, true)) { continue; }
                    }
                    if ($filter->searchQuery !== null && trim($filter->searchQuery) !== '') {
                        $q = strtolower(trim($filter->searchQuery));
                        $hit = str_contains(strtolower($t->title), $q)
                            || str_contains(strtolower($t->description), $q)
                            || str_contains(strtolower($t->ticketNumber), $q);
                        if (!$hit) {
                            foreach ($this->s->coRequesters[$t->id] ?? [] as $cr) {
                                if (str_contains(strtolower($cr->userName), $q) || str_contains(strtolower($cr->userEmail), $q)) {
                                    $hit = true;
                                    break;
                                }
                            }
                        }
                        if (!$hit) { continue; }
                    }
                    $out[] = $t;
                }
                return $out;
            }
            public function findResolvedTicketsForAutoClose(?array $enabledTypes = null): array {
                $out = [];
                foreach ($this->s->tickets as $t) {
                    if ($t->status === TicketStatus::RESOLVED && ($enabledTypes === null || in_array($t->type->value, $enabledTypes, true))) {
                        $out[] = ($this->rebuild)($t);
                    }
                }
                return $out;
            }
            public function countOpenChildTickets(int $masterTicketId): int { return 0; }
            public function countOpenSubtasks(int $ticketId): int { return 0; }
            public function countOpenCollaborations(int $ticketId): int { return 0; }
        };

        $slaRepo = new class($pdo, $s) extends SlaRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int {
                $this->s->mails[] = $dto;
                return count($this->s->mails);
            }
            public function findPausesByTicketId(int $ticketId): array { return []; }
            public function findActiveProfileByPriority(Priority $priority): ?\App\Models\SlaProfile { return null; }
            public function findProfileById(int $id): ?\App\Models\SlaProfile { return null; }
            public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array { return []; }
            public function findSubtasksByTicketId(int $ticketId): array { return []; }
            public function findActiveRoutingRules(): array { return []; }
            public function hasIngestedMessageId(string $messageId): bool { return isset($this->s->ingestedMessageIds[$messageId]); }
            public function countRecentIngestsBySender(string $senderEmail, DateTimeImmutable $sinceUtc): int { return 0; }
            public function insertIngestLog(string $messageId, ?string $inReplyTo, string $senderEmail, string $subject, ?int $ticketId, string $actionTaken, ?string $suppressionReason, DateTimeImmutable $processedAtUtc, ?int $mailAccountId = null, ?int $serviceCenterId = null, ?string $rawHeaders = null): int {
                $this->s->ingestedMessageIds[$messageId] = true;
                return ++$this->s->nextId;
            }
            public function findTicketIdByMessageReference(string $messageId): ?int { return null; }
        };

        $auditRepo = new class($pdo, $s) extends AuditLogRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int {
                $this->s->auditLogs[] = [
                    'action'      => $dto->action,
                    'entityType'  => $dto->entityType,
                    'entityId'    => $dto->entityId,
                    'actorUserId' => $dto->actorUserId,
                    'newValues'   => $dto->newValues,
                    'oldValues'   => $dto->oldValues,
                ];
                return count($this->s->auditLogs);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $collabRepo = new class($pdo, $s) extends TicketCollaborationRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function hasOpenDuplicate(int $ticketId, TicketCollaborationTargetType $targetType, ?int $targetUserId, ?int $targetCustomGroupId, ?string $targetLdapGroupName, ?int $targetPositionId, ?int $targetServiceCenterId): bool {
                return false;
            }
            public function insert(int $ticketId, TicketCollaborationTargetType $targetType, ?int $targetUserId, ?int $targetCustomGroupId, ?string $targetLdapGroupName, ?int $targetPositionId, ?int $targetServiceCenterId, string $requestNote, int $requestedByUserId, bool $confidentialAcknowledged, DateTimeImmutable $nowUtc): int {
                $id = ++$this->s->nextId;
                $this->s->collaborations[$ticketId][] = new TicketCollaboration(
                    id: $id, ticketId: $ticketId, targetType: $targetType,
                    targetUserId: $targetUserId, targetUserName: $targetUserId !== null ? ($this->s->users[$targetUserId]?->fullName()) : null,
                    targetCustomGroupId: $targetCustomGroupId, targetCustomGroupName: null,
                    targetLdapGroupName: $targetLdapGroupName, targetPositionId: $targetPositionId, targetPositionName: null,
                    targetServiceCenterId: $targetServiceCenterId, targetServiceCenterName: null,
                    requestNote: $requestNote, status: TicketCollaborationStatus::OPEN,
                    requestedByUserId: $requestedByUserId, requestedByUserName: $this->s->users[$requestedByUserId]?->fullName(),
                    completedByUserId: null, completedByUserName: null, completionNote: null, completedAt: null,
                    removedByUserId: null, removedByUserName: null, removalReason: null, removedAt: null,
                    confidentialAcknowledged: $confidentialAcknowledged, createdAt: $nowUtc, updatedAt: $nowUtc,
                );
                return $id;
            }
            public function findById(int $id): ?TicketCollaboration {
                foreach ($this->s->collaborations as $list) {
                    foreach ($list as $c) { if ($c->id === $id) { return $c; } }
                }
                return null;
            }
            public function findByTicketId(int $ticketId, bool $includeRemoved = false): array {
                $list = $this->s->collaborations[$ticketId] ?? [];
                return $includeRemoved ? $list : array_values(array_filter($list, static fn(TicketCollaboration $c): bool => $c->status !== TicketCollaborationStatus::REMOVED));
            }
            public function findTicketIdsForUser(int $userId, bool $onlyOpen = false): array { return []; }
        };

        $cmdbRepo = new class($pdo, $s) extends CmdbRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function findApprovalsByTicketId(int $ticketId): array {
                $out = [];
                foreach ($this->s->approvals as $a) {
                    if ($a->ticketId === $ticketId) {
                        $out[] = $a->withVotes($this->s->votes[$a->id] ?? []);
                    }
                }
                return $out;
            }
            public function findApprovalById(int $approvalId): ?TicketApproval {
                $a = $this->s->approvals[$approvalId] ?? null;
                return $a !== null ? $a->withVotes($this->s->votes[$a->id] ?? []) : null;
            }
            public function findAllPendingApprovals(): array {
                $out = [];
                foreach ($this->s->approvals as $a) {
                    if ($a->status === ApprovalStatus::PENDING) { $out[] = $a->withVotes($this->s->votes[$a->id] ?? []); }
                }
                return $out;
            }
            public function hasPendingApprovalsForTicket(int $ticketId): bool {
                foreach ($this->s->approvals as $a) {
                    if ($a->ticketId === $ticketId && $a->status === ApprovalStatus::PENDING) { return true; }
                }
                return false;
            }
            public function nextApprovalStepNumber(int $ticketId): int {
                $max = 0;
                foreach ($this->s->approvals as $a) {
                    if ($a->ticketId === $ticketId && $a->stepNumber > $max) { $max = $a->stepNumber; }
                }
                return $max + 1;
            }
            public function insertApproval(int $ticketId, int $stepNumber, ?int $approverId, string $roleSlug, ApprovalStatus $status = ApprovalStatus::PENDING, string $approverSource = 'role', ?int $deputyUserId = null, ?int $positionId = null, ?int $customGroupId = null, ?string $ldapGroupName = null): int {
                return $this->storeApproval($ticketId, $stepNumber, $approverId, $roleSlug, $status, $approverSource, $deputyUserId, $positionId, $customGroupId, $ldapGroupName, false, null, null, null, 1, false);
            }
            public function insertAdhocApproval(int $ticketId, int $stepNumber, ?int $approverId, string $roleSlug, ApprovalStatus $status, string $approverSource, ?int $deputyUserId, ?int $positionId, ?int $customGroupId, ?string $ldapGroupName, string $title, string $requestReason, int $requestedByUserId, int $requiredApprovalsCount = 1, bool $confidentialAcknowledged = false, ?DateTimeImmutable $createdAtUtc = null): int {
                return $this->storeApproval($ticketId, $stepNumber, $approverId, $roleSlug, $status, $approverSource, $deputyUserId, $positionId, $customGroupId, $ldapGroupName, true, $title, $requestReason, $requestedByUserId, $requiredApprovalsCount, $confidentialAcknowledged);
            }
            private function storeApproval(int $ticketId, int $stepNumber, ?int $approverId, string $roleSlug, ApprovalStatus $status, string $approverSource, ?int $deputyUserId, ?int $positionId, ?int $customGroupId, ?string $ldapGroupName, bool $isAdhoc, ?string $title, ?string $requestReason, ?int $requestedByUserId, int $requiredApprovalsCount, bool $confidentialAcknowledged): int {
                $id = ++$this->s->nextId;
                $this->s->approvals[$id] = new TicketApproval(
                    id: $id, ticketId: $ticketId, stepNumber: $stepNumber,
                    approverId: $approverId, approverName: $approverId !== null ? ($this->s->users[$approverId]?->fullName()) : null,
                    roleSlug: $roleSlug, status: $status, comment: null, decidedAt: null,
                    createdAt: new DateTimeImmutable('2026-12-26 10:00:00', new DateTimeZone('UTC')),
                    approverSource: $approverSource, deputyUserId: $deputyUserId, deputyName: null,
                    decidedByUserId: null, decidedByName: null, positionId: $positionId, positionName: null,
                    customGroupId: $customGroupId, customGroupName: null, ldapGroupName: $ldapGroupName,
                    isAdhoc: $isAdhoc, title: $title, requestReason: $requestReason,
                    requestedByUserId: $requestedByUserId, requestedByName: null,
                    requiredApprovalsCount: $requiredApprovalsCount, approvedVotesCount: 0, votes: [],
                    confidentialAcknowledged: $confidentialAcknowledged,
                );
                return $id;
            }
            public function hasUserVotedOnApproval(int $approvalId, int $userId): bool { return false; }
        };

        $groupRepo = new class($pdo, $s) extends CustomGroupRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?CustomGroup { return $this->s->groups[$id] ?? null; }
            public function findMemberUserIds(int $groupId): array { return $this->s->groupMembers[$groupId] ?? []; }
        };
        $irmRepo = new class($pdo) extends IrmRepository {
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array { return []; }
        };
        $deputyRepo = new class($pdo) extends UserDeputyRepository {
            public function isDeputyFor(int $userId, int $deputyUserId, ?DateTimeImmutable $atUtc = null): bool { return false; }
            public function findDeputiesForUser(int $userId, bool $onlyActive = true): array { return []; }
        };
        $ldapRepo = new class($pdo) extends LdapGroupMappingRepository {
            public function findAll(): array { return []; }
        };
        $workflowRepo = new class($pdo) extends WorkflowRepository {
            public function findByTicketId(int $ticketId): array { return []; }
        };

        $prefRepo = new class($pdo) extends NotificationPreferenceRepository {
            public function findByUserId(int $userId): array { return []; }
        };
        $prefService = new NotificationPreferenceService($prefRepo, $userRepo, $auditRepo, $pdo);
        $scopeService = new ServiceCenterScopeService($scRepo, $userRepo);
        $dispatcher = new EventDispatcher();

        $mailListener = new QueueNotificationMailListener(
            slaRepository:                 $slaRepo,
            userRepository:                $userRepo,
            notificationPreferenceService: $prefService,
            coRequesterRepository:         $coReqRepo,
        );
        $dispatcher->listen(TicketCreatedEvent::class, $mailListener);
        $dispatcher->listen(TicketStatusChangedEvent::class, $mailListener);
        $dispatcher->listen(TicketCoRequesterAddedEvent::class, $mailListener);
        $dispatcher->listen(TicketCommentedEvent::class, $mailListener);

        $collabService = new TicketCollaborationService(
            pdo:                        $pdo,
            collaborationRepository:    $collabRepo,
            ticketRepository:           $ticketRepo,
            userRepository:             $userRepo,
            auditLogger:                $auditLogger,
            eventDispatcher:            $dispatcher,
            clock:                      $clock,
            serviceCenterRepository:    $scRepo,
            customGroupRepository:      $groupRepo,
            irmRepository:              $irmRepo,
            ldapGroupMappingRepository: $ldapRepo,
            coRequesterRepository:      $coReqRepo,
        );

        $approvalService = new ApprovalWorkflowService(
            pdo:                        $pdo,
            cmdbRepository:             $cmdbRepo,
            ticketRepository:           $ticketRepo,
            auditLogger:                $auditLogger,
            clock:                      $clock,
            eventDispatcher:            $dispatcher,
            workflowRepository:         $workflowRepo,
            slaRepository:              $slaRepo,
            deputyRepository:           $deputyRepo,
            irmRepository:              $irmRepo,
            customGroupRepository:      $groupRepo,
            ldapGroupMappingRepository: $ldapRepo,
            userRepository:             $userRepo,
            serviceCenterRepository:    $scRepo,
            scopeService:               $scopeService,
            coRequesterRepository:      $coReqRepo,
        );

        $coReqService = new TicketCoRequesterService(
            pdo:                     $pdo,
            coRequesterRepository:   $coReqRepo,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            auditLogger:             $auditLogger,
            eventDispatcher:         $dispatcher,
            clock:                   $clock,
            serviceCenterRepository: $scRepo,
            collaborationService:    $collabService,
            approvalWorkflowService: $approvalService,
        );

        $transferService = new TicketTransferService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            serviceCenterRepository: $scRepo,
            userRepository:          $userRepo,
            auditLogger:             $auditLogger,
            eventDispatcher:         $dispatcher,
            clock:                   $clock,
            coRequesterRepository:   $coReqRepo,
        );

        $slaCalculator = new SlaCalculatorService($clock, $slaRepo);
        $priorityMatrix = new PriorityMatrixService($slaCalculator, $clock, $slaRepo, $auditLogger);

        $ticketService = new TicketService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            slaRepository:           $slaRepo,
            stateMachine:            new TicketStateMachine(),
            catalogValidator:        new ServiceCatalogValidator(),
            priorityMatrix:          $priorityMatrix,
            slaCalculator:           $slaCalculator,
            attachmentService:       new AttachmentService($ticketRepo, $clock),
            auditLogger:             $auditLogger,
            eventDispatcher:         $dispatcher,
            clock:                   $clock,
            serviceCenterRepository: $scRepo,
            ticketTransferService:   $transferService,
            cmdbRepository:          $cmdbRepo,
            approvalWorkflowService: $approvalService,
            collaborationService:    $collabService,
            scopeService:            $scopeService,
            coRequesterService:      $coReqService,
        );

        return [
            'store'           => $s,
            'pdo'             => $pdo,
            'clock'           => $clock,
            'ticketRepo'      => $ticketRepo,
            'userRepo'        => $userRepo,
            'slaRepo'         => $slaRepo,
            'scRepo'          => $scRepo,
            'coReqRepo'       => $coReqRepo,
            'auditLogger'     => $auditLogger,
            'prefService'     => $prefService,
            'dispatcher'      => $dispatcher,
            'collabService'   => $collabService,
            'approvalService' => $approvalService,
            'coReqService'    => $coReqService,
            'transferService' => $transferService,
            'ticketService'   => $ticketService,
        ];
    }

    private function testOnBehalfCreationForEndUserVsStaffAndTemplateRestrictions(): void
    {
        $env = $this->createEnv();
        /** @var F114Store $s */
        $s = $env['store'];
        /** @var TicketService $ticketService */
        $ticketService = $env['ticketService'];
        /** @var TicketCoRequesterService $coReqService */
        $coReqService = $env['coReqService'];

        // 1. Endanwender (Assistenz ID 4) erstellt Incident im Auftrag von Chefin (ID 3) + fügt Kollegin (ID 5) hinzu
        $inc = $ticketService->createIncident(new CreateIncidentDto(
            title:              'Drucker im Vorstandsbüro defekt',
            description:        'Der Netzwerkdrucker im 3. OG reagiert seit heute Morgen nicht mehr.',
            category:           'Arbeitsplatz & Hardware',
            impact:             Impact::MEDIUM,
            urgency:            Urgency::HIGH,
            requesterId:        3,
            attachment:         null,
            ipAddress:          '127.0.0.1',
            userAgent:          'PHPUnit',
            serviceCenterId:    1,
            createdByUserId:    4,
            coRequesterUserIds: [5],
        ));

        $this->assertSame(3, $inc->requesterId, 'Hauptmelder ist Chefin (ID 3)');
        $this->assertSame(4, $inc->createdByUserId, 'Ersteller-Nachweis speichert Assistenz (ID 4)');
        $this->assert($inc->isCreatedOnBehalf(), 'Ticket wird als Im-Auftrag erkannt');
        $this->assertSame('David Assistenz', $inc->createdByName, 'Erstellername wird korrekt hydriert');
        $this->assertSame(2, $inc->coRequesterCount, 'Assistenz (auto) + Kollegin = 2 Mitmelder');

        $coIds = $coReqService->findCoRequesterUserIds($inc->id);
        $this->assert(in_array(4, $coIds, true), 'Endanwender-Ersteller wird bei Im-Auftrag automatisch Mitmelder');
        $this->assert(in_array(5, $coIds, true), 'Zusätzlich gewählte Kollegin ist Mitmelder');

        $createLog = end($s->auditLogs);
        $this->assertSame(4, $createLog['actorUserId'], 'Audit-Log protokolliert echten Ersteller (Assistenz)');
        $this->assertSame(true, $createLog['newValues']['on_behalf'] ?? false, 'Audit-Log markiert on_behalf=true');

        // 2. Staff (Agent ID 2) erstellt Request im Auftrag von Chefin (ID 3) -> Staff wird NICHT automatisch Mitmelder
        $srq = $ticketService->createServiceRequest(new CreateServiceRequestDto(
            catalogItemId:      1,
            title:              'Neuer Laptop für Chefin',
            description:        'Bitte ein Standard-Notebook für Frau Chefin bereitstellen.',
            urgency:            Urgency::MEDIUM,
            customFields:       [],
            requesterId:        3,
            attachment:         null,
            ipAddress:          '127.0.0.1',
            userAgent:          'PHPUnit',
            serviceCenterId:    1,
            createdByUserId:    2,
            coRequesterUserIds: [],
        ));
        $this->assertSame(3, $srq->requesterId, 'Staff-Im-Auftrag setzt Hauptmelder');
        $this->assertSame(2, $srq->createdByUserId, 'Staff-Im-Auftrag speichert Staff als Ersteller');
        $this->assertSame([], $coReqService->findCoRequesterUserIds($srq->id), 'Staff wird bei Im-Auftrag NICHT automatisch Mitmelder');

        // 3. Sensible Vorlage (ID 2: allow_on_behalf_of=0, allow_co_requesters=0) blockiert Endanwender, erlaubt aber Staff
        $this->assertThrows(ValidationException::class, static function () use ($ticketService): void {
            $ticketService->createServiceRequest(new CreateServiceRequestDto(
                catalogItemId: 2, title: 'Sonderrecht im Auftrag', description: 'Versuch eines Endanwenders im Auftrag für sensible Vorlage.',
                urgency: Urgency::MEDIUM, customFields: [], requesterId: 3, attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
                serviceCenterId: 1, createdByUserId: 4, coRequesterUserIds: [],
            ));
        }, 'Endanwender darf sensible Vorlage nicht im Auftrag erstellen');

        $this->assertThrows(ValidationException::class, static function () use ($ticketService): void {
            $ticketService->createServiceRequest(new CreateServiceRequestDto(
                catalogItemId: 2, title: 'Sonderrecht mit Mitmelder', description: 'Versuch eines Endanwenders mit Mitmelder für sensible Vorlage.',
                urgency: Urgency::MEDIUM, customFields: [], requesterId: 3, attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
                serviceCenterId: 1, createdByUserId: 3, coRequesterUserIds: [5],
            ));
        }, 'Endanwender darf sensible Vorlage nicht mit Mitmeldern erstellen');

        $staffSensitive = $ticketService->createServiceRequest(new CreateServiceRequestDto(
            catalogItemId: 2, title: 'Sonderrecht durch Bearbeiter', description: 'Bearbeiter erstellt im Auftrag trotz Endanwender-Sperre.',
            urgency: Urgency::MEDIUM, customFields: [], requesterId: 3, attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
            serviceCenterId: 1, createdByUserId: 2, coRequesterUserIds: [],
        ));
        $this->assertSame(3, $staffSensitive->requesterId, 'Staff darf sensible Vorlage weiterhin im Auftrag anlegen');

        // 4. Vertrauliches Center (HR ID 2: allow_requester_co_requesters=0) blockiert Endanwender-Mitmelder
        $this->assertThrows(ValidationException::class, static function () use ($ticketService): void {
            $ticketService->createIncident(new CreateIncidentDto(
                title: 'Vertrauliches HR-Anliegen', description: 'Endanwender versucht Mitmelder in vertraulichem HR-Center.',
                category: 'Personal', impact: Impact::LOW, urgency: Urgency::MEDIUM, requesterId: 3, attachment: null,
                ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 2, createdByUserId: 3, coRequesterUserIds: [4],
            ));
        }, 'Vertrauliches Service-Center blockiert Endanwender-Mitmelder bei Erstellung');
    }

    private function testCoRequesterCrudLimitsSelfLeaveAndPrimarySwap(): void
    {
        $env = $this->createEnv();
        /** @var F114Store $s */
        $s = $env['store'];
        /** @var TicketService $ticketService */
        $ticketService = $env['ticketService'];
        /** @var TicketCoRequesterService $coReqService */
        $coReqService = $env['coReqService'];

        $ticket = $ticketService->createIncident(new CreateIncidentDto(
            title: 'VPN-Verbindung bricht ab', description: 'VPN trennt sich alle 10 Minuten während Meetings.',
            category: 'Netzwerk & VPN', impact: Impact::MEDIUM, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 1,
        ));

        // 1. Hauptmelder (3) fügt Assistenz (4) hinzu
        $added = $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 4, actorUserId: 3, actorRole: UserRole::REQUESTER,
        ));
        $this->assertSame(4, $added->userId, 'Mitmelder ID 4 wurde hinzugefügt');

        // Duplikat, Hauptmelder selbst, inaktiver Benutzer
        $this->assertThrows(ValidationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 4, actorUserId: 3, actorRole: UserRole::REQUESTER,
        )), 'Doppelter Mitmelder wird abgewiesen');

        $this->assertThrows(ValidationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 3, actorUserId: 3, actorRole: UserRole::REQUESTER,
        )), 'Hauptmelder darf nicht als Mitmelder hinzugefügt werden');

        $this->assertThrows(ValidationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 8, actorUserId: 2, actorRole: UserRole::AGENT,
        )), 'Inaktiver Benutzer darf nicht als Mitmelder hinzugefügt werden');

        // 2. Mitmelder (4) darf keine weiteren Personen hinzufügen oder andere entfernen
        $this->assertThrows(AuthorizationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 5, actorUserId: 4, actorRole: UserRole::REQUESTER,
        )), 'Mitmelder darf keine weiteren Mitmelder hinzufügen');

        $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 5, actorUserId: 3, actorRole: UserRole::REQUESTER,
        ));
        $this->assertThrows(AuthorizationException::class, static fn() => $coReqService->removeCoRequester(new RemoveTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 5, actorUserId: 4, actorRole: UserRole::REQUESTER,
        )), 'Mitmelder darf keine fremden Mitmelder entfernen');

        // 3. Selbst-Austritt (Ticket verlassen)
        $coReqService->removeCoRequester(new RemoveTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 5, actorUserId: 5, actorRole: UserRole::REQUESTER,
        ));
        $this->assert(!$coReqService->isCoRequester($ticket->id, 5), 'Selbst-Austritt entfernt Mitmelder sofort');
        $hasSelfLeftAudit = count(array_filter($s->auditLogs, static fn(array $l): bool => $l['action'] === 'ticket_co_requester_self_left')) === 1;
        $this->assert($hasSelfLeftAudit, 'Selbst-Austritt wird im Audit-Log dokumentiert');

        // 4. Hauptmelder-Wechsel: Nur Staff (2), nicht Endanwender (3)
        $this->assertThrows(AuthorizationException::class, static fn() => $coReqService->changePrimaryRequester(new ChangePrimaryRequesterDto(
            ticketId: $ticket->id, newRequesterUserId: 4, actorUserId: 3, actorRole: UserRole::REQUESTER,
        )), 'Endanwender darf Hauptmelder nicht wechseln');

        $swapped = $coReqService->changePrimaryRequester(new ChangePrimaryRequesterDto(
            ticketId: $ticket->id, newRequesterUserId: 4, actorUserId: 2, actorRole: UserRole::AGENT, keepPreviousAsCoRequester: true,
        ));
        $this->assertSame(4, $swapped->requesterId, 'Neuer Hauptmelder ist ID 4');
        $this->assert(!$coReqService->isCoRequester($ticket->id, 4), 'Beförderter Mitmelder aus ticket_co_requesters entfernt');
        $this->assert($coReqService->isCoRequester($ticket->id, 3), 'Bisheriger Hauptmelder (3) bleibt automatisch Mitmelder');

        $swappedHard = $coReqService->changePrimaryRequester(new ChangePrimaryRequesterDto(
            ticketId: $ticket->id, newRequesterUserId: 5, actorUserId: 2, actorRole: UserRole::AGENT, keepPreviousAsCoRequester: false,
        ));
        $this->assertSame(5, $swappedHard->requesterId, 'Harter Wechsel auf ID 5');
        $this->assert(!$coReqService->isCoRequester($ticket->id, 4), 'Vorheriger Hauptmelder (4) bei keepPrevious=false nicht Mitmelder');

        // 5. Obergrenze 20 Mitmelder
        $now = $env['clock']->now();
        for ($i = 200; $i < 221; $i++) {
            $s->users[$i] = new User(
                id: $i, roleId: 3, role: UserRole::REQUESTER, roleName: 'Melder', username: "u{$i}",
                email: "u{$i}@firma.de", passwordHash: 'h', firstName: 'User', lastName: (string) $i,
                department: 'Team', phone: null, isActive: true, isAnonymized: false, anonymizedAt: null,
                failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null, createdAt: $now, updatedAt: $now,
                roleSlug: 'requester',
            );
        }
        for ($i = 200; $i <= 218; $i++) {
            $coReqService->addCoRequester(new AddTicketCoRequesterDto(
                ticketId: $ticket->id, targetUserId: $i, actorUserId: 2, actorRole: UserRole::AGENT,
            ));
        }
        $this->assertSame(20, count($coReqService->findCoRequesterUserIds($ticket->id)), 'Exakt 20 Mitmelder erreicht');
        $this->assertThrows(ValidationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 219, actorUserId: 2, actorRole: UserRole::AGENT,
        )), '21. Mitmelder wird durch Limit 20 abgewiesen');

        // 6. Geschlossenes Ticket sperrt Änderungen
        $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $ticket->id, targetStatus: TicketStatus::RESOLVED, expectedVersion: $swappedHard->version,
            actorUserId: 2, actorRole: UserRole::AGENT, resolutionSummary: 'VPN-Zertifikat erfolgreich erneuert.',
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $resolved = $env['ticketRepo']->findById($ticket->id);
        $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $ticket->id, targetStatus: TicketStatus::CLOSED, expectedVersion: $resolved->version,
            actorUserId: 5, actorRole: UserRole::REQUESTER, resolutionSummary: null,
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $this->assertThrows(ValidationException::class, static fn() => $coReqService->removeCoRequester(new RemoveTicketCoRequesterDto(
            ticketId: $ticket->id, targetUserId: 3, actorUserId: 2, actorRole: UserRole::AGENT,
        )), 'Geschlossenes Ticket sperrt Entfernen von Mitmeldern');
    }

    private function testPortalLifecycleCommentsStatusAndListFilters(): void
    {
        $env = $this->createEnv();
        /** @var F114Store $s */
        $s = $env['store'];
        /** @var TicketService $ticketService */
        $ticketService = $env['ticketService'];

        $ticket = $ticketService->createIncident(new CreateIncidentDto(
            title: 'ERP-Rechnungsdruck hängt', description: 'Beim Drucken von Sammelrechnungen bleibt der Dialog stehen.',
            category: 'ERP & Fachanwendungen', impact: Impact::MEDIUM, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 1,
            createdByUserId: 3, coRequesterUserIds: [5],
        ));

        // Agent schreibt interne Notiz + öffentlichen Kommentar
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId: $ticket->id, authorId: 2, authorRole: UserRole::AGENT, body: 'INTERNES GEHEIMNIS', isInternal: true,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId: $ticket->id, authorId: 2, authorRole: UserRole::AGENT, body: 'Hallo, welche Belegnummer war betroffen?', isInternal: false,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));

        // 1. Mitmelder (5) sieht Ticket & öffentlichen Kommentar, aber KEINE interne Notiz
        $detailsCoReq = $ticketService->getTicketDetailsForUser($ticket->id, 5, UserRole::REQUESTER, canViewAll: false, viewerRoleSlug: 'requester');
        $this->assert($detailsCoReq['isCoRequester'], 'isCoRequester ist true für Mitmelder');
        $this->assert(!$detailsCoReq['isPrimaryRequester'], 'isPrimaryRequester ist false für Mitmelder');
        $this->assertSame(1, count($detailsCoReq['comments']), 'Mitmelder sieht nur den 1 öffentlichen Kommentar');
        $this->assert($detailsCoReq['comments'][0]->isInternal === false, 'Interne Notiz bleibt strikt verborgen');

        $this->assertThrows(AuthorizationException::class, static fn() => $ticketService->getTicketDetailsForUser(
            $ticket->id, 7, UserRole::REQUESTER, canViewAll: false, viewerRoleSlug: 'requester'
        ), 'Unbeteiligter Endanwender darf Ticket nicht sehen');

        $this->assertThrows(AuthorizationException::class, static fn() => $ticketService->addComment(new AddTicketCommentDto(
            ticketId: $ticket->id, authorId: 5, authorRole: UserRole::REQUESTER, body: 'Versuch intern', isInternal: true,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        )), 'Mitmelder darf keine interne Notiz posten');

        // 2. Öffentlicher Kommentar von Mitmelder (5) benachrichtigt Hauptmelder (3), NICHT Autor (5)
        $s->mails = [];
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId: $ticket->id, authorId: 5, authorRole: UserRole::REQUESTER, body: 'Es war Belegnummer 2026-9911.', isInternal: false,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $commentMails = array_values(array_filter($s->mails, static fn(EnqueueMailDto $m): bool => $m->eventName === 'ticket.commented'));
        $this->assertSame(1, count($commentMails), 'Genau 1 Kommentar-Mail an den anderen Melder (Hauptmelder 3)');
        $this->assertSame('boss@firma.de', $commentMails[0]->recipientEmail, 'Hauptmelder erhält Kommentar-Mail, Autor nicht');

        // 3. Pending-Customer Auto-Resume durch Mitmelder (5)
        $fresh = $env['ticketRepo']->findById($ticket->id);
        $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $ticket->id, targetStatus: TicketStatus::IN_PROGRESS, expectedVersion: $fresh->version,
            actorUserId: 2, actorRole: UserRole::AGENT, resolutionSummary: null,
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $fresh = $env['ticketRepo']->findById($ticket->id);
        $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $ticket->id, targetStatus: TicketStatus::PENDING_CUSTOMER, expectedVersion: $fresh->version,
            actorUserId: 2, actorRole: UserRole::AGENT, resolutionSummary: null,
            comment: 'Bitte Screenshot senden.', isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));

        $s->mails = [];
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId: $ticket->id, authorId: 5, authorRole: UserRole::REQUESTER, body: 'Screenshot ist jetzt da.', isInternal: false,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $resumed = $env['ticketRepo']->findById($ticket->id);
        $this->assertSame(TicketStatus::IN_PROGRESS, $resumed->status, 'Mitmelder-Antwort weckt PENDING_CUSTOMER automatisch auf');
        $this->assert($resumed->lastActivityIsRequester, 'lastActivityIsRequester ist true nach Mitmelder-Antwort');
        $dupCommentMails = array_filter($s->mails, static fn(EnqueueMailDto $m): bool => $m->eventName === 'ticket.commented');
        $this->assertSame(0, count($dupCommentMails), 'Kein doppeltes ticket.commented-Mail bei Auto-Resume');

        // 4. Mitmelder-Antwort auf RESOLVED eröffnet wieder; Mitmelder darf Lösung bestätigen (CLOSED)
        $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $ticket->id, targetStatus: TicketStatus::RESOLVED, expectedVersion: $resumed->version,
            actorUserId: 2, actorRole: UserRole::AGENT, resolutionSummary: 'Druckwarteschlange zurückgesetzt.',
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $resolved = $env['ticketRepo']->findById($ticket->id);
        $ticketService->addComment(new AddTicketCommentDto(
            ticketId: $ticket->id, authorId: 5, authorRole: UserRole::REQUESTER, body: 'Leider hängt der Druck wieder.', isInternal: false,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $reopened = $env['ticketRepo']->findById($ticket->id);
        $this->assertSame(TicketStatus::IN_PROGRESS, $reopened->status, 'Mitmelder-Antwort auf RESOLVED eröffnet Ticket wieder (F-112)');

        $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $ticket->id, targetStatus: TicketStatus::RESOLVED, expectedVersion: $reopened->version,
            actorUserId: 2, actorRole: UserRole::AGENT, resolutionSummary: 'Treiber aktualisiert.',
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $resolved2 = $env['ticketRepo']->findById($ticket->id);
        $closed = $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $ticket->id, targetStatus: TicketStatus::CLOSED, expectedVersion: $resolved2->version,
            actorUserId: 5, actorRole: UserRole::REQUESTER, resolutionSummary: null,
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $this->assertSame(TicketStatus::CLOSED, $closed->status, 'Mitmelder darf Lösung bestätigen und Ticket schließen');

        // 4b. Mitmelder mit anderer Basisrolle (z. B. APPROVER ohne Staff-Center-Zugriff) darf ebenfalls als Melder handeln
        $approverTicket = $ticketService->createIncident(new CreateIncidentDto(
            title: 'Freigeber als Mitmelder', description: 'Prüft Gleichstellung eines Mitmelders mit Rolle APPROVER.',
            category: 'Sonstiges', impact: Impact::LOW, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 1,
            createdByUserId: 3, coRequesterUserIds: [6],
        ));
        $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $approverTicket->id, targetStatus: TicketStatus::RESOLVED, expectedVersion: $approverTicket->version,
            actorUserId: 2, actorRole: UserRole::AGENT, resolutionSummary: 'Problem wurde vollständig behoben.',
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $resolvedAppr = $env['ticketRepo']->findById($approverTicket->id);
        $closedByApprCoReq = $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $approverTicket->id, targetStatus: TicketStatus::CLOSED, expectedVersion: $resolvedAppr->version,
            actorUserId: 6, actorRole: UserRole::APPROVER, resolutionSummary: null,
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $this->assertSame(TicketStatus::CLOSED, $closedByApprCoReq->status, 'Mitmelder mit Basisrolle APPROVER darf Lösung wie Melder bestätigen');

        // 4c. View-Regressionstest: views/tickets/show.php schaltet Kommentar-Composer & Resolved-Aktionen für Mitmelder ($isAnyRequester) frei
        $showViewSource = (string) file_get_contents(dirname(__DIR__, 2) . '/views/tickets/show.php');
        $this->assert(str_contains($showViewSource, '$isAnyRequester        = $isPrimaryRequester || $isCoRequester;'), 'show.php definiert $isAnyRequester für Haupt- & Mitmelder');
        $this->assert(str_contains($showViewSource, '|| $isAnyRequester'), 'show.php schaltet Kommentar-/Anhangs-Composer für Mitmelder frei');
        $this->assert(str_contains($showViewSource, '&& $isAnyRequester'), 'show.php schaltet Resolved-Schnellaktionen für Mitmelder frei');
        $this->assert(!str_contains($showViewSource, '$ticket->requesterId === $currentUserId' . "\n" . '                    && $ticket->status'), 'show.php schränkt Resolved-Aktionen nicht mehr auf Hauptmelder ein');

        // 5. Listen-Sichtbarkeit, Schnellfilter „Mitgemeldet“ & Bearbeiter-Suche nach Mitmelder
        $ownListForCoReq = $ticketService->listTicketsForUser(new TicketFilterDto(), 5, canViewAll: false, viewerRoleSlug: 'requester');
        $this->assertSame(1, count($ownListForCoReq), 'Mitmelder sieht Ticket in „Meine Tickets“');

        $coReqOnly = $ticketService->listTicketsForUser(new TicketFilterDto(involvementFilter: 'co_requested'), 5, canViewAll: false, viewerRoleSlug: 'requester');
        $this->assertSame(1, count($coReqOnly), 'Schnellfilter co_requested liefert mitgemeldetes Ticket');

        $counts = $ticketService->getInvolvementCountsForUser(5, 'requester');
        $this->assertSame(1, $counts['co_requested'], 'Involvement-Zähler enthält co_requested = 1');

        $searchHits = $ticketService->listTicketsForUser(new TicketFilterDto(searchQuery: 'Kollegin'), 2, canViewAll: true, viewerRoleSlug: 'agent');
        $this->assertSame(1, count($searchHits), 'Bearbeiter-Suche findet Tickets über Mitmelder-Namen');
    }

    private function testConfidentialServiceCenterAndBiDirectional4ApAndAntiLeak(): void
    {
        $env = $this->createEnv();
        /** @var F114Store $s */
        $s = $env['store'];
        /** @var TicketService $ticketService */
        $ticketService = $env['ticketService'];
        /** @var TicketCoRequesterService $coReqService */
        $coReqService = $env['coReqService'];
        /** @var TicketCollaborationService $collabService */
        $collabService = $env['collabService'];
        /** @var ApprovalWorkflowService $approvalService */
        $approvalService = $env['approvalService'];

        // 1. Vertrauliches HR-Ticket (Center 2, is_confidential=1, allow_requester_co_requesters=0)
        $hrTicket = $ticketService->createIncident(new CreateIncidentDto(
            title: 'Personalakte Rückfrage', description: 'Vertrauliche Rückfrage zu Arbeitszeitmodell.',
            category: 'Personal', impact: Impact::LOW, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 2,
        ));

        $this->assertThrows(AuthorizationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $hrTicket->id, targetUserId: 4, actorUserId: 3, actorRole: UserRole::REQUESTER,
        )), 'Endanwender darf im vertraulichen Center keinen Mitmelder hinzufügen');

        $this->assertThrows(ValidationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $hrTicket->id, targetUserId: 4, actorUserId: 9, actorRole: UserRole::AGENT, confidentialAcknowledged: false,
        )), 'Staff im vertraulichen Center benötigt explizite Vertraulichkeits-Bestätigung');

        $coAdded = $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $hrTicket->id, targetUserId: 4, actorUserId: 9, actorRole: UserRole::AGENT, confidentialAcknowledged: true,
        ));
        $this->assert($coAdded->confidentialAcknowledged, 'confidentialAcknowledged wird persistiert');

        $hrDetails = $ticketService->getTicketDetailsForUser($hrTicket->id, 4, UserRole::REQUESTER, canViewAll: false, viewerRoleSlug: 'requester');
        $this->assertSame($hrTicket->id, $hrDetails['ticket']->id, 'Freigegebener Mitmelder sieht vertrauliches Ticket (öffentlich)');

        $this->assertThrows(AuthorizationException::class, static fn() => $ticketService->getTicketDetailsForUser(
            $hrTicket->id, 7, UserRole::REQUESTER, canViewAll: false, viewerRoleSlug: 'requester'
        ), 'Unbefugter Dritter bleibt vom vertraulichen Ticket ausgesperrt');

        // 2. Beidseitiger Anti-Leak- & 4AP-Schutz auf normalem IT-Ticket
        $itTicket = $ticketService->createIncident(new CreateIncidentDto(
            title: 'Software-Lizenz benötigt', description: 'Bitte zusätzliche CAD-Lizenz bereitstellen.',
            category: 'ERP & Fachanwendungen', impact: Impact::LOW, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 1,
            createdByUserId: 4, coRequesterUserIds: [5],
        ));

        // Anti-Leak Richtung 1: Mitmelder (5) darf NICHT als interner Zuarbeiter hinzugezogen werden
        $this->assertThrows(ValidationException::class, static fn() => $collabService->addCollaboration(new AddTicketCollaborationDto(
            ticketId: $itTicket->id, targetType: TicketCollaborationTargetType::USER, targetUserId: 5, requestNote: 'Bitte prüfen', actorUserId: 2,
        )), 'Mitmelder darf nicht als interner Zuarbeiter hinzugezogen werden');

        // Anti-Leak Richtung 2: Aktiver interner Zuarbeiter (7) darf NICHT als Mitmelder hinzugefügt werden
        $collabService->addCollaboration(new AddTicketCollaborationDto(
            ticketId: $itTicket->id, targetType: TicketCollaborationTargetType::USER, targetUserId: 7, requestNote: 'Zuarbeit Netzwerk', actorUserId: 2,
        ));
        $this->assertThrows(ValidationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $itTicket->id, targetUserId: 7, actorUserId: 2, actorRole: UserRole::AGENT,
        )), 'Aktiver interner Zuarbeiter darf nicht als Mitmelder hinzugefügt werden');

        // 4AP Richtung 1: Mitmelder (5) und Ersteller (4) auch nach Austritt per 4AP gesperrt
        $this->assertThrows(ValidationException::class, static fn() => $approvalService->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId: $itTicket->id, title: 'Freigabe', requestReason: 'Kostenprüfung', approverSource: WorkflowApproverSource::USER, approverUserId: 5, actorUserId: 2,
        )), 'Mitmelder darf per 4AP nicht als Genehmiger angefordert werden');

        $coReqService->removeCoRequester(new RemoveTicketCoRequesterDto(
            ticketId: $itTicket->id, targetUserId: 4, actorUserId: 4, actorRole: UserRole::REQUESTER,
        ));
        $this->assertThrows(ValidationException::class, static fn() => $approvalService->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId: $itTicket->id, title: 'Freigabe', requestReason: 'Kostenprüfung', approverSource: WorkflowApproverSource::USER, approverUserId: 4, actorUserId: 2,
        )), 'Ersteller bleibt auch nach Austritt per 4AP als Genehmiger gesperrt');

        // 4AP Richtung 2: Aktiver Genehmiger (6) darf NICHT nachträglich als Mitmelder hinzugefügt werden
        $approvalService->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId: $itTicket->id, title: 'Budgetfreigabe', requestReason: 'Lizenzkosten', approverSource: WorkflowApproverSource::USER, approverUserId: 6, actorUserId: 2,
        ));
        $this->assertThrows(ValidationException::class, static fn() => $coReqService->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $itTicket->id, targetUserId: 6, actorUserId: 3, actorRole: UserRole::REQUESTER,
        )), 'Aktiver Genehmiger darf nicht nachträglich als Mitmelder hinzugefügt werden');

        // Gruppen-Genehmigung: Mitmelder (5) in Gruppe ist per 4AP ausgeschlossen, Gruppenkollege (6) darf abstimmen
        $now = $env['clock']->now();
        $s->groups[10] = new CustomGroup(id: 10, slug: 'fin', name: 'Finanzen', description: null, isActive: true, createdAt: $now, updatedAt: $now);
        $s->groupMembers[10] = [5, 6];
        $groupApproval = $approvalService->requestAdhocApproval(new RequestAdhocApprovalDto(
            ticketId: $itTicket->id, title: 'Gruppenfreigabe', requestReason: 'Team-Check', approverSource: WorkflowApproverSource::CUSTOM_GROUP, customGroupId: 10, actorUserId: 2,
        ));
        $this->assert(!$approvalService->canUserDecideApproval($groupApproval, 5, 'requester'), 'Mitmelder in Genehmigergruppe ist per 4AP ausgeschlossen');
        $this->assert($approvalService->canUserDecideApproval($groupApproval, 6, 'approver'), 'Unbeteiligtes Gruppenmitglied (6) darf entscheiden');

        $this->assertThrows(AuthorizationException::class, static fn() => $approvalService->decide(new DecideApprovalDto(
            approvalId: $groupApproval->id, decision: ApprovalStatus::APPROVED, comment: 'Selbstversuch', userId: 5, userRoleSlug: 'requester', expectedTicketId: $itTicket->id,
        )), 'Mitmelder kann Gruppen-Genehmigung nicht durchboxen');
    }

    private function testTransferToConfidentialServiceCenterDecision(): void
    {
        $env = $this->createEnv();
        /** @var F114Store $s */
        $s = $env['store'];
        /** @var TicketService $ticketService */
        $ticketService = $env['ticketService'];
        /** @var TicketTransferService $transferService */
        $transferService = $env['transferService'];
        /** @var TicketCoRequesterService $coReqService */
        $coReqService = $env['coReqService'];

        $ticketA = $ticketService->createIncident(new CreateIncidentDto(
            title: 'Fehlleitung an IT statt HR', description: 'Dieses Ticket enthält sensible Personaldaten.',
            category: 'Sonstiges', impact: Impact::LOW, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 1,
            createdByUserId: 3, coRequesterUserIds: [4, 5],
        ));

        // 1. Transfer nach vertraulichem Center HR (2) OHNE Entscheidung -> ValidationException
        $this->assertThrows(ValidationException::class, static fn() => $transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
            ticketId: $ticketA->id, targetServiceCenterId: 2, targetAgentId: null,
            transferReason: 'Gehört fachlich in die Personalabteilung.', actorUserId: 2, expectedVersion: $ticketA->version,
        )), 'Transfer mit Mitmeldern in vertrauliches Center erzwingt bewusste Entscheidung');

        // 2. Transfer mit removeCoRequesters=true -> alle Mitmelder entfernt + Audit
        $transferredA = $transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
            ticketId: $ticketA->id, targetServiceCenterId: 2, targetAgentId: 9,
            transferReason: 'Gehört fachlich in die Personalabteilung.', actorUserId: 2, expectedVersion: $ticketA->version,
            removeCoRequesters: true,
        ));
        $this->assertSame(2, $transferredA->serviceCenterId, 'Ticket A nach HR verschoben');
        $this->assertSame([], $coReqService->findCoRequesterUserIds($ticketA->id), 'Alle Mitmelder wurden beim Transfer entfernt');
        $lastLogA = end($s->auditLogs);
        $this->assertSame(2, $lastLogA['newValues']['co_requesters_removed'] ?? 0, 'Audit-Log dokumentiert 2 entfernte Mitmelder');

        // 3. Transfer mit keepCoRequestersAcknowledged=true -> Mitmelder bewusst beibehalten
        $ticketB = $ticketService->createIncident(new CreateIncidentDto(
            title: 'Zweites Ticket für HR-Transfer', description: 'Assistenz muss auch nach HR-Transfer beteiligt bleiben.',
            category: 'Sonstiges', impact: Impact::LOW, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 1,
            createdByUserId: 3, coRequesterUserIds: [4],
        ));
        $transferService->transferToServiceCenter(new TransferTicketServiceCenterDto(
            ticketId: $ticketB->id, targetServiceCenterId: 2, targetAgentId: 9,
            transferReason: 'Assistenz ist befugt.', actorUserId: 2, expectedVersion: $ticketB->version,
            removeCoRequesters: false, keepCoRequestersAcknowledged: true,
        ));
        $this->assertSame([4], $coReqService->findCoRequesterUserIds($ticketB->id), 'Mitmelder (4) bleibt nach bewusster Bestätigung erhalten');
        $lastLogB = end($s->auditLogs);
        $this->assertSame(true, $lastLogB['newValues']['co_requesters_kept_acknowledged'] ?? false, 'Audit-Log dokumentiert bewusste Beibehaltung');
    }

    private function testNotificationsAutoCloseInboundEmailAndCsatPrimaryOnly(): void
    {
        $env = $this->createEnv();
        /** @var F114Store $s */
        $s = $env['store'];
        $clock = $env['clock'];
        /** @var TicketService $ticketService */
        $ticketService = $env['ticketService'];
        /** @var TicketCoRequesterRepository $coReqRepo */
        $coReqRepo = $env['coReqRepo'];

        // 1. TicketCreatedEvent (Assistenz 4 [EN] im Auftrag von Chefin 3 [DE] + Kollegin 5 [EN])
        $ticket = $ticketService->createIncident(new CreateIncidentDto(
            title: 'Konferenzraum-Beamer ohne Bild', description: 'HDMI-Eingang im Raum Nord liefert kein Signal.',
            category: 'Arbeitsplatz & Hardware', impact: Impact::LOW, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 1,
            createdByUserId: 4, coRequesterUserIds: [5],
        ));

        $this->assertSame(3, count($s->mails), 'Genau 3 Erstellungs-/Mitmelder-Mails (Chefin, Assistenz, Kollegin)');
        $byEmail = [];
        foreach ($s->mails as $m) {
            $byEmail[$m->recipientEmail] = $m;
        }
        $this->assertSame('ticket.created', $byEmail['boss@firma.de']->eventName, 'Hauptmelder erhält ticket.created');
        $this->assert(str_contains($byEmail['boss@firma.de']->bodyText, 'David Assistenz'), 'Hauptmelder-Mail enthält Im-Auftrag-Hinweis');
        $this->assertSame('ticket.created', $byEmail['assist@firma.de']->eventName, 'Ersteller (Im Auftrag) erhält ticket.created auf EN');
        $this->assert(str_contains($byEmail['assist@firma.de']->subject, 'Receipt Confirmation'), 'Assistenz-Mail nutzt persönliche Sprache EN');
        $this->assertSame('ticket.co_requester_added', $byEmail['colleague@firma.de']->eventName, 'Zusätzliche Mitmelderin erhält ticket.co_requester_added');
        $this->assert(str_contains($byEmail['colleague@firma.de']->subject, 'co-requester'), 'Mitmelder-Mail nutzt persönliche Sprache EN');

        // 2. Statuswechsel informiert alle 3 Melder
        $s->mails = [];
        $ticketService->changeStatus(new ChangeTicketStatusDto(
            ticketId: $ticket->id, targetStatus: TicketStatus::RESOLVED, expectedVersion: $ticket->version,
            actorUserId: 2, actorRole: UserRole::AGENT, resolutionSummary: 'HDMI-Kabel getauscht.',
            comment: null, isInternalComment: false, ipAddress: '127.0.0.1', userAgent: 'PHPUnit',
        ));
        $statusMails = array_filter($s->mails, static fn(EnqueueMailDto $m): bool => $m->eventName === 'ticket.status_changed');
        $this->assertSame(3, count($statusMails), 'Statuswechsel-Mail geht an Hauptmelder + alle aktiven Mitmelder');

        // 3. Auto-Close Vorwarnung & Abschluss-Mail gehen an alle 3 Melder
        $s->mails = [];
        $autoCloseSvc = new TicketAutoCloseService(
            pdo:                           $env['pdo'],
            ticketRepository:              $env['ticketRepo'],
            slaRepository:                 $env['slaRepo'],
            userRepository:                $env['userRepo'],
            auditLogger:                   $env['auditLogger'],
            eventDispatcher:               $env['dispatcher'],
            clock:                         $clock,
            approvalWorkflowService:       $env['approvalService'],
            serviceCenterRepository:       $env['scRepo'],
            notificationPreferenceService: $env['prefService'],
            coRequesterRepository:         $coReqRepo,
        );
        $clock->advanceDays(6);
        $autoCloseSvc->processDueTickets();
        $warnMails = array_filter($s->mails, static fn(EnqueueMailDto $m): bool => $m->eventName === 'ticket.auto_close_warning');
        $this->assertSame(3, count($warnMails), 'Auto-Close-Vorwarnung geht an Hauptmelder + alle Mitmelder');

        $s->mails = [];
        $clock->advanceDays(3);
        $autoCloseSvc->processDueTickets();
        $closeMails = array_filter($s->mails, static fn(EnqueueMailDto $m): bool => $m->eventName === 'ticket.auto_closed');
        $this->assertSame(3, count($closeMails), 'Auto-Close-Abschlussmail geht an Hauptmelder + alle Mitmelder');

        // 4. CSAT (F-008): Bewertungsanfrage geht AUSSCHLIESSLICH an den Hauptmelder (ID 3)
        $s->mails = [];
        $csatRepo = new class($env['pdo'], $s) extends CsatRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function getCsatSettings(): CsatConfigurationDto {
                return new CsatConfigurationDto(
                    enabled:           true,
                    tokenValidityDays: 14,
                    cooldownDays:      0,
                    defaultSampleRate: 100,
                );
            }
            public function hasFeedbackForTicket(int $ticketId): bool {
                foreach ($this->s->csatFeedbacks as $fb) {
                    if ($fb['ticketId'] === $ticketId) { return true; }
                }
                return false;
            }
            public function hasRecentFeedbackForRequester(int $requesterId, int $cooldownDays, DateTimeImmutable $now): bool { return false; }
            public function createInvitation(
                int $ticketId,
                int $serviceCenterId,
                ?int $catalogItemId,
                ?int $agentId,
                string $tokenHash,
                DateTimeImmutable $expiresAt,
                DateTimeImmutable $createdAt,
            ): int {
                $id = ++$this->s->nextId;
                $this->s->csatFeedbacks[$id] = ['ticketId' => $ticketId];
                return $id;
            }
            public function findFeedbackByTicketId(int $ticketId): ?\App\Models\TicketFeedback { return null; }
        };
        $catalogRepo = new class($env['pdo'], $s) extends ServiceCatalogRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCatalogItem { return $this->s->catalogItems[$id] ?? null; }
        };
        $csatService = new CsatService(
            pdo:                      $env['pdo'],
            csatRepository:           $csatRepo,
            serviceCenterRepository:  $env['scRepo'],
            serviceCatalogRepository: $catalogRepo,
            userRepository:           $env['userRepo'],
            slaRepository:            $env['slaRepo'],
            auditLogger:              $env['auditLogger'],
            clock:                    $clock,
        );
        $freshClosed = $env['ticketRepo']->findById($ticket->id);
        $csatService->evaluateAndTriggerFeedback($freshClosed, $clock->now(), forcedSampleRoll: 1);
        $csatMails = array_values(array_filter($s->mails, static fn(EnqueueMailDto $m): bool => $m->eventName === 'ticket.csat_survey'));
        $this->assertSame(1, count($csatMails), 'CSAT-Umfrage geht exakt einmal raus');
        $this->assertSame('boss@firma.de', $csatMails[0]->recipientEmail, 'Nur der Hauptmelder erhält die CSAT-Bewertungsanfrage');

        // 5. Eingehende E-Mail-Antwort eines Mitmelders (inkl. vertrauliches HR-Ticket!)
        $hrTicket = $ticketService->createIncident(new CreateIncidentDto(
            title: 'Vertrauliches E-Mail-Ticket', description: 'Test für eingehende Antwort eines Mitmelders.',
            category: 'Personal', impact: Impact::LOW, urgency: Urgency::MEDIUM, requesterId: 3,
            attachment: null, ipAddress: '127.0.0.1', userAgent: 'PHPUnit', serviceCenterId: 2,
        ));
        $env['coReqService']->addCoRequester(new AddTicketCoRequesterDto(
            ticketId: $hrTicket->id, targetUserId: 5, actorUserId: 9, actorRole: UserRole::AGENT, confidentialAcknowledged: true,
        ));

        $ticketEmailRepo = new class($env['pdo'], $s) extends TicketEmailRepository {
            public function __construct(PDO $pdo, private F114Store $s) { parent::__construct($pdo); }
            public function insert(TicketEmail $email): int {
                $id = ++$this->s->nextId;
                $this->s->ticketEmails[$id] = new TicketEmail(
                    id: $id, ticketId: $email->ticketId, commentId: $email->commentId, direction: $email->direction,
                    recipientType: $email->recipientType, senderEmail: $email->senderEmail, senderName: $email->senderName,
                    recipientEmail: $email->recipientEmail, recipientName: $email->recipientName, ccEmails: $email->ccEmails,
                    subject: $email->subject, bodyText: $email->bodyText, bodyHtml: $email->bodyHtml,
                    messageId: $email->messageId, inReplyTo: $email->inReplyTo, referencesHeader: $email->referencesHeader,
                    mailAccountId: $email->mailAccountId, serviceCenterId: $email->serviceCenterId,
                    createdByUserId: $email->createdByUserId, createdAt: $email->createdAt,
                );
                return $id;
            }
            public function updateCommentId(int $emailId, int $commentId): void {}
            public function findById(int $id): ?TicketEmail { return $this->s->ticketEmails[$id] ?? null; }
            public function findByMessageId(string $messageId): ?TicketEmail {
                foreach ($this->s->ticketEmails as $e) {
                    if ($e->messageId === $messageId) { return $e; }
                }
                return null;
            }
            public function findOutboundRecipientEmailsByTicketId(int $ticketId): array {
                $addrs = [];
                foreach ($this->s->ticketEmails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::OUTBOUND) {
                        $primary = strtolower(trim($e->recipientEmail));
                        if ($primary !== '') {
                            $addrs[$primary] = true;
                        }
                        if ($e->ccEmails !== null && trim($e->ccEmails) !== '') {
                            foreach (preg_split('/[,;]+/', $e->ccEmails) ?: [] as $cc) {
                                $clean = strtolower(trim($cc));
                                if ($clean !== '') {
                                    $addrs[$clean] = true;
                                }
                            }
                        }
                    }
                }
                return array_keys($addrs);
            }
        };

        $imapService = new ImapIngestService(
            ticketService:           $ticketService,
            ticketRepository:        $env['ticketRepo'],
            slaRepository:           $env['slaRepo'],
            userRepository:          $env['userRepo'],
            clock:                   $clock,
            ticketEmailRepository:   $ticketEmailRepo,
            serviceCenterRepository: $env['scRepo'],
            coRequesterRepository:   $coReqRepo,
        );

        $replyRes = $imapService->processInboundEmail(new InboundEmailDto(
            messageId:  '<coreq-reply-01@firma.de>',
            fromEmail:  'colleague@firma.de',
            fromName:   'Eva Kollegin',
            subject:    "Re: [{$hrTicket->ticketNumber}] Vertrauliches E-Mail-Ticket",
            bodyText:   'Hier sind die ergänzenden Unterlagen von meiner Seite.',
            inReplyTo:  null,
            references: null,
            headers:    [],
        ));
        $this->assertSame('comment_added', $replyRes['action'], 'E-Mail-Antwort einer Mitmelderin am vertraulichen Ticket wird zugeordnet');
        $this->assertSame($hrTicket->id, $replyRes['ticketId'], 'Ticket-ID stimmt beim Subject-Match für Mitmelderin');

        $storedEmail = $ticketEmailRepo->findByMessageId('<coreq-reply-01@firma.de>');
        $this->assertSame(EmailRecipientType::REQUESTER, $storedEmail?->recipientType, 'Eingehende Antwort eines Mitmelders erhält EmailRecipientType::REQUESTER');
        $hrComments = $env['ticketRepo']->findCommentsByTicketId($hrTicket->id, true);
        $this->assert(str_contains($hrComments[0]->body, '[E-Mail-Antwort von Mitmelder: colleague@firma.de]'), 'Kommentar kennzeichnet Absender als Mitmelder statt externem Dritten');

        // Unbefugter Dritter matcht weiterhin kein vertrauliches Ticket per Betreff-Tag
        $outsiderRes = $imapService->processInboundEmail(new InboundEmailDto(
            messageId:  '<outsider-probe-01@firma.de>',
            fromEmail:  'outsider@firma.de',
            fromName:   'Gerd Extern',
            subject:    "Re: [{$hrTicket->ticketNumber}] Neugier",
            bodyText:   'Versuch eines unbefugten Zugriffs auf vertrauliches HR-Ticket.',
            inReplyTo:  null,
            references: null,
            headers:    [],
        ));
        $this->assert($outsiderRes['ticketId'] !== $hrTicket->id, 'Unbefugter Dritter matcht weiterhin kein vertrauliches Ticket per Betreff-Tag');
    }

    private function testMigrationsRepositorySqlAndTransferOrderParity(): void
    {
        $root = dirname(__DIR__, 2);
        $paths = [
            $root . '/database/migrations/096_add_ticket_co_requesters.sql',
            $root . '/database/migrations/mysql/096_add_ticket_co_requesters.sql',
            $root . '/database/migrations/pgsql/096_add_ticket_co_requesters.sql',
            $root . '/database/migrations/sqlsrv/096_add_ticket_co_requesters.sql',
        ];
        foreach ($paths as $p) {
            $this->assert(is_file($p), 'Migration existiert: ' . basename($p));
            $content = (string) file_get_contents($p);
            $this->assert(str_contains($content, 'ticket_co_requesters'), 'Migration erstellt ticket_co_requesters: ' . $p);
            $this->assert(str_contains($content, 'created_by_user_id'), 'Migration ergänzt created_by_user_id: ' . $p);
            $this->assert(str_contains($content, 'allow_requester_co_requesters'), 'Migration ergänzt allow_requester_co_requesters: ' . $p);
            $this->assert(str_contains($content, 'allow_co_requesters'), 'Migration ergänzt allow_co_requesters: ' . $p);
            $this->assert(str_contains($content, 'allow_on_behalf_of'), 'Migration ergänzt allow_on_behalf_of: ' . $p);
        }

        $sqlsrvSql = (string) file_get_contents($paths[3]);
        $this->assert(str_contains($sqlsrvSql, 'ON DELETE NO ACTION'), 'SQLSRV-Migration verhindert Multiple-Cascade-Paths (Msg 1785)');

        $dbMigSvc = new DatabaseMigrationService();
        $this->assert(
            in_array('ticket_co_requesters', $dbMigSvc->getTableTransferOrder(), true),
            'ticket_co_requesters ist in DatabaseMigrationService::TRANSFER_ORDER enthalten'
        );

        // TicketRepository SQL-Check: baseTicketSelectSql inkl. created_by_name & co_requester_count + ESCAPE '!' Suche
        $dummyPdo = new class() extends PDO {
            public function __construct() {}
        };
        $realTicketRepo = new TicketRepository($dummyPdo);
        $refSelect = new \ReflectionMethod(TicketRepository::class, 'baseTicketSelectSql');
        $selectSql = (string) $refSelect->invoke($realTicketRepo);
        $this->assert(str_contains($selectSql, 'created_by_name'), 'TicketRepository::baseTicketSelectSql selektiert created_by_name');
        $this->assert(str_contains($selectSql, 'co_requester_count'), 'TicketRepository::baseTicketSelectSql selektiert co_requester_count');

        $refWhere = new \ReflectionMethod(TicketRepository::class, 'buildFilterWhereClause');
        $whereBuilt = $refWhere->invoke($realTicketRepo, new TicketFilterDto(searchQuery: 'Kollegin'));
        $this->assert(is_array($whereBuilt) && str_contains((string) $whereBuilt['where'], 'ticket_co_requesters'), 'TicketRepository-Suche umfasst ticket_co_requesters');
        $this->assert(str_contains((string) $whereBuilt['where'], "ESCAPE '!'"), 'TicketRepository-Suche nutzt portables ESCAPE');

        // Neue Enums & E-Mail-Vorlagen in DE & EN auflösbar
        foreach ([SystemEmailTemplate::TICKET_CO_REQUESTER_ADDED, SystemEmailTemplate::TICKET_COMMENTED] as $tpl) {
            foreach (['de', 'en'] as $loc) {
                $subj = $tpl->defaultSubject($loc);
                $body = $tpl->defaultBody($loc);
                $this->assert($subj !== '' && !str_starts_with($subj, 'emails.'), "Template {$tpl->value} ({$loc}) Subject übersetzt");
                $this->assert($body !== '' && !str_starts_with($body, 'emails.'), "Template {$tpl->value} ({$loc}) Body übersetzt");
            }
        }
        $this->assertSame('ticketing', NotificationEvent::TICKET_CO_REQUESTER_ADDED->categoryKey(), 'NotificationEvent Kategorie ist ticketing');
    }
}
