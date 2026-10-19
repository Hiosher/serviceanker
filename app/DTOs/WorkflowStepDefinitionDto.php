<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\WorkflowApproverSource;

final readonly class WorkflowStepDefinitionDto
{
    /**
     * @param array{field: string, operator: string, value: mixed}|null $condition
     */
    public function __construct(
        public int $stepNumber,
        public string $name,
        public WorkflowApproverSource $approverSource,
        public ?string $roleSlug = null,
        public ?string $sourceCiField = null,
        public bool $autoApproveIfRequester = false,
        public ?array $condition = null,
        public ?int $userId = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $stepNumber = (int) ($data['step_number'] ?? $data['stepNumber'] ?? 1);
        $name = (string) ($data['name'] ?? $data['title'] ?? "Schritt {$stepNumber}");
        $rawSource = (string) ($data['approver_source'] ?? $data['approverSource'] ?? 'role');
        $approverSource = WorkflowApproverSource::tryFrom($rawSource) ?? WorkflowApproverSource::ROLE;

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

        return new self(
            stepNumber:             $stepNumber,
            name:                   $name,
            approverSource:         $approverSource,
            roleSlug:               $roleSlug,
            sourceCiField:          $sourceCiField,
            autoApproveIfRequester: $autoApprove,
            condition:              $condition,
            userId:                 $userId,
        );
    }

    /**
     * @return array{
     *     step_number: int,
     *     name: string,
     *     approver_source: string,
     *     role_slug: ?string,
     *     source_ci_field: ?string,
     *     auto_approve_if_requester: bool,
     *     condition: ?array{field: string, operator: string, value: mixed},
     *     user_id: ?int
     * }
     */
    public function toArray(): array
    {
        return [
            'step_number'               => $this->stepNumber,
            'name'                      => $this->name,
            'approver_source'           => $this->approverSource->value,
            'role_slug'                 => $this->roleSlug,
            'source_ci_field'           => $this->sourceCiField,
            'auto_approve_if_requester' => $this->autoApproveIfRequester,
            'condition'                 => $this->condition,
            'user_id'                   => $this->userId,
        ];
    }
}
