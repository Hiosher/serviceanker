<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\CreateCiBaselineDto;
use App\DTOs\CreateCiChangeAttributeDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ResolveCiDriftDto;
use App\Enums\CiBaselineStatus;
use App\Enums\CiDriftStatus;
use App\Enums\CiDriftType;
use App\Enums\CiPolicyRuleType;
use App\Enums\CiPolicySeverity;
use App\Enums\CiRelationType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Models\CiBaseline;
use App\Models\CiBaselineItem;
use App\Models\CiChangeAttribute;
use App\Models\CiDrift;
use App\Models\CiPolicyRule;
use App\Models\CiPolicyViolation;
use App\Models\CiRelationship;
use App\Models\CiTopologyEdge;
use App\Models\CiTopologyNode;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiBaselineRepository;
use App\Repositories\CiChangeAttributeRepository;
use App\Repositories\CiDriftRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CiTopologyRepository;
use App\Repositories\CmdbRepository;
use App\Services\CiBaselineService;
use App\Services\CiChangeExecutionService;
use App\Services\CiDriftDetectionService;
use App\Services\CiPolicyEvaluationService;
use App\Services\CiTopologyService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(SacmMockPdo::class)) {
    class SacmMockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
        public function prepare(string $query, array $options = []): \PDOStatement {
            return new class extends \PDOStatement {
                public function execute(?array $params = null): bool { return true; }
                public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
                public function fetchColumn(int $column = 0): mixed { return 0; }
            };
        }
    }
}

final class SacmServiceTest
{
    private SacmMockPdo $pdo;
    private int $assertions = 0;

    public function __construct()
    {
        $this->pdo = new SacmMockPdo();
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-043: Service Configuration Management (SACM)...\n";

        $this->testBaselineCreationAndApproval();
        $this->testBaselineDiff();
        $this->testDriftDetectionAndResolution();
        $this->testTopologyAndBlastRadius();
        $this->testPolicyEvaluation();
        $this->testChangeAttributeApplication();

        echo "✅ [OK] SacmServiceTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    public function testBaselineCreationAndApproval(): void
    {
        $baselines = [];
        $items = [];
        $cis = [
            1 => $this->createMockCi(1, 'CI-001', 'ERP Core Service', CiType::CLOUD_SERVICE, CiStatus::OPERATIONAL, 1, null, 'DC A', ['version' => '2.0']),
            2 => $this->createMockCi(2, 'CI-002', 'DB-Cluster-01', CiType::DATABASE, CiStatus::OPERATIONAL, 1, '192.168.1.10', 'Rack 4', ['ram_gb' => '64']),
        ];

        $baseRepo = new class($this->pdo, $baselines, $items) extends CiBaselineRepository {
            public function __construct(PDO $pdo, public array &$b, public array &$it) { parent::__construct($pdo); }
            public function generateBaselineNumber(): string { return 'BASE#20261105-0001'; }
            public function create(string $baselineNumber, string $name, ?string $description, ?int $serviceCiId, string $status, int $createdBy): int {
                $id = count($this->b) + 1;
                $this->b[$id] = new CiBaseline(
                    id: $id, baselineNumber: $baselineNumber, name: $name, description: $description,
                    serviceCiId: $serviceCiId, serviceCiName: 'ERP Core Service', status: CiBaselineStatus::from($status),
                    approvedBy: null, approvedByName: null, approvedAt: null, createdBy: $createdBy,
                    createdByName: 'Admin User', createdAt: new DateTimeImmutable(), updatedAt: new DateTimeImmutable(),
                    itemCount: 0
                );
                return $id;
            }
            public function createItem(int $baselineId, int $ciId, string $snapshotData): void {
                $snap = json_decode($snapshotData, true);
                $this->it[$baselineId][$ciId] = new CiBaselineItem(
                    id: count($this->it[$baselineId] ?? []) + 1,
                    baselineId: $baselineId, ciId: $ciId, ciNumber: $snap['ci_number'], ciName: $snap['name'],
                    ciType: $snap['type'], snapshotData: $snap, createdAt: new DateTimeImmutable()
                );
            }
            public function findById(int $id): ?CiBaseline {
                if (!isset($this->b[$id])) return null;
                $b = $this->b[$id];
                $cnt = count($this->it[$id] ?? []);
                return new CiBaseline($b->id, $b->baselineNumber, $b->name, $b->description, $b->serviceCiId, $b->serviceCiName, $b->status, $b->approvedBy, $b->approvedByName, $b->approvedAt, $b->createdBy, $b->createdByName, $b->createdAt, $b->updatedAt, $cnt);
            }
            public function findItems(int $baselineId): array { return array_values($this->it[$baselineId] ?? []); }
            public function updateStatus(int $id, string $status, ?int $approvedBy = null, ?string $approvedAt = null): void {
                if (!isset($this->b[$id])) return;
                $old = $this->b[$id];
                $this->b[$id] = new CiBaseline($old->id, $old->baselineNumber, $old->name, $old->description, $old->serviceCiId, $old->serviceCiName, CiBaselineStatus::from($status), $approvedBy ?? $old->approvedBy, 'Approver User', new DateTimeImmutable(), $old->createdBy, $old->createdByName, $old->createdAt, new DateTimeImmutable(), $old->itemCount);
            }
            public function findActiveByServiceCi(int $serviceCiId): ?CiBaseline {
                foreach ($this->b as $base) {
                    if ($base->serviceCiId === $serviceCiId && $base->status === CiBaselineStatus::ACTIVE) return $base;
                }
                return null;
            }
        };

        $cmdbRepo = new class($this->pdo, $cis) extends CmdbRepository {
            public function __construct(PDO $pdo, public array &$c) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->c[$id] ?? null; }
            public function findCiById(int $id): ?ConfigurationItem { return $this->findById($id); }
            public function findRelationshipsForCi(int $ciId): array { return []; }
        };

        $auditLogs = [];
        $auditRepo = new class($this->pdo, $auditLogs) extends AuditLogRepository {
            public function __construct(PDO $pdo, public array &$logs) { parent::__construct($pdo); }
            public function record(RecordAuditLogDto $dto): int { $this->logs[] = $dto; return count($this->logs); }
        };

        $baselineService = new CiBaselineService($baseRepo, $cmdbRepo, $auditRepo, $this->pdo);

        // 1. Baseline erstellen
        $dto = new CreateCiBaselineDto(
            name: 'ERP Production Baseline v2.0',
            description: 'Freigegebener Soll-Stand',
            serviceCiId: 1,
            ciIds: [1, 2]
        );
        $base = $baselineService->createBaseline($dto, 1);
        $this->assertSame(CiBaselineStatus::DRAFT, $base->status, 'Neue Baseline muss DRAFT sein');
        $this->assertSame(2, $base->itemCount, 'Baseline muss 2 Items erfassen');

        // 2. Baseline freigeben
        $baselineService->approveBaseline($base->id, 2);
        $approved = $baseRepo->findById($base->id);
        $this->assertSame(CiBaselineStatus::ACTIVE, $approved->status, 'Baseline muss nach Freigabe ACTIVE sein');
        $this->assertSame(2, $approved->approvedBy, 'ApprovedBy muss ID 2 sein');
    }

    public function testBaselineDiff(): void
    {
        $snapCi2 = [
            'ci_id' => 2, 'ci_number' => 'CI-002', 'name' => 'DB-Cluster-01',
            'type' => 'database', 'status' => 'operational', 'location' => 'Rack 4',
            'ip_address' => '192.168.1.10', 'attributes' => ['ram_gb' => '64']
        ];
        $items = [
            1 => [
                2 => new CiBaselineItem(1, 1, 2, 'CI-002', 'DB-Cluster-01', 'database', $snapCi2, new DateTimeImmutable())
            ]
        ];

        // Live CI hat geänderte IP und RAM
        $liveCis = [
            2 => $this->createMockCi(2, 'CI-002', 'DB-Cluster-01', CiType::DATABASE, CiStatus::OPERATIONAL, 1, '192.168.1.99', 'Rack 4', ['ram_gb' => '128']),
        ];

        $baseRepo = new class($this->pdo, $items) extends CiBaselineRepository {
            public function __construct(PDO $pdo, public array &$it) { parent::__construct($pdo); }
            public function findById(int $id): ?CiBaseline {
                return new CiBaseline(1, 'BASE#20261105-0001', 'Test Base', null, 1, 'ERP', CiBaselineStatus::ACTIVE, 2, 'Lead', new DateTimeImmutable(), 1, 'Admin', new DateTimeImmutable(), new DateTimeImmutable(), 1);
            }
            public function findItems(int $baselineId): array { return array_values($this->it[$baselineId] ?? []); }
        };

        $cmdbRepo = new class($this->pdo, $liveCis) extends CmdbRepository {
            public function __construct(PDO $pdo, public array &$c) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->c[$id] ?? null; }
            public function findCiById(int $id): ?ConfigurationItem { return $this->findById($id); }
        };

        $auditRepo = new class($this->pdo) extends AuditLogRepository {};
        $baselineService = new CiBaselineService($baseRepo, $cmdbRepo, $auditRepo, $this->pdo);

        $diff = $baselineService->compareBaseline(1);
        $this->assertTrue($diff['is_live_compare'], 'Diff muss als Live-Vergleich ausgeführt werden');
        $this->assertSame(1, $diff['summary']['modified_items'], '1 modifiziertes CI erwartet');
        $this->assertSame(2, count($diff['differences'][0]['changes']), '2 Feldänderungen erwartet (ip_address, attribut:ram_gb)');
    }

    public function testDriftDetectionAndResolution(): void
    {
        $snap = [
            'name' => 'DB-Cluster-01', 'ip_address' => '192.168.1.10',
            'attributes' => ['ram_gb' => '64']
        ];
        $base = new CiBaseline(1, 'BASE#001', 'ERP Base', null, 1, 'ERP', CiBaselineStatus::ACTIVE, 1, 'Admin', new DateTimeImmutable(), 1, 'Admin', new DateTimeImmutable(), new DateTimeImmutable(), 1);
        $item = new CiBaselineItem(1, 1, 2, 'CI-002', 'DB-Cluster-01', 'database', $snap, new DateTimeImmutable());

        $drifts = [];

        $baseRepo = new class($this->pdo, $base, $item) extends CiBaselineRepository {
            public function __construct(PDO $pdo, public CiBaseline $b, public CiBaselineItem $it) { parent::__construct($pdo); }
            public function findBaselinesContainingCi(int $ciId): array { return [$this->b]; }
            public function findItemByCi(int $baselineId, int $ciId): ?CiBaselineItem { return $this->it; }
        };

        $driftRepo = new class($this->pdo, $drifts) extends CiDriftRepository {
            public function __construct(PDO $pdo, public array &$d) { parent::__construct($pdo); }
            public function findExistingOpen(int $ciId, string $fieldName): ?CiDrift { return null; }
            public function create(int $ciId, ?int $baselineId, ?int $changeId, string $driftType, string $fieldName, ?string $expectedValue, ?string $actualValue, string $status = 'detected'): int {
                $id = count($this->d) + 1;
                $this->d[$id] = new CiDrift($id, $ciId, 'CI-002', 'DB-Cluster-01', $baselineId, 'BASE#001', $changeId, null, CiDriftType::from($driftType), $fieldName, $expectedValue, $actualValue, CiDriftStatus::from($status), new DateTimeImmutable(), null, null, null, null);
                return $id;
            }
            public function findById(int $id): ?CiDrift { return $this->d[$id] ?? null; }
            public function resolve(int $id, string $status, int $resolvedBy, ?string $resolutionNotes): void {
                if (isset($this->d[$id])) {
                    $old = $this->d[$id];
                    $this->d[$id] = new CiDrift($old->id, $old->ciId, $old->ciNumber, $old->ciName, $old->baselineId, $old->baselineNumber, $old->changeId, $old->changeNumber, $old->driftType, $old->fieldName, $old->expectedValue, $old->actualValue, CiDriftStatus::from($status), $old->detectedAt, $resolvedBy, 'Admin', new DateTimeImmutable(), $resolutionNotes);
                }
            }
            public function countOpen(): int { return count($this->d); }
            public function findAll(?string $status = null, ?int $ciId = null): array { return array_values($this->d); }
        };

        $ci = $this->createMockCi(2, 'CI-002', 'DB-Cluster-01', CiType::DATABASE, CiStatus::OPERATIONAL, 1, '10.0.0.99', 'DC', ['ram_gb' => '128']);
        $cmdbRepo = new class($this->pdo, $ci) extends CmdbRepository {
            public function __construct(PDO $pdo, public ConfigurationItem $c) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->c; }
            public function findCiById(int $id): ?ConfigurationItem { return $this->findById($id); }
        };

        $auditRepo = new class($this->pdo) extends AuditLogRepository {
            public function record(RecordAuditLogDto $dto): int { return 1; }
        };

        $driftService = new CiDriftDetectionService($driftRepo, $baseRepo, $cmdbRepo, $auditRepo, $this->pdo);

        // Scan mit abweichender IP und RAM
        $incoming = ['ip_address' => '10.0.0.99', 'ram_gb' => '128'];
        $created = $driftService->checkDiscoveryDrift(2, $incoming);

        $this->assertSame(2, count($created), '2 Drifts müssen erkannt werden');
        $this->assertSame(2, $driftService->getOpenDriftCount(), '2 offene Drifts im Zähler');

        // Drift auflösen via REVERTED
        $driftService->resolveDrift(new ResolveCiDriftDto(1, CiDriftStatus::REVERTED, 'Abgelehnt'), 1);
        $resolved = $driftRepo->findById(1);
        $this->assertSame(CiDriftStatus::REVERTED, $resolved->status, 'Status muss REVERTED sein');
    }

    public function testTopologyAndBlastRadius(): void
    {
        $nodes = [
            new CiTopologyNode(1, 'CI-001', 'ERP Service', 'cloud_service', 'operational', isRoot: false),
            new CiTopologyNode(2, 'CI-002', 'DB Host', 'database', 'operational', isRoot: false),
            new CiTopologyNode(3, 'CI-003', 'Physical Server', 'server', 'operational', isRoot: true),
        ];
        $edges = [
            new CiTopologyEdge(3, 2, 'hosts'),
            new CiTopologyEdge(2, 1, 'depends_on'),
        ];

        $topoRepo = new class($this->pdo, $nodes, $edges) extends CiTopologyRepository {
            public function __construct(PDO $pdo, public array $n, public array $e) { parent::__construct($pdo); }
            public function getGraphForCi(int $rootCiId, int $maxDepth = 2): array {
                return ['nodes' => $this->n, 'edges' => $this->e];
            }
            public function getImpactedCis(int $sourceCiId, int $maxDistance = 5): array {
                return [
                    ['id' => 2, 'ci_number' => 'CI-002', 'name' => 'DB Host', 'type' => 'database', 'status' => 'operational', 'distance' => 1],
                    ['id' => 1, 'ci_number' => 'CI-001', 'name' => 'ERP Service', 'type' => 'service', 'status' => 'operational', 'distance' => 2],
                ];
            }
        };

        $ci = $this->createMockCi(3, 'CI-003', 'Physical Server', CiType::SERVER, CiStatus::OPERATIONAL);
        $cmdbRepo = new class($this->pdo, $ci) extends CmdbRepository {
            public function __construct(PDO $pdo, public ConfigurationItem $c) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->c; }
            public function findCiById(int $id): ?ConfigurationItem { return $this->findById($id); }
        };

        $topologyService = new CiTopologyService($topoRepo, $cmdbRepo);

        $graph = $topologyService->getTopologyGraph(3);
        $this->assertSame(3, $graph['summary']['node_count'], '3 Knoten im Graph');
        $this->assertSame(2, $graph['summary']['edge_count'], '2 Kanten im Graph');

        $blast = $topologyService->calculateBlastRadius(3);
        $this->assertSame(2, $blast['total_impacted_count'], 'Blast Radius muss 2 betroffene CIs melden');
        $this->assertSame(1, count($blast['impacted_services']), '1 Business Service gefährdet');
        $this->assertSame('ERP Service', $blast['impacted_services'][0]['name'], 'Gefährdeter Service muss ERP Service sein');
    }

    public function testPolicyEvaluation(): void
    {
        $rules = [
            new CiPolicyRule(1, 'RULE_OWNER', 'Owner Check', 'Prüft Owner', CiPolicySeverity::WARNING, null, CiPolicyRuleType::MISSING_OWNER, null, true, new DateTimeImmutable()),
            new CiPolicyRule(2, 'RULE_RELATION', 'Relation Check', 'Prüft Relationen', CiPolicySeverity::INFO, null, CiPolicyRuleType::MISSING_RELATIONSHIP, null, true, new DateTimeImmutable()),
        ];

        // CI 10 hat keinen Owner und keine Relationen
        $cis = [
            $this->createMockCi(10, 'CI-010', 'Verwaistes Asset', CiType::SERVER, CiStatus::OPERATIONAL, null),
        ];

        $recordedViolations = [];

        $policyRepo = new class($this->pdo, $rules, $recordedViolations) extends CiPolicyRepository {
            public function __construct(PDO $pdo, public array $r, public array &$v) { parent::__construct($pdo); }
            public function getActiveRules(): array { return $this->r; }
            public function resolveViolationsForInactiveRules(?\DateTimeImmutable $now = null): int { return 0; }
            public function resolveAllForCi(int $ciId, ?\DateTimeImmutable $now = null): int { return 0; }
            public function recordViolation(int $ruleId, int $ciId, string $message, ?\DateTimeImmutable $now = null): bool {
                $isNew = !isset($this->v["{$ruleId}:{$ciId}"]);
                $this->v["{$ruleId}:{$ciId}"] = new CiPolicyViolation(count($this->v)+1, $ruleId, 'RULE_OWNER', 'Owner Check', CiPolicySeverity::WARNING, $ciId, 'CI-010', 'Verwaistes Asset', 'server', $message, new DateTimeImmutable(), null);
                return $isNew;
            }
            public function resolveViolation(int $ruleId, int $ciId, ?\DateTimeImmutable $now = null): bool {
                $had = isset($this->v["{$ruleId}:{$ciId}"]);
                unset($this->v["{$ruleId}:{$ciId}"]);
                return $had;
            }
            public function countOpenViolations(): int { return count($this->v); }
            public function getViolationsGroupedBySeverity(): array { return ['warning' => count($this->v)]; }
        };

        $cmdbRepo = new class($this->pdo, $cis) extends CmdbRepository {
            public function __construct(PDO $pdo, public array $all) { parent::__construct($pdo); }
            public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array { return $this->all; }
            public function findAllCis(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array { return $this->findAll($type, $status, $search); }
            public function findRelationshipsForCi(int $ciId): array { return []; }
        };

        $auditRepo = new class($this->pdo) extends AuditLogRepository {
            public function record(RecordAuditLogDto $dto): int { return 1; }
        };

        $policyService = new CiPolicyEvaluationService($policyRepo, $cmdbRepo, $auditRepo, $this->pdo);

        $result = $policyService->evaluateAllRules();
        $this->assertTrue($result->totalViolationsCount > 0, 'Verstöße müssen erfasst werden');
        $this->assertSame(1, $result->evaluatedCisCount, '1 CI geprüft');
    }

    public function testChangeAttributeApplication(): void
    {
        $attrs = [
            1 => new CiChangeAttribute(1, 100, 'CHG#001', 2, 'CI-002', 'DB Host', 'location', 'New DataCenter', 'Old DataCenter', null, new DateTimeImmutable()),
        ];

        $changeAttrRepo = new class($this->pdo, $attrs) extends CiChangeAttributeRepository {
            public function __construct(PDO $pdo, public array &$a) { parent::__construct($pdo); }
            public function findPendingByChangeId(int $changeId): array { return array_values($this->a); }
            public function markApplied(int $id, string $previousValue): void {
                if (isset($this->a[$id])) {
                    $old = $this->a[$id];
                    $this->a[$id] = new CiChangeAttribute($old->id, $old->changeId, $old->changeNumber, $old->ciId, $old->ciNumber, $old->ciName, $old->attributeKey, $old->plannedValue, $previousValue, new DateTimeImmutable(), $old->createdAt);
                }
            }
        };

        $ci = $this->createMockCi(2, 'CI-002', 'DB Host', CiType::DATABASE, CiStatus::OPERATIONAL, 1, '10.0.0.1', 'Old DataCenter');
        $cmdbRepo = new class($this->pdo, $ci) extends CmdbRepository {
            public function __construct(PDO $pdo, public ConfigurationItem $c) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->c; }
            public function findCiById(int $id): ?ConfigurationItem { return $this->findById($id); }
        };

        $auditRepo = new class($this->pdo) extends AuditLogRepository {
            public function record(RecordAuditLogDto $dto): int { return 1; }
        };

        $changeExec = new CiChangeExecutionService($changeAttrRepo, $cmdbRepo, $auditRepo, $this->pdo);
        $applied = $changeExec->applyPlannedChangeAttributes(100, 1);

        $this->assertSame(1, $applied, '1 geplantes Attribut muss angewendet worden sein');
    }

    private function createMockCi(
        int $id,
        string $ciNumber,
        string $name,
        CiType $type,
        CiStatus $status,
        ?int $ownerId = 1,
        ?string $ipAddress = null,
        ?string $location = null,
        ?array $attributes = null,
    ): ConfigurationItem {
        return new ConfigurationItem(
            id: $id,
            ciNumber: $ciNumber,
            name: $name,
            type: $type,
            status: $status,
            ownerId: $ownerId,
            ownerName: 'Admin User',
            location: $location,
            ipAddress: $ipAddress,
            attributes: $attributes,
            createdAt: new DateTimeImmutable(),
            updatedAt: new DateTimeImmutable(),
        );
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = is_scalar($expected) ? (string)$expected : json_encode($expected);
            $actStr = is_scalar($actual) ? (string)$actual : json_encode($actual);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new SacmServiceTest())->runAll();
}
