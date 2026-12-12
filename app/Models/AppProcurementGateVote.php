<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ProcurementGateStatus;
use DateTimeImmutable;

final readonly class AppProcurementGateVote
{
    /**
     * @param array<string, mixed> $formData
     * @param list<int> $aiSourceAttachmentIds
     */
    public function __construct(
        public int $id,
        public int $procurementId,
        public int $gateInstanceId,
        public int $userId,
        public ?int $onBehalfOfUserId,
        public ProcurementGateStatus $voteStatus,
        public ?string $conditionsText,
        public ?string $decisionComment,
        public array $formData,
        public bool $aiAssisted,
        public array $aiSourceAttachmentIds,
        public DateTimeImmutable $createdAt,
        public ?string $voterName = null,
        public ?string $onBehalfOfName = null,
        public bool $isOverride = false,
    ) {}

    public function isApproval(): bool
    {
        return in_array($this->voteStatus, [
            ProcurementGateStatus::APPROVED,
            ProcurementGateStatus::APPROVED_WITH_CONDITIONS,
        ], true);
    }

    public function isRejection(): bool
    {
        return $this->voteStatus === ProcurementGateStatus::REJECTED;
    }
}
