<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\Enums\TicketStatus;
use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketStatusChangedEvent;
use App\Services\CsatService;

/**
 * Event-Listener für den Customer Satisfaction (CSAT) Feedback-Loop (F-008).
 * Prüft beim Lösen oder Schließen eines Vorgangs die CSAT-Kaskade
 * und reiht bei Freigabe eine Einladung in die E-Mail-Warteschlange ein.
 */
final readonly class QueueCsatFeedbackListener implements EventListenerInterface
{
    public function __construct(
        private CsatService $csatService,
    ) {}

    public function handle(object $event): void
    {
        if (!$event instanceof TicketStatusChangedEvent) {
            return;
        }

        // Feedback-Loop greift bei Übergang in resolved oder bei Direkt-Schließung in closed
        $isResolving = $event->newStatus === TicketStatus::RESOLVED;
        $isClosingDirectly = $event->newStatus === TicketStatus::CLOSED && $event->previousStatus !== TicketStatus::RESOLVED;

        if (!$isResolving && !$isClosingDirectly) {
            return;
        }

        $this->csatService->evaluateAndTriggerFeedback(
            ticket:    $event->ticket,
            now:       $event->occurredAt,
            ipAddress: $event->ipAddress,
            userAgent: $event->userAgent,
        );
    }
}
