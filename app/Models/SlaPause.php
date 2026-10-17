<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketStatus;
use DateTimeImmutable;

final readonly class SlaPause
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public TicketStatus $pauseStatus,
        public ?string $reason,
        public DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $endedAt,
        public int $netPausedSeconds,
        public ?int $createdByUserId,
        public ?string $createdByUserName = null,
    ) {}

    public function isActive(): bool
    {
        return $this->endedAt === null;
    }

    public function formattedNetDuration(): string
    {
        $minutes = intdiv($this->netPausedSeconds, 60);
        if ($minutes < 60) {
            return "{$minutes} Min. ({$this->netPausedSeconds} Sek.)";
        }
        $hours = intdiv($minutes, 60);
        $rem   = $minutes % 60;
        return "{$hours} Std. {$rem} Min.";
    }
}
