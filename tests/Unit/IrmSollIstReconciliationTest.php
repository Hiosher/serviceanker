<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\CreateTargetImportTemplateDto;
use App\DTOs\CreateTargetSystemSnapshotDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RegularizeCertificationItemDto;
use App\DTOs\UpdateTargetImportTemplateDto;
use App\Enums\Impact;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmEntitlementMappingField;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\IrmUserMappingField;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmTargetImportTemplate;
use App\Models\IrmTargetSystemSnapshot;
use App\Models\IrmTargetSystemSnapshotItem;
use App\Models\IrmUserEntitlement;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\ImportExport\CsvParser;
use App\Services\IrmService;
use App\Services\IrmTargetSystemService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

final class IrmSollIstReconciliationTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        echo "⏳ Starte Tests für IRM Soll-Ist Rezertifizierung & Zielsystem-Importe...\n";

        $this->testEnumsAndDtoDefinitions();
        $this->testTemplateCrudAndValidations();
        $this->testSnapshotImportAndUserEntitlementMatching();
        $this->testSollIstReconciliationFourDeltaStates();
        $this->testSollIstCampaignCreation();
        $this->testSollIstDecisionsAndRevocationTicketCreation();
        $this->testRegularizationOfUnauthorizedEntitlement();
        $this->testCompletedCampaignBlocksDecisions();
        $this->testResetCertificationItemTakesItemBackToPending();

        echo "✅ [OK] IrmSollIstReconciliationTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $eStr = var_export($expected, true);
            $aStr = var_export($actual, true);
            throw new RuntimeException("Assertion failed: Expected {$eStr}, got {$aStr}. {$message}");
        }
    }

    public function testEnumsAndDtoDefinitions(): void
    {
        $this->assertEquals('soll_soll', IrmCampaignType::SOLL_SOLL->value);
        $this->assertEquals('soll_ist', IrmCampaignType::SOLL_IST->value);
        $this->assertEquals('badge-primary', IrmCampaignType::SOLL_IST->badgeClass());

        $this->assertEquals('conform', IrmDeltaStatus::CONFORM->value);
        $this->assertEquals('unauthorized', IrmDeltaStatus::UNAUTHORIZED->value);
        $this->assertEquals('missing', IrmDeltaStatus::MISSING->value);
        $this->assertEquals('orphan', IrmDeltaStatus::ORPHAN->value);
        $this->assertTrue(IrmDeltaStatus::UNAUTHORIZED->isHighPriority());
        $this->assertTrue(IrmDeltaStatus::ORPHAN->isHighPriority());
        $this->assertTrue(!IrmDeltaStatus::CONFORM->isHighPriority());

        $this->assertEquals('email', IrmUserMappingField::EMAIL->value);
        $this->assertEquals('username', IrmUserMappingField::USERNAME->value);
        $this->assertEquals('identifier', IrmEntitlementMappingField::IDENTIFIER->value);
        $this->assertEquals('name', IrmEntitlementMappingField::NAME->value);

        $this->assertEquals('regularized', IrmDecision::REGULARIZED->value);
        $this->assertEquals('Legitimiert (Ausnahme)', IrmDecision::REGULARIZED->label());

        $dto = new CreateCertificationCampaignDto(
            name:             'Q4 Soll-Ist Test',
            ciId:             10,
            reviewerId:       2,
            deadline:         '2026-11-15',
            campaignType:     IrmCampaignType::SOLL_IST,
            targetSnapshotId: 5,
        );
        $this->assertEquals(IrmCampaignType::SOLL_IST, $dto->campaignType);
        $this->assertEquals(5, $dto->targetSnapshotId);
    }

    public function testTemplateCrudAndValidations(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
        };

        $templates = [];
        $nextId = 1;

        $mockRepo = new class($mockPdo, $templates, $nextId) extends IrmTargetSystemRepository {
            public function __construct(PDO $pdo, public array &$storage, public int &$idGen) {
                parent::__construct($pdo);
            }
            public function findTemplates(?int $ciId = null): array {
                return array_values($this->storage);
            }
            public function findTemplateById(int $id): ?IrmTargetImportTemplate {
                return $this->storage[$id] ?? null;
            }
            public function insertTemplate(CreateTargetImportTemplateDto $dto): int {
                $id = $this->idGen++;
                $this->storage[$id] = new IrmTargetImportTemplate(
                    id:                       $id,
                    ciId:                     $dto->ciId,
                    name:                     $dto->name,
                    description:              $dto->description,
                    delimiter:                $dto->delimiter,
                    userMappingField:         $dto->userMappingField,
                    userColumnName:           $dto->userColumnName,
                    entitlementMappingField:  $dto->entitlementMappingField,
                    entitlementColumnName:    $dto->entitlementColumnName,
                    accountNameColumn:        $dto->accountNameColumn,
                    accountStatusColumn:      $dto->accountStatusColumn,
                    validUntilColumn:         $dto->validUntilColumn,
                    createdAt:                new DateTimeImmutable(),
                );
                return $id;
            }
            public function updateTemplate(int $id, UpdateTargetImportTemplateDto $dto): void {
                if (isset($this->storage[$id])) {
                    $this->storage[$id] = new IrmTargetImportTemplate(
                        id:                       $id,
                        ciId:                     $dto->ciId,
                        name:                     $dto->name,
                        description:              $dto->description,
                        delimiter:                $dto->delimiter,
                        userMappingField:         $dto->userMappingField,
                        userColumnName:           $dto->userColumnName,
                        entitlementMappingField:  $dto->entitlementMappingField,
                        entitlementColumnName:    $dto->entitlementColumnName,
                        accountNameColumn:        $dto->accountNameColumn,
                        accountStatusColumn:      $dto->accountStatusColumn,
                        validUntilColumn:         $dto->validUntilColumn,
                        createdAt:                $this->storage[$id]->createdAt,
                    );
                }
            }
            public function deleteTemplate(int $id): void {
                unset($this->storage[$id]);
            }
        };

        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);

        $cmdbRepo = new class extends CmdbRepository { public function __construct() {} };
        $irmRepo = new class extends IrmRepository { public function __construct() {} };
        $userRepo = new class extends UserRepository { public function __construct() {} };

        $service = new IrmTargetSystemService(
            pdo:              $mockPdo,
            targetSystemRepo: $mockRepo,
            irmRepo:          $irmRepo,
            cmdbRepo:         $cmdbRepo,
            userRepo:         $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
        );

        // 1. Create template
        $created = $service->createTemplate(
            new CreateTargetImportTemplateDto(
                ciId:                    10,
                name:                    'SAP SU01 Vorlage',
                delimiter:               ';',
                userMappingField:        IrmUserMappingField::USERNAME,
                userColumnName:          'bname',
                entitlementMappingField: IrmEntitlementMappingField::IDENTIFIER,
                entitlementColumnName:   'role_name',
            ),
            actorUserId: 1
        );

        $this->assertEquals('SAP SU01 Vorlage', $created->name);
        $this->assertEquals(IrmUserMappingField::USERNAME, $created->userMappingField);
        $this->assertEquals('bname', $created->userColumnName);

        // 2. Update template
        $updated = $service->updateTemplate(
            $created->id,
            new UpdateTargetImportTemplateDto(
                ciId:                    10,
                name:                    'SAP SU01 Vorlage V2',
                delimiter:               ';',
                userMappingField:        IrmUserMappingField::EMAIL,
                userColumnName:          'user_mail',
                entitlementMappingField: IrmEntitlementMappingField::NAME,
                entitlementColumnName:   'role_description',
            ),
            actorUserId: 1
        );
        $this->assertEquals('SAP SU01 Vorlage V2', $updated->name);
        $this->assertEquals(IrmUserMappingField::EMAIL, $updated->userMappingField);

        // 3. Validation failure: empty name
        $failed = false;
        try {
            $service->createTemplate(
                new CreateTargetImportTemplateDto(
                    ciId: 10,
                    name: '   ',
                ),
                actorUserId: 1
            );
        } catch (ValidationException) {
            $failed = true;
        }
        $this->assertTrue($failed, 'Empty template name should trigger ValidationException');

        // 4. Delete template
        $service->deleteTemplate($created->id, actorUserId: 1);
        $this->assertEquals(null, $service->getTemplate($created->id));
    }

    private function createTestCi(int $id, string $ciNumber, string $name, ?int $accessManagerId = null): ConfigurationItem
    {
        return new ConfigurationItem(
            id:              $id,
            ciNumber:        $ciNumber,
            name:            $name,
            type:            \App\Enums\CiType::SOFTWARE,
            status:          \App\Enums\CiStatus::OPERATIONAL,
            ownerId:         1,
            ownerName:       'Owner',
            location:        null,
            ipAddress:       null,
            attributes:      null,
            createdAt:       new DateTimeImmutable(),
            updatedAt:       new DateTimeImmutable(),
            businessOwnerId: 1,
            accessManagerId: $accessManagerId,
        );
    }

    private function createTestUser(int $id, string $firstName, string $lastName, string $email, string $username): User
    {
        return new User(
            id:                  $id,
            roleId:              1,
            role:                \App\Enums\UserRole::REQUESTER,
            roleName:            'Requester',
            username:            $username,
            email:               $email,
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
            createdAt:           new DateTimeImmutable(),
            updatedAt:           new DateTimeImmutable(),
            authSource:          'local',
        );
    }

    public function testSnapshotImportAndUserEntitlementMatching(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function rollBack(): bool { return true; }
        };

        $users = [
            10 => $this->createTestUser(10, 'Max', 'Mustermann', 'max.mustermann@company.com', 'mmustermann'),
            20 => $this->createTestUser(20, 'Erika', 'Muster', 'erika.muster@company.com', 'emuster'),
        ];

        // Entitlements for CI #5:
        // id=101: SAP_FI_ADMIN (identifier), "Finanzbuchhaltung Administrator" (name)
        // id=102: SAP_FI_READER (identifier), "Finanzbuchhaltung Lesend" (name)
        $entitlements = [
            new IrmEntitlement(101, 5, 'Finanzbuchhaltung Administrator', 'SAP_FI_ADMIN', null, IrmRiskLevel::HIGH, false, \App\Enums\IrmProvisioningType::MANUAL_TICKET, null, true, new DateTimeImmutable(), new DateTimeImmutable()),
            new IrmEntitlement(102, 5, 'Finanzbuchhaltung Lesend', 'SAP_FI_READER', null, IrmRiskLevel::LOW, false, \App\Enums\IrmProvisioningType::MANUAL_TICKET, null, true, new DateTimeImmutable(), new DateTimeImmutable()),
        ];

        $snapshotsStorage = [];
        $snapshotItemsStorage = [];

        $targetRepo = new class($mockPdo, $snapshotsStorage, $snapshotItemsStorage) extends IrmTargetSystemRepository {
            public function __construct(PDO $pdo, public array &$snaps, public array &$items) {
                parent::__construct($pdo);
            }
            public function findTemplateById(int $id): ?IrmTargetImportTemplate {
                return new IrmTargetImportTemplate(
                    id: 1, ciId: 5, name: 'AD Template', description: null, delimiter: ';',
                    userMappingField: IrmUserMappingField::EMAIL, userColumnName: 'mail',
                    entitlementMappingField: IrmEntitlementMappingField::IDENTIFIER, entitlementColumnName: 'group',
                    accountNameColumn: 'name', accountStatusColumn: 'status', validUntilColumn: null,
                    createdAt: new DateTimeImmutable()
                );
            }
            public function insertSnapshot(CreateTargetSystemSnapshotDto $dto, int $importedByUserId): int {
                $id = 1;
                $this->snaps[$id] = new IrmTargetSystemSnapshot(
                    id:                  $id,
                    ciId:                $dto->ciId,
                    importTemplateId:    $dto->importTemplateId,
                    name:                $dto->name,
                    importedBy:          $importedByUserId,
                    snapshotDate:        $dto->snapshotDate,
                    filename:            $dto->filename,
                    totalRecords:        count($dto->records),
                    matchedUsersCount:   2,
                    unmatchedUsersCount: 1,
                    notes:               $dto->notes,
                    createdAt:           new DateTimeImmutable(),
                );
                $this->items[$id] = $dto->records;
                return $id;
            }
            public function findSnapshotById(int $id): ?IrmTargetSystemSnapshot {
                return $this->snaps[$id] ?? null;
            }
            public function findSnapshotItems(int $snapshotId): array {
                $rawList = $this->items[$snapshotId] ?? [];
                $out = [];
                $idx = 1;
                foreach ($rawList as $r) {
                    $out[] = new IrmTargetSystemSnapshotItem(
                        id:                       $idx++,
                        snapshotId:               $snapshotId,
                        rawUserIdentifier:        $r['raw_user_identifier'],
                        rawEntitlementIdentifier: $r['raw_entitlement_identifier'],
                        rawAccountName:           $r['raw_account_name'],
                        rawAccountStatus:         $r['raw_account_status'],
                        rawValidUntil:            $r['raw_valid_until'],
                        matchedUserId:           $r['matched_user_id'],
                        matchedEntitlementId:     $r['matched_entitlement_id'],
                        createdAt:                new DateTimeImmutable(),
                    );
                }
                return $out;
            }
        };

        $ci = $this->createTestCi(5, 'CI-APP-SAP', 'SAP Finance', 2);

        $cmdbRepo = new class($ci) extends CmdbRepository {
            public function __construct(private ConfigurationItem $ci) {}
            public function findById(int $id): ?ConfigurationItem { return $id === 5 ? $this->ci : null; }
        };

        $irmRepo = new class($entitlements) extends IrmRepository {
            public function __construct(private array $ents) {}
            public function findEntitlementsByCi(int $ciId): array { return $ciId === 5 ? $this->ents : []; }
        };

        $userRepo = new class($users) extends UserRepository {
            public function __construct(private array $users) {}
            public function findAll(): array { return array_values($this->users); }
        };

        // Mock CSV parser returning 3 rows:
        // 1. max.mustermann@company.com -> SAP_FI_ADMIN (matched user & matched entitlement)
        // 2. erika.muster@company.com -> SAP_FI_READER (matched user & matched entitlement)
        // 3. ex-employee@other.org -> SAP_FI_READER (ORPHAN user, matched entitlement)
        $csvParser = new class extends CsvParser {
            public function parseFile(string $filePath): array {
                return [
                    'headers' => ['mail', 'group', 'name', 'status'],
                    'rows' => [
                        ['mail' => 'max.mustermann@company.com', 'group' => 'SAP_FI_ADMIN', 'name' => 'Max Mustermann', 'status' => 'ACTIVE'],
                        ['mail' => 'erika.muster@company.com', 'group' => 'SAP_FI_READER', 'name' => 'Erika Muster', 'status' => 'ACTIVE'],
                        ['mail' => 'ex-employee@other.org', 'group' => 'SAP_FI_READER', 'name' => 'Ex Employee', 'status' => 'ACTIVE'],
                    ]
                ];
            }
        };

        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);

        $service = new IrmTargetSystemService(
            pdo:              $mockPdo,
            targetSystemRepo: $targetRepo,
            irmRepo:          $irmRepo,
            cmdbRepo:         $cmdbRepo,
            userRepo:         $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
            csvParser:        $csvParser,
        );

        $snapshot = $service->importSnapshotFromCsv(
            ciId:             5,
            templateId:       1,
            name:             'Q4 Ist-Export',
            snapshotDate:     '2026-10-25',
            filename:         'export.csv',
            filePath:         '/tmp/dummy.csv',
            importedByUserId: 1,
        );

        $this->assertEquals(5, $snapshot->ciId);
        $this->assertEquals(3, $snapshot->totalRecords);

        $items = $targetRepo->findSnapshotItems($snapshot->id);
        $this->assertEquals(3, count($items));
        $this->assertEquals(10, $items[0]->matchedUserId);
        $this->assertEquals(101, $items[0]->matchedEntitlementId);
        $this->assertEquals(20, $items[1]->matchedUserId);
        $this->assertEquals(102, $items[1]->matchedEntitlementId);
        $this->assertEquals(null, $items[2]->matchedUserId); // Orphan!
    }

    public function testSollIstReconciliationFourDeltaStates(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function prepare(string $query, array $options = []): \PDOStatement {
                return new class extends \PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
                };
            }
        };

        // Snapshot items:
        // 1. user=10, ent=101 (In Soll & in Ist -> CONFORM)
        // 2. user=20, ent=101 (NOT in Soll, in Ist -> UNAUTHORIZED)
        // 3. user=null, ent=101 (Orphan account -> ORPHAN)
        $snapshotItems = [
            new IrmTargetSystemSnapshotItem(1, 1, 'max.mustermann@company.com', 'SAP_FI_ADMIN', 'Max M', 'ACTIVE', null, 10, 101, new DateTimeImmutable()),
            new IrmTargetSystemSnapshotItem(2, 1, 'erika.muster@company.com', 'SAP_FI_ADMIN', 'Erika M', 'ACTIVE', null, 20, 101, new DateTimeImmutable()),
            new IrmTargetSystemSnapshotItem(3, 1, 'orphan@test.org', 'SAP_FI_ADMIN', 'Ghost User', 'ACTIVE', null, null, 101, new DateTimeImmutable()),
        ];

        // Soll:
        // user=10 has ent=101 (active ue #500)
        // user=30 has ent=102 (active ue #501, NOT in snapshot -> MISSING)
        $activeSollUes = [
            new IrmUserEntitlement(500, 10, 101, IrmAssignmentType::POSITION_BASED, 1, null, IrmEntitlementStatus::ACTIVE, '2026-01-01', null, null, null, new DateTimeImmutable(), new DateTimeImmutable()),
            new IrmUserEntitlement(501, 30, 102, IrmAssignmentType::DIRECT_EXCEPTION, null, null, IrmEntitlementStatus::ACTIVE, '2026-01-01', null, null, null, new DateTimeImmutable(), new DateTimeImmutable()),
        ];

        $targetRepo = new class($mockPdo, $snapshotItems) extends IrmTargetSystemRepository {
            public function __construct(PDO $pdo, private array $items) { parent::__construct($pdo); }
            public function findSnapshotById(int $id): ?IrmTargetSystemSnapshot {
                return new IrmTargetSystemSnapshot($id, 5, 1, 'Snap', 1, '2026-10-25', 'f.csv', 3, 2, 1, null, new DateTimeImmutable());
            }
            public function findSnapshotItems(int $snapshotId): array {
                return $this->items;
            }
        };

        $irmRepo = new class($activeSollUes) extends IrmRepository {
            public function __construct(private array $ues) {}
            public function findActiveUserEntitlementsByCi(int $ciId): array {
                return $this->ues;
            }
        };

        $cmdbRepo = new class extends CmdbRepository { public function __construct() {} };
        $userRepo = new class extends UserRepository { public function __construct() {} };
        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);

        $service = new IrmTargetSystemService(
            pdo:              $mockPdo,
            targetSystemRepo: $targetRepo,
            irmRepo:          $irmRepo,
            cmdbRepo:         $cmdbRepo,
            userRepo:         $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
        );

        $reconciled = $service->reconcileSollIst(5, 1);

        $this->assertEquals(4, count($reconciled), 'Must produce exactly 4 items for the 4 states');

        $byDelta = [];
        foreach ($reconciled as $r) {
            $byDelta[$r['delta_status']->value][] = $r;
        }

        $this->assertTrue(isset($byDelta['conform']), 'Must detect conform item');
        $this->assertEquals(10, $byDelta['conform'][0]['user_id']);
        $this->assertEquals(500, $byDelta['conform'][0]['user_entitlement_id']);

        $this->assertTrue(isset($byDelta['unauthorized']), 'Must detect unauthorized item');
        $this->assertEquals(20, $byDelta['unauthorized'][0]['user_id']);
        $this->assertEquals(null, $byDelta['unauthorized'][0]['user_entitlement_id']);

        $this->assertTrue(isset($byDelta['orphan']), 'Must detect orphan account');
        $this->assertEquals(null, $byDelta['orphan'][0]['user_id']);
        $this->assertEquals('orphan@test.org', $byDelta['orphan'][0]['target_user_identifier']);

        $this->assertTrue(isset($byDelta['missing']), 'Must detect missing item');
        $this->assertEquals(30, $byDelta['missing'][0]['user_id']);
        $this->assertEquals(102, $byDelta['missing'][0]['entitlement_id']);
    }

    public function testSollIstCampaignCreation(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function rollBack(): bool { return true; }
        };

        $ci = $this->createTestCi(5, 'CI-05', 'App', 3);
        $user = $this->createTestUser(2, 'Reviewer', 'User', 'rev@company.com', 'rev');

        $insertedCampaignId = 88;
        $insertedItems = [];

        $irmRepo = new class($insertedItems) extends IrmRepository {
            public function __construct(public array &$items) {}
            public function insertCampaign(CreateCertificationCampaignDto $dto): int {
                return 88;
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
                $id = count($this->items) + 1;
                $this->items[] = [
                    'id'           => $id,
                    'campaign_id'  => $campaignId,
                    'delta_status' => $deltaStatus,
                    'user_id'      => $userId,
                ];
                return $id;
            }
            public function findCampaignById(int $id): ?IrmCertificationCampaign {
                return new IrmCertificationCampaign(
                    id: 88, name: 'Soll-Ist Test Campaign', ciId: 5, reviewerId: 2, deadline: '2026-11-20',
                    status: IrmCampaignStatus::ACTIVE, createdAt: new DateTimeImmutable(),
                    campaignType: IrmCampaignType::SOLL_IST, targetSnapshotId: 10
                );
            }
        };

        $dummyClock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $dummyAuditLogger = new AuditLoggerService(new class extends AuditLogRepository { public function __construct() {} public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; } }, $dummyClock);

        $targetService = new class($mockPdo, $dummyAuditLogger, $dummyClock) extends IrmTargetSystemService {
            public function __construct(PDO $pdo, AuditLoggerService $logger, ClockInterface $clock) {
                parent::__construct($pdo, new class($pdo) extends IrmTargetSystemRepository {}, new class($pdo) extends IrmRepository {}, new class extends CmdbRepository { public function __construct() {} }, new class extends UserRepository { public function __construct() {} }, $logger, $clock);
            }
            public function reconcileSollIst(int $ciId, int $snapshotId): array {
                return [
                    ['delta_status' => IrmDeltaStatus::UNAUTHORIZED, 'user_id' => 10, 'entitlement_id' => 101, 'user_entitlement_id' => null, 'snapshot_item_id' => 1, 'target_user_identifier' => 'u1', 'target_entitlement_identifier' => 'e1', 'target_account_name' => 'Name 1'],
                    ['delta_status' => IrmDeltaStatus::ORPHAN, 'user_id' => null, 'entitlement_id' => 101, 'user_entitlement_id' => null, 'snapshot_item_id' => 2, 'target_user_identifier' => 'u2', 'target_entitlement_identifier' => 'e1', 'target_account_name' => 'Name 2'],
                ];
            }
        };

        $cmdbRepo = new class($ci) extends CmdbRepository {
            public function __construct(private ConfigurationItem $ci) {}
            public function findById(int $id): ?ConfigurationItem { return $this->ci; }
        };

        $userRepo = new class($user) extends UserRepository {
            public function __construct(private User $u) {}
            public function findById(int $id): ?User { return $this->u; }
        };

        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);
        $ticketRepo = new class extends TicketRepository { public function __construct() {} };

        $irmService = new IrmService(
            pdo:                 $mockPdo,
            irmRepository:       $irmRepo,
            ticketRepository:    $ticketRepo,
            cmdbRepository:      $cmdbRepo,
            userRepository:      $userRepo,
            auditLogger:         $auditLogger,
            clock:               $clock,
            eventDispatcher:     null,
            targetSystemService: $targetService,
        );

        $campaign = $irmService->createCampaign(
            new CreateCertificationCampaignDto(
                name:             'Soll-Ist Test Campaign',
                ciId:             5,
                reviewerId:       2,
                deadline:         '2026-11-20',
                campaignType:     IrmCampaignType::SOLL_IST,
                targetSnapshotId: 10,
            ),
            actorUserId: 1
        );

        $this->assertEquals(IrmCampaignType::SOLL_IST, $campaign->campaignType);
        $this->assertEquals(10, $campaign->targetSnapshotId);
        $this->assertEquals(2, count($insertedItems));
    }

    public function testSollIstDecisionsAndRevocationTicketCreation(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function rollBack(): bool { return true; }
        };

        $ci = $this->createTestCi(5, 'CI-SAP-01', 'SAP Finance', 44);

        // An unauthorized item without user_entitlement_id
        $unauthorizedItem = new IrmCertificationItem(
            id:                           77,
            campaignId:                   10,
            userEntitlementId:            null,
            decision:                     IrmDecision::PENDING,
            comment:                      null,
            decidedAt:                    null,
            decidedBy:                    null,
            userId:                       20,
            userName:                     'Erika Muster',
            userEmail:                    'erika.muster@company.com',
            entitlementName:              'SAP_FI_POST',
            entitlementIdentifier:        'SAP_FI_POST',
            deltaStatus:                  IrmDeltaStatus::UNAUTHORIZED,
        );

        $decidedItems = [];
        $irmRepo = new class($unauthorizedItem, $decidedItems) extends IrmRepository {
            public function __construct(private IrmCertificationItem $item, public array &$decided) {}
            public function findCampaignById(int $id): ?IrmCertificationCampaign {
                return new IrmCertificationCampaign($id, 'Review Q4', 5, 2, '2026-11-30', IrmCampaignStatus::ACTIVE, new DateTimeImmutable());
            }
            public function findCertificationItemById(int $itemId): ?IrmCertificationItem {
                return $this->item;
            }
            public function decideCertificationItem(int $itemId, IrmDecision $decision, ?string $comment, int $decidedByUserId, DateTimeImmutable $decidedAt, bool $isOverride = false): void {
                $this->decided[$itemId] = ['decision' => $decision, 'comment' => $comment, 'is_override' => $isOverride];
            }
            public function findUserEntitlementById(int $id): ?IrmUserEntitlement { return null; }
            public function checkAndUpdateCampaignCompletion(int $campaignId): void {}
        };

        $createdTickets = [];
        $ticketRepo = new class($createdTickets) extends TicketRepository {
            public function __construct(public array &$tickets) {}
            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId,
                ?int $assignedAgentId, string $title, string $description, string $category,
                \App\Enums\TicketStatus $status, Impact $impact, Urgency $urgency, Priority $priority,
                ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1
            ): int {
                $id = 999;
                $this->tickets[] = [
                    'id'          => $id,
                    'agent_id'    => $assignedAgentId,
                    'title'       => $title,
                    'description' => $description,
                ];
                return $id;
            }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
        };

        $cmdbRepo = new class($ci) extends CmdbRepository {
            public function __construct(private ConfigurationItem $ci) {}
            public function findById(int $id): ?ConfigurationItem { return $this->ci; }
        };

        $userRepo = new class extends UserRepository { public function __construct() {} };
        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);

        $service = new IrmService(
            pdo:              $mockPdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository:   $cmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
        );

        $service->decideCertificationItem(new DecideCertificationItemDto(
            campaignId: 10,
            itemId:     77,
            reviewerId: 2,
            decision:   IrmDecision::REVOKED,
            comment:    'Wildwuchs festgestellt, sofort entziehen',
        ));

        $this->assertEquals(IrmDecision::REVOKED, $decidedItems[77]['decision']);
        $this->assertEquals(1, count($createdTickets), 'Must generate revocation ticket for access manager');
        $this->assertEquals(44, $createdTickets[0]['agent_id'], 'Assigned to application access manager');
        $this->assertTrue(str_contains($createdTickets[0]['title'], 'Unberechtigte Berechtigung entziehen'));
    }

    public function testRegularizationOfUnauthorizedEntitlement(): void
    {
        $mockPdo = new class extends PDO {
            public int $lastId = 888;
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function rollBack(): bool { return true; }
            public function prepare(string $query, array $options = []): \PDOStatement {
                return new class extends \PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                };
            }
            public function lastInsertId(?string $name = null): string {
                return (string) $this->lastId;
            }
        };

        $unauthorizedItem = new IrmCertificationItem(
            id:                           90,
            campaignId:                   10,
            userEntitlementId:            null,
            decision:                     IrmDecision::PENDING,
            comment:                      null,
            decidedAt:                    null,
            decidedBy:                    null,
            userId:                       20,
            userName:                     'Erika Muster',
            userEmail:                    'erika.muster@company.com',
            entitlementName:              'SAP_FI_POST',
            entitlementIdentifier:        'SAP_FI_POST',
            deltaStatus:                  IrmDeltaStatus::UNAUTHORIZED,
            entitlementId:                101,
        );

        $regularizedItems = [];
        $irmRepo = new class($unauthorizedItem, $regularizedItems) extends IrmRepository {
            public function __construct(private IrmCertificationItem $item, public array &$regs) {}
            public function findCampaignById(int $id): ?IrmCertificationCampaign {
                return new IrmCertificationCampaign($id, 'Review Q4', 5, 2, '2026-11-30', IrmCampaignStatus::ACTIVE, new DateTimeImmutable());
            }
            public function findCertificationItemById(int $itemId): ?IrmCertificationItem {
                return $this->item;
            }
            public function regularizeCertificationItem(int $itemId, int $regularizedUserEntitlementId, int $decidedByUserId, DateTimeImmutable $decidedAt, ?string $comment = null, bool $isOverride = false): void {
                $this->regs[$itemId] = [
                    'ue_id'       => $regularizedUserEntitlementId,
                    'user_id'     => $decidedByUserId,
                    'comment'     => $comment,
                    'is_override' => $isOverride,
                ];
            }
            public function checkAndUpdateCampaignCompletion(int $campaignId): void {}
        };

        $ticketRepo = new class extends TicketRepository { public function __construct() {} };
        $cmdbRepo = new class extends CmdbRepository { public function __construct() {} };
        $userRepo = new class extends UserRepository { public function __construct() {} };
        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);

        $service = new IrmService(
            pdo:              $mockPdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository:   $cmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
        );

        $service->regularizeCertificationItem(new RegularizeCertificationItemDto(
            campaignId:    10,
            itemId:        90,
            reviewerId:    2,
            validUntil:    '2027-04-30',
            justification: 'Genehmigtes Sonderprojekt Migration',
        ));

        $this->assertTrue(isset($regularizedItems[90]), 'Item must be marked as regularized');
        $this->assertEquals(888, $regularizedItems[90]['ue_id']);
        $this->assertEquals('Genehmigtes Sonderprojekt Migration', $regularizedItems[90]['comment']);
    }

    public function testCompletedCampaignBlocksDecisions(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function rollBack(): bool { return true; }
        };

        $item = new IrmCertificationItem(
            id:                95,
            campaignId:        20,
            userEntitlementId: 100,
            decision:          IrmDecision::PENDING,
            comment:           null,
            decidedAt:         null,
            decidedBy:         null,
        );

        $completedCampaign = new IrmCertificationCampaign(20, 'Abgeschlossene Kampagne', 1, 2, '2026-10-01', IrmCampaignStatus::COMPLETED, new DateTimeImmutable());

        $irmRepo = new class($completedCampaign, $item) extends IrmRepository {
            public function __construct(private IrmCertificationCampaign $camp, private IrmCertificationItem $item) {}
            public function findCampaignById(int $id): ?IrmCertificationCampaign { return $this->camp; }
            public function findCertificationItemById(int $itemId): ?IrmCertificationItem { return $this->item; }
        };

        $ticketRepo = new class extends TicketRepository { public function __construct() {} };
        $cmdbRepo = new class extends CmdbRepository { public function __construct() {} };
        $userRepo = new class extends UserRepository { public function __construct() {} };
        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);

        $service = new IrmService(
            pdo:              $mockPdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository:   $cmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
        );

        $caught = false;
        try {
            $service->decideCertificationItem(new DecideCertificationItemDto(
                campaignId: 20,
                itemId:     95,
                reviewerId: 2,
                decision:   IrmDecision::CONFIRMED,
            ));
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'bereits abgeschlossen oder storniert'));
        }
        $this->assertTrue($caught, 'decideCertificationItem must reject completed campaign');

        $caughtRegularize = false;
        try {
            $service->regularizeCertificationItem(new RegularizeCertificationItemDto(
                campaignId:    20,
                itemId:        95,
                reviewerId:    2,
                validUntil:    '2027-01-01',
                justification: 'Verspätete Ausnahme',
            ));
        } catch (ValidationException $e) {
            $caughtRegularize = true;
            $this->assertTrue(str_contains($e->getMessage(), 'bereits abgeschlossen oder storniert'));
        }
        $this->assertTrue($caughtRegularize, 'regularizeCertificationItem must reject completed campaign');
    }

    public function testResetCertificationItemTakesItemBackToPending(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function rollBack(): bool { return true; }
        };

        $item = new IrmCertificationItem(
            id:                96,
            campaignId:        30,
            userEntitlementId: 101,
            decision:          IrmDecision::REVOKED,
            comment:           'Falscher Entzug',
            decidedAt:         new DateTimeImmutable(),
            decidedBy:         2,
        );

        $activeCampaign = new IrmCertificationCampaign(30, 'Laufende Kampagne', 1, 2, '2026-11-30', IrmCampaignStatus::ACTIVE, new DateTimeImmutable());

        $resetCalled = false;
        $irmRepo = new class($activeCampaign, $item, $resetCalled) extends IrmRepository {
            public function __construct(private IrmCertificationCampaign $camp, private IrmCertificationItem $item, public bool &$resetCalled) {}
            public function findCampaignById(int $id): ?IrmCertificationCampaign { return $this->camp; }
            public function findCertificationItemById(int $itemId): ?IrmCertificationItem { return $this->item; }
            public function resetCertificationItem(int $itemId): void {
                $this->resetCalled = true;
            }
            public function findUserEntitlementById(int $id): ?IrmUserEntitlement {
                return new IrmUserEntitlement(
                    id: 101, userId: 5, entitlementId: 1, assignmentType: IrmAssignmentType::POSITION_BASED,
                    sourcePositionId: 1, ticketId: null, status: IrmEntitlementStatus::PENDING_REVOCATION,
                    validFrom: '2026-01-01', validUntil: null, lastCertifiedAt: null, lastCertifiedBy: null,
                    createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable()
                );
            }
            public function updateUserEntitlementStatus(int $userEntitlementId, IrmEntitlementStatus $status): void {}
            public function checkAndUpdateCampaignCompletion(int $campaignId): void {}
        };

        $ticketRepo = new class extends TicketRepository { public function __construct() {} };
        $cmdbRepo = new class extends CmdbRepository { public function __construct() {} };
        $userRepo = new class extends UserRepository { public function __construct() {} };
        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int { return 1; }
        };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);

        $service = new IrmService(
            pdo:              $mockPdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            cmdbRepository:   $cmdbRepo,
            userRepository:   $userRepo,
            auditLogger:      $auditLogger,
            clock:            $clock,
        );

        $service->decideCertificationItem(new DecideCertificationItemDto(
            campaignId: 30,
            itemId:     96,
            reviewerId: 2,
            decision:   IrmDecision::PENDING,
        ));

        $this->assertTrue($resetCalled, 'resetCertificationItem must be called when decision is PENDING');
    }
}
