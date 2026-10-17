<?php
declare(strict_types=1);

namespace App\Services;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\InvalidStateTransitionException;

/**
 * Rollenbasierte ITIL v4 State Machine für Ticket-Statusübergänge (Meilenstein 2).
 * Prüft erlaubte Statuswechsel pro Benutzerrolle sowie zwingende Pflichtfelder
 * (z.B. Lösungstext bei Lösung/Schließung, Rückfragegrund bei Pending-Status).
 */
final readonly class TicketStateMachine
{
    private const MIN_RESOLUTION_SUMMARY_LENGTH = 10;

    /**
     * Gibt alle aus dem aktuellen Status für die übergebene Rolle erlaubten Ziel-Status zurück.
     *
     * @return list<TicketStatus>
     */
    public function allowedNextStatuses(TicketStatus $current, UserRole $role): array
    {
        if ($role->isReadOnly() || $role === UserRole::APPROVER) {
            return [];
        }

        if ($role === UserRole::REQUESTER) {
            return match ($current) {
                TicketStatus::PENDING_CUSTOMER => [TicketStatus::IN_PROGRESS],
                TicketStatus::RESOLVED         => [TicketStatus::CLOSED, TicketStatus::IN_PROGRESS],
                default                        => [],
            };
        }

        // IT-Staff (Agent, Teamlead, Admin)
        return match ($current) {
            TicketStatus::NEW => [
                TicketStatus::ASSIGNED,
                TicketStatus::IN_PROGRESS,
                TicketStatus::RESOLVED,
            ],
            TicketStatus::ASSIGNED => [
                TicketStatus::IN_PROGRESS,
                TicketStatus::PENDING_CUSTOMER,
                TicketStatus::PENDING_VENDOR,
                TicketStatus::RESOLVED,
            ],
            TicketStatus::IN_PROGRESS => [
                TicketStatus::ASSIGNED,
                TicketStatus::PENDING_CUSTOMER,
                TicketStatus::PENDING_VENDOR,
                TicketStatus::RESOLVED,
            ],
            TicketStatus::PENDING_CUSTOMER => [
                TicketStatus::IN_PROGRESS,
                TicketStatus::RESOLVED,
                TicketStatus::CLOSED,
            ],
            TicketStatus::PENDING_VENDOR => [
                TicketStatus::IN_PROGRESS,
                TicketStatus::RESOLVED,
            ],
            TicketStatus::RESOLVED => [
                TicketStatus::CLOSED,
                TicketStatus::IN_PROGRESS,
            ],
            TicketStatus::CLOSED => [],
        };
    }

    public function canTransition(TicketStatus $from, TicketStatus $to, UserRole $role): bool
    {
        if ($from === $to) {
            return false;
        }

        return in_array($to, $this->allowedNextStatuses($from, $role), true);
    }

    /**
     * Validiert sowohl den Statusübergang für die Rolle als auch alle ITIL-Pflichtfelder.
     *
     * @throws InvalidStateTransitionException
     */
    public function assertTransitionAllowed(
        TicketStatus $from,
        TicketStatus $to,
        UserRole $role,
        ?string $resolutionSummary = null,
        ?string $comment = null,
        ?string $existingResolutionSummary = null,
    ): void {
        if ($from === $to) {
            throw new InvalidStateTransitionException(
                "Das Ticket befindet sich bereits im Status '{$from->label()}'."
            );
        }

        if ($role->isReadOnly()) {
            throw new InvalidStateTransitionException(
                'Die Rolle Revisor ist schreibgeschützt und darf keine Statusübergänge durchführen.'
            );
        }

        if (!$this->canTransition($from, $to, $role)) {
            throw new InvalidStateTransitionException(
                sprintf(
                    "Statusübergang von '%s' nach '%s' ist für die Rolle '%s' nach ITIL-Regelwerk nicht erlaubt.",
                    $from->label(),
                    $to->label(),
                    $role->label()
                )
            );
        }

        $effectiveResolution = trim((string) ($resolutionSummary !== null && trim($resolutionSummary) !== ''
            ? $resolutionSummary
            : $existingResolutionSummary));

        $length = function_exists('mb_strlen') ? mb_strlen($effectiveResolution) : strlen($effectiveResolution);
        if ($to->requiresResolutionSummary() && $length < self::MIN_RESOLUTION_SUMMARY_LENGTH) {
            throw new InvalidStateTransitionException(
                sprintf(
                    "Pflichtfeld fehlt: Für den Status '%s' muss ein aussagekräftiger Lösungstext (mindestens %d Zeichen) angegeben werden.",
                    $to->label(),
                    self::MIN_RESOLUTION_SUMMARY_LENGTH
                )
            );
        }

        $cleanComment = trim((string) $comment);

        if ($to->pausesSla() && $cleanComment === '') {
            throw new InvalidStateTransitionException(
                sprintf(
                    "Pflichtfeld fehlt: Beim Wechsel in den SLA-Pausenstatus '%s' muss eine Rückfrage bzw. Begründung als Kommentar hinterlegt werden.",
                    $to->label()
                )
            );
        }

        if ($from === TicketStatus::RESOLVED && $to === TicketStatus::IN_PROGRESS && $cleanComment === '') {
            throw new InvalidStateTransitionException(
                'Pflichtfeld fehlt: Beim Wiedereröffnen eines gelösten Tickets muss eine Begründung als Kommentar angegeben werden.'
            );
        }
    }
}
