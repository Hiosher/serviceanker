<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class AppProcurementClarification
{
    public function __construct(
        public int $id,
        public int $procurementId,
        public int $gateInstanceId,
        public int $requestedByUserId,
        public ?int $targetUserId,
        public string $question,
        public ?DateTimeImmutable $dueAt,
        public string $status, // open, answered, cancelled
        public ?string $answer,
        public ?int $answeredByUserId,
        public ?DateTimeImmutable $answeredAt,
        public int $slaPauseMinutes,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $requestedByName = null,
        public ?string $targetName = null,
        public ?string $answeredByName = null,
        public ?string $gateTitle = null,
    ) {}

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function isAnswered(): bool
    {
        return $this->status === 'answered' || $this->answer !== null;
    }
}
