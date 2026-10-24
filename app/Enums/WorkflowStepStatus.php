<?php
declare(strict_types=1);

namespace App\Enums;

enum WorkflowStepStatus: string
{
    case WAITING = 'waiting';
    case IN_PROGRESS = 'in_progress';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case ABORTED = 'aborted';
    case SKIPPED = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::WAITING => 'Wartend',
            self::IN_PROGRESS => 'In Bearbeitung',
            self::COMPLETED => 'Abgeschlossen',
            self::FAILED => 'Fehlgeschlagen / Abgelehnt',
            self::ABORTED => 'Abgebrochen',
            self::SKIPPED => 'Übersprungen',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::WAITING => 'badge-neutral',
            self::IN_PROGRESS => 'badge-primary',
            self::COMPLETED => 'badge-success',
            self::FAILED => 'badge-danger',
            self::ABORTED => 'badge-danger',
            self::SKIPPED => 'badge-neutral',
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::COMPLETED, self::FAILED, self::ABORTED, self::SKIPPED => true,
            self::WAITING, self::IN_PROGRESS => false,
        };
    }

    public function isSuccessful(): bool
    {
        return $this === self::COMPLETED || $this === self::SKIPPED;
    }
}
