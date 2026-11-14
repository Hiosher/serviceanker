<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\EvaluateCiPolicyResultDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CiPolicyRuleType;
use App\Models\ConfigurationItem;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CmdbRepository;
use PDO;

/**
 * Domänen-Service für automatisierte CMDB-Governance- und Datenqualitäts-Audits (Policy Engine, F-044).
 *
 * Prüft den gesamten CMDB-Bestand gegen aktive Compliance-Regeln (`CiPolicyRuleType`):
 * - `MISSING_OWNER`: Weder Person noch organisatorische Stelle (Business/Technical Owner) hinterlegt.
 * - `MISSING_RELATIONSHIP`: Isoliertes CI ohne Abhängigkeitskanten im Topologiegraphen.
 * - `UNLINKED_CONTRACT`: Produktives Asset (`operational`) ohne aktiven Wartungs-/Supportvertrag.
 * - `LIFECYCLE_STALE`: Überschreitung des maximalen Alters seit letzter Pflege oder Discovery-Synchronisation.
 *
 * Erfasst neue Verstöße und schließt behobene Verstöße automatisch im selben Audit-Lauf.
 */
class CiPolicyEvaluationService
{
    public function __construct(
        private CiPolicyRepository $policyRepository,
        private CmdbRepository $cmdbRepository,
        private AuditLogRepository $auditLogger,
        private PDO $pdo,
    ) {}

    public function evaluateAllRules(): EvaluateCiPolicyResultDto
    {
        $rules = $this->policyRepository->getActiveRules();
        $allCis = $this->cmdbRepository->findAll();

        $newViolations = 0;
        $resolvedViolations = 0;

        foreach ($rules as $rule) {
            foreach ($allCis as $ci) {
                // Typ-Filter prüfen
                if ($rule->filterCiType !== null && $rule->filterCiType !== '' && $ci->type->value !== $rule->filterCiType) {
                    continue;
                }

                $violationMessage = $this->checkRule($rule->ruleType, $ci, $rule->parameters);

                if ($violationMessage !== null) {
                    $this->policyRepository->recordViolation($rule->id, $ci->id, $violationMessage);
                    $newViolations++;
                } else {
                    $this->policyRepository->resolveViolation($rule->id, $ci->id);
                    $resolvedViolations++;
                }
            }
        }

        $totalOpen = $this->policyRepository->countOpenViolations();
        $bySeverity = $this->policyRepository->getViolationsGroupedBySeverity();

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: null,
            entityType:  'ci_policy_audit',
            entityId:    0,
            action:      'run_audit',
            oldValues:   null,
            newValues:   [
                'evaluated_cis' => count($allCis),
                'active_rules'  => count($rules),
                'total_open'    => $totalOpen,
            ],
        ));

        return new EvaluateCiPolicyResultDto(
            evaluatedCisCount:       count($allCis),
            activeRulesCount:        count($rules),
            newViolationsCount:      $newViolations,
            resolvedViolationsCount: $resolvedViolations,
            totalViolationsCount:    $totalOpen,
            violationsBySeverity:    $bySeverity,
        );
    }

    private function checkRule(CiPolicyRuleType $type, ConfigurationItem $ci, ?array $params): ?string
    {
        return match ($type) {
            CiPolicyRuleType::MISSING_OWNER => $this->checkMissingOwner($ci),
            CiPolicyRuleType::MISSING_RELATIONSHIP => $this->checkMissingRelationship($ci),
            CiPolicyRuleType::UNLINKED_CONTRACT => $this->checkUnlinkedContract($ci),
            CiPolicyRuleType::LIFECYCLE_STALE => $this->checkLifecycleStale($ci, $params),
        };
    }

    private function checkMissingOwner(ConfigurationItem $ci): ?string
    {
        $hasOwner = ($ci->ownerId !== null)
            || ($ci->businessOwnerId !== null)
            || ($ci->businessOwnerPositionId !== null)
            || ($ci->technicalOwnerPositionId !== null);

        if (!$hasOwner) {
            return "Dem CI '{$ci->name}' ({$ci->ciNumber}) ist weder ein Benutzer noch eine verantwortliche Stelle zugeordnet.";
        }
        return null;
    }

    private function checkMissingRelationship(ConfigurationItem $ci): ?string
    {
        $relations = $this->cmdbRepository->findRelationshipsForCi($ci->id);
        if (empty($relations)) {
            return "Das CI '{$ci->name}' ({$ci->ciNumber}) besitzt keine verknüpften Beziehungen zu anderen Infrastrukturkomponenten oder Services.";
        }
        return null;
    }

    private function checkUnlinkedContract(ConfigurationItem $ci): ?string
    {
        if ($ci->status->value !== 'operational') {
            return null;
        }

        // Prüfe ob Tabelle contract_asset_links existiert und ob ein Eintrag vorliegt
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM `contract_asset_links` cal
                INNER JOIN `contracts` c ON cal.contract_id = c.id
                WHERE cal.ci_item_id = :ci_id AND c.status = 'active'
            ");
            $stmt->execute(['ci_id' => $ci->id]);
            $count = (int) $stmt->fetchColumn();

            if ($count === 0) {
                return "Für das produktive Hardware-Asset '{$ci->name}' ({$ci->ciNumber}) ist kein aktiver Wartungs- oder Supportvertrag hinterlegt.";
            }
        } catch (\Throwable) {
            // Falls SAM-Tabellen nicht aktiv sind, still ignorieren
        }

        return null;
    }

    private function checkLifecycleStale(ConfigurationItem $ci, ?array $params): ?string
    {
        $maxDays = isset($params['max_days']) ? (int) $params['max_days'] : 180;
        $now = new \DateTimeImmutable();

        $lastDate = $ci->lastDiscoverySyncAt ?? $ci->updatedAt;
        $diffDays = (int) $now->diff($lastDate)->days;

        if ($diffDays > $maxDays) {
            return "Das CI '{$ci->name}' ({$ci->ciNumber}) wurde seit {$diffDays} Tagen weder manuell gepflegt noch per Discovery synchronisiert (Grenzwert: {$maxDays} Tage).";
        }
        return null;
    }

    /**
     * @return list<\App\Models\CiPolicyViolation>
     */
    public function getViolations(?string $severity = null, ?int $ruleId = null): array
    {
        return $this->policyRepository->getViolations($severity, $ruleId);
    }

    /**
     * @return array{
     *     rules: list<\App\Models\CiPolicyRule>,
     *     violations: list<\App\Models\CiPolicyViolation>,
     *     stats: array<string, int>,
     *     total_violations: int
     * }
     */
    public function getHealthDashboardStats(): array
    {
        return [
            'rules'            => $this->policyRepository->getActiveRules(),
            'violations'       => $this->policyRepository->getViolations(),
            'stats'            => $this->policyRepository->getViolationsGroupedBySeverity(),
            'total_violations' => $this->policyRepository->countOpenViolations(),
        ];
    }
}

