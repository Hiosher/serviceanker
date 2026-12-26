<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCiPolicyRuleDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiNetworkExposure;
use App\Enums\CiPolicyRuleType;
use App\Enums\CiPolicySeverity;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CiPolicyRule;
use App\Models\CiPolicyViolation;
use App\Models\CmdbTypeTemplate;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Services\CiPolicyEvaluationService;
use App\Services\ModuleManagementService;
use App\Services\NavigationService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockCmdbF113Pdo')) {
    final class MockCmdbF113Pdo extends PDO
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

final class CmdbHealthPoliciesTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-15 12:00:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    public function runAll(): void
    {
        $this->testEnumsAndModelParsing();
        $this->testAllTenRuleTypesAndDecommissionedExclusion();
        $this->testRuleCrudSystemProtectionAndValidation();
        $this->testDeletedCustomCiTypeCleanup();
        $this->testNavigationVisibilityAndMigrationParity();

        echo "[OK] CmdbHealthPoliciesTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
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
     * @return array{service: CiPolicyEvaluationService, state: \stdClass, policyRepo: CiPolicyRepository}
     */
    private function createEnvironment(): array
    {
        $pdo = new MockCmdbF113Pdo();
        $state = new \stdClass();
        $state->now = $this->now;
        $state->cis = [];
        $state->relations = [];
        $state->contracts = [];
        $state->baselines = [];
        $state->drifts = [];
        $state->users = [
            1 => ['exists' => true, 'is_active' => true, 'full_name' => 'Active Admin'],
            2 => ['exists' => true, 'is_active' => false, 'full_name' => 'Inactive Former User'],
        ];
        $state->positionActiveCounts = [
            10 => 1,
            20 => 0,
        ];
        $state->templates = [
            CmdbTypeTemplate::fromDatabaseRow([
                'id'                => 1,
                'ci_type'           => 'server',
                'is_system'         => 1,
                'schema_definition' => json_encode([
                    ['key' => 'serial_number', 'label' => 'Seriennummer', 'type' => 'text', 'required' => false],
                ]),
            ]),
            CmdbTypeTemplate::fromDatabaseRow([
                'id'                => 2,
                'ci_type'           => 'printer',
                'label'             => 'Drucker',
                'icon'              => 'hard-drive',
                'is_system'         => 0,
                'schema_definition' => json_encode([
                    ['key' => 'toner_model', 'label' => 'Tonermodell', 'type' => 'text', 'required' => false],
                ]),
            ]),
        ];
        $state->rules = [];
        $state->ruleSeq = 0;
        $state->violations = [];
        $state->violationSeq = 0;
        $state->auditLogs = [];

        $seedRules = [
            ['RULE_OWNER', 'Fehlender Owner', 'Desc', CiPolicySeverity::WARNING, [], null, CiPolicyRuleType::MISSING_OWNER, null, true, true],
            ['RULE_RELATION', 'Verwaistes CI', 'Desc', CiPolicySeverity::INFO, [], null, CiPolicyRuleType::MISSING_RELATIONSHIP, null, true, true],
            ['RULE_CONTRACT', 'Fehlender Vertrag', 'Desc', CiPolicySeverity::WARNING, ['server', 'workstation', 'network'], CiStatus::OPERATIONAL, CiPolicyRuleType::UNLINKED_CONTRACT, null, true, true],
            ['RULE_STALE', 'Veraltet > 180 Tage', 'Desc', CiPolicySeverity::INFO, [], null, CiPolicyRuleType::LIFECYCLE_STALE, ['max_days' => 180], true, true],
            ['RULE_INACTIVE_OWNER', 'Inaktiver Owner', 'Desc', CiPolicySeverity::CRITICAL, [], null, CiPolicyRuleType::INACTIVE_OWNER, null, true, true],
            ['RULE_MISSING_ASSET_TAG', 'Fehlender Asset-Tag', 'Desc', CiPolicySeverity::INFO, ['server', 'workstation', 'network'], null, CiPolicyRuleType::MISSING_FIELD, ['field_key' => 'core:asset_tag'], true, true],
            ['RULE_MISSING_BASELINE', 'Fehlende Baseline', 'Desc', CiPolicySeverity::WARNING, [], CiStatus::OPERATIONAL, CiPolicyRuleType::MISSING_BASELINE, null, true, true],
            ['RULE_OPEN_DRIFT', 'Offener Drift', 'Desc', CiPolicySeverity::WARNING, [], null, CiPolicyRuleType::OPEN_DRIFT, ['max_days' => 0], true, true],
            ['RULE_UNKNOWN_ACCESS_CONTROL', 'Zugriffskontrolle unbekannt', 'Desc', CiPolicySeverity::WARNING, [], null, CiPolicyRuleType::UNKNOWN_ACCESS_CONTROL, null, true, true],
            ['RULE_EXPOSED_CRITICAL', 'Exponiert/Kritisch', 'Desc', CiPolicySeverity::CRITICAL, [], CiStatus::OPERATIONAL, CiPolicyRuleType::EXPOSED_CRITICAL_CI, [
                'min_criticality'     => 'high',
                'network_exposures'   => ['internet_exposed', 'dmz'],
                'required_safeguards' => ['owner', 'baseline', 'access_control_classified'],
            ], true, true],
        ];

        foreach ($seedRules as [$code, $name, $desc, $sev, $types, $status, $rType, $params, $active, $sys]) {
            $id = ++$state->ruleSeq;
            $state->rules[$id] = new CiPolicyRule(
                id:             $id,
                code:           $code,
                name:           $name,
                description:    $desc,
                severity:       $sev,
                filterCiType:   CiPolicyRule::encodeFilterCiTypes($types),
                ruleType:       $rType,
                parameters:     $params,
                isActive:       $active,
                createdAt:      $this->now,
                violationCount: 0,
                filterCiTypes:  $types,
                filterCiStatus: $status,
                isSystem:       $sys,
                updatedAt:      $this->now,
            );
        }

        $policyRepo = new class($pdo, $state) extends CiPolicyRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }

            private function hydrateCount(CiPolicyRule $r): CiPolicyRule
            {
                $cnt = 0;
                foreach ($this->state->violations as $v) {
                    if ($v->ruleId === $r->id && $v->resolvedAt === null) {
                        $cnt++;
                    }
                }
                return new CiPolicyRule(
                    id:             $r->id,
                    code:           $r->code,
                    name:           $r->name,
                    description:    $r->description,
                    severity:       $r->severity,
                    filterCiType:   $r->filterCiType,
                    ruleType:       $r->ruleType,
                    parameters:     $r->parameters,
                    isActive:       $r->isActive,
                    createdAt:      $r->createdAt,
                    violationCount: $cnt,
                    filterCiTypes:  $r->effectiveFilterCiTypes(),
                    filterCiStatus: $r->filterCiStatus,
                    isSystem:       $r->isSystem,
                    updatedAt:      $r->updatedAt,
                );
            }

            public function getActiveRules(): array
            {
                $out = [];
                foreach ($this->state->rules as $r) {
                    if ($r->isActive) {
                        $out[] = $this->hydrateCount($r);
                    }
                }
                return $out;
            }

            public function getAllRules(): array
            {
                return array_values(array_map(fn(CiPolicyRule $r) => $this->hydrateCount($r), $this->state->rules));
            }

            public function findRuleById(int $id): ?CiPolicyRule
            {
                return isset($this->state->rules[$id]) ? $this->hydrateCount($this->state->rules[$id]) : null;
            }

            public function findRuleByCode(string $code): ?CiPolicyRule
            {
                foreach ($this->state->rules as $r) {
                    if ($r->code === $code) {
                        return $this->hydrateCount($r);
                    }
                }
                return null;
            }

            public function insertRule(SaveCiPolicyRuleDto $dto, bool $isSystem = false): int
            {
                $id = ++$this->state->ruleSeq;
                $this->state->rules[$id] = new CiPolicyRule(
                    id:             $id,
                    code:           $dto->code,
                    name:           $dto->name,
                    description:    $dto->description,
                    severity:       $dto->severity,
                    filterCiType:   CiPolicyRule::encodeFilterCiTypes($dto->filterCiTypes),
                    ruleType:       $dto->ruleType,
                    parameters:     $dto->parameters,
                    isActive:       $dto->isActive,
                    createdAt:      $this->state->now,
                    violationCount: 0,
                    filterCiTypes:  $dto->filterCiTypes,
                    filterCiStatus: $dto->filterCiStatus,
                    isSystem:       $isSystem,
                    updatedAt:      $this->state->now,
                );
                return $id;
            }

            public function updateRule(SaveCiPolicyRuleDto $dto): bool
            {
                if (!isset($this->state->rules[$dto->id])) {
                    return false;
                }
                $old = $this->state->rules[$dto->id];
                $this->state->rules[$dto->id] = new CiPolicyRule(
                    id:             $old->id,
                    code:           $old->code,
                    name:           $dto->name,
                    description:    $dto->description,
                    severity:       $dto->severity,
                    filterCiType:   CiPolicyRule::encodeFilterCiTypes($dto->filterCiTypes),
                    ruleType:       $dto->ruleType,
                    parameters:     $dto->parameters,
                    isActive:       $dto->isActive,
                    createdAt:      $old->createdAt,
                    violationCount: 0,
                    filterCiTypes:  $dto->filterCiTypes,
                    filterCiStatus: $dto->filterCiStatus,
                    isSystem:       $old->isSystem,
                    updatedAt:      $this->state->now,
                );
                return true;
            }

            public function toggleRule(int $id, bool $isActive): bool
            {
                if (!isset($this->state->rules[$id])) {
                    return false;
                }
                $old = $this->state->rules[$id];
                $this->state->rules[$id] = new CiPolicyRule(
                    id:             $old->id,
                    code:           $old->code,
                    name:           $old->name,
                    description:    $old->description,
                    severity:       $old->severity,
                    filterCiType:   $old->filterCiType,
                    ruleType:       $old->ruleType,
                    parameters:     $old->parameters,
                    isActive:       $isActive,
                    createdAt:      $old->createdAt,
                    violationCount: 0,
                    filterCiTypes:  $old->effectiveFilterCiTypes(),
                    filterCiStatus: $old->filterCiStatus,
                    isSystem:       $old->isSystem,
                    updatedAt:      $this->state->now,
                );
                return true;
            }

            public function updateRuleFilterTypes(int $id, array $filterCiTypes, bool $isActive): bool
            {
                if (!isset($this->state->rules[$id])) {
                    return false;
                }
                $old = $this->state->rules[$id];
                $this->state->rules[$id] = new CiPolicyRule(
                    id:             $old->id,
                    code:           $old->code,
                    name:           $old->name,
                    description:    $old->description,
                    severity:       $old->severity,
                    filterCiType:   CiPolicyRule::encodeFilterCiTypes($filterCiTypes),
                    ruleType:       $old->ruleType,
                    parameters:     $old->parameters,
                    isActive:       $isActive,
                    createdAt:      $old->createdAt,
                    violationCount: 0,
                    filterCiTypes:  $filterCiTypes,
                    filterCiStatus: $old->filterCiStatus,
                    isSystem:       $old->isSystem,
                    updatedAt:      $this->state->now,
                );
                return true;
            }

            public function deleteRule(int $id): bool
            {
                if (!isset($this->state->rules[$id]) || $this->state->rules[$id]->isSystem) {
                    return false;
                }
                unset($this->state->rules[$id]);
                foreach ($this->state->violations as $k => $v) {
                    if ($v->ruleId === $id) {
                        unset($this->state->violations[$k]);
                    }
                }
                return true;
            }

            public function recordViolation(int $ruleId, int $ciId, string $message, ?DateTimeImmutable $now = null): bool
            {
                $key = "{$ruleId}:{$ciId}";
                $rule = $this->state->rules[$ruleId];
                $ci = $this->state->cis[$ciId];
                $ts = $now ?? $this->state->now;
                if (isset($this->state->violations[$key])) {
                    $existing = $this->state->violations[$key];
                    $wasResolved = $existing->resolvedAt !== null;
                    $this->state->violations[$key] = new CiPolicyViolation(
                        $existing->id, $ruleId, $rule->code, $rule->name, $rule->severity,
                        $ciId, $ci->ciNumber, $ci->name, $ci->type->value, $message,
                        $wasResolved ? $ts : $existing->detectedAt, null
                    );
                    return $wasResolved;
                }
                $this->state->violations[$key] = new CiPolicyViolation(
                    ++$this->state->violationSeq, $ruleId, $rule->code, $rule->name, $rule->severity,
                    $ciId, $ci->ciNumber, $ci->name, $ci->type->value, $message, $ts, null
                );
                return true;
            }

            public function resolveViolation(int $ruleId, int $ciId, ?DateTimeImmutable $now = null): bool
            {
                $key = "{$ruleId}:{$ciId}";
                if (!isset($this->state->violations[$key]) || $this->state->violations[$key]->resolvedAt !== null) {
                    return false;
                }
                $old = $this->state->violations[$key];
                $this->state->violations[$key] = new CiPolicyViolation(
                    $old->id, $old->ruleId, $old->ruleCode, $old->ruleName, $old->ruleSeverity,
                    $old->ciId, $old->ciNumber, $old->ciName, $old->ciType, $old->violationMessage,
                    $old->detectedAt, $now ?? $this->state->now
                );
                return true;
            }

            public function resolveAllForCi(int $ciId, ?DateTimeImmutable $now = null): int
            {
                $cnt = 0;
                foreach ($this->state->violations as $v) {
                    if ($v->ciId === $ciId && $v->resolvedAt === null) {
                        $this->resolveViolation($v->ruleId, $v->ciId, $now);
                        $cnt++;
                    }
                }
                return $cnt;
            }

            public function resolveAllForRule(int $ruleId, ?DateTimeImmutable $now = null): int
            {
                $cnt = 0;
                foreach ($this->state->violations as $v) {
                    if ($v->ruleId === $ruleId && $v->resolvedAt === null) {
                        $this->resolveViolation($v->ruleId, $v->ciId, $now);
                        $cnt++;
                    }
                }
                return $cnt;
            }

            public function resolveViolationsForInactiveRules(?DateTimeImmutable $now = null): int
            {
                $cnt = 0;
                foreach ($this->state->rules as $r) {
                    if (!$r->isActive) {
                        $cnt += $this->resolveAllForRule($r->id, $now);
                    }
                }
                return $cnt;
            }

            public function getViolations(?string $severity = null, ?int $ruleId = null, ?string $ciType = null, ?int $ciId = null): array
            {
                $out = [];
                foreach ($this->state->violations as $v) {
                    if ($v->resolvedAt !== null) continue;
                    $rule = $this->state->rules[$v->ruleId] ?? null;
                    if ($rule === null || !$rule->isActive) continue;
                    if ($severity !== null && $severity !== '' && $rule->severity->value !== $severity) continue;
                    if ($ruleId !== null && $ruleId > 0 && $v->ruleId !== $ruleId) continue;
                    if ($ciType !== null && $ciType !== '' && $v->ciType !== $ciType) continue;
                    if ($ciId !== null && $ciId > 0 && $v->ciId !== $ciId) continue;
                    $out[] = $v;
                }
                return $out;
            }

            public function countOpenViolations(): int
            {
                return count($this->getViolations());
            }

            public function getViolationsGroupedBySeverity(): array
            {
                $stats = ['critical' => 0, 'warning' => 0, 'info' => 0];
                foreach ($this->getViolations() as $v) {
                    $stats[$v->ruleSeverity->value] = ($stats[$v->ruleSeverity->value] ?? 0) + 1;
                }
                return $stats;
            }

            public function hasActiveContractForCi(int $ciId): ?bool
            {
                return !empty($this->state->contracts[$ciId]);
            }

            public function hasApprovedBaselineForCi(int $ciId): bool
            {
                return !empty($this->state->baselines[$ciId]);
            }

            public function getOpenDriftSummaryForCi(int $ciId, ?DateTimeImmutable $olderThanCutoff = null): array
            {
                $drifts = $this->state->drifts[$ciId] ?? [];
                $matching = [];
                foreach ($drifts as $detectedAt) {
                    if ($olderThanCutoff === null || $detectedAt <= $olderThanCutoff) {
                        $matching[] = $detectedAt;
                    }
                }
                if ($matching === []) {
                    return ['count' => 0, 'oldest_detected_at' => null];
                }
                usort($matching, static fn(DateTimeImmutable $a, DateTimeImmutable $b): int => $a <=> $b);
                return ['count' => count($matching), 'oldest_detected_at' => $matching[0]];
            }

            public function findUserStatusById(int $userId): array
            {
                return $this->state->users[$userId] ?? ['exists' => false, 'is_active' => false, 'full_name' => '#' . $userId];
            }

            public function countActiveHoldersForPosition(int $positionId, string $todayYmd): int
            {
                return (int) ($this->state->positionActiveCounts[$positionId] ?? 0);
            }
        };

        $cmdbRepo = new class($pdo, $state) extends CmdbRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array
            {
                return array_values($this->state->cis);
            }
            public function findById(int $id): ?ConfigurationItem
            {
                return $this->state->cis[$id] ?? null;
            }
            public function findRelationshipsForCi(int $ciId): array
            {
                return $this->state->relations[$ciId] ?? [];
            }
        };

        $templateRepo = new class($pdo, $state) extends CmdbTypeTemplateRepository {
            public function __construct(PDO $pdo, private \stdClass $state) { parent::__construct($pdo); }
            public function findAll(): array
            {
                return $this->state->templates;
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

        $service = new CiPolicyEvaluationService(
            policyRepository:   $policyRepo,
            cmdbRepository:     $cmdbRepo,
            auditLogger:        $auditRepo,
            pdo:                $pdo,
            clock:              $this->clock,
            templateRepository: $templateRepo,
        );

        return ['service' => $service, 'state' => $state, 'policyRepo' => $policyRepo];
    }

    private function makeCi(
        int $id,
        string $number,
        string $name,
        CiType|CustomCiType $type = CiType::SERVER,
        CiStatus $status = CiStatus::OPERATIONAL,
        ?int $ownerId = 1,
        ?int $businessOwnerId = null,
        ?int $accessManagerId = null,
        ?int $techPosId = null,
        ?int $boPosId = null,
        ?int $amPosId = null,
        ?string $location = 'RZ-1',
        ?string $ipAddress = '10.0.0.10',
        ?string $assetTag = 'INV-0001',
        ?array $attributes = ['serial_number' => 'SN-100'],
        ?DateTimeImmutable $updatedAt = null,
        ?DateTimeImmutable $lastDiscovery = null,
        ?DateTimeImmutable $lastSynced = null,
        CiSecurityCriticality $criticality = CiSecurityCriticality::NORMAL,
        CiNetworkExposure $exposure = CiNetworkExposure::INTERNAL,
        CiAccessControlStatus $accessControl = CiAccessControlStatus::YES,
    ): ConfigurationItem {
        $ts = $updatedAt ?? $this->now->modify('-5 days');
        return new ConfigurationItem(
            id:                        $id,
            ciNumber:                  $number,
            name:                      $name,
            type:                      $type,
            status:                    $status,
            ownerId:                   $ownerId,
            ownerName:                 'Owner',
            location:                  $location,
            ipAddress:                 $ipAddress,
            attributes:                $attributes,
            createdAt:                 $ts,
            updatedAt:                 $ts,
            assetTag:                  $assetTag,
            lastDiscoverySyncAt:       $lastDiscovery,
            businessOwnerId:           $businessOwnerId,
            accessManagerId:           $accessManagerId,
            businessOwnerPositionId:   $boPosId,
            businessOwnerPositionName: $boPosId !== null ? 'Fachleitung' : null,
            technicalOwnerPositionId:  $techPosId,
            technicalOwnerPositionName:$techPosId !== null ? 'Server-Betrieb' : null,
            accessManagerPositionId:   $amPosId,
            accessManagerPositionName: $amPosId !== null ? 'IAM-Team' : null,
            lastSyncedAt:              $lastSynced,
            securityCriticality:       $criticality,
            networkExposure:           $exposure,
            accessControlStatus:       $accessControl,
        );
    }

    private function testEnumsAndModelParsing(): void
    {
        $this->assertSame(10, count(CiPolicyRuleType::cases()), 'Es müssen exakt 10 CiPolicyRuleType-Fälle existieren.');
        foreach (CiPolicyRuleType::cases() as $rt) {
            $this->assertTrue(trim($rt->label('de')) !== '', "DE Label für {$rt->value} fehlt");
            $this->assertTrue(trim($rt->label('en')) !== '', "EN Label für {$rt->value} fehlt");
            $this->assertTrue(trim($rt->description('de')) !== '', "DE Description für {$rt->value} fehlt");
            $this->assertTrue(trim($rt->description('en')) !== '', "EN Description für {$rt->value} fehlt");
        }

        $this->assertSame('days', CiPolicyRuleType::LIFECYCLE_STALE->parameterMode());
        $this->assertSame(1, CiPolicyRuleType::LIFECYCLE_STALE->minDays());
        $this->assertSame('days', CiPolicyRuleType::OPEN_DRIFT->parameterMode());
        $this->assertSame(0, CiPolicyRuleType::OPEN_DRIFT->minDays());
        $this->assertSame('field', CiPolicyRuleType::MISSING_FIELD->parameterMode());
        $this->assertSame('exposure_safeguards', CiPolicyRuleType::EXPOSED_CRITICAL_CI->parameterMode());

        // JSON-Array- und Legacy-String-Parsing in CiPolicyRule::fromDatabaseRow
        $multiRule = CiPolicyRule::fromDatabaseRow([
            'id'               => 1,
            'code'             => 'RULE_TEST_MULTI',
            'name'             => 'Test',
            'description'      => 'Desc',
            'severity'         => 'warning',
            'filter_ci_type'   => '["server","network","printer"]',
            'filter_ci_status' => 'operational',
            'rule_type'        => 'unlinked_contract',
            'is_active'        => 1,
            'is_system'        => 1,
            'created_at'       => '2026-12-01 00:00:00',
        ]);
        $this->assertSame(['server', 'network', 'printer'], $multiRule->effectiveFilterCiTypes());
        $this->assertTrue($multiRule->matchesCiType('printer'));
        $this->assertFalse($multiRule->matchesCiType('software'));
        $this->assertTrue($multiRule->matchesCiStatus(CiStatus::OPERATIONAL));
        $this->assertFalse($multiRule->matchesCiStatus(CiStatus::MAINTENANCE));
        $this->assertFalse($multiRule->matchesCiStatus(CiStatus::DECOMMISSIONED));
        $this->assertTrue($multiRule->isSystem);

        $legacyRule = CiPolicyRule::fromDatabaseRow([
            'id'               => 2,
            'code'             => 'RULE_LEGACY',
            'name'             => 'Legacy',
            'description'      => 'Desc',
            'severity'         => 'info',
            'filter_ci_type'   => 'database',
            'filter_ci_status' => null,
            'rule_type'        => 'missing_owner',
            'is_active'        => 1,
            'created_at'       => '2026-12-01 00:00:00',
        ]);
        $this->assertSame(['database'], $legacyRule->effectiveFilterCiTypes());
        $this->assertTrue($legacyRule->matchesCiStatus(CiStatus::MAINTENANCE));
        $this->assertFalse($legacyRule->matchesCiStatus(CiStatus::DECOMMISSIONED), 'Ausgemusterte CIs müssen immer ausgeschlossen bleiben.');
    }

    private function testAllTenRuleTypesAndDecommissionedExclusion(): void
    {
        $env = $this->createEnvironment();
        $service = $env['service'];
        $state = $env['state'];

        // CI 1: Vollständig konformes Produktiv-CI (darf 0 Verstöße auslösen)
        $state->cis[1] = $this->makeCi(
            id: 1,
            number: 'CI-SRV-0001',
            name: 'Compliant Prod Server',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: 2,          // Veraltete gecachte User-ID -> darf NICHT feuern, weil Stelle #10 aktiv besetzt ist!
            techPosId: 10,
            updatedAt: $this->now->modify('-250 days'),
            lastSynced: $this->now->modify('-3 days'), // External-CMDB-Sync ist frisch -> darf NICHT stale sein!
            criticality: CiSecurityCriticality::VERY_HIGH,
            exposure: CiNetworkExposure::INTERNET_EXPOSED,
            accessControl: CiAccessControlStatus::YES,
        );
        $state->relations[1] = [['id' => 1]];
        $state->contracts[1] = true;
        $state->baselines[1] = true;

        // CI 2: Verletzer für alle 9 aktiven Regeln außer inactive_owner (hat keinen Owner, keine Relation, keinen Vertrag, veraltet, kein Asset-Tag, keine Baseline, offenen Drift, accessControl=unknown, exposed+high)
        $state->cis[2] = $this->makeCi(
            id: 2,
            number: 'CI-SRV-0002',
            name: 'Broken Exposed Server',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            assetTag: null,
            attributes: [],
            updatedAt: $this->now->modify('-210 days'),
            criticality: CiSecurityCriticality::HIGH,
            exposure: CiNetworkExposure::DMZ,
            accessControl: CiAccessControlStatus::UNKNOWN,
        );
        $state->drifts[2] = [$this->now->modify('-10 days')];

        // CI 3: Testet inactive_owner (direkter inaktiver User + vakante Stelle #20) + Maintenance-Status (darf operational-only Regeln NICHT auslösen!)
        $state->cis[3] = $this->makeCi(
            id: 3,
            number: 'CI-NET-0003',
            name: 'Switch With Inactive Owner',
            type: CiType::NETWORK,
            status: CiStatus::MAINTENANCE,
            ownerId: 2, // Inaktiver User
            boPosId: 20, // Vakante Stelle ohne aktive Inhaber
            assetTag: 'INV-0003',
            updatedAt: $this->now->modify('-2 days'),
            criticality: CiSecurityCriticality::HIGH,
            exposure: CiNetworkExposure::DMZ,
            accessControl: CiAccessControlStatus::NO,
        );
        $state->relations[3] = [['id' => 2]];

        // CI 4: Ausgemustertes CI -> darf KEINEN einzigen Verstoß erzeugen!
        $state->cis[4] = $this->makeCi(
            id: 4,
            number: 'CI-WS-0004',
            name: 'Decommissioned Workstation',
            type: CiType::WORKSTATION,
            status: CiStatus::DECOMMISSIONED,
            ownerId: null,
            assetTag: null,
            updatedAt: $this->now->modify('-400 days'),
            criticality: CiSecurityCriticality::VERY_HIGH,
            exposure: CiNetworkExposure::INTERNET_EXPOSED,
            accessControl: CiAccessControlStatus::UNKNOWN,
        );

        $result = $service->evaluateAllRules(1, '127.0.0.1', 'PHPUnit');
        $this->assertSame(4, $result->evaluatedCisCount);

        // CI 1 muss komplett sauber sein
        $ci1Violations = $env['policyRepo']->getViolations(ciId: 1);
        $this->assertSame(0, count($ci1Violations), 'Konformes CI #1 (mit aktiver Stelle & frischem lastSyncedAt) darf 0 Verstöße haben.');

        // CI 2 muss alle 9 erwarteten Regeln auslösen (alle außer inactive_owner)
        $ci2Codes = array_map(static fn(CiPolicyViolation $v): string => $v->ruleCode, $env['policyRepo']->getViolations(ciId: 2));
        sort($ci2Codes);
        $this->assertSame([
            'RULE_CONTRACT',
            'RULE_EXPOSED_CRITICAL',
            'RULE_MISSING_ASSET_TAG',
            'RULE_MISSING_BASELINE',
            'RULE_OPEN_DRIFT',
            'RULE_OWNER',
            'RULE_RELATION',
            'RULE_STALE',
            'RULE_UNKNOWN_ACCESS_CONTROL',
        ], $ci2Codes, 'CI #2 muss exakt 9 erwartete Verstöße melden.');

        // CI 3: nur RULE_INACTIVE_OWNER (wegen Maintenance greifen RULE_CONTRACT, RULE_MISSING_BASELINE, RULE_EXPOSED_CRITICAL nicht!)
        $ci3Violations = $env['policyRepo']->getViolations(ciId: 3);
        $this->assertSame(1, count($ci3Violations), 'CI #3 im Status Maintenance darf nur RULE_INACTIVE_OWNER auslösen.');
        $this->assertSame('RULE_INACTIVE_OWNER', $ci3Violations[0]->ruleCode);
        $this->assertTrue(str_contains($ci3Violations[0]->violationMessage, 'Inactive Former User'), 'Meldung muss inaktiven Benutzer benennen.');
        $this->assertTrue(str_contains($ci3Violations[0]->violationMessage, 'Fachleitung'), 'Meldung muss vakante Stelle benennen.');

        // CI 4: decommissioned -> 0 Verstöße
        $this->assertSame(0, count($env['policyRepo']->getViolations(ciId: 4)), 'Ausgemustertes CI #4 darf 0 Verstöße haben.');

        // Echtzeit-Test: CI #2 ausmustern und evaluateCiById() aufrufen -> alle 9 Verstöße müssen sofort schließen!
        $state->cis[2] = $this->makeCi(
            id: 2,
            number: 'CI-SRV-0002',
            name: 'Broken Exposed Server',
            type: CiType::SERVER,
            status: CiStatus::DECOMMISSIONED,
            ownerId: null,
        );
        $service->evaluateCiById(2);
        $this->assertSame(0, count($env['policyRepo']->getViolations(ciId: 2)), 'Ausmustern von CI #2 muss alle offenen Verstöße sofort schließen.');
    }

    private function testRuleCrudSystemProtectionAndValidation(): void
    {
        $env = $this->createEnvironment();
        $service = $env['service'];
        $state = $env['state'];

        $state->cis[1] = $this->makeCi(
            id: 1,
            number: 'CI-SRV-0001',
            name: 'Server ohne Seriennummer',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            attributes: [],
        );

        // 1. Custom-Regel mit leerem Code & Custom-Attribut anlegen -> sofort ausgewertet!
        $created = $service->createRule(new SaveCiPolicyRuleDto(
            id:             null,
            code:           '',
            name:           'Seriennummer Pflicht (Server)',
            description:    'Prüft das Custom-Attribut serial_number.',
            severity:       CiPolicySeverity::WARNING,
            filterCiTypes:  ['server'],
            filterCiStatus: CiStatus::OPERATIONAL,
            ruleType:       CiPolicyRuleType::MISSING_FIELD,
            parameters:     ['field_key' => 'attr:serial_number'],
            isActive:       true,
        ), 1);

        $this->assertTrue(str_starts_with($created->code, 'CMDB_CUSTOM_'), 'Leerer Code muss CMDB_CUSTOM_* generieren.');
        $this->assertFalse($created->isSystem);
        $this->assertSame(1, $created->violationCount, 'Neue aktive Regel muss sofort ausgewertet werden.');

        // 2. Deaktivieren schließt Verstöße sofort
        $disabled = $service->toggleRule($created->id, false, 1);
        $this->assertFalse($disabled->isActive);
        $this->assertSame(0, $disabled->violationCount, 'Deaktivieren muss alle offenen Verstöße der Regel schließen.');

        // 3. Reaktivieren wertet sofort wieder aus
        $enabled = $service->toggleRule($created->id, true, 1);
        $this->assertTrue($enabled->isActive);
        $this->assertSame(1, $enabled->violationCount);

        // 4. Duplikat-Code abgelehnt
        $dupThrown = false;
        try {
            $service->createRule(new SaveCiPolicyRuleDto(
                id:             null,
                code:           $created->code,
                name:           'Doppelter Code',
                description:    '',
                severity:       CiPolicySeverity::INFO,
                filterCiTypes:  [],
                filterCiStatus: null,
                ruleType:       CiPolicyRuleType::MISSING_OWNER,
                parameters:     null,
                isActive:       true,
            ), 1);
        } catch (ValidationException) {
            $dupThrown = true;
        }
        $this->assertTrue($dupThrown, 'Doppelter Regel-Code muss ValidationException werfen.');

        // 5. Systemregel: Bearbeiten behält Code & RuleType unverändert; Löschen ist verboten!
        $sysRule = $env['policyRepo']->findRuleByCode('RULE_OWNER');
        $this->assertTrue($sysRule !== null && $sysRule->isSystem);

        $updatedSys = $service->updateRule(new SaveCiPolicyRuleDto(
            id:             $sysRule->id,
            code:           'HACKED_CODE',
            name:           'Angepasster Owner-Check',
            description:    'Neue Beschreibung',
            severity:       CiPolicySeverity::CRITICAL,
            filterCiTypes:  ['server', 'database'],
            filterCiStatus: CiStatus::OPERATIONAL,
            ruleType:       CiPolicyRuleType::MISSING_BASELINE, // Darf bei Systemregel NICHT geändert werden!
            parameters:     null,
            isActive:       true,
        ), 1);
        $this->assertSame('RULE_OWNER', $updatedSys->code, 'Code einer Systemregel muss unveränderlich bleiben.');
        $this->assertSame(CiPolicyRuleType::MISSING_OWNER, $updatedSys->ruleType, 'RuleType einer Systemregel muss unveränderlich bleiben.');
        $this->assertSame(CiPolicySeverity::CRITICAL, $updatedSys->severity);
        $this->assertSame(['server', 'database'], $updatedSys->effectiveFilterCiTypes());

        $sysDeleteBlocked = false;
        try {
            $service->deleteRule($sysRule->id, 1);
        } catch (ValidationException) {
            $sysDeleteBlocked = true;
        }
        $this->assertTrue($sysDeleteBlocked, 'Systemregeln dürfen nicht gelöscht werden.');

        // 6. Ungültige Parameter (decommissioned als Status, leere Safeguards) werden abgewiesen
        $decommBlocked = false;
        try {
            $service->createRule(new SaveCiPolicyRuleDto(
                id: null, code: 'BAD_STATUS', name: 'Bad Status Rule', description: '',
                severity: CiPolicySeverity::INFO, filterCiTypes: [], filterCiStatus: CiStatus::DECOMMISSIONED,
                ruleType: CiPolicyRuleType::MISSING_OWNER, parameters: null, isActive: true,
            ), 1);
        } catch (ValidationException) {
            $decommBlocked = true;
        }
        $this->assertTrue($decommBlocked, 'filter_ci_status = decommissioned muss abgelehnt werden.');

        $safeguardsBlocked = false;
        try {
            $service->createRule(new SaveCiPolicyRuleDto(
                id: null, code: 'BAD_EXP', name: 'Bad Exposure Rule', description: '',
                severity: CiPolicySeverity::CRITICAL, filterCiTypes: [], filterCiStatus: null,
                ruleType: CiPolicyRuleType::EXPOSED_CRITICAL_CI,
                parameters: ['min_criticality' => 'high', 'network_exposures' => ['dmz'], 'required_safeguards' => []],
                isActive: true,
            ), 1);
        } catch (ValidationException) {
            $safeguardsBlocked = true;
        }
        $this->assertTrue($safeguardsBlocked, 'Leere required_safeguards müssen abgelehnt werden.');

        // 7. Benutzerdefinierte Regel darf gelöscht werden
        $service->deleteRule($created->id, 1);
        $this->assertSame(null, $env['policyRepo']->findRuleById($created->id));

        // 8. Nicht existierende Regel -> NotFoundException
        $notFoundThrown = false;
        try {
            $service->toggleRule(999999, false, 1);
        } catch (NotFoundException) {
            $notFoundThrown = true;
        }
        $this->assertTrue($notFoundThrown);
    }

    private function testDeletedCustomCiTypeCleanup(): void
    {
        $env = $this->createEnvironment();
        $service = $env['service'];
        $state = $env['state'];

        $printerType = CustomCiType::resolve('printer', 'Drucker', 'hard-drive');
        $state->cis[10] = $this->makeCi(
            id: 10,
            number: 'CI-PRT-0010',
            name: 'Flurdrucker OG2',
            type: $printerType,
            status: CiStatus::OPERATIONAL,
            attributes: [],
        );

        // Regel A: filtert ausschließlich auf 'printer' -> muss beim Löschen von 'printer' deaktiviert werden
        $onlyPrinter = $service->createRule(new SaveCiPolicyRuleDto(
            id: null, code: 'PRT_TONER', name: 'Tonermodell Pflicht', description: '',
            severity: CiPolicySeverity::INFO, filterCiTypes: ['printer'], filterCiStatus: null,
            ruleType: CiPolicyRuleType::MISSING_FIELD, parameters: ['field_key' => 'attr:toner_model'], isActive: true,
        ), 1);
        $this->assertSame(1, $onlyPrinter->violationCount);

        // Regel B: filtert auf 'server' UND 'printer' -> muss aktiv bleiben, aber nur noch ['server'] enthalten
        $mixedRule = $service->createRule(new SaveCiPolicyRuleDto(
            id: null, code: 'MIXED_LOC', name: 'Standort Pflicht', description: '',
            severity: CiPolicySeverity::INFO, filterCiTypes: ['server', 'printer'], filterCiStatus: null,
            ruleType: CiPolicyRuleType::MISSING_FIELD, parameters: ['field_key' => 'core:location'], isActive: true,
        ), 1);

        $summary = $service->handleDeletedCiType('printer', 1);
        $this->assertSame(2, $summary['updated_rules']);
        $this->assertSame(1, $summary['disabled_rules']);

        $reloadedOnly = $env['policyRepo']->findRuleById($onlyPrinter->id);
        $this->assertFalse($reloadedOnly->isActive, 'Regel mit ausschließlich gelöschtem Typ muss automatisch deaktiviert werden.');
        $this->assertSame([], $reloadedOnly->effectiveFilterCiTypes());
        $this->assertSame(0, $reloadedOnly->violationCount, 'Offene Verstöße der deaktivierten Regel müssen geschlossen sein.');

        $reloadedMixed = $env['policyRepo']->findRuleById($mixedRule->id);
        $this->assertTrue($reloadedMixed->isActive, 'Regel mit weiteren verbleibenden Typen muss aktiv bleiben.');
        $this->assertSame(['server'], $reloadedMixed->effectiveFilterCiTypes());
    }

    private function testNavigationVisibilityAndMigrationParity(): void
    {
        // 1. NavigationService: Agent mit cmdb.view (ohne cmdb.policy_manage) sieht /cmdb/health ohne Zähler-Badge
        $moduleService = new class extends ModuleManagementService {
            public function __construct() {}
            public function isEnabled(SystemModule|string $module): bool
            {
                $val = $module instanceof SystemModule ? $module->value : $module;
                return $val === SystemModule::CMDB->value;
            }
        };

        $navService = new NavigationService(
            moduleService:                 $moduleService,
            permissionChecker:             static fn(string $p): bool => $p === 'cmdb.view',
            mimResponderChecker:           static fn(int $id): bool => false,
            pendingDualControlCounter:     static fn(): int => 0,
            openContractViolationsCounter: static fn(): int => 0,
        );

        $groups = $navService->buildForContext(new NavigationContextDto(
            currentPath:       '/cmdb/health',
            currentTab:        '',
            roleSlug:          'agent',
            userId:            5,
            isReadOnlyRevisor: false,
        ));

        $foundHealthItem = null;
        foreach ($groups as $g) {
            foreach ($g->items as $item) {
                if ($item->href === '/cmdb/health') {
                    $foundHealthItem = $item;
                }
            }
        }
        $this->assertTrue($foundHealthItem !== null, '/cmdb/health muss ab cmdb.view in der CMDB-Navigation erscheinen.');
        $this->assertTrue($foundHealthItem->isActive, '/cmdb/health muss beim Aufruf aktiv markiert sein.');
        $this->assertSame(null, $foundHealthItem->badgeCount, '/cmdb/health darf gemäß Design kein Zähler-Badge in der Sidebar tragen.');

        // 2. Multi-DBMS-Parität der Migration 095
        $root = dirname(__DIR__, 2);
        $migrationPaths = [
            $root . '/database/migrations/095_extend_cmdb_health_policies.sql',
            $root . '/database/migrations/mysql/095_extend_cmdb_health_policies.sql',
            $root . '/database/migrations/pgsql/095_extend_cmdb_health_policies.sql',
            $root . '/database/migrations/sqlsrv/095_extend_cmdb_health_policies.sql',
        ];
        foreach ($migrationPaths as $path) {
            $this->assertTrue(is_file($path), "Migration fehlt: {$path}");
            $sql = (string) file_get_contents($path);
            foreach ([
                'filter_ci_status',
                'is_system',
                'RULE_CONTRACT',
                '["server","workstation","network"]',
                'RULE_INACTIVE_OWNER',
                'RULE_MISSING_ASSET_TAG',
                'RULE_MISSING_BASELINE',
                'RULE_OPEN_DRIFT',
                'RULE_UNKNOWN_ACCESS_CONTROL',
                'RULE_EXPOSED_CRITICAL',
                'cmdb.policy_manage',
                'teamlead',
                'asset_manager',
            ] as $needle) {
                $this->assertTrue(str_contains($sql, $needle), "Migration {$path} fehlt erwartetes Token: {$needle}");
            }
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new CmdbHealthPoliciesTest())->runAll();
}
