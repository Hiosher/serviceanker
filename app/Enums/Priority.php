<?php
declare(strict_types=1);

namespace App\Enums;

enum Priority: string
{
    case P1_CRITICAL = 'p1_critical';
    case P2_HIGH     = 'p2_high';
    case P3_MEDIUM   = 'p3_medium';
    case P4_LOW      = 'p4_low';

    public function label(): string
    {
        return match ($this) {
            self::P1_CRITICAL => 'P1 – Kritisch',
            self::P2_HIGH     => 'P2 – Hoch',
            self::P3_MEDIUM   => 'P3 – Mittel',
            self::P4_LOW      => 'P4 – Niedrig',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::P1_CRITICAL => 'badge-danger',
            self::P2_HIGH     => 'badge-warning',
            self::P3_MEDIUM   => 'badge-permission',
            self::P4_LOW      => 'badge',
        };
    }

    public static function fromImpactAndUrgency(Impact $impact, Urgency $urgency): self
    {
        $score = $impact->weight() + $urgency->weight();

        return match (true) {
            $score >= 7 => self::P1_CRITICAL,
            $score >= 5 => self::P2_HIGH,
            $score >= 3 => self::P3_MEDIUM,
            default     => self::P4_LOW,
        };
    }
}
