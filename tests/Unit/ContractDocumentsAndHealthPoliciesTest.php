<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\Contract\CreateContractDto;
use App\DTOs\Contract\SaveContractPolicyRuleDto;
use App\DTOs\Contract\UpdateContractDto;
use App\DTOs\Contract\UploadContractAttachmentDto;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ContractDocumentCategory;
use App\Enums\ContractPolicyRuleType;
use App\Enums\ContractPolicySeverity;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Contract;
use App\Models\ContractAttachment;
use App\Models\ContractPolicyRule;
use App\Models\ContractPolicyViolation;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\ContractAttachmentRepository;
use App\Repositories\ContractPolicyRepository;
use App\Repositories\ContractRepository;
use App\Repositories\UserRepository;
use App\Services\ContractAttachmentService;
use App\Services\ContractPolicyEvaluationService;
use App\Services\ContractService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockContractF110Pdo')) {
    final class MockContractF110Pdo extends PDO
    {
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string|false { return '1'; }
    }
}

final class ContractDocumentsAndHealthPoliciesTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private ClockInterface $clock;
    private string $tempDir;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-11-15 10:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
        $this->tempDir = sys_get_temp_dir() . '/sa_contract_f110_' . bin2hex(random_bytes(5));
    }

    public function runAll(): void
    {
        try {
            $this->testEnumsAndLabels();
            $this->testOptionalCostsLifecycleAndFilter();
            $this->testAttachmentsUploadValidationDownloadDeleteAndProcurementCopy();
            $this->testPolicyEngineAllNineRuleTypesAndAutoResolution();
            $this->testPolicyRuleManagementAndSystemProtection();
            $this->testNavigationSidebarAndMigrationsParity();

            echo "[OK] ContractDocumentsAndHealthPoliciesTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
        } finally {
            $this->removeDirectoryRecursive($this->tempDir);
        }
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

    /**
     * Erstellt eine vollständige In-Memory-Testumgebung ohne externe DB-Treiber-Abhängigkeit.
     *
     * @return array<string, mixed>
     */
    private function createEnvironment(string $storageSubdir): array
    {
        $pdo = new MockContractF110Pdo();
        $storageDir = $this->tempDir . '/' . $storageSubdir;

        $state = new \stdClass();
        $state->contracts = [];
        $state->contractSeq = 0;
        $state->assetLinks = [];
        $state->decommissionedAssets = [
            11 => ['ci_number' => 'CI-SRV-0011', 'name' => 'Disposed Legacy Server', 'status' => 'decommissioned'],
        ];
        $state->licensesByContract = [];
        $state->attachments = [];
        $state->attachmentSeq = 0;
        $state->rules = [];
        $state->ruleSeq = 0;
        $state->violations = [];
        $state->violationSeq = 0;
        $state->auditLogs = [];
        $state->now = $this->now;

        $seedRules = [
            ['CTR_EXPIRED_ACTIVE', 'Abgelaufener Vertrag noch aktiv', 'Enddatum überschritten', ContractPolicySeverity::CRITICAL, null, ContractPolicyRuleType::EXPIRED_WHILE_ACTIVE, null, true, true],
            ['CTR_DEADLINE_CRITICAL', 'Kritische Kündigungsfrist', 'Kündigungsstichtag <= 30 Tage', ContractPolicySeverity::WARNING, null, ContractPolicyRuleType::CANCELLATION_DEADLINE_APPROACHING, ['max_days' => 30], true, true],
            ['CTR_INACTIVE_OWNER', 'Verantwortlicher inaktiv', 'Benutzerkonto deaktiviert', ContractPolicySeverity::CRITICAL, null, ContractPolicyRuleType::INACTIVE_RESPONSIBLE_USER, null, true, true],
            ['CTR_MISSING_MAIN_DOC', 'Fehlender Hauptvertrag', 'Kein Hauptvertrag hinterlegt', ContractPolicySeverity::WARNING, null, ContractPolicyRuleType::MISSING_DOCUMENT, ['document_category' => 'main_contract'], true, true],
            ['CTR_MISSING_AVV_SAAS', 'Fehlende AVV (SaaS)', 'Keine AVV für SaaS', ContractPolicySeverity::WARNING, ContractType::SAAS, ContractPolicyRuleType::MISSING_DOCUMENT, ['document_category' => 'avv_gdpr'], true, true],
            ['CTR_DECOMMISSIONED_CI', 'Ausgemustertes Asset verknüpft', 'Decommissioned CI', ContractPolicySeverity::WARNING, null, ContractPolicyRuleType::DECOMMISSIONED_ASSET_LINKED, null, true, true],
            ['CTR_MISSING_COST_AMOUNT', 'Fehlender Kostenbetrag', 'Betrag fehlt bei has_costs=1', ContractPolicySeverity::INFO, null, ContractPolicyRuleType::MISSING_COST_AMOUNT, null, true, true],
            ['CTR_STALE_REVIEW', 'Lange ungeprüft', '> 365 Tage alt', ContractPolicySeverity::INFO, null, ContractPolicyRuleType::STALE_CONTRACT_REVIEW, ['max_days' => 365], true, true],
            ['CTR_LICENSE_NON_COMPLIANT', 'Lizenzpool nicht konform', 'Überbucht/Abgelaufen', ContractPolicySeverity::CRITICAL, null, ContractPolicyRuleType::LICENSE_NON_COMPLIANT, null, true, true],
        ];
        foreach ($seedRules as [$code, $name, $desc, $sev, $filterType, $rType, $params, $active, $sys]) {
            $id = ++$state->ruleSeq;
            $state->rules[$id] = new ContractPolicyRule(
                id: $id,
                code: $code,
                name: $name,
                description: $desc,
                severity: $sev,
                filterContractType: $filterType,
                ruleType: $rType,
                parameters: $params,
                isActive: $active,
                isSystem: $sys,
                createdAt: $this->now,
                updatedAt: $this->now,
            );
        }

        $contractRepo = new class($pdo, $state) extends ContractRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            private function hydrateCounts(Contract $c): Contract
            {
                $assetCount = isset($this->state->assetLinks[$c->id]) ? count($this->state->assetLinks[$c->id]) : 0;
                $licCount = isset($this->state->licensesByContract[$c->id]) ? count($this->state->licensesByContract[$c->id]) : 0;
                $attCount = 0;
                foreach ($this->state->attachments as $a) {
                    if ($a->contractId === $c->id) {
                        $attCount++;
                    }
                }
                return new Contract(
                    id: $c->id,
                    contractNumber: $c->contractNumber,
                    title: $c->title,
                    contractType: $c->contractType,
                    vendorName: $c->vendorName,
                    costCenter: $c->costCenter,
                    costAmount: $c->costAmount,
                    costInterval: $c->costInterval,
                    startDate: $c->startDate,
                    endDate: $c->endDate,
                    cancellationPeriodDays: $c->cancellationPeriodDays,
                    autoRenewalMonths: $c->autoRenewalMonths,
                    status: $c->status,
                    responsibleUserId: $c->responsibleUserId,
                    notes: $c->notes,
                    createdAt: $c->createdAt,
                    updatedAt: $c->updatedAt,
                    responsibleUserName: $c->responsibleUserName,
                    linkedAssetCount: $assetCount,
                    linkedLicenseCount: $licCount,
                    hasCosts: $c->hasCosts,
                    attachmentCount: $attCount,
                );
            }
            public function insert(CreateContractDto $dto): int
            {
                $id = ++$this->state->contractSeq;
                $this->state->contracts[$id] = new Contract(
                    id: $id,
                    contractNumber: $dto->contractNumber,
                    title: $dto->title,
                    contractType: $dto->contractType,
                    vendorName: $dto->vendorName,
                    costCenter: $dto->costCenter,
                    costAmount: $dto->hasCosts ? $dto->costAmount : null,
                    costInterval: $dto->costInterval,
                    startDate: $dto->startDate,
                    endDate: $dto->endDate,
                    cancellationPeriodDays: $dto->cancellationPeriodDays,
                    autoRenewalMonths: $dto->autoRenewalMonths,
                    status: $dto->status,
                    responsibleUserId: $dto->responsibleUserId,
                    notes: $dto->notes,
                    createdAt: $this->state->now,
                    updatedAt: $this->state->now,
                    hasCosts: $dto->hasCosts,
                );
                return $id;
            }
            public function update(UpdateContractDto $dto): bool
            {
                if (!isset($this->state->contracts[$dto->id])) return false;
                $prev = $this->state->contracts[$dto->id];
                $this->state->contracts[$dto->id] = new Contract(
                    id: $dto->id,
                    contractNumber: $dto->contractNumber,
                    title: $dto->title,
                    contractType: $dto->contractType,
                    vendorName: $dto->vendorName,
                    costCenter: $dto->costCenter,
                    costAmount: $dto->hasCosts ? $dto->costAmount : null,
                    costInterval: $dto->costInterval,
                    startDate: $dto->startDate,
                    endDate: $dto->endDate,
                    cancellationPeriodDays: $dto->cancellationPeriodDays,
                    autoRenewalMonths: $dto->autoRenewalMonths,
                    status: $dto->status,
                    responsibleUserId: $dto->responsibleUserId,
                    notes: $dto->notes,
                    createdAt: $prev->createdAt,
                    updatedAt: $this->state->now,
                    hasCosts: $dto->hasCosts,
                );
                return true;
            }
            public function delete(int $id): bool
            {
                unset($this->state->contracts[$id], $this->state->assetLinks[$id]);
                foreach ($this->state->attachments as $k => $a) {
                    if ($a->contractId === $id) {
                        unset($this->state->attachments[$k]);
                    }
                }
                foreach ($this->state->violations as $k => $v) {
                    if ($v['contract_id'] === $id) {
                        unset($this->state->violations[$k]);
                    }
                }
                return true;
            }
            public function findById(int $id): ?Contract
            {
                return isset($this->state->contracts[$id]) ? $this->hydrateCounts($this->state->contracts[$id]) : null;
            }
            public function findByContractNumber(string $contractNumber): ?Contract
            {
                foreach ($this->state->contracts as $c) {
                    if ($c->contractNumber === $contractNumber) {
                        return $this->hydrateCounts($c);
                    }
                }
                return null;
            }
            public function findAll(?ContractStatus $status = null, ?ContractType $type = null, ?string $search = null, ?int $limit = null, int $offset = 0, ?bool $hasCosts = null): array
            {
                $out = [];
                foreach ($this->state->contracts as $c) {
                    if ($status !== null && $c->status !== $status) continue;
                    if ($type !== null && $c->contractType !== $type) continue;
                    if ($hasCosts !== null && $c->hasCosts !== $hasCosts) continue;
                    if ($search !== null && $search !== '' && !str_contains(strtolower($c->title . ' ' . $c->contractNumber . ' ' . $c->vendorName), strtolower($search))) continue;
                    $out[] = $this->hydrateCounts($c);
                }
                if ($limit !== null) {
                    return array_slice($out, $offset, $limit);
                }
                return $out;
            }
            public function countAll(?ContractStatus $status = null, ?ContractType $type = null, ?string $search = null, ?bool $hasCosts = null): int
            {
                return count($this->findAll($status, $type, $search, null, 0, $hasCosts));
            }
            public function findAllForPolicyAudit(): array
            {
                return $this->findAll();
            }
            public function linkAsset(int $contractId, int $ciItemId): bool
            {
                $this->state->assetLinks[$contractId][$ciItemId] = true;
                return true;
            }
            public function unlinkAsset(int $contractId, int $ciItemId): bool
            {
                unset($this->state->assetLinks[$contractId][$ciItemId]);
                return true;
            }
            public function isAssetLinked(int $contractId, int $ciItemId): bool
            {
                return isset($this->state->assetLinks[$contractId][$ciItemId]);
            }
        };

        $attRepo = new class($pdo, $state) extends ContractAttachmentRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function insert(
                int $contractId,
                int $uploadedByUserId,
                ContractDocumentCategory $documentCategory,
                ?string $description,
                string $originalFilename,
                string $storedFilename,
                string $mimeType,
                int $fileSizeBytes,
                string $sha256Hash,
                ?DateTimeImmutable $createdAt = null,
            ): int {
                $id = ++$this->state->attachmentSeq;
                $this->state->attachments[$id] = new ContractAttachment(
                    id: $id,
                    contractId: $contractId,
                    uploadedByUserId: $uploadedByUserId,
                    documentCategory: $documentCategory,
                    description: $description,
                    originalFilename: $originalFilename,
                    storedFilename: $storedFilename,
                    mimeType: $mimeType,
                    fileSizeBytes: $fileSizeBytes,
                    sha256Hash: $sha256Hash,
                    createdAt: $createdAt ?? $this->state->now,
                    uploadedByName: 'Alex Aktiv',
                );
                return $id;
            }
            public function findById(int $id): ?ContractAttachment { return $this->state->attachments[$id] ?? null; }
            public function findByContractId(int $contractId): array
            {
                $res = [];
                foreach ($this->state->attachments as $a) {
                    if ($a->contractId === $contractId) $res[] = $a;
                }
                return $res;
            }
            public function findCategoriesForContract(int $contractId): array
            {
                $cats = [];
                foreach ($this->state->attachments as $a) {
                    if ($a->contractId === $contractId) {
                        $cats[$a->documentCategory->value] = true;
                    }
                }
                return array_keys($cats);
            }
            public function findStoredFilenamesByContractId(int $contractId): array
            {
                $files = [];
                foreach ($this->state->attachments as $a) {
                    if ($a->contractId === $contractId) {
                        $files[] = $a->storedFilename;
                    }
                }
                return $files;
            }
            public function delete(int $id): bool
            {
                unset($this->state->attachments[$id]);
                return true;
            }
        };

        $policyRepo = new class($pdo, $state) extends ContractPolicyRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            private function withCount(ContractPolicyRule $r): ContractPolicyRule
            {
                $cnt = 0;
                foreach ($this->state->violations as $v) {
                    if ($v['rule_id'] === $r->id && $v['resolved_at'] === null) $cnt++;
                }
                return new ContractPolicyRule(
                    id: $r->id,
                    code: $r->code,
                    name: $r->name,
                    description: $r->description,
                    severity: $r->severity,
                    filterContractType: $r->filterContractType,
                    ruleType: $r->ruleType,
                    parameters: $r->parameters,
                    isActive: $r->isActive,
                    isSystem: $r->isSystem,
                    createdAt: $r->createdAt,
                    updatedAt: $r->updatedAt,
                    violationCount: $cnt,
                );
            }
            public function getActiveRules(): array
            {
                $res = [];
                foreach ($this->state->rules as $r) {
                    if ($r->isActive) $res[] = $this->withCount($r);
                }
                return $res;
            }
            public function getAllRules(): array
            {
                return array_values(array_map(fn(ContractPolicyRule $r) => $this->withCount($r), $this->state->rules));
            }
            public function findRuleById(int $id): ?ContractPolicyRule
            {
                return isset($this->state->rules[$id]) ? $this->withCount($this->state->rules[$id]) : null;
            }
            public function findRuleByCode(string $code): ?ContractPolicyRule
            {
                foreach ($this->state->rules as $r) {
                    if ($r->code === $code) return $this->withCount($r);
                }
                return null;
            }
            public function insertRule(SaveContractPolicyRuleDto $dto, bool $isSystem = false): int
            {
                $id = ++$this->state->ruleSeq;
                $this->state->rules[$id] = new ContractPolicyRule(
                    id: $id,
                    code: $dto->code,
                    name: $dto->name,
                    description: $dto->description,
                    severity: $dto->severity,
                    filterContractType: $dto->filterContractType,
                    ruleType: $dto->ruleType,
                    parameters: $dto->parameters,
                    isActive: $dto->isActive,
                    isSystem: $isSystem,
                    createdAt: $this->state->now,
                    updatedAt: $this->state->now,
                );
                return $id;
            }
            public function updateRule(SaveContractPolicyRuleDto $dto): bool
            {
                if ($dto->id === null || !isset($this->state->rules[$dto->id])) return false;
                $prev = $this->state->rules[$dto->id];
                $this->state->rules[$dto->id] = new ContractPolicyRule(
                    id: $prev->id,
                    code: $prev->code,
                    name: $dto->name,
                    description: $dto->description,
                    severity: $dto->severity,
                    filterContractType: $dto->filterContractType,
                    ruleType: $dto->ruleType,
                    parameters: $dto->parameters,
                    isActive: $dto->isActive,
                    isSystem: $prev->isSystem,
                    createdAt: $prev->createdAt,
                    updatedAt: $this->state->now,
                );
                return true;
            }
            public function toggleRule(int $id, bool $isActive): bool
            {
                if (!isset($this->state->rules[$id])) return false;
                $r = $this->state->rules[$id];
                $this->state->rules[$id] = new ContractPolicyRule(
                    id: $r->id, code: $r->code, name: $r->name, description: $r->description,
                    severity: $r->severity, filterContractType: $r->filterContractType,
                    ruleType: $r->ruleType, parameters: $r->parameters,
                    isActive: $isActive, isSystem: $r->isSystem,
                    createdAt: $r->createdAt, updatedAt: $this->state->now,
                );
                return true;
            }
            public function deleteRule(int $id): bool
            {
                if (!isset($this->state->rules[$id]) || $this->state->rules[$id]->isSystem) return false;
                unset($this->state->rules[$id]);
                foreach ($this->state->violations as $k => $v) {
                    if ($v['rule_id'] === $id) unset($this->state->violations[$k]);
                }
                return true;
            }
            public function recordViolation(int $ruleId, int $contractId, string $message, ?DateTimeImmutable $now = null): bool
            {
                $key = $ruleId . ':' . $contractId;
                $nowObj = $now ?? $this->state->now;
                if (isset($this->state->violations[$key])) {
                    $wasResolved = $this->state->violations[$key]['resolved_at'] !== null;
                    $this->state->violations[$key]['message'] = $message;
                    $this->state->violations[$key]['resolved_at'] = null;
                    if ($wasResolved) {
                        $this->state->violations[$key]['detected_at'] = $nowObj;
                    }
                    return $wasResolved;
                }
                $this->state->violations[$key] = [
                    'id'          => ++$this->state->violationSeq,
                    'rule_id'     => $ruleId,
                    'contract_id' => $contractId,
                    'message'     => $message,
                    'detected_at' => $nowObj,
                    'resolved_at' => null,
                ];
                return true;
            }
            public function resolveViolation(int $ruleId, int $contractId, ?DateTimeImmutable $now = null): bool
            {
                $key = $ruleId . ':' . $contractId;
                if (isset($this->state->violations[$key]) && $this->state->violations[$key]['resolved_at'] === null) {
                    $this->state->violations[$key]['resolved_at'] = $now ?? $this->state->now;
                    return true;
                }
                return false;
            }
            public function resolveAllForContract(int $contractId, ?DateTimeImmutable $now = null): int
            {
                $cnt = 0;
                foreach ($this->state->violations as &$v) {
                    if ($v['contract_id'] === $contractId && $v['resolved_at'] === null) {
                        $v['resolved_at'] = $now ?? $this->state->now;
                        $cnt++;
                    }
                }
                return $cnt;
            }
            public function resolveAllForRule(int $ruleId, ?DateTimeImmutable $now = null): int
            {
                $cnt = 0;
                foreach ($this->state->violations as &$v) {
                    if ($v['rule_id'] === $ruleId && $v['resolved_at'] === null) {
                        $v['resolved_at'] = $now ?? $this->state->now;
                        $cnt++;
                    }
                }
                return $cnt;
            }
            public function resolveViolationsForInactiveRules(?DateTimeImmutable $now = null): int
            {
                $cnt = 0;
                foreach ($this->state->rules as $r) {
                    if (!$r->isActive) $cnt += $this->resolveAllForRule($r->id, $now);
                }
                return $cnt;
            }
            public function getViolations(?string $severity = null, ?int $ruleId = null, ?int $contractId = null): array
            {
                $res = [];
                foreach ($this->state->violations as $v) {
                    if ($v['resolved_at'] !== null) continue;
                    $r = $this->state->rules[$v['rule_id']] ?? null;
                    $c = $this->state->contracts[$v['contract_id']] ?? null;
                    if ($r === null || $c === null || !$r->isActive) continue;
                    if ($severity !== null && $severity !== '' && $r->severity->value !== $severity) continue;
                    if ($ruleId !== null && $ruleId > 0 && $r->id !== $ruleId) continue;
                    if ($contractId !== null && $contractId > 0 && $c->id !== $contractId) continue;

                    $res[] = new ContractPolicyViolation(
                        id: $v['id'],
                        ruleId: $r->id,
                        contractId: $c->id,
                        violationMessage: $v['message'],
                        detectedAt: $v['detected_at'],
                        resolvedAt: null,
                        ruleCode: $r->code,
                        ruleName: $r->name,
                        ruleSeverity: $r->severity,
                        contractNumber: $c->contractNumber,
                        contractTitle: $c->title,
                        contractType: $c->contractType,
                    );
                }
                return $res;
            }
            public function countOpenViolations(): int
            {
                return count($this->getViolations());
            }
            public function getViolationsGroupedBySeverity(): array
            {
                $stats = ['critical' => 0, 'warning' => 0, 'info' => 0];
                foreach ($this->getViolations() as $v) {
                    $stats[$v->ruleSeverity->value]++;
                }
                return $stats;
            }
            public function findDecommissionedAssetsForContract(int $contractId): array
            {
                $out = [];
                foreach (array_keys($this->state->assetLinks[$contractId] ?? []) as $ciId) {
                    if (isset($this->state->decommissionedAssets[$ciId])) {
                        $out[] = $this->state->decommissionedAssets[$ciId];
                    }
                }
                return $out;
            }
            public function findLicensesForContractAudit(int $contractId): array
            {
                return $this->state->licensesByContract[$contractId] ?? [];
            }
        };

        $userRepo = new class($pdo) extends UserRepository {
            public function findById(int $id): ?User
            {
                if ($id !== 1 && $id !== 2) return null;
                return new User(
                    id: $id,
                    roleId: 1,
                    role: UserRole::ADMIN,
                    roleName: 'Administrator',
                    username: $id === 1 ? 'active_owner' : 'inactive_owner',
                    email: $id === 1 ? 'active@example.local' : 'inactive@example.local',
                    passwordHash: 'hash',
                    firstName: $id === 1 ? 'Alex' : 'Ina',
                    lastName: $id === 1 ? 'Aktiv' : 'Inaktiv',
                    department: 'IT',
                    phone: null,
                    isActive: $id === 1,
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

        $auditRepo = new class($pdo, $state) extends AuditLogRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function record(RecordAuditLogDto $dto): int
            {
                $this->state->auditLogs[] = $dto;
                return count($this->state->auditLogs);
            }
        };

        $policyService = new ContractPolicyEvaluationService(
            pdo:                  $pdo,
            policyRepository:     $policyRepo,
            contractRepository:   $contractRepo,
            attachmentRepository: $attRepo,
            userRepository:       $userRepo,
            auditLogRepository:   $auditRepo,
            clock:                $this->clock,
        );
        $attachmentService = new ContractAttachmentService(
            pdo:                  $pdo,
            contractRepository:   $contractRepo,
            attachmentRepository: $attRepo,
            auditLogRepository:   $auditRepo,
            clock:                $this->clock,
            storageBaseDir:       $storageDir,
            policyService:        $policyService,
        );
        $contractService = new ContractService(
            pdo:                  $pdo,
            contractRepository:   $contractRepo,
            auditLogRepository:   $auditRepo,
            userRepository:       $userRepo,
            clock:                $this->clock,
            attachmentRepository: $attRepo,
            attachmentService:    $attachmentService,
            policyService:        $policyService,
        );

        return [
            'state'             => $state,
            'contractService'   => $contractService,
            'attachmentService' => $attachmentService,
            'policyService'     => $policyService,
            'policyRepo'        => $policyRepo,
            'storageDir'        => $storageDir,
        ];
    }

    private function testEnumsAndLabels(): void
    {
        $this->assertSame(8, count(ContractDocumentCategory::cases()));
        foreach (ContractDocumentCategory::cases() as $cat) {
            $this->assertTrue(trim($cat->label('de')) !== '', "DE label missing for {$cat->value}");
            $this->assertTrue(trim($cat->label('en')) !== '', "EN label missing for {$cat->value}");
            $this->assertFalse($cat->badgeClass() === 'badge-secondary', 'badge-secondary darf nicht genutzt werden');
        }

        $this->assertSame(3, count(ContractPolicySeverity::cases()));
        $this->assertSame(3, ContractPolicySeverity::CRITICAL->sortWeight());
        $this->assertSame(2, ContractPolicySeverity::WARNING->sortWeight());
        $this->assertSame(1, ContractPolicySeverity::INFO->sortWeight());

        $this->assertSame(9, count(ContractPolicyRuleType::cases()));
        $this->assertSame('days', ContractPolicyRuleType::CANCELLATION_DEADLINE_APPROACHING->parameterMode());
        $this->assertSame('days', ContractPolicyRuleType::STALE_CONTRACT_REVIEW->parameterMode());
        $this->assertSame('document_category', ContractPolicyRuleType::MISSING_DOCUMENT->parameterMode());
        $this->assertSame('none', ContractPolicyRuleType::EXPIRED_WHILE_ACTIVE->parameterMode());
        $this->assertSame(30, ContractPolicyRuleType::CANCELLATION_DEADLINE_APPROACHING->defaultDays());
        $this->assertSame(365, ContractPolicyRuleType::STALE_CONTRACT_REVIEW->defaultDays());
    }

    private function testOptionalCostsLifecycleAndFilter(): void
    {
        $env = $this->createEnvironment('costs_test');
        /** @var ContractService $contractService */
        $contractService = $env['contractService'];
        /** @var ContractPolicyEvaluationService $policyService */
        $policyService = $env['policyService'];

        // 1. Kostenfreier Vertrag -> cost_amount wird serverseitig genullt
        $freeContract = $contractService->createContract(new CreateContractDto(
            contractNumber:         'CTR-2026-FREE1',
            title:                  'Open-Source Rahmenvereinbarung',
            contractType:           ContractType::FRAMEWORK,
            vendorName:             'Community Foundation',
            costCenter:             'KST-IT-01',
            costAmount:             999.99,
            costInterval:           'yearly',
            startDate:              new DateTimeImmutable('2026-01-01'),
            endDate:                null,
            cancellationPeriodDays: 30,
            autoRenewalMonths:      0,
            status:                 ContractStatus::ACTIVE,
            responsibleUserId:      1,
            notes:                  'Keine laufenden Kosten.',
            hasCosts:               false,
        ), actorUserId: 1);

        $this->assertFalse($freeContract->hasCosts);
        $this->assertSame(null, $freeContract->costAmount);
        $this->assertSame('KST-IT-01', $freeContract->costCenter);

        // 2. Kostenpflichtiger Vertrag ohne Betrag -> MISSING_COST_AMOUNT schlägt an
        $paidMissingCost = $contractService->createContract(new CreateContractDto(
            contractNumber:         'CTR-2026-PAID1',
            title:                  'Switch Wartung ohne Betrag',
            contractType:           ContractType::MAINTENANCE,
            vendorName:             'NetCorp',
            costCenter:             null,
            costAmount:             null,
            costInterval:           'yearly',
            startDate:              new DateTimeImmutable('2026-01-01'),
            endDate:                new DateTimeImmutable('2028-01-01'),
            cancellationPeriodDays: 90,
            autoRenewalMonths:      12,
            status:                 ContractStatus::ACTIVE,
            responsibleUserId:      1,
            hasCosts:               true,
        ), actorUserId: 1);

        $this->assertTrue($paidMissingCost->hasCosts);
        $this->assertSame(null, $paidMissingCost->costAmount);

        $freeViolations = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($freeContract->id));
        $paidViolations = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($paidMissingCost->id));
        $this->assertFalse(in_array('CTR_MISSING_COST_AMOUNT', $freeViolations, true));
        $this->assertTrue(in_array('CTR_MISSING_COST_AMOUNT', $paidViolations, true));

        // 3. Kostenfilter
        $this->assertSame(2, $contractService->countContracts());
        $this->assertSame(1, $contractService->countContracts(hasCosts: true));
        $this->assertSame(1, $contractService->countContracts(hasCosts: false));
        $onlyFree = $contractService->getAllContracts(hasCosts: false);
        $this->assertSame(1, count($onlyFree));
        $this->assertSame('CTR-2026-FREE1', $onlyFree[0]->contractNumber);

        // 4. Umschalten auf kostenfrei bereinigt cost_amount und löst Policy sofort auf
        $updated = $contractService->updateContract(new UpdateContractDto(
            id:                     $paidMissingCost->id,
            contractNumber:         $paidMissingCost->contractNumber,
            title:                  $paidMissingCost->title,
            contractType:           $paidMissingCost->contractType,
            vendorName:             $paidMissingCost->vendorName,
            costCenter:             'KST-NET',
            costAmount:             5000.0,
            costInterval:           'yearly',
            startDate:              $paidMissingCost->startDate,
            endDate:                $paidMissingCost->endDate,
            cancellationPeriodDays: $paidMissingCost->cancellationPeriodDays,
            autoRenewalMonths:      $paidMissingCost->autoRenewalMonths,
            status:                 $paidMissingCost->status,
            responsibleUserId:      $paidMissingCost->responsibleUserId,
            hasCosts:               false,
        ), actorUserId: 1);

        $this->assertFalse($updated->hasCosts);
        $this->assertSame(null, $updated->costAmount);
        $paidViolationsAfter = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($paidMissingCost->id));
        $this->assertFalse(in_array('CTR_MISSING_COST_AMOUNT', $paidViolationsAfter, true));
    }

    private function testAttachmentsUploadValidationDownloadDeleteAndProcurementCopy(): void
    {
        $env = $this->createEnvironment('att_test');
        /** @var ContractService $contractService */
        $contractService = $env['contractService'];
        /** @var ContractAttachmentService $attachmentService */
        $attachmentService = $env['attachmentService'];
        /** @var ContractPolicyEvaluationService $policyService */
        $policyService = $env['policyService'];
        /** @var string $storageDir */
        $storageDir = $env['storageDir'];

        $contractA = $contractService->createContract(new CreateContractDto(
            contractNumber: 'CTR-2026-ATT1',
            title: 'SaaS CRM Plattform',
            contractType: ContractType::SAAS,
            vendorName: 'CloudCRM AG',
            costCenter: null,
            costAmount: 2400.0,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: new DateTimeImmutable('2028-01-01'),
            cancellationPeriodDays: 60,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
            hasCosts: true,
        ), actorUserId: 1);

        $contractB = $contractService->createContract(new CreateContractDto(
            contractNumber: 'CTR-2026-ATT2',
            title: 'Zweiter Vertrag',
            contractType: ContractType::SUPPORT,
            vendorName: 'Support GmbH',
            costCenter: null,
            costAmount: null,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: null,
            cancellationPeriodDays: 30,
            autoRenewalMonths: 0,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
            hasCosts: false,
        ), actorUserId: 1);

        @mkdir($this->tempDir . '/uploads', 0750, true);
        $validPdf = $this->tempDir . '/uploads/hauptvertrag.pdf';
        file_put_contents($validPdf, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");

        $spoofedPdf = $this->tempDir . '/uploads/fake.pdf';
        file_put_contents($spoofedPdf, "<?php echo 'evil'; ?>");

        $phpFile = $this->tempDir . '/uploads/shell.php';
        file_put_contents($phpFile, "<?php echo 'evil'; ?>");

        // 1. Verbotene Dateiendung (.php) ablehnen
        $threwExt = false;
        try {
            $attachmentService->uploadAttachment(new UploadContractAttachmentDto(
                contractId: $contractA->id,
                uploadedByUserId: 1,
                documentCategory: ContractDocumentCategory::MAIN_CONTRACT,
                description: null,
                originalFilename: 'shell.php',
                tmpFilePath: $phpFile,
                mimeType: 'application/x-php',
                fileSizeBytes: (int) filesize($phpFile),
            ));
        } catch (ValidationException) {
            $threwExt = true;
        }
        $this->assertTrue($threwExt, '.php Upload muss blockiert werden');

        // 2. Magic-Byte-Spoofing ablehnen
        $threwMime = false;
        try {
            $attachmentService->uploadAttachment(new UploadContractAttachmentDto(
                contractId: $contractA->id,
                uploadedByUserId: 1,
                documentCategory: ContractDocumentCategory::MAIN_CONTRACT,
                description: null,
                originalFilename: 'fake.pdf',
                tmpFilePath: $spoofedPdf,
                mimeType: 'application/pdf',
                fileSizeBytes: (int) filesize($spoofedPdf),
            ));
        } catch (ValidationException) {
            $threwMime = true;
        }
        $this->assertTrue($threwMime, 'MIME-Spoofing muss blockiert werden');

        // 3. Gültiger Hauptvertrag-Upload
        $beforeCodes = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($contractA->id));
        $this->assertTrue(in_array('CTR_MISSING_MAIN_DOC', $beforeCodes, true));
        $this->assertTrue(in_array('CTR_MISSING_AVV_SAAS', $beforeCodes, true));

        $uploaded = $attachmentService->uploadAttachment(new UploadContractAttachmentDto(
            contractId: $contractA->id,
            uploadedByUserId: 1,
            documentCategory: ContractDocumentCategory::MAIN_CONTRACT,
            description: 'Unterschriebener Hauptvertrag 2026',
            originalFilename: 'Hauptvertrag_2026.pdf',
            tmpFilePath: $validPdf,
            mimeType: 'application/octet-stream',
            fileSizeBytes: (int) filesize($validPdf),
        ));

        $this->assertSame(ContractDocumentCategory::MAIN_CONTRACT, $uploaded->documentCategory);
        $this->assertSame(hash_file('sha256', $validPdf), $uploaded->sha256Hash);
        $this->assertSame('application/pdf', $uploaded->mimeType);
        $this->assertTrue(is_file($storageDir . '/' . $uploaded->storedFilename));
        $this->assertSame(1, $contractService->getContractById($contractA->id)?->attachmentCount);

        $afterMainDoc = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($contractA->id));
        $this->assertFalse(in_array('CTR_MISSING_MAIN_DOC', $afterMainDoc, true));
        $this->assertTrue(in_array('CTR_MISSING_AVV_SAAS', $afterMainDoc, true));

        // 4. Download-Auflösung & Cross-Contract-IDOR-Schutz
        $resolved = $attachmentService->resolveDownloadFile($contractA->id, $uploaded->id);
        $this->assertSame($uploaded->id, $resolved['attachment']->id);
        $this->assertTrue(is_file($resolved['absolutePath']));

        $idorBlocked = false;
        try {
            $attachmentService->resolveDownloadFile($contractB->id, $uploaded->id);
        } catch (NotFoundException) {
            $idorBlocked = true;
        }
        $this->assertTrue($idorBlocked, 'Cross-Contract-IDOR beim Download muss geblockt werden');

        // 5. Kopie aus Anwendungsbeschaffung (AVV)
        $procAvvFile = $this->tempDir . '/uploads/avv_procurement.pdf';
        file_put_contents($procAvvFile, "%PDF-1.4\n% AVV Procurement\n%%EOF\n");
        $copiedAvv = $attachmentService->copyFromProcurementAttachment(
            contractId: $contractA->id,
            actorUserId: 1,
            sourcePath: $procAvvFile,
            originalFilename: 'AVV_CloudCRM.pdf',
            mimeType: 'application/pdf',
            category: ContractDocumentCategory::AVV_GDPR,
            description: 'Übernommen aus Beschaffung APP#2026-11-15-0001',
        );
        $this->assertTrue($copiedAvv !== null);
        $this->assertSame(ContractDocumentCategory::AVV_GDPR, $copiedAvv->documentCategory);
        $policyService->evaluateContractById($contractA->id);

        $afterAvv = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($contractA->id));
        $this->assertFalse(in_array('CTR_MISSING_AVV_SAAS', $afterAvv, true));

        // 6. Einzelnes Löschen entfernt Datei physisch und reaktiviert Policy
        $storedPathMain = $storageDir . '/' . $uploaded->storedFilename;
        $attachmentService->deleteAttachment($contractA->id, $uploaded->id, actorUserId: 1);
        $this->assertFalse(is_file($storedPathMain));
        $afterDeleteCodes = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($contractA->id));
        $this->assertTrue(in_array('CTR_MISSING_MAIN_DOC', $afterDeleteCodes, true));

        // 7. Vertragslöschung bereinigt verbleibende physische Anhänge
        $storedPathAvv = $storageDir . '/' . $copiedAvv->storedFilename;
        $this->assertTrue(is_file($storedPathAvv));
        $contractService->deleteContract($contractA->id, actorUserId: 1);
        $this->assertFalse(is_file($storedPathAvv));
    }

    private function testPolicyEngineAllNineRuleTypesAndAutoResolution(): void
    {
        $env = $this->createEnvironment('policy_test');
        /** @var \stdClass $state */
        $state = $env['state'];
        /** @var ContractService $contractService */
        $contractService = $env['contractService'];
        /** @var ContractPolicyEvaluationService $policyService */
        $policyService = $env['policyService'];

        $badContract = $contractService->createContract(new CreateContractDto(
            contractNumber: 'CTR-2026-BAD1',
            title: 'Problematischer SaaS-Vertrag',
            contractType: ContractType::SAAS,
            vendorName: 'LegacySaaS GmbH',
            costCenter: null,
            costAmount: null,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2024-01-01'),
            endDate: new DateTimeImmutable('2026-10-01'),
            cancellationPeriodDays: 30,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 2,
            hasCosts: true,
        ), actorUserId: 1);

        // Alter auf > 365 Tage zurückdatieren
        $c = $state->contracts[$badContract->id];
        $state->contracts[$badContract->id] = new Contract(
            id: $c->id,
            contractNumber: $c->contractNumber,
            title: $c->title,
            contractType: $c->contractType,
            vendorName: $c->vendorName,
            costCenter: $c->costCenter,
            costAmount: $c->costAmount,
            costInterval: $c->costInterval,
            startDate: $c->startDate,
            endDate: $c->endDate,
            cancellationPeriodDays: $c->cancellationPeriodDays,
            autoRenewalMonths: $c->autoRenewalMonths,
            status: $c->status,
            responsibleUserId: $c->responsibleUserId,
            notes: $c->notes,
            createdAt: $c->createdAt,
            updatedAt: new DateTimeImmutable('2025-01-01 00:00:00', new DateTimeZone('UTC')),
            hasCosts: $c->hasCosts,
        );

        // Ausgemustertes CI & überbuchten Lizenzpool zuordnen
        $contractService->linkAsset($badContract->id, 11, actorUserId: 1);
        $state->licensesByContract[$badContract->id] = [[
            'id' => 1,
            'name' => 'Legacy Seats',
            'total_quantity' => 1,
            'assigned_count' => 2,
            'expiry_date' => '2026-06-01',
        ]];

        $res = $policyService->evaluateAllRules(actorUserId: 1);
        $this->assertSame(1, $res->evaluatedContractsCount);
        $this->assertSame(9, $res->activeRulesCount);

        $openCodes = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($badContract->id));
        foreach ([
            'CTR_EXPIRED_ACTIVE',
            'CTR_DEADLINE_CRITICAL',
            'CTR_INACTIVE_OWNER',
            'CTR_MISSING_MAIN_DOC',
            'CTR_MISSING_AVV_SAAS',
            'CTR_DECOMMISSIONED_CI',
            'CTR_MISSING_COST_AMOUNT',
            'CTR_STALE_REVIEW',
            'CTR_LICENSE_NON_COMPLIANT',
        ] as $expectedCode) {
            $this->assertTrue(in_array($expectedCode, $openCodes, true), "Erwarteter Verstoß {$expectedCode} fehlt");
        }

        // Beheben durch Update (Typwechsel SAAS -> MAINTENANCE, Enddatum Zukunft, aktiver Owner, Betrag)
        $contractService->updateContract(new UpdateContractDto(
            id: $badContract->id,
            contractNumber: $badContract->contractNumber,
            title: $badContract->title,
            contractType: ContractType::MAINTENANCE,
            vendorName: $badContract->vendorName,
            costCenter: null,
            costAmount: 1000.0,
            costInterval: 'yearly',
            startDate: $badContract->startDate,
            endDate: new DateTimeImmutable('2028-12-31'),
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
            hasCosts: true,
        ), actorUserId: 1);

        $afterFixCodes = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($badContract->id));
        $this->assertFalse(in_array('CTR_MISSING_AVV_SAAS', $afterFixCodes, true));
        $this->assertFalse(in_array('CTR_EXPIRED_ACTIVE', $afterFixCodes, true));
        $this->assertFalse(in_array('CTR_DEADLINE_CRITICAL', $afterFixCodes, true));
        $this->assertFalse(in_array('CTR_INACTIVE_OWNER', $afterFixCodes, true));
        $this->assertFalse(in_array('CTR_MISSING_COST_AMOUNT', $afterFixCodes, true));
        $this->assertFalse(in_array('CTR_STALE_REVIEW', $afterFixCodes, true));

        // Decommissioned CI entknüpfen
        $contractService->unlinkAsset($badContract->id, 11, actorUserId: 1);
        $afterUnlinkCodes = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($badContract->id));
        $this->assertFalse(in_array('CTR_DECOMMISSIONED_CI', $afterUnlinkCodes, true));

        // Status auf CANCELLED -> schließt alle offenen Verstöße
        $contractService->updateContract(new UpdateContractDto(
            id: $badContract->id,
            contractNumber: $badContract->contractNumber,
            title: $badContract->title,
            contractType: ContractType::MAINTENANCE,
            vendorName: $badContract->vendorName,
            costCenter: null,
            costAmount: 1000.0,
            costInterval: 'yearly',
            startDate: $badContract->startDate,
            endDate: new DateTimeImmutable('2028-12-31'),
            cancellationPeriodDays: 90,
            autoRenewalMonths: 12,
            status: ContractStatus::CANCELLED,
            responsibleUserId: 1,
            hasCosts: true,
        ), actorUserId: 1);
        $this->assertSame(0, count($policyService->getOpenViolationsForContract($badContract->id)));
    }

    private function testPolicyRuleManagementAndSystemProtection(): void
    {
        $env = $this->createEnvironment('rules_test');
        /** @var ContractService $contractService */
        $contractService = $env['contractService'];
        /** @var ContractPolicyEvaluationService $policyService */
        $policyService = $env['policyService'];
        /** @var ContractPolicyRepository $policyRepo */
        $policyRepo = $env['policyRepo'];

        $orphanContract = $contractService->createContract(new CreateContractDto(
            contractNumber: 'CTR-2026-ORPH1',
            title: 'Verwaister Wartungsvertrag',
            contractType: ContractType::MAINTENANCE,
            vendorName: 'Maint AG',
            costCenter: null,
            costAmount: 500.0,
            costInterval: 'yearly',
            startDate: new DateTimeImmutable('2026-01-01'),
            endDate: new DateTimeImmutable('2028-01-01'),
            cancellationPeriodDays: 60,
            autoRenewalMonths: 12,
            status: ContractStatus::ACTIVE,
            responsibleUserId: 1,
            hasCosts: true,
        ), actorUserId: 1);

        // Systemregel geschützt gegen Löschen
        $sysRule = $policyRepo->findRuleByCode('CTR_MISSING_MAIN_DOC');
        $this->assertTrue($sysRule !== null && $sysRule->isSystem);
        $deleteBlocked = false;
        try {
            $policyService->deleteRule($sysRule->id, actorUserId: 1);
        } catch (ValidationException) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked);

        // Systemregel deaktivieren schließt offene Verstöße
        $policyService->toggleRule($sysRule->id, false, actorUserId: 1);
        $openAfterDisable = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($orphanContract->id));
        $this->assertFalse(in_array('CTR_MISSING_MAIN_DOC', $openAfterDisable, true));

        // Benutzerdefinierte UNLINKED_CONTRACT-Regel anlegen
        $orphanRule = $policyService->createRule(new SaveContractPolicyRuleDto(
            id: null,
            code: '',
            name: 'Verwaister Vertrag ohne Asset/Lizenz',
            description: 'Erkennt Verträge ohne Zuordnung.',
            severity: ContractPolicySeverity::INFO,
            filterContractType: null,
            ruleType: ContractPolicyRuleType::UNLINKED_CONTRACT,
            parameters: null,
            isActive: true,
        ), actorUserId: 1);

        $this->assertFalse($orphanRule->isSystem);
        $this->assertTrue(str_starts_with($orphanRule->code, 'CTR_CUSTOM_'));
        $this->assertSame(1, $orphanRule->violationCount);

        // Aktives CI verknüpfen -> löst UNLINKED_CONTRACT sofort auf
        $contractService->linkAsset($orphanContract->id, 10, actorUserId: 1);
        $openAfterLink = array_map(static fn($v): string => $v->ruleCode, $policyService->getOpenViolationsForContract($orphanContract->id));
        $this->assertFalse(in_array($orphanRule->code, $openAfterLink, true));

        // Benutzerdefinierte Regel bearbeiten & löschen
        $edited = $policyService->updateRule(new SaveContractPolicyRuleDto(
            id: $orphanRule->id,
            code: $orphanRule->code,
            name: 'Verwaister Wartungsvertrag',
            description: 'Aktualisierte Beschreibung',
            severity: ContractPolicySeverity::WARNING,
            filterContractType: ContractType::MAINTENANCE,
            ruleType: ContractPolicyRuleType::UNLINKED_CONTRACT,
            parameters: null,
            isActive: true,
        ), actorUserId: 1);
        $this->assertSame(ContractPolicySeverity::WARNING, $edited->severity);
        $this->assertSame(ContractType::MAINTENANCE, $edited->filterContractType);

        $policyService->deleteRule($orphanRule->id, actorUserId: 1);
        $this->assertSame(null, $policyRepo->findRuleById($orphanRule->id));
    }

    private function testNavigationSidebarAndMigrationsParity(): void
    {
        $moduleService = new class extends ModuleManagementService {
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool
            {
                $val = $module instanceof SystemModule ? $module->value : $module;
                return $val === SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT->value;
            }
        };

        $navService = new NavigationService(
            moduleService:                 $moduleService,
            permissionChecker:             static fn(string $p): bool => in_array($p, ['contract.view', 'license.view'], true),
            mimResponderChecker:           static fn(int $id): bool => false,
            pendingDualControlCounter:     static fn(): int => 0,
            openContractViolationsCounter: static fn(): int => 4,
        );

        $groups = $navService->buildForContext(new NavigationContextDto(
            currentPath:                 '/contracts/health',
            currentTab:                  '',
            roleSlug:                    'teamlead',
            userId:                      1,
            isReadOnlyRevisor:           false,
            pendingDualControlCount:     0,
            openContractViolationsCount: 4,
        ));

        $contractsGroup = null;
        foreach ($groups as $g) {
            if ($g->id === 'contracts-licenses') {
                $contractsGroup = $g;
                break;
            }
        }
        $this->assertTrue($contractsGroup !== null);
        $this->assertSame(3, count($contractsGroup->items));
        $this->assertFalse($contractsGroup->items[0]->isActive);
        $this->assertSame('/contracts/health', $contractsGroup->items[1]->href);
        $this->assertTrue($contractsGroup->items[1]->isActive);
        $this->assertSame(4, $contractsGroup->items[1]->badgeCount);

        $rootDir = dirname(__DIR__, 2);
        $files = [
            $rootDir . '/database/migrations/093_extend_contracts_documents_and_policies.sql',
            $rootDir . '/database/migrations/mysql/093_extend_contracts_documents_and_policies.sql',
            $rootDir . '/database/migrations/pgsql/093_extend_contracts_documents_and_policies.sql',
            $rootDir . '/database/migrations/sqlsrv/093_extend_contracts_documents_and_policies.sql',
        ];
        foreach ($files as $f) {
            $this->assertTrue(is_file($f), "Migration fehlt: {$f}");
            $sql = (string) file_get_contents($f);
            $this->assertTrue(str_contains($sql, 'has_costs'), "has_costs fehlt in {$f}");
            $this->assertTrue(str_contains($sql, 'contract_attachments'), "contract_attachments fehlt in {$f}");
            $this->assertTrue(str_contains($sql, 'contract_policy_rules'), "contract_policy_rules fehlt in {$f}");
            $this->assertTrue(str_contains($sql, 'contract_policy_violations'), "contract_policy_violations fehlt in {$f}");
            $this->assertTrue(str_contains($sql, 'contract.policy_manage'), "contract.policy_manage fehlt in {$f}");
        }
    }

    private function removeDirectoryRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectoryRecursive($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ContractDocumentsAndHealthPoliciesTest())->runAll();
}
