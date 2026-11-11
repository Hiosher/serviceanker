<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class SaveProcurementBlueprintDto
{
    /**
     * @param list<array<string, mixed>> $intakeFormSchema
     * @param list<array<string, mixed>> $stagesDefinition
     * @param array<string, mixed> $pdfConfig
     * @param list<string> $completionRecipients
     * @param list<array<string, mixed>> $governanceFormSchema
     * @param list<string> $notificationRecipients
     * @param list<int> $allowedServiceCenterIds
     * @param list<array<string, mixed>> $escalationConfig
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public string $slug,
        public ?string $description,
        public string $icon,
        public array $intakeFormSchema,
        public array $stagesDefinition,
        public array $pdfConfig,
        public ?int $defaultServiceCenterId,
        public bool $isActive,
        public array $completionRecipients = [],
        public string $defaultCiType = 'software',
        public array $governanceFormSchema = [],
        public array $notificationRecipients = [],
        public array $allowedServiceCenterIds = [],
        public ?int $targetCompletionDays = null,
        public ?int $slaProfileId = null,
        public array $escalationConfig = [],
    ) {}
}
