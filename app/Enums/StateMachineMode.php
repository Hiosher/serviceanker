<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Betriebsmodus der TicketStateMachine (F-036).
 */
enum StateMachineMode: string
{
    case ITIL   = 'itil';
    case CUSTOM = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::ITIL   => 'Striktes ITIL-v4-Regelwerk (Standard)',
            self::CUSTOM => 'Individuell steuerbare Statusübergänge (Praxis / Flexibel)',
        };
    }

    public function isCustom(): bool
    {
        return $this === self::CUSTOM;
    }
}

