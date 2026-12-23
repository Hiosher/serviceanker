<?php
declare(strict_types=1);

namespace App\Enums;

use App\Core\Translator;

enum IrmScheduleComplianceStatus: string
{
    case UNSCHEDULED           = 'unscheduled';
    case ON_TRACK              = 'on_track';
    case DUE_SOON              = 'due_soon';
    case OVERDUE               = 'overdue';
    case ACTIVE_CAMPAIGN       = 'active_campaign';
    case AWAITING_SNAPSHOT     = 'awaiting_snapshot';
    case BLOCKED               = 'blocked';
    case PAUSED_DECOMMISSIONED = 'paused_decommissioned';

    public function label(?string $locale = null): string
    {
        return Translator::trans('enums.irm_schedule_compliance_status.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::ON_TRACK              => 'badge-success',
            self::DUE_SOON              => 'badge-warning',
            self::OVERDUE               => 'badge-danger',
            self::ACTIVE_CAMPAIGN       => 'badge-info',
            self::AWAITING_SNAPSHOT     => 'badge-warning',
            self::BLOCKED               => 'badge-danger',
            self::PAUSED_DECOMMISSIONED => 'badge-neutral',
            self::UNSCHEDULED           => 'badge-neutral',
        };
    }
}
