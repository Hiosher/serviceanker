<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\WorkflowApproverSource;
use App\Enums\WorkflowStepType;
use App\Exceptions\ValidationException;

final readonly class WorkflowStepDefinitionDto
{
    public string $stepKey;

    /**
     * @param list<string> $dependsOn
     * @param array{field: string, operator: string, value: mixed}|null $condition
     */
    public function __construct(
        public int $stepNumber,
        public string $name,
        ?string $stepKey = null,
        public WorkflowStepType $stepType = WorkflowStepType::APPROVAL,
        public array $dependsOn = [],
        public bool $isVisibleToRequester = true,
        public ?WorkflowApproverSource $approverSource = null,
        public ?string $roleSlug = null,
        public ?string $sourceCiField = null,
        public bool $autoApproveIfRequester = false,
        public ?array $condition = null,
        public ?int $userId = null,
        public ?int $positionId = null,
        public ?int $customGroupId = null,
        public ?string $ldapGroupName = null,
        public ?int $deputyUserId = null,
        public ?int $subRequestCatalogItemId = null,
        public ?string $subtaskAssignedGroup = null,
        public ?string $subtaskTitle = null,
        public ?string $webhookEvent = null,
    ) {
        $this->stepKey = ($stepKey !== null && trim($stepKey) !== '') ? trim($stepKey) : "step_{$this->stepNumber}";
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $stepNumber = (int) ($data['step_number'] ?? $data['stepNumber'] ?? 1);
        $name = (string) ($data['name'] ?? $data['title'] ?? "Schritt {$stepNumber}");

        $stepKey = isset($data['step_key']) && trim((string) $data['step_key']) !== ''
            ? trim((string) $data['step_key'])
            : (isset($data['stepKey']) && trim((string) $data['stepKey']) !== '' ? trim((string) $data['stepKey']) : "step_{$stepNumber}");

        $rawType = (string) ($data['step_type'] ?? $data['stepType'] ?? 'approval');
        $stepType = WorkflowStepType::tryFrom($rawType) ?? WorkflowStepType::APPROVAL;

        $rawDependsOn = $data['depends_on'] ?? $data['dependsOn'] ?? [];
        $dependsOn = [];
        if (is_array($rawDependsOn)) {
            foreach ($rawDependsOn as $dep) {
                if (is_string($dep) && trim($dep) !== '') {
                    $dependsOn[] = trim($dep);
                }
            }
        }

        $isVisibleToRequester = !isset($data['is_visible_to_requester']) && !isset($data['isVisibleToRequester'])
            ? true
            : (!empty($data['is_visible_to_requester'] ?? $data['isVisibleToRequester']));

        $rawSource = isset($data['approver_source']) ? (string) $data['approver_source'] : (isset($data['approverSource']) ? (string) $data['approverSource'] : null);
        $approverSource = $rawSource !== null ? (WorkflowApproverSource::tryFrom($rawSource) ?? WorkflowApproverSource::ROLE) : ($stepType === WorkflowStepType::APPROVAL ? WorkflowApproverSource::ROLE : null);

        $roleSlug = isset($data['role_slug']) && trim((string) $data['role_slug']) !== ''
            ? trim((string) $data['role_slug'])
            : (isset($data['roleSlug']) && trim((string) $data['roleSlug']) !== '' ? trim((string) $data['roleSlug']) : null);

        $sourceCiField = isset($data['source_ci_field']) && trim((string) $data['source_ci_field']) !== ''
            ? trim((string) $data['source_ci_field'])
            : (isset($data['sourceCiField']) && trim((string) $data['sourceCiField']) !== '' ? trim((string) $data['sourceCiField']) : null);

        $autoApprove = !empty($data['auto_approve_if_requester'] ?? $data['autoApproveIfRequester'] ?? false);
        $condition = isset($data['condition']) && is_array($data['condition']) ? $data['condition'] : null;

        $userId = isset($data['user_id']) && is_numeric($data['user_id'])
            ? (int) $data['user_id']
            : (isset($data['userId']) && is_numeric($data['userId']) ? (int) $data['userId'] : null);

        $positionId = isset($data['position_id']) && is_numeric($data['position_id'])
            ? (int) $data['position_id']
            : (isset($data['positionId']) && is_numeric($data['positionId']) ? (int) $data['positionId'] : null);

        $customGroupId = isset($data['custom_group_id']) && is_numeric($data['custom_group_id'])
            ? (int) $data['custom_group_id']
            : (isset($data['customGroupId']) && is_numeric($data['customGroupId']) ? (int) $data['customGroupId'] : null);

        $ldapGroupName = isset($data['ldap_group_name']) && trim((string) $data['ldap_group_name']) !== ''
            ? trim((string) $data['ldap_group_name'])
            : (isset($data['ldapGroupName']) && trim((string) $data['ldapGroupName']) !== '' ? trim((string) $data['ldapGroupName']) : null);

        $deputyUserId = isset($data['deputy_user_id']) && is_numeric($data['deputy_user_id'])
            ? (int) $data['deputy_user_id']
            : (isset($data['deputyUserId']) && is_numeric($data['deputyUserId']) ? (int) $data['deputyUserId'] : null);

        $subRequestCatalogItemId = isset($data['sub_request_catalog_item_id']) && is_numeric($data['sub_request_catalog_item_id'])
            ? (int) $data['sub_request_catalog_item_id']
            : (isset($data['subRequestCatalogItemId']) && is_numeric($data['subRequestCatalogItemId']) ? (int) $data['subRequestCatalogItemId'] : null);

        $subtaskAssignedGroup = isset($data['subtask_assigned_group']) && trim((string) $data['subtask_assigned_group']) !== ''
            ? trim((string) $data['subtask_assigned_group'])
            : (isset($data['subtaskAssignedGroup']) && trim((string) $data['subtaskAssignedGroup']) !== '' ? trim((string) $data['subtaskAssignedGroup']) : null);

        $subtaskTitle = isset($data['subtask_title']) && trim((string) $data['subtask_title']) !== ''
            ? trim((string) $data['subtask_title'])
            : (isset($data['subtaskTitle']) && trim((string) $data['subtaskTitle']) !== '' ? trim((string) $data['subtaskTitle']) : null);

        $webhookEvent = isset($data['webhook_event']) && trim((string) $data['webhook_event']) !== ''
            ? trim((string) $data['webhook_event'])
            : (isset($data['webhookEvent']) && trim((string) $data['webhookEvent']) !== '' ? trim((string) $data['webhookEvent']) : null);

        return new self(
            stepNumber:                 $stepNumber,
            name:                       $name,
            stepKey:                    $stepKey,
            stepType:                   $stepType,
            dependsOn:                  array_values(array_unique($dependsOn)),
            isVisibleToRequester:       $isVisibleToRequester,
            approverSource:             $approverSource,
            roleSlug:                   $roleSlug,
            sourceCiField:              $sourceCiField,
            autoApproveIfRequester:     $autoApprove,
            condition:                  $condition,
            userId:                     $userId,
            positionId:                 $positionId,
            customGroupId:              $customGroupId,
            ldapGroupName:              $ldapGroupName,
            deputyUserId:               $deputyUserId,
            subRequestCatalogItemId:    $subRequestCatalogItemId,
            subtaskAssignedGroup:       $subtaskAssignedGroup,
            subtaskTitle:               $subtaskTitle,
            webhookEvent:               $webhookEvent,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'step_number'                 => $this->stepNumber,
            'name'                        => $this->name,
            'step_key'                    => $this->stepKey,
            'step_type'                   => $this->stepType->value,
            'depends_on'                  => $this->dependsOn,
            'is_visible_to_requester'     => $this->isVisibleToRequester,
            'approver_source'             => $this->approverSource?->value,
            'role_slug'                   => $this->roleSlug,
            'source_ci_field'             => $this->sourceCiField,
            'auto_approve_if_requester'   => $this->autoApproveIfRequester,
            'condition'                   => $this->condition,
            'user_id'                     => $this->userId,
            'position_id'                 => $this->positionId,
            'custom_group_id'             => $this->customGroupId,
            'ldap_group_name'             => $this->ldapGroupName,
            'deputy_user_id'              => $this->deputyUserId,
            'sub_request_catalog_item_id' => $this->subRequestCatalogItemId,
            'subtask_assigned_group'      => $this->subtaskAssignedGroup,
            'subtask_title'               => $this->subtaskTitle,
            'webhook_event'               => $this->webhookEvent,
        ];
    }

    /**
     * Validiert den Workflow-Graphen auf Zyklenfreiheit (DAG) und gültige Referenzen.
     *
     * @param list<self> $steps
     * @throws ValidationException
     */
    public static function validateDag(array $steps): void
    {
        if ($steps === []) {
            return;
        }

        $keys = [];
        foreach ($steps as $s) {
            if (isset($keys[$s->stepKey])) {
                throw new ValidationException("Doppelter Schritt-Schlüssel '{$s->stepKey}' im Workflow erkannt.");
            }
            $keys[$s->stepKey] = true;
        }

        // Prüfen, ob alle Referenzen in depends_on existieren und keine Selbst-Abhängigkeit vorliegt
        foreach ($steps as $s) {
            foreach ($s->dependsOn as $depKey) {
                if ($depKey === $s->stepKey) {
                    throw new ValidationException("Schritt '{$s->stepKey}' darf nicht von sich selbst abhängen.");
                }
                if (!isset($keys[$depKey])) {
                    throw new ValidationException("Schritt '{$s->stepKey}' verweist auf nicht existierenden Vorgänger '{$depKey}'.");
                }
            }
        }

        // Zykluserkennung via DFS
        $adj = [];
        foreach ($steps as $s) {
            $adj[$s->stepKey] = $s->dependsOn;
        }

        $visited = []; // key => 0: unvisited, 1: visiting, 2: visited
        foreach ($keys as $k => $_) {
            $visited[$k] = 0;
        }

        $hasCycle = false;
        $cycleTrace = [];

        $dfs = function (string $u, array $path) use (&$dfs, &$adj, &$visited, &$hasCycle, &$cycleTrace): void {
            if ($hasCycle) return;
            $visited[$u] = 1;
            $path[] = $u;

            foreach ($adj[$u] as $v) {
                if ($visited[$v] === 1) {
                    $hasCycle = true;
                    $path[] = $v;
                    $cycleTrace = $path;
                    return;
                }
                if ($visited[$v] === 0) {
                    $dfs($v, $path);
                }
            }
            $visited[$u] = 2;
        };

        foreach ($keys as $k => $_) {
            if ($visited[$k] === 0) {
                $dfs($k, []);
                if ($hasCycle) {
                    break;
                }
            }
        }

        if ($hasCycle) {
            $traceStr = implode(' -> ', $cycleTrace);
            throw new ValidationException("Zyklische Abhängigkeit im Workflow-Graph festgestellt: {$traceStr}");
        }
    }
}
