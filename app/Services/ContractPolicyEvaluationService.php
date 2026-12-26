<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\Contract\EvaluateContractPolicyResultDto;
use App\DTOs\Contract\SaveContractPolicyRuleDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ContractDocumentCategory;
use App\Enums\ContractPolicyRuleType;
use App\Enums\ContractStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Contract;
use App\Models\ContractPolicyRule;
use App\Models\ContractPolicyViolation;
use App\Repositories\AuditLogRepository;
use App\Repositories\ContractAttachmentRepository;
use App\Repositories\ContractPolicyRepository;
use App\Repositories\ContractRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für Contract Health & Governance-Policies (F-110, analog CMDB Policy Engine F-043).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Verwaltet konfigurierbare Policy-Regeln (`contract_policy_rules`): 9 geschützte Standardregeln
 *   (`is_system = 1`, bearbeitbar & deaktivierbar, nicht löschbar) sowie beliebig viele benutzerdefinierte
 *   Regel-Instanzen auf Basis von `ContractPolicyRuleType`.
 * - Bewertet entweder den gesamten Vertragsbestand (`evaluateAllRules`, manueller Button & täglicher Cron)
 *   oder inkrementell einen einzelnen Vertrag (`evaluateContractById`) unmittelbar nach Vertrags-,
 *   Dokument- oder Asset-Änderungen.
 * - Verstöße gelten nur für aktive Verträge (`ContractStatus::ACTIVE`); bei Statuswechsel, Typwechsel
 *   oder Regel-Deaktivierung werden offene Verstöße automatisch geschlossen.
 */
class ContractPolicyEvaluationService
{
    private PDO $pdo;
    private ContractPolicyRepository $policyRepository;
    private ContractRepository $contractRepository;
    private ContractAttachmentRepository $attachmentRepository;
    private UserRepository $userRepository;
    private AuditLogRepository $auditLogRepository;
    private ClockInterface $clock;
    private DateTimeZone $utc;

    public function __construct(
        ?PDO $pdo = null,
        ?ContractPolicyRepository $policyRepository = null,
        ?ContractRepository $contractRepository = null,
        ?ContractAttachmentRepository $attachmentRepository = null,
        ?UserRepository $userRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ClockInterface $clock = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo                  = $resolvedPdo ?? new PDO('sqlite::memory:');
        $this->policyRepository     = $policyRepository ?? new ContractPolicyRepository($this->pdo);
        $this->contractRepository   = $contractRepository ?? new ContractRepository($this->pdo);
        $this->attachmentRepository = $attachmentRepository ?? new ContractAttachmentRepository($this->pdo);
        $this->userRepository       = $userRepository ?? new UserRepository($this->pdo);
        $this->auditLogRepository   = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->clock                = $clock ?? new SystemClock();
        $this->utc                  = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. POLICY-AUSWERTUNG (GESAMTAUDIT & INKREMENTELLE EINZELPRÜFUNG)
    // =========================================================================

    public function evaluateAllRules(
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
        bool $recordAuditLog = true,
    ): EvaluateContractPolicyResultDto {
        $now = $this->clock->now()->setTimezone($this->utc);
        $rules = $this->policyRepository->getActiveRules();
        $allContracts = $this->contractRepository->findAllForPolicyAudit();

        $newViolations = 0;
        $resolvedViolations = $this->policyRepository->resolveViolationsForInactiveRules($now);

        foreach ($allContracts as $contract) {
            if ($contract->status !== ContractStatus::ACTIVE) {
                $resolvedViolations += $this->policyRepository->resolveAllForContract($contract->id, $now);
                continue;
            }

            foreach ($rules as $rule) {
                $result = $this->evaluateRuleForActiveContract($rule, $contract, $now);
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
            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract_policy_audit',
                entityId:    0,
                action:      'contract_policy_audit_run',
                oldValues:   null,
                newValues:   [
                    'evaluated_contracts' => count($allContracts),
                    'active_rules'        => count($rules),
                    'new_violations'      => $newViolations,
                    'resolved_violations' => $resolvedViolations,
                    'total_open'          => $totalOpen,
                ],
                ipAddress:   $ip,
                userAgent:   $ua,
            ));
        }

        return new EvaluateContractPolicyResultDto(
            evaluatedContractsCount: count($allContracts),
            activeRulesCount:        count($rules),
            newViolationsCount:      $newViolations,
            resolvedViolationsCount: $resolvedViolations,
            totalViolationsCount:    $totalOpen,
            violationsBySeverity:    $bySeverity,
        );
    }

    /**
     * Bewertet unmittelbar einen einzelnen Vertrag nach Änderungen (ohne Audit-Log-Rauschen).
     */
    public function evaluateContractById(int $contractId): void
    {
        $now = $this->clock->now()->setTimezone($this->utc);
        $contract = $this->contractRepository->findById($contractId);

        if ($contract === null || $contract->status !== ContractStatus::ACTIVE) {
            $this->policyRepository->resolveAllForContract($contractId, $now);
            return;
        }

        $rules = $this->policyRepository->getActiveRules();
        foreach ($rules as $rule) {
            $this->evaluateRuleForActiveContract($rule, $contract, $now);
        }
    }

    /**
     * Bewertet genau eine aktive Regel gegen alle Verträge (z. B. direkt nach Regel-Anlage/-Bearbeitung).
     */
    public function evaluateSingleRule(ContractPolicyRule $rule): void
    {
        $now = $this->clock->now()->setTimezone($this->utc);
        if (!$rule->isActive) {
            $this->policyRepository->resolveAllForRule($rule->id, $now);
            return;
        }

        $allContracts = $this->contractRepository->findAllForPolicyAudit();
        foreach ($allContracts as $contract) {
            if ($contract->status !== ContractStatus::ACTIVE) {
                $this->policyRepository->resolveViolation($rule->id, $contract->id, $now);
                continue;
            }
            $this->evaluateRuleForActiveContract($rule, $contract, $now);
        }
    }

    /**
     * @return 'new'|'updated'|'resolved'|'unchanged'
     */
    private function evaluateRuleForActiveContract(
        ContractPolicyRule $rule,
        Contract $contract,
        DateTimeImmutable $now,
    ): string {
        // Typ-Filter greift nicht -> etwaige Altverstöße (z. B. nach Typänderung) schließen
        if ($rule->filterContractType !== null && $contract->contractType !== $rule->filterContractType) {
            return $this->policyRepository->resolveViolation($rule->id, $contract->id, $now) ? 'resolved' : 'unchanged';
        }

        $violationMessage = $this->checkRule($rule, $contract, $now);
        if ($violationMessage !== null) {
            $opened = $this->policyRepository->recordViolation($rule->id, $contract->id, $violationMessage, $now);
            return $opened ? 'new' : 'updated';
        }

        return $this->policyRepository->resolveViolation($rule->id, $contract->id, $now) ? 'resolved' : 'unchanged';
    }

    private function checkRule(ContractPolicyRule $rule, Contract $contract, DateTimeImmutable $now): ?string
    {
        return match ($rule->ruleType) {
            ContractPolicyRuleType::EXPIRED_WHILE_ACTIVE              => $this->checkExpiredWhileActive($contract, $now),
            ContractPolicyRuleType::CANCELLATION_DEADLINE_APPROACHING => $this->checkCancellationDeadline($rule, $contract, $now),
            ContractPolicyRuleType::INACTIVE_RESPONSIBLE_USER         => $this->checkInactiveResponsibleUser($contract),
            ContractPolicyRuleType::MISSING_DOCUMENT                  => $this->checkMissingDocument($rule, $contract),
            ContractPolicyRuleType::DECOMMISSIONED_ASSET_LINKED       => $this->checkDecommissionedAssetLinked($contract),
            ContractPolicyRuleType::MISSING_COST_AMOUNT               => $this->checkMissingCostAmount($contract),
            ContractPolicyRuleType::STALE_CONTRACT_REVIEW             => $this->checkStaleContractReview($rule, $contract, $now),
            ContractPolicyRuleType::LICENSE_NON_COMPLIANT             => $this->checkLicenseNonCompliant($contract, $now),
            ContractPolicyRuleType::UNLINKED_CONTRACT                 => $this->checkUnlinkedContract($contract),
        };
    }

    private function checkExpiredWhileActive(Contract $contract, DateTimeImmutable $now): ?string
    {
        if ($contract->endDate === null) {
            return null;
        }

        $today = $now->setTime(0, 0, 0);
        $endDay = $contract->endDate->setTime(0, 0, 0);
        if ($endDay < $today) {
            return Translator::trans('cmdb.contracts.health.violations.expired_while_active', [
                'number'   => $contract->contractNumber,
                'end_date' => $contract->endDate->format('Y-m-d'),
            ]);
        }

        return null;
    }

    private function checkCancellationDeadline(ContractPolicyRule $rule, Contract $contract, DateTimeImmutable $now): ?string
    {
        $daysLeft = $contract->getDaysUntilCancellationDeadline($now);
        if ($daysLeft === null) {
            return null;
        }

        $maxDays = max(0, $rule->getParameterInt('max_days', 30));
        if ($daysLeft > $maxDays) {
            return null;
        }

        $deadline = $contract->getCancellationDeadline();
        $deadlineStr = $deadline !== null ? $deadline->format('Y-m-d') : '–';

        if ($daysLeft < 0) {
            return Translator::trans('cmdb.contracts.health.violations.deadline_missed', [
                'number'   => $contract->contractNumber,
                'deadline' => $deadlineStr,
                'days'     => abs($daysLeft),
            ]);
        }

        return Translator::trans('cmdb.contracts.health.violations.deadline_approaching', [
            'number'   => $contract->contractNumber,
            'deadline' => $deadlineStr,
            'days'     => $daysLeft,
            'max_days' => $maxDays,
        ]);
    }

    private function checkInactiveResponsibleUser(Contract $contract): ?string
    {
        $user = $this->userRepository->findById($contract->responsibleUserId);
        if ($user === null) {
            return Translator::trans('cmdb.contracts.health.violations.responsible_missing', [
                'number' => $contract->contractNumber,
            ]);
        }

        if (!$user->isActive) {
            return Translator::trans('cmdb.contracts.health.violations.responsible_inactive', [
                'number' => $contract->contractNumber,
                'name'   => $user->fullName(),
            ]);
        }

        return null;
    }

    private function checkMissingDocument(ContractPolicyRule $rule, Contract $contract): ?string
    {
        $categoryRaw = $rule->getParameterString('document_category', ContractDocumentCategory::MAIN_CONTRACT->value);
        $categories = $this->attachmentRepository->findCategoriesForContract($contract->id);

        if ($categoryRaw === 'any') {
            if ($categories === []) {
                return Translator::trans('cmdb.contracts.health.violations.missing_any_document', [
                    'number' => $contract->contractNumber,
                ]);
            }
            return null;
        }

        $categoryEnum = ContractDocumentCategory::tryFrom($categoryRaw) ?? ContractDocumentCategory::MAIN_CONTRACT;
        if (!in_array($categoryEnum->value, $categories, true)) {
            return Translator::trans('cmdb.contracts.health.violations.missing_document_category', [
                'number'   => $contract->contractNumber,
                'category' => $categoryEnum->label(),
            ]);
        }

        return null;
    }

    private function checkDecommissionedAssetLinked(Contract $contract): ?string
    {
        try {
            $assets = $this->policyRepository->findDecommissionedAssetsForContract($contract->id);
        } catch (Throwable) {
            return null;
        }

        if ($assets === []) {
            return null;
        }

        $preview = array_map(
            static fn(array $a): string => $a['ci_number'] . ' (' . $a['name'] . ')',
            array_slice($assets, 0, 3)
        );

        return Translator::trans('cmdb.contracts.health.violations.decommissioned_asset_linked', [
            'number' => $contract->contractNumber,
            'count'  => count($assets),
            'assets' => implode(', ', $preview),
        ]);
    }

    private function checkMissingCostAmount(Contract $contract): ?string
    {
        if (!$contract->hasCosts) {
            return null;
        }

        if ($contract->costAmount === null) {
            return Translator::trans('cmdb.contracts.health.violations.missing_cost_amount', [
                'number' => $contract->contractNumber,
            ]);
        }

        return null;
    }

    private function checkStaleContractReview(ContractPolicyRule $rule, Contract $contract, DateTimeImmutable $now): ?string
    {
        $maxDays = max(1, $rule->getParameterInt('max_days', 365));
        $today = $now->setTime(0, 0, 0);
        $updatedDay = $contract->updatedAt->setTime(0, 0, 0);

        if ($updatedDay >= $today) {
            return null;
        }

        $diffDays = (int) $today->diff($updatedDay)->days;
        if ($diffDays > $maxDays) {
            return Translator::trans('cmdb.contracts.health.violations.stale_contract_review', [
                'number'   => $contract->contractNumber,
                'days'     => $diffDays,
                'max_days' => $maxDays,
            ]);
        }

        return null;
    }

    private function checkLicenseNonCompliant(Contract $contract, DateTimeImmutable $now): ?string
    {
        try {
            $licenses = $this->policyRepository->findLicensesForContractAudit($contract->id);
        } catch (Throwable) {
            return null;
        }

        if ($licenses === []) {
            return null;
        }

        $today = $now->setTime(0, 0, 0);
        $issues = [];

        foreach ($licenses as $lic) {
            $isOverbooked = $lic['assigned_count'] > $lic['total_quantity'];
            $isExpired = false;
            if ($lic['expiry_date'] !== null && $lic['expiry_date'] !== '') {
                try {
                    $isExpired = (new DateTimeImmutable($lic['expiry_date']))->setTime(0, 0, 0) < $today;
                } catch (Throwable) {
                    $isExpired = false;
                }
            }

            if ($isOverbooked || $isExpired) {
                $issues[] = $lic['name'];
            }
        }

        if ($issues === []) {
            return null;
        }

        return Translator::trans('cmdb.contracts.health.violations.license_non_compliant', [
            'number'   => $contract->contractNumber,
            'count'    => count($issues),
            'licenses' => implode(', ', array_slice($issues, 0, 3)),
        ]);
    }

    private function checkUnlinkedContract(Contract $contract): ?string
    {
        if ($contract->linkedAssetCount === 0 && $contract->linkedLicenseCount === 0) {
            return Translator::trans('cmdb.contracts.health.violations.unlinked_contract', [
                'number' => $contract->contractNumber,
            ]);
        }

        return null;
    }

    // =========================================================================
    // 2. REGEL-VERWALTUNG (CRUD & SYSTEMREGEL-SCHUTZ)
    // =========================================================================

    public function createRule(
        SaveContractPolicyRuleDto $dto,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
    ): ContractPolicyRule {
        $normalized = $this->validateAndNormalizeRuleDto($dto, isCreate: true);

        if ($this->policyRepository->findRuleByCode($normalized->code) !== null) {
            throw new ValidationException(Translator::trans('cmdb.contracts.health.errors.code_duplicate'), ['code' => 'duplicate']);
        }

        $this->beginTransaction();
        try {
            $id = $this->policyRepository->insertRule($normalized, isSystem: false);
            $created = $this->policyRepository->findRuleById($id);
            if ($created === null) {
                throw new \RuntimeException('Policy-Regel konnte nach dem Anlegen nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract_policy_rule',
                entityId:    $created->id,
                action:      'contract_policy_rule_created',
                oldValues:   null,
                newValues:   [
                    'code'                 => $created->code,
                    'name'                 => $created->name,
                    'rule_type'            => $created->ruleType->value,
                    'severity'             => $created->severity->value,
                    'filter_contract_type' => $created->filterContractType?->value,
                    'parameters'           => $created->parameters,
                    'is_active'            => $created->isActive,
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
        SaveContractPolicyRuleDto $dto,
        ?int $actorUserId = null,
        ?string $ip = null,
        ?string $ua = null,
    ): ContractPolicyRule {
        if ($dto->id === null || $dto->id <= 0) {
            throw new NotFoundException(Translator::trans('cmdb.contracts.health.errors.rule_not_found'));
        }

        $existing = $this->policyRepository->findRuleById($dto->id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('cmdb.contracts.health.errors.rule_not_found'));
        }

        // Bei Systemregeln bleiben Code und Regeltyp unverändert, damit Standard-Semantik konsistent bleibt
        $effectiveDto = new SaveContractPolicyRuleDto(
            id:                 $existing->id,
            code:               $existing->code,
            name:               $dto->name,
            description:        $dto->description,
            severity:           $dto->severity,
            filterContractType: $dto->filterContractType,
            ruleType:           $existing->isSystem ? $existing->ruleType : $dto->ruleType,
            parameters:         $dto->parameters,
            isActive:           $dto->isActive,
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
                throw new \RuntimeException('Aktualisierte Policy-Regel konnte nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract_policy_rule',
                entityId:    $updated->id,
                action:      'contract_policy_rule_updated',
                oldValues:   [
                    'name'                 => $existing->name,
                    'severity'             => $existing->severity->value,
                    'filter_contract_type' => $existing->filterContractType?->value,
                    'rule_type'            => $existing->ruleType->value,
                    'parameters'           => $existing->parameters,
                    'is_active'            => $existing->isActive,
                ],
                newValues:   [
                    'name'                 => $updated->name,
                    'severity'             => $updated->severity->value,
                    'filter_contract_type' => $updated->filterContractType?->value,
                    'rule_type'            => $updated->ruleType->value,
                    'parameters'           => $updated->parameters,
                    'is_active'            => $updated->isActive,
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
    ): ContractPolicyRule {
        $existing = $this->policyRepository->findRuleById($ruleId);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('cmdb.contracts.health.errors.rule_not_found'));
        }

        $this->beginTransaction();
        try {
            $this->policyRepository->toggleRule($ruleId, $isActive);
            if (!$isActive) {
                $this->policyRepository->resolveAllForRule($ruleId, $this->clock->now()->setTimezone($this->utc));
            }

            $updated = $this->policyRepository->findRuleById($ruleId);
            if ($updated === null) {
                throw new \RuntimeException('Policy-Regel konnte nicht geladen werden.');
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract_policy_rule',
                entityId:    $ruleId,
                action:      'contract_policy_rule_toggled',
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
            throw new NotFoundException(Translator::trans('cmdb.contracts.health.errors.rule_not_found'));
        }

        if ($existing->isSystem) {
            throw new ValidationException(Translator::trans('cmdb.contracts.health.errors.system_rule_protected'));
        }

        $this->beginTransaction();
        try {
            $deleted = $this->policyRepository->deleteRule($ruleId);
            if (!$deleted) {
                throw new ValidationException(Translator::trans('cmdb.contracts.health.errors.system_rule_protected'));
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'contract_policy_rule',
                entityId:    $ruleId,
                action:      'contract_policy_rule_deleted',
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

    // =========================================================================
    // 3. DASHBOARD- & ABFRAGE-HELFER
    // =========================================================================

    /**
     * @return array{
     *     rules: list<ContractPolicyRule>,
     *     violations: list<ContractPolicyViolation>,
     *     stats: array<string, int>,
     *     total_violations: int
     * }
     */
    public function getHealthDashboardStats(?string $severityFilter = null, ?int $ruleIdFilter = null): array
    {
        return [
            'rules'            => $this->policyRepository->getAllRules(),
            'violations'       => $this->policyRepository->getViolations($severityFilter, $ruleIdFilter),
            'stats'            => $this->policyRepository->getViolationsGroupedBySeverity(),
            'total_violations' => $this->policyRepository->countOpenViolations(),
        ];
    }

    /**
     * @return list<ContractPolicyViolation>
     */
    public function getOpenViolationsForContract(int $contractId): array
    {
        return $this->policyRepository->getOpenViolationsForContract($contractId);
    }

    public function countOpenViolations(): int
    {
        return $this->policyRepository->countOpenViolations();
    }

    private function validateAndNormalizeRuleDto(SaveContractPolicyRuleDto $dto, bool $isCreate): SaveContractPolicyRuleDto
    {
        $name = trim($dto->name);
        $description = trim($dto->description);
        $code = strtoupper(trim($dto->code));

        if ($isCreate && $code === '') {
            $code = 'CTR_CUSTOM_' . strtoupper(bin2hex(random_bytes(4)));
        }

        if (!preg_match('/^[A-Z0-9_]{3,64}$/', $code)) {
            throw new ValidationException(Translator::trans('cmdb.contracts.health.errors.code_invalid'), ['code' => 'invalid']);
        }

        $nameLen = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        if ($nameLen < 3 || $nameLen > 150) {
            throw new ValidationException(Translator::trans('cmdb.contracts.health.errors.name_invalid'), ['name' => 'invalid']);
        }

        if ($description === '') {
            $description = $dto->ruleType->description();
        }

        $normalizedParams = null;
        $mode = $dto->ruleType->parameterMode();

        if ($mode === 'days') {
            $defaultDays = $dto->ruleType->defaultDays() ?? 30;
            $rawDays = is_array($dto->parameters) && isset($dto->parameters['max_days'])
                ? (int) $dto->parameters['max_days']
                : $defaultDays;
            if ($rawDays < 0 || $rawDays > 3650) {
                throw new ValidationException(Translator::trans('cmdb.contracts.health.errors.days_invalid'), ['max_days' => 'invalid']);
            }
            if ($dto->ruleType === ContractPolicyRuleType::STALE_CONTRACT_REVIEW && $rawDays < 1) {
                throw new ValidationException(Translator::trans('cmdb.contracts.health.errors.days_invalid'), ['max_days' => 'invalid']);
            }
            $normalizedParams = ['max_days' => $rawDays];
        } elseif ($mode === 'document_category') {
            $rawCategory = is_array($dto->parameters) && isset($dto->parameters['document_category'])
                ? trim((string) $dto->parameters['document_category'])
                : ContractDocumentCategory::MAIN_CONTRACT->value;
            if ($rawCategory !== 'any' && ContractDocumentCategory::tryFrom($rawCategory) === null) {
                throw new ValidationException(Translator::trans('cmdb.contracts.health.errors.document_category_invalid'), ['document_category' => 'invalid']);
            }
            $normalizedParams = ['document_category' => $rawCategory];
        }

        return new SaveContractPolicyRuleDto(
            id:                 $dto->id,
            code:               $code,
            name:               $name,
            description:        $description,
            severity:           $dto->severity,
            filterContractType: $dto->filterContractType,
            ruleType:           $dto->ruleType,
            parameters:         $normalizedParams,
            isActive:           $dto->isActive,
        );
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
