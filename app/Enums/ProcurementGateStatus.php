<?php
declare(strict_types=1);

namespace App\Enums;

enum ProcurementGateStatus: string
{
    case LOCKED                   = 'locked';
    case PENDING                  = 'pending';
    case IN_PROGRESS              = 'in_progress';
    case CLARIFICATION_REQUESTED  = 'clarification_requested';
    case APPROVED                 = 'approved';
    case APPROVED_WITH_CONDITIONS = 'approved_with_conditions';
    case REJECTED                 = 'rejected';
    case SKIPPED_BY_CONDITION     = 'skipped_by_condition';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.procurement_gate_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::LOCKED                   => 'badge-neutral',
            self::PENDING                  => 'badge-info',
            self::IN_PROGRESS              => 'badge-info',
            self::CLARIFICATION_REQUESTED  => 'badge-warning',
            self::APPROVED                 => 'badge-success',
            self::APPROVED_WITH_CONDITIONS => 'badge-warning',
            self::REJECTED                 => 'badge-danger',
            self::SKIPPED_BY_CONDITION     => 'badge-neutral',
        };
    }

    public function isSatisfied(): bool
    {
        return match ($this) {
            self::APPROVED, self::APPROVED_WITH_CONDITIONS, self::SKIPPED_BY_CONDITION => true,
            default => false,
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::APPROVED, self::APPROVED_WITH_CONDITIONS, self::REJECTED, self::SKIPPED_BY_CONDITION => true,
            default => false,
        };
    }
}

