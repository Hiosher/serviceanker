<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\CreateRoutingRuleDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateRoutingRuleDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\RoutingRule;
use App\Repositories\SlaRepository;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Service für die ereignisgesteuerte Weiterleitung & Zuweisung von Tickets (Dispatching-Regeln).
 */
final readonly class RoutingRuleService
{
    private ClockInterface $clock;

    public function __construct(
        private SlaRepository $slaRepository,
        private AuditLoggerService $auditLogger,
        private PDO $pdo,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * @return list<RoutingRule>
     */
    public function listActiveRoutingRules(): array
    {
        return $this->slaRepository->findActiveRoutingRules();
    }

    /**
     * @return list<RoutingRule>
     */
    public function listAllRoutingRules(): array
    {
        return $this->slaRepository->findAllRoutingRules();
    }

    public function findRoutingRuleById(int $id): ?RoutingRule
    {
        return $this->slaRepository->findRoutingRuleById($id);
    }

    public function createRoutingRule(CreateRoutingRuleDto $dto): RoutingRule
    {
        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Bitte einen Namen für die Weiterleitungsregel angeben.');
        }

        $cleanTemplates = [];
        foreach ($dto->subtaskTemplates as $tmpl) {
            $title = trim($tmpl['title'] ?? '');
            $group = trim($tmpl['assigned_group'] ?? '');
            if ($title !== '') {
                $cleanTemplates[] = [
                    'title'          => $title,
                    'assigned_group' => $group !== '' ? $group : '1st-Level Support',
                ];
            }
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $id = $this->slaRepository->insertRoutingRule(
                name:                  $name,
                matchCategory:         $dto->matchCategory !== null && trim($dto->matchCategory) !== '' ? trim($dto->matchCategory) : null,
                matchCatalogSlug:      $dto->matchCatalogSlug !== null && trim($dto->matchCatalogSlug) !== '' ? trim($dto->matchCatalogSlug) : null,
                targetServiceCenterId: $dto->targetServiceCenterId,
                targetAgentId:         $dto->targetAgentId,
                subtaskTemplates:      $cleanTemplates,
                priorityOrder:         $dto->priorityOrder,
                isActive:              $dto->isActive,
                nowUtc:                $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'routing_rule',
                entityId:    $id,
                action:      'routing_rule_created',
                oldValues:   null,
                newValues:   [
                    'name'                     => $name,
                    'match_category'           => $dto->matchCategory,
                    'match_catalog_slug'       => $dto->matchCatalogSlug,
                    'target_service_center_id' => $dto->targetServiceCenterId,
                    'target_agent_id'          => $dto->targetAgentId,
                    'subtask_templates'        => $cleanTemplates,
                    'priority_order'           => $dto->priorityOrder,
                    'is_active'                => $dto->isActive,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $rule = $this->slaRepository->findRoutingRuleById($id);
        if ($rule === null) {
            throw new RuntimeException('Regel konnte nach dem Anlegen nicht geladen werden.');
        }

        return $rule;
    }

    public function updateRoutingRule(UpdateRoutingRuleDto $dto): RoutingRule
    {
        $existing = $this->slaRepository->findRoutingRuleById($dto->ruleId);
        if ($existing === null) {
            throw new NotFoundException('Die Weiterleitungsregel wurde nicht gefunden.');
        }

        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Bitte einen Namen für die Weiterleitungsregel angeben.');
        }

        $cleanTemplates = [];
        foreach ($dto->subtaskTemplates as $tmpl) {
            $title = trim($tmpl['title'] ?? '');
            $group = trim($tmpl['assigned_group'] ?? '');
            if ($title !== '') {
                $cleanTemplates[] = [
                    'title'          => $title,
                    'assigned_group' => $group !== '' ? $group : '1st-Level Support',
                ];
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->slaRepository->updateRoutingRule(
                id:                    $dto->ruleId,
                name:                  $name,
                matchCategory:         $dto->matchCategory !== null && trim($dto->matchCategory) !== '' ? trim($dto->matchCategory) : null,
                matchCatalogSlug:      $dto->matchCatalogSlug !== null && trim($dto->matchCatalogSlug) !== '' ? trim($dto->matchCatalogSlug) : null,
                targetServiceCenterId: $dto->targetServiceCenterId,
                targetAgentId:         $dto->targetAgentId,
                subtaskTemplates:      $cleanTemplates,
                priorityOrder:         $dto->priorityOrder,
                isActive:              $dto->isActive,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'routing_rule',
                entityId:    $dto->ruleId,
                action:      'routing_rule_updated',
                oldValues:   [
                    'name'                     => $existing->name,
                    'match_category'           => $existing->matchCategory,
                    'match_catalog_slug'       => $existing->matchCatalogSlug,
                    'target_service_center_id' => $existing->targetServiceCenterId,
                    'target_agent_id'          => $existing->targetAgentId,
                    'subtask_templates'        => $existing->subtaskTemplates,
                    'priority_order'           => $existing->priorityOrder,
                    'is_active'                => $existing->isActive,
                ],
                newValues:   [
                    'name'                     => $name,
                    'match_category'           => $dto->matchCategory,
                    'match_catalog_slug'       => $dto->matchCatalogSlug,
                    'target_service_center_id' => $dto->targetServiceCenterId,
                    'target_agent_id'          => $dto->targetAgentId,
                    'subtask_templates'        => $cleanTemplates,
                    'priority_order'           => $dto->priorityOrder,
                    'is_active'                => $dto->isActive,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->slaRepository->findRoutingRuleById($dto->ruleId) ?? $existing;
    }

    public function deleteRoutingRule(int $id, ?int $actorUserId = null, ?string $ipAddress = null, ?string $userAgent = null): bool
    {
        $existing = $this->slaRepository->findRoutingRuleById($id);
        if ($existing === null) {
            throw new NotFoundException('Die Weiterleitungsregel wurde nicht gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $deleted = $this->slaRepository->deleteRoutingRule($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'routing_rule',
                entityId:    $id,
                action:      'routing_rule_deleted',
                oldValues:   [
                    'name'               => $existing->name,
                    'match_category'     => $existing->matchCategory,
                    'match_catalog_slug' => $existing->matchCatalogSlug,
                    'is_active'          => $existing->isActive,
                ],
                newValues:   null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $deleted;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleRoutingRule(int $id, bool $isActive, ?int $actorUserId = null, ?string $ipAddress = null, ?string $userAgent = null): RoutingRule
    {
        $existing = $this->slaRepository->findRoutingRuleById($id);
        if ($existing === null) {
            throw new NotFoundException('Die Weiterleitungsregel wurde nicht gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->slaRepository->toggleRoutingRuleActive($id, $isActive);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'routing_rule',
                entityId:    $id,
                action:      'routing_rule_toggled',
                oldValues:   ['is_active' => $existing->isActive],
                newValues:   ['is_active' => $isActive],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->slaRepository->findRoutingRuleById($id) ?? $existing;
    }
}
