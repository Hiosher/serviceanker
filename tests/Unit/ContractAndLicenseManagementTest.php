<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\Contract\AssignLicenseDto;
use App\DTOs\Contract\CreateContractDto;
use App\DTOs\Contract\CreateSoftwareLicenseDto;
use App\DTOs\Contract\RecordAssetDisposalDto;
use App\DTOs\Contract\UpdateContractDto;
use App\DTOs\Contract\UpdateSoftwareLicenseDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CiRelationType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\LicenseModel;
use App\Enums\SystemModule;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AssetDisposal;
use App\Models\ConfigurationItem;
use App\Models\Contract;
use App\Models\LicenseAssignment;
use App\Models\SoftwareLicense;
use App\Models\User;
use App\Repositories\AssetDisposalRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\ContractRepository;
use App\Repositories\SoftwareLicenseRepository;
use App\Repositories\UserRepository;
use App\Services\AssetDisposalService;
use App\Services\ContractService;
use App\Services\LicenseComplianceService;
use App\Services\ModuleManagementService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockContractPdo')) {
    final class MockContractPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}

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

final class ContractAndLicenseManagementTest
{
    private int $assertions = 0;
    private ClockInterface $clock;
    private DateTimeImmutable $now;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
        $this->now = new DateTimeImmutable('2026-10-31 12:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    public function runAll(): void
    {
        $this->testEnumsPropertiesAndLabels();
        $this->testContractModelCalculations();
        $this->testSoftwareLicenseModelCalculations();
        $this->testLicenseAssignmentAndDisposalModels();
        $this->testCreateContractValidationAndSuccess();
        $this->testUpdateContractValidationAndSuccess();
        $this->testDeleteContract();
        $this->testContractAssetLinkingAndUnlinking();
        $this->testContractCancellationNoticeCheck();
        $this->testCreateLicenseValidationAndSuccess();
        $this->testLicenseAssignmentValidationAndRules();
        $this->testLicenseComplianceQuotientAndOverview();
        $this->testAssetDisposalDin66399AndCiDecommission();
        $this->testModuleToggleAndCliWorkerExecution();

        echo "[OK] ContractAndLicenseManagementTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $message = 'Assertion failed'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    private function assertFalse(bool $condition, string $message = 'Assertion failed'): void
    {
        $this->assertTrue(!$condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $msg = $message !== '' ? $message : sprintf('Expected %s, got %s', var_export($expected, true), var_export($actual, true));
            throw new RuntimeException($msg);
        }
    }

    // ------------------------------------------------------------------------
    // Test 1: Enums
    // ------------------------------------------------------------------------
    public function testEnumsPropertiesAndLabels(): void
    {
        // ContractType
        $this->assertSame('Wartungsvertrag', ContractType::MAINTENANCE->label());
        $this->assertSame('Leasingvertrag', ContractType::LEASING->label());
        $this->assertSame('SaaS-Abonnement', ContractType::SAAS->label());
        $this->assertSame('Rahmenvertrag', ContractType::FRAMEWORK->label());
        $this->assertSame('Supportvereinbarung', ContractType::SUPPORT->label());
        $this->assertSame('badge-info', ContractType::MAINTENANCE->badgeClass());

        // ContractStatus
        $this->assertSame('Aktiv', ContractStatus::ACTIVE->label());
        $this->assertSame('In Kündigung', ContractStatus::TERMINATING->label());
        $this->assertSame('Abgelaufen', ContractStatus::EXPIRED->label());
        $this->assertSame('Gekündigt', ContractStatus::CANCELLED->label());
        $this->assertSame('badge-success', ContractStatus::ACTIVE->badgeClass());
        $this->assertSame('badge-danger', ContractStatus::EXPIRED->badgeClass());

        // LicenseModel
        $this->assertSame('Named User (Benutzer)', LicenseModel::NAMED_USER->label());
        $this->assertSame('Device (Endgerät)', LicenseModel::DEVICE->label());
        $this->assertSame('Per Core (Prozessor-Kerne)', LicenseModel::PER_CORE->label());
        $this->assertSame('Site / Enterprise (Standortlizenz)', LicenseModel::SITE_ENTERPRISE->label());

        // SystemModule
        $module = SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT;
        $this->assertSame('contract_and_license_management', $module->value);
        $this->assertSame('IT-Vertragsmanagement & Lizenz-Compliance (SAM)', $module->label());
        $this->assertSame('briefcase', $module->icon());
        $this->assertSame('module.contract_and_license_management.enabled', $module->settingKey());
        $this->assertSame('MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED', $module->envKey());
        $this->assertTrue(str_contains($module->description(), 'Wartungs-, Leasing- und SaaS-Verträge'));
    }

    // ------------------------------------------------------------------------
    // Test 2: Contract Model
    // ------------------------------------------------------------------------
    public function testContractModelCalculations(): void
    {
        $ref = new DateTimeImmutable('2026-10-31 00:00:00', new DateTimeZone('UTC'));

        // Unbefristeter Vertrag
        $unlimited = new Contract(
            id: 1,
            contractNumber: 'CTR-2026-0001',
            title: 'Unbefristeter Support',
            contractType: ContractType::SUPPORT,
            vendorName: 'Vendor GmbH',
            costCenter: 'KST-100',
            costAmount: 500.0,
            costInterval: 'monthly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: null,
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
            notes: null,
            createdAt: new DateTimeImmutable('2026-01-01'),
            updatedAt: new DateTimeImmutable('2026-01-01'),
        );

        $this->assertSame(null, $unlimited->getCancellationDeadline());
        $this->assertSame(null, $unlimited->getDaysUntilCancellationDeadline($ref));
        $this->assertSame('green', $unlimited->getTrafficLightStatus($ref));

        // Befristeter Vertrag: Enddatum 2027-01-31, Frist 90 Tage
        // Kündigungsstichtag: 2027-01-31 - 90 Tage = 2026-11-02
        // Tage von 2026-10-31 bis 2026-11-02 = 2 Tage -> Rot!
        $contractEnding = new Contract(
            id: 2,
            contractNumber: 'CTR-2026-0002',
            title: 'Firewall Wartung',
            contractType: ContractType::MAINTENANCE,
            vendorName: 'SecCorp',
            costCenter: null,
            costAmount: 12000.0,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-02-01'),
            endDate: new DateTimeImmutable('2027-01-31'),
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 2,
            notes: null,
            createdAt: new DateTimeImmutable('2026-02-01'),
            updatedAt: new DateTimeImmutable('2026-02-01'),
        );

        $deadline = $contractEnding->getCancellationDeadline();
        $this->assertTrue($deadline !== null);
        $this->assertSame('2026-11-02', $deadline->format('Y-m-d'));

        $days = $contractEnding->getDaysUntilCancellationDeadline($ref);
        $this->assertSame(2, $days);
        $this->assertSame('red', $contractEnding->getTrafficLightStatus($ref));

        // Vertrag mit 60 Tagen bis Stichtag -> Gelb
        $contractYellow = new Contract(
            id: 3,
            contractNumber: 'CTR-2026-0003',
            title: 'SaaS Tool',
            contractType: ContractType::SAAS,
            vendorName: 'Cloud SaaS',
            costCenter: null,
            costAmount: 100.0,
            costInterval: 'monthly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: new DateTimeImmutable('2027-03-31'),
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
            notes: null,
            createdAt: new DateTimeImmutable('2026-01-01'),
            updatedAt: new DateTimeImmutable('2026-01-01'),
        );
        $this->assertSame('yellow', $contractYellow->getTrafficLightStatus($ref));

        // Abgelaufener Vertrag -> Grau
        $contractExpired = new Contract(
            id: 4,
            contractNumber: 'CTR-2026-0004',
            title: 'Altes Leasing',
            contractType: ContractType::LEASING,
            vendorName: 'Lease AG',
            costCenter: null,
            costAmount: null,
            costInterval: 'one_time',
            startDate: new DateTimeImmutable('2025-01-01'),
            endDate: new DateTimeImmutable('2026-01-01'),
            cancellationPeriodDays: 30,
            autoRenewalMonths: 0,
            status: ContractStatus::EXPIRED,
            responsibleUserId: 1,
            notes: null,
            createdAt: new DateTimeImmutable('2025-01-01'),
            updatedAt: new DateTimeImmutable('2025-01-01'),
        );
        $this->assertSame('gray', $contractExpired->getTrafficLightStatus($ref));
    }

    // ------------------------------------------------------------------------
    // Test 3: SoftwareLicense Model
    // ------------------------------------------------------------------------
    public function testSoftwareLicenseModelCalculations(): void
    {
        // 10 Seats, 6 zugewiesen -> 4 frei, 60% Auslastung, konform
        $lic = new SoftwareLicense(
            id: 1,
            name: 'Office 365 E5',
            publisher: 'Microsoft',
            licenseModel: LicenseModel::NAMED_USER,
            totalQuantity: 10,
            contractId: 1,
            expiryDate: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
            assignedCount: 6,
        );

        $this->assertSame(4, $lic->getAvailableQuantity());
        $this->assertFalse($lic->isOverbooked());
        $this->assertSame(60.0, $lic->getUtilizationPercentage());
        $this->assertSame('compliant', $lic->getComplianceStatus());

        // 10 Seats, 10 zugewiesen -> 0 frei, 100% Auslastung, exhausted
        $licFull = new SoftwareLicense(
            id: 2,
            name: 'Adobe CC',
            publisher: 'Adobe',
            licenseModel: LicenseModel::NAMED_USER,
            totalQuantity: 10,
            contractId: null,
            expiryDate: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
            assignedCount: 10,
        );
        $this->assertSame(0, $licFull->getAvailableQuantity());
        $this->assertSame('exhausted', $licFull->getComplianceStatus());

        // 10 Seats, 12 zugewiesen -> -2 frei, Überbuchung / Unterlizenzierung!
        $licOver = new SoftwareLicense(
            id: 3,
            name: 'VMware vSphere',
            publisher: 'Broadcom / VMware',
            licenseModel: LicenseModel::PER_CORE,
            totalQuantity: 10,
            contractId: null,
            expiryDate: null,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
            assignedCount: 12,
        );
        $this->assertSame(-2, $licOver->getAvailableQuantity());
        $this->assertTrue($licOver->isOverbooked());
        $this->assertSame(120.0, $licOver->getUtilizationPercentage());
        $this->assertSame('underlicensed', $licOver->getComplianceStatus());
    }

    // ------------------------------------------------------------------------
    // Test 4: LicenseAssignment & AssetDisposal Models
    // ------------------------------------------------------------------------
    public function testLicenseAssignmentAndDisposalModels(): void
    {
        $userAssign = new LicenseAssignment(
            id: 1,
            licenseId: 10,
            userId: 5,
            ciItemId: null,
            assignedAt: new DateTimeImmutable(),
            userName: 'Max Mustermann',
            userEmail: 'max@example.com',
        );
        $this->assertTrue($userAssign->isUserAssignment());
        $this->assertFalse($userAssign->isAssetAssignment());
        $this->assertSame('Max Mustermann', $userAssign->getTargetLabel());

        $ciAssign = new LicenseAssignment(
            id: 2,
            licenseId: 10,
            userId: null,
            ciItemId: 42,
            assignedAt: new DateTimeImmutable(),
            ciName: 'SRV-DB-01',
            ciNumber: 'CI-2026-0042',
        );
        $this->assertFalse($ciAssign->isUserAssignment());
        $this->assertTrue($ciAssign->isAssetAssignment());
        $this->assertSame('CI-2026-0042 – SRV-DB-01', $ciAssign->getTargetLabel());

        $disp = AssetDisposal::fromDatabaseRow([
            'id' => 1,
            'ci_item_id' => 42,
            'disposal_date' => '2026-10-31',
            'disposal_company' => 'Reisswolf Deutschland GmbH',
            'security_level' => 'H-5',
            'certificate_number' => 'VZ-2026-98124',
            'disposed_by_user_id' => 1,
            'created_at' => '2026-10-31 10:00:00',
            'ci_name' => 'Altes Notebook',
            'ci_number' => 'CI-2026-0042',
            'disposed_by_name' => 'Admin User',
        ]);
        $this->assertSame(42, $disp->ciItemId);
        $this->assertSame('H-5', $disp->securityLevel);
        $this->assertSame('Reisswolf Deutschland GmbH', $disp->disposalCompany);
        $this->assertSame('VZ-2026-98124', $disp->certificateNumber);
    }

    // ------------------------------------------------------------------------
    // Test Environment Helper
    // ------------------------------------------------------------------------
    private function createMockEnvironment(): array
    {
        $pdo = new MockContractPdo();
        $contracts = [];
        $assetLinks = [];
        $licenses = [];
        $assignments = [];
        $disposals = [];
        $cis = [
            10 => new ConfigurationItem(
                id: 10,
                ciNumber: 'CI-2026-0010',
                name: 'Core Switch Alpha',
                type: CiType::NETWORK,
                status: CiStatus::OPERATIONAL,
                ownerId: null,
                ownerName: null,
                location: null,
                ipAddress: null,
                attributes: null,
                createdAt: new DateTimeImmutable(),
                updatedAt: new DateTimeImmutable(),
            ),
            20 => new ConfigurationItem(
                id: 20,
                ciNumber: 'CI-2026-0020',
                name: 'Server Node Beta',
                type: CiType::SERVER,
                status: CiStatus::OPERATIONAL,
                ownerId: null,
                ownerName: null,
                location: null,
                ipAddress: null,
                attributes: null,
                createdAt: new DateTimeImmutable(),
                updatedAt: new DateTimeImmutable(),
            ),
        ];
        $auditLogs = [];
        $mailQueue = [];

        $contractRepo = new class($pdo, $contracts, $assetLinks) extends ContractRepository {
            public function __construct(PDO $pdo, private array &$cRef, private array &$linksRef) { parent::__construct($pdo); }
            public function nextContractNumber(?DateTimeImmutable $date = null): string { return 'CTR-2026-0001'; }
            public function insert(CreateContractDto $dto): int
            {
                $id = count($this->cRef) + 1;
                $this->cRef[$id] = new Contract(
                    id: $id,
                    contractNumber: $dto->contractNumber,
                    title: $dto->title,
                    contractType: $dto->contractType,
                    vendorName: $dto->vendorName,
                    costCenter: $dto->costCenter,
                    costAmount: $dto->costAmount,
                    costInterval: $dto->costInterval,
                    startDate: $dto->startDate,
                    endDate: $dto->endDate,
                    cancellationPeriodDays: $dto->cancellationPeriodDays,
                    autoRenewalMonths: $dto->autoRenewalMonths,
                    status: $dto->status,
                    responsibleUserId: $dto->responsibleUserId,
                    notes: $dto->notes,
                    createdAt: new DateTimeImmutable(),
                    updatedAt: new DateTimeImmutable(),
                );
                return $id;
            }
            public function update(UpdateContractDto $dto): bool
            {
                if (!isset($this->cRef[$dto->id])) return false;
                $this->cRef[$dto->id] = new Contract(
                    id: $dto->id,
                    contractNumber: $dto->contractNumber,
                    title: $dto->title,
                    contractType: $dto->contractType,
                    vendorName: $dto->vendorName,
                    costCenter: $dto->costCenter,
                    costAmount: $dto->costAmount,
                    costInterval: $dto->costInterval,
                    startDate: $dto->startDate,
                    endDate: $dto->endDate,
                    cancellationPeriodDays: $dto->cancellationPeriodDays,
                    autoRenewalMonths: $dto->autoRenewalMonths,
                    status: $dto->status,
                    responsibleUserId: $dto->responsibleUserId,
                    notes: $dto->notes,
                    createdAt: $this->cRef[$dto->id]->createdAt,
                    updatedAt: new DateTimeImmutable(),
                );
                return true;
            }
            public function delete(int $id): bool
            {
                unset($this->cRef[$id]);
                return true;
            }
            public function findById(int $id): ?Contract { return $this->cRef[$id] ?? null; }
            public function findByContractNumber(string $num): ?Contract
            {
                foreach ($this->cRef as $c) {
                    if ($c->contractNumber === $num) return $c;
                }
                return null;
            }
            public function findAll(?ContractStatus $status = null, ?ContractType $type = null, ?string $search = null, ?int $limit = null, int $offset = 0, ?bool $hasCosts = null): array
            {
                return array_values($this->cRef);
            }
            public function findActiveContractsWithEndDate(): array
            {
                $res = [];
                foreach ($this->cRef as $c) {
                    if ($c->status === ContractStatus::ACTIVE && $c->endDate !== null) {
                        $res[] = $c;
                    }
                }
                return $res;
            }
            public function linkAsset(int $contractId, int $ciItemId): bool
            {
                $this->linksRef[$contractId][$ciItemId] = true;
                return true;
            }
            public function unlinkAsset(int $contractId, int $ciItemId): bool
            {
                unset($this->linksRef[$contractId][$ciItemId]);
                return true;
            }
            public function isAssetLinked(int $contractId, int $ciItemId): bool
            {
                return isset($this->linksRef[$contractId][$ciItemId]);
            }
            public function getContractsForCi(int $ciItemId): array
            {
                $res = [];
                foreach ($this->linksRef as $cId => $cis) {
                    if (isset($cis[$ciItemId]) && isset($this->cRef[$cId])) {
                        $res[] = $this->cRef[$cId];
                    }
                }
                return $res;
            }
        };

        $licenseRepo = new class($pdo, $licenses, $assignments) extends SoftwareLicenseRepository {
            public function __construct(PDO $pdo, private array &$licRef, private array &$asgnRef) { parent::__construct($pdo); }
            public function insert(CreateSoftwareLicenseDto $dto): int
            {
                $id = count($this->licRef) + 1;
                $this->licRef[$id] = new SoftwareLicense(
                    id: $id,
                    name: $dto->name,
                    publisher: $dto->publisher,
                    licenseModel: $dto->licenseModel,
                    totalQuantity: $dto->totalQuantity,
                    contractId: $dto->contractId,
                    expiryDate: $dto->expiryDate,
                    createdAt: new DateTimeImmutable(),
                    updatedAt: new DateTimeImmutable(),
                    assignedCount: 0,
                );
                return $id;
            }
            public function update(UpdateSoftwareLicenseDto $dto): bool
            {
                if (!isset($this->licRef[$dto->id])) return false;
                $cnt = $this->licRef[$dto->id]->assignedCount;
                $this->licRef[$dto->id] = new SoftwareLicense(
                    id: $dto->id,
                    name: $dto->name,
                    publisher: $dto->publisher,
                    licenseModel: $dto->licenseModel,
                    totalQuantity: $dto->totalQuantity,
                    contractId: $dto->contractId,
                    expiryDate: $dto->expiryDate,
                    createdAt: $this->licRef[$dto->id]->createdAt,
                    updatedAt: new DateTimeImmutable(),
                    assignedCount: $cnt,
                );
                return true;
            }
            public function delete(int $id): bool
            {
                unset($this->licRef[$id]);
                return true;
            }
            public function findById(int $id): ?SoftwareLicense
            {
                if (!isset($this->licRef[$id])) return null;
                $count = $this->countAssignments($id);
                $l = $this->licRef[$id];
                return new SoftwareLicense(
                    id: $l->id,
                    name: $l->name,
                    publisher: $l->publisher,
                    licenseModel: $l->licenseModel,
                    totalQuantity: $l->totalQuantity,
                    contractId: $l->contractId,
                    expiryDate: $l->expiryDate,
                    createdAt: $l->createdAt,
                    updatedAt: $l->updatedAt,
                    assignedCount: $count,
                );
            }
            public function findAll(?string $search = null, ?int $limit = null, int $offset = 0): array
            {
                $res = [];
                foreach (array_keys($this->licRef) as $id) {
                    $res[] = $this->findById($id);
                }
                return $res;
            }
            public function assign(AssignLicenseDto $dto): int
            {
                $id = count($this->asgnRef) + 1;
                $this->asgnRef[$id] = new LicenseAssignment(
                    id: $id,
                    licenseId: $dto->licenseId,
                    userId: $dto->userId,
                    ciItemId: $dto->ciItemId,
                    assignedAt: new DateTimeImmutable(),
                    userName: $dto->userId ? 'User #' . $dto->userId : null,
                    ciName: $dto->ciItemId ? 'CI #' . $dto->ciItemId : null,
                );
                return $id;
            }
            public function unassign(int $assignmentId): bool
            {
                unset($this->asgnRef[$assignmentId]);
                return true;
            }
            public function getAssignmentById(int $id): ?LicenseAssignment { return $this->asgnRef[$id] ?? null; }
            public function getAssignments(int $licenseId): array
            {
                $res = [];
                foreach ($this->asgnRef as $a) {
                    if ($a->licenseId === $licenseId) $res[] = $a;
                }
                return $res;
            }
            public function getAssignmentsForCi(int $ciItemId): array
            {
                $res = [];
                foreach ($this->asgnRef as $a) {
                    if ($a->ciItemId === $ciItemId) $res[] = $a;
                }
                return $res;
            }
            public function countAssignments(int $licenseId): int
            {
                return count($this->getAssignments($licenseId));
            }
            public function isAssignedToUser(int $licenseId, int $userId): bool
            {
                foreach ($this->asgnRef as $a) {
                    if ($a->licenseId === $licenseId && $a->userId === $userId) return true;
                }
                return false;
            }
            public function isAssignedToCi(int $licenseId, int $ciItemId): bool
            {
                foreach ($this->asgnRef as $a) {
                    if ($a->licenseId === $licenseId && $a->ciItemId === $ciItemId) return true;
                }
                return false;
            }
        };

        $disposalRepo = new class($pdo, $disposals) extends AssetDisposalRepository {
            public function __construct(PDO $pdo, private array &$dispRef) { parent::__construct($pdo); }
            public function insert(RecordAssetDisposalDto $dto): int
            {
                $id = count($this->dispRef) + 1;
                $this->dispRef[$id] = new AssetDisposal(
                    id: $id,
                    ciItemId: $dto->ciItemId,
                    disposalDate: $dto->disposalDate,
                    disposalCompany: $dto->disposalCompany,
                    securityLevel: $dto->securityLevel,
                    certificateNumber: $dto->certificateNumber,
                    disposedByUserId: $dto->disposedByUserId,
                    createdAt: new DateTimeImmutable(),
                );
                return $id;
            }
            public function findByCiId(int $ciId): ?AssetDisposal
            {
                foreach ($this->dispRef as $d) {
                    if ($d->ciItemId === $ciId) return $d;
                }
                return null;
            }
            public function findById(int $id): ?AssetDisposal { return $this->dispRef[$id] ?? null; }
            public function findAll(): array { return array_values($this->dispRef); }
        };

        $cmdbRepo = new class($pdo, $cis) extends CmdbRepository {
            public function __construct(PDO $pdo, private array &$cisRef) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->cisRef[$id] ?? null; }
            public function updateStatus(int $ciId, CiStatus $status): void
            {
                if (isset($this->cisRef[$ciId])) {
                    $c = $this->cisRef[$ciId];
                    $this->cisRef[$ciId] = new ConfigurationItem(
                        id: $c->id,
                        ciNumber: $c->ciNumber,
                        name: $c->name,
                        type: $c->type,
                        status: $status,
                        ownerId: $c->ownerId,
                        ownerName: $c->ownerName,
                        location: $c->location,
                        ipAddress: $c->ipAddress,
                        attributes: $c->attributes,
                        createdAt: $c->createdAt,
                        updatedAt: new DateTimeImmutable(),
                    );
                }
            }
        };

        $auditLogRepo = new class($pdo, $auditLogs) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$logsRef) { parent::__construct($pdo); }
            public function record(RecordAuditLogDto $dto): int
            {
                $this->logsRef[] = $dto;
                return count($this->logsRef);
            }
        };

        $userRepo = new class($pdo) extends UserRepository {
            public function findById(int $id): ?User
            {
                return new User(
                    id: $id,
                    roleId: 1,
                    role: \App\Enums\UserRole::ADMIN,
                    roleName: 'Administrator',
                    username: 'alex',
                    email: 'alex@serviceanker.local',
                    passwordHash: 'hash',
                    firstName: 'Alex',
                    lastName: 'Admin',
                    department: 'IT',
                    phone: null,
                    isActive: true,
                    isAnonymized: false,
                    anonymizedAt: null,
                    failedLoginAttempts: 0,
                    lockedUntil: null,
                    lastLoginAt: null,
                    createdAt: new DateTimeImmutable(),
                    updatedAt: new DateTimeImmutable(),
                );
            }
        };

        $contractService = new ContractService($pdo, $contractRepo, $auditLogRepo, $userRepo, $this->clock);
        $licenseService = new LicenseComplianceService($pdo, $licenseRepo, $auditLogRepo, $this->clock);
        $disposalService = new AssetDisposalService($pdo, $disposalRepo, $cmdbRepo, $auditLogRepo, $this->clock);

        return [
            'contractService' => $contractService,
            'licenseService'  => $licenseService,
            'disposalService' => $disposalService,
            'contracts'       => &$contracts,
            'licenses'        => &$licenses,
            'assignments'     => &$assignments,
            'disposals'       => &$disposals,
            'cis'             => &$cis,
            'auditLogs'       => &$auditLogs,
        ];
    }

    // ------------------------------------------------------------------------
    // Test 5: Create Contract Validation & Success
    // ------------------------------------------------------------------------
    public function testCreateContractValidationAndSuccess(): void
    {
        $env = $this->createMockEnvironment();
        /** @var ContractService $service */
        $service = $env['contractService'];

        // 1. Validation: Titel zu kurz
        try {
            $service->createContract(new CreateContractDto(
                contractNumber: 'CTR-001',
                title: 'No',
                contractType: ContractType::MAINTENANCE,
                vendorName: 'Vendor',
                costCenter: null,
                costAmount: null,
                costInterval: 'yearly',
                startDate: new DateTimeImmutable('2026-01-01'),
                endDate: null,
                cancellationPeriodDays: 90,
                autoRenewalMonths: 12,
                status: ContractStatus::ACTIVE,
                responsibleUserId: 1,
            ));
            $this->assertTrue(false, 'Should throw ValidationException on short title');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'mindestens 3 Zeichen'));
        }

        // 2. Validation: Enddatum vor Startdatum
        try {
            $service->createContract(new CreateContractDto(
                contractNumber: 'CTR-002',
                title: 'Ungültiges Datum',
                contractType: ContractType::LEASING,
                vendorName: 'Vendor',
                costCenter: null,
                costAmount: null,
                costInterval: 'yearly',
                startDate: new DateTimeImmutable('2026-05-01'),
                endDate: new DateTimeImmutable('2026-01-01'),
                cancellationPeriodDays: 90,
                autoRenewalMonths: 12,
                status: ContractStatus::ACTIVE,
                responsibleUserId: 1,
            ));
            $this->assertTrue(false, 'Should throw ValidationException on end date before start date');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'vor dem Vertragsbeginn'));
        }

        // 3. Erfolgreiche Anlage
        $dto = new CreateContractDto(
            contractNumber: 'CTR-2026-0001',
            title: 'Cisco SmartNet Core-Switches',
            contractType: ContractType::MAINTENANCE,
            vendorName: 'Cisco Systems GmbH',
            costCenter: 'KST-4200',
            costAmount: 14500.00,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: new DateTimeImmutable('2027-01-01'),
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
            notes: '24x7 Vor-Ort-Austausch innerhalb von 4 Stunden.',
        );

        $contract = $service->createContract($dto, actorUserId: 1);
        $this->assertSame(1, $contract->id);
        $this->assertSame('CTR-2026-0001', $contract->contractNumber);
        $this->assertSame('Cisco SmartNet Core-Switches', $contract->title);
        $this->assertSame(14500.00, $contract->costAmount);

        // AuditLog Check
        $lastLog = end($env['auditLogs']);
        $this->assertSame('contract_created', $lastLog->action);
        $this->assertSame('contract', $lastLog->entityType);
        $this->assertSame(1, $lastLog->entityId);
    }

    // ------------------------------------------------------------------------
    // Test 6: Update Contract Validation & Success
    // ------------------------------------------------------------------------
    public function testUpdateContractValidationAndSuccess(): void
    {
        $env = $this->createMockEnvironment();
        /** @var ContractService $service */
        $service = $env['contractService'];

        $c = $service->createContract(new CreateContractDto(
            contractNumber: 'CTR-2026-0001',
            title: 'Dell ProSupport Server',
            contractType: ContractType::SUPPORT,
            vendorName: 'Dell GmbH',
            costCenter: null,
            costAmount: 5000.0,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: new DateTimeImmutable('2027-01-01'),
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
        ));

        $updated = $service->updateContract(new UpdateContractDto(
            id: $c->id,
            contractNumber: 'CTR-2026-0001',
            title: 'Dell ProSupport Plus Server (Erweitert)',
            contractType: ContractType::SUPPORT,
            vendorName: 'Dell Technologies',
            costCenter: 'KST-4100',
            costAmount: 6200.0,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: new DateTimeImmutable('2027-01-01'),
            cancellationPeriodDays: 60,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
        ), actorUserId: 1);

        $this->assertSame('Dell ProSupport Plus Server (Erweitert)', $updated->title);
        $this->assertSame(60, $updated->cancellationPeriodDays);

        $lastLog = end($env['auditLogs']);
        $this->assertSame('contract_updated', $lastLog->action);
    }

    // ------------------------------------------------------------------------
    // Test 7: Delete Contract
    // ------------------------------------------------------------------------
    public function testDeleteContract(): void
    {
        $env = $this->createMockEnvironment();
        /** @var ContractService $service */
        $service = $env['contractService'];

        $c = $service->createContract(new CreateContractDto(
            contractNumber: 'CTR-DELETE',
            title: 'Wird gelöscht',
            contractType: ContractType::SAAS,
            vendorName: 'Temp Vendor',
            costCenter: null,
            costAmount: null,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: null,
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::CANCELLED,
            responsibleUserId: 1,
        ));

        $service->deleteContract($c->id, actorUserId: 1);
        $this->assertSame(null, $service->getContractById($c->id));

        $lastLog = end($env['auditLogs']);
        $this->assertSame('contract_deleted', $lastLog->action);
    }

    // ------------------------------------------------------------------------
    // Test 8: Asset Linking & Unlinking
    // ------------------------------------------------------------------------
    public function testContractAssetLinkingAndUnlinking(): void
    {
        $env = $this->createMockEnvironment();
        /** @var ContractService $service */
        $service = $env['contractService'];

        $c = $service->createContract(new CreateContractDto(
            contractNumber: 'CTR-LINK-TEST',
            title: 'Switch Wartung',
            contractType: ContractType::MAINTENANCE,
            vendorName: 'Cisco',
            costCenter: null,
            costAmount: null,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: null,
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
        ));

        // Link asset 10
        $service->linkAsset($c->id, 10, actorUserId: 1);
        $contractsForCi = $service->getContractsForCi(10);
        $this->assertSame(1, count($contractsForCi));
        $this->assertSame('CTR-LINK-TEST', $contractsForCi[0]->contractNumber);

        $lastLog = end($env['auditLogs']);
        $this->assertSame('contract_asset_linked', $lastLog->action);

        // Unlink asset 10
        $service->unlinkAsset($c->id, 10, actorUserId: 1);
        $contractsAfterUnlink = $service->getContractsForCi(10);
        $this->assertSame(0, count($contractsAfterUnlink));

        $lastLog2 = end($env['auditLogs']);
        $this->assertSame('contract_asset_unlinked', $lastLog2->action);
    }

    // ------------------------------------------------------------------------
    // Test 9: Cancellation Notice Check (90/60/30 Days)
    // ------------------------------------------------------------------------
    public function testContractCancellationNoticeCheck(): void
    {
        $env = $this->createMockEnvironment();
        /** @var ContractService $service */
        $service = $env['contractService'];

        // Enddatum so wählen, dass Kündigungsstichtag exakt in 60 Tagen liegt
        // Wenn today = 2026-10-31
        // target deadline = 2026-10-31 + 60 days = 2026-12-30
        // end_date = deadline + 90 days cancellation_period = 2027-03-30
        $endDate = (new DateTimeImmutable('2026-10-31'))->modify('+150 days');

        $c = $service->createContract(new CreateContractDto(
            contractNumber: 'CTR-DEADLINE-TEST',
            title: 'Cloud Abonnement',
            contractType: ContractType::SAAS,
            vendorName: 'CloudCorp',
            costCenter: null,
            costAmount: 1000.0,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: $endDate,
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
        ));

        $ref = new DateTimeImmutable('2026-10-31 00:00:00');
        $result = $service->checkApproachingDeadlines($ref);

        $this->assertSame(1, $result['checked']);
        $this->assertSame(1, count($result['warnings']));
        $this->assertSame(60, $result['warnings'][0]['days_left']);
        $this->assertSame('CTR-DEADLINE-TEST', $result['warnings'][0]['contract_number']);

        // Check AuditLog
        $lastLog = end($env['auditLogs']);
        $this->assertSame('contract_cancellation_warning_sent', $lastLog->action);
        $this->assertSame(60, $lastLog->newValues['days_left']);
    }

    // ------------------------------------------------------------------------
    // Test 10: Create Software License Pool
    // ------------------------------------------------------------------------
    public function testCreateLicenseValidationAndSuccess(): void
    {
        $env = $this->createMockEnvironment();
        /** @var LicenseComplianceService $service */
        $service = $env['licenseService'];

        // Validation
        try {
            $service->createLicense(new CreateSoftwareLicenseDto(
                name: '',
                publisher: 'Microsoft',
                licenseModel: LicenseModel::NAMED_USER,
                totalQuantity: 5,
            ));
            $this->assertTrue(false, 'Should throw on empty name');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'Softwarename'));
        }

        $lic = $service->createLicense(new CreateSoftwareLicenseDto(
            name: 'Microsoft 365 E5',
            publisher: 'Microsoft Ireland Ltd.',
            licenseModel: LicenseModel::NAMED_USER,
            totalQuantity: 50,
            contractId: null,
            expiryDate: new DateTimeImmutable('2027-12-31'),
        ), actorUserId: 1);

        $this->assertSame(1, $lic->id);
        $this->assertSame('Microsoft 365 E5', $lic->name);
        $this->assertSame(50, $lic->totalQuantity);

        $lastLog = end($env['auditLogs']);
        $this->assertSame('license_created', $lastLog->action);
    }

    // ------------------------------------------------------------------------
    // Test 11: License Assignment Rules
    // ------------------------------------------------------------------------
    public function testLicenseAssignmentValidationAndRules(): void
    {
        $env = $this->createMockEnvironment();
        /** @var LicenseComplianceService $service */
        $service = $env['licenseService'];

        $lic = $service->createLicense(new CreateSoftwareLicenseDto(
            name: 'Adobe Creative Cloud',
            publisher: 'Adobe Inc.',
            licenseModel: LicenseModel::NAMED_USER,
            totalQuantity: 2,
        ));

        // 1. Weder User noch CI
        try {
            $service->assignLicense(new AssignLicenseDto($lic->id, null, null));
            $this->assertTrue(false, 'Should throw if both targets are null');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'entweder einem Benutzer ODER'));
        }

        // 2. Beides angegeben
        try {
            $service->assignLicense(new AssignLicenseDto($lic->id, 5, 20));
            $this->assertTrue(false, 'Should throw if both targets are provided');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'entweder einem Benutzer ODER'));
        }

        // 3. Gültige Zuweisung an User 5
        $asgn = $service->assignLicense(new AssignLicenseDto($lic->id, 5, null), actorUserId: 1);
        $this->assertSame(5, $asgn->userId);
        $this->assertSame(1, count($service->getAssignments($lic->id)));

        // 4. Doppelzuweisung verhindern
        try {
            $service->assignLicense(new AssignLicenseDto($lic->id, 5, null));
            $this->assertTrue(false, 'Should reject duplicate assignment for same user');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'bereits eine Zuweisung'));
        }

        // 5. Zuweisung aufheben
        $service->unassignLicense($asgn->id, actorUserId: 1);
        $this->assertSame(0, count($service->getAssignments($lic->id)));

        $lastLog = end($env['auditLogs']);
        $this->assertSame('license_unassigned', $lastLog->action);
    }

    // ------------------------------------------------------------------------
    // Test 12: License Compliance Quotient & Underlicensing Detection
    // ------------------------------------------------------------------------
    public function testLicenseComplianceQuotientAndOverview(): void
    {
        $env = $this->createMockEnvironment();
        /** @var LicenseComplianceService $service */
        $service = $env['licenseService'];

        // Pool A: 2 Lizenzen, 1 Zuweisung -> konform
        $licA = $service->createLicense(new CreateSoftwareLicenseDto(
            name: 'JetBrains All Products',
            publisher: 'JetBrains',
            licenseModel: LicenseModel::NAMED_USER,
            totalQuantity: 2,
        ));
        $service->assignLicense(new AssignLicenseDto($licA->id, 1, null));

        $qA = $service->calculateComplianceQuotient($licA->id);
        $this->assertSame(2, $qA['totalQuantity']);
        $this->assertSame(1, $qA['assignedQuantity']);
        $this->assertSame(1, $qA['availableQuantity']);
        $this->assertSame(0.5, $qA['quotient']);
        $this->assertSame('compliant', $qA['status']);

        // Pool B: 1 Lizenz, 2 Zuweisungen -> UNTERLIZENZIERT
        $licB = $service->createLicense(new CreateSoftwareLicenseDto(
            name: 'AutoCAD Mechanical',
            publisher: 'Autodesk',
            licenseModel: LicenseModel::DEVICE,
            totalQuantity: 1,
        ));
        $service->assignLicense(new AssignLicenseDto($licB->id, null, 10));
        $service->assignLicense(new AssignLicenseDto($licB->id, null, 20));

        $qB = $service->calculateComplianceQuotient($licB->id);
        $this->assertSame(1, $qB['totalQuantity']);
        $this->assertSame(2, $qB['assignedQuantity']);
        $this->assertSame(-1, $qB['availableQuantity']);
        $this->assertSame(2.0, $qB['quotient']);
        $this->assertSame('underlicensed', $qB['status']);

        // Overview check
        $overview = $service->getComplianceOverview();
        $this->assertSame(2, $overview['totalLicenses']);
        $this->assertSame(3, $overview['totalAllocatedSeats']);
        $this->assertSame(3, $overview['totalAssignedSeats']);
        $this->assertSame(1, $overview['totalOverbookedLicenses']);
        $this->assertSame(50.0, $overview['complianceRate']);
        $this->assertSame(1, count($overview['underlicensedPools']));
        $this->assertSame('AutoCAD Mechanical', $overview['underlicensedPools'][0]->name);
    }

    // ------------------------------------------------------------------------
    // Test 13: DIN 66399 Asset Disposal & Irreversible Decommissioning
    // ------------------------------------------------------------------------
    public function testAssetDisposalDin66399AndCiDecommission(): void
    {
        $env = $this->createMockEnvironment();
        /** @var AssetDisposalService $service */
        $service = $env['disposalService'];

        // CI 10 vor Ausmusterung: OPERATIONAL
        $ciBefore = $env['cis'][10];
        $this->assertSame(CiStatus::OPERATIONAL, $ciBefore->status);

        // Ausmusterung erfassen
        $dto = new RecordAssetDisposalDto(
            ciItemId: 10,
            disposalDate: new DateTimeImmutable('2026-10-31'),
            disposalCompany: 'Reisswolf Deutschland GmbH',
            securityLevel: 'H-5',
            certificateNumber: 'VZ-2026-88771',
            disposedByUserId: 1,
        );

        $disposal = $service->recordDisposal($dto, actorUserId: 1);
        $this->assertSame(10, $disposal->ciItemId);
        $this->assertSame('H-5', $disposal->securityLevel);
        $this->assertSame('VZ-2026-88771', $disposal->certificateNumber);

        // CI Status nach Ausmusterung: DECOMMISSIONED
        $ciAfter = $env['cis'][10];
        $this->assertSame(CiStatus::DECOMMISSIONED, $ciAfter->status);

        // Doppel-Ausmusterung verhindern
        try {
            $service->recordDisposal($dto);
            $this->assertTrue(false, 'Should prevent duplicate disposal for same CI');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'bereits ein Entsorgungsnachweis'));
        }

        // AuditLog Check
        $lastLog = end($env['auditLogs']);
        $this->assertSame('asset_disposed_din66399', $lastLog->action);
        $this->assertSame('configuration_item', $lastLog->entityType);
        $this->assertSame(10, $lastLog->entityId);
        $this->assertSame('operational', $lastLog->oldValues['status']);
        $this->assertSame('decommissioned', $lastLog->newValues['status']);
        $this->assertSame('H-5', $lastLog->newValues['security_level']);
    }

    // ------------------------------------------------------------------------
    // Test 14: Module Toggle & CLI Worker Skip
    // ------------------------------------------------------------------------
    public function testModuleToggleAndCliWorkerExecution(): void
    {
        $module = SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT;

        $modService = new ModuleManagementService();
        // Standardmäßig aktiv
        $this->assertTrue($modService->isEnabled($module));

        // Test CLI script syntax & existence
        $cliFile = $this->rootDir . '/cli/cron_contract_monitor.php';
        $this->assertTrue(file_exists($cliFile), 'cron_contract_monitor.php must exist');

        // Test running php -l on CLI script
        $cmd = 'php -l ' . escapeshellarg($cliFile);
        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);
        $this->assertSame(0, $exitCode, 'cron_contract_monitor.php has PHP syntax errors');
    }
}
