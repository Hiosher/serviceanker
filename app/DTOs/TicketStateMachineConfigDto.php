<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\StateMachineMode;
use App\Enums\TicketStatus;

/**
 * Konfigurations-DTO für die TicketStateMachine (F-036).
 * Kapselt den Betriebsmodus (ITIL-Regelwerk vs. Individuell), die erlaubten Übergänge
 * je Ausgangsstatus für IT-Staff und Melder sowie die Pflichtfeld-Vorgaben.
 */
final readonly class TicketStateMachineConfigDto
{
    /**
     * @param array<string, list<string>> $staffTransitions Map: fromStatusValue => list<toStatusValue>
     * @param array<string, list<string>> $requesterTransitions Map: fromStatusValue => list<toStatusValue>
     */
    public function __construct(
        public StateMachineMode $mode,
        public array $staffTransitions,
        public array $requesterTransitions,
        public bool $requireResolutionSummary = true,
        public bool $requirePendingComment = true,
        public bool $requireReopenComment = true,
    ) {}

    public function allowsStaffTransition(TicketStatus $from, TicketStatus $to): bool
    {
        if ($from === $to) {
            return false;
        }
        $allowed = $this->staffTransitions[$from->value] ?? [];
        return in_array($to->value, $allowed, true);
    }

    public function allowsRequesterTransition(TicketStatus $from, TicketStatus $to): bool
    {
        if ($from === $to) {
            return false;
        }
        $allowed = $this->requesterTransitions[$from->value] ?? [];
        return in_array($to->value, $allowed, true);
    }
}

