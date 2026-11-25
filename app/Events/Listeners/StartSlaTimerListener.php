<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\DTOs\RecordAuditLogDto;
use App\Enums\TicketStatus;
use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketCreatedEvent;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Services\AuditLoggerService;
use App\Services\PriorityMatrixService;

/**
 * Observer-Listener (Meilenstein 3):
 * Reagiert auf TicketCreatedEvent:
 * 1. Ermittelt das passende SLA-Profil über die PriorityMatrixService und berechnet
 *    die Netto-Reaktions- und Lösungsfristen (first_response_due_at, resolution_due_at).
 * 2. Wertet aktive Routing-Regeln (routing_rules) aus, weist das Ticket bei Treffern
 *    automatisch dem zuständigen Fach-Agenten zu und generiert parallele Sub-Tasks
 *    (z.B. AD-Konto, Hardware, Schlüsselkarte beim Mitarbeiter-Onboarding).
 */
final readonly class StartSlaTimerListener implements EventListenerInterface
{
    public function __construct(
        private PriorityMatrixService $priorityMatrix,
        private TicketRepository $ticketRepository,
        private SlaRepository $slaRepository,
        private AuditLoggerService $auditLogger,
    ) {}

    public function handle(object $event): void
    {
        if (!$event instanceof TicketCreatedEvent) {
            return;
        }

        $ticket = $event->ticket;

        // Vorlage prüfen, um festzustellen, ob Fristen deaktiviert sind (F-029)
        $catalogItem = null;
        if ($ticket->catalogItemId !== null) {
            $catalogItem = $this->ticketRepository->findCatalogItemById($ticket->catalogItemId);
        }

        $isExempt    = $ticket->isSlaExempt || ($catalogItem !== null && !$catalogItem->isSlaEnabled);
        $calculation = null;

        if ($isExempt) {
            // Fristen per Vorlage deaktiviert (F-029)
            $this->ticketRepository->updateSlaTimers(
                ticketId:             $ticket->id,
                slaProfileId:         null,
                firstResponseDueAtUtc: null,
                resolutionDueAtUtc:   null,
                nowUtc:               $event->occurredAt,
                isSlaExempt:          true,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $event->actorUserId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'sla_timers_disabled_by_template',
                oldValues:   null,
                newValues:   [
                    'template_id'   => $catalogItem?->id,
                    'template_name' => $catalogItem?->name,
                    'is_sla_exempt' => true,
                ],
                ipAddress:   $event->ipAddress,
                userAgent:   $event->userAgent,
            ));
        } else {
            // 1. SLA-Profil & Netto-Fristen auf Basis von Impact x Urgency berechnen
            $calculation = $this->priorityMatrix->determinePriorityAndSla(
                impact:           $ticket->impact,
                urgency:          $ticket->urgency,
                referenceTimeUtc: $ticket->createdAt,
            );

            $this->ticketRepository->updateSlaTimers(
                ticketId:             $ticket->id,
                slaProfileId:         $calculation->slaProfile?->id,
                firstResponseDueAtUtc: $calculation->firstResponseDueAt,
                resolutionDueAtUtc:   $calculation->resolutionDueAt,
                nowUtc:               $event->occurredAt,
                isSlaExempt:          false,
            );
        }

        // 2. Vorlagenspezifische Sub-Task-Generierung prüfen (Option C)
        $catalogSlug = $catalogItem?->slug;
        if ($catalogItem !== null && $catalogItem->subtaskTemplates !== []) {
            $templateSubtasks = [];
            foreach ($catalogItem->subtaskTemplates as $tpl) {
                if (!empty($tpl['title'])) {
                    $assignedGroup = !empty($tpl['assigned_group']) ? (string) $tpl['assigned_group'] : '1st-Level Support';
                    $this->slaRepository->insertSubtask(
                        ticketId:      $ticket->id,
                        title:         (string) $tpl['title'],
                        assignedGroup: $assignedGroup,
                        nowUtc:        $event->occurredAt,
                    );
                    $templateSubtasks[] = $tpl['title'] . ' (' . $assignedGroup . ')';
                }
            }
            if ($templateSubtasks !== []) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $event->actorUserId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'template_subtasks_spawned',
                    oldValues:   null,
                    newValues:   [
                        'template_name'      => $catalogItem->name,
                        'generated_subtasks' => $templateSubtasks,
                    ],
                    ipAddress:   $event->ipAddress,
                    userAgent:   $event->userAgent,
                ));
            }
        }

        // 3. Event-gesteuertes Regel-Routing & automatische Sub-Task-Generierung prüfen

        $rules = $this->slaRepository->findActiveRoutingRules();
        foreach ($rules as $rule) {
            $matchesCatalog  = $rule->matchCatalogSlug !== null && $rule->matchCatalogSlug === $catalogSlug;
            $matchesCategory = $rule->matchCategory !== null
                && $rule->matchCatalogSlug === null
                && strcasecmp($rule->matchCategory, $ticket->category) === 0;

            if (!$matchesCatalog && !$matchesCategory) {
                continue;
            }

            $routedAgentId = null;
            if ($ticket->assignedAgentId === null && $rule->targetAgentId !== null) {
                $currentTicket = $this->ticketRepository->findById($ticket->id);
                if ($currentTicket !== null) {
                    $this->ticketRepository->updateAssignmentWithOptimisticLock(
                        ticketId:        $currentTicket->id,
                        assignedAgentId: $rule->targetAgentId,
                        newStatus:       TicketStatus::ASSIGNED,
                        expectedVersion: $currentTicket->version,
                        nowUtc:          $event->occurredAt,
                    );
                    $routedAgentId = $rule->targetAgentId;
                }
            }

            $createdSubtasks = [];
            foreach ($rule->subtaskTemplates as $tpl) {
                $this->slaRepository->insertSubtask(
                    ticketId:      $ticket->id,
                    title:         $tpl['title'],
                    assignedGroup: $tpl['assigned_group'],
                    nowUtc:        $event->occurredAt,
                );
                $createdSubtasks[] = $tpl['title'] . ' (' . $tpl['assigned_group'] . ')';
            }

            if ($routedAgentId !== null || $createdSubtasks !== []) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $event->actorUserId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'workflow_rule_applied',
                    oldValues:   null,
                    newValues:   [
                        'rule_name'          => $rule->name,
                        'auto_assigned_to'   => $rule->targetAgentName ?? $routedAgentId,
                        'generated_subtasks' => $createdSubtasks,
                        'sla_profile'        => $calculation?->slaProfile?->name,
                    ],
                    ipAddress:   $event->ipAddress,
                    userAgent:   $event->userAgent,
                ));
            }

            // Erste passende Regel nach Prioritätsreihenfolge anwenden
            break;
        }
    }
}
