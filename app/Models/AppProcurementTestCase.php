<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ProcurementTestStatus;
use DateTimeImmutable;

final readonly class AppProcurementTestCase
{
    /**
     * @param list<AppProcurementAttachment> $screenshots
     */
    public function __construct(
        public int $id,
        public int $procurementId,
        public int $gateInstanceId,
        public int $sortOrder,
        public string $testCaseTitle,
        public ?string $expectedBehavior,
        public ProcurementTestStatus $testStatus,
        public ?string $actualResult,
        public ?int $executedByUserId,
        public ?DateTimeImmutable $executedAt,
        public int $createdByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $executedByName = null,
        public ?string $createdByName = null,
        public array $screenshots = [],
    ) {}

    public function isPassing(): bool
    {
        return $this->testStatus->isPassing();
    }

    public function isBlocking(): bool
    {
        return $this->testStatus->isBlocking();
    }

    public function hasScreenshots(): bool
    {
        return count($this->screenshots) > 0;
    }
}
