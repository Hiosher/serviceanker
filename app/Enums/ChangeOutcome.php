<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Ergebnis der Change-Durchführung für das Post-Implementation Review (PIR).
 */
enum ChangeOutcome: string
{
    case SUCCESSFUL             = 'successful';
    case SUCCESSFUL_WITH_ISSUES = 'successful_with_issues';
    case FAILED_ROLLED_BACK     = 'failed_rolled_back';
    case CANCELLED              = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::SUCCESSFUL             => 'Erfolgreich durchgeführt',
            self::SUCCESSFUL_WITH_ISSUES => 'Erfolgreich mit Abweichungen',
            self::FAILED_ROLLED_BACK     => 'Fehlgeschlagen (Rollback durchgeführt)',
            self::CANCELLED              => 'Vor Durchführung abgebrochen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::SUCCESSFUL             => 'badge-success',
            self::SUCCESSFUL_WITH_ISSUES => 'badge-warning',
            self::FAILED_ROLLED_BACK     => 'badge-danger',
            self::CANCELLED              => 'badge-neutral',
        };
    }
}
