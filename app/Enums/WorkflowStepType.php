<?php
declare(strict_types=1);

namespace App\Enums;

enum WorkflowStepType: string
{
    case APPROVAL = 'approval';
    case SUB_REQUEST = 'sub_request';
    case SUBTASK = 'subtask';
    case WEBHOOK = 'webhook';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.workflow_step_type.label.' . $this->value, [], $locale);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::APPROVAL => 'badge-warning',
            self::SUB_REQUEST => 'badge-primary',
            self::SUBTASK => 'badge-neutral',
            self::WEBHOOK => 'badge-info',
        };
    }

    public function iconName(): string
    {
        return match ($this) {
            self::APPROVAL => 'check-circle',
            self::SUB_REQUEST => 'ticket',
            self::SUBTASK => 'check-square',
            self::WEBHOOK => 'terminal',
        };
    }
}
