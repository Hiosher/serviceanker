<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CertificationScheduleSettingsDto;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCertificationScheduleDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignTriggerSource;
use App\Enums\IrmCampaignType;
use App\Enums\IrmCertificationInterval;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmScheduleComplianceStatus;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmCertificationSchedule;
use App\Models\IrmTargetSystemSnapshot;
use App\Models\IrmUserEntitlement;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmCertificationScheduleRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\DatabaseMigrationService;
use App\Services\IrmCertificationScheduleService;
use App\Services\IrmLifecycleService;
use App\Services\IrmService;
use App\Services\IrmTargetSystemService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Umfassende Unit- & Integrationstests für F-105:
 * IRM-Rezertifizierungs-Turnus an Anwendungen / CIs, Hybrid-Automatik,
 * Stichtags-Mathematik ohne Drift, Fail-Closed Prüfer-Auflösung,
 * Mail-Queue-Deduplizierung, RBAC, Revisionssicherheit & Multi-DBMS-Portabilität.
 */
final class IrmCertificationScheduleTest
{
    private string $rootDir;
    private int $assertions = 0;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testIntervalCalendarMathAndDueDateAdvancement();
        $this->testRepositorySqlPortabilityInvariants();
        $this->testGlobalSettingsPersistenceAndAudit();
        $this->testRbacMandatoryReasonAndAuditOnSaveSchedule();
        $this->testFailClosedReviewerResolutionChain();
        $this->testHybridCronAutomationAndMailDeduplication();
        $this->testCampaignCompletionAdvancesScheduleWithoutDrift();
        $this->testQuickStartAndOverviewComplianceEvaluation();
        $this->testMultiDbmsMigrationsRoutesViewsAndTransferOrder();

        echo "✅ [OK] IrmCertificationScheduleTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertEquals(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion failed (%s): expected %s, got %s",
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function makeClock(string $utcTimestamp): ClockInterface
    {
        $dt = new DateTimeImmutable($utcTimestamp, new DateTimeZone('UTC'));
        return new class($dt) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
    }

    /**
     * Erzeugt einen In-Memory-PDO-Fake für `system_settings`, `mail_queue`, `user_deputies`
     * und Query-Inspektion ohne externe PDO-Treiber.
     */
    private function createInMemoryPdo(): object
    {
        return new class extends PDO {
            public bool $inTx = false;
            /** @var array<string, string> */
            public array $settings = [];
            /** @var list<array<string, mixed>> */
            public array $mailQueue = [];
            /** @var list<array<string, mixed>> */
            public array $deputies = [];
            /** @var list<string> */
            public array $executedSql = [];
            public int $lastId = 0;

            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
            public function lastInsertId(?string $name = null): string { return (string) $this->lastId; }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->executedSql[] = $query;
                $pdo = $this;
                return new class($pdo, $query) extends PDOStatement {
                    /** @var array<int|string, mixed> */
                    private array $resultRows = [];
                    private mixed $scalarResult = false;
                    private int $cursor = 0;

                    public function __construct(private object $pdo, private string $sql) {}

                    public function execute(?array $params = null): bool
                    {
                        $params = $params ?? [];
                        $sql = $this->sql;
                        $this->resultRows = [];
                        $this->scalarResult = false;
                        $this->cursor = 0;

                        // system_settings SELECT IN
                        if (str_contains($sql, 'FROM `system_settings`') && str_contains($sql, 'setting_key` IN')) {
                            $wanted = array_values($params);
                            foreach ($this->pdo->settings as $k => $v) {
                                if (in_array($k, $wanted, true)) {
                                    $this->resultRows[] = [$k, $v];
                                }
                            }
                            return true;
                        }
                        if (str_contains($sql, 'SELECT COUNT(*) FROM `system_settings`')) {
                            $key = (string) ($params[':key'] ?? '');
                            $this->scalarResult = array_key_exists($key, $this->pdo->settings) ? 1 : 0;
                            return true;
                        }
                        if (str_contains($sql, 'UPDATE `system_settings`') || str_contains($sql, 'INSERT INTO `system_settings`')) {
                            $key = (string) ($params[':key'] ?? '');
                            $val = (string) ($params[':val'] ?? '');
                            $this->pdo->settings[$key] = $val;
                            return true;
                        }

                        // mail_queue
                        if (str_contains($sql, 'SELECT COUNT(*) FROM `mail_queue`')) {
                            $msgId = (string) ($params[':message_id_header'] ?? '');
                            $found = 0;
                            foreach ($this->pdo->mailQueue as $mail) {
                                if (($mail['message_id_header'] ?? '') === $msgId) {
                                    $found++;
                                }
                            }
                            $this->scalarResult = $found;
                            return true;
                        }
                        if (str_contains($sql, 'INSERT INTO `mail_queue`')) {
                            $this->pdo->lastId++;
                            $this->pdo->mailQueue[] = [
                                'id'                => $this->pdo->lastId,
                                'recipient_email'   => $params[':recipient_email'] ?? '',
                                'recipient_name'    => $params[':recipient_name'] ?? '',
                                'subject'           => $params[':subject'] ?? '',
                                'body_text'         => $params[':body_text'] ?? '',
                                'event_name'        => $params[':event_name'] ?? '',
                                'message_id_header' => $params[':message_id_header'] ?? '',
                            ];
                            return true;
                        }

                        // user_deputies (via UserDeputyRepository::findByUser)
                        if (str_contains($sql, 'FROM `user_deputies`') || str_contains($sql, 'FROM user_deputies')) {
                            $uid = (int) ($params[':user_id'] ?? $params[':uid'] ?? 0);
                            foreach ($this->pdo->deputies as $dep) {
                                if ((int) ($dep['user_id'] ?? 0) === $uid) {
                                    $this->resultRows[] = $dep;
                                }
                            }
                            return true;
                        }

                        return true;
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        return $this->scalarResult;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        if (!isset($this->resultRows[$this->cursor])) {
                            return false;
                        }
                        return $this->resultRows[$this->cursor++];
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        if ($mode === PDO::FETCH_KEY_PAIR) {
                            $map = [];
                            foreach ($this->resultRows as $row) {
                                $map[$row[0]] = $row[1];
                            }
                            return $map;
                        }
                        return $this->resultRows;
                    }
                };
            }
        };
    }

    /**
     * Erzeugt eine vollständige Test-Umgebung mit In-Memory-Repositories, Users, CIs, Berechtigungen & Audit-Log.
     *
     * @return array{
     *   pdo: object,
     *   service: IrmCertificationScheduleService,
     *   irmService: IrmService,
     *   lifecycle: IrmLifecycleService,
     *   auditLogs: object,
     *   schedRepo: object,
     *   irmRepo: object
     * }
     */
    private function buildHarness(string $utcNow): array
    {
        $now = new DateTimeImmutable($utcNow, new DateTimeZone('UTC'));
        $clock = $this->makeClock($utcNow);
        $pdo = $this->createInMemoryPdo();

        // Aktiver Stellvertreter: User 4 vertritt User 2
        $pdo->deputies = [[
            'id'                   => 1,
            'user_id'              => 2,
            'deputy_user_id'       => 4,
            'deputy_first_name'    => 'Dora',
            'deputy_last_name'     => 'Deputy',
            'deputy_username'      => 'deputy_user',
            'deputy_email'         => 'deputy@example.test',
            'principal_first_name' => 'Bernd',
            'principal_last_name'  => 'Owner',
            'principal_username'   => 'bo_user',
            'valid_from'           => '2026-01-01 00:00:00',
            'valid_until'          => '2026-12-31 23:59:59',
            'is_active'            => 1,
            'created_at'           => '2026-01-01 00:00:00',
            'updated_at'           => '2026-01-01 00:00:00',
        ]];

        $makeUser = static fn(
            int $id,
            int $roleId,
            UserRole $role,
            string $roleSlug,
            string $username,
            string $email,
            string $first,
            string $last,
            bool $active = true,
            ?string $locale = 'de',
        ): User => new User(
            id: $id, roleId: $roleId, role: $role, roleName: ucfirst($roleSlug), username: $username,
            email: $email, passwordHash: '', firstName: $first, lastName: $last, department: 'IT',
            phone: null, isActive: $active, isAnonymized: false, anonymizedAt: null,
            failedLoginAttempts: 0, lockedUntil: null, lastLoginAt: null,
            createdAt: $now, updatedAt: $now, locale: $locale, roleSlug: $roleSlug,
        );

        $users = [
            1 => $makeUser(1, 1, UserRole::ADMIN, 'admin', 'admin', 'admin@example.test', 'System', 'Admin', true, 'de'),
            2 => $makeUser(2, 2, UserRole::TEAMLEAD, 'teamlead', 'bo_user', 'bo@example.test', 'Bernd', 'Owner', true, 'de'),
            3 => $makeUser(3, 3, UserRole::AGENT, 'agent', 'am_user', 'am@example.test', 'Anna', 'Manager', true, 'de'),
            4 => $makeUser(4, 2, UserRole::TEAMLEAD, 'teamlead', 'deputy_user', 'deputy@example.test', 'Dora', 'Deputy', true, 'de'),
            5 => $makeUser(5, 3, UserRole::AGENT, 'agent', 'emp_user', 'emp@example.test', 'Emil', 'Mitarbeiter', true, 'de'),
            6 => $makeUser(6, 2, UserRole::TEAMLEAD, 'teamlead', 'inactive_rev', 'inactive@example.test', 'Ina', 'Inaktiv', false, 'de'),
            7 => $makeUser(7, 2, UserRole::TEAMLEAD, 'teamlead', 'explicit_rev', 'explicit@example.test', 'Eva', 'Pruefer', true, 'en'),
        ];

        $cis = [
            100 => new ConfigurationItem(
                id: 100, ciNumber: 'CI-ERP-01', name: 'SAP ERP', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL,
                ownerId: 2, ownerName: 'Bernd Owner', location: null, ipAddress: null, attributes: null,
                createdAt: $now, updatedAt: $now, businessOwnerPositionId: 10, accessManagerPositionId: 11,
            ),
            101 => new ConfigurationItem(
                id: 101, ciNumber: 'CI-CRM-02', name: 'CRM Cloud', type: CiType::CLOUD_SERVICE, status: CiStatus::OPERATIONAL,
                ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null,
                createdAt: $now, updatedAt: $now, businessOwnerPositionId: 12,
            ),
            102 => new ConfigurationItem(
                id: 102, ciNumber: 'CI-LEG-03', name: 'Legacy Archiv', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL,
                ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null,
                createdAt: $now, updatedAt: $now, businessOwnerId: 2,
            ),
            103 => new ConfigurationItem(
                id: 103, ciNumber: 'CI-OLD-04', name: 'Altsystem Ausgemustert', type: CiType::SOFTWARE, status: CiStatus::DECOMMISSIONED,
                ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null,
                createdAt: $now, updatedAt: $now, businessOwnerPositionId: 10, accessManagerPositionId: 11,
            ),
            104 => new ConfigurationItem(
                id: 104, ciNumber: 'CI-SOLIST-05', name: 'Finanzportal Soll-Ist', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL,
                ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null,
                createdAt: $now, updatedAt: $now, businessOwnerPositionId: 10, accessManagerPositionId: 11,
            ),
        ];

        $auditStore = new class($pdo) extends AuditLogRepository {
            /** @var list<RecordAuditLogDto> */
            public array $entries = [];
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->entries[] = $dto;
                return count($this->entries);
            }
        };
        $auditLogger = new AuditLoggerService($auditStore, $clock);

        $userRepo = new class($pdo, $users) extends UserRepository {
            /** @param array<int, User> $users */
            public function __construct(PDO $pdo, private array $users) { parent::__construct($pdo); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function findAll(): array { return array_values($this->users); }
            public function findAllActive(): array
            {
                return array_values(array_filter($this->users, static fn(User $u): bool => $u->isActive && !$u->isAnonymized));
            }
            public function findActiveUsersWithPermission(string $permissionSlug): array
            {
                if ($permissionSlug === 'irm.admin') {
                    return [$this->users[1]];
                }
                return [];
            }
            public function findPermissionSlugsByRoleId(int $roleId): array
            {
                return match ($roleId) {
                    1 => ['irm.admin', 'irm.entitlements.manage', 'irm.ci.manage_entitlements', 'irm.certification.review'],
                    2 => ['irm.ci.manage_entitlements', 'irm.certification.review'],
                    default => [],
                };
            }
        };

        $cmdbRepo = new class($pdo, $cis) extends CmdbRepository {
            /** @param array<int, ConfigurationItem> $cis */
            public function __construct(PDO $pdo, private array $cis) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->cis[$id] ?? null; }
            public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array { return array_values($this->cis); }
        };

        $irmRepo = new class($pdo, $cis, $users, $now) extends IrmRepository {
            /** @var array<int, IrmCertificationCampaign> */
            public array $campaigns = [];
            /** @var array<int, list<IrmCertificationItem>> */
            public array $items = [];
            private int $nextCampId = 1000;
            private int $nextItemId = 5000;

            /**
             * @param array<int, ConfigurationItem> $cis
             * @param array<int, User> $users
             */
            public function __construct(
                PDO $pdo,
                private array $cis,
                private array $users,
                private DateTimeImmutable $now,
            ) {
                parent::__construct($pdo);
            }

            public function findActiveUserEntitlementsByCi(int $ciId): array
            {
                if ($ciId === 100) {
                    return [new IrmUserEntitlement(
                        id: 300, userId: 5, entitlementId: 200, assignmentType: IrmAssignmentType::POSITION_BASED,
                        sourcePositionId: null, ticketId: null, status: IrmEntitlementStatus::ACTIVE,
                        validFrom: '2025-06-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
                        createdAt: $this->now, updatedAt: $this->now,
                    )];
                }
                if ($ciId === 104) {
                    return [new IrmUserEntitlement(
                        id: 301, userId: 5, entitlementId: 201, assignmentType: IrmAssignmentType::POSITION_BASED,
                        sourcePositionId: null, ticketId: null, status: IrmEntitlementStatus::ACTIVE,
                        validFrom: '2025-06-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
                        createdAt: $this->now, updatedAt: $this->now,
                    )];
                }
                return [];
            }

            public function insertCampaign(CreateCertificationCampaignDto $dto): int
            {
                $id = ++$this->nextCampId;
                $this->campaigns[$id] = new IrmCertificationCampaign(
                    id:               $id,
                    name:             $dto->name,
                    ciId:             $dto->ciId,
                    reviewerId:       $dto->reviewerId,
                    deadline:         $dto->deadline,
                    status:           IrmCampaignStatus::ACTIVE,
                    createdAt:        $this->now,
                    ciName:           $this->cis[$dto->ciId]->name ?? null,
                    reviewerName:     isset($this->users[$dto->reviewerId]) ? $this->users[$dto->reviewerId]->fullName() : null,
                    campaignType:     $dto->campaignType,
                    targetSnapshotId: $dto->targetSnapshotId,
                    triggerSource:    $dto->triggerSource,
                    scheduledDueDate: $dto->scheduledDueDate,
                    completedAt:      null,
                );
                $this->items[$id] = [];
                return $id;
            }

            public function insertCertificationItem(
                int $campaignId,
                ?int $userEntitlementId = null,
                IrmDeltaStatus $deltaStatus = IrmDeltaStatus::CONFORM,
                ?int $snapshotItemId = null,
                ?string $targetUserIdentifier = null,
                ?string $targetEntitlementIdentifier = null,
                ?string $targetAccountName = null,
                ?int $userId = null,
                ?int $entitlementId = null,
            ): int {
                $id = ++$this->nextItemId;
                $this->items[$campaignId][] = new IrmCertificationItem(
                    id:                          $id,
                    campaignId:                  $campaignId,
                    userEntitlementId:           $userEntitlementId,
                    decision:                    IrmDecision::PENDING,
                    comment:                     null,
                    decidedAt:                   null,
                    decidedBy:                   null,
                    userId:                      $userId,
                    entitlementId:               $entitlementId,
                    snapshotItemId:              $snapshotItemId,
                    deltaStatus:                 $deltaStatus,
                    targetUserIdentifier:        $targetUserIdentifier,
                    targetEntitlementIdentifier: $targetEntitlementIdentifier,
                    targetAccountName:           $targetAccountName,
                );
                return $id;
            }

            public function findCampaignById(int $id): ?IrmCertificationCampaign
            {
                if (!isset($this->campaigns[$id])) {
                    return null;
                }
                return $this->withCounts($this->campaigns[$id]);
            }

            public function findAllCampaigns(?IrmCampaignStatus $status = null): array
            {
                $out = [];
                foreach ($this->campaigns as $camp) {
                    if ($status !== null && $camp->status !== $status) {
                        continue;
                    }
                    $out[] = $this->withCounts($camp);
                }
                return $out;
            }

            public function findCertificationItemById(int $itemId): ?IrmCertificationItem
            {
                foreach ($this->items as $list) {
                    foreach ($list as $item) {
                        if ($item->id === $itemId) {
                            return $item;
                        }
                    }
                }
                return null;
            }

            public function decideCertificationItem(
                int $itemId,
                IrmDecision $decision,
                ?string $comment,
                int $decidedByUserId,
                DateTimeImmutable $decidedAt,
                bool $isOverride = false,
            ): void {
                foreach ($this->items as $cid => $list) {
                    foreach ($list as $idx => $item) {
                        if ($item->id === $itemId) {
                            $this->items[$cid][$idx] = new IrmCertificationItem(
                                id:                          $item->id,
                                campaignId:                  $item->campaignId,
                                userEntitlementId:           $item->userEntitlementId,
                                decision:                    $decision,
                                comment:                     $comment,
                                decidedAt:                   $decidedAt,
                                decidedBy:                   $decidedByUserId,
                                userId:                      $item->userId,
                                entitlementId:               $item->entitlementId,
                                snapshotItemId:              $item->snapshotItemId,
                                deltaStatus:                 $item->deltaStatus,
                                targetUserIdentifier:        $item->targetUserIdentifier,
                                targetEntitlementIdentifier: $item->targetEntitlementIdentifier,
                                targetAccountName:           $item->targetAccountName,
                                isOverride:                  $isOverride,
                            );
                            return;
                        }
                    }
                }
            }

            public function findUserEntitlementById(int $id): ?IrmUserEntitlement
            {
                if ($id === 300) {
                    return new IrmUserEntitlement(
                        id: 300, userId: 5, entitlementId: 200, assignmentType: IrmAssignmentType::POSITION_BASED,
                        sourcePositionId: null, ticketId: null, status: IrmEntitlementStatus::ACTIVE,
                        validFrom: '2025-06-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
                        createdAt: $this->now, updatedAt: $this->now,
                    );
                }
                return null;
            }

            public function updateUserEntitlementCertified(int $userEntitlementId, int $certifiedByUserId, DateTimeImmutable $certifiedAt): void {}

            public function checkAndUpdateCampaignCompletion(int $campaignId): void
            {
                if (!isset($this->campaigns[$campaignId])) {
                    return;
                }
                $camp = $this->campaigns[$campaignId];
                if ($camp->status !== IrmCampaignStatus::ACTIVE) {
                    return;
                }
                foreach ($this->items[$campaignId] ?? [] as $it) {
                    if ($it->decision === IrmDecision::PENDING) {
                        return;
                    }
                }
                $this->campaigns[$campaignId] = new IrmCertificationCampaign(
                    id:               $camp->id,
                    name:             $camp->name,
                    ciId:             $camp->ciId,
                    reviewerId:       $camp->reviewerId,
                    deadline:         $camp->deadline,
                    status:           IrmCampaignStatus::COMPLETED,
                    createdAt:        $camp->createdAt,
                    ciName:           $camp->ciName,
                    reviewerName:     $camp->reviewerName,
                    campaignType:     $camp->campaignType,
                    targetSnapshotId: $camp->targetSnapshotId,
                    triggerSource:    $camp->triggerSource,
                    scheduledDueDate: $camp->scheduledDueDate,
                    completedAt:      $this->now,
                );
            }

            private function withCounts(IrmCertificationCampaign $camp): IrmCertificationCampaign
            {
                $list = $this->items[$camp->id] ?? [];
                $pending = 0;
                $confirmed = 0;
                $revoked = 0;
                foreach ($list as $it) {
                    if ($it->decision === IrmDecision::PENDING) {
                        $pending++;
                    } elseif (in_array($it->decision, [IrmDecision::CONFIRMED, IrmDecision::REGULARIZED], true)) {
                        $confirmed++;
                    } elseif ($it->decision === IrmDecision::REVOKED) {
                        $revoked++;
                    }
                }
                return new IrmCertificationCampaign(
                    id:               $camp->id,
                    name:             $camp->name,
                    ciId:             $camp->ciId,
                    reviewerId:       $camp->reviewerId,
                    deadline:         $camp->deadline,
                    status:           $camp->status,
                    createdAt:        $camp->createdAt,
                    ciName:           $camp->ciName,
                    reviewerName:     $camp->reviewerName,
                    totalItems:       count($list),
                    pendingItems:     $pending,
                    confirmedItems:   $confirmed,
                    revokedItems:     $revoked,
                    campaignType:     $camp->campaignType,
                    targetSnapshotId: $camp->targetSnapshotId,
                    triggerSource:    $camp->triggerSource,
                    scheduledDueDate: $camp->scheduledDueDate,
                    completedAt:      $camp->completedAt,
                );
            }
        };

        $schedRepo = new class($pdo, $users) extends IrmCertificationScheduleRepository {
            /** @var array<int, IrmCertificationSchedule> Indexed by ci_id */
            public array $byCi = [];
            /** @var array<int, IrmTargetSystemSnapshot> */
            public array $snapshots = [];
            private int $nextId = 1;

            /** @param array<int, User> $users */
            public function __construct(PDO $pdo, private array $users) { parent::__construct($pdo); }

            public function findByCiId(int $ciId): ?IrmCertificationSchedule { return $this->byCi[$ciId] ?? null; }
            public function findAllIndexedByCiId(): array { return $this->byCi; }
            public function findActiveScheduled(): array
            {
                return array_values(array_filter(
                    $this->byCi,
                    static fn(IrmCertificationSchedule $s): bool => $s->intervalType->isScheduled()
                ));
            }

            public function upsert(
                SaveCertificationScheduleDto $dto,
                int $actorUserId,
                DateTimeImmutable $nowUtc,
                ?DateTimeImmutable $lastCompletedAt = null,
                ?int $lastCompletedCampaignId = null,
            ): int {
                $existing = $this->byCi[$dto->ciId] ?? null;
                $id = $existing !== null ? $existing->id : $this->nextId++;
                $this->byCi[$dto->ciId] = new IrmCertificationSchedule(
                    id:                       $id,
                    ciId:                     $dto->ciId,
                    intervalType:             $dto->intervalType,
                    campaignType:             $dto->campaignType,
                    nextDueDate:              $dto->nextDueDate,
                    defaultReviewerId:        $dto->defaultReviewerId,
                    deadlineDaysOverride:     $dto->deadlineDaysOverride,
                    autoStartOnFreshSnapshot: $dto->autoStartOnFreshSnapshot,
                    lastCompletedAt:          $existing !== null ? $existing->lastCompletedAt : $lastCompletedAt,
                    lastCompletedCampaignId:  $existing !== null ? $existing->lastCompletedCampaignId : $lastCompletedCampaignId,
                    lastBlockerCode:          null,
                    lastBlockerMessage:       null,
                    updatedBy:                $actorUserId,
                    createdAt:                $existing !== null ? $existing->createdAt : $nowUtc,
                    updatedAt:                $nowUtc,
                    defaultReviewerName:      $dto->defaultReviewerId !== null && isset($this->users[$dto->defaultReviewerId])
                        ? $this->users[$dto->defaultReviewerId]->fullName()
                        : null,
                );
                return $id;
            }

            public function updateCompletionAndNextDue(
                int $scheduleId,
                ?string $nextDueDate,
                DateTimeImmutable $completedAtUtc,
                int $campaignId,
                DateTimeImmutable $nowUtc,
            ): void {
                foreach ($this->byCi as $ciId => $s) {
                    if ($s->id === $scheduleId) {
                        $this->byCi[$ciId] = new IrmCertificationSchedule(
                            id:                       $s->id,
                            ciId:                     $s->ciId,
                            intervalType:             $s->intervalType,
                            campaignType:             $s->campaignType,
                            nextDueDate:              $nextDueDate,
                            defaultReviewerId:        $s->defaultReviewerId,
                            deadlineDaysOverride:     $s->deadlineDaysOverride,
                            autoStartOnFreshSnapshot: $s->autoStartOnFreshSnapshot,
                            lastCompletedAt:          $completedAtUtc,
                            lastCompletedCampaignId:  $campaignId,
                            lastBlockerCode:          null,
                            lastBlockerMessage:       null,
                            updatedBy:                $s->updatedBy,
                            createdAt:                $s->createdAt,
                            updatedAt:                $nowUtc,
                            defaultReviewerName:      $s->defaultReviewerName,
                        );
                        return;
                    }
                }
            }

            public function updateBlocker(
                int $scheduleId,
                ?string $blockerCode,
                ?string $blockerMessage,
                DateTimeImmutable $nowUtc,
            ): void {
                foreach ($this->byCi as $ciId => $s) {
                    if ($s->id === $scheduleId) {
                        $this->byCi[$ciId] = new IrmCertificationSchedule(
                            id:                       $s->id,
                            ciId:                     $s->ciId,
                            intervalType:             $s->intervalType,
                            campaignType:             $s->campaignType,
                            nextDueDate:              $s->nextDueDate,
                            defaultReviewerId:        $s->defaultReviewerId,
                            deadlineDaysOverride:     $s->deadlineDaysOverride,
                            autoStartOnFreshSnapshot: $s->autoStartOnFreshSnapshot,
                            lastCompletedAt:          $s->lastCompletedAt,
                            lastCompletedCampaignId:  $s->lastCompletedCampaignId,
                            lastBlockerCode:          $blockerCode,
                            lastBlockerMessage:       $blockerMessage,
                            updatedBy:                $s->updatedBy,
                            createdAt:                $s->createdAt,
                            updatedAt:                $nowUtc,
                            defaultReviewerName:      $s->defaultReviewerName,
                        );
                        return;
                    }
                }
            }

            public function findActiveHoldersForPosition(int $positionId, string $todayYmd): array
            {
                if ($positionId === 10) {
                    return [['id' => 2, 'name' => 'Bernd Owner', 'email' => 'bo@example.test', 'locale' => 'de']];
                }
                if ($positionId === 11) {
                    return [['id' => 3, 'name' => 'Anna Manager', 'email' => 'am@example.test', 'locale' => 'de']];
                }
                return [];
            }

            public function isUserResponsibleForCi(int $userId, ConfigurationItem $ci, string $todayYmd): bool
            {
                if ($ci->businessOwnerId === $userId || $ci->accessManagerId === $userId) {
                    return true;
                }
                if ($userId === 2 && $ci->businessOwnerPositionId === 10) {
                    return true;
                }
                if ($userId === 3 && $ci->accessManagerPositionId === 11) {
                    return true;
                }
                return false;
            }

            public function countActiveEntitlementsIndexedByCiId(): array
            {
                return [100 => 1, 104 => 1];
            }

            public function findLatestSnapshotsIndexedByCiId(): array
            {
                return $this->snapshots;
            }
        };

        $targetSysService = new class($pdo, new IrmTargetSystemRepository($pdo), $irmRepo, $cmdbRepo, $userRepo, $auditLogger, $clock) extends IrmTargetSystemService {
            public function reconcileSollIst(int $ciId, int $snapshotId): array
            {
                return [[
                    'user_entitlement_id'          => 301,
                    'delta_status'                 => IrmDeltaStatus::CONFORM,
                    'snapshot_item_id'             => 1,
                    'target_user_identifier'       => 'emp@example.test',
                    'target_entitlement_identifier'=> 'FIN_ADMIN',
                    'target_account_name'          => 'emp_user',
                    'user_id'                      => 5,
                    'entitlement_id'               => 201,
                ]];
            }
        };

        $irmService = new IrmService(
            pdo:                 $pdo,
            irmRepository:       $irmRepo,
            ticketRepository:    new TicketRepository($pdo),
            cmdbRepository:      $cmdbRepo,
            userRepository:      $userRepo,
            auditLogger:         $auditLogger,
            clock:               $clock,
            targetSystemService: $targetSysService,
        );

        $scheduleService = new IrmCertificationScheduleService(
            pdo:                $pdo,
            scheduleRepository: $schedRepo,
            irmRepository:      $irmRepo,
            cmdbRepository:     $cmdbRepo,
            userRepository:     $userRepo,
            auditLogger:        $auditLogger,
            clock:              $clock,
            irmService:         $irmService,
        );

        $lifecycle = new IrmLifecycleService(
            pdo:             $pdo,
            irmRepository:   $irmRepo,
            auditLogger:     $auditLogger,
            clock:           $clock,
            scheduleService: $scheduleService,
        );

        return [
            'pdo'        => $pdo,
            'service'    => $scheduleService,
            'irmService' => $irmService,
            'lifecycle'  => $lifecycle,
            'auditLogs'  => $auditStore,
            'schedRepo'  => $schedRepo,
            'irmRepo'    => $irmRepo,
        ];
    }

    private function testIntervalCalendarMathAndDueDateAdvancement(): void
    {
        $h = $this->buildHarness('2026-06-01 08:00:00');
        $service = $h['service'];

        // Monatsend-Clamping ohne kumulativen Tagesverlust
        $jan31 = new DateTimeImmutable('2026-01-31 00:00:00', new DateTimeZone('UTC'));
        $this->assertEquals('2026-04-30', IrmCertificationInterval::QUARTERLY->addToDate($jan31)->format('Y-m-d'), 'Jan 31 + 3M clamps to Apr 30');
        $this->assertEquals('2026-07-31', IrmCertificationInterval::QUARTERLY->addStepsToDate($jan31, 2)->format('Y-m-d'), 'Jan 31 + 2x3M preserves Jul 31');
        $this->assertEquals('2026-07-31', IrmCertificationInterval::SEMI_ANNUAL->addToDate($jan31)->format('Y-m-d'), 'Jan 31 + 6M -> Jul 31');
        $this->assertEquals('2027-01-31', IrmCertificationInterval::ANNUAL->addToDate($jan31)->format('Y-m-d'), 'Jan 31 + 12M -> Jan 31 next year');

        // Festes Stichtagsraster bei regulärem oder leicht verspätetem Abschluss (kein Drift!)
        $nextNormal = $service->calculateNextDueDateAfterCompletion(
            IrmCertificationInterval::SEMI_ANNUAL,
            '2026-06-01',
            new DateTimeImmutable('2026-06-18 12:00:00', new DateTimeZone('UTC'))
        );
        $this->assertEquals('2026-12-01', $nextNormal, 'Slight late completion preserves fixed anchor 2026-12-01');

        // Stark verspäteter Abschluss (> 1 Intervall übersprungen -> feste Raster-Schritte bis > Abschlussdatum)
        $nextVeryLate = $service->calculateNextDueDateAfterCompletion(
            IrmCertificationInterval::SEMI_ANNUAL,
            '2026-01-01',
            new DateTimeImmutable('2026-08-15 10:00:00', new DateTimeZone('UTC'))
        );
        $this->assertEquals('2027-01-01', $nextVeryLate, 'Very late completion advances in fixed 6M steps past completion date');

        // Vorbelegung ohne Historie -> Heute + Turnus
        $suggestedNoHist = $service->suggestInitialDueDate(IrmCertificationInterval::SEMI_ANNUAL, null);
        $this->assertEquals('2026-12-01', $suggestedNoHist, 'Initial due date without history defaults to today + 6M');

        // Vorbelegung mit abgeschlossener Kampagne -> letzter Abschluss + Turnus
        $completedCamp = new IrmCertificationCampaign(
            id:          99,
            name:        'Old Review',
            ciId:        100,
            reviewerId:  2,
            deadline:    '2026-03-15',
            status:      IrmCampaignStatus::COMPLETED,
            createdAt:   new DateTimeImmutable('2026-03-01 08:00:00', new DateTimeZone('UTC')),
            completedAt: new DateTimeImmutable('2026-03-10 14:00:00', new DateTimeZone('UTC')),
        );
        $suggestedWithHist = $service->suggestInitialDueDate(IrmCertificationInterval::SEMI_ANNUAL, $completedCamp);
        $this->assertEquals('2026-09-10', $suggestedWithHist, 'Initial due date with history uses last completed + interval');

        // Sehr alte Historie wird auf mindestens Heute geclampt
        $ancientCamp = new IrmCertificationCampaign(
            id:          98,
            name:        'Ancient Review',
            ciId:        100,
            reviewerId:  2,
            deadline:    '2022-01-15',
            status:      IrmCampaignStatus::COMPLETED,
            createdAt:   new DateTimeImmutable('2022-01-01 08:00:00', new DateTimeZone('UTC')),
            completedAt: new DateTimeImmutable('2022-01-10 14:00:00', new DateTimeZone('UTC')),
        );
        $this->assertEquals('2026-06-01', $service->suggestInitialDueDate(IrmCertificationInterval::ANNUAL, $ancientCamp), 'Ancient completed history clamps initial due date to today');
    }

    private function testRepositorySqlPortabilityInvariants(): void
    {
        $pdo = $this->createInMemoryPdo();
        $repo = new IrmCertificationScheduleRepository($pdo);
        $now = new DateTimeImmutable('2026-06-01 08:00:00', new DateTimeZone('UTC'));

        $repo->findByCiId(100);
        $repo->findActiveScheduled();
        $repo->upsert(new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-12-01'), 1, $now);
        $repo->findActiveHoldersForPosition(10, '2026-06-01');

        foreach ($pdo->executedSql as $sql) {
            $upper = strtoupper($sql);
            $this->assertTrue(!str_contains($upper, 'ON DUPLICATE KEY'), 'No MySQL-only ON DUPLICATE KEY in repository SQL');
            $this->assertTrue(!str_contains($upper, 'INSERT IGNORE'), 'No MySQL-only INSERT IGNORE in repository SQL');
            $this->assertTrue(!str_contains($upper, 'DATE_ADD'), 'No MySQL-only DATE_ADD in repository SQL');
            $this->assertTrue(!str_contains($upper, 'JSON_EXTRACT'), 'No MySQL-only JSON_EXTRACT in repository SQL');

            // Keine doppelten benannten PDO-Parameter pro Query (ATTR_EMULATE_PREPARES=false)
            preg_match_all('/:[a-zA-Z0-9_]+/', $sql, $matches);
            $params = $matches[0] ?? [];
            $this->assertEquals(count($params), count(array_unique($params)), 'No duplicate named PDO placeholders in query');
        }
    }

    private function testGlobalSettingsPersistenceAndAudit(): void
    {
        $h = $this->buildHarness('2026-06-01 08:00:00');
        $service = $h['service'];

        $defaults = $service->getGlobalSettings();
        $this->assertEquals(14, $defaults->defaultDeadlineDays, 'Default deadline days = 14');
        $this->assertEquals(14, $defaults->sollIstReminderDays, 'Default Soll-Ist reminder days = 14');
        $this->assertEquals(14, $defaults->snapshotFreshnessDays, 'Default snapshot freshness days = 14');
        $this->assertEquals(3, $defaults->deadlineWarningDays, 'Default deadline warning days = 3');

        $saved = $service->saveGlobalSettings(
            new CertificationScheduleSettingsDto(21, 10, 7, 5),
            actorUserId: 1,
        );
        $this->assertEquals(21, $saved->defaultDeadlineDays, 'Saved deadline days returned');

        $reloaded = $service->getGlobalSettings();
        $this->assertEquals(21, $reloaded->defaultDeadlineDays, 'Reloaded deadline days = 21');
        $this->assertEquals(10, $reloaded->sollIstReminderDays, 'Reloaded reminder days = 10');
        $this->assertEquals(7, $reloaded->snapshotFreshnessDays, 'Reloaded freshness days = 7');
        $this->assertEquals(5, $reloaded->deadlineWarningDays, 'Reloaded warning days = 5');

        $auditActions = array_map(static fn(RecordAuditLogDto $a): string => $a->action, $h['auditLogs']->entries);
        $this->assertTrue(in_array('irm_certification_schedule_settings_updated', $auditActions, true), 'Global settings update wrote audit_logs entry');
    }

    private function testRbacMandatoryReasonAndAuditOnSaveSchedule(): void
    {
        $h = $this->buildHarness('2026-06-01 08:00:00');
        $service = $h['service'];

        // 1. Nur cmdb.manage darf Turnus NICHT ändern
        $blockedCmdb = false;
        try {
            $service->saveSchedule(
                dto:              new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL),
                actorUserId:      5,
                actorRoleSlug:    'agent',
                actorPermissions: ['cmdb.manage'],
            );
        } catch (AuthorizationException) {
            $blockedCmdb = true;
        }
        $this->assertTrue($blockedCmdb, 'cmdb.manage alone is rejected for schedule changes');

        // 2. Revisor wird strikt abgelehnt
        $blockedRevisor = false;
        try {
            $service->saveSchedule(
                dto:               new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL),
                actorUserId:       1,
                actorRoleSlug:     'revisor',
                actorPermissions:  ['irm.admin'],
                isReadOnlyRevisor: true,
            );
        } catch (AuthorizationException) {
            $blockedRevisor = true;
        }
        $this->assertTrue($blockedRevisor, 'Read-only revisor is rejected for schedule changes');

        // 3. irm.ci.manage_entitlements darf EIGENES CI (100, User 2 ist Business Owner) pflegen
        $savedOwn = $service->saveSchedule(
            dto: new SaveCertificationScheduleDto(
                ciId:         100,
                intervalType: IrmCertificationInterval::SEMI_ANNUAL,
                campaignType: IrmCampaignType::SOLL_SOLL,
                nextDueDate:  '2026-10-01',
            ),
            actorUserId:      2,
            actorRoleSlug:    'teamlead',
            actorPermissions: ['irm.ci.manage_entitlements'],
        );
        $this->assertEquals(IrmCertificationInterval::SEMI_ANNUAL, $savedOwn->intervalType, 'Own CI schedule saved by business owner');
        $this->assertEquals('2026-10-01', $savedOwn->nextDueDate, 'Next due date persisted');

        // 4. irm.ci.manage_entitlements darf FREMDES CI (101) NICHT pflegen
        $blockedForeign = false;
        try {
            $service->saveSchedule(
                dto:              new SaveCertificationScheduleDto(101, IrmCertificationInterval::ANNUAL),
                actorUserId:      2,
                actorRoleSlug:    'teamlead',
                actorPermissions: ['irm.ci.manage_entitlements'],
            );
        } catch (AuthorizationException) {
            $blockedForeign = true;
        }
        $this->assertTrue($blockedForeign, 'irm.ci.manage_entitlements rejected on foreign CI');

        // 5. Verschieben des Stichtags nach hinten OHNE Begründung -> ValidationException
        $postponeBlocked = false;
        try {
            $service->saveSchedule(
                dto:              new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-11-15'),
                actorUserId:      1,
                actorRoleSlug:    'admin',
                actorPermissions: ['irm.admin'],
            );
        } catch (ValidationException) {
            $postponeBlocked = true;
        }
        $this->assertTrue($postponeBlocked, 'Postponing next_due_date without reason throws ValidationException');

        // 6. Vorziehen des Stichtags OHNE Begründung -> erlaubt!
        $tightened = $service->saveSchedule(
            dto:              new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-09-01'),
            actorUserId:      1,
            actorRoleSlug:    'admin',
            actorPermissions: ['irm.admin'],
        );
        $this->assertEquals('2026-09-01', $tightened->nextDueDate, 'Tightening due date without reason succeeds');

        // 7. Deaktivieren eines aktiven Turnus OHNE Begründung -> ValidationException
        $deactivateBlocked = false;
        try {
            $service->saveSchedule(
                dto:              new SaveCertificationScheduleDto(100, IrmCertificationInterval::NONE),
                actorUserId:      1,
                actorRoleSlug:    'admin',
                actorPermissions: ['irm.admin'],
            );
        } catch (ValidationException) {
            $deactivateBlocked = true;
        }
        $this->assertTrue($deactivateBlocked, 'Disabling active schedule without reason throws ValidationException');

        // 8. Deaktivieren MIT Begründung -> erfolgreich + Audit-Log inkl. Begründung
        $deactivated = $service->saveSchedule(
            dto:              new SaveCertificationScheduleDto(100, IrmCertificationInterval::NONE, IrmCampaignType::SOLL_SOLL, null, null, null, true, 'Anwendung wird abgelöst'),
            actorUserId:      1,
            actorRoleSlug:    'admin',
            actorPermissions: ['irm.admin'],
        );
        $this->assertEquals(IrmCertificationInterval::NONE, $deactivated->intervalType, 'Deactivation with reason succeeds');
        $this->assertEquals(null, $deactivated->nextDueDate, 'Next due date cleared on deactivation');

        $lastAudit = end($h['auditLogs']->entries);
        $this->assertTrue($lastAudit instanceof RecordAuditLogDto, 'Audit log entry recorded');
        $this->assertEquals('Anwendung wird abgelöst', $lastAudit->newValues['change_reason'] ?? null, 'Audit log stores deactivation reason');
        $this->assertEquals(true, $lastAudit->newValues['is_deactivation'] ?? false, 'Audit log flags deactivation');

        // 9. Inaktiver Standard-Prüfer (User 6) wird abgewiesen
        $invalidRevBlocked = false;
        try {
            $service->saveSchedule(
                dto:              new SaveCertificationScheduleDto(100, IrmCertificationInterval::ANNUAL, IrmCampaignType::SOLL_SOLL, '2027-01-01', defaultReviewerId: 6),
                actorUserId:      1,
                actorRoleSlug:    'admin',
                actorPermissions: ['irm.admin'],
            );
        } catch (ValidationException) {
            $invalidRevBlocked = true;
        }
        $this->assertTrue($invalidRevBlocked, 'Inactive default reviewer is rejected');
    }

    private function testFailClosedReviewerResolutionChain(): void
    {
        $h = $this->buildHarness('2026-06-01 08:00:00');
        $service = $h['service'];
        $rows = $service->buildOverviewRows(1, 'admin', ['irm.admin']);
        $ciById = [];
        foreach ($rows as $r) {
            $ciById[$r->ci->id] = $r->ci;
        }

        // 1. Expliziter Standard-Prüfer schlägt Stelle
        $schedExplicit = $service->saveSchedule(
            new SaveCertificationScheduleDto(100, IrmCertificationInterval::ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-12-01', defaultReviewerId: 7),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );
        $res1 = $service->resolveEffectiveReviewer($ciById[100], $schedExplicit);
        $this->assertEquals(7, $res1['user_id'], 'Explicit default reviewer wins');
        $this->assertEquals('default_reviewer', $res1['source'], 'Source is default_reviewer');

        // 2. Kein expliziter Prüfer -> aktiver Inhaber von business_owner_position_id (User 2)
        $res2 = $service->resolveEffectiveReviewer($ciById[100], null);
        $this->assertEquals(2, $res2['user_id'], 'Business owner position holder resolved');
        $this->assertEquals('business_owner_position', $res2['source'], 'Source is business_owner_position');

        // 3. Keine Stelle, aber legacy business_owner_id -> User 2
        $res3 = $service->resolveEffectiveReviewer($ciById[102], null);
        $this->assertEquals(2, $res3['user_id'], 'Legacy business_owner_id resolved');
        $this->assertEquals('business_owner', $res3['source'], 'Source is business_owner');

        // 4. Unbesetzte Stelle & kein Legacy Owner -> strikt FAIL-CLOSED (null, niemals User 1!)
        $res4 = $service->resolveEffectiveReviewer($ciById[101], null);
        $this->assertEquals(null, $res4['user_id'], 'Unstaffed CI returns null reviewer (fail-closed, no User-1 fallback)');
        $this->assertEquals('none', $res4['source'], 'Source is none');
    }

    private function testHybridCronAutomationAndMailDeduplication(): void
    {
        $h = $this->buildHarness('2026-06-01 09:00:00');
        $service = $h['service'];
        $lifecycle = $h['lifecycle'];
        $pdo = $h['pdo'];

        // CI 100 (SAP ERP): fälliger Soll-Soll Turnus mit 1 aktivem Recht, Frist-Override 20 Tage -> Auto-Start!
        $service->saveSchedule(
            new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-06-01', null, 20),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        // CI 101 (CRM Cloud): fälliger Soll-Soll Turnus ohne auflösbaren Prüfer -> Blocker no_reviewer!
        $service->saveSchedule(
            new SaveCertificationScheduleDto(101, IrmCertificationInterval::ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-06-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        // CI 102 (Legacy Archiv): fälliger Soll-Soll Turnus mit Prüfer und 0 aktiven Rechten -> startet seit F-106 in Phase 1 zur Soll-Konzept-Nacherfassung!
        $service->saveSchedule(
            new SaveCertificationScheduleDto(102, IrmCertificationInterval::ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-06-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        // CI 103 (Altsystem Ausgemustert): decommissioned + 0 aktive Rechte -> sauber pausiert!
        $service->saveSchedule(
            new SaveCertificationScheduleDto(103, IrmCertificationInterval::ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-06-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        // CI 104 (Finanzportal Soll-Ist): fällig am 2026-06-01 OHNE frischen Snapshot -> awaiting_snapshot + Erinnerung!
        $service->saveSchedule(
            new SaveCertificationScheduleDto(104, IrmCertificationInterval::QUARTERLY, IrmCampaignType::SOLL_IST, '2026-06-01', null, null, true),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        $run1 = $lifecycle->processScheduledCertifications();
        $this->assertEquals(5, $run1['checked'], '5 active schedules checked');
        $this->assertEquals(2, $run1['started'], 'CI 100 and 0-entitlement CI 102 (F-106 Soll-Konzept Phase 1) auto-started');
        $this->assertEquals(1, $run1['awaiting_snapshot'], 'CI 104 awaiting fresh snapshot');
        $this->assertEquals(1, $run1['blocked'], 'CI 101 (no reviewer) blocked; decommissioned CI 103 skipped');
        $this->assertTrue($run1['emails_queued'] >= 5, 'Start (reviewer + deputy), blocker, and Soll-Ist reminder emails queued');

        // Prüfen, dass Kampagne für CI 100 mit trigger_source='scheduled', scheduled_due_date='2026-06-01', deadline='2026-06-21' (+20d) angelegt wurde
        $camp100 = array_values(array_filter($h['irmRepo']->campaigns, static fn(IrmCertificationCampaign $c): bool => $c->ciId === 100))[0] ?? null;
        $this->assertTrue($camp100 !== null, 'Scheduled campaign inserted for CI 100');
        $this->assertEquals(IrmCampaignTriggerSource::SCHEDULED, $camp100->triggerSource, 'Campaign trigger_source is scheduled');
        $this->assertEquals('2026-06-01', $camp100->scheduledDueDate, 'Campaign scheduled_due_date persisted');
        $this->assertEquals('2026-06-21', $camp100->deadline, 'Per-CI deadline override (+20 days) applied');

        // Prüfen, dass sowohl Prüfer (bo@example.test) als auch aktiver Stellvertreter (deputy@example.test) für beide gestarteten Kampagnen (CI 100 & CI 102) benachrichtigt wurden
        $startedMails = array_map(
            static fn(array $m): string => (string) $m['recipient_email'],
            array_values(array_filter($pdo->mailQueue, static fn(array $m): bool => $m['event_name'] === 'irm.certification.started'))
        );
        sort($startedMails);
        $this->assertEquals(['bo@example.test', 'bo@example.test', 'deputy@example.test', 'deputy@example.test'], $startedMails, 'Start notifications sent to reviewer and active deputy for both auto-started campaigns');

        // Prüfen, dass Soll-Ist Erinnerung an Berechtigungsmanager (am@example.test) und Admin (admin@example.test) ging
        $snapMails = array_map(
            static fn(array $m): string => (string) $m['recipient_email'],
            array_values(array_filter($pdo->mailQueue, static fn(array $m): bool => $m['event_name'] === 'irm.certification.snapshot_reminder'))
        );
        sort($snapMails);
        $this->assertEquals(['admin@example.test', 'am@example.test'], $snapMails, 'Soll-Ist snapshot reminder sent to access manager and IRM admin');

        // 2. Lauf am selben Tag -> Duplikatschutz & 0 doppelte Mails!
        $run2 = $lifecycle->processScheduledCertifications();
        $this->assertEquals(0, $run2['started'], 'Second run does not start duplicate campaign');
        $this->assertEquals(0, $run2['emails_queued'], 'Second run queues zero duplicate emails');

        // Jetzt frischen Snapshot (2026-05-29, 3 Tage alt <= 14 Tage) für CI 104 einspielen -> Auto-Start für Soll-Ist!
        $h['schedRepo']->snapshots[104] = new IrmTargetSystemSnapshot(
            id: 500, ciId: 104, importTemplateId: null, name: 'Finanzportal Mai 2026',
            importedBy: 3, snapshotDate: '2026-05-29', filename: 'fin.csv',
            totalRecords: 1, matchedUsersCount: 1, unmatchedUsersCount: 0, notes: null,
            createdAt: new DateTimeImmutable('2026-05-29 10:00:00', new DateTimeZone('UTC')),
        );
        $run3 = $lifecycle->processScheduledCertifications();
        $this->assertEquals(1, $run3['started'], 'Soll-Ist CI 104 auto-started once fresh snapshot exists');
        $camp104 = array_values(array_filter($h['irmRepo']->campaigns, static fn(IrmCertificationCampaign $c): bool => $c->ciId === 104))[0] ?? null;
        $this->assertTrue($camp104 !== null, 'Campaign created for CI 104');
        $this->assertEquals(IrmCampaignType::SOLL_IST, $camp104->campaignType, 'Auto-started campaign is soll_ist');
        $this->assertEquals(500, $camp104->targetSnapshotId, 'Auto-started campaign linked to fresh snapshot #500');

        // Zeit vorspulen auf 2026-06-25 (4 Tage nach Deadline 2026-06-21 der CI-100-Kampagne) -> Überfälligkeits- & Eskalationsmails!
        $lateClock = $this->makeClock('2026-06-25 09:00:00');
        $lateService = new IrmCertificationScheduleService(
            pdo:                $pdo,
            scheduleRepository: $h['schedRepo'],
            irmRepository:      $h['irmRepo'],
            cmdbRepository:     new class($pdo, array_column(array_map(static fn($r) => [$r->ci->id, $r->ci], $service->buildOverviewRows(1, 'admin', ['irm.admin'])), 1, 0)) extends CmdbRepository {
                /** @param array<int, ConfigurationItem> $cis */
                public function __construct(PDO $pdo, private array $cis) { parent::__construct($pdo); }
                public function findById(int $id): ?ConfigurationItem { return $this->cis[$id] ?? null; }
                public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array { return array_values($this->cis); }
            },
            userRepository:     new class($pdo) extends UserRepository {
                public function findById(int $id): ?User
                {
                    $now = new DateTimeImmutable('2026-06-25 09:00:00', new DateTimeZone('UTC'));
                    return match ($id) {
                        1 => new User(1, 1, UserRole::ADMIN, 'Admin', 'admin', 'admin@example.test', '', 'System', 'Admin', null, null, true, false, null, 0, null, null, $now, $now, roleSlug: 'admin'),
                        2 => new User(2, 2, UserRole::TEAMLEAD, 'Teamlead', 'bo_user', 'bo@example.test', '', 'Bernd', 'Owner', null, null, true, false, null, 0, null, null, $now, $now, roleSlug: 'teamlead'),
                        4 => new User(4, 2, UserRole::TEAMLEAD, 'Teamlead', 'deputy_user', 'deputy@example.test', '', 'Dora', 'Deputy', null, null, true, false, null, 0, null, null, $now, $now, roleSlug: 'teamlead'),
                        default => null,
                    };
                }
                public function findActiveUsersWithPermission(string $permissionSlug): array
                {
                    $u = $this->findById(1);
                    return $u !== null ? [$u] : [];
                }
            },
            auditLogger:        new AuditLoggerService($h['auditLogs'], $lateClock),
            clock:              $lateClock,
            irmService:         $h['irmService'],
        );
        $lateRun = $lateService->processScheduledCertifications();
        $this->assertTrue($lateRun['emails_queued'] >= 3, 'Overdue alerts queued for reviewer, deputy, and IRM admin escalation');
        $escMails = array_filter($pdo->mailQueue, static fn(array $m): bool => $m['event_name'] === 'irm.certification.overdue_escalation');
        $this->assertTrue(count($escMails) >= 1, 'Overdue escalation email sent to IRM admin');
    }

    private function testCampaignCompletionAdvancesScheduleWithoutDrift(): void
    {
        $h = $this->buildHarness('2026-06-15 10:00:00');
        $service = $h['service'];
        $irmService = $h['irmService'];

        // Turnus auf 2026-06-01 (Halbjährlich) setzen
        $service->saveSchedule(
            new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-06-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        // Manuelle Kampagne für CI 100 starten und komplett entscheiden
        $campaign = $irmService->createCampaign(
            new CreateCertificationCampaignDto(
                name:          'Manuelle Prüfung SAP',
                ciId:          100,
                reviewerId:    2,
                deadline:      '2026-06-20',
                campaignType:  IrmCampaignType::SOLL_SOLL,
                triggerSource: IrmCampaignTriggerSource::MANUAL,
            ),
            actorUserId: 1,
        );

        $item = $h['irmRepo']->items[$campaign->id][0] ?? null;
        $this->assertTrue($item !== null, 'Certification item created');

        $irmService->decideCertificationItem(new DecideCertificationItemDto(
            campaignId: $campaign->id,
            itemId:     $item->id,
            reviewerId: 2,
            decision:   IrmDecision::CONFIRMED,
            comment:    'Weiterhin erforderlich',
        ));

        // Prüfen: Kampagne abgeschlossen mit completed_at
        $campAfter = $h['irmRepo']->findCampaignById($campaign->id);
        $this->assertEquals(IrmCampaignStatus::COMPLETED, $campAfter?->status, 'Campaign transitioned to completed');
        $this->assertTrue($campAfter?->completedAt !== null, 'Campaign completed_at timestamp set');

        // Prüfen: Schedule-Fortschreibung (über advanceScheduleOnCampaignCompletion) schreibt festes Ankerdatum 2026-06-01 -> 2026-12-01 fort
        $service->advanceScheduleOnCampaignCompletion(
            campaignId:     $campaign->id,
            completedAtUtc: new DateTimeImmutable('2026-06-15 10:00:00', new DateTimeZone('UTC')),
            actorUserId:    2,
        );

        $schedAfter = $h['schedRepo']->findByCiId(100);
        $this->assertEquals('2026-12-01', $schedAfter?->nextDueDate, 'Schedule advanced from fixed anchor 2026-06-01 to 2026-12-01 without drift');
        $this->assertEquals($campaign->id, $schedAfter?->lastCompletedCampaignId, 'last_completed_campaign_id updated');
        $this->assertTrue($schedAfter?->lastCompletedAt !== null, 'last_completed_at updated');

        $advAudit = array_filter($h['auditLogs']->entries, static fn(RecordAuditLogDto $a): bool => $a->action === 'irm_certification_schedule_advanced');
        $this->assertEquals(1, count($advAudit), 'Schedule advancement recorded in audit_logs');
    }

    private function testQuickStartAndOverviewComplianceEvaluation(): void
    {
        $h = $this->buildHarness('2026-06-01 08:00:00');
        $service = $h['service'];

        // CI 100 fällig, CI 101 unbesetzter Prüfer, CI 104 bald fällig (10 Tage)
        $service->saveSchedule(
            new SaveCertificationScheduleDto(100, IrmCertificationInterval::SEMI_ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-06-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );
        $service->saveSchedule(
            new SaveCertificationScheduleDto(101, IrmCertificationInterval::ANNUAL, IrmCampaignType::SOLL_SOLL, '2026-09-01'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );
        $service->saveSchedule(
            new SaveCertificationScheduleDto(104, IrmCertificationInterval::QUARTERLY, IrmCampaignType::SOLL_IST, '2026-06-10'),
            actorUserId: 1, actorRoleSlug: 'admin', actorPermissions: ['irm.admin'],
        );

        $rows = $service->buildOverviewRows(1, 'admin', ['irm.admin', 'irm.certification.review'], false);
        $byCi = [];
        foreach ($rows as $row) {
            $byCi[$row->ci->id] = $row;
        }

        $this->assertEquals(IrmScheduleComplianceStatus::OVERDUE, $byCi[100]->complianceStatus, 'CI 100 compliance status = OVERDUE');
        $this->assertTrue($byCi[100]->canQuickStart, 'CI 100 can quick-start');
        $this->assertEquals(IrmScheduleComplianceStatus::BLOCKED, $byCi[101]->complianceStatus, 'CI 101 compliance status = BLOCKED (no reviewer)');
        $this->assertEquals(IrmScheduleComplianceStatus::DUE_SOON, $byCi[104]->complianceStatus, 'CI 104 compliance status = DUE_SOON');
        $this->assertEquals(IrmScheduleComplianceStatus::UNSCHEDULED, $byCi[102]->complianceStatus, 'CI 102 compliance status = UNSCHEDULED');
        $this->assertEquals('2026-12-01', $byCi[100]->suggestedDatesByInterval['semi_annual'] ?? null, 'Suggested dates precomputed per interval');

        // 1-Klick-Start für CI 100 -> startet Kampagne und schaltet Status auf ACTIVE_CAMPAIGN
        $started = $service->startCampaignFromSchedule(100, actorUserId: 1);
        $this->assertEquals(100, $started->ciId, 'Quick-started campaign belongs to CI 100');
        $this->assertEquals(2, $started->reviewerId, 'Quick-started campaign resolved Business Owner as reviewer');
        $this->assertEquals('2026-06-15', $started->deadline, 'Quick-started campaign uses default +14 days deadline');

        $row100After = $service->buildOverviewRowForCi(100, 1, 'admin', ['irm.admin']);
        $this->assertEquals(IrmScheduleComplianceStatus::ACTIVE_CAMPAIGN, $row100After?->complianceStatus, 'CI 100 switches to ACTIVE_CAMPAIGN after quick start');
        $this->assertTrue($row100After !== null && !$row100After->canQuickStart, 'Quick start disabled while campaign active');
    }

    private function testMultiDbmsMigrationsRoutesViewsAndTransferOrder(): void
    {
        $paths = [
            $this->rootDir . '/database/migrations/089_create_irm_certification_schedules.sql',
            $this->rootDir . '/database/migrations/mysql/089_create_irm_certification_schedules.sql',
            $this->rootDir . '/database/migrations/pgsql/089_create_irm_certification_schedules.sql',
            $this->rootDir . '/database/migrations/sqlsrv/089_create_irm_certification_schedules.sql',
        ];
        foreach ($paths as $path) {
            $this->assertTrue(file_exists($path), "Migration exists: {$path}");
            $sql = (string) file_get_contents($path);
            $this->assertTrue(str_contains($sql, 'irm_certification_schedules'), "Migration creates irm_certification_schedules: {$path}");
            $this->assertTrue(str_contains($sql, 'trigger_source') && str_contains($sql, 'completed_at'), "Migration extends irm_certification_campaigns: {$path}");
        }

        // MS SQL Server darf keine Multiple Cascade Paths erzeugen
        $sqlsrv = (string) file_get_contents($this->rootDir . '/database/migrations/sqlsrv/089_create_irm_certification_schedules.sql');
        $this->assertTrue(!str_contains(strtoupper($sqlsrv), 'ON DELETE CASCADE'), 'SQL Server migration uses NO ACTION instead of ON DELETE CASCADE');

        // TRANSFER_ORDER Prüfung
        $transferOrder = (new \ReflectionClassConstant(DatabaseMigrationService::class, 'TRANSFER_ORDER'))->getValue();
        $this->assertTrue(is_array($transferOrder), 'TRANSFER_ORDER is array');
        $campIdx = array_search('irm_certification_campaigns', $transferOrder, true);
        $schedIdx = array_search('irm_certification_schedules', $transferOrder, true);
        $this->assertTrue($schedIdx !== false && $campIdx !== false && $schedIdx > $campIdx, 'irm_certification_schedules registered in TRANSFER_ORDER after irm_certification_campaigns');

        // Routen-Reihenfolge: /irm/certification/schedules/* muss VOR /irm/certification/{id} registriert sein
        $routesSql = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $posSchedules = strpos($routesSql, '/irm/certification/schedules/settings');
        $posShow = strpos($routesSql, "/irm/certification/{id}'");
        $this->assertTrue($posSchedules !== false && $posShow !== false && $posSchedules < $posShow, 'Schedule routes registered before /irm/certification/{id}');

        // Views & JS Integrationsprüfung
        $certView = (string) file_get_contents($this->rootDir . '/views/irm/certification_index.php');
        $this->assertTrue(str_contains($certView, 'tab=schedules') && str_contains($certView, 'modal-irm-schedule-edit'), 'Certification view contains schedules tab and edit modal');
        $cmdbView = (string) file_get_contents($this->rootDir . '/views/cmdb/show.php');
        $this->assertTrue(str_contains($cmdbView, 'modal-cmdb-irm-schedule') && str_contains($cmdbView, 'irm_cert_schedule_heading'), 'CMDB detail view contains IRM schedule card and modal');
        $irmJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/irm.js');
        $this->assertTrue(str_contains($irmJs, 'initIrmScheduleModals'), 'irm.js initializes schedule modals');
        $appJs = (string) file_get_contents($this->rootDir . '/public/assets/js/app.js');
        $this->assertTrue(
            str_contains($appJs, '[data-irm-certification-root]') && str_contains($appJs, '[data-irm-schedule-form]'),
            'app.js lazy-loads irm.js on schedule planning tab and CMDB CI detail view'
        );
    }
}
