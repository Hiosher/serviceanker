<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\Core\LocaleContext;
use App\DTOs\EnqueueMailDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\MajorIncident\DeclareMajorIncidentDto;
use App\DTOs\Problem\LinkIncidentDto;
use App\DTOs\ReclassifyAndDeclareMajorDto;
use App\DTOs\ReclassifyAndLinkProblemDto;
use App\DTOs\ReclassifyTicketDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\TicketFilterDto;
use App\Enums\Impact;
use App\Enums\MajorIncidentStatus;
use App\Enums\NotificationEvent;
use App\Enums\Priority;
use App\Enums\ProblemStatus;
use App\Enums\SystemEmailTemplate;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Events\Listeners\QueueWebhookEventListener;
use App\Events\TicketReclassifiedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\MajorIncident;
use App\Models\Problem;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\ServiceIncidentBroadcast;
use App\Models\SlaProfile;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketComment;
use App\Models\TicketNumberAlias;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\MajorIncidentRepository;
use App\Repositories\MajorIncidentTimelineRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketCategoryRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketNumberAliasRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Repositories\WebhookRepository;
use App\Services\AiConfigurationService;
use App\Services\AuditLoggerService;
use App\Services\CategoryService;
use App\Services\DatabaseMigrationService;
use App\Services\GlobalSearchService;
use App\Services\ImapIngestService;
use App\Services\Llm\OllamaClient;
use App\Services\MajorIncidentService;
use App\Services\ModuleManagementService;
use App\Services\NotificationPreferenceService;
use App\Services\PriorityMatrixService;
use App\Services\ProblemService;
use App\Services\ServiceCenterScopeService;
use App\Services\SlaCalculatorService;
use App\Services\StatusPageService;
use App\Services\TicketAiAssistantService;
use App\Services\TicketReclassificationService;
use App\Services\WebhookQueueService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * In-Memory-Datenspeicher für isolierte Integrationstests von F-117 (ohne pdo_sqlite-Abhängigkeit).
 */
final class F117Store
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
    /** @var array<int, list<int>> */
    public array $centerLeads = [];
    /** @var array<int, Ticket> */
    public array $tickets = [];
    /** @var array<int, list<TicketNumberAlias>> */
    public array $aliases = [];
    /** @var array<int, ServiceCatalogItem> */
    public array $catalogItems = [];
    /** @var array<int, list<TicketCategory>> */
    public array $categoriesByCenter = [];
    /** @var array<int, list<int>> */
    public array $coRequesterIds = [];
    /** @var array<int, list<array{authorId: int, body: string, isInternal: bool}>> */
    public array $comments = [];
    /** @var list<array{action: string, entityType: string, entityId: int, actorUserId: ?int, oldValues: ?array<string, mixed>, newValues: ?array<string, mixed>}> */
    public array $auditLogs = [];
    /** @var list<EnqueueMailDto> */
    public array $mails = [];
    /** @var list<array{event: string, data: array<string, mixed>, centerId: ?int}> */
    public array $webhooks = [];
    /** @var list<string> */
    public array $statusBroadcastTitles = [];
    /** @var array<int, MajorIncident> */
    public array $majorIncidentsByTicket = [];
    /** @var array<int, Problem> */
    public array $problems = [];
    /** @var array<int, list<int>> problemId => list<ticketId> */
    public array $problemLinks = [];
    /** @var array<int, bool> */
    public array $irmLinkedTickets = [];
    /** @var array<int, bool> */
    public array $workflowTickets = [];
    /** @var array<int, bool> */
    public array $childTicketMasters = [];
    /** @var array<int, bool> */
    public array $vulnerabilityLinkedTickets = [];
    /** @var array<string, bool> */
    public array $notificationOverrides = [];
    /** @var array<string, bool> */
    public array $enabledModules = [
        'ticketing'          => true,
        'major_incidents'    => true,
        'problem_management' => true,
        'change_management'  => true,
    ];
    public bool $failNextMajorInsert = false;
    public int $txDepth = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    /** @var list<array{event: string, inTx: bool}> */
    public array $eventDispatchLog = [];

    /** @var array<string, mixed>|null */
    public ?array $txSnapshot = null;

    public function snapshot(): void
    {
        $this->txSnapshot = [
            'tickets'                => $this->tickets,
            'aliases'                => $this->aliases,
            'comments'               => $this->comments,
            'auditLogs'              => $this->auditLogs,
            'majorIncidentsByTicket' => $this->majorIncidentsByTicket,
            'problemLinks'           => $this->problemLinks,
        ];
    }

    public function restoreSnapshot(): void
    {
        if ($this->txSnapshot === null) {
            return;
        }
        $this->tickets                = $this->txSnapshot['tickets'];
        $this->aliases                = $this->txSnapshot['aliases'];
        $this->comments               = $this->txSnapshot['comments'];
        $this->auditLogs              = $this->txSnapshot['auditLogs'];
        $this->majorIncidentsByTicket = $this->txSnapshot['majorIncidentsByTicket'];
        $this->problemLinks           = $this->txSnapshot['problemLinks'];
        $this->txSnapshot             = null;
    }
}

final class F117FakePdo extends PDO
{
    public function __construct(private F117Store $store) {}

    public function beginTransaction(): bool
    {
        $this->store->txDepth++;
        if ($this->store->txDepth === 1) {
            $this->store->snapshot();
        }
        return true;
    }

    public function commit(): bool
    {
        if ($this->store->txDepth > 0) {
            $this->store->txDepth--;
        }
        if ($this->store->txDepth === 0) {
            $this->store->txSnapshot = null;
            $this->store->commits++;
        }
        return true;
    }

    public function rollBack(): bool
    {
        if ($this->store->txDepth > 0) {
            $this->store->txDepth = 0;
            $this->store->restoreSnapshot();
            $this->store->rollbacks++;
        }
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->store->txDepth > 0;
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }
        return null;
    }
}

/**
 * Umfassende Unit- & Integrationstest-Suite für F-117:
 * Ticket-Umklassifizierung (Anfrage <-> Störung) mit Nummern-Alias & geführtem Eskalations-Einstieg.
 */
final class TicketReclassificationTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testCoreReclassificationAndNoNumberReuse();
        $this->testMultipleReclassificationsAndAliasResolution();
        $this->testOptimisticLockingAndValidationRules();
        $this->testDataAndSlaIntegrityAndRbacBoundaries();
        $this->testGuardrailsBothDirections();
        $this->testGuidedEscalationMajorIncidentAndRollback();
        $this->testGuidedEscalationProblemCreateAndLink();
        $this->testAiTriageUnificationAndPostCommitEvents();
        $this->testNotificationsWebhooksAndCoRequesterLocaleFanout();
        $this->testInboundEmailThreadingAndGlobalSearchAndChangeScope();
        $this->testMultiDbmsMigrationAndTransferOrderAndViewIntegrity();

        echo "TicketReclassificationTest: Alle {$this->assertions} Assertions bestanden!" . PHP_EOL;
    }

    private function assertTrue(bool $cond, string $msg): void
    {
        $this->assertions++;
        if (!$cond) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$msg}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion fehlgeschlagen (%s): Erwartet %s, erhalten %s",
                $msg,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function assertThrows(string $expectedExceptionClass, callable $fn, string $msg): \Throwable
    {
        $this->assertions++;
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $expectedExceptionClass) {
                return $e;
            }
            throw new RuntimeException(
                "Unerwartete Exception ({$msg}): Erwartet {$expectedExceptionClass}, erhalten " . $e::class . ': ' . $e->getMessage()
            );
        }
        throw new RuntimeException("Erwartete Exception {$expectedExceptionClass} wurde nicht geworfen ({$msg}).");
    }

    /**
     * Baut eine vollständig verdrahtete In-Memory-Testumgebung für F-117.
     *
     * @return array<string, mixed>
     */
    private function createEnv(?DateTimeImmutable $fixedNow = null): array
    {
        $utc = new DateTimeZone('UTC');
        $now = $fixedNow ?? new DateTimeImmutable('2026-10-27 10:00:00', $utc);
        $store = new F117Store();
        $pdo = new F117FakePdo($store);

        $clock = new class($now) implements ClockInterface {
            public function __construct(public DateTimeImmutable $current) {}
            public function now(): DateTimeImmutable { return $this->current; }
        };

        // Standard-Service-Center: SC 1 (IT regulär), SC 2 (Security vertraulich)
        $store->centers[1] = new ServiceCenter(
            id: 1, slug: 'it-service', codePrefix: 'IT', name: 'IT-Service',
            description: null, contactEmail: 'it@example.com', defaultSlaProfileId: 1,
            isConfidential: false, isActive: true, createdAt: $now, updatedAt: $now
        );
        $store->centers[2] = new ServiceCenter(
            id: 2, slug: 'sec-ops', codePrefix: 'SEC', name: 'Security Operations',
            description: null, contactEmail: 'sec@example.com', defaultSlaProfileId: 1,
            isConfidential: true, isActive: true, createdAt: $now, updatedAt: $now
        );

        // Benutzer & Rollen
        $mkUser = static fn(int $id, string $username, string $first, string $last, UserRole $role, int $roleId, string $roleSlug, string $locale = 'de'): User =>
            new User(
                id: $id, roleId: $roleId, role: $role, roleName: ucfirst($roleSlug),
                username: $username, email: "{$username}@example.com",
                passwordHash: '', firstName: $first, lastName: $last, department: 'IT',
                phone: null, isActive: true, isAnonymized: false, anonymizedAt: null,
                failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
                createdAt: $now, updatedAt: $now, locale: $locale, roleSlug: $roleSlug
            );

        $store->users[1]  = $mkUser(1, 'admin', 'Ada', 'Admin', UserRole::ADMIN, 1, 'admin', 'de');
        $store->users[2]  = $mkUser(2, 'lead1', 'Lukas', 'Lead', UserRole::TEAMLEAD, 2, 'teamlead', 'de');
        $store->users[3]  = $mkUser(3, 'agent1', 'Anna', 'Agent', UserRole::AGENT, 3, 'agent', 'de');
        $store->users[4]  = $mkUser(4, 'req1', 'Max', 'Melder', UserRole::REQUESTER, 4, 'requester', 'de');
        $store->users[5]  = $mkUser(5, 'coreq1', 'Emily', 'CoReq', UserRole::REQUESTER, 4, 'requester', 'en');
        $store->users[6]  = $mkUser(6, 'revisor1', 'Rita', 'Revisor', UserRole::REVISOR, 5, 'revisor', 'de');
        $store->users[7]  = $mkUser(7, 'customadm', 'Carl', 'CustomAdmin', UserRole::ADMIN, 6, 'custom_admin_like', 'de');
        $store->users[8]  = $mkUser(8, 'agent_sec', 'Sven', 'SecAgent', UserRole::AGENT, 3, 'agent', 'de');
        $store->users[9]  = $mkUser(9, 'lead_sec', 'Sara', 'SecLead', UserRole::TEAMLEAD, 2, 'teamlead', 'de');

        $store->rolePermissions[2] = ['ticket.view.all', 'ticket.work', 'ticket.reclassify', 'sla.override', 'major_incident.declare', 'major_incident.view', 'problem.view', 'problem.create', 'problem.link_incident', 'service_status.manage'];
        $store->rolePermissions[3] = ['ticket.view.all', 'ticket.work', 'ticket.reclassify', 'problem.view', 'problem.create', 'problem.link_incident'];
        $store->rolePermissions[4] = ['ticket.create', 'ticket.view.own'];
        $store->rolePermissions[5] = ['ticket.view.all', 'audit.view'];
        $store->rolePermissions[6] = ['ticket.view.all', 'ticket.work']; // Custom role mit base_role=admin OHNE ticket.reclassify!

        $store->centerUsers[1] = [1, 2, 3, 7];
        $store->centerUsers[2] = [1, 8, 9];
        $store->centerLeads[1] = [2];
        $store->centerLeads[2] = [9];

        // Kategorien für SC 1
        $store->categoriesByCenter[1] = [
            new TicketCategory(1, 'Netzwerk', 'netzwerk', null, 'network', 'primary', false, true, true, true, 1, $now, $now, [1]),
            new TicketCategory(2, 'Arbeitsplatz', 'arbeitsplatz', null, 'workstation', 'primary', false, true, true, true, 2, $now, $now, [1]),
            new TicketCategory(3, 'Allgemein', 'allgemein', null, 'tag', 'neutral', true, true, true, true, 3, $now, $now, []),
        ];

        // Katalogvorlagen
        $store->catalogItems[10] = new ServiceCatalogItem(
            id: 10, slug: 'vpn-zugang', name: 'VPN-Zugang (Fristfrei)', category: 'Netzwerk',
            description: 'VPN-Zugang', formSchema: [
                ['name' => 'standort', 'label' => 'Standort', 'type' => 'text', 'required' => true],
            ],
            defaultImpact: Impact::MEDIUM, defaultUrgency: Urgency::MEDIUM, defaultPriority: Priority::P3_MEDIUM,
            requiresApproval: false, isActive: true, createdAt: $now, updatedAt: $now,
            templateType: TicketType::SERVICE_REQUEST, isSlaEnabled: false
        );
        $store->catalogItems[11] = new ServiceCatalogItem(
            id: 11, slug: 'standard-auskunft', name: 'Standard-Auskunft (Fristfrei, ohne Pflichtfelder)', category: 'Allgemein',
            description: 'Auskunft', formSchema: [],
            defaultImpact: Impact::LOW, defaultUrgency: Urgency::LOW, defaultPriority: Priority::P4_LOW,
            requiresApproval: false, isActive: true, createdAt: $now, updatedAt: $now,
            templateType: TicketType::SERVICE_REQUEST, isSlaEnabled: false
        );
        $store->catalogItems[12] = new ServiceCatalogItem(
            id: 12, slug: 'hardware-bestellung', name: 'Hardware-Bestellung (Pflichtfeld)', category: 'Arbeitsplatz',
            description: 'Hardware', formSchema: [
                ['name' => 'kostenstelle', 'label' => 'Kostenstelle', 'type' => 'text', 'required' => true],
            ],
            defaultImpact: Impact::MEDIUM, defaultUrgency: Urgency::MEDIUM, defaultPriority: Priority::P3_MEDIUM,
            requiresApproval: false, isActive: true, createdAt: $now, updatedAt: $now,
            templateType: TicketType::SERVICE_REQUEST, isSlaEnabled: true
        );

        // Fake Repositories
        $userRepo = new class($pdo, $store) extends UserRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->s->users[$id] ?? null; }
            public function findPermissionSlugsByRoleId(int $roleId): array { return $this->s->rolePermissions[$roleId] ?? []; }
        };

        $scRepo = new class($pdo, $store) extends ServiceCenterRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?ServiceCenter { return $this->s->centers[$id] ?? null; }
            public function isUserAssignedToCenter(int $serviceCenterId, int $userId): bool {
                return in_array($userId, $this->s->centerUsers[$serviceCenterId] ?? [], true);
            }
            public function isUserLeadOfCenter(int $serviceCenterId, int $userId): bool {
                return in_array($userId, $this->s->centerLeads[$serviceCenterId] ?? [], true);
            }
        };

        $aliasRepo = new class($pdo, $store) extends TicketNumberAliasRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function insert(
                int $ticketId, string $aliasNumber, TicketType $previousType,
                string $replacedByNumber, ?int $actorUserId, string $reason, DateTimeImmutable $nowUtc
            ): int {
                $id = ++$this->s->nextId;
                $actor = $actorUserId !== null ? ($this->s->users[$actorUserId] ?? null) : null;
                $alias = new TicketNumberAlias(
                    id: $id, ticketId: $ticketId, aliasNumber: strtoupper(trim($aliasNumber)),
                    previousType: $previousType, replacedByNumber: strtoupper(trim($replacedByNumber)),
                    reclassifiedByUserId: $actorUserId, reclassifiedByName: $actor?->fullName(),
                    reason: trim($reason), createdAt: $nowUtc
                );
                array_unshift($this->s->aliases[$ticketId], $alias);
                return $id;
            }
            public function findByTicketId(int $ticketId): array { return $this->s->aliases[$ticketId] ?? []; }
            public function findByAliasNumber(string $aliasNumber): ?TicketNumberAlias {
                $norm = strtoupper(trim($aliasNumber));
                foreach ($this->s->aliases as $list) {
                    foreach ($list as $a) {
                        if (strtoupper($a->aliasNumber) === $norm) {
                            return $a;
                        }
                    }
                }
                return null;
            }
            public function findTicketIdByAliasNumber(string $aliasNumber): ?int {
                return $this->findByAliasNumber($aliasNumber)?->ticketId;
            }
        };

        $ticketRepo = new class($pdo, $store, $aliasRepo) extends TicketRepository {
            public function __construct(PDO $pdo, private F117Store $s, private TicketNumberAliasRepository $ar) { parent::__construct($pdo); }
            public function findById(int $id): ?Ticket { return $this->s->tickets[$id] ?? null; }
            public function findByExactTicketNumber(string $ticketNumber): ?Ticket {
                $norm = strtoupper(trim($ticketNumber));
                foreach ($this->s->tickets as $t) {
                    if (strtoupper($t->ticketNumber) === $norm) {
                        return $t;
                    }
                }
                return null;
            }
            public function findByTicketNumber(string $ticketNumber): ?Ticket {
                $direct = $this->findByExactTicketNumber($ticketNumber);
                if ($direct !== null) {
                    return $direct;
                }
                $tid = $this->ar->findTicketIdByAliasNumber(strtoupper(trim($ticketNumber)));
                return $tid !== null ? ($this->s->tickets[$tid] ?? null) : null;
            }
            public function findCatalogItemById(int $id): ?ServiceCatalogItem { return $this->s->catalogItems[$id] ?? null; }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $date): string {
                $cleanPrefix = strtoupper(trim($prefix));
                $dayStr = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
                $needle = $cleanPrefix . '#' . $dayStr . '-';
                $maxSeq = 0;
                foreach ($this->s->tickets as $t) {
                    if (str_starts_with(strtoupper($t->ticketNumber), $needle) && preg_match('/-(\d+)$/', $t->ticketNumber, $m)) {
                        $maxSeq = max($maxSeq, (int) $m[1]);
                    }
                }
                foreach ($this->s->aliases as $list) {
                    foreach ($list as $a) {
                        if (str_starts_with(strtoupper($a->aliasNumber), $needle) && preg_match('/-(\d+)$/', $a->aliasNumber, $m)) {
                            $maxSeq = max($maxSeq, (int) $m[1]);
                        }
                    }
                }
                return sprintf('%s#%s-%04d', $cleanPrefix, $dayStr, $maxSeq + 1);
            }
            public function updateReclassificationWithOptimisticLock(
                int $ticketId, string $newTicketNumber, TicketType $newType, string $category,
                ?int $catalogItemId, Impact $impact, Urgency $urgency, Priority $priority,
                ?int $slaProfileId, ?DateTimeImmutable $firstResponseDueAtUtc, ?DateTimeImmutable $resolutionDueAtUtc,
                bool $isSlaExempt, int $expectedVersion, DateTimeImmutable $nowUtc
            ): bool {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null || $t->version !== $expectedVersion) {
                    return false;
                }
                $catItem = $catalogItemId !== null ? ($this->s->catalogItems[$catalogItemId] ?? null) : null;
                $this->s->tickets[$ticketId] = new Ticket(
                    id: $t->id, ticketNumber: $newTicketNumber, type: $newType,
                    catalogItemId: $catalogItemId, catalogItemName: $catItem?->name ?? $t->catalogItemName,
                    requesterId: $t->requesterId, requesterName: $t->requesterName,
                    requesterDepartment: $t->requesterDepartment, assignedAgentId: $t->assignedAgentId,
                    assignedAgentName: $t->assignedAgentName, masterTicketId: $t->masterTicketId,
                    title: $t->title, description: $t->description, category: $category,
                    status: $t->status, impact: $impact, urgency: $urgency, priority: $priority,
                    customFields: $t->customFields, resolutionSummary: $t->resolutionSummary,
                    version: $t->version + 1, resolvedAt: $t->resolvedAt, closedAt: $t->closedAt,
                    createdAt: $t->createdAt, updatedAt: $nowUtc,
                    slaProfileId: $slaProfileId, slaProfileName: $slaProfileId !== null ? 'Standard SLA' : null,
                    firstResponseDueAt: $firstResponseDueAtUtc, firstRespondedAt: $t->firstRespondedAt,
                    resolutionDueAt: $resolutionDueAtUtc, slaPausedSeconds: $t->slaPausedSeconds,
                    slaWarningSentAt: $t->slaWarningSentAt, slaBreachedAt: $t->slaBreachedAt,
                    isSlaExempt: $isSlaExempt, externalMessageId: $t->externalMessageId,
                    serviceCenterId: $t->serviceCenterId, serviceCenterName: $t->serviceCenterName,
                    externalAlarmId: $t->externalAlarmId, requesterEmail: $t->requesterEmail
                );
                return true;
            }
            public function updatePriorityAndSlaWithOptimisticLock(
                int $ticketId, Impact $impact, Urgency $urgency, Priority $priority,
                ?int $slaProfileId, ?DateTimeImmutable $firstResponseDueAtUtc, ?DateTimeImmutable $resolutionDueAtUtc,
                int $expectedVersion, DateTimeImmutable $nowUtc, bool $isSlaExempt = false
            ): bool {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null || $t->version !== $expectedVersion) {
                    return false;
                }
                return $this->updateReclassificationWithOptimisticLock(
                    $ticketId, $t->ticketNumber, $t->type, $t->category, $t->catalogItemId,
                    $impact, $urgency, $priority, $slaProfileId, $firstResponseDueAtUtc, $resolutionDueAtUtc,
                    $isSlaExempt, $expectedVersion, $nowUtc
                );
            }
            public function updateTriage(
                int $ticketId, ?TicketType $type, ?Priority $priority, ?string $category,
                int $expectedVersion, DateTimeImmutable $nowUtc
            ): bool {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null || $t->version !== $expectedVersion) {
                    return false;
                }
                return $this->updateReclassificationWithOptimisticLock(
                    $ticketId, $t->ticketNumber, $type ?? $t->type,
                    ($category !== null && trim($category) !== '') ? trim($category) : $t->category,
                    $t->catalogItemId, $t->impact, $t->urgency, $priority ?? $t->priority,
                    $t->slaProfileId, $t->firstResponseDueAt, $t->resolutionDueAt,
                    $t->isSlaExempt, $expectedVersion, $nowUtc
                );
            }
            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int {
                $this->s->comments[$ticketId][] = ['authorId' => $authorId, 'body' => $body, 'isInternal' => $isInternal];
                return ++$this->s->nextId;
            }
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {}
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {}
            public function hasIrmEntitlementOrQueueLink(int $ticketId): bool { return !empty($this->s->irmLinkedTickets[$ticketId]); }
            public function hasWorkflowSteps(int $ticketId): bool { return !empty($this->s->workflowTickets[$ticketId]); }
            public function hasChildTickets(int $ticketId): bool { return !empty($this->s->childTicketMasters[$ticketId]); }
            public function hasMajorIncidentRecord(int $ticketId): bool { return isset($this->s->majorIncidentsByTicket[$ticketId]); }
            public function hasProblemLink(int $ticketId): bool {
                foreach ($this->s->problemLinks as $tids) {
                    if (in_array($ticketId, $tids, true)) {
                        return true;
                    }
                }
                return false;
            }
            public function hasVulnerabilityLink(int $ticketId): bool { return !empty($this->s->vulnerabilityLinkedTickets[$ticketId]); }
        };

        $slaProfile = new SlaProfile(
            id: 1, slug: 'incident-24x7', name: '24/7 Incident SLA', priority: Priority::P3_MEDIUM,
            responseTimeMinutes: 60, resolutionTimeMinutes: 240, warningThresholdPercent: 80,
            timezone: 'UTC', calendarCode: 'DE-ALL', is24x7: true,
            businessDays: [1, 2, 3, 4, 5, 6, 7], workStartTime: '00:00:00', workEndTime: '23:59:59',
            isActive: true, createdAt: $now, updatedAt: $now
        );

        $slaRepo = new class($pdo, $store, $slaProfile) extends SlaRepository {
            public function __construct(PDO $pdo, private F117Store $s, private SlaProfile $profile) { parent::__construct($pdo); }
            public function findActiveProfileByPriority(Priority $priority): ?SlaProfile { return $this->profile; }
            public function getPriorityMatrix(): ?array { return null; }
            public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array { return []; }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int {
                $this->s->mails[] = $dto;
                return ++$this->s->nextId;
            }
        };

        $auditRepo = new class($pdo, $store) extends AuditLogRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->s->auditLogs[] = [
                    'action'      => $dto->action,
                    'entityType'  => $dto->entityType,
                    'entityId'    => $dto->entityId,
                    'actorUserId' => $dto->actorUserId,
                    'oldValues'   => $dto->oldValues,
                    'newValues'   => $dto->newValues,
                ];
                return ++$this->s->nextId;
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $slaCalculator = new SlaCalculatorService($clock, $slaRepo);
        $priorityMatrix = new PriorityMatrixService($slaCalculator, $clock, $slaRepo);
        $scopeService = new ServiceCenterScopeService($scRepo);

        $catRepo = new class($pdo) extends TicketCategoryRepository {
            public function __construct(PDO $pdo) {}
        };
        $categoryService = new class($pdo, $catRepo, $store) extends CategoryService {
            public function __construct(PDO $pdo, TicketCategoryRepository $r, private F117Store $s) {
                $this->pdo = $pdo;
                $this->categoryRepository = $r;
            }
            public function getCategoriesForServiceCenter(?int $serviceCenterId, ?string $scope = null, bool $onlyActive = true): array {
                return $this->s->categoriesByCenter[$serviceCenterId ?? 0] ?? [];
            }
        };

        $moduleService = new class($pdo, $store) extends ModuleManagementService {
            public function __construct(PDO $pdo, private F117Store $s) {}
            public function isEnabled(SystemModule|string $module): bool {
                $key = $module instanceof SystemModule ? $module->value : $module;
                return $this->s->enabledModules[$key] ?? true;
            }
        };

        $webhookRepo = new class($pdo, $store, $now) extends WebhookRepository {
            public function __construct(PDO $pdo, private F117Store $s, private DateTimeImmutable $t) { parent::__construct($pdo); }
            public function findActiveSubscriptionsForEvent(string $eventName, ?int $serviceCenterId = null): array {
                return [
                    new \App\Models\WebhookSubscription(
                        id: 1, name: 'Test Hook', targetUrl: 'https://hooks.example.com/sa',
                        httpMethod: 'POST', secretToken: null,
                        subscribedEvents: ['ticket.reclassified', 'major_incident.declared'],
                        filterServiceCenterId: null,
                        payloadFormat: \App\Enums\WebhookPayloadFormat::GENERIC_JSON,
                        isActive: true, createdAt: $this->t
                    ),
                ];
            }
            public function enqueue(int $subscriptionId, string $eventName, string $payloadJson, DateTimeImmutable $scheduledAt): int {
                $decoded = json_decode($payloadJson, true);
                $data = is_array($decoded) && isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : [];
                $this->s->webhooks[] = [
                    'event'    => $eventName,
                    'data'     => $data,
                    'centerId' => isset($data['service_center_id']) ? (int) $data['service_center_id'] : null,
                ];
                return ++$this->s->nextId;
            }
        };
        $webhookQueueService = new WebhookQueueService($webhookRepo, $clock, $auditLogger, $pdo);

        $statusPageRepo = new class($pdo, $store) extends StatusPageRepository {
            /** @var array<int, ServiceIncidentBroadcast> */
            private array $broadcasts = [];
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function insertBroadcast(SaveBroadcastDto $dto, DateTimeImmutable $now): int {
                $id = ++$this->s->nextId;
                $this->s->statusBroadcastTitles[] = $dto->title;
                $this->broadcasts[$id] = new ServiceIncidentBroadcast(
                    id: $id, serviceId: $dto->serviceId, title: $dto->title, message: $dto->message,
                    severity: $dto->severity, status: $dto->status, startTime: $dto->startTime,
                    endTime: $dto->endTime, pauseSla: $dto->pauseSla, showBannerInPortal: $dto->showBannerInPortal,
                    createdByUserId: $dto->userId ?? 1, createdAt: $now, updatedAt: $now
                );
                return $id;
            }
            public function findBroadcastById(int $id): ?ServiceIncidentBroadcast {
                return $this->broadcasts[$id] ?? null;
            }
            public function linkTicket(int $broadcastId, int $ticketId, DateTimeImmutable $now): void {}
        };
        $statusPageService = new StatusPageService(
            repository: $statusPageRepo, auditLogger: $auditLogger, clock: $clock, pdo: $pdo,
            userRepository: $userRepo, ticketRepository: $ticketRepo,
            serviceCenterRepository: $scRepo, scopeService: $scopeService
        );

        $miRepo = new class($pdo, $store) extends MajorIncidentRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function findByTicketId(int $ticketId): ?MajorIncident {
                return $this->s->majorIncidentsByTicket[$ticketId] ?? null;
            }
            public function findById(int $id): ?MajorIncident {
                foreach ($this->s->majorIncidentsByTicket as $mi) {
                    if ($mi->id === $id) {
                        return $mi;
                    }
                }
                return null;
            }
            public function insert(
                int $ticketId, int $commanderUserId, string $businessImpact,
                ?string $bridgeUrl, ?DateTimeImmutable $nextBroadcastDueAt, DateTimeImmutable $now
            ): int {
                if ($this->s->failNextMajorInsert) {
                    throw new RuntimeException('Simulierter DB-Fehler bei Major-Incident-Insert');
                }
                $id = ++$this->s->nextId;
                $t = $this->s->tickets[$ticketId] ?? null;
                $cmd = $this->s->users[$commanderUserId] ?? null;
                $this->s->majorIncidentsByTicket[$ticketId] = new MajorIncident(
                    id: $id, ticketId: $ticketId, commanderUserId: $commanderUserId,
                    bridgeUrl: $bridgeUrl, businessImpact: $businessImpact,
                    currentStatus: MajorIncidentStatus::ACTIVE, startedAt: $now,
                    mitigatedAt: null, resolvedAt: null, nextBroadcastDueAt: $nextBroadcastDueAt,
                    pirSummary: null, createdAt: $now, updatedAt: $now,
                    ticketNumber: $t?->ticketNumber, ticketTitle: $t?->title,
                    commanderName: $cmd?->fullName()
                );
                return $id;
            }
            public function addResponder(int $majorIncidentId, int $userId, \App\Enums\MIMResponderRole $role, DateTimeImmutable $now): int { return ++$this->s->nextId; }
        };

        $miTimelineRepo = new class($pdo, $store) extends MajorIncidentTimelineRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function insertEntry(int $majorIncidentId, ?int $userId, \App\Enums\MajorIncidentEventType $eventType, string $message, bool $isPinned, DateTimeImmutable $now): int {
                return ++$this->s->nextId;
            }
        };

        $majorIncidentService = new MajorIncidentService(
            pdo: $pdo, majorIncidentRepository: $miRepo, timelineRepository: $miTimelineRepo,
            auditLogRepository: $auditRepo, ticketRepository: $ticketRepo,
            statusPageService: $statusPageService, webhookQueueService: $webhookQueueService,
            clock: $clock, serviceCenterRepository: $scRepo, scopeService: $scopeService, userRepository: $userRepo
        );

        $probRepo = new class($pdo, $store) extends ProblemRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function findById(int $id): ?Problem { return $this->s->problems[$id] ?? null; }
            public function findByNumber(string $number): ?Problem {
                foreach ($this->s->problems as $p) {
                    if (strcasecmp($p->problemNumber, trim($number)) === 0) {
                        return $p;
                    }
                }
                return null;
            }
        };
        $probLinkRepo = new class($pdo, $store) extends ProblemLinkRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function linkIncident(int $problemId, int $incidentId, int $userId, DateTimeImmutable $now): bool {
                $this->s->problemLinks[$problemId][] = $incidentId;
                return true;
            }
        };
        $problemService = new ProblemService(
            pdo: $pdo, problemRepository: $probRepo, problemLinkRepository: $probLinkRepo,
            auditLogRepository: $auditRepo, ticketRepository: $ticketRepo, clock: $clock,
            scopeService: $scopeService, userRepository: $userRepo
        );

        $coReqRepo = new class($pdo, $store) extends TicketCoRequesterRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function findUserIdsByTicketId(int $ticketId): array {
                return $this->s->coRequesterIds[$ticketId] ?? [];
            }
        };

        $notifPrefRepo = new class($pdo, $store) extends NotificationPreferenceRepository {
            public function __construct(PDO $pdo, private F117Store $s) { parent::__construct($pdo); }
            public function isEmailEnabled(int $userId, string $eventKey): ?bool {
                $key = $userId . ':' . $eventKey;
                return array_key_exists($key, $this->s->notificationOverrides) ? $this->s->notificationOverrides[$key] : null;
            }
            public function getUserPreferencesMap(int $userId): array {
                $res = [];
                foreach ($this->s->notificationOverrides as $k => $v) {
                    if (str_starts_with($k, $userId . ':')) {
                        $res[substr($k, strlen($userId . ':'))] = $v;
                    }
                }
                return $res;
            }
        };
        $notifPrefService = new NotificationPreferenceService($notifPrefRepo, $userRepo, $auditRepo, $pdo, $moduleService);

        $mailListener = new QueueNotificationMailListener(
            slaRepository: $slaRepo, userRepository: $userRepo,
            notificationPreferenceService: $notifPrefService,
            coRequesterRepository: $coReqRepo
        );
        $webhookListener = new QueueWebhookEventListener($webhookQueueService);

        $dispatcher = new EventDispatcher();
        $dispatcher->listen(TicketReclassifiedEvent::class, function (object $ev) use ($store, $mailListener, $webhookListener): void {
            $store->eventDispatchLog[] = ['event' => $ev::class, 'inTx' => $store->txDepth > 0];
            $mailListener->handle($ev);
            $webhookListener->handle($ev);
        });

        $reclassService = new TicketReclassificationService(
            pdo: $pdo, ticketRepository: $ticketRepo, aliasRepository: $aliasRepo,
            serviceCenterRepository: $scRepo, userRepository: $userRepo, slaRepository: $slaRepo,
            priorityMatrix: $priorityMatrix, slaCalculator: $slaCalculator,
            auditLogger: $auditLogger, eventDispatcher: $dispatcher, clock: $clock,
            scopeService: $scopeService, categoryService: $categoryService,
            majorIncidentService: $majorIncidentService, problemService: $problemService,
            moduleService: $moduleService
        );

        $mkTicket = function (
            int $id,
            string $number,
            TicketType $type,
            int $centerId = 1,
            TicketStatus $status = TicketStatus::IN_PROGRESS,
            bool $isSlaExempt = false,
            ?int $catalogItemId = null,
            ?array $customFields = null,
            int $slaPausedSeconds = 0
        ) use ($store, $now): Ticket {
            $created = $now->modify('-2 hours');
            $t = new Ticket(
                id: $id, ticketNumber: $number, type: $type,
                catalogItemId: $catalogItemId,
                catalogItemName: $catalogItemId !== null ? ($store->catalogItems[$catalogItemId]->name ?? null) : null,
                requesterId: 4, requesterName: 'Max Melder', requesterDepartment: 'Vertrieb',
                assignedAgentId: 3, assignedAgentName: 'Anna Agent', masterTicketId: null,
                title: 'VPN bricht beim Anmelden ab', description: 'Fehlercode 4012 beim Verbinden',
                category: 'Netzwerk', status: $status,
                impact: Impact::MEDIUM, urgency: Urgency::MEDIUM, priority: Priority::P3_MEDIUM,
                customFields: $customFields, resolutionSummary: null, version: 1,
                resolvedAt: null, closedAt: null, createdAt: $created, updatedAt: $now,
                slaProfileId: $isSlaExempt ? null : 1,
                slaProfileName: $isSlaExempt ? null : '24/7 Incident SLA',
                firstResponseDueAt: $isSlaExempt ? null : $created->modify('+1 hour'),
                firstRespondedAt: null,
                resolutionDueAt: $isSlaExempt ? null : $created->modify('+4 hours'),
                slaPausedSeconds: $slaPausedSeconds,
                isSlaExempt: $isSlaExempt, serviceCenterId: $centerId,
                serviceCenterName: $store->centers[$centerId]->name ?? 'IT-Service',
                requesterEmail: 'req1@example.com'
            );
            $store->tickets[$id] = $t;
            $store->aliases[$id] = [];
            return $t;
        };

        return [
            'store'            => $store,
            'pdo'              => $pdo,
            'clock'            => $clock,
            'now'              => $now,
            'userRepo'         => $userRepo,
            'scRepo'           => $scRepo,
            'ticketRepo'       => $ticketRepo,
            'aliasRepo'        => $aliasRepo,
            'slaRepo'          => $slaRepo,
            'auditLogger'      => $auditLogger,
            'scopeService'     => $scopeService,
            'reclassService'   => $reclassService,
            'majorService'     => $majorIncidentService,
            'problemService'   => $problemService,
            'notifPrefService' => $notifPrefService,
            'mkTicket'         => $mkTicket,
        ];
    }

    // =========================================================================
    // 1. KERN-UMKLASSIFIZIERUNG & KEINE NUMMERN-WIEDERVERWENDUNG
    // =========================================================================

    private function testCoreReclassificationAndNoNumberReuse(): void
    {
        $env = $this->createEnv();
        /** @var F117Store $store */
        $store = $env['store'];
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        /** @var TicketRepository $ticketRepo */
        $ticketRepo = $env['ticketRepo'];
        $mkTicket = $env['mkTicket'];

        $mkTicket(10, 'SRQ#2026-10-27-0001', TicketType::SERVICE_REQUEST, 1);

        $res = $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 10,
            targetType: TicketType::INCIDENT,
            reason: 'Es liegt eine echte VPN-Störung vor, keine reguläre Bestellung.',
            actorUserId: 3,
            actorRole: UserRole::AGENT,
            expectedVersion: 1,
            category: 'Arbeitsplatz',
        ));

        $this->assertSame('SRQ#2026-10-27-0001', $res->oldTicketNumber, 'Alte SRQ-Nummer korrekt im Ergebnis');
        $this->assertSame('INC#2026-10-27-0001', $res->newTicketNumber, 'Neue typkonforme INC-Nummer vergeben');
        $this->assertSame(TicketType::SERVICE_REQUEST, $res->oldType, 'Alter Typ ist service_request');
        $this->assertSame(TicketType::INCIDENT, $res->newType, 'Neuer Typ ist incident');
        $this->assertSame(2, $res->ticket->version, 'Version atomar auf 2 inkrementiert');
        $this->assertSame('Arbeitsplatz', $res->ticket->category, 'Kategorie aktualisiert');

        // Alias persistiert
        $aliases = $svc->listAliasesForTicket(10);
        $this->assertSame(1, count($aliases), 'Genau ein Alias-Datensatz angelegt');
        $this->assertSame('SRQ#2026-10-27-0001', $aliases[0]->aliasNumber, 'Alias speichert alte Nummer');
        $this->assertSame('INC#2026-10-27-0001', $aliases[0]->replacedByNumber, 'Alias verweist auf neue Nummer');

        // Archivierte SRQ-Nummer darf niemals wiederverwendet werden!
        $nextSrq = $ticketRepo->nextTicketNumber('SRQ', $env['now']);
        $this->assertSame('SRQ#2026-10-27-0002', $nextSrq, 'nextTicketNumber überspringt archivierte Alias-Nummer SRQ#...-0001');

        // Audit-Trail lückenlos erfasst
        $reclassAudits = array_values(array_filter($store->auditLogs, static fn(array $a): bool => $a['action'] === 'ticket_reclassified'));
        $this->assertSame(1, count($reclassAudits), 'Audit-Log ticket_reclassified geschrieben');
        $this->assertSame('SRQ#2026-10-27-0001', $reclassAudits[0]['oldValues']['ticket_number'] ?? null, 'Audit old_values enthält alte Nummer');
        $this->assertSame('INC#2026-10-27-0001', $reclassAudits[0]['newValues']['ticket_number'] ?? null, 'Audit new_values enthält neue Nummer');

        // Event strikt NACH Commit gefeuert
        $this->assertSame(1, count($store->eventDispatchLog), 'TicketReclassifiedEvent wurde genau einmal dispatched');
        $this->assertTrue($store->eventDispatchLog[0]['inTx'] === false, 'Event wurde erst nach erfolgreichem Commit dispatched');

        // Rückwandlung INC# -> SRQ#
        $resBack = $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 10,
            targetType: TicketType::SERVICE_REQUEST,
            reason: 'Nach Analyse handelt es sich doch um eine reguläre Berechtigungsanfrage.',
            actorUserId: 3,
            actorRole: UserRole::AGENT,
            expectedVersion: 2,
        ));
        $this->assertSame('SRQ#2026-10-27-0002', $resBack->newTicketNumber, 'Rückwandlung vergibt neue SRQ-Nummer 0002 ohne Kollision mit Alias 0001');
        $this->assertSame(2, count($svc->listAliasesForTicket(10)), 'Beide historischen Nummern bleiben als Alias erhalten');

        // VulnerabilityItsmBridgeService delegiert INC#-Nummernvergabe an TicketRepository::nextTicketNumber
        $vulnBridgeSrc = (string) file_get_contents($this->rootDir . '/app/Services/VulnerabilityItsmBridgeService.php');
        $this->assertTrue(
            str_contains($vulnBridgeSrc, 'nextTicketNumber(TicketType::INCIDENT->prefix()'),
            'VulnerabilityItsmBridgeService nutzt TicketRepository::nextTicketNumber zur Alias-Kollisionsfreiheit'
        );
    }

    // =========================================================================
    // 2. MEHRFACH-UMKLASSIFIZIERUNG & ALIAS-AUFLÖSUNG
    // =========================================================================

    private function testMultipleReclassificationsAndAliasResolution(): void
    {
        $env = $this->createEnv();
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        /** @var TicketRepository $ticketRepo */
        $ticketRepo = $env['ticketRepo'];
        $mkTicket = $env['mkTicket'];

        $mkTicket(20, 'SRQ#2026-10-27-0005', TicketType::SERVICE_REQUEST, 1);

        $r1 = $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 20, targetType: TicketType::INCIDENT,
            reason: 'Erste Umwandlung wegen Ausfall des Endpunkts.',
            actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
        ));
        $r2 = $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 20, targetType: TicketType::SERVICE_REQUEST,
            reason: 'Zweite Umwandlung nach Rücksprache mit Fachbereich.',
            actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 2,
        ));

        // Direkte Nummer
        $direct = $svc->resolveTicketByNumberOrAlias($r2->newTicketNumber);
        $this->assertTrue($direct !== null && !$direct['matchedByAlias'] && $direct['ticket']->id === 20, 'Aktuelle Nummer löst direkt auf');

        // Erster Alias (URL-kodiert mit %23 und Kleinschreibung)
        $byFirstEncoded = $svc->resolveTicketByNumberOrAlias('srq%232026-10-27-0005');
        $this->assertTrue($byFirstEncoded !== null && $byFirstEncoded['matchedByAlias'] && $byFirstEncoded['ticket']->id === 20, 'URL-kodierter erster Alias löst korrekt auf');

        // Zweiter Alias (Bindestrich-Notation)
        $hyphenVariant = str_replace('#', '-', $r1->newTicketNumber);
        $bySecondHyphen = $svc->resolveTicketByNumberOrAlias($hyphenVariant);
        $this->assertTrue($bySecondHyphen !== null && $bySecondHyphen['matchedByAlias'] && $bySecondHyphen['ticket']->id === 20, 'Bindestrich-Variante des zweiten Alias löst korrekt auf');

        // TicketRepository::findByTicketNumber (inkl. Alias) vs. findByExactTicketNumber (nur aktive Nummer)
        $viaRepoAlias = $ticketRepo->findByTicketNumber('SRQ#2026-10-27-0005');
        $this->assertTrue($viaRepoAlias !== null && $viaRepoAlias->id === 20, 'TicketRepository::findByTicketNumber löst Alias auf');
        $viaRepoStrict = $ticketRepo->findByExactTicketNumber('SRQ#2026-10-27-0005');
        $this->assertSame(null, $viaRepoStrict, 'TicketRepository::findByExactTicketNumber ignoriert Aliase');
    }

    // =========================================================================
    // 3. OPTIMISTIC LOCKING & VALIDIERUNGSREGELN
    // =========================================================================

    private function testOptimisticLockingAndValidationRules(): void
    {
        $env = $this->createEnv();
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        $mkTicket = $env['mkTicket'];

        $mkTicket(30, 'SRQ#2026-10-27-0010', TicketType::SERVICE_REQUEST, 1);

        // Zu kurze Begründung (< 10 Zeichen)
        $this->assertThrows(ValidationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 30, targetType: TicketType::INCIDENT,
                reason: 'Zu kurz', actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
            ));
        }, 'Zu kurze Begründung wird abgewiesen');

        // Unzulässiger Zieltyp PROBLEM
        $this->assertThrows(ValidationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 30, targetType: TicketType::PROBLEM,
                reason: 'Versuch auf Problem-Typ umzuwandeln.',
                actorUserId: 1, actorRole: UserRole::ADMIN, expectedVersion: 1,
            ));
        }, 'Zieltyp PROBLEM wird strikt abgewiesen');

        // Identischer Zieltyp
        $this->assertThrows(ValidationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 30, targetType: TicketType::SERVICE_REQUEST,
                reason: 'Identischer Zieltyp Service Request.',
                actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
            ));
        }, 'Identischer Zieltyp wird abgewiesen');

        // Optimistic-Locking-Konflikt (veraltete Version 99 statt 1)
        $this->assertThrows(ConflictException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 30, targetType: TicketType::INCIDENT,
                reason: 'Valide Begründung mit falscher Version.',
                actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 99,
            ));
        }, 'Veraltete Version löst ConflictException (HTTP 409) aus');
        $this->assertSame(0, count($svc->listAliasesForTicket(30)), 'Nach ConflictException Rollback existiert kein verwaister Alias');
    }

    // =========================================================================
    // 4. DATEN-, SLA-, KATEGORIE- & RBAC-/F-095-INTEGRITÄT
    // =========================================================================

    private function testDataAndSlaIntegrityAndRbacBoundaries(): void
    {
        $env = $this->createEnv();
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        $mkTicket = $env['mkTicket'];

        // Fristfreie SRQ mit custom_fields und 30 Min SLA-Pause
        $mkTicket(
            id: 40, number: 'SRQ#2026-10-27-0020', type: TicketType::SERVICE_REQUEST,
            centerId: 1, status: TicketStatus::IN_PROGRESS, isSlaExempt: true,
            catalogItemId: 10, customFields: ['standort' => 'München HQ'], slaPausedSeconds: 1800
        );

        // Agent ohne sla.override darf Impact/Urgency nicht ändern
        $this->assertThrows(AuthorizationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 40, targetType: TicketType::INCIDENT,
                reason: 'Versuch Impact durch Agent zu übersteuern.',
                actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
                impact: Impact::CRITICAL, urgency: Urgency::CRITICAL,
            ));
        }, 'Agent ohne sla.override darf Impact/Urgency nicht ändern');

        // Revisor wird strikt blockiert
        $this->assertThrows(AuthorizationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 40, targetType: TicketType::INCIDENT,
                reason: 'Revisor darf nicht umklassifizieren.',
                actorUserId: 6, actorRole: UserRole::REVISOR, expectedVersion: 1,
            ));
        }, 'Revisor ist schreibgeschützt');

        // Custom-Rolle mit base_role=admin OHNE ticket.reclassify erhält KEINEN Admin-Wildcard-Bypass
        $this->assertThrows(AuthorizationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 40, targetType: TicketType::INCIDENT,
                reason: 'Custom-Admin-Rolle ohne ticket.reclassify.',
                actorUserId: 7, actorRole: UserRole::ADMIN, expectedVersion: 1,
            ));
        }, 'Custom-Rolle mit base_role=admin ohne ticket.reclassify wird fail-closed blockiert');

        // Ungültige Kategorie für Service-Center 1 wird abgelehnt
        $this->assertThrows(ValidationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 40, targetType: TicketType::INCIDENT,
                reason: 'Ungültige Kategorie für dieses Service-Center.',
                actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
                category: 'NichtZulaessigeKategorie',
            ));
        }, 'Unzulässige Kategorie für das Center wird abgelehnt');

        // Reguläre SRQ -> INC durch Agent: custom_fields & catalog_item_id bleiben erhalten, SLA wird ab created_at + 1800s aktiviert!
        $res = $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 40, targetType: TicketType::INCIDENT,
            reason: 'Fristfreie VPN-Anfrage ist tatsächlich ein Produktiv-Ausfall.',
            actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
        ));
        $this->assertTrue($res->slaActivated, 'SLA wurde automatisch aktiviert');
        $this->assertTrue(!$res->ticket->isSlaExempt, 'isSlaExempt ist jetzt false');
        $this->assertSame(1, $res->ticket->slaProfileId, 'SLA-Profil wurde zugewiesen');
        $this->assertSame(['standort' => 'München HQ'], $res->ticket->customFields, 'Ursprüngliche custom_fields bleiben unverändert erhalten');
        $this->assertSame(10, $res->ticket->catalogItemId, 'Ursprüngliche catalog_item_id bleibt erhalten');
        // created_at = 08:00:00, SLA 240 Min -> 12:00:00 + 30 Min Pause = 12:30:00 UTC
        $this->assertSame('2026-10-27 12:30:00', $res->ticket->resolutionDueAt?->format('Y-m-d H:i:s'), 'Lösungsfrist berücksichtigt created_at + sla_paused_seconds');

        // Teamlead mit SC-Lead-Mandat (F-095) darf bei INC -> SRQ Priorität übersteuern & fristfreie Vorlage ohne Pflichtfelder wählen
        // Vorlage 12 mit fehlendem Pflichtfeld 'kostenstelle' wird abgelehnt
        $this->assertThrows(ValidationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 40, targetType: TicketType::SERVICE_REQUEST,
                reason: 'Zuordnung zu Vorlage mit fehlendem Pflichtfeld.',
                actorUserId: 2, actorRole: UserRole::TEAMLEAD, expectedVersion: 2,
                catalogItemId: 12,
            ));
        }, 'Vorlage mit fehlenden Pflichtfeldern wird bei INC -> SRQ abgewiesen');

        $resLead = $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 40, targetType: TicketType::SERVICE_REQUEST,
            reason: 'Teamlead wandelt zurück in fristfreie Standard-Auskunft mit hoher Dringlichkeit.',
            actorUserId: 2, actorRole: UserRole::TEAMLEAD, expectedVersion: 2,
            catalogItemId: 11, impact: Impact::HIGH, urgency: Urgency::HIGH,
        ));
        $this->assertTrue($resLead->ticket->isSlaExempt, 'Fristfreie Vorlage setzt isSlaExempt=true');
        $this->assertSame(Priority::P2_HIGH, $resLead->ticket->priority, 'SC-Lead konnte Priorität atomar auf P2 anpassen');
        $this->assertSame(11, $resLead->ticket->catalogItemId, 'Neue Katalogvorlage 11 übernommen');

        // Vertrauliches Center SC 2: Agent 3 (nur SC 1) wird fail-closed blockiert; Lead 2 (SC 1) darf nicht auf SC 2 eskalieren
        $mkTicket(41, 'SRQ#2026-10-27-0021', TicketType::SERVICE_REQUEST, 2);
        $this->assertThrows(AuthorizationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 41, targetType: TicketType::INCIDENT,
                reason: 'Fremder Agent versucht vertrauliches Ticket umzuwandeln.',
                actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
            ));
        }, 'Fremder Agent hat keinen Zugriff auf vertrauliches Center SC 2');

        // Agent 8 (Mitglied SC 2, aber kein Lead) darf umwandeln, aber nicht Impact/Urgency übersteuern
        $this->assertThrows(AuthorizationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 41, targetType: TicketType::INCIDENT,
                reason: 'SecAgent versucht SLA-Override ohne Lead-Mandat.',
                actorUserId: 8, actorRole: UserRole::AGENT, expectedVersion: 1,
                impact: Impact::CRITICAL, urgency: Urgency::CRITICAL,
            ));
        }, 'Agent in SC 2 ohne sla.override darf Priorität nicht übersteuern');
    }

    // =========================================================================
    // 5. GUARDRAILS IN BEIDEN RICHTUNGEN
    // =========================================================================

    private function testGuardrailsBothDirections(): void
    {
        $env = $this->createEnv();
        /** @var F117Store $store */
        $store = $env['store'];
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        $mkTicket = $env['mkTicket'];

        // 1. Geschlossenes Ticket
        $tClosed = $mkTicket(50, 'SRQ#2026-10-27-0030', TicketType::SERVICE_REQUEST, 1, TicketStatus::CLOSED);
        $eClosed = $svc->evaluateEligibility($tClosed);
        $this->assertTrue(!$eClosed->canReclassify && in_array('closed', $eClosed->blockingReasons, true), 'Geschlossenes Ticket gesperrt');

        // 2. SRQ mit IRM-Link
        $tIrm = $mkTicket(51, 'SRQ#2026-10-27-0031', TicketType::SERVICE_REQUEST, 1);
        $store->irmLinkedTickets[51] = true;
        $eIrm = $svc->evaluateEligibility($tIrm);
        $this->assertTrue(!$eIrm->canReclassify && in_array('irm_linked', $eIrm->blockingReasons, true), 'IRM-gekoppelte SRQ gesperrt');

        // 3. SRQ mit DAG-Workflow-Schritten
        $tWf = $mkTicket(52, 'SRQ#2026-10-27-0032', TicketType::SERVICE_REQUEST, 1);
        $store->workflowTickets[52] = true;
        $eWf = $svc->evaluateEligibility($tWf);
        $this->assertTrue(!$eWf->canReclassify && in_array('workflow_steps', $eWf->blockingReasons, true), 'DAG-Workflow-SRQ gesperrt');

        // 4. SRQ mit Child-Tickets
        $tChild = $mkTicket(53, 'SRQ#2026-10-27-0033', TicketType::SERVICE_REQUEST, 1);
        $store->childTicketMasters[53] = true;
        $eChild = $svc->evaluateEligibility($tChild);
        $this->assertTrue(!$eChild->canReclassify && in_array('child_tickets', $eChild->blockingReasons, true), 'SRQ mit Child-Tickets gesperrt');

        // 5. Incident mit Major Incident
        $tMi = $mkTicket(54, 'INC#2026-10-27-0034', TicketType::INCIDENT, 1);
        $store->majorIncidentsByTicket[54] = new MajorIncident(
            id: 700, ticketId: 54, commanderUserId: 2, bridgeUrl: null,
            businessImpact: 'Komplettausfall', currentStatus: MajorIncidentStatus::ACTIVE,
            startedAt: $env['now'], mitigatedAt: null, resolvedAt: null,
            nextBroadcastDueAt: null, pirSummary: null,
            createdAt: $env['now'], updatedAt: $env['now']
        );
        $eMi = $svc->evaluateEligibility($tMi);
        $this->assertTrue(!$eMi->canReclassify && in_array('major_incident', $eMi->blockingReasons, true), 'Major Incident gesperrt für INC -> SRQ');

        // 6. Incident mit Problem-Link
        $tPrb = $mkTicket(55, 'INC#2026-10-27-0035', TicketType::INCIDENT, 1);
        $store->problemLinks[900] = [55];
        $ePrb = $svc->evaluateEligibility($tPrb);
        $this->assertTrue(!$ePrb->canReclassify && in_array('problem_linked', $ePrb->blockingReasons, true), 'Problem-verknüpfter Incident gesperrt');

        // 7. Incident mit Schwachstellen-Link
        $tVuln = $mkTicket(56, 'INC#2026-10-27-0036', TicketType::INCIDENT, 1);
        $store->vulnerabilityLinkedTickets[56] = true;
        $eVuln = $svc->evaluateEligibility($tVuln);
        $this->assertTrue(!$eVuln->canReclassify && in_array('vulnerability_linked', $eVuln->blockingReasons, true), 'Schwachstellen-Incident gesperrt');

        // Service erzwingt Sperre ebenfalls mit ValidationException
        $this->assertThrows(ValidationException::class, static function () use ($svc): void {
            $svc->reclassify(new ReclassifyTicketDto(
                ticketId: 51, targetType: TicketType::INCIDENT,
                reason: 'Trotz IRM-Link Umwandlung versuchen.',
                actorUserId: 1, actorRole: UserRole::ADMIN, expectedVersion: 1,
            ));
        }, 'Service blockiert IRM-gekoppelte SRQ');
    }

    // =========================================================================
    // 6. KOMBINIERTER ESKALATIONS-EINSTIEG: MAJOR INCIDENT & ATOMARES ROLLBACK
    // =========================================================================

    private function testGuidedEscalationMajorIncidentAndRollback(): void
    {
        $env = $this->createEnv();
        /** @var F117Store $store */
        $store = $env['store'];
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        $mkTicket = $env['mkTicket'];

        $mkTicket(60, 'SRQ#2026-10-27-0040', TicketType::SERVICE_REQUEST, 1);

        // 1. Ungültige Bridge-URL (javascript: / SSRF) schlägt VOR Mutation fehl -> keine halbe Umwandlung!
        $this->assertThrows(ValidationException::class, static function () use ($svc): void {
            $svc->reclassifyAndDeclareMajor(new ReclassifyAndDeclareMajorDto(
                reclassify: new ReclassifyTicketDto(
                    ticketId: 60, targetType: TicketType::INCIDENT,
                    reason: 'Kritischer Ausfall fälschlich als Anfrage gemeldet.',
                    actorUserId: 2, actorRole: UserRole::TEAMLEAD, expectedVersion: 1,
                ),
                businessImpact: 'Gesamtes ERP-System ausgefallen.',
                bridgeUrl: 'javascript:alert(1)',
            ));
        }, 'Unsichere Bridge-URL wird abgewiesen');
        $this->assertSame('SRQ#2026-10-27-0040', $store->tickets[60]->ticketNumber, 'Ticket bleibt nach ungültiger Bridge-URL unverändert SRQ');

        // 2. Agent ohne major_incident.declare / SC-Lead-Mandat wird abgewiesen
        $this->assertThrows(AuthorizationException::class, static function () use ($svc): void {
            $svc->reclassifyAndDeclareMajor(new ReclassifyAndDeclareMajorDto(
                reclassify: new ReclassifyTicketDto(
                    ticketId: 60, targetType: TicketType::INCIDENT,
                    reason: 'Agent versucht Major Incident auszurufen.',
                    actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
                ),
                businessImpact: 'ERP ausgefallen.',
            ));
        }, 'Agent ohne major_incident.declare wird blockiert');

        // 3. Simulierter DB-Fehler beim Major-Incident-Insert -> Voll-Rollback!
        $store->failNextMajorInsert = true;
        $this->assertThrows(RuntimeException::class, static function () use ($svc): void {
            $svc->reclassifyAndDeclareMajor(new ReclassifyAndDeclareMajorDto(
                reclassify: new ReclassifyTicketDto(
                    ticketId: 60, targetType: TicketType::INCIDENT,
                    reason: 'DB-Fehler-Simulation während kombinierter Eskalation.',
                    actorUserId: 2, actorRole: UserRole::TEAMLEAD, expectedVersion: 1,
                ),
                businessImpact: 'Komplettausfall Buchhaltung.',
            ));
        }, 'DB-Fehler bei Major-Insert wirft Exception');
        $store->failNextMajorInsert = false;
        $this->assertSame('SRQ#2026-10-27-0040', $store->tickets[60]->ticketNumber, 'Voll-Rollback stellt ursprüngliche SRQ-Nummer wieder her');
        $this->assertSame(0, count($store->aliases[60]), 'Nach Rollback kein Alias gespeichert');
        $this->assertSame(0, count($store->eventDispatchLog), 'Nach Rollback wurden keine Events dispatched');

        // 4. Erfolgreiche atomare Kombiaktion durch SC-Lead (SC 1 regulär)
        $out = $svc->reclassifyAndDeclareMajor(new ReclassifyAndDeclareMajorDto(
            reclassify: new ReclassifyTicketDto(
                ticketId: 60, targetType: TicketType::INCIDENT,
                reason: 'Kritischer Produktivausfall wurde fälschlich als Service Request eingereicht.',
                actorUserId: 2, actorRole: UserRole::TEAMLEAD, expectedVersion: 1,
            ),
            businessImpact: 'Alle 450 Arbeitsplätze ohne ERP-Zugang.',
            bridgeUrl: 'https://teams.microsoft.com/l/meetup-join/example',
            syncStatusPage: true,
            broadcastWebhook: true,
        ));
        $this->assertSame('INC#2026-10-27-0001', $out['reclassification']->newTicketNumber, 'Ticket in INC# umgewandelt');
        $this->assertSame('INC#2026-10-27-0001', $out['majorIncident']->ticketNumber, 'Major Incident trägt bereits die neue INC#-Nummer');
        $this->assertSame(Priority::P1_CRITICAL, $out['reclassification']->ticket->priority, 'Ticket auf P1 hochgestuft');
        $this->assertTrue($store->eventDispatchLog[0]['inTx'] === false, 'Event erst nach Commit gefeuert');

        // 4b. System-Admin auf regulärem Center SC 1: Status-Page-Sync nach Commit aktiv
        $mkTicket(62, 'SRQ#2026-10-27-0042', TicketType::SERVICE_REQUEST, 1);
        $svc->reclassifyAndDeclareMajor(new ReclassifyAndDeclareMajorDto(
            reclassify: new ReclassifyTicketDto(
                ticketId: 62, targetType: TicketType::INCIDENT,
                reason: 'Systemweiter Netz-Ausfall im Hauptgebäude gemeldet.',
                actorUserId: 1, actorRole: UserRole::ADMIN, expectedVersion: 1,
            ),
            businessImpact: 'Kompletter Ausfall der Netzwerkinfrastruktur.',
            syncStatusPage: true,
        ));
        $this->assertSame(1, count($store->statusBroadcastTitles), 'Status-Page-Broadcast nach Commit für reguläres Center erstellt');

        // 5. Vertrauliches Center SC 2 (selbst als System-Admin): Status-Page-Sync bleibt serverseitig erzwungen AUS (F-094)!
        $mkTicket(61, 'SRQ#2026-10-27-0041', TicketType::SERVICE_REQUEST, 2);
        $beforeBroadcasts = count($store->statusBroadcastTitles);
        $outConf = $svc->reclassifyAndDeclareMajor(new ReclassifyAndDeclareMajorDto(
            reclassify: new ReclassifyTicketDto(
                ticketId: 61, targetType: TicketType::INCIDENT,
                reason: 'Vertraulicher Sicherheitsvorfall als Anfrage gemeldet.',
                actorUserId: 1, actorRole: UserRole::ADMIN, expectedVersion: 1,
            ),
            businessImpact: 'Vertraulicher Incident im Security-Center.',
            syncStatusPage: true,
        ));
        $this->assertSame('INC#2026-10-27-0003', $outConf['reclassification']->newTicketNumber, 'Vertrauliches Ticket umgewandelt');
        $this->assertSame($beforeBroadcasts, count($store->statusBroadcastTitles), 'Vertrauliches Center synchronisiert NIEMALS auf öffentliche Status-Page');
    }

    // =========================================================================
    // 7. KOMBINIERTER ESKALATIONS-EINSTIEG: PROBLEM ERSTELLEN & VERKNÜPFEN
    // =========================================================================

    private function testGuidedEscalationProblemCreateAndLink(): void
    {
        $env = $this->createEnv();
        /** @var F117Store $store */
        $store = $env['store'];
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        $mkTicket = $env['mkTicket'];

        $store->problems[500] = new Problem(
            id: 500, problemNumber: 'PRB#2026-10-27-0001', serviceCenterId: 1,
            title: 'VPN-Gateway Zertifikatsfehler', description: 'Wiederkehrender Fehler',
            status: ProblemStatus::UNDER_INVESTIGATION, priority: Priority::P2_HIGH,
            assignedUserId: 3, rootCause: null, fiveWhys: null, workaround: null,
            workaroundPublishedAt: null, resolution: null, resolvedAt: null, closedAt: null,
            kedbArticleId: null, changeTicketId: null, createdByUserId: 2,
            createdAt: $env['now'], updatedAt: $env['now']
        );
        $store->problems[501] = new Problem(
            id: 501, problemNumber: 'PRB#2026-10-27-0002', serviceCenterId: 2,
            title: 'Vertrauliches Security-Problem', description: 'Nur SC 2',
            status: ProblemStatus::UNDER_INVESTIGATION, priority: Priority::P1_CRITICAL,
            assignedUserId: 8, rootCause: null, fiveWhys: null, workaround: null,
            workaroundPublishedAt: null, resolution: null, resolvedAt: null, closedAt: null,
            kedbArticleId: null, changeTicketId: null, createdByUserId: 9,
            createdAt: $env['now'], updatedAt: $env['now']
        );

        // 1. Modus 'create': wandelt um & liefert problem = null für Redirect zu /problems/create?incident_id=70
        $mkTicket(70, 'SRQ#2026-10-27-0050', TicketType::SERVICE_REQUEST, 1);
        $outCreate = $svc->reclassifyAndLinkProblem(new ReclassifyAndLinkProblemDto(
            reclassify: new ReclassifyTicketDto(
                ticketId: 70, targetType: TicketType::INCIDENT,
                reason: 'Wiederkehrende Störung erfordert eigene Problem-Ursachenanalyse.',
                actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
            ),
            mode: 'create',
        ));
        $this->assertSame('INC#2026-10-27-0001', $outCreate['reclassification']->newTicketNumber, 'Modus create wandelt in INC# um');
        $this->assertSame(null, $outCreate['problem'], 'Modus create liefert problem=null für Create-Redirect');

        // 2. Modus 'link' auf vertrauliches Problem in SC 2 durch Agent 3 (nur SC 1) -> fail-closed 403 VOR Mutation!
        $mkTicket(71, 'SRQ#2026-10-27-0051', TicketType::SERVICE_REQUEST, 1);
        $this->assertThrows(AuthorizationException::class, static function () use ($svc): void {
            $svc->reclassifyAndLinkProblem(new ReclassifyAndLinkProblemDto(
                reclassify: new ReclassifyTicketDto(
                    ticketId: 71, targetType: TicketType::INCIDENT,
                    reason: 'Versuch mit vertraulichem SC-2-Problem zu verknüpfen.',
                    actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
                ),
                mode: 'link',
                problemReference: 'PRB#2026-10-27-0002',
            ));
        }, 'Verknüpfung mit vertraulichem Problem aus fremdem Center wird fail-closed blockiert');
        $this->assertSame('SRQ#2026-10-27-0051', $store->tickets[71]->ticketNumber, 'Ticket bleibt nach 403-Abbruch unverändert SRQ');

        // 3. Modus 'link' auf zugängliches Problem 500 -> atomare Umwandlung + Verknüpfung
        $outLink = $svc->reclassifyAndLinkProblem(new ReclassifyAndLinkProblemDto(
            reclassify: new ReclassifyTicketDto(
                ticketId: 71, targetType: TicketType::INCIDENT,
                reason: 'Gleiches Symptom wie das bekannte VPN-Gateway-Problem.',
                actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
            ),
            mode: 'link',
            problemReference: 'PRB#2026-10-27-0001',
        ));
        $this->assertSame('INC#2026-10-27-0002', $outLink['reclassification']->newTicketNumber, 'Ticket in INC# umgewandelt');
        $this->assertSame(500, $outLink['problem']?->id, 'Ziel-Problem 500 zurückgegeben');
        $this->assertTrue(in_array(71, $store->problemLinks[500] ?? [], true), 'Ticket 71 atomar mit Problem 500 verknüpft');
    }

    // =========================================================================
    // 8. KI-TRIAGE-VEREINHEITLICHUNG
    // =========================================================================

    private function testAiTriageUnificationAndPostCommitEvents(): void
    {
        $env = $this->createEnv();
        /** @var F117Store $store */
        $store = $env['store'];
        $mkTicket = $env['mkTicket'];

        $mkTicket(80, 'SRQ#2026-10-27-0060', TicketType::SERVICE_REQUEST, 1, TicketStatus::IN_PROGRESS, true, 10, ['standort' => 'Berlin']);

        $aiConfigDummy = (new \ReflectionClass(AiConfigurationService::class))->newInstanceWithoutConstructor();
        $llmDummy = new OllamaClient();

        $aiSvc = new TicketAiAssistantService(
            aiConfigService:         $aiConfigDummy,
            ticketRepository:        $env['ticketRepo'],
            serviceCenterRepository: $env['scRepo'],
            auditLogger:             $env['auditLogger'],
            clock:                   $env['clock'],
            llmClient:               $llmDummy,
            pdo:                     $env['pdo'],
            userRepository:          $env['userRepo'],
            reclassificationService: $env['reclassService'],
            scopeService:            $env['scopeService'],
        );

        $ok = $aiSvc->applyTriage(
            ticketId:        80,
            type:            TicketType::INCIDENT,
            priority:        null,
            category:        'Arbeitsplatz',
            actorUserId:     3,
            expectedVersion: 1,
            reasoning:       'KI erkennt Fehlermeldung und VPN-Abbruch als klare Störung.',
        );

        $this->assertTrue($ok, 'KI-Triage Typwechsel erfolgreich');
        $this->assertSame(TicketType::INCIDENT, $store->tickets[80]->type, 'KI-Triage hat Typ auf INCIDENT gewechselt');
        $this->assertSame('INC#2026-10-27-0001', $store->tickets[80]->ticketNumber, 'KI-Triage vergab neue typkonforme INC#-Nummer');
        $this->assertSame(1, count($store->aliases[80]), 'KI-Triage archivierte bisherige SRQ#-Nummer als Alias');
        $this->assertTrue(!$store->tickets[80]->isSlaExempt, 'KI-Triage aktivierte Standard-SLA für vormals fristfreie SRQ');
        $this->assertSame(['standort' => 'Berlin'], $store->tickets[80]->customFields, 'KI-Triage bewahrte custom_fields');
        $this->assertTrue($store->eventDispatchLog[0]['inTx'] === false, 'KI-Triage feuerte TicketReclassifiedEvent erst nach Commit');

        // Guardrail-Schutz greift auch über KI-Triage (z. B. IRM-gekoppeltes Ticket)
        $mkTicket(81, 'SRQ#2026-10-27-0061', TicketType::SERVICE_REQUEST, 1);
        $store->irmLinkedTickets[81] = true;
        $this->assertThrows(ValidationException::class, static function () use ($aiSvc): void {
            $aiSvc->applyTriage(81, TicketType::INCIDENT, null, null, 3, 1, reasoning: 'KI schlägt Incident vor.');
        }, 'KI-Triage respektiert IRM-Guardrail');
    }

    // =========================================================================
    // 9. BENACHRICHTIGUNGEN (DE/EN HAUPT- & MITMELDER), PRÄFERENZEN & WEBHOOKS
    // =========================================================================

    private function testNotificationsWebhooksAndCoRequesterLocaleFanout(): void
    {
        $env = $this->createEnv();
        /** @var F117Store $store */
        $store = $env['store'];
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        $mkTicket = $env['mkTicket'];

        // Ticket 90 mit deutschem Hauptmelder (User 4) und englischem Mitmelder (User 5)
        $mkTicket(90, 'SRQ#2026-10-27-0070', TicketType::SERVICE_REQUEST, 1);
        $store->coRequesterIds[90] = [5];

        $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 90, targetType: TicketType::INCIDENT,
            reason: 'Verbindungsabbruch betrifft produktiven Betrieb.',
            actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
            notifyRequester: true,
        ));

        $this->assertSame(2, count($store->mails), 'E-Mail an Hauptmelder (DE) und Mitmelder (EN) eingereiht');
        $this->assertSame('req1@example.com', $store->mails[0]->recipientEmail, 'Erste Mail geht an Hauptmelder');
        $this->assertTrue(str_contains($store->mails[0]->subject, 'wurde umklassifiziert'), 'Hauptmelder erhält deutsche E-Mail');
        $this->assertTrue(str_contains($store->mails[0]->bodyText, 'SRQ#2026-10-27-0070'), 'Deutsche Mail enthält alte Alias-Nummer');
        $this->assertTrue(str_contains($store->mails[0]->bodyText, 'INC#2026-10-27-0001'), 'Deutsche Mail enthält neue INC#-Nummer');

        $this->assertSame('coreq1@example.com', $store->mails[1]->recipientEmail, 'Zweite Mail geht an Mitmelder');
        $this->assertTrue(str_contains($store->mails[1]->subject, 'was reclassified'), 'Englischer Mitmelder erhält englische E-Mail');
        $this->assertTrue(str_contains($store->mails[1]->bodyText, 'SRQ#2026-10-27-0070'), 'Englische Mail enthält alte Alias-Nummer');

        // Webhook-Event ticket.reclassified eingereiht
        $reclassWebhooks = array_values(array_filter($store->webhooks, static fn(array $w): bool => $w['event'] === 'ticket.reclassified'));
        $this->assertSame(1, count($reclassWebhooks), 'Webhook ticket.reclassified wurde eingereiht');
        $this->assertSame('SRQ#2026-10-27-0070', $reclassWebhooks[0]['data']['old_ticket_number'] ?? null, 'Webhook enthält old_ticket_number');
        $this->assertSame('INC#2026-10-27-0001', $reclassWebhooks[0]['data']['new_ticket_number'] ?? null, 'Webhook enthält new_ticket_number');

        // Opt-out über NotificationPreferenceService & notifyRequester = false respektiert
        $store->mails = [];
        $store->notificationOverrides['4:' . NotificationEvent::TICKET_RECLASSIFIED->value] = false;
        $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 90, targetType: TicketType::SERVICE_REQUEST,
            reason: 'Rückwandlung mit deaktivierter Präferenz für Hauptmelder.',
            actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 2,
            notifyRequester: true,
        ));
        $this->assertSame(1, count($store->mails), 'Opt-out für User 4 unterdrückt dessen Mail; Mitmelder 5 erhält Mail');
        $this->assertSame('coreq1@example.com', $store->mails[0]->recipientEmail, 'Nur Mitmelder 5 wurde benachrichtigt');

        // SystemEmailTemplate & NotificationEvent Metadaten prüfen
        $this->assertSame('ticketing', NotificationEvent::TICKET_RECLASSIFIED->categoryKey(), 'NotificationEvent Kategorie ist ticketing');
        $this->assertSame(SystemModule::TICKETING, NotificationEvent::TICKET_RECLASSIFIED->requiredModule(), 'NotificationEvent Modul ist TICKETING');
        $this->assertTrue(SystemEmailTemplate::TICKET_RECLASSIFIED->supportsServiceCenterOverride(), 'E-Mail-Vorlage unterstützt Service-Center-Overrides');
        $this->assertTrue(count(SystemEmailTemplate::TICKET_RECLASSIFIED->placeholders('de')) >= 9, 'E-Mail-Vorlage definiert alle Platzhalter');
    }

    // =========================================================================
    // 10. INBOUND-MAIL-THREADING, GLOBALE SUCHE & CHANGE-VERTRAULICHKEIT
    // =========================================================================

    private function testInboundEmailThreadingAndGlobalSearchAndChangeScope(): void
    {
        $env = $this->createEnv();
        /** @var TicketReclassificationService $svc */
        $svc = $env['reclassService'];
        /** @var TicketRepository $ticketRepo */
        $ticketRepo = $env['ticketRepo'];
        $mkTicket = $env['mkTicket'];

        // 1. Inbound-Mail-Threading mit alter [SRQ#...]-Referenz im Betreff
        $mkTicket(100, 'SRQ#2026-10-27-0080', TicketType::SERVICE_REQUEST, 1);
        $res = $svc->reclassify(new ReclassifyTicketDto(
            ticketId: 100, targetType: TicketType::INCIDENT,
            reason: 'Umklassifizierung vor eingehender Kundenantwort.',
            actorUserId: 3, actorRole: UserRole::AGENT, expectedVersion: 1,
        ));
        $imapRefl = (new \ReflectionClass(ImapIngestService::class))->newInstanceWithoutConstructor();
        $extracted = $imapRefl->extractTicketNumberFromSubject('Re: [SRQ#2026-10-27-0080] VPN bricht beim Anmelden ab');
        $this->assertSame('SRQ#2026-10-27-0080', $extracted, 'ImapIngestService extrahiert alte SRQ#-Nummer aus Betreff');
        $matchedTicket = $ticketRepo->findByTicketNumber((string) $extracted);
        $this->assertTrue($matchedTicket !== null && $matchedTicket->id === 100 && $matchedTicket->ticketNumber === $res->newTicketNumber, 'Alte SRQ#-Betreff-Referenz trifft das umklassifizierte INC#-Ticket');

        // 2. GlobalSearchService: Alias-Treffer inkl. (Zuvor: SRQ#...) + single-query Multi-DBMS-Portabilität
        $capturedSql = [];
        $searchPdo = new class($capturedSql) extends PDO {
            public function __construct(public array &$sqlLog) {}
            public function prepare(string $query, array $options = []): PDOStatement {
                return new class($query, $this->sqlLog) extends PDOStatement {
                    public function __construct(private string $sql, private array &$log) {}
                    public function execute(?array $params = null): bool {
                        $params = $params ?? [];
                        // Eindeutige PDO-Parameter wie bei ATTR_EMULATE_PREPARES=false verifizieren
                        preg_match_all('/:[a-zA-Z_][a-zA-Z0-9_]*/', $this->sql, $m);
                        $phs = $m[0] ?? [];
                        foreach (array_count_values($phs) as $ph => $cnt) {
                            if ($cnt > 1) {
                                throw new \PDOException("Duplicate PDO param {$ph}");
                            }
                        }
                        $this->log[] = ['sql' => $this->sql, 'params' => $params];
                        return true;
                    }
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
                        if (str_contains($this->sql, 'FROM tickets')) {
                            return [[
                                'id'                   => 100,
                                'ticket_number'        => 'INC#2026-10-27-0001',
                                'title'                => 'VPN bricht beim Anmelden ab',
                                'status'               => 'in_progress',
                                'ticket_type'          => 'incident',
                                'creator_first_name'   => 'Max',
                                'creator_last_name'    => 'Melder',
                                'matched_alias_number' => 'SRQ#2026-10-27-0080',
                            ]];
                        }
                        return [];
                    }
                };
            }
        };

        $gs = new GlobalSearchService($searchPdo);
        $searchRes = LocaleContext::runWithLocale('de', static fn() => $gs->search('SRQ#2026-10-27-0080', 4, 'requester', ['ticket.view.own']));
        $this->assertSame(1, $searchRes->totalCount, 'GlobalSearchService findet Ticket über Alias-Nummer');
        $ticketItem = $searchRes->resultsByCategory['Tickets'][0] ?? null;
        $this->assertTrue($ticketItem !== null && str_contains($ticketItem->subtitle, 'Zuvor: SRQ#2026-10-27-0080'), 'GlobalSearch-Untertitel zeigt Hinweis Zuvor: SRQ#...');
        $this->assertTrue(str_contains($capturedSql[0]['sql'], 'ticket_number_aliases'), 'GlobalSearch Ticket-Query fragt ticket_number_aliases ab');
        $this->assertTrue(str_contains($capturedSql[0]['sql'], 't.requester_id = :user_id'), 'Melder-Isolation bleibt bei Alias-Suche aktiv');

        // 3. ChangeManagementRepository::findChangesForTicket erzwingt allowedServiceCenterIds
        $changeSqlLog = [];
        $changePdo = new class($changeSqlLog) extends PDO {
            public function __construct(public array &$sqlLog) {}
            public function prepare(string $query, array $options = []): PDOStatement {
                return new class($query, $this->sqlLog) extends PDOStatement {
                    public function __construct(private string $sql, private array &$log) {}
                    public function execute(?array $params = null): bool {
                        $this->log[] = ['sql' => $this->sql, 'params' => $params ?? []];
                        return true;
                    }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
                        return false;
                    }
                };
            }
        };
        $changeRepo = new ChangeManagementRepository($changePdo);
        $changeRepo->findChangesForTicket(100, [1], 3);
        $this->assertTrue(str_contains($changeSqlLog[0]['sql'], 'c.`service_center_id` IN (:cft_sc_0)'), 'findChangesForTicket filtert Changes nach allowedServiceCenterIds');
        $this->assertSame(1, $changeSqlLog[0]['params'][':cft_sc_0'] ?? null, 'Service-Center-Parameter korrekt gebunden');

        // 4. TicketRepository::buildFilterWhereClause sucht über ticket_number_aliases mit ESCAPE '!'
        $ticketRepoSrc = (string) file_get_contents($this->rootDir . '/app/Repositories/TicketRepository.php');
        $this->assertTrue(
            str_contains($ticketRepoSrc, "LOWER(tna_s.`alias_number`) LIKE :q_alias ESCAPE '!'"),
            'TicketRepository::buildFilterWhereClause durchsucht ticket_number_aliases portabel mit ESCAPE \'!\''
        );
    }

    // =========================================================================
    // 11. MULTI-DBMS-MIGRATION 101, TRANSFER_ORDER, SEEDER & VIEW-INTEGRITÄT
    // =========================================================================

    private function testMultiDbmsMigrationAndTransferOrderAndViewIntegrity(): void
    {
        $mysqlRoot = $this->rootDir . '/database/migrations/101_add_ticket_number_aliases.sql';
        $mysqlSub  = $this->rootDir . '/database/migrations/mysql/101_add_ticket_number_aliases.sql';
        $pgsql     = $this->rootDir . '/database/migrations/pgsql/101_add_ticket_number_aliases.sql';
        $sqlsrv    = $this->rootDir . '/database/migrations/sqlsrv/101_add_ticket_number_aliases.sql';

        $this->assertTrue(is_file($mysqlRoot) && is_file($mysqlSub) && is_file($pgsql) && is_file($sqlsrv), 'Migration 101 existiert für alle 4 Pfade (root/mysql/pgsql/sqlsrv)');
        $this->assertSame((string) file_get_contents($mysqlRoot), (string) file_get_contents($mysqlSub), 'MySQL-Root- und mysql/-Migration 101 sind byte-identisch');

        $pgSqlContent = (string) file_get_contents($pgsql);
        $this->assertTrue(str_contains($pgSqlContent, '"ticket_number_aliases"') && str_contains($pgSqlContent, "'ticket.reclassify'"), 'PostgreSQL-Migration 101 enthält Tabelle und Permission');

        $msSqlContent = (string) file_get_contents($sqlsrv);
        $this->assertTrue(str_contains($msSqlContent, '[ticket_number_aliases]') && str_contains($msSqlContent, 'ON DELETE NO ACTION'), 'MS SQL Server-Migration 101 nutzt ON DELETE NO ACTION gegen Msg 1785');

        // TRANSFER_ORDER prüfen
        $refl = new \ReflectionClass(DatabaseMigrationService::class);
        $order = $refl->getConstant('TRANSFER_ORDER');
        $this->assertTrue(is_array($order), 'TRANSFER_ORDER ist ein Array');
        $ticketsIdx = array_search('tickets', $order, true);
        $aliasesIdx = array_search('ticket_number_aliases', $order, true);
        $this->assertTrue($ticketsIdx !== false && $aliasesIdx !== false && $aliasesIdx > $ticketsIdx, 'ticket_number_aliases steht in TRANSFER_ORDER nach tickets');

        // DatabaseSeeder enthält ticket.reclassify
        $seederSrc = (string) file_get_contents($this->rootDir . '/database/seeds/DatabaseSeeder.php');
        $this->assertTrue(str_contains($seederSrc, "'ticket.reclassify'"), 'DatabaseSeeder registriert ticket.reclassify');

        // Ticket-Detail-View zeigt ursprüngliche custom_fields auch für Incidents & enthält Drawer + Eskalations-Einstieg
        $showViewSrc = (string) file_get_contents($this->rootDir . '/views/tickets/show.php');
        $this->assertTrue(str_contains($showViewSrc, 'drawer-panel-reclassify'), 'views/tickets/show.php enthält #drawer-panel-reclassify');
        $this->assertTrue(str_contains($showViewSrc, 'custom_fields_original_heading'), 'views/tickets/show.php zeigt ursprüngliche Antragsangaben nach SRQ -> INC');
        $this->assertTrue(str_contains($showViewSrc, '/reclassify-and-declare-major'), 'views/tickets/show.php enthält Kombiaktion Major Incident');
        $this->assertTrue(str_contains($showViewSrc, '/reclassify-and-problem'), 'views/tickets/show.php enthält Kombiaktion Problem Management');
        $this->assertTrue(str_contains($showViewSrc, '/changes/create?ticket_id='), 'views/tickets/show.php enthält Change-RfC-Direkteinstieg');
    }
}
