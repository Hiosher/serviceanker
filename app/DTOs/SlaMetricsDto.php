<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Core\Translator;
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

    public function formattedElapsedBusinessTime(?string $locale = null): string
    {
        return self::formatSeconds($this->elapsedBusinessSeconds, $locale);
    }

    public function formattedRemainingBusinessTime(?string $locale = null): string
    {
        if ($this->remainingBusinessSeconds <= 0) {
            return Translator::trans('tickets.sla_duration.exceeded', [], $locale);
        }
        return self::formatSeconds($this->remainingBusinessSeconds, $locale);
    }

    public function formattedTotalPausedTime(?string $locale = null): string
    {
        return self::formatSeconds($this->totalPausedBusinessSeconds, $locale);
    }

    private static function formatSeconds(int $seconds, ?string $locale = null): string
    {
        $absMinutes = intdiv(max(0, $seconds), 60);
        if ($absMinutes < 60) {
            return Translator::trans('tickets.sla_duration.minutes', ['minutes' => $absMinutes], $locale);
        }
        $hours = intdiv($absMinutes, 60);
        $rem   = $absMinutes % 60;
        return Translator::trans('tickets.sla_duration.hours_minutes', ['hours' => $hours, 'minutes' => $rem], $locale);
    }
}
