<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\DTOs\EnqueueMailDto;
use App\Enums\NotificationEvent;
use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketAssignedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Events\TicketTransferredEvent;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\NotificationPreferenceService;

/**
 * Observer-Listener (Meilenstein 3 / Architekturregel 7):
 * Reiht ausgehende E-Mail-Benachrichtigungen bei Ticket-Erstellung, Statuswechseln
 * und Zuweisungen asynchron in die Datenbank-Warteschlange (`mail_queue`) ein.
 *
 * WICHTIG: Baut niemals synchrone SMTP-Verbindungen während eines HTTP-Requests auf!
 */
final readonly class QueueNotificationMailListener implements EventListenerInterface
{
    public function __construct(
        private SlaRepository $slaRepository,
        private UserRepository $userRepository,
        private ?NotificationPreferenceService $notificationPreferenceService = null,
    ) {}

    public function handle(object $event): void
    {
        if ($event instanceof TicketAssignedEvent) {
            $this->queueTicketAssignedMail($event);
            return;
        }

        if ($event instanceof TicketCreatedEvent) {
            $this->queueTicketCreatedMail($event);
            return;
        }

        if ($event instanceof TicketStatusChangedEvent) {
            $this->queueStatusChangedMail($event);
            return;
        }

        if ($event instanceof TicketTransferredEvent) {
            $this->queueTicketTransferredMail($event);
            return;
        }
    }

    private function queueTicketAssignedMail(TicketAssignedEvent $event): void
    {
        $ticket = $event->ticket;
        $agent  = $event->assignedAgent;
        if (!$agent->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($agent->id, NotificationEvent::TICKET_ASSIGNED)) {
            return;
        }

        $subject = sprintf('[%s] Zuweisung an Sie: %s', $ticket->ticketNumber, $ticket->title);
        $body    = implode("\n", [
            "Hallo {$agent->fullName()},",
            "",
            "Ihnen wurde ein Vorgang zur Bearbeitung zugewiesen:",
            "",
            "Ticket-Nummer: {$ticket->ticketNumber}",
            "Betreff:       {$ticket->title}",
            "Prozesstyp:    {$ticket->type->label()}",
            "Priorität:     {$ticket->priority->label()}",
            "Status:        {$ticket->status->label()}",
            "Kategorie:     {$ticket->category}",
            "",
            "Bitte öffnen Sie ServiceAnker, um den Vorgang zu bearbeiten.",
            "",
            "-- ",
            "ServiceAnker IT Service Desk",
        ]);

        $messageId = sprintf('<ticket-%d-assigned-%s@serviceanker.local>', $ticket->id, $event->occurredAt->format('U'));
        $inReplyTo = $ticket->externalMessageId ?? sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        $ticket->id,
            recipientEmail:  $agent->email,
            recipientName:   $agent->fullName(),
            subject:         $subject,
            bodyText:        $body,
            eventName:       'ticket.assigned',
            messageIdHeader: $messageId,
            inReplyToHeader: $inReplyTo,
        ), $event->occurredAt);
    }

    private function queueTicketCreatedMail(TicketCreatedEvent $event): void
    {
        $ticket    = $event->ticket;
        $requester = $this->userRepository->findById($ticket->requesterId);
        if ($requester === null || !$requester->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::TICKET_CREATED)) {
            return;
        }

        $subject = sprintf('[%s] Eingangsbestätigung: %s', $ticket->ticketNumber, $ticket->title);
        $body    = implode("\n", [
            "Hallo {$requester->fullName()},",
            "",
            "vielen Dank für Ihre Meldung. Ihr Vorgang wurde im ServiceAnker ITSM-System registriert:",
            "",
            "Ticket-Nummer: {$ticket->ticketNumber}",
            "Prozesstyp:    {$ticket->type->label()}",
            "Kategorie:     {$ticket->category}",
            "Priorität:     {$ticket->priority->label()}",
            "Status:        {$ticket->status->label()}",
            "",
            "Sie können auf diese E-Mail antworten (bitte das Tag [{$ticket->ticketNumber}] im Betreff belassen),",
            "um weitere Informationen direkt zum Vorgang hinzuzufügen.",
            "",
            "-- ",
            "ServiceAnker IT Service Desk",
        ]);

        $messageId = sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        $ticket->id,
            recipientEmail:  $requester->email,
            recipientName:   $requester->fullName(),
            subject:         $subject,
            bodyText:        $body,
            eventName:       'ticket.created',
            messageIdHeader: $messageId,
            inReplyToHeader: $ticket->externalMessageId,
        ), $event->occurredAt);
    }

    private function queueStatusChangedMail(TicketStatusChangedEvent $event): void
    {
        $ticket    = $event->ticket;
        $requester = $this->userRepository->findById($ticket->requesterId);
        if ($requester === null || !$requester->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::TICKET_STATUS_CHANGED)) {
            return;
        }

        $subject = sprintf(
            '[%s] Status-Update (%s): %s',
            $ticket->ticketNumber,
            $event->newStatus->label(),
            $ticket->title
        );

        $lines = [
            "Hallo {$requester->fullName()},",
            "",
            "der Status Ihres Tickets {$ticket->ticketNumber} hat sich geändert:",
            "",
            "Vorheriger Status: {$event->previousStatus->label()}",
            "Neuer Status:      {$event->newStatus->label()}",
        ];

        if ($event->newStatus->pausesSla()) {
            $lines[] = "SLA-Hinweis:       ⏸ Die SLA-Bearbeitungszeit pausiert, bis Ihre Rückmeldung vorliegt.";
        }

        if ($event->comment !== null && trim($event->comment) !== '') {
            $lines[] = "";
            $lines[] = "Mitteilung des Service Desks:";
            $lines[] = trim($event->comment);
        }

        if ($ticket->resolutionSummary !== null && trim($ticket->resolutionSummary) !== '' && !$event->newStatus->isOpen()) {
            $lines[] = "";
            $lines[] = "Dokumentierte Lösung:";
            $lines[] = trim($ticket->resolutionSummary);
        }

        $lines[] = "";
        $lines[] = "-- ";
        $lines[] = "ServiceAnker IT Service Desk";

        $messageId = sprintf(
            '<ticket-%d-status-%s-%d@serviceanker.local>',
            $ticket->id,
            $event->newStatus->value,
            $ticket->version
        );
        $inReplyTo = $ticket->externalMessageId ?? sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        $ticket->id,
            recipientEmail:  $requester->email,
            recipientName:   $requester->fullName(),
            subject:         $subject,
            bodyText:        implode("\n", $lines),
            eventName:       'ticket.status_changed',
            messageIdHeader: $messageId,
            inReplyToHeader: $inReplyTo,
        ), $event->occurredAt);
    }

    private function queueTicketTransferredMail(TicketTransferredEvent $event): void
    {
        $ticket       = $event->ticket;
        $targetCenter = $event->targetServiceCenter;
        $sourceCenter = $event->sourceServiceCenter;

        $recipientEmail = $targetCenter->contactEmail;
        if ($recipientEmail === null || trim($recipientEmail) === '') {
            return;
        }

        $subject = sprintf('[%s] Vorgangsübernahme an Service-Center %s: %s', $ticket->ticketNumber, $targetCenter->name, $ticket->title);
        $lines = [
            "Hallo Team {$targetCenter->name},",
            "",
            "an Ihr Service-Center wurde ein Ticket aus dem Service-Center '{$sourceCenter->name}' übertragen:",
            "",
            "Ticket-Nummer: {$ticket->ticketNumber}",
            "Betreff:       {$ticket->title}",
            "Priorität:     {$ticket->priority->label()}",
            "Aktueller Status: {$ticket->status->label()}",
            "Übergabenotiz: {$event->transferReason}",
            "",
            "Bitte prüfen Sie den Vorgang in Ihrer Queue.",
            "",
            "-- ",
            "ServiceAnker ITSM & Enterprise Service Management",
        ];

        $messageId = sprintf('<ticket-%d-transferred-%s@serviceanker.local>', $ticket->id, $event->occurredAt->format('U'));
        $inReplyTo = $ticket->externalMessageId ?? sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        $ticket->id,
            recipientEmail:  $recipientEmail,
            recipientName:   $targetCenter->name,
            subject:         $subject,
            bodyText:        implode("\n", $lines),
            eventName:       'ticket.transferred',
            messageIdHeader: $messageId,
            inReplyToHeader: $inReplyTo,
        ), $event->occurredAt);
    }
}

