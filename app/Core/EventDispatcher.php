<?php
declare(strict_types=1);

namespace App\Core;

use App\Events\ApprovalDecidedEvent;
use App\Events\ApprovalRequestedEvent;
use App\Events\Contracts\EventListenerInterface;
use App\Events\Listeners\CloseChildTicketsListener;
use App\Events\Listeners\WorkflowChildTicketListener;
use App\Events\Listeners\IrmTicketApprovalListener;
use App\Events\Listeners\PauseSlaOnPendingListener;
use App\Events\Listeners\QueueCsatFeedbackListener;
use App\Events\Listeners\QueueNotificationMailListener;
use App\Events\Listeners\QueueProcurementNotificationMailListener;
use App\Events\Listeners\QueueWebhookEventListener;
use App\Events\Listeners\StartSlaTimerListener;
use App\Events\ProcurementClarificationAnsweredEvent;
use App\Events\ProcurementClarificationRequestedEvent;
use App\Events\ProcurementCompletedEvent;
use App\Events\ProcurementEmailReceivedEvent;
use App\Events\ProcurementGateAssignedEvent;
use App\Events\ProcurementRejectedEvent;
use App\Events\SlaBreachedEvent;
use App\Events\TicketApprovalRejectedEvent;
use App\Events\TicketAssignedEvent;
use App\Events\TicketCollaborationAddedEvent;
use App\Events\TicketCollaborationCompletedEvent;
use App\Events\TicketCommentedEvent;
use App\Events\TicketCoRequesterAddedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketFullyApprovedEvent;
use App\Events\TicketReclassifiedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Events\TicketTransferredEvent;

/**
 * Zentraler Event-Dispatcher nach dem Observer-Pattern (Meilenstein 3 / Architekturregel 7).
 * Entkoppelt Kernprozesse im Service-Layer von Folgeaktionen (SLA-Timer-Start,
 * SLA-Pausen-Steuerung, Sub-Task-Generierung, Child-Ticket-Vererbung, Mail-Queueing, Webhooks).
 */
final class EventDispatcher
{
    /**
     * @var array<class-string, list<EventListenerInterface|callable|class-string<EventListenerInterface>>>
     */
    private array $listeners = [];

    public function __construct(
        private readonly ?Container $container = null,
    ) {}

    public static function createWithDefaultListeners(Container $container): self
    {
        $dispatcher = new self($container);

        $dispatcher->listen(TicketCreatedEvent::class, StartSlaTimerListener::class);
        $dispatcher->listen(TicketCreatedEvent::class, QueueNotificationMailListener::class);
        $dispatcher->listen(TicketCreatedEvent::class, QueueWebhookEventListener::class);

        $dispatcher->listen(TicketAssignedEvent::class, QueueNotificationMailListener::class);

        $dispatcher->listen(TicketStatusChangedEvent::class, PauseSlaOnPendingListener::class);
        $dispatcher->listen(TicketStatusChangedEvent::class, CloseChildTicketsListener::class);
        $dispatcher->listen(TicketStatusChangedEvent::class, WorkflowChildTicketListener::class);
        $dispatcher->listen(TicketStatusChangedEvent::class, QueueCsatFeedbackListener::class);
        $dispatcher->listen(TicketStatusChangedEvent::class, QueueNotificationMailListener::class);
        $dispatcher->listen(TicketStatusChangedEvent::class, QueueWebhookEventListener::class);

        $dispatcher->listen(TicketTransferredEvent::class, QueueNotificationMailListener::class);
        $dispatcher->listen(TicketTransferredEvent::class, QueueWebhookEventListener::class);

        // Ticket-Umklassifizierung (Anfrage <-> Störung) mit Nummern-Alias (F-117)
        $dispatcher->listen(TicketReclassifiedEvent::class, QueueNotificationMailListener::class);
        $dispatcher->listen(TicketReclassifiedEvent::class, QueueWebhookEventListener::class);

        // Ticket-Kollaboration & Ad-hoc-Genehmigungen (F-077)
        $dispatcher->listen(TicketCollaborationAddedEvent::class, QueueNotificationMailListener::class);
        $dispatcher->listen(TicketCollaborationCompletedEvent::class, QueueNotificationMailListener::class);

        // Mehrere Melder (Mitmelder) & öffentliche Kommentare (F-114)
        $dispatcher->listen(TicketCoRequesterAddedEvent::class, QueueNotificationMailListener::class);
        $dispatcher->listen(TicketCommentedEvent::class, QueueNotificationMailListener::class);

        $dispatcher->listen(SlaBreachedEvent::class, QueueWebhookEventListener::class);
        $dispatcher->listen(ApprovalRequestedEvent::class, QueueWebhookEventListener::class);
        $dispatcher->listen(ApprovalRequestedEvent::class, QueueNotificationMailListener::class);
        $dispatcher->listen(ApprovalDecidedEvent::class, QueueNotificationMailListener::class);

        $dispatcher->listen(TicketFullyApprovedEvent::class, IrmTicketApprovalListener::class);
        $dispatcher->listen(TicketApprovalRejectedEvent::class, IrmTicketApprovalListener::class);

        // Anwendungsbeschaffung & Software-Onboarding (F-048)
        $dispatcher->listen(ProcurementGateAssignedEvent::class, QueueProcurementNotificationMailListener::class);
        $dispatcher->listen(ProcurementClarificationRequestedEvent::class, QueueProcurementNotificationMailListener::class);
        $dispatcher->listen(ProcurementClarificationAnsweredEvent::class, QueueProcurementNotificationMailListener::class);
        $dispatcher->listen(ProcurementCompletedEvent::class, QueueProcurementNotificationMailListener::class);
        $dispatcher->listen(ProcurementRejectedEvent::class, QueueProcurementNotificationMailListener::class);
        $dispatcher->listen(ProcurementEmailReceivedEvent::class, QueueProcurementNotificationMailListener::class);

        return $dispatcher;
    }

    /**
     * Registriert einen Listener für eine bestimmte Event-Klasse.
     *
     * @param class-string $eventClass
     * @param EventListenerInterface|callable(object):void|class-string<EventListenerInterface> $listener
     */
    public function listen(string $eventClass, EventListenerInterface|callable|string $listener): void
    {
        $this->listeners[$eventClass][] = $listener;
    }

    /**
     * Feuert ein Domain-Event synchron an alle registrierten Listener.
     */
    public function dispatch(object $event): void
    {
        $eventClass = $event::class;
        $registered = $this->listeners[$eventClass] ?? [];

        foreach ($registered as $listener) {
            if (is_string($listener)) {
                $container = $this->container ?? Container::getInstance();
                /** @var EventListenerInterface $instance */
                $instance = $container->get($listener);
                $instance->handle($event);
                continue;
            }

            if ($listener instanceof EventListenerInterface) {
                $listener->handle($event);
                continue;
            }

            if (is_callable($listener)) {
                $listener($event);
            }
        }
    }

    /**
     * @param class-string $eventClass
     * @return list<EventListenerInterface|callable|class-string<EventListenerInterface>>
     */
    public function getListenersForEvent(string $eventClass): array
    {
        return $this->listeners[$eventClass] ?? [];
    }
}
