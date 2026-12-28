<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CreateKnownErrorDto;
use App\DTOs\Problem\CreateProblemDto;
use App\DTOs\Problem\LinkIncidentDto;
use App\DTOs\Problem\PublishWorkaroundDto;
use App\DTOs\Problem\ResolveProblemDto;
use App\DTOs\Problem\UnlinkIncidentDto;
use App\DTOs\Problem\UpdateProblemRcaDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\KedbStatus;
use App\Enums\Priority;
use App\Enums\ProblemStatus;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Exceptions\ValidationException;
use App\Models\KnownError;
use App\Models\Problem;
use App\Models\ProblemAssetLink;
use App\Models\ProblemIncidentLink;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ProblemLinkRepository;
use App\Repositories\ProblemRepository;
use App\Repositories\TicketRepository;
use App\Services\CmdbService;
use App\Services\ModuleManagementService;
use App\Services\ProblemService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockProblemStatement')) {
    final class MockProblemStatement extends \PDOStatement
    {
        public function execute(?array $params = null): bool
        {
            return true;
        }

        public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            return false;
        }

        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            return [];
        }

        public function fetchColumn(int $column = 0): mixed
        {
            return 0;
        }

        public function rowCount(): int
        {
            return 0;
        }
    }
}

if (!class_exists('Tests\Unit\MockProblemPdo')) {
    final class MockProblemPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;
        /** @var list<string> */
        public array $preparedQueries = [];

        public function __construct() {}

        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            $this->preparedQueries[] = $query;
            return new MockProblemStatement();
        }

        public function beginTransaction(): bool
        {
            $this->beginTransactionCalls++;
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->commitCalls++;
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->rollBackCalls++;
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return '101';
        }
    }
}

final class ProblemManagementTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-10-29 10:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    public function runAll(): void
    {
        $this->testProblemStatusEnumPropertiesAndLabels();
        $this->testSystemModuleProblemManagementEnumAndToggles();
        $this->testProblemModelInstantiationAndFromDatabaseRow();
        $this->testProblemIncidentLinkAndProblemAssetLinkModels();
        $this->testCreateProblemValidationAndSuccess();
        $this->testUpdateProblemRcaAndFiveWhysPreservation();
        $this->testWorkaroundBroadcastingToLinkedIncidents();
        $this->testResolveProblemAndCloseLinkedIncidents();
        $this->testCloseProblem();
        $this->testLinkAndUnlinkIncidentAndAsset();
        $this->testProblemLinkRepositoryQueriesConfigurationItems();
        $this->testPublishToKedb();
        $this->testDeleteProblem();
        $this->testFindOpenProblemsForLinkingFiltersPrioritizesAndIsolates();
        $this->testTicketShowViewUsesOpenProblemDropdownAndBackwardsCompat();

        echo "✅ [OK] ProblemManagementTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $msg = 'Assertion failed'): void
    {
        if (!$condition) {
            throw new RuntimeException($msg);
        }
        $this->assertions++;
    }

    private function assertFalse(bool $condition, string $msg = 'Expected false, got true'): void
    {
        $this->assertTrue(!$condition, $msg);
    }

    private function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            $eStr = is_scalar($expected) ? (string) $expected : json_encode($expected);
            $aStr = is_scalar($actual) ? (string) $actual : json_encode($actual);
            throw new RuntimeException($msg ?: "Expected {$eStr}, got {$aStr}");
        }
        $this->assertions++;
    }

    public function testProblemStatusEnumPropertiesAndLabels(): void
    {
        $this->assertSame('draft', ProblemStatus::DRAFT->value);
        $this->assertSame('under_investigation', ProblemStatus::UNDER_INVESTIGATION->value);
        $this->assertSame('workaround_found', ProblemStatus::WORKAROUND_FOUND->value);
        $this->assertSame('known_error', ProblemStatus::KNOWN_ERROR->value);
        $this->assertSame('resolved', ProblemStatus::RESOLVED->value);
        $this->assertSame('closed', ProblemStatus::CLOSED->value);

        $this->assertSame('Entwurf', ProblemStatus::DRAFT->label());
        $this->assertSame('In Untersuchung', ProblemStatus::UNDER_INVESTIGATION->label());
        $this->assertSame('Workaround gefunden', ProblemStatus::WORKAROUND_FOUND->label());
        $this->assertSame('Bekannter Fehler (KEDB)', ProblemStatus::KNOWN_ERROR->label());
        $this->assertSame('Gelöst', ProblemStatus::RESOLVED->label());
        $this->assertSame('Geschlossen', ProblemStatus::CLOSED->label());

        $this->assertTrue(ProblemStatus::RESOLVED->isClosed());
        $this->assertTrue(ProblemStatus::CLOSED->isClosed());
        $this->assertFalse(ProblemStatus::UNDER_INVESTIGATION->isClosed());
        $this->assertTrue(ProblemStatus::UNDER_INVESTIGATION->isOpen());

        $this->assertSame('badge-warning', ProblemStatus::WORKAROUND_FOUND->badgeClass());
        $this->assertSame('badge-info', ProblemStatus::KNOWN_ERROR->badgeClass());
    }

    public function testSystemModuleProblemManagementEnumAndToggles(): void
    {
        $module = SystemModule::PROBLEM_MANAGEMENT;
        $this->assertSame('problem_management', $module->value);
        $this->assertSame('module.problem_management.enabled', $module->settingKey());
        $this->assertSame('MODULE_PROBLEM_MANAGEMENT_ENABLED', $module->envKey());
        $this->assertSame('alert-octagon', $module->icon());

        ModuleManagementService::clearCache();
        $moduleService = new ModuleManagementService();
        $this->assertTrue($moduleService->isEnabled($module));

        // Test widget presence
        $widgets = $moduleService->getDashboardWidgets();
        $this->assertTrue(is_array($widgets));
    }

    public function testProblemModelInstantiationAndFromDatabaseRow(): void
    {
        $row = [
            'id'                      => '42',
            'problem_number'          => 'PRB#2026-10-29-0001',
            'service_center_id'       => '2',
            'title'                   => 'VPN Gateway Deadlock',
            'description'             => 'Wiederholte Timeouts bei IPsec Verbindungen.',
            'status'                  => 'workaround_found',
            'priority'                => 'p1_critical',
            'assigned_user_id'        => '5',
            'root_cause'              => 'Deadlock in Kernel-Modul crypto_engine',
            'five_whys'               => '["Warum 1: Tunnel bricht ab","Warum 2: Crypto Modul blockiert"]',
            'workaround'              => 'Neustart des Dienstes ipsec-daemon',
            'workaround_published_at' => '2026-10-29 10:15:00',
            'resolution'              => null,
            'resolved_at'             => null,
            'closed_at'               => null,
            'kedb_article_id'         => '12',
            'change_ticket_id'        => '88',
            'created_by_user_id'      => '1',
            'created_at'              => '2026-10-29 09:00:00',
            'updated_at'              => '2026-10-29 10:15:00',
            'service_center_name'     => 'IT Infrastructure',
            'assigned_user_name'      => 'Max Mustermann',
            'created_by_user_name'    => 'Admin User',
            'kedb_number'             => 'KEDB-2026-0004',
            'change_ticket_number'    => 'CHG#2026-10-29-0001',
            'linked_incidents_count'  => '4',
            'linked_assets_count'     => '1',
        ];

        $p = Problem::fromDatabaseRow($row);
        $this->assertSame(42, $p->id);
        $this->assertSame('PRB#2026-10-29-0001', $p->problemNumber);
        $this->assertSame(2, $p->serviceCenterId);
        $this->assertSame('VPN Gateway Deadlock', $p->title);
        $this->assertSame(ProblemStatus::WORKAROUND_FOUND, $p->status);
        $this->assertSame(Priority::P1_CRITICAL, $p->priority);
        $this->assertSame('Deadlock in Kernel-Modul crypto_engine', $p->rootCause);
        $this->assertSame(['Warum 1: Tunnel bricht ab', 'Warum 2: Crypto Modul blockiert'], $p->fiveWhys);
        $this->assertSame('Neustart des Dienstes ipsec-daemon', $p->workaround);
        $this->assertSame(12, $p->kedbArticleId);
        $this->assertSame(88, $p->changeTicketId);
        $this->assertSame('KEDB-2026-0004', $p->kedbNumber);
        $this->assertSame('CHG#2026-10-29-0001', $p->changeTicketNumber);
        $this->assertSame(4, $p->linkedIncidentsCount);
        $this->assertSame(1, $p->linkedAssetsCount);
    }

    public function testProblemIncidentLinkAndProblemAssetLinkModels(): void
    {
        $pilRow = [
            'id'                   => '7',
            'problem_id'           => '42',
            'incident_id'          => '105',
            'linked_by_user_id'    => '1',
            'created_at'           => '2026-10-29 09:30:00',
            'ticket_number'        => 'INC#2026-10-29-0002',
            'ticket_title'         => 'VPN Abbrüche Standort Nord',
            'ticket_status'        => 'in_progress',
            'ticket_priority'      => 'p2_high',
            'requester_first_name' => 'Anna',
            'requester_last_name'  => 'Schmidt',
            'linked_by_first_name' => 'Admin',
            'linked_by_last_name'  => 'User',
        ];

        $link = ProblemIncidentLink::fromDatabaseRow($pilRow);
        $this->assertSame(7, $link->id);
        $this->assertSame(42, $link->problemId);
        $this->assertSame(105, $link->incidentId);
        $this->assertSame('INC#2026-10-29-0002', $link->ticketNumber);
        $this->assertSame('Anna Schmidt', $link->requesterName);
        $this->assertSame(TicketStatus::IN_PROGRESS, $link->ticketStatus);
        $this->assertSame(Priority::P2_HIGH, $link->ticketPriority);

        $palRow = [
            'id'         => '3',
            'problem_id' => '42',
            'ci_item_id' => '15',
            'created_at' => '2026-10-29 09:30:00',
            'ci_name'    => 'Firewall-Cluster-01',
            'ci_type'    => 'network',
            'ci_status'  => 'active',
            'asset_tag'  => 'NET-FW-001',
        ];

        $assetLink = ProblemAssetLink::fromDatabaseRow($palRow);
        $this->assertSame(3, $assetLink->id);
        $this->assertSame('Firewall-Cluster-01', $assetLink->ciName);
        $this->assertSame('NET-FW-001', $assetLink->assetTag);
    }

    /**
     * @return array{
     *     service: ProblemService,
     *     problems: array<int, Problem>,
     *     links: array<int, list<int>>,
     *     assetLinks: array<int, list<int>>,
     *     auditLogs: list<RecordAuditLogDto>,
     *     ticketComments: list<array{ticketId: int, body: string}>,
     *     resolvedTickets: list<int>
     * }
     */
    private function createMockEnvironment(): array
    {
        $pdo = new MockProblemPdo();
        $problems = [];
        $links = [];
        $assetLinks = [];
        $auditLogs = [];
        $ticketComments = [];
        $resolvedTickets = [];

        $problemRepo = new class($pdo, $problems) extends ProblemRepository {
            /** @param array<int, Problem> $problemsRef */
            public function __construct(PDO $pdo, private array &$problemsRef)
            {
                parent::__construct($pdo);
            }

            public function nextProblemNumber(DateTimeImmutable $date): string
            {
                return 'PRB#' . $date->format('Y-m-d') . '-0001';
            }

            public function insert(CreateProblemDto $dto, string $problemNumber, DateTimeImmutable $now): int
            {
                $id = count($this->problemsRef) + 1;
                $this->problemsRef[$id] = new Problem(
                    id:                    $id,
                    problemNumber:         $problemNumber,
                    serviceCenterId:       $dto->serviceCenterId,
                    title:                 $dto->title,
                    description:           $dto->description,
                    status:                ProblemStatus::DRAFT,
                    priority:              $dto->priority,
                    assignedUserId:        $dto->assignedUserId,
                    rootCause:             $dto->rootCause,
                    fiveWhys:              null,
                    workaround:            $dto->workaround,
                    workaroundPublishedAt: null,
                    resolution:            null,
                    resolvedAt:            null,
                    closedAt:              null,
                    kedbArticleId:         null,
                    changeTicketId:        null,
                    createdByUserId:       $dto->createdByUserId,
                    createdAt:             $now,
                    updatedAt:             $now,
                );
                return $id;
            }

            public function update(int $id, array $fields, DateTimeImmutable $now): bool
            {
                if (!isset($this->problemsRef[$id])) {
                    return false;
                }
                $cur = $this->problemsRef[$id];

                $status = isset($fields['status']) ? ProblemStatus::from($fields['status']) : $cur->status;
                $priority = isset($fields['priority']) ? Priority::from($fields['priority']) : $cur->priority;
                $rootCause = array_key_exists('root_cause', $fields) ? $fields['root_cause'] : $cur->rootCause;
                $workaround = array_key_exists('workaround', $fields) ? $fields['workaround'] : $cur->workaround;
                $workaroundPublishedAt = array_key_exists('workaround_published_at', $fields)
                    ? ($fields['workaround_published_at'] !== null ? new DateTimeImmutable($fields['workaround_published_at']) : null)
                    : $cur->workaroundPublishedAt;
                $resolution = array_key_exists('resolution', $fields) ? $fields['resolution'] : $cur->resolution;
                $resolvedAt = array_key_exists('resolved_at', $fields)
                    ? ($fields['resolved_at'] !== null ? new DateTimeImmutable($fields['resolved_at']) : null)
                    : $cur->resolvedAt;
                $closedAt = array_key_exists('closed_at', $fields)
                    ? ($fields['closed_at'] !== null ? new DateTimeImmutable($fields['closed_at']) : null)
                    : $cur->closedAt;
                $kedbArticleId = array_key_exists('kedb_article_id', $fields) ? $fields['kedb_article_id'] : $cur->kedbArticleId;
                $changeTicketId = array_key_exists('change_ticket_id', $fields) ? $fields['change_ticket_id'] : $cur->changeTicketId;

                $fiveWhys = $cur->fiveWhys;
                if (array_key_exists('five_whys', $fields)) {
                    $fiveWhys = is_string($fields['five_whys']) ? json_decode($fields['five_whys'], true) : $fields['five_whys'];
                }

                $this->problemsRef[$id] = new Problem(
                    id:                    $id,
                    problemNumber:         $cur->problemNumber,
                    serviceCenterId:       $cur->serviceCenterId,
                    title:                 $fields['title'] ?? $cur->title,
                    description:           $fields['description'] ?? $cur->description,
                    status:                $status,
                    priority:              $priority,
                    assignedUserId:        array_key_exists('assigned_user_id', $fields) ? $fields['assigned_user_id'] : $cur->assignedUserId,
                    rootCause:             $rootCause,
                    fiveWhys:              $fiveWhys,
                    workaround:            $workaround,
                    workaroundPublishedAt: $workaroundPublishedAt,
                    resolution:            $resolution,
                    resolvedAt:            $resolvedAt,
                    closedAt:              $closedAt,
                    kedbArticleId:         $kedbArticleId,
                    changeTicketId:        $changeTicketId,
                    createdByUserId:       $cur->createdByUserId,
                    createdAt:             $cur->createdAt,
                    updatedAt:             $now,
                );
                return true;
            }

            public function findById(int $id): ?Problem
            {
                return $this->problemsRef[$id] ?? null;
            }

            public function delete(int $id): bool
            {
                unset($this->problemsRef[$id]);
                return true;
            }
        };

        $linkRepo = new class($pdo, $links, $assetLinks, $problems) extends ProblemLinkRepository {
            /**
             * @param array<int, list<int>> $linksRef
             * @param array<int, list<int>> $assetLinksRef
             * @param array<int, Problem> $problemsRef
             */
            public function __construct(
                PDO $pdo,
                private array &$linksRef,
                private array &$assetLinksRef,
                private array &$problemsRef
            ) {
                parent::__construct($pdo);
            }

            public function linkIncident(int $problemId, int $incidentId, int $userId, DateTimeImmutable $now): bool
            {
                $this->linksRef[$problemId][] = $incidentId;
                $this->linksRef[$problemId] = array_values(array_unique($this->linksRef[$problemId]));
                return true;
            }

            public function unlinkIncident(int $problemId, int $incidentId): bool
            {
                if (isset($this->linksRef[$problemId])) {
                    $this->linksRef[$problemId] = array_values(array_filter(
                        $this->linksRef[$problemId],
                        static fn(int $id) => $id !== $incidentId
                    ));
                }
                return true;
            }

            public function resolveLinkedIncidents(int $problemId, string $resolution, DateTimeImmutable $now, ?array $onlyTicketIds = null): int
            {
                return count($this->linksRef[$problemId] ?? []);
            }

            public function getLinkedIncidents(int $problemId, ?array $allowedServiceCenterIds = null): array
            {
                $incIds = $this->linksRef[$problemId] ?? [];
                $res = [];
                foreach ($incIds as $idx => $incId) {
                    $res[] = new ProblemIncidentLink(
                        id:              $idx + 1,
                        problemId:       $problemId,
                        incidentId:      $incId,
                        linkedByUserId:  1,
                        createdAt:       new DateTimeImmutable('2026-10-29 09:00:00'),
                        ticketNumber:    'INC#2026-10-29-' . sprintf('%04d', $incId),
                        ticketTitle:     'Incident #' . $incId,
                        ticketStatus:    TicketStatus::IN_PROGRESS,
                        ticketPriority:  Priority::P2_HIGH,
                    );
                }
                return $res;
            }

            public function getLinkedProblemForIncident(int $incidentId): ?Problem
            {
                foreach ($this->linksRef as $probId => $incIds) {
                    if (in_array($incidentId, $incIds, true)) {
                        return $this->problemsRef[$probId] ?? null;
                    }
                }
                return null;
            }

            public function linkAsset(int $problemId, int $ciItemId, DateTimeImmutable $now): bool
            {
                $this->assetLinksRef[$problemId][] = $ciItemId;
                $this->assetLinksRef[$problemId] = array_values(array_unique($this->assetLinksRef[$problemId]));
                return true;
            }

            public function unlinkAsset(int $problemId, int $ciItemId): bool
            {
                if (isset($this->assetLinksRef[$problemId])) {
                    $this->assetLinksRef[$problemId] = array_values(array_filter(
                        $this->assetLinksRef[$problemId],
                        static fn(int $id) => $id !== $ciItemId
                    ));
                }
                return true;
            }

            public function getLinkedAssets(int $problemId): array
            {
                $ciIds = $this->assetLinksRef[$problemId] ?? [];
                $res = [];
                foreach ($ciIds as $idx => $ciId) {
                    $res[] = new ProblemAssetLink(
                        id:        $idx + 1,
                        problemId: $problemId,
                        ciItemId:  $ciId,
                        createdAt: new DateTimeImmutable('2026-10-29 09:00:00'),
                        ciName:    'Server-' . $ciId,
                    );
                }
                return $res;
            }
        };

        $auditRepo = new class($auditLogs) extends AuditLogRepository {
            /** @param list<RecordAuditLogDto> $auditLogsRef */
            public function __construct(private array &$auditLogsRef) {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int
            {
                $this->auditLogsRef[] = $dto;
                return count($this->auditLogsRef);
            }
        };

        $ticketRepo = new class($pdo, $ticketComments) extends TicketRepository {
            /** @param list<array{ticketId: int, body: string}> $commentsRef */
            public function __construct(PDO $pdo, private array &$commentsRef)
            {
                parent::__construct($pdo);
            }

            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int
            {
                $this->commentsRef[] = ['ticketId' => $ticketId, 'body' => $body];
                return count($this->commentsRef);
            }
        };

        $cmdbRepo = new class($pdo) extends CmdbRepository {
            public int $nextKedbId = 10;
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function findAllKnownErrors(?KedbStatus $status = null): array { return []; }
            public function insertKnownError(string $kedbNumber, ?int $problemTicketId, string $title, string $rootCause, string $workaround, KedbStatus $status, int $createdBy): int {
                return ++$this->nextKedbId;
            }
        };

        $service = new ProblemService(
            pdo:                   $pdo,
            problemRepository:     $problemRepo,
            problemLinkRepository: $linkRepo,
            auditLogRepository:    $auditRepo,
            ticketRepository:      $ticketRepo,
            cmdbRepository:        $cmdbRepo,
            cmdbService:           null,
            clock:                 $this->clock,
        );

        return [
            'service'         => $service,
            'problems'        => &$problems,
            'links'           => &$links,
            'assetLinks'      => &$assetLinks,
            'auditLogs'       => &$auditLogs,
            'ticketComments'  => &$ticketComments,
            'resolvedTickets' => &$resolvedTickets,
        ];
    }

    public function testCreateProblemValidationAndSuccess(): void
    {
        $env = $this->createMockEnvironment();
        $service = $env['service'];

        // Title validation
        try {
            $service->createProblem(new CreateProblemDto(
                serviceCenterId: 1,
                title: 'No',
                description: 'Valid description text',
                priority: Priority::P3_MEDIUM,
                assignedUserId: null,
                createdByUserId: 1,
            ));
            $this->assertTrue(false, 'Should throw ValidationException for short title');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'mindestens 3 Zeichen'));
        }

        // Description validation
        try {
            $service->createProblem(new CreateProblemDto(
                serviceCenterId: 1,
                title: 'Valid Problem Title',
                description: 'Kurz',
                priority: Priority::P3_MEDIUM,
                assignedUserId: null,
                createdByUserId: 1,
            ));
            $this->assertTrue(false, 'Should throw ValidationException for short description');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'mindestens 5 Zeichen'));
        }

        // Successful creation
        $dto = new CreateProblemDto(
            serviceCenterId: 1,
            title:           'Wiederkehrende VPN-Abbrüche',
            description:     'Seit dem Upgrade auf Version 12.4 brechen IPsec-Tunnel nach 60 Minuten ab.',
            priority:        Priority::P2_HIGH,
            assignedUserId:  2,
            createdByUserId: 1,
            incidentIds:     [10, 11],
            ciItemIds:       [5],
        );

        $problem = $service->createProblem($dto, '127.0.0.1', 'PHPUnit');
        $this->assertSame(1, $problem->id);
        $this->assertSame('PRB#2026-10-29-0001', $problem->problemNumber);
        $this->assertSame(ProblemStatus::DRAFT, $problem->status);
        $this->assertSame(Priority::P2_HIGH, $problem->priority);

        // Check linked incidents & assets
        $this->assertSame([10, 11], $env['links'][1]);
        $this->assertSame([5], $env['assetLinks'][1]);

        // Check audit log
        $lastLog = end($env['auditLogs']);
        $this->assertSame('problem_created', $lastLog->action);
        $this->assertSame('problem', $lastLog->entityType);
    }

    public function testUpdateProblemRcaAndFiveWhysPreservation(): void
    {
        $env = $this->createMockEnvironment();
        $service = $env['service'];

        $problem = $service->createProblem(new CreateProblemDto(
            serviceCenterId: 1,
            title:           'Datenbank Deadlocks',
            description:     'Transaktionen blockieren sich gegenseitig im Warenkorb.',
            priority:        Priority::P1_CRITICAL,
            assignedUserId:  null,
            createdByUserId: 1,
        ));

        $whys = [
            'Warum 1: Warenkorb lädt nicht.',
            'Warum 2: Tabelle orders ist exklusiv gesperrt.',
            'Warum 3: Fehlender Index auf payment_status.',
            'Warum 4: Migration wurde beim Release ausgelassen.',
            'Warum 5: DDL-Prüfung in der Pipeline war deaktiviert.',
        ];

        $updated = $service->updateRca(new UpdateProblemRcaDto(
            problemId: $problem->id,
            rootCause: 'Fehlender Index auf orders.payment_status führt zu Table Locks.',
            fiveWhys:  $whys,
        ), 1);

        $this->assertSame('Fehlender Index auf orders.payment_status führt zu Table Locks.', $updated->rootCause);
        $this->assertSame($whys, $updated->fiveWhys);

        $lastLog = end($env['auditLogs']);
        $this->assertSame('problem_rca_updated', $lastLog->action);
    }

    public function testWorkaroundBroadcastingToLinkedIncidents(): void
    {
        $env = $this->createMockEnvironment();
        $service = $env['service'];

        $problem = $service->createProblem(new CreateProblemDto(
            serviceCenterId: 1,
            title:           'Drucker-Warteschlange hängt',
            description:     'Spooler blockiert bei großen PDF-Dateien.',
            priority:        Priority::P3_MEDIUM,
            assignedUserId:  2,
            createdByUserId: 1,
            incidentIds:     [201, 202, 203],
        ));

        $broadcastDto = new PublishWorkaroundDto(
            problemId:       $problem->id,
            workaround:      'Dienst "Druckwarteschlange" in services.msc neu starten.',
            notifyIncidents: true,
            actorUserId:     1,
        );

        $updated = $service->publishWorkaround($broadcastDto);
        $this->assertSame(ProblemStatus::WORKAROUND_FOUND, $updated->status);
        $this->assertSame('Dienst "Druckwarteschlange" in services.msc neu starten.', $updated->workaround);

        // Verify comments were broadcasted to all 3 linked incidents
        $this->assertSame(3, count($env['ticketComments']));
        foreach ($env['ticketComments'] as $comment) {
            $this->assertTrue(str_contains($comment['body'], 'Workaround zu Problem PRB#2026-10-29-0001'));
            $this->assertTrue(str_contains($comment['body'], 'Dienst "Druckwarteschlange" in services.msc neu starten.'));
        }

        // Verify audit log
        $publishedLogFound = false;
        foreach ($env['auditLogs'] as $log) {
            if ($log->action === 'problem_workaround_published') {
                $publishedLogFound = true;
                break;
            }
        }
        $this->assertTrue($publishedLogFound);
    }

    public function testResolveProblemAndCloseLinkedIncidents(): void
    {
        $env = $this->createMockEnvironment();
        $service = $env['service'];

        $problem = $service->createProblem(new CreateProblemDto(
            serviceCenterId: 1,
            title:           'Mailserver Speicher voll',
            description:     'Log-Partition ist zu 100% belegt.',
            priority:        Priority::P1_CRITICAL,
            assignedUserId:  1,
            createdByUserId: 1,
            incidentIds:     [301, 302],
        ));

        $resolveDto = new ResolveProblemDto(
            problemId:            $problem->id,
            resolution:           'Alte Logfiles archiviert und logrotate-Regel korrigiert.',
            closeLinkedIncidents: true,
            actorUserId:          1,
        );

        $resolved = $service->resolveProblem($resolveDto);
        $this->assertSame(ProblemStatus::RESOLVED, $resolved->status);
        $this->assertSame('Alte Logfiles archiviert und logrotate-Regel korrigiert.', $resolved->resolution);
        $this->assertTrue($resolved->resolvedAt !== null);

        // Verify comments on resolved incidents
        $this->assertSame(2, count($env['ticketComments']));
        $this->assertTrue(str_contains($env['ticketComments'][0]['body'], 'Behoben durch Problem PRB#2026-10-29-0001'));
    }

    public function testCloseProblem(): void
    {
        $env = $this->createMockEnvironment();
        $service = $env['service'];

        $problem = $service->createProblem(new CreateProblemDto(
            serviceCenterId: 1,
            title:           'Problem zum Schließen',
            description:     'Testbeschreibung für Statuswechsel auf geschlossen.',
            priority:        Priority::P4_LOW,
            assignedUserId:  null,
            createdByUserId: 1,
        ));

        $closed = $service->closeProblem($problem->id, 1, 'Formal abgeschlossen nach Review');
        $this->assertSame(ProblemStatus::CLOSED, $closed->status);
        $this->assertTrue($closed->closedAt !== null);

        $lastLog = end($env['auditLogs']);
        $this->assertSame('problem_status_changed', $lastLog->action);
    }

    public function testLinkAndUnlinkIncidentAndAsset(): void
    {
        $env = $this->createMockEnvironment();
        $service = $env['service'];

        $problem = $service->createProblem(new CreateProblemDto(
            serviceCenterId: 1,
            title:           'Problem mit Verknüpfungen',
            description:     'Test zum dynamischen Hinzufügen und Trennen.',
            priority:        Priority::P3_MEDIUM,
            assignedUserId:  null,
            createdByUserId: 1,
        ));

        // Link incident
        $service->linkIncident(new LinkIncidentDto($problem->id, 999, 1));
        $this->assertSame([999], $env['links'][$problem->id]);

        // Unlink incident
        $service->unlinkIncident(new UnlinkIncidentDto($problem->id, 999, 1));
        $this->assertSame([], $env['links'][$problem->id]);

        // Link asset
        $service->linkAsset($problem->id, 50, 1);
        $this->assertSame([50], $env['assetLinks'][$problem->id]);

        // Unlink asset
        $service->unlinkAsset($problem->id, 50, 1);
        $this->assertSame([], $env['assetLinks'][$problem->id]);
    }

    public function testPublishToKedb(): void
    {
        $env = $this->createMockEnvironment();
        $service = $env['service'];

        $problem = $service->createProblem(new CreateProblemDto(
            serviceCenterId: 1,
            title:           'Bekannter Bug in Exchange Connector',
            description:     'Synchronisation stoppt alle 24 Stunden.',
            priority:        Priority::P2_HIGH,
            assignedUserId:  1,
            createdByUserId: 1,
        ));

        $service->updateRca(new UpdateProblemRcaDto(
            problemId:  $problem->id,
            rootCause:  'Token-Ablauf nach 24h ohne Auto-Refresh.',
            workaround: 'Dienst um 03:00 Uhr nachts per Cronjob neustarten.',
        ), 1);

        $kedbId = $service->publishToKedb($problem->id, 1);
        $this->assertTrue($kedbId > 0);

        $reloaded = $service->getProblemById($problem->id);
        $this->assertSame(ProblemStatus::KNOWN_ERROR, $reloaded->status);
        $this->assertSame($kedbId, $reloaded->kedbArticleId);
    }

    public function testDeleteProblem(): void
    {
        $env = $this->createMockEnvironment();
        $service = $env['service'];

        $problem = $service->createProblem(new CreateProblemDto(
            serviceCenterId: 1,
            title:           'Problem zum Löschen',
            description:     'Wird gleich wieder gelöscht.',
            priority:        Priority::P4_LOW,
            assignedUserId:  null,
            createdByUserId: 1,
        ));

        $service->deleteProblem($problem->id, 1);
        $this->assertSame(null, $service->getProblemById($problem->id));

        $lastLog = end($env['auditLogs']);
        $this->assertSame('problem_deleted', $lastLog->action);
    }

    public function testProblemLinkRepositoryQueriesConfigurationItems(): void
    {
        $mockPdo = new MockProblemPdo();
        $repo = new ProblemLinkRepository($mockPdo);
        $assets = $repo->getLinkedAssets(42);

        $this->assertTrue(count($mockPdo->preparedQueries) > 0, 'Query must be prepared');
        $query = end($mockPdo->preparedQueries);
        $this->assertFalse(str_contains($query, 'cmdb_items'), 'cmdb_items table must not be queried');
        $this->assertTrue(str_contains($query, 'configuration_items'), 'configuration_items must be joined');
        $this->assertSame([], $assets);

        $incidents = $repo->getLinkedIncidents(42);
        $incidentQuery = end($mockPdo->preparedQueries);
        $this->assertFalse(str_contains($incidentQuery, 'requester_user_id'), 'requester_user_id column must not be queried');
        $this->assertTrue(str_contains($incidentQuery, 't.requester_id'), 't.requester_id must be joined');
        $this->assertSame([], $incidents);
    }

    public function testFindOpenProblemsForLinkingFiltersPrioritizesAndIsolates(): void
    {
        $seedRows = [
            ['id' => 10, 'problem_number' => 'PRB#2026-12-28-0001', 'service_center_id' => 1, 'service_center_name' => 'IT-Infrastruktur', 'title' => 'Entwurf im eigenen Center', 'description' => 'Beschreibung', 'status' => 'draft', 'priority' => 'p2_high', 'created_by_user_id' => 1, 'created_at' => '2026-12-28 08:00:00', 'updated_at' => '2026-12-28 08:00:00'],
            ['id' => 11, 'problem_number' => 'PRB#2026-12-28-0002', 'service_center_id' => 2, 'service_center_name' => 'ERP-Betrieb', 'title' => 'ERP Untersuchung alt', 'description' => 'Beschreibung', 'status' => 'under_investigation', 'priority' => 'p2_high', 'created_by_user_id' => 1, 'created_at' => '2026-12-28 08:00:00', 'updated_at' => '2026-12-28 08:00:00'],
            ['id' => 12, 'problem_number' => 'PRB#2026-12-28-0003', 'service_center_id' => 1, 'service_center_name' => 'IT-Infrastruktur', 'title' => 'Workaround im eigenen Center', 'description' => 'Beschreibung', 'status' => 'workaround_found', 'priority' => 'p2_high', 'created_by_user_id' => 1, 'created_at' => '2026-12-28 08:00:00', 'updated_at' => '2026-12-28 08:00:00'],
            ['id' => 13, 'problem_number' => 'PRB#2026-12-28-0004', 'service_center_id' => 2, 'service_center_name' => 'ERP-Betrieb', 'title' => 'ERP Bekannter Fehler neu', 'description' => 'Beschreibung', 'status' => 'known_error', 'priority' => 'p2_high', 'created_by_user_id' => 1, 'created_at' => '2026-12-28 08:00:00', 'updated_at' => '2026-12-28 08:00:00'],
            ['id' => 14, 'problem_number' => 'PRB#2026-12-28-0005', 'service_center_id' => 1, 'service_center_name' => 'IT-Infrastruktur', 'title' => 'Bereits gelöstes Problem', 'description' => 'Beschreibung', 'status' => 'resolved', 'priority' => 'p2_high', 'created_by_user_id' => 1, 'created_at' => '2026-12-28 08:00:00', 'updated_at' => '2026-12-28 08:00:00'],
            ['id' => 15, 'problem_number' => 'PRB#2026-12-28-0006', 'service_center_id' => 1, 'service_center_name' => 'IT-Infrastruktur', 'title' => 'Bereits geschlossenes Problem', 'description' => 'Beschreibung', 'status' => 'closed', 'priority' => 'p2_high', 'created_by_user_id' => 1, 'created_at' => '2026-12-28 08:00:00', 'updated_at' => '2026-12-28 08:00:00'],
            ['id' => 16, 'problem_number' => 'PRB#2026-12-28-0007', 'service_center_id' => 3, 'service_center_name' => 'Vertrauliche Sicherheit', 'title' => 'Vertrauliches Sicherheitsproblem', 'description' => 'Beschreibung', 'status' => 'under_investigation', 'priority' => 'p1_critical', 'created_by_user_id' => 1, 'created_at' => '2026-12-28 08:00:00', 'updated_at' => '2026-12-28 08:00:00'],
        ];

        $capturedLog = new \stdClass();
        $capturedLog->queries = [];

        $capturingPdo = new class($seedRows, $capturedLog) extends PDO {
            /**
             * @param list<array<string, mixed>> $rows
             */
            public function __construct(
                private array $rows,
                private \stdClass $log,
            ) {}

            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                return new class($query, $this->rows, $this->log) extends \PDOStatement {
                    /** @var list<array<string, mixed>> */
                    private array $resultRows = [];
                    private int $cursor = 0;

                    /**
                     * @param list<array<string, mixed>> $seedRows
                     */
                    public function __construct(
                        private string $sql,
                        private array $seedRows,
                        private \stdClass $log,
                    ) {}

                    public function execute(?array $params = null): bool
                    {
                        $bound = $params ?? [];
                        $this->log->queries[] = ['sql' => $this->sql, 'params' => $bound];

                        $filtered = $this->seedRows;
                        if (str_contains($this->sql, "NOT IN ('resolved', 'closed')")) {
                            $filtered = array_values(array_filter(
                                $filtered,
                                static fn(array $r): bool => !in_array($r['status'], ['resolved', 'closed'], true)
                            ));
                        }

                        $allowedCenters = [];
                        foreach ($bound as $k => $v) {
                            if (str_starts_with((string) $k, ':asc_')) {
                                $allowedCenters[] = (int) $v;
                            }
                        }
                        if ($allowedCenters !== []) {
                            $filtered = array_values(array_filter(
                                $filtered,
                                static fn(array $r): bool => in_array((int) $r['service_center_id'], $allowedCenters, true)
                            ));
                        }

                        $preferredSc = isset($bound[':preferred_sc_id']) ? (int) $bound[':preferred_sc_id'] : null;
                        usort($filtered, static function (array $a, array $b) use ($preferredSc): int {
                            if ($preferredSc !== null) {
                                $aPref = ((int) $a['service_center_id'] === $preferredSc) ? 0 : 1;
                                $bPref = ((int) $b['service_center_id'] === $preferredSc) ? 0 : 1;
                                if ($aPref !== $bPref) {
                                    return $aPref <=> $bPref;
                                }
                            }
                            return (int) $b['id'] <=> (int) $a['id'];
                        });

                        if (preg_match('/LIMIT\s+(\d+)/i', $this->sql, $m)) {
                            $filtered = array_slice($filtered, 0, (int) $m[1]);
                        }

                        $this->resultRows = $filtered;
                        $this->cursor = 0;
                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        if (!isset($this->resultRows[$this->cursor])) {
                            return false;
                        }
                        return $this->resultRows[$this->cursor++];
                    }
                };
            }
        };

        $repo = new ProblemRepository($capturingPdo);
        $service = new ProblemService(
            pdo:                   $capturingPdo,
            problemRepository:     $repo,
            problemLinkRepository: new ProblemLinkRepository($capturingPdo),
            auditLogRepository:    new AuditLogRepository($capturingPdo),
            clock:                 $this->clock,
        );

        // 1. Eingeschränkter Benutzer (SC 1 & 2), Ticket in SC 1:
        //    - Nur offene Status (draft, under_investigation, workaround_found, known_error)
        //    - resolved (14), closed (15) und vertrauliches SC 3 (16) ausgeschlossen
        //    - SC 1 zuerst (id DESC: 12, 10), dann SC 2 (id DESC: 13, 11)
        $forSc1 = $service->listOpenProblemsForLinking(
            preferredServiceCenterId: 1,
            allowedServiceCenterIds:  [1, 2],
            limit:                    200,
        );
        $this->assertSame([12, 10, 13, 11], array_map(static fn(Problem $p): int => $p->id, $forSc1), 'SC 1 priorisiert, dann SC 2, jeweils neueste zuerst, ohne resolved/closed/vertraulich');
        $this->assertSame('IT-Infrastruktur', $forSc1[0]->serviceCenterName, 'Service-Center-Name wird mitgeladen');
        $this->assertSame('ERP-Betrieb', $forSc1[2]->serviceCenterName, 'Fremdes Service-Center-Label wird mitgeladen');

        $q1 = end($capturedLog->queries);
        $this->assertTrue(str_contains($q1['sql'], "p.`status` NOT IN ('resolved', 'closed')"), 'SQL filtert gelöste und geschlossene Probleme aus');
        $this->assertTrue(str_contains($q1['sql'], 'p.`service_center_id` IN (:asc_0, :asc_1)'), 'SQL bindet erlaubte Service-Center als einzelne benannte Parameter');
        $this->assertTrue(str_contains($q1['sql'], 'CASE WHEN p.`service_center_id` = :preferred_sc_id THEN 0 ELSE 1 END ASC, p.`id` DESC'), 'SQL priorisiert bevorzugtes Service-Center via ANSI CASE WHEN');
        $this->assertTrue(str_contains($q1['sql'], 'LIMIT 200'), 'SQL nutzt Standard-Limit 200');
        $this->assertSame([':asc_0' => 1, ':asc_1' => 2, ':preferred_sc_id' => 1], $q1['params'], 'Exakte PDO-Parameter ohne Duplikate');

        // 2. Limit schneidet eigene SC-Probleme NICHT ab, obwohl SC 2 höhere ID (13) hat
        $limited = $repo->findOpenProblemsForLinking(
            preferredServiceCenterId: 1,
            allowedServiceCenterIds:  [1, 2],
            limit:                    2,
        );
        $this->assertSame([12, 10], array_map(static fn(Problem $p): int => $p->id, $limited), 'Eigenes SC wird vor dem LIMIT priorisiert');

        // 3. Fail-Closed bei leerer Allowlist (führt gar keine DB-Abfrage aus)
        $countBefore = count($capturedLog->queries);
        $emptyAllowed = $repo->findOpenProblemsForLinking(
            preferredServiceCenterId: 1,
            allowedServiceCenterIds:  [],
            limit:                    200,
        );
        $this->assertSame([], $emptyAllowed, 'Leere Allowlist liefert Fail-Closed leere Liste');
        $this->assertSame($countBefore, count($capturedLog->queries), 'Fail-Closed bricht vor DB-Abfrage ab');

        // 4. Globaler Admin (null Allowlist), Ticket in SC 2 -> SC 2 zuerst, danach übrige inkl. SC 3 neueste zuerst
        $forAdminSc2 = $repo->findOpenProblemsForLinking(
            preferredServiceCenterId: 2,
            allowedServiceCenterIds:  null,
            limit:                    200,
        );
        $this->assertSame([13, 11, 16, 12, 10], array_map(static fn(Problem $p): int => $p->id, $forAdminSc2), 'Admin sieht alle offenen Probleme mit SC 2 priorisiert');
        $qAdmin = end($capturedLog->queries);
        $this->assertFalse(str_contains($qAdmin['sql'], ':asc_0'), 'Admin-Query enthält keine SC-Restriktion');
        $this->assertSame([':preferred_sc_id' => 2], $qAdmin['params'], 'Admin-Query bindet nur :preferred_sc_id');

        // 5. Limit-Clamping (0 -> 1, 9999 -> 500) & Fallback ohne bevorzugtes SC
        $repo->findOpenProblemsForLinking(preferredServiceCenterId: null, allowedServiceCenterIds: null, limit: 9999);
        $qClampedMax = end($capturedLog->queries);
        $this->assertTrue(str_contains($qClampedMax['sql'], 'LIMIT 500'), 'Maximales Limit wird auf 500 geclampt');
        $this->assertFalse(str_contains($qClampedMax['sql'], 'CASE WHEN'), 'Ohne bevorzugtes SC entfällt CASE WHEN');
        $this->assertSame([], $qClampedMax['params'], 'Ohne bevorzugtes SC und Allowlist keine unnötigen Parameter');

        $repo->findOpenProblemsForLinking(preferredServiceCenterId: 0, allowedServiceCenterIds: null, limit: 0);
        $qClampedMin = end($capturedLog->queries);
        $this->assertTrue(str_contains($qClampedMin['sql'], 'LIMIT 1'), 'Minimales Limit wird auf 1 geclampt');

        // 6. Multi-DBMS-SQL-Normalisierung prüfen (MySQL, PostgreSQL, MS SQL Server, SQLite)
        $rawSql = $q1['sql'];
        $pgSql = \App\Core\QueryNormalizer::normalize($rawSql, 'pgsql');
        $this->assertFalse(str_contains($pgSql, '`'), 'PostgreSQL-SQL enthält keine Backticks');
        $this->assertTrue(str_contains($pgSql, 'LIMIT 200'), 'PostgreSQL-SQL behält LIMIT');

        $msSql = \App\Core\QueryNormalizer::normalize($rawSql, 'sqlsrv');
        $this->assertFalse(str_contains($msSql, '`'), 'SQLSRV-SQL enthält keine Backticks');
        $this->assertTrue(str_contains($msSql, 'OFFSET 0 ROWS FETCH NEXT 200 ROWS ONLY'), 'SQLSRV-SQL wandelt LIMIT mit ORDER BY in OFFSET/FETCH um');

        $sqliteSql = \App\Core\QueryNormalizer::normalize($rawSql, 'sqlite');
        $this->assertTrue(str_contains($sqliteSql, 'LIMIT 200'), 'SQLite-SQL behält LIMIT');
    }

    public function testTicketShowViewUsesOpenProblemDropdownAndBackwardsCompat(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $showView = (string) file_get_contents($rootDir . '/views/tickets/show.php');
        $controllerSrc = (string) file_get_contents($rootDir . '/app/Controllers/TicketController.php');

        // View nutzt durchsuchbare Dropdowns statt Freitextfeld für Problem-Verknüpfung (Incident & SRQ-Umklassifizierung)
        $this->assertFalse(str_contains($showView, 'name="problem_number"'), 'views/tickets/show.php enthält kein manuelles problem_number-Textfeld mehr');
        $this->assertTrue(str_contains($showView, '<select id="ticket-link-problem-id" name="problem_id" class="form-control form-control-sm" data-searchable="true" required>'), 'Incident-Seitenleiste nutzt durchsuchbares Problem-Dropdown');
        $this->assertTrue(str_contains($showView, '<select id="reclass-prb-id" name="problem_id" class="form-control form-control-sm" data-searchable="true" required>'), 'SRQ-Umklassifizierung nutzt durchsuchbares Problem-Dropdown');
        $this->assertTrue(substr_count($showView, 'tickets.show.problem_link_none_open') >= 2, 'Leerzustandshinweis ist an beiden Stellen vorhanden');
        $this->assertTrue(str_contains($showView, '$isProblemModuleEnabled && $canViewProblemSection && $canLinkProblemAction'), 'SRQ-Umklassifizierung verlangt konsistent problem.view und problem.link_incident');

        // Controller lädt offene Probleme mit SC-Priorisierung & Limit 200 und bleibt rückwärtskompatibel für problem_id + problem_number
        $this->assertTrue(str_contains($controllerSrc, 'listOpenProblemsForLinking('), 'TicketController lädt offene Probleme über ProblemService');
        $this->assertTrue(str_contains($controllerSrc, "'availableOpenProblems'"), 'TicketController übergibt availableOpenProblems an View');
        $this->assertTrue(str_contains($controllerSrc, "\$request->input('problem_id', '')"), 'TicketController verarbeitet problem_id aus Dropdown');
        $this->assertTrue(str_contains($controllerSrc, "\$request->input('problem_number', '')"), 'TicketController bleibt rückwärtskompatibel für problem_number');
    }
}
