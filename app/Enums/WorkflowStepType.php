<?php
declare(strict_types=1);

namespace App\Enums;

enum WorkflowStepType: string
{
    case APPROVAL = 'approval';
    case SUB_REQUEST = 'sub_request';
    case SUBTASK = 'subtask';
    case WEBHOOK = 'webhook';

    public function label(): string
    {
        return match ($this) {
            self::APPROVAL => 'Genehmigung',
            self::SUB_REQUEST => 'Unterauftrag (Child-Ticket)',
            self::SUBTASK => 'Teilaufgabe (Checkliste)',
            self::WEBHOOK => 'Automatisierte Aktion (Webhook)',
        };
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
