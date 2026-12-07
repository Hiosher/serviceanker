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

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.state_machine_mode.label.' . $this->value, [], $locale);
    }

    public function isCustom(): bool
    {
        return $this === self::CUSTOM;
    }
}

