<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\TransferTicketServiceCenterDto;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketTransferredEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Service für bereichsübergreifende Ticket-Transfers zwischen Service-Centern (F-002 ESM).
 * Transaktionshoheit, Optimistic Locking, interne Übergabenotiz und Revisionssicherheit (Audit-Trail).
 */
final readonly class TicketTransferService
{
    public function __construct(
        private PDO $pdo,
        private TicketRepository $ticketRepository,
        private ServiceCenterRepository $serviceCenterRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private EventDispatcher $eventDispatcher,
        private ClockInterface $clock,
        private ?TicketCoRequesterRepository $coRequesterRepository = null,
        private ?TicketFollowUpService $followUpService = null,
    ) {}

    public function transferToServiceCenter(TransferTicketServiceCenterDto $dto): Ticket
    {
        // 1. Ticket laden & Vorbedingungen prüfen
        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$dto->ticketId} wurde nicht gefunden.");
        }

        if ($ticket->status === TicketStatus::CLOSED) {
            throw new ValidationException('Geschlossene Tickets können nicht an ein anderes Service-Center übertragen werden.');
        }

        // 2. Berechtigungsprüfung des Akteurs
        $actor = $this->userRepository->findById($dto->actorUserId);
        if ($actor === null || !$actor->isActive) {
            throw new AuthorizationException('Benutzer nicht gefunden oder inaktiv.');
        }

        $permissions = $this->userRepository->findPermissionSlugsByRoleId($actor->roleId);
        $hasTransferPerm = in_array('ticket.transfer_center', $permissions, true) || $actor->isSystemAdmin();
        if (!$hasTransferPerm) {
            throw new AuthorizationException('Du besitzt keine Berechtigung zum Verschieben von Tickets (ticket.transfer_center fehlt).');
        }

        $hasViewAllPerm = in_array('service_center.view_all', $permissions, true) || $actor->isSystemAdmin();
        if (!$hasViewAllPerm && !$this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $dto->actorUserId)) {
            throw new AuthorizationException('Du bist nicht Mitglied des Quell-Service-Centers dieses Tickets.');
        }

        // 3. Quell- und Ziel-Service-Center prüfen
        $sourceCenter = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        if ($sourceCenter === null) {
            // Fallback für Quell-Center
            $sourceCenter = new ServiceCenter(
                id:                  $ticket->serviceCenterId,
                slug:                'sc-' . $ticket->serviceCenterId,
                codePrefix:          'SC',
                name:                $ticket->serviceCenterName ?? ('Service-Center #' . $ticket->serviceCenterId),
                description:         null,
                contactEmail:        null,
                defaultSlaProfileId: null,
                isConfidential:      false,
                isActive:            true,
                createdAt:           $this->clock->now(),
                updatedAt:           $this->clock->now(),
            );
        }

        $targetCenter = $this->serviceCenterRepository->findById($dto->targetServiceCenterId);
        if ($targetCenter === null) {
            throw new NotFoundException("Ziel-Service-Center #{$dto->targetServiceCenterId} wurde nicht gefunden.");
        }

        if (!$targetCenter->isActive) {
            throw new ValidationException("Das ausgewählte Ziel-Service-Center '{$targetCenter->name}' ist inaktiv.");
        }

        if ($ticket->serviceCenterId === $targetCenter->id) {
            throw new ValidationException("Das Ticket befindet sich bereits im Service-Center '{$targetCenter->name}'.");
        }

        // 4. Übergabebegründung validieren (Pflichtfeld)
        $reason = trim($dto->transferReason);
        if ($reason === '') {
            throw new ValidationException('Bitte eine interne Übergabenotiz angeben.', [
                'transfer_reason' => 'Pflichtfeld',
            ]);
        }

        // 5. Ziel-Agent validieren (falls angegeben)
        $newAgentId = null;
        $newStatus  = $ticket->status;

        if ($dto->targetAgentId !== null) {
            $targetAgent = $this->userRepository->findById($dto->targetAgentId);
            if ($targetAgent === null || !$targetAgent->isActive || !$targetAgent->role->isStaff()) {
                throw new ValidationException('Der ausgewählte Ziel-Agent ist ungültig oder kein aktiver Bearbeiter.');
            }

            if (!$this->serviceCenterRepository->isUserAssignedToCenter($targetCenter->id, $dto->targetAgentId)) {
                throw new ValidationException("Der Ziel-Agent '{$targetAgent->fullName()}' gehört nicht dem Ziel-Service-Center '{$targetCenter->name}' an.");
            }

            $newAgentId = $dto->targetAgentId;
            if ($ticket->status === TicketStatus::NEW) {
                $newStatus = TicketStatus::ASSIGNED;
            }
        } else {
            // Wenn kein Ziel-Agent gewählt: prüfen, ob bisheriger Agent auch im Ziel-Center Mitglied ist
            if ($ticket->assignedAgentId !== null) {
                if ($this->serviceCenterRepository->isUserAssignedToCenter($targetCenter->id, $ticket->assignedAgentId)) {
                    // Agent bleibt erhalten
                    $newAgentId = $ticket->assignedAgentId;
                } else {
                    // Agent gehört nicht zum Ziel-Center -> entkoppeln & Status zurück auf NEW
                    $newAgentId = null;
                    if (in_array($ticket->status, [TicketStatus::ASSIGNED, TicketStatus::IN_PROGRESS], true)) {
                        $newStatus = TicketStatus::NEW;
                    }
                }
            }
        }

        // 5b. Vertrauliches / restriktives Ziel-Center bei bestehenden Mitmeldern (F-114)
        $coReqRepo = $this->coRequesterRepository ?? new TicketCoRequesterRepository($this->pdo);
        $existingCoRequesterIds = [];
        try {
            $existingCoRequesterIds = $coReqRepo->findUserIdsByTicketId($ticket->id);
        } catch (Throwable) {
        }

        $targetRestrictsCoRequesters = $targetCenter->isConfidential || !$targetCenter->allowRequesterCoRequesters;
        if ($existingCoRequesterIds !== [] && $targetRestrictsCoRequesters) {
            if (!$dto->removeCoRequesters && !$dto->keepCoRequestersAcknowledged) {
                throw new ValidationException(
                    \App\Core\Translator::trans('tickets.co_requesters.errors.transfer_confidential_decision_required', [
                        'count'  => count($existingCoRequesterIds),
                        'center' => $targetCenter->name,
                    ]),
                    ['co_requester_transfer_action' => 'required']
                );
            }
        }

        $now = $this->clock->now();
        $removedCoRequesterCount = 0;

        // 6. Atomare Datenbank-Transaktion mit Audit-Trail
        $this->pdo->beginTransaction();
        try {
            $updated = $this->ticketRepository->transferServiceCenterWithOptimisticLock(
                ticketId:              $ticket->id,
                targetServiceCenterId: $targetCenter->id,
                targetAgentId:         $newAgentId,
                newStatus:             $newStatus,
                expectedVersion:       $dto->expectedVersion,
                nowUtc:                $now,
            );

            if (!$updated) {
                throw new ConflictException('Das Ticket wurde zwischenzeitlich durch einen anderen Benutzer geändert (Versionskonflikt). Bitte lade die Seite neu.');
            }

            if ($existingCoRequesterIds !== [] && $dto->removeCoRequesters) {
                $removedCoRequesterCount = $coReqRepo->deleteAllByTicketId($ticket->id);
            }

            // Optionale Entfernung einer aktiven Wiedervorlage beim Transfer (insb. vertrauliches Center, F-122)
            $followUpRemoved = false;
            if ($dto->removeFollowUp) {
                $followUpSvc = $this->followUpService ?? new TicketFollowUpService(
                    pdo:                     $this->pdo,
                    ticketRepository:        $this->ticketRepository,
                    userRepository:          $this->userRepository,
                    auditLogger:             $this->auditLogger,
                    eventDispatcher:         $this->eventDispatcher,
                    clock:                   $this->clock,
                    serviceCenterRepository: $this->serviceCenterRepository,
                );
                $followUpRemoved = $followUpSvc->removeForServiceCenterTransfer(
                    ticketId:    $ticket->id,
                    actorUserId: $dto->actorUserId,
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                    nowUtc:      $now,
                );
            }

            // Internen Übergabe-Kommentar hinterlegen
            $commentBody = sprintf(
                'Ticket verschoben von %s nach %s: %s',
                $sourceCenter->name,
                $targetCenter->name,
                $reason
            );
            if ($removedCoRequesterCount > 0) {
                $commentBody .= "\n" . \App\Core\Translator::trans('tickets.co_requesters.transfer_note_removed', [
                    'count' => $removedCoRequesterCount,
                ]);
            } elseif ($existingCoRequesterIds !== [] && $targetRestrictsCoRequesters && $dto->keepCoRequestersAcknowledged) {
                $commentBody .= "\n" . \App\Core\Translator::trans('tickets.co_requesters.transfer_note_kept', [
                    'count' => count($existingCoRequesterIds),
                ]);
            }
            if ($followUpRemoved) {
                $commentBody .= "\n" . \App\Core\Translator::trans('tickets.follow_up.transfer_note_removed');
            }

            $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $dto->actorUserId,
                body:       $commentBody,
                isInternal: true,
                nowUtc:     $now,
            );

            // Revisionssicherer Audit-Trail
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'service_center_transferred',
                oldValues:   [
                    'service_center_id'   => $ticket->serviceCenterId,
                    'service_center_name' => $sourceCenter->name,
                    'assigned_agent_id'   => $ticket->assignedAgentId,
                ],
                newValues:   [
                    'service_center_id'               => $targetCenter->id,
                    'service_center_name'             => $targetCenter->name,
                    'assigned_agent_id'               => $newAgentId,
                    'reason'                          => $reason,
                    'co_requesters_removed'           => $removedCoRequesterCount,
                    'co_requesters_kept_acknowledged' => $existingCoRequesterIds !== [] && $targetRestrictsCoRequesters && !$dto->removeCoRequesters && $dto->keepCoRequestersAcknowledged,
                    'follow_up_removed'               => $followUpRemoved,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // 7. Domain-Event für asynchrone E-Mail-Queue feuern
        $freshTicket = $this->ticketRepository->findById($ticket->id);
        if ($freshTicket !== null) {
            $this->eventDispatcher->dispatch(new TicketTransferredEvent(
                ticket:              $freshTicket,
                sourceServiceCenter: $sourceCenter,
                targetServiceCenter: $targetCenter,
                actorUserId:         $dto->actorUserId,
                transferReason:      $reason,
                occurredAt:          $now,
                ipAddress:           $dto->ipAddress,
                userAgent:           $dto->userAgent,
            ));
        }

        return $freshTicket ?? $ticket;
    }
}
