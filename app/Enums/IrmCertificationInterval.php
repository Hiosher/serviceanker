<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;
use DateTimeImmutable;

enum IrmCertificationInterval: string
{
    case NONE        = 'none';
    case QUARTERLY   = 'quarterly';
    case SEMI_ANNUAL = 'semi_annual';
    case ANNUAL      = 'annual';

    public function months(): int
    {
        return match ($this) {
            self::NONE        => 0,
            self::QUARTERLY   => 3,
            self::SEMI_ANNUAL => 6,
            self::ANNUAL      => 12,
        };
    }

    public function isScheduled(): bool
    {
        return $this !== self::NONE;
    }

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.irm_certification_interval.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::NONE        => 'badge-neutral',
            self::QUARTERLY   => 'badge-warning',
            self::SEMI_ANNUAL => 'badge-info',
            self::ANNUAL      => 'badge-success',
        };
    }

    /**
     * Addiert das Kalender-Intervall mit sauberem Monatsend-Clamping (z. B. 31.01. + 3M -> 30.04.),
     * damit feste Audit-Stichtage niemals in den Folgemonat überlaufen.
     */
    public function addToDate(DateTimeImmutable $anchor): DateTimeImmutable
    {
        return $this->addStepsToDate($anchor, 1);
    }

    /**
     * Addiert N feste Intervall-Schritte ab dem ursprünglichen Ankerdatum, sodass bei
     * Monatsend-Daten kein kumulativer Tagesverlust entsteht (z. B. 31.01. + 2×3M -> 31.07.).
     */
    public function addStepsToDate(DateTimeImmutable $anchor, int $steps): DateTimeImmutable
    {
        $months = $this->months() * max(0, $steps);
        if ($months <= 0) {
            return $anchor;
        }

        $year  = (int) $anchor->format('Y');
        $month = (int) $anchor->format('n');
        $day   = (int) $anchor->format('j');

        $totalMonths = ($year * 12) + ($month - 1) + $months;
        $targetYear  = intdiv($totalMonths, 12);
        $targetMonth = ($totalMonths % 12) + 1;

        $firstOfTarget = $anchor->setDate($targetYear, $targetMonth, 1);
        $daysInTarget  = (int) $firstOfTarget->format('t');
        $targetDay     = min($day, $daysInTarget);

        return $anchor->setDate($targetYear, $targetMonth, $targetDay);
    }
}
