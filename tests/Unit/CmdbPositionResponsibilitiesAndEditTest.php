<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateConfigurationItemDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\OrgPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Services\AuditLoggerService;
use App\Services\CmdbService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

final class CmdbPositionResponsibilitiesAndEditTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        echo "⏳ Starte Tests für CMDB: Bearbeitung & Stellen-Verantwortlichkeiten...\n";

        $this->testConfigurationItemModelLabelsAndPositions();
        $this->testConfigurationItemFromDatabaseRow();
        $this->testCmdbServiceUpdateCiSuccess();
        $this->testCmdbServiceUpdateCiValidationFailures();
        $this->testCmdbServiceCreateCiWithPositionsAndResolution();
        $this->testFindResponsibleCisForUser();
        $this->testMigrationFilesIntegrity();

        echo "✅ [OK] CmdbPositionResponsibilitiesAndEditTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    public function testConfigurationItemModelLabelsAndPositions(): void
    {
        $now = new DateTimeImmutable();

        // 1. CI with positions set
        $ciWithPositions = new ConfigurationItem(
            id: 1,
            ciNumber: 'CI-SRV-001',
            name: 'Production DB Server',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: 10,
            ownerName: 'Max Mustermann',
            location: 'RZ-1',
            ipAddress: '10.0.1.10',
            attributes: ['os' => 'Linux'],
            createdAt: $now,
            updatedAt: $now,
            businessOwnerPositionId: 5,
            businessOwnerPositionName: 'Leitung IT-Betrieb',
            businessOwnerPositionCode: 'POS-IT-OPS',
            technicalOwnerPositionId: 6,
            technicalOwnerPositionName: 'Senior Systemadministrator',
            technicalOwnerPositionCode: 'POS-SYS-ADMIN',
            accessManagerPositionId: 7,
            accessManagerPositionName: 'Berechtigungsmanagement IT',
            accessManagerPositionCode: 'POS-SEC-MGR',
        );

        $this->assertSame('Leitung IT-Betrieb (POS-IT-OPS)', $ciWithPositions->getFachverantwortlicherLabel(), 'Fachverantwortlicher label with position');
        $this->assertSame('Senior Systemadministrator (POS-SYS-ADMIN)', $ciWithPositions->getTechnischerVerantwortlicherLabel(), 'Technischer Verantwortlicher label with position');
        $this->assertSame('Berechtigungsmanagement IT (POS-SEC-MGR)', $ciWithPositions->getBerechtigungsmanagerLabel(), 'Berechtigungsmanager label with position');

        // 2. CI without positions, fallback to user names
        $ciWithUsersOnly = new ConfigurationItem(
            id: 2,
            ciNumber: 'CI-SRV-002',
            name: 'Staging Server',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: 10,
            ownerName: 'Max Mustermann',
            location: 'RZ-1',
            ipAddress: '10.0.1.11',
            attributes: null,
            createdAt: $now,
            updatedAt: $now,
            businessOwnerName: 'Erika Musterfrau',
            accessManagerName: 'Security Team',
        );

        $this->assertSame('Erika Musterfrau', $ciWithUsersOnly->getFachverantwortlicherLabel(), 'Fachverantwortlicher fallback to businessOwnerName');
        $this->assertSame('Max Mustermann', $ciWithUsersOnly->getTechnischerVerantwortlicherLabel(), 'Technischer Verantwortlicher fallback to ownerName');
        $this->assertSame('Security Team', $ciWithUsersOnly->getBerechtigungsmanagerLabel(), 'Berechtigungsmanager fallback to accessManagerName');

        // 3. CI with nothing set
        $ciEmpty = new ConfigurationItem(
            id: 3,
            ciNumber: 'CI-SRV-003',
            name: 'Test Server',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            ownerName: null,
            location: null,
            ipAddress: null,
            attributes: null,
            createdAt: $now,
            updatedAt: $now,
        );

        $this->assertSame('—', $ciEmpty->getFachverantwortlicherLabel(), 'Fachverantwortlicher fallback when empty');
        $this->assertSame('—', $ciEmpty->getTechnischerVerantwortlicherLabel(), 'Technischer Verantwortlicher fallback when empty');
        $this->assertSame('—', $ciEmpty->getBerechtigungsmanagerLabel(), 'Berechtigungsmanager fallback when empty');
    }

    public function testConfigurationItemFromDatabaseRow(): void
    {
        $row = [
            'id'                             => 42,
            'ci_number'                      => 'CI-APP-ERP',
            'name'                           => 'Enterprise ERP',
            'type'                           => 'software',
            'status'                         => 'operational',
            'owner_id'                       => 3,
            'owner_name'                     => null,
            'first_name'                     => 'Hans',
            'last_name'                      => 'Techniker',
            'location'                       => 'Cloud EU',
            'ip_address'                     => '10.10.0.1',
            'attributes'                     => json_encode(['tier' => 'critical']),
            'created_at'                     => '2026-10-01 12:00:00',
            'updated_at'                     => '2026-10-25 08:30:00',
            'asset_tag'                      => 'TAG-ERP-01',
            'barcode_data'                   => 'BC-999',
            'business_owner_id'              => 5,
            'bo_first_name'                  => 'Klaus',
            'bo_last_name'                   => 'Fachchef',
            'access_manager_id'              => 7,
            'am_first_name'                  => 'Anna',
            'am_last_name'                   => 'Rechte',
            'business_owner_position_id'     => 101,
            'business_owner_position_name'   => 'Leitung Rechnungswesen',
            'business_owner_position_code'   => 'POS-ACC-HEAD',
            'technical_owner_position_id'    => 102,
            'technical_owner_position_name'  => 'Leitung IT-Betrieb',
            'technical_owner_position_code'  => 'POS-IT-LEAD',
            'access_manager_position_id'     => 103,
            'access_manager_position_name'   => 'IAM Spezialist',
            'access_manager_position_code'   => 'POS-IAM-SPEC',
        ];

        $ci = ConfigurationItem::fromDatabaseRow($row);

        $this->assertSame(42, $ci->id, 'CI ID parsed');
        $this->assertSame('CI-APP-ERP', $ci->ciNumber, 'CI Number parsed');
        $this->assertSame(101, $ci->businessOwnerPositionId, 'businessOwnerPositionId parsed');
        $this->assertSame('Leitung Rechnungswesen', $ci->businessOwnerPositionName, 'businessOwnerPositionName parsed');
        $this->assertSame('POS-ACC-HEAD', $ci->businessOwnerPositionCode, 'businessOwnerPositionCode parsed');
        $this->assertSame(102, $ci->technicalOwnerPositionId, 'technicalOwnerPositionId parsed');
        $this->assertSame(103, $ci->accessManagerPositionId, 'accessManagerPositionId parsed');
        $this->assertSame('Leitung Rechnungswesen (POS-ACC-HEAD)', $ci->getFachverantwortlicherLabel(), 'Label Fachverantwortlicher');
        $this->assertSame('Leitung IT-Betrieb (POS-IT-LEAD)', $ci->getTechnischerVerantwortlicherLabel(), 'Label Technischer Verantwortlicher');
        $this->assertSame('IAM Spezialist (POS-IAM-SPEC)', $ci->getBerechtigungsmanagerLabel(), 'Label Berechtigungsmanager');
    }

    public function testCmdbServiceUpdateCiSuccess(): void
    {
        $now = new DateTimeImmutable();
        $existingCi = new ConfigurationItem(
            id: 10,
            ciNumber: 'CI-SRV-OLD',
            name: 'Alter Server',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: 1,
            ownerName: 'Admin User',
            location: 'Alt-RZ',
            ipAddress: '10.0.0.1',
            attributes: ['ram' => 16],
            createdAt: $now,
            updatedAt: $now,
            assetTag: 'TAG-OLD-10',
            businessOwnerPositionId: 1,
            technicalOwnerPositionId: 2,
            accessManagerPositionId: 3,
        );

        $mockRepo = new class($existingCi) extends CmdbRepository {
            public ?UpdateConfigurationItemDto $lastUpdateDto = null;
            public function __construct(private ConfigurationItem $currentCi) {}
            public function findById(int $id): ?ConfigurationItem {
                if ($this->lastUpdateDto !== null && $this->lastUpdateDto->id === $id) {
                    return new ConfigurationItem(
                        id: $id,
                        ciNumber: $this->lastUpdateDto->ciNumber,
                        name: $this->lastUpdateDto->name,
                        type: $this->lastUpdateDto->type,
                        status: $this->lastUpdateDto->status,
                        ownerId: $this->lastUpdateDto->ownerId,
                        ownerName: 'Resolved Tech',
                        location: $this->lastUpdateDto->location,
                        ipAddress: $this->lastUpdateDto->ipAddress,
                        attributes: $this->lastUpdateDto->attributes,
                        createdAt: new DateTimeImmutable(),
                        updatedAt: new DateTimeImmutable(),
                        assetTag: $this->lastUpdateDto->assetTag,
                        barcodeData: $this->lastUpdateDto->barcodeData,
                        businessOwnerPositionId: $this->lastUpdateDto->businessOwnerPositionId,
                        businessOwnerPositionName: 'Neue Fach-Stelle',
                        businessOwnerPositionCode: 'POS-NEW-FACH',
                        technicalOwnerPositionId: $this->lastUpdateDto->technicalOwnerPositionId,
                        technicalOwnerPositionName: 'Neue Tech-Stelle',
                        technicalOwnerPositionCode: 'POS-NEW-TECH',
                        accessManagerPositionId: $this->lastUpdateDto->accessManagerPositionId,
                        accessManagerPositionName: 'Neue AM-Stelle',
                        accessManagerPositionCode: 'POS-NEW-AM',
                    );
                }
                return $id === $this->currentCi->id ? $this->currentCi : null;
            }
            public function findByCiNumber(string $num): ?ConfigurationItem {
                return $num === $this->currentCi->ciNumber ? $this->currentCi : null;
            }
            public function findByAssetTag(string $tag): ?ConfigurationItem {
                return $tag === $this->currentCi->assetTag ? $this->currentCi : null;
            }
            public function updateCi(UpdateConfigurationItemDto $dto): void {
                $this->lastUpdateDto = $dto;
            }
            public function findPrimaryUserIdForPosition(int $positionId): ?int {
                return $positionId === 20 ? 88 : 99;
            }
        };

        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function rollBack(): bool { return true; }
        };

        $auditLogRepo = new class extends AuditLogRepository {
            public array $records = [];
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int {
                $this->records[] = $dto;
                return 1;
            }
        };

        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable { return new DateTimeImmutable(); }
        };

        $auditLogger = new AuditLoggerService($auditLogRepo, $clock);
        $service = new CmdbService($mockPdo, $mockRepo, $auditLogger, $clock);

        $updateDto = new UpdateConfigurationItemDto(
            id: 10,
            ciNumber: 'CI-SRV-NEW',
            name: 'Neuer Servername',
            type: CiType::SERVER,
            status: CiStatus::MAINTENANCE,
            location: 'Neu-RZ Frankfurt',
            ipAddress: '10.0.1.99',
            attributes: ['ram' => 64],
            assetTag: 'TAG-NEW-10',
            barcodeData: 'BC-12345',
            businessOwnerPositionId: 20,
            technicalOwnerPositionId: 21,
            accessManagerPositionId: 22,
        );

        $result = $service->updateCi($updateDto, userId: 1);

        $this->assertNotNull($mockRepo->lastUpdateDto, 'updateCi was executed on repository');
        $this->assertSame('CI-SRV-NEW', $mockRepo->lastUpdateDto->ciNumber, 'CI-Nummer updated');
        $this->assertSame('Neuer Servername', $mockRepo->lastUpdateDto->name, 'Name updated');
        $this->assertSame(CiStatus::MAINTENANCE, $mockRepo->lastUpdateDto->status, 'Status updated');
        $this->assertSame(20, $mockRepo->lastUpdateDto->businessOwnerPositionId, 'businessOwnerPositionId passed');
        $this->assertSame(88, $mockRepo->lastUpdateDto->businessOwnerId, 'businessOwnerId resolved from position');
        $this->assertSame(99, $mockRepo->lastUpdateDto->ownerId, 'technical owner user id resolved from position');
        $this->assertSame('Neue Fach-Stelle (POS-NEW-FACH)', $result->getFachverantwortlicherLabel(), 'Result has updated Fachverantwortlicher');
        $this->assertSame(1, count($auditLogRepo->records), 'Audit log recorded for CI update');
        $this->assertSame('ci_updated', $auditLogRepo->records[0]->action, 'Audit action is ci_updated');
    }

    public function testCmdbServiceUpdateCiValidationFailures(): void
    {
        $now = new DateTimeImmutable();
        $ci1 = new ConfigurationItem(
            id: 1, ciNumber: 'CI-001', name: 'Server 1', type: CiType::SERVER, status: CiStatus::OPERATIONAL,
            ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null,
            createdAt: $now, updatedAt: $now, assetTag: 'TAG-001'
        );
        $ci2 = new ConfigurationItem(
            id: 2, ciNumber: 'CI-002', name: 'Server 2', type: CiType::SERVER, status: CiStatus::OPERATIONAL,
            ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null,
            createdAt: $now, updatedAt: $now, assetTag: 'TAG-002'
        );

        $mockRepo = new class($ci1, $ci2) extends CmdbRepository {
            public function __construct(private ConfigurationItem $ci1, private ConfigurationItem $ci2) {}
            public function findById(int $id): ?ConfigurationItem {
                if ($id === 1) return $this->ci1;
                if ($id === 2) return $this->ci2;
                return null;
            }
            public function findByCiNumber(string $num): ?ConfigurationItem {
                if ($num === 'CI-001') return $this->ci1;
                if ($num === 'CI-002') return $this->ci2;
                return null;
            }
            public function findByAssetTag(string $tag): ?ConfigurationItem {
                if ($tag === 'TAG-001') return $this->ci1;
                if ($tag === 'TAG-002') return $this->ci2;
                return null;
            }
        };

        $mockPdo = new class extends PDO { public function __construct() {} };
        $auditLogRepo = new class extends AuditLogRepository { public function __construct() {} };
        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $service = new CmdbService($mockPdo, $mockRepo, new AuditLoggerService($auditLogRepo, $clock), $clock);

        // 1. Not found
        try {
            $service->updateCi(new UpdateConfigurationItemDto(id: 999, ciNumber: 'X', name: 'X', type: CiType::SERVER, status: CiStatus::OPERATIONAL), 1);
            $this->assertTrue(false, 'Should throw NotFoundException');
        } catch (NotFoundException $e) {
            $this->assertStringContains('nicht gefunden', $e->getMessage(), 'NotFoundException thrown');
        }

        // 2. Empty CI Number
        try {
            $service->updateCi(new UpdateConfigurationItemDto(id: 1, ciNumber: '  ', name: 'X', type: CiType::SERVER, status: CiStatus::OPERATIONAL), 1);
            $this->assertTrue(false, 'Should throw ValidationException for empty CI number');
        } catch (ValidationException $e) {
            $this->assertStringContains('CI-Nummer', $e->getMessage(), 'ValidationException for empty CI number');
        }

        // 3. Duplicate CI Number on another CI
        try {
            $service->updateCi(new UpdateConfigurationItemDto(id: 1, ciNumber: 'CI-002', name: 'X', type: CiType::SERVER, status: CiStatus::OPERATIONAL), 1);
            $this->assertTrue(false, 'Should throw ValidationException for duplicate CI number');
        } catch (ValidationException $e) {
            $this->assertStringContains('wird bereits von einem anderen CI verwendet', $e->getMessage(), 'ValidationException for duplicate CI number');
        }

        // 4. Duplicate Asset Tag on another CI
        try {
            $service->updateCi(new UpdateConfigurationItemDto(id: 1, ciNumber: 'CI-001', name: 'X', type: CiType::SERVER, status: CiStatus::OPERATIONAL, assetTag: 'TAG-002'), 1);
            $this->assertTrue(false, 'Should throw ValidationException for duplicate asset tag');
        } catch (ValidationException $e) {
            $this->assertStringContains('Asset-Tag', $e->getMessage(), 'ValidationException for duplicate asset tag');
        }
    }

    public function testCmdbServiceCreateCiWithPositionsAndResolution(): void
    {
        $mockRepo = new class extends CmdbRepository {
            public ?CreateConfigurationItemDto $insertedWithPositionsDto = null;
            public ?int $resolvedOwner = null;
            public ?int $resolvedBo = null;
            public ?int $resolvedAm = null;
            public function __construct() {}
            public function findByCiNumber(string $num): ?ConfigurationItem { return null; }
            public function findByAssetTag(string $tag): ?ConfigurationItem { return null; }
            public function findPrimaryUserIdForPosition(int $posId): ?int {
                return match($posId) {
                    10 => 100,
                    20 => 200,
                    30 => 300,
                    default => null
                };
            }
            public function insertCiWithPositions(CreateConfigurationItemDto $dto, ?int $resolvedOwnerId = null, ?int $resolvedBusinessOwnerId = null, ?int $resolvedAccessManagerId = null): int {
                $this->insertedWithPositionsDto = $dto;
                $this->resolvedOwner = $resolvedOwnerId;
                $this->resolvedBo = $resolvedBusinessOwnerId;
                $this->resolvedAm = $resolvedAccessManagerId;
                return 42;
            }
            public function findById(int $id): ?ConfigurationItem {
                return new ConfigurationItem(
                    id: 42,
                    ciNumber: 'CI-NEW-POS',
                    name: 'Test With Pos',
                    type: CiType::SERVER,
                    status: CiStatus::OPERATIONAL,
                    ownerId: $this->resolvedOwner,
                    ownerName: 'Resolved Tech User',
                    location: null,
                    ipAddress: null,
                    attributes: null,
                    createdAt: new DateTimeImmutable(),
                    updatedAt: new DateTimeImmutable(),
                    businessOwnerPositionId: 10,
                    technicalOwnerPositionId: 20,
                    accessManagerPositionId: 30,
                );
            }
        };

        $mockPdo = new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function rollBack(): bool { return true; }
        };

        $auditLogRepo = new class extends AuditLogRepository {
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int { return 1; }
        };

        $clock = new class implements ClockInterface { public function now(): DateTimeImmutable { return new DateTimeImmutable(); } };
        $service = new CmdbService($mockPdo, $mockRepo, new AuditLoggerService($auditLogRepo, $clock), $clock);

        $createDto = new CreateConfigurationItemDto(
            ciNumber: 'CI-NEW-POS',
            name: 'Test With Pos',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            businessOwnerPositionId: 10,
            technicalOwnerPositionId: 20,
            accessManagerPositionId: 30,
        );

        $created = $service->createCi($createDto, userId: 1);

        $this->assertSame(42, $created->id, 'Created CI ID');
        $this->assertSame(100, $mockRepo->resolvedBo, 'Business owner user resolved from position');
        $this->assertSame(200, $mockRepo->resolvedOwner, 'Technical owner user resolved from position');
        $this->assertSame(300, $mockRepo->resolvedAm, 'Access manager user resolved from position');
    }

    public function testFindResponsibleCisForUser(): void
    {
        $userPosStmt = new class extends PDOStatement {
            public function __construct() {}
            public function execute(?array $params = null): bool { return true; }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
                return [101]; // User has active position 101
            }
        };

        $ciStmt = new class extends PDOStatement {
            public function __construct() {}
            public function execute(?array $params = null): bool { return true; }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
                $now = '2026-10-25 12:00:00';
                return [
                    [
                        'id' => 1,
                        'ci_number' => 'CI-APP-SAP',
                        'name' => 'SAP FI/CO',
                        'type' => 'software',
                        'status' => 'operational',
                        'owner_id' => 99,
                        'business_owner_id' => 42, // direct business owner
                        'access_manager_id' => 99,
                        'first_name' => 'Tech', 'last_name' => 'Admin', 'owner_email' => 'tech@example.com',
                        'bo_first_name' => 'Max', 'bo_last_name' => 'Mustermann',
                        'am_first_name' => 'IAM', 'am_last_name' => 'Manager',
                        'business_owner_position_id' => null,
                        'business_owner_position_name' => null,
                        'business_owner_position_code' => null,
                        'technical_owner_position_id' => null,
                        'technical_owner_position_name' => null,
                        'technical_owner_position_code' => null,
                        'access_manager_position_id' => null,
                        'access_manager_position_name' => null,
                        'access_manager_position_code' => null,
                        'location' => 'Cloud',
                        'ip_address' => null,
                        'attributes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                        'asset_tag' => null,
                        'barcode_data' => null,
                    ],
                    [
                        'id' => 2,
                        'ci_number' => 'CI-SRV-INFRA',
                        'name' => 'Infrastruktur Server',
                        'type' => 'server',
                        'status' => 'operational',
                        'owner_id' => 42, // direct technical owner
                        'business_owner_id' => 99,
                        'access_manager_id' => 42, // direct access manager
                        'first_name' => 'Max', 'last_name' => 'Mustermann', 'owner_email' => 'max@example.com',
                        'bo_first_name' => 'Business', 'bo_last_name' => 'Lead',
                        'am_first_name' => 'Max', 'am_last_name' => 'Mustermann',
                        'business_owner_position_id' => null,
                        'business_owner_position_name' => null,
                        'business_owner_position_code' => null,
                        'technical_owner_position_id' => null,
                        'technical_owner_position_name' => null,
                        'technical_owner_position_code' => null,
                        'access_manager_position_id' => null,
                        'access_manager_position_name' => null,
                        'access_manager_position_code' => null,
                        'location' => 'RZ-1',
                        'ip_address' => '10.0.0.5',
                        'attributes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                        'asset_tag' => null,
                        'barcode_data' => null,
                    ],
                    [
                        'id' => 3,
                        'ci_number' => 'CI-APP-HR',
                        'name' => 'HR Portal',
                        'type' => 'cloud_service',
                        'status' => 'operational',
                        'owner_id' => 99,
                        'business_owner_id' => 99,
                        'access_manager_id' => 99,
                        'first_name' => 'Admin', 'last_name' => 'User', 'owner_email' => 'admin@example.com',
                        'bo_first_name' => null, 'bo_last_name' => null,
                        'am_first_name' => null, 'am_last_name' => null,
                        'business_owner_position_id' => 101, // position-based business owner!
                        'business_owner_position_name' => 'Leiter Personal',
                        'business_owner_position_code' => 'HR-HEAD',
                        'technical_owner_position_id' => null,
                        'technical_owner_position_name' => null,
                        'technical_owner_position_code' => null,
                        'access_manager_position_id' => null,
                        'access_manager_position_name' => null,
                        'access_manager_position_code' => null,
                        'location' => 'SaaS',
                        'ip_address' => null,
                        'attributes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                        'asset_tag' => null,
                        'barcode_data' => null,
                    ],
                ];
            }
        };

        $mockPdo = new class($userPosStmt, $ciStmt) extends PDO {
            public function __construct(private PDOStatement $posStmt, private PDOStatement $ciStmt) {}
            public function prepare(string $query, array $options = []): PDOStatement {
                if (str_contains($query, 'user_positions')) {
                    return $this->posStmt;
                }
                return $this->ciStmt;
            }
        };

        $repo = new CmdbRepository($mockPdo);
        $result = $repo->findResponsibleCisForUser(42);

        $this->assertSame(2, count($result['business_owner']), '2 CIs in business_owner responsibility');
        $this->assertSame(1, count($result['technical_owner']), '1 CI in technical_owner responsibility');
        $this->assertSame(1, count($result['access_manager']), '1 CI in access_manager responsibility');
        $this->assertSame(4, $result['total_count'], 'Total 4 responsibility assignments');
        $this->assertSame(3, $result['unique_ci_count'], 'Total 3 unique CIs');

        // Check CI 1 (SAP): Direct business owner
        $this->assertSame('CI-APP-SAP', $result['business_owner'][0]['ci']->ciNumber, 'First BO CI is SAP');
        $this->assertTrue($result['business_owner'][0]['is_direct'], 'SAP is directly assigned');
        $this->assertSame('Direkt zugewiesen', $result['business_owner'][0]['assignment'], 'SAP assignment text');

        // Check CI 3 (HR): Position-based business owner
        $this->assertSame('CI-APP-HR', $result['business_owner'][1]['ci']->ciNumber, 'Second BO CI is HR');
        $this->assertTrue($result['business_owner'][1]['is_position'], 'HR is position-assigned');
        $this->assertSame('Über Stelle: Leiter Personal (HR-HEAD)', $result['business_owner'][1]['assignment'], 'HR assignment text');

        // Check CI 2 (Infra): Direct tech owner and direct access manager
        $this->assertSame('CI-SRV-INFRA', $result['technical_owner'][0]['ci']->ciNumber, 'Tech owner CI is Infra');
        $this->assertTrue($result['technical_owner'][0]['is_direct'], 'Infra tech is directly assigned');
        $this->assertSame('CI-SRV-INFRA', $result['access_manager'][0]['ci']->ciNumber, 'Access manager CI is Infra');
        $this->assertTrue($result['access_manager'][0]['is_direct'], 'Infra access manager is directly assigned');
    }

    public function testMigrationFilesIntegrity(): void
    {
        $baseDir = dirname(__DIR__, 2);

        $files = [
            $baseDir . '/database/migrations/031_add_positions_to_cmdb_cis.sql',
            $baseDir . '/database/migrations/mysql/031_add_positions_to_cmdb_cis.sql',
            $baseDir . '/database/migrations/pgsql/031_add_positions_to_cmdb_cis.sql',
            $baseDir . '/database/migrations/sqlsrv/031_add_positions_to_cmdb_cis.sql',
        ];

        foreach ($files as $file) {
            $this->assertTrue(file_exists($file), "Migration file exists: {$file}");
            $sql = (string) file_get_contents($file);
            $this->assertTrue(str_contains($sql, 'business_owner_position_id'), "Has business_owner_position_id in {$file}");
            $this->assertTrue(str_contains($sql, 'technical_owner_position_id'), "Has technical_owner_position_id in {$file}");
            $this->assertTrue(str_contains($sql, 'access_manager_position_id'), "Has access_manager_position_id in {$file}");
        }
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

    private function assertNotNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: not null)");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Suche '{$needle}' in '{$haystack}')");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new CmdbPositionResponsibilitiesAndEditTest())->runAll();
}
