<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class InsertAdhocGateDto
{
    /**
     * @param list<array<string, mixed>> $formSchema
     */
    public function __construct(
        public int $procurementId,
        public int $actorUserId,
        public string $gateTitle,
        public string $stageKey = 'stage_adhoc',
        public ?string $insertAfterGateKey = null,
        public string $assigneeType = 'role',
        public string $assigneeValue = 'agent',
        public int $requiredApprovalsCount = 1,
        public ?int $slaTargetMinutes = null,
        public array $formSchema = [],
        public string $reason = '',
    ) {}
}
