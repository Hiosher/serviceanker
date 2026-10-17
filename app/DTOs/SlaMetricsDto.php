<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\SlaStatus;
use App\Models\SlaProfile;
use DateTimeImmutable;

final readonly class SlaMetricsDto
{
    public function __construct(
        public SlaStatus $status,
        public ?SlaProfile $profile,
        public int $elapsedBusinessSeconds,
        public int $remainingBusinessSeconds,
        public int $targetResolutionSeconds,
        public float $consumedPercentage,
        public bool $isPaused,
        public bool $isBreached,
        public bool $isWarning,
        public ?DateTimeImmutable $firstResponseDueAt,
        public ?DateTimeImmutable $firstRespondedAt,
        public ?DateTimeImmutable $resolutionDueAt,
        public int $totalPausedBusinessSeconds,
    ) {}

    public function formattedElapsedBusinessTime(): string
    {
        return self::formatSeconds($this->elapsedBusinessSeconds);
    }

    public function formattedRemainingBusinessTime(): string
    {
        if ($this->remainingBusinessSeconds <= 0) {
            return '0 Min. (Überschritten)';
        }
        return self::formatSeconds($this->remainingBusinessSeconds);
    }

    public function formattedTotalPausedTime(): string
    {
        return self::formatSeconds($this->totalPausedBusinessSeconds);
    }

    private static function formatSeconds(int $seconds): string
    {
        $absMinutes = intdiv(max(0, $seconds), 60);
        if ($absMinutes < 60) {
            return "{$absMinutes} Min.";
        }
        $hours = intdiv($absMinutes, 60);
        $rem   = $absMinutes % 60;
        return "{$hours} Std. {$rem} Min.";
    }
}
