<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use App\Enums\ProcurementGateStatus;

final readonly class SubmitGateDecisionDto
{
    /**
     * @param array<string, mixed> $formData
     * @param list<int> $aiSourceAttachmentIds
     */
    public function __construct(
        public int $procurementId,
        public int $gateInstanceId,
        public int $actorUserId,
        public ProcurementGateStatus $decisionStatus,
        public array $formData = [],
        public ?string $conditionsText = null,
        public ?string $decisionComment = null,
        public bool $aiAssisted = false,
        public array $aiSourceAttachmentIds = [],
        public ?int $onBehalfOfUserId = null,
        public bool $isOverride = false,
    ) {}
}
