<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use App\Enums\ProcurementSlaStatus;
use DateTimeImmutable;

final readonly class ProcurementSlaMetricsDto
{
    public function __construct(
        public ProcurementSlaStatus $status,
        public ?int $targetMinutes,
        public ?int $targetDays,
        public int $netElapsedMinutes,
        public ?int $remainingMinutes,
        public float $consumedPercentage,
        public int $ownOverdueMinutes,
        public int $aggregatedOtherOverdueMinutes,
        public int $totalApplicantWaitMinutes,
        public bool $isPaused,
        public ?string $pauseReason,
        public ?DateTimeImmutable $dueAt = null,
        public ?int $escalationLevel = 0,
    ) {}

    public function ownOverdueDays(): float
    {
        return round($this->ownOverdueMinutes / (8 * 60), 1); // 8-hour workday standard
    }

    public function aggregatedOtherOverdueDays(): float
    {
        return round($this->aggregatedOtherOverdueMinutes / (8 * 60), 1);
    }

    public function totalOverdueDays(): float
    {
        return round(($this->ownOverdueMinutes + $this->aggregatedOtherOverdueMinutes) / (8 * 60), 1);
    }

    public function applicantWaitDays(): float
    {
        return round($this->totalApplicantWaitMinutes / (8 * 60), 1);
    }

    public function formattedElapsed(): string
    {
        $days = (int) floor($this->netElapsedMinutes / (8 * 60));
        $hours = (int) floor(($this->netElapsedMinutes % (8 * 60)) / 60);
        if ($days > 0) {
            return "{$days}d {$hours}h";
        }
        return "{$hours}h " . ($this->netElapsedMinutes % 60) . 'm';
    }

    public function formattedRemaining(): string
    {
        if ($this->remainingMinutes === null) {
            return '–';
        }
        if ($this->remainingMinutes <= 0) {
            $overdue = abs($this->remainingMinutes);
            $days = (int) floor($overdue / (8 * 60));
            $hours = (int) floor(($overdue % (8 * 60)) / 60);
            return "+{$days}d {$hours}h überfällig";
        }
        $days = (int) floor($this->remainingMinutes / (8 * 60));
        $hours = (int) floor(($this->remainingMinutes % (8 * 60)) / 60);
        if ($days > 0) {
            return "{$days}d {$hours}h verbleibend";
        }
        return "{$hours}h verbleibend";
    }
}
