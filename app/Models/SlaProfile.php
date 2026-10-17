<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\Priority;
use DateTimeImmutable;

final readonly class SlaProfile
{
    /**
     * @param list<int> $businessDays ISO-8601 Wochentage (1 = Montag bis 7 = Sonntag)
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public Priority $priority,
        public int $responseTimeMinutes,
        public int $resolutionTimeMinutes,
        public int $warningThresholdPercent,
        public string $timezone,
        public string $calendarCode,
        public bool $is24x7,
        public array $businessDays,
        public string $workStartTime,
        public string $workEndTime,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function formattedResponseTarget(): string
    {
        return self::formatMinutes($this->responseTimeMinutes);
    }

    public function formattedResolutionTarget(): string
    {
        return self::formatMinutes($this->resolutionTimeMinutes);
    }

    public function serviceHoursSummary(): string
    {
        if ($this->is24x7) {
            return '24/7 (Rund um die Uhr inkl. Feiertage)';
        }

        $start = substr($this->workStartTime, 0, 5);
        $end   = substr($this->workEndTime, 0, 5);
        return "Mo–Fr {$start}–{$end} Uhr ({$this->timezone})";
    }

    private static function formatMinutes(int $minutes): string
    {
        if ($minutes < 60) {
            return "{$minutes} Min.";
        }
        $hours = intdiv($minutes, 60);
        $rem   = $minutes % 60;
        return $rem > 0 ? "{$hours} Std. {$rem} Min." : "{$hours} Netto-Std.";
    }
}
