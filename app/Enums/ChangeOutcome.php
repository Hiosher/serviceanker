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

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.change_outcome.label.' . $this->value, [], $locale);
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
