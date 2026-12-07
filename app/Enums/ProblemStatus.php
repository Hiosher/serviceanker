<?php
declare(strict_types=1);

namespace App\Enums;

enum ProblemStatus: string
{
    case DRAFT                = 'draft';
    case UNDER_INVESTIGATION  = 'under_investigation';
    case WORKAROUND_FOUND     = 'workaround_found';
    case KNOWN_ERROR          = 'known_error';
    case RESOLVED             = 'resolved';
    case CLOSED               = 'closed';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.problem_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT               => 'badge-status-new',
            self::UNDER_INVESTIGATION => 'badge-status-progress',
            self::WORKAROUND_FOUND    => 'badge-warning',
            self::KNOWN_ERROR         => 'badge-info',
            self::RESOLVED            => 'badge-success',
            self::CLOSED              => 'badge-status-closed',
        };
    }

    public function isClosed(): bool
    {
        return $this === self::RESOLVED || $this === self::CLOSED;
    }

    public function isOpen(): bool
    {
        return !$this->isClosed();
    }
}
