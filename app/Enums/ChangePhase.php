<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Lebenszyklus-Phase eines eigenständigen Change Requests (RfC, F-018 / F-071).
 * Dient als alleinige Single Source of Truth für den Change-Status.
 */
enum ChangePhase: string
{
    case DRAFT        = 'draft';
    case SUBMITTED    = 'submitted';
    case CAB_REVIEW   = 'cab_review';
    case SCHEDULED    = 'scheduled';
    case IMPLEMENTING = 'implementing';
    case PIR_REVIEW   = 'pir_review';
    case COMPLETED    = 'completed';
    case REJECTED     = 'rejected';
    case CANCELLED    = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT        => 'Entwurf',
            self::SUBMITTED    => 'Eingereicht',
            self::CAB_REVIEW   => 'In Freigabeprüfung',
            self::SCHEDULED    => 'Eingeplant',
            self::IMPLEMENTING => 'In Durchführung',
            self::PIR_REVIEW   => 'Nachprüfung (PIR)',
            self::COMPLETED    => 'Abgeschlossen',
            self::REJECTED     => 'Abgelehnt',
            self::CANCELLED    => 'Abgebrochen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT        => 'badge-neutral',
            self::SUBMITTED    => 'badge-neutral',
            self::CAB_REVIEW   => 'badge-warning',
            self::SCHEDULED    => 'badge-info',
            self::IMPLEMENTING => 'badge-primary',
            self::PIR_REVIEW   => 'badge-warning',
            self::COMPLETED    => 'badge-success',
            self::REJECTED     => 'badge-danger',
            self::CANCELLED    => 'badge-neutral',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::COMPLETED,
            self::REJECTED,
            self::CANCELLED,
        ], true);
    }

    public function isActiveForConflict(): bool
    {
        return in_array($this, [
            self::SUBMITTED,
            self::CAB_REVIEW,
            self::SCHEDULED,
            self::IMPLEMENTING,
        ], true);
    }
}
