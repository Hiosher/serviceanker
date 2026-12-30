<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\EvaluateCiPolicyResultDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCiPolicyRuleDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiNetworkExposure;
use App\Enums\CiPolicyRuleType;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CiPolicyRule;
use App\Models\CiPolicyViolation;
use App\Models\ConfigurationItem;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für konfigurierbare CMDB Health & Governance-Policies (F-043 & F-113).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Verwaltet konfigurierbare Policy-Regeln (`ci_policy_rules`): 10 geschützte Standardregeln
 *   (`is_system = 1`, bearbeitbar & deaktivierbar, nicht löschbar) sowie beliebig viele
 *   benutzerdefinierte Regel-Instanzen auf Basis von `CiPolicyRuleType`.
 * - Bewertet entweder den gesamten CMDB-Bestand (`evaluateAllRules`), genau eine Regel
 *   (`evaluateSingleRule` nach Regel-Änderungen) oder inkrementell einzelne CIs
 *   (`evaluateCiById` / `evaluateCisByIds` nach CI-, Beziehungs-, Vertrags-, Baseline- oder Drift-Änderungen).
 * - Ausgemusterte CIs (`CiStatus::DECOMMISSIONED`) sind grundsätzlich von Policy-Prüfungen
 *   ausgenommen; bestehende offene Verstöße werden beim Ausmustern sowie beim Deaktivieren
 *   einer Regel automatisch geschlossen.
 */
class CiPolicyEvaluationService
{
    /** @var list<string> */
    public const CORE_FIELDS = [
        'location',
        'ip_address',
        'asset_tag',
        'business_owner',
        'technical_owner',
        'access_manager',
        'discovery_source',
    ];

    /** @var list<string> */
    public const ALLOWED_SAFEGUARDS = [
        'owner',
        'baseline',
        'access_control_classified',
        'active_contract',
    ];

    private ClockInterface $clock;
    private ?CmdbTypeTemplateRepository $templateRepository;
    private DateTimeZone $utc;

    /** @var array<string, string>|null Lazy-Cache für Custom-Attribut-Labels während eines Audit-Laufs */
    private ?array $templateFieldLabelCache = null;

    public function __construct(
        private CiPolicyRepository $policyRepository,
        private CmdbRepository $cmdbRepository,
        private AuditLogRepository $auditLogger,
        private PDO $pdo,
        ?ClockInterface $clock = null,
        ?CmdbTypeTemplateRepository $templateRepository = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
        $this->templateRepository = $templateRepository ?? new CmdbTypeTemplateRepository($this->pdo);
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. POLICY-AUSWERTUNG (GESAMTAUDIT, EINZEL-CI & EINZEL-REGEL)
    // =========================================================================

    public function evaluateAllRules(
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
        bool $recordAuditLog = true,
    ): EvaluateCiPolicyResultDto {
        $now = $this->clock->now()->setTimezone($this->utc);
        $rules = $this->policyRepository->getActiveRules();
        $allCis = $this->cmdbRepository->findAll();
        $this->templateFieldLabelCache = null;

        $newViolations = 0;
        $resolvedViolations = $this->policyRepository->resolveViolationsForInactiveRules($now);

        foreach ($allCis as $ci) {
            if ($ci->status === CiStatus::DECOMMISSIONED) {
                $resolvedViolations += $this->policyRepository->resolveAllForCi($ci->id, $now);
                continue;
            }

            foreach ($rules as $rule) {
                $result = $this->evaluateRuleForActiveCi($rule, $ci, $now);
                if ($result === 'new') {
                    $newViolations++;
                } elseif ($result === 'resolved') {
                    $resolvedViolations++;
                }
            }
        }

        $totalOpen = $this->policyRepository->countOpenViolations();
        $bySeverity = $this->policyRepository->getViolationsGroupedBySeverity();

        if ($recordAuditLog) {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ci_policy_audit',
                entityId:    0,
                action:      'run_audit',
                oldValues:   null,
                newValues:   [
                    'evaluated_cis'       => count($allCis),
                    'active_rules'        => count($rules),
                    'new_violations'      => $newViolations,
                    'resolved_violations' => $resolvedViolations,
                    'total_open'          => $totalOpen,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));
        }

        return new EvaluateCiPolicyResultDto(
            evaluatedCisCount:       count($allCis),
            activeRulesCount:        count($rules),
            newViolationsCount:      $newViolations,
            resolvedViolationsCount: $resolvedViolations,
            totalViolationsCount:    $totalOpen,
            violationsBySeverity:    $bySeverity,
        );
    }

    /**
     * Bewertet unmittelbar ein einzelnes CI nach Änderungen (ohne Audit-Log-Rauschen).
     */
    public function evaluateCiById(int $ciId): void
    {
        if ($ciId <= 0) {
            return;
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $ci = $this->cmdbRepository->findById($ciId);

        if ($ci === null || $ci->status === CiStatus::DECOMMISSIONED) {
            $this->policyRepository->resolveAllForCi($ciId, $now);
            return;
        }

        $rules = $this->policyRepository->getActiveRules();
        foreach ($rules as $rule) {
            $this->evaluateRuleForActiveCi($rule, $ci, $now);
        }
    }

    /**
     * Bewertet mehrere CIs gesammelt (z. B. nach Baseline-Freigabe, CSV-Import oder External-Sync).
     *
     * @param list<int> $ciIds
     */
    public function evaluateCisByIds(array $ciIds): void
    {
        $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $ciIds), static fn(int $id): bool => $id > 0)));
        if ($uniqueIds === []) {
            return;
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $rules = $this->policyRepository->getActiveRules();
        $this->templateFieldLabelCache = null;

        foreach ($uniqueIds as $ciId) {
            $ci = $this->cmdbRepository->findById($ciId);
            if ($ci === null || $ci->status === CiStatus::DECOMMISSIONED) {
                $this->policyRepository->resolveAllForCi($ciId, $now);
                continue;
            }

            foreach ($rules as $rule) {
                $this->evaluateRuleForActiveCi($rule, $ci, $now);
            }
        }
    }

    /**
     * Bewertet genau eine aktive Regel gegen alle CIs (z. B. direkt nach Regel-Anlage/-Bearbeitung).
     */
    public function evaluateSingleRule(CiPolicyRule $rule): void
    {
        $now = $this->clock->now()->setTimezone($this->utc);
        if (!$rule->isActive) {
            $this->policyRepository->resolveAllForRule($rule->id, $now);
            return;
        }

        $this->templateFieldLabelCache = null;
        $allCis = $this->cmdbRepository->findAll();
        foreach ($allCis as $ci) {
            if ($ci->status === CiStatus::DECOMMISSIONED) {
                $this->policyRepository->resolveViolation($rule->id, $ci->id, $now);
                continue;
            }
            $this->evaluateRuleForActiveCi($rule, $ci, $now);
        }
    }

    /**
     * @return 'new'|'updated'|'resolved'|'unchanged'
     */
    private function evaluateRuleForActiveCi(
        CiPolicyRule $rule,
        ConfigurationItem $ci,
        DateTimeImmutable $now,
    ): string {
        // Typ- oder Status-Filter greift nicht -> etwaige Altverstöße schließen
        if (!$rule->matchesCiType($ci->type->value) || !$rule->matchesCiStatus($ci->status)) {
            return $this->policyRepository->resolveViolation($rule->id, $ci->id, $now) ? 'resolved' : 'unchanged';
        }

        $violationMessage = $this->checkRule($rule, $ci, $now);
        if ($violationMessage !== null) {
            $opened = $this->policyRepository->recordViolation($rule->id, $ci->id, $violationMessage, $now);
            return $opened ? 'new' : 'updated';
        }

        return $this->policyRepository->resolveViolation($rule->id, $ci->id, $now) ? 'resolved' : 'unchanged';
    }

    private function checkRule(CiPolicyRule $rule, ConfigurationItem $ci, DateTimeImmutable $now): ?string
    {
        return match ($rule->ruleType) {
            CiPolicyRuleType::MISSING_OWNER          => $this->checkMissingOwner($ci),
            CiPolicyRuleType::MISSING_RELATIONSHIP   => $this->checkMissingRelationship($ci),
            CiPolicyRuleType::UNLINKED_CONTRACT      => $this->checkUnlinkedContract($ci),
            CiPolicyRuleType::LIFECYCLE_STALE        => $this->checkLifecycleStale($rule, $ci, $now),
            CiPolicyRuleType::INACTIVE_OWNER         => $this->checkInactiveOwner($ci, $now),
            CiPolicyRuleType::MISSING_FIELD          => $this->checkMissingField($rule, $ci),
            CiPolicyRuleType::MISSING_BASELINE       => $this->checkMissingBaseline($ci),
            CiPolicyRuleType::OPEN_DRIFT             => $this->checkOpenDrift($rule, $ci, $now),
            CiPolicyRuleType::UNKNOWN_ACCESS_CONTROL => $this->checkUnknownAccessControl($ci),
            CiPolicyRuleType::EXPOSED_CRITICAL_CI    => $this->checkExposedCriticalCi($rule, $ci),
        };
    }

    private function hasAnyOwner(ConfigurationItem $ci): bool
    {
        return ($ci->ownerId !== null)
            || ($ci->businessOwnerId !== null)
            || ($ci->businessOwnerPositionId !== null)
            || ($ci->technicalOwnerPositionId !== null);
    }

    private function checkMissingOwner(ConfigurationItem $ci): ?string
    {
        if (!$this->hasAnyOwner($ci)) {
            return Translator::trans('cmdb.health.violations.missing_owner', [
                'name'   => $ci->name,
                'number' => $ci->ciNumber,
            ]);
        }
        return null;
    }

    private function checkMissingRelationship(ConfigurationItem $ci): ?string
    {
        $relations = $this->cmdbRepository->findRelationshipsForCi($ci->id);
        if ($relations === []) {
            return Translator::trans('cmdb.health.violations.missing_relationship', [
                'name'   => $ci->name,
                'number' => $ci->ciNumber,
            ]);
        }
        return null;
    }

    private function checkUnlinkedContract(ConfigurationItem $ci): ?string
    {
        $hasContract = $this->policyRepository->hasActiveContractForCi($ci->id);
        if ($hasContract === false) {
            return Translator::trans('cmdb.health.violations.unlinked_contract', [
                'name'   => $ci->name,
                'number' => $ci->ciNumber,
            ]);
        }
        return null;
    }

    private function checkLifecycleStale(CiPolicyRule $rule, ConfigurationItem $ci, DateTimeImmutable $now): ?string
    {
        $maxDays = max(1, $rule->getParameterInt('max_days', 180));

        // Jüngsten Aktivitätszeitpunkt über manuelle Pflege, Discovery-Sync und External-CMDB-Sync ermitteln
        $lastDate = $ci->updatedAt;
        if ($ci->lastDiscoverySyncAt !== null && $ci->lastDiscoverySyncAt > $lastDate) {
            $lastDate = $ci->lastDiscoverySyncAt;
        }
        if ($ci->lastSyncedAt !== null && $ci->lastSyncedAt > $lastDate) {
            $lastDate = $ci->lastSyncedAt;
        }

        if ($lastDate >= $now) {
            return null;
        }

        $diffDays = (int) $now->diff($lastDate)->days;
        if ($diffDays > $maxDays) {
            return Translator::trans('cmdb.health.violations.lifecycle_stale', [
                'name'     => $ci->name,
                'number'   => $ci->ciNumber,
                'days'     => $diffDays,
                'max_days' => $maxDays,
            ]);
        }

        return null;
    }

    private function checkInactiveOwner(ConfigurationItem $ci, DateTimeImmutable $now): ?string
    {
        $todayYmd = $now->format('Y-m-d');
        $issues = [];

        // 1. Technischer Verantwortlicher (Stelle hat Vorrang vor gecachter primärer User-ID)
        if ($ci->technicalOwnerPositionId !== null) {
            if ($this->policyRepository->countActiveHoldersForPosition($ci->technicalOwnerPositionId, $todayYmd) === 0) {
                $posLabel = $ci->technicalOwnerPositionName ?? ('#' . $ci->technicalOwnerPositionId);
                $issues[] = Translator::trans('cmdb.health.violations.inactive_owner_position_part', [
                    'role'     => Translator::trans('cmdb.health.core_fields.technical_owner'),
                    'position' => $posLabel,
                ]);
            }
        } elseif ($ci->ownerId !== null) {
            $userStatus = $this->policyRepository->findUserStatusById($ci->ownerId);
            if (!$userStatus['exists'] || !$userStatus['is_active']) {
                $issues[] = Translator::trans('cmdb.health.violations.inactive_owner_user_part', [
                    'role' => Translator::trans('cmdb.health.core_fields.technical_owner'),
                    'user' => $userStatus['full_name'],
                ]);
            }
        }

        // 2. Fachverantwortlicher (Business Owner)
        if ($ci->businessOwnerPositionId !== null) {
            if ($this->policyRepository->countActiveHoldersForPosition($ci->businessOwnerPositionId, $todayYmd) === 0) {
                $posLabel = $ci->businessOwnerPositionName ?? ('#' . $ci->businessOwnerPositionId);
                $issues[] = Translator::trans('cmdb.health.violations.inactive_owner_position_part', [
                    'role'     => Translator::trans('cmdb.health.core_fields.business_owner'),
                    'position' => $posLabel,
                ]);
            }
        } elseif ($ci->businessOwnerId !== null) {
            $userStatus = $this->policyRepository->findUserStatusById($ci->businessOwnerId);
            if (!$userStatus['exists'] || !$userStatus['is_active']) {
                $issues[] = Translator::trans('cmdb.health.violations.inactive_owner_user_part', [
                    'role' => Translator::trans('cmdb.health.core_fields.business_owner'),
                    'user' => $userStatus['full_name'],
                ]);
            }
        }

        // 3. Berechtigungsmanager (Access Manager)
        if ($ci->accessManagerPositionId !== null) {
            if ($this->policyRepository->countActiveHoldersForPosition($ci->accessManagerPositionId, $todayYmd) === 0) {
                $posLabel = $ci->accessManagerPositionName ?? ('#' . $ci->accessManagerPositionId);
                $issues[] = Translator::trans('cmdb.health.violations.inactive_owner_position_part', [
                    'role'     => Translator::trans('cmdb.health.core_fields.access_manager'),
                    'position' => $posLabel,
                ]);
            }
        } elseif ($ci->accessManagerId !== null) {
            $userStatus = $this->policyRepository->findUserStatusById($ci->accessManagerId);
            if (!$userStatus['exists'] || !$userStatus['is_active']) {
                $issues[] = Translator::trans('cmdb.health.violations.inactive_owner_user_part', [
                    'role' => Translator::trans('cmdb.health.core_fields.access_manager'),
                    'user' => $userStatus['full_name'],
                ]);
            }
        }

        // 4. Persönlich zugewiesener Benutzer (F-126)
        if ($ci->assignedUserId !== null) {
            $userStatus = $this->policyRepository->findUserStatusById($ci->assignedUserId);
            if (!$userStatus['exists'] || !$userStatus['is_active']) {
                $issues[] = Translator::trans('cmdb.health.violations.inactive_owner_user_part', [
                    'role' => Translator::trans('cmdb.health.core_fields.assigned_user'),
                    'user' => $userStatus['full_name'],
                ]);
            }
        }

        if ($issues === []) {
            return null;
        }

        return Translator::trans('cmdb.health.violations.inactive_owner', [
            'name'    => $ci->name,
            'number'  => $ci->ciNumber,
            'details' => implode('; ', $issues),
        ]);
    }

    private function checkMissingField(CiPolicyRule $rule, ConfigurationItem $ci): ?string
    {
        $fieldKey = $rule->getParameterString('field_key', 'core:asset_tag');
        if ($fieldKey === '') {
            return null;
        }

        if (str_starts_with($fieldKey, 'core:')) {
            $coreName = substr($fieldKey, 5);
            $present = match ($coreName) {
                'location'         => trim((string) ($ci->location ?? '')) !== '',
                'ip_address'       => trim((string) ($ci->ipAddress ?? '')) !== '',
                'asset_tag'        => trim((string) ($ci->assetTag ?? '')) !== '',
                'business_owner'   => $ci->businessOwnerId !== null || $ci->businessOwnerPositionId !== null,
                'technical_owner'  => $ci->ownerId !== null || $ci->technicalOwnerPositionId !== null,
                'access_manager'   => $ci->accessManagerId !== null || $ci->accessManagerPositionId !== null,
                'discovery_source' => trim((string) ($ci->discoverySource ?? '')) !== '',
                default            => true,
            };

            if (!$present) {
                return Translator::trans('cmdb.health.violations.missing_field', [
                    'name'   => $ci->name,
                    'number' => $ci->ciNumber,
                    'field'  => Translator::trans('cmdb.health.core_fields.' . $coreName),
                ]);
            }
            return null;
        }

        if (str_starts_with($fieldKey, 'attr:')) {
            $attrKey = substr($fieldKey, 5);
            $attrs = $ci->attributes ?? [];
            $present = false;
            if (array_key_exists($attrKey, $attrs)) {
                $val = $attrs[$attrKey];
                if (is_string($val)) {
                    $present = trim($val) !== '';
                } elseif (is_array($val)) {
                    $present = $val !== [];
                } elseif ($val !== null) {
                    $present = true;
                }
            }

            if (!$present) {
                $labelMap = $this->getTemplateFieldLabels();
                $fieldLabel = $labelMap[$attrKey] ?? $attrKey;
                return Translator::trans('cmdb.health.violations.missing_field', [
                    'name'   => $ci->name,
                    'number' => $ci->ciNumber,
                    'field'  => $fieldLabel,
                ]);
            }
        }

        return null;
    }

    private function checkMissingBaseline(ConfigurationItem $ci): ?string
    {
        if (!$this->policyRepository->hasApprovedBaselineForCi($ci->id)) {
            return Translator::trans('cmdb.health.violations.missing_baseline', [
                'name'   => $ci->name,
                'number' => $ci->ciNumber,
            ]);
        }
        return null;
    }

    private function checkOpenDrift(CiPolicyRule $rule, ConfigurationItem $ci, DateTimeImmutable $now): ?string
    {
        $maxDays = max(0, $rule->getParameterInt('max_days', 0));
        $cutoff = $maxDays > 0 ? $now->modify("-{$maxDays} days") : null;
        $summary = $this->policyRepository->getOpenDriftSummaryForCi($ci->id, $cutoff);

        if ($summary['count'] <= 0) {
            return null;
        }

        if ($maxDays > 0) {
            return Translator::trans('cmdb.health.violations.open_drift_aged', [
                'name'     => $ci->name,
                'number'   => $ci->ciNumber,
                'count'    => $summary['count'],
                'max_days' => $maxDays,
            ]);
        }

        return Translator::trans('cmdb.health.violations.open_drift', [
            'name'   => $ci->name,
            'number' => $ci->ciNumber,
            'count'  => $summary['count'],
        ]);
    }

    private function checkUnknownAccessControl(ConfigurationItem $ci): ?string
    {
        if ($ci->accessControlStatus === CiAccessControlStatus::UNKNOWN) {
            return Translator::trans('cmdb.health.violations.unknown_access_control', [
                'name'   => $ci->name,
                'number' => $ci->ciNumber,
            ]);
        }
        return null;
    }

    private function checkExposedCriticalCi(CiPolicyRule $rule, ConfigurationItem $ci): ?string
    {
        $minCritRaw = $rule->getParameterString('min_criticality', CiSecurityCriticality::HIGH->value);
        $minCrit = CiSecurityCriticality::tryFrom($minCritRaw) ?? CiSecurityCriticality::HIGH;

        if ($this->criticalityRank($ci->securityCriticality) < $this->criticalityRank($minCrit)) {
            return null;
        }

        $exposures = $rule->getParameterStringList('network_exposures', [
            CiNetworkExposure::INTERNET_EXPOSED->value,
            CiNetworkExposure::DMZ->value,
        ]);
        if ($exposures !== [] && !in_array($ci->networkExposure->value, $exposures, true)) {
            return null;
        }

        $safeguards = $rule->getParameterStringList('required_safeguards', [
            'owner',
            'baseline',
            'access_control_classified',
        ]);
        if ($safeguards === []) {
            return null;
        }

        $missingLabels = [];
        foreach ($safeguards as $sg) {
            $ok = match ($sg) {
                'owner'                     => $this->hasAnyOwner($ci),
                'baseline'                  => $this->policyRepository->hasApprovedBaselineForCi($ci->id),
                'access_control_classified' => $ci->accessControlStatus !== CiAccessControlStatus::UNKNOWN,
                'active_contract'           => $this->policyRepository->hasActiveContractForCi($ci->id) !== false,
                default                     => true,
            };
            if (!$ok) {
                $missingLabels[] = Translator::trans('cmdb.health.safeguards.' . $sg);
            }
        }

        if ($missingLabels === []) {
            return null;
        }

        return Translator::trans('cmdb.health.violations.exposed_critical_ci', [
            'name'        => $ci->name,
            'number'      => $ci->ciNumber,
            'exposure'    => $ci->networkExposure->label(),
            'criticality' => $ci->securityCriticality->label(),
            'missing'     => implode(', ', $missingLabels),
        ]);
    }

    private function criticalityRank(CiSecurityCriticality $criticality): int
    {
        return match ($criticality) {
            CiSecurityCriticality::NORMAL    => 1,
            CiSecurityCriticality::HIGH      => 2,
            CiSecurityCriticality::VERY_HIGH => 3,
        };
    }

    // =========================================================================
    // 2. REGEL-VERWALTUNG (CRUD, SYSTEMREGEL-SCHUTZ & TYP-BEREINIGUNG)
    // =========================================================================

    public function createRule(
        SaveCiPolicyRuleDto $dto,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
    ): CiPolicyRule {
        $normalized = $this->validateAndNormalizeRuleDto($dto, isCreate: true);

        if ($this->policyRepository->findRuleByCode($normalized->code) !== null) {
            throw new ValidationException(Translator::trans('cmdb.health.errors.code_duplicate'), ['code' => 'duplicate']);
        }

        $this->beginTransaction();
        try {
            $id = $this->policyRepository->insertRule($normalized, isSystem: false);
            $created = $this->policyRepository->findRuleById($id);
            if ($created === null) {
                throw new \RuntimeException('CMDB-Policy-Regel konnte nach dem Anlegen nicht geladen werden.');
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ci_policy_rule',
                entityId:    $created->id,
                action:      'ci_policy_rule_created',
                oldValues:   null,
                newValues:   [
                    'code'             => $created->code,
                    'name'             => $created->name,
                    'rule_type'        => $created->ruleType->value,
                    'severity'         => $created->severity->value,
                    'filter_ci_types'  => $created->effectiveFilterCiTypes(),
                    'filter_ci_status' => $created->filterCiStatus?->value,
                    'parameters'       => $created->parameters,
                    'is_active'        => $created->isActive,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }

        // Sofortige Auswertung der neuen Regel nach Transaktions-Commit
        if ($created->isActive) {
            $this->evaluateSingleRule($created);
            $created = $this->policyRepository->findRuleById($created->id) ?? $created;
        }

        return $created;
    }

    public function updateRule(
        SaveCiPolicyRuleDto $dto,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
    ): CiPolicyRule {
        if ($dto->id === null || $dto->id <= 0) {
            throw new NotFoundException(Translator::trans('cmdb.health.errors.rule_not_found'));
        }

        $existing = $this->policyRepository->findRuleById($dto->id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('cmdb.health.errors.rule_not_found'));
        }

        // Bei Systemregeln bleiben Code und Regeltyp unverändert, damit Standard-Semantik konsistent bleibt
        $effectiveDto = new SaveCiPolicyRuleDto(
            id:             $existing->id,
            code:           $existing->code,
            name:           $dto->name,
            description:    $dto->description,
            severity:       $dto->severity,
            filterCiTypes:  $dto->filterCiTypes,
            filterCiStatus: $dto->filterCiStatus,
            ruleType:       $existing->isSystem ? $existing->ruleType : $dto->ruleType,
            parameters:     $dto->parameters,
            isActive:       $dto->isActive,
        );

        $normalized = $this->validateAndNormalizeRuleDto($effectiveDto, isCreate: false);

        $this->beginTransaction();
        try {
            $this->policyRepository->updateRule($normalized);
            if (!$normalized->isActive) {
                $this->policyRepository->resolveAllForRule($existing->id, $this->clock->now()->setTimezone($this->utc));
            }

            $updated = $this->policyRepository->findRuleById($existing->id);
            if ($updated === null) {
                throw new \RuntimeException('Aktualisierte CMDB-Policy-Regel konnte nicht geladen werden.');
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ci_policy_rule',
                entityId:    $updated->id,
                action:      'ci_policy_rule_updated',
                oldValues:   [
                    'name'             => $existing->name,
                    'severity'         => $existing->severity->value,
                    'filter_ci_types'  => $existing->effectiveFilterCiTypes(),
                    'filter_ci_status' => $existing->filterCiStatus?->value,
                    'rule_type'        => $existing->ruleType->value,
                    'parameters'       => $existing->parameters,
                    'is_active'        => $existing->isActive,
                ],
                newValues:   [
                    'name'             => $updated->name,
                    'severity'         => $updated->severity->value,
                    'filter_ci_types'  => $updated->effectiveFilterCiTypes(),
                    'filter_ci_status' => $updated->filterCiStatus?->value,
                    'rule_type'        => $updated->ruleType->value,
                    'parameters'       => $updated->parameters,
                    'is_active'        => $updated->isActive,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }

        if ($updated->isActive) {
            $this->evaluateSingleRule($updated);
            $updated = $this->policyRepository->findRuleById($updated->id) ?? $updated;
        }

        return $updated;
    }

    public function toggleRule(
        int $ruleId,
        bool $isActive,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
    ): CiPolicyRule {
        $existing = $this->policyRepository->findRuleById($ruleId);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('cmdb.health.errors.rule_not_found'));
        }

        $this->beginTransaction();
        try {
            $this->policyRepository->toggleRule($ruleId, $isActive);
            if (!$isActive) {
                $this->policyRepository->resolveAllForRule($ruleId, $this->clock->now()->setTimezone($this->utc));
            }

            $updated = $this->policyRepository->findRuleById($ruleId);
            if ($updated === null) {
                throw new \RuntimeException('CMDB-Policy-Regel konnte nicht geladen werden.');
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ci_policy_rule',
                entityId:    $ruleId,
                action:      'ci_policy_rule_toggled',
                oldValues:   ['is_active' => $existing->isActive],
                newValues:   ['is_active' => $updated->isActive],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }

        if ($updated->isActive) {
            $this->evaluateSingleRule($updated);
            $updated = $this->policyRepository->findRuleById($ruleId) ?? $updated;
        }

        return $updated;
    }

    public function deleteRule(
        int $ruleId,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
    ): void {
        $existing = $this->policyRepository->findRuleById($ruleId);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('cmdb.health.errors.rule_not_found'));
        }

        if ($existing->isSystem) {
            throw new ValidationException(Translator::trans('cmdb.health.errors.system_rule_protected'));
        }

        $this->beginTransaction();
        try {
            $deleted = $this->policyRepository->deleteRule($ruleId);
            if (!$deleted) {
                throw new ValidationException(Translator::trans('cmdb.health.errors.system_rule_protected'));
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ci_policy_rule',
                entityId:    $ruleId,
                action:      'ci_policy_rule_deleted',
                oldValues:   [
                    'code'      => $existing->code,
                    'name'      => $existing->name,
                    'rule_type' => $existing->ruleType->value,
                ],
                newValues:   null,
                ipAddress:   $ip,
                userAgent:   $ua,
            ));

            $this->commit();
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    /**
     * Bereinigt Policy-Regeln nach dem Löschen eines benutzerdefinierten Gerätetyps (F-109/F-113).
     * War der gelöschte Typ der einzige Filtertyp einer Regel, wird diese automatisch deaktiviert,
     * damit sie nicht ungewollt für sämtliche CMDB-Typen greift.
     *
     * @return array{updated_rules: int, disabled_rules: int}
     */
    public function handleDeletedCiType(string $deletedTypeKey, ?int $actorUserId = null): array
    {
        $needle = strtolower(trim($deletedTypeKey));
        if ($needle === '') {
            return ['updated_rules' => 0, 'disabled_rules' => 0];
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $rules = $this->policyRepository->getAllRules();
        $updatedRules = 0;
        $disabledRules = 0;

        foreach ($rules as $rule) {
            $types = $rule->effectiveFilterCiTypes();
            if ($types === [] || !in_array($needle, $types, true)) {
                continue;
            }

            $remaining = array_values(array_filter($types, static fn(string $t): bool => $t !== $needle));
            $nextActive = $remaining === [] ? false : $rule->isActive;

            $this->policyRepository->updateRuleFilterTypes($rule->id, $remaining, $nextActive);
            if (!$nextActive && $rule->isActive) {
                $this->policyRepository->resolveAllForRule($rule->id, $now);
                $disabledRules++;
            }
            $updatedRules++;

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ci_policy_rule',
                entityId:    $rule->id,
                action:      'ci_policy_rule_ci_type_cleaned',
                oldValues:   [
                    'filter_ci_types' => $types,
                    'is_active'       => $rule->isActive,
                ],
                newValues:   [
                    'removed_ci_type' => $needle,
                    'filter_ci_types' => $remaining,
                    'is_active'       => $nextActive,
                ],
            ));
        }

        return ['updated_rules' => $updatedRules, 'disabled_rules' => $disabledRules];
    }

    // =========================================================================
    // 3. DASHBOARD- & ABFRAGE-HELFER
    // =========================================================================

    /**
     * @return list<CiPolicyViolation>
     */
    public function getViolations(?string $severity = null, ?int $ruleId = null, ?string $ciType = null): array
    {
        return $this->policyRepository->getViolations($severity, $ruleId, $ciType);
    }

    /**
     * @return array{
     *     rules: list<CiPolicyRule>,
     *     violations: list<CiPolicyViolation>,
     *     stats: array<string, int>,
     *     total_violations: int
     * }
     */
    public function getHealthDashboardStats(
        ?string $severityFilter = null,
        ?int $ruleIdFilter = null,
        ?string $ciTypeFilter = null,
    ): array {
        return [
            'rules'            => $this->policyRepository->getAllRules(),
            'violations'       => $this->policyRepository->getViolations($severityFilter, $ruleIdFilter, $ciTypeFilter),
            'stats'            => $this->policyRepository->getViolationsGroupedBySeverity(),
            'total_violations' => $this->policyRepository->countOpenViolations(),
        ];
    }

    /**
     * Liefert alle bekannten Custom-Vorlagenfelder (`key => label`) über alle CMDB-Typ-Vorlagen hinweg.
     *
     * @return array<string, string>
     */
    public function getTemplateFieldLabels(): array
    {
        if ($this->templateFieldLabelCache !== null) {
            return $this->templateFieldLabelCache;
        }

        $labels = [];
        if ($this->templateRepository !== null) {
            try {
                foreach ($this->templateRepository->findAll() as $template) {
                    foreach ($template->fields as $field) {
                        $key = trim($field->key);
                        if ($key !== '' && !isset($labels[$key])) {
                            $labels[$key] = trim($field->label) !== '' ? trim($field->label) : $key;
                        }
                    }
                }
            } catch (Throwable) {
                // Nicht-blockierend (z. B. in isolierten Unit-Tests ohne Vorlagen-Tabelle)
            }
        }

        asort($labels, SORT_NATURAL | SORT_FLAG_CASE);
        $this->templateFieldLabelCache = $labels;
        return $labels;
    }

    private function validateAndNormalizeRuleDto(SaveCiPolicyRuleDto $dto, bool $isCreate): SaveCiPolicyRuleDto
    {
        $name = trim($dto->name);
        $description = trim($dto->description);
        $code = strtoupper(trim($dto->code));

        if ($isCreate && $code === '') {
            $code = 'CMDB_CUSTOM_' . strtoupper(bin2hex(random_bytes(4)));
        }

        if (!preg_match('/^[A-Z0-9_]{3,64}$/', $code)) {
            throw new ValidationException(Translator::trans('cmdb.health.errors.code_invalid'), ['code' => 'invalid']);
        }

        $nameLen = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        if ($nameLen < 3 || $nameLen > 150) {
            throw new ValidationException(Translator::trans('cmdb.health.errors.name_invalid'), ['name' => 'invalid']);
        }

        if ($description === '') {
            $description = $dto->ruleType->description();
        }

        if ($dto->filterCiStatus === CiStatus::DECOMMISSIONED) {
            throw new ValidationException(Translator::trans('cmdb.health.errors.status_invalid'), ['filter_ci_status' => 'invalid']);
        }

        $knownTypes = $this->loadKnownCiTypeSlugs();
        $normalizedTypes = [];
        foreach ($dto->filterCiTypes as $rawType) {
            $slug = strtolower(trim((string) $rawType));
            if ($slug === '') {
                continue;
            }
            if ($knownTypes !== []) {
                if (!in_array($slug, $knownTypes, true)) {
                    throw new ValidationException(Translator::trans('cmdb.health.errors.ci_type_invalid'), ['filter_ci_types' => 'invalid']);
                }
            } elseif (!preg_match('/^[a-z][a-z0-9_]{1,49}$/', $slug)) {
                throw new ValidationException(Translator::trans('cmdb.health.errors.ci_type_invalid'), ['filter_ci_types' => 'invalid']);
            }
            if (!in_array($slug, $normalizedTypes, true)) {
                $normalizedTypes[] = $slug;
            }
        }

        $normalizedParams = null;
        $mode = $dto->ruleType->parameterMode();

        if ($mode === 'days') {
            $defaultDays = $dto->ruleType->defaultDays() ?? 0;
            $minDays = $dto->ruleType->minDays();
            $rawDays = is_array($dto->parameters) && isset($dto->parameters['max_days'])
                ? (int) $dto->parameters['max_days']
                : $defaultDays;
            if ($rawDays < $minDays || $rawDays > 3650) {
                throw new ValidationException(Translator::trans('cmdb.health.errors.days_invalid'), ['max_days' => 'invalid']);
            }
            $normalizedParams = ['max_days' => $rawDays];
        } elseif ($mode === 'field') {
            $rawFieldKey = is_array($dto->parameters) && isset($dto->parameters['field_key'])
                ? trim((string) $dto->parameters['field_key'])
                : '';
            if (str_starts_with($rawFieldKey, 'core:')) {
                $coreName = substr($rawFieldKey, 5);
                if (!in_array($coreName, self::CORE_FIELDS, true)) {
                    throw new ValidationException(Translator::trans('cmdb.health.errors.field_key_invalid'), ['field_key' => 'invalid']);
                }
                $normalizedParams = ['field_key' => 'core:' . $coreName];
            } elseif (str_starts_with($rawFieldKey, 'attr:')) {
                $attrName = trim(substr($rawFieldKey, 5));
                if (!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $attrName)) {
                    throw new ValidationException(Translator::trans('cmdb.health.errors.field_key_invalid'), ['field_key' => 'invalid']);
                }
                $normalizedParams = ['field_key' => 'attr:' . $attrName];
            } else {
                throw new ValidationException(Translator::trans('cmdb.health.errors.field_key_invalid'), ['field_key' => 'invalid']);
            }
        } elseif ($mode === 'exposure_safeguards') {
            $params = is_array($dto->parameters) ? $dto->parameters : [];
            $minCritRaw = isset($params['min_criticality']) ? trim((string) $params['min_criticality']) : CiSecurityCriticality::HIGH->value;
            $minCrit = CiSecurityCriticality::tryFrom($minCritRaw);
            if ($minCrit === null) {
                throw new ValidationException(Translator::trans('cmdb.health.errors.criticality_invalid'), ['min_criticality' => 'invalid']);
            }

            $exposuresRaw = isset($params['network_exposures']) && is_array($params['network_exposures'])
                ? $params['network_exposures']
                : [];
            $exposures = [];
            foreach ($exposuresRaw as $exp) {
                $expVal = trim((string) $exp);
                if ($expVal === '') {
                    continue;
                }
                if (CiNetworkExposure::tryFrom($expVal) === null) {
                    throw new ValidationException(Translator::trans('cmdb.health.errors.exposure_invalid'), ['network_exposures' => 'invalid']);
                }
                if (!in_array($expVal, $exposures, true)) {
                    $exposures[] = $expVal;
                }
            }

            $safeguardsRaw = isset($params['required_safeguards']) && is_array($params['required_safeguards'])
                ? $params['required_safeguards']
                : [];
            $safeguards = [];
            foreach ($safeguardsRaw as $sg) {
                $sgVal = trim((string) $sg);
                if ($sgVal === '') {
                    continue;
                }
                if (!in_array($sgVal, self::ALLOWED_SAFEGUARDS, true)) {
                    throw new ValidationException(Translator::trans('cmdb.health.errors.safeguards_invalid'), ['required_safeguards' => 'invalid']);
                }
                if (!in_array($sgVal, $safeguards, true)) {
                    $safeguards[] = $sgVal;
                }
            }
            if ($safeguards === []) {
                throw new ValidationException(Translator::trans('cmdb.health.errors.safeguards_required'), ['required_safeguards' => 'required']);
            }

            $normalizedParams = [
                'min_criticality'     => $minCrit->value,
                'network_exposures'   => $exposures,
                'required_safeguards' => $safeguards,
            ];
        }

        return new SaveCiPolicyRuleDto(
            id:             $dto->id,
            code:           $code,
            name:           $name,
            description:    $description,
            severity:       $dto->severity,
            filterCiTypes:  $normalizedTypes,
            filterCiStatus: $dto->filterCiStatus,
            ruleType:       $dto->ruleType,
            parameters:     $normalizedParams,
            isActive:       $dto->isActive,
        );
    }

    /**
     * @return list<string>
     */
    private function loadKnownCiTypeSlugs(): array
    {
        $slugs = array_map(static fn(CiType $t): string => $t->value, CiType::cases());
        if ($this->templateRepository !== null) {
            try {
                foreach ($this->templateRepository->findAll() as $tpl) {
                    $key = strtolower(trim($tpl->ciType->value));
                    if ($key !== '' && !in_array($key, $slugs, true)) {
                        $slugs[] = $key;
                    }
                }
            } catch (Throwable) {
                // Isolierte Testumgebungen ohne cmdb_type_templates: Builtin-Slugs bleiben gültig
                return [];
            }
        }
        return $slugs;
    }

    private function beginTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }
    }

    private function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
