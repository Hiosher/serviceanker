<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class AppProcurementBlueprint
{
    /**
     * @param list<array<string, mixed>> $intakeFormSchema
     * @param list<array<string, mixed>> $stagesDefinition
     * @param array<string, mixed> $pdfConfig
     * @param list<array<string, mixed>> $governanceFormSchema
     * @param list<string> $notificationRecipients
     * @param list<int> $allowedServiceCenterIds
     * @param list<array<string, mixed>> $escalationConfig
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public ?string $description,
        public string $icon,
        public array $intakeFormSchema,
        public array $stagesDefinition,
        public array $pdfConfig,
        public ?int $defaultServiceCenterId,
        public bool $isActive,
        public ?int $createdByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $serviceCenterName = null,
        public string $defaultCiType = 'software',
        public array $governanceFormSchema = [],
        public array $notificationRecipients = [],
        public array $allowedServiceCenterIds = [],
        public ?int $targetCompletionDays = null,
        public ?int $slaProfileId = null,
        public array $escalationConfig = [],
    ) {}

    public function isServiceCenterAllowed(int $serviceCenterId): bool
    {
        if ($this->allowedServiceCenterIds === []) {
            return true;
        }
        return in_array($serviceCenterId, $this->allowedServiceCenterIds, true);
    }

    public function getStageCount(): int
    {
        return count($this->stagesDefinition);
    }

    public function getGateCount(): int
    {
        $total = 0;
        foreach ($this->stagesDefinition as $stage) {
            if (isset($stage['gates']) && is_array($stage['gates'])) {
                $total += count($stage['gates']);
            }
        }
        return $total;
    }
}

