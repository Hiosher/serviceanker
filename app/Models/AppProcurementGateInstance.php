<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ProcurementGateStatus;
use DateTimeImmutable;

final readonly class AppProcurementGateInstance
{
    /**
     * @param list<string> $dependsOnGateKeys
     * @param list<array<string, mixed>> $formSchema
     * @param array<string, mixed> $formData
     * @param list<int> $aiSourceAttachmentIds
     */
    public function __construct(
        public int $id,
        public int $procurementId,
        public string $stageKey,
        public string $stageTitle,
        public int $stageOrder,
        public string $gateKey,
        public string $gateTitle,
        public int $gateOrder,
        public array $dependsOnGateKeys,
        public string $assigneeType,
        public string $assigneeValue,
        public ProcurementGateStatus $status,
        public array $formSchema,
        public array $formData,
        public ?string $conditionsText,
        public ?string $decisionComment,
        public bool $aiAssisted,
        public array $aiSourceAttachmentIds,
        public ?int $decidedByUserId,
        public ?int $onBehalfOfUserId,
        public ?DateTimeImmutable $activatedAt,
        public ?DateTimeImmutable $decidedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public int $requiredApprovalsCount = 1,
        public int $approvalsReceivedCount = 0,
        public ?int $slaTargetMinutes = null,
        public ?DateTimeImmutable $slaDueAt = null,
        public ?int $targetDurationDays = null,
        public int $netProcessingMinutes = 0,
        public int $slaPauseMinutes = 0,
        public int $escalationLevel = 0,
        public ?DateTimeImmutable $lastEscalatedAt = null,
        public bool $isAdhoc = false,
        public int $reopenedCount = 0,
        public ?DateTimeImmutable $reopenedAt = null,
        public ?int $reopenedByUserId = null,
        public ?string $decidedByName = null,
        public ?string $onBehalfOfName = null,
        public ?string $reopenedByName = null,
        public bool $isOverride = false,
    ) {}

    public function isActionable(): bool
    {
        return in_array($this->status, [
            ProcurementGateStatus::PENDING,
            ProcurementGateStatus::IN_PROGRESS,
            ProcurementGateStatus::CLARIFICATION_REQUESTED,
        ], true);
    }

    public function isQuorumSatisfied(): bool
    {
        return $this->approvalsReceivedCount >= $this->requiredApprovalsCount;
    }

    public function isDecided(): bool
    {
        return in_array($this->status, [
            ProcurementGateStatus::APPROVED,
            ProcurementGateStatus::APPROVED_WITH_CONDITIONS,
            ProcurementGateStatus::REJECTED,
        ], true);
    }

    public function isReopened(): bool
    {
        return $this->reopenedCount > 0;
    }
}
