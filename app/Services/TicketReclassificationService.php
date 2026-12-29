<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\EventDispatcher;
use App\Core\Translator;
use App\Core\UrlSafetyValidator;
use App\DTOs\MajorIncident\DeclareMajorIncidentDto;
use App\DTOs\Problem\LinkIncidentDto;
use App\DTOs\ReclassifyAndDeclareMajorDto;
use App\DTOs\ReclassifyAndLinkProblemDto;
use App\DTOs\ReclassifyTicketDto;
use App\DTOs\ReclassifyTicketResultDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\TicketReclassificationEligibilityDto;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Events\TicketReclassifiedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\MajorIncident;
use App\Models\Problem;
use App\Models\Ticket;
use App\Models\TicketNumberAlias;
use App\Models\User;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketNumberAliasRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Domänen-Service für die revisionssichere In-Place-Umklassifizierung (Anfrage <-> Störung)
 * inklusive Nummern-Alias-Verwaltung, SLA-Neubewertung, Schutzsperren und geführtem
 * Eskalations-Einstieg (F-117, Architekturregeln 3, 5, 6 & 7).
 *
 * Zentrale Invarianten:
 * - Zulässige Zieltypen sind strikt auf `incident` <-> `service_request` begrenzt.
 * - Jede Umklassifizierung vergibt eine neue, über `tickets` und `ticket_number_aliases` eindeutige
 *   Vorgangsnummer, archiviert die Altnummer atomar mit Optimistic Locking (`version`) und
 *   historisiert alle Änderungen in derselben Transaktion im `AuditLogRepository`.
 * - Integritätssperren verhindern das Umklassifizieren geschlossener Tickets, IRM-/Workflow-/Child-Tickets
 *   (`SRQ -> INC`) sowie von Major Incidents, Problem- und Schwachstellen-Tickets (`INC -> SRQ`).
 * - Bewahrt `custom_fields` und `catalog_item_id` bei `SRQ -> INC`, aktiviert automatisch Standard-SLAs
 *   bei zuvor fristfreien Katalog-Anfragen (`F-029`) und erzwingt `sla.override` + SC-Lead (`F-095`).
 * - Domain-Events und externe Side-Effects (E-Mails, Status-Page, Webhooks) laufen strikt erst nach `commit()`.
 */
final readonly class TicketReclassificationService
{
    public const MIN_REASON_LENGTH = 10;

    public function __construct(
        private PDO $pdo,
        private TicketRepository $ticketRepository,
        private TicketNumberAliasRepository $aliasRepository,
        private ServiceCenterRepository $serviceCenterRepository,
        private UserRepository $userRepository,
        private SlaRepository $slaRepository,
        private PriorityMatrixService $priorityMatrix,
        private SlaCalculatorService $slaCalculator,
        private AuditLoggerService $auditLogger,
        private EventDispatcher $eventDispatcher,
        private ClockInterface $clock,
        private ?ServiceCenterScopeService $scopeService = null,
        private ?CategoryService $categoryService = null,
        private ?MajorIncidentService $majorIncidentService = null,
        private ?ProblemService $problemService = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ServiceCatalogValidator $catalogValidator = null,
    ) {}

    // =========================================================================
    // 1. EIGNUNGSPRÜFUNG (GUARDRAILS) & ALIAS-AUFLÖSUNG
    // =========================================================================

    /**
     * Prüft zentral alle fachlichen Schutzsperren für ein Ticket (Single Source of Truth für Service & UI).
     */
    public function evaluateEligibility(Ticket $ticket): TicketReclassificationEligibilityDto
    {
        $targetType = match ($ticket->type) {
            TicketType::SERVICE_REQUEST => TicketType::INCIDENT,
            TicketType::INCIDENT        => TicketType::SERVICE_REQUEST,
            default                     => null,
        };

        if ($targetType === null) {
            return new TicketReclassificationEligibilityDto(
                canReclassify:   false,
                targetType:      null,
                blockingReasons: ['unsupported_type'],
            );
        }

        $blockingReasons = [];

        if ($ticket->status === TicketStatus::CLOSED) {
            $blockingReasons[] = 'closed';
        }

        if ($ticket->type === TicketType::SERVICE_REQUEST) {
            if ($this->ticketRepository->hasIrmEntitlementOrQueueLink($ticket->id)) {
                $blockingReasons[] = 'irm_linked';
            }
            if ($this->ticketRepository->hasWorkflowSteps($ticket->id)) {
                $blockingReasons[] = 'workflow_steps';
            }
            if ($this->ticketRepository->hasChildTickets($ticket->id)) {
                $blockingReasons[] = 'child_tickets';
            }
        } elseif ($ticket->type === TicketType::INCIDENT) {
            if ($this->ticketRepository->hasMajorIncidentRecord($ticket->id)) {
                $blockingReasons[] = 'major_incident';
            }
            if ($this->ticketRepository->hasProblemLink($ticket->id)) {
                $blockingReasons[] = 'problem_linked';
            }
            if ($this->ticketRepository->hasVulnerabilityLink($ticket->id)) {
                $blockingReasons[] = 'vulnerability_linked';
            }
        }

        return new TicketReclassificationEligibilityDto(
            canReclassify:   $blockingReasons === [],
            targetType:      $targetType,
            blockingReasons: $blockingReasons,
        );
    }

    /**
     * @return list<TicketNumberAlias>
     */
    public function listAliasesForTicket(int $ticketId): array
    {
        return $this->aliasRepository->findByTicketId($ticketId);
    }

    /**
     * Löst eine aktuelle Ticketnummer oder einen historischen Nummern-Alias auf.
     * Unterstützt sowohl URL-kodierte `#`-Nummern (`SRQ%23...`) als auch Bindestrich-Notation (`SRQ-YYYY-MM-DD-XXXX`).
     *
     * @return array{ticket: Ticket, matchedByAlias: bool, matchedAlias: ?TicketNumberAlias}|null
     */
    public function resolveTicketByNumberOrAlias(string $rawNumber): ?array
    {
        $decoded = trim(rawurldecode($rawNumber));
        if ($decoded === '') {
            return null;
        }

        $candidates = [strtoupper($decoded)];
        if (preg_match('/^(INC|SRQ|IRM)-(\d{4}-\d{2}-\d{2}-\d+)$/i', $decoded, $m) === 1) {
            $hashVariant = strtoupper($m[1]) . '#' . $m[2];
            if (!in_array($hashVariant, $candidates, true)) {
                $candidates[] = $hashVariant;
            }
        }

        foreach ($candidates as $candidate) {
            $direct = $this->ticketRepository->findByExactTicketNumber($candidate);
            if ($direct !== null) {
                return [
                    'ticket'         => $direct,
                    'matchedByAlias' => false,
                    'matchedAlias'   => null,
                ];
            }
        }

        foreach ($candidates as $candidate) {
            $alias = $this->aliasRepository->findByAliasNumber($candidate);
            if ($alias !== null) {
                $ticket = $this->ticketRepository->findById($alias->ticketId);
                if ($ticket !== null) {
                    return [
                        'ticket'         => $ticket,
                        'matchedByAlias' => true,
                        'matchedAlias'   => $alias,
                    ];
                }
            }
        }

        return null;
    }

    // =========================================================================
    // 2. KERN-UMKLASSIFIZIERUNG (SRQ# <-> INC#)
    // =========================================================================

    public function reclassify(ReclassifyTicketDto $dto, bool $inExternalTransaction = false): ReclassifyTicketResultDto
    {
        if (!in_array($dto->targetType, [TicketType::INCIDENT, TicketType::SERVICE_REQUEST], true)) {
            throw new ValidationException(Translator::trans('tickets.reclassify.errors.invalid_target_type'));
        }

        $reason = trim($dto->reason);
        $reasonLen = function_exists('mb_strlen') ? mb_strlen($reason, 'UTF-8') : strlen($reason);
        if ($reasonLen < self::MIN_REASON_LENGTH) {
            throw new ValidationException(
                Translator::trans('tickets.reclassify.errors.reason_too_short', ['min' => self::MIN_REASON_LENGTH]),
                ['reason' => 'min_length']
            );
        }

        [$actor, $permissions] = $this->assertActiveStaffActorWithPermission($dto->actorUserId, 'ticket.reclassify');

        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException(Translator::trans('tickets.reclassify.errors.ticket_not_found', ['id' => $dto->ticketId]));
        }

        $this->assertStaffCenterWriteAccess($ticket, $actor, $permissions);

        if ($ticket->type === $dto->targetType) {
            throw new ValidationException(Translator::trans('tickets.reclassify.errors.same_type'));
        }

        $eligibility = $this->evaluateEligibility($ticket);
        if (!$eligibility->canReclassify) {
            $reasonTexts = array_map(
                static fn(string $code): string => Translator::trans('tickets.reclassify.block_reason.' . $code),
                $eligibility->blockingReasons
            );
            throw new ValidationException(
                Translator::trans('tickets.reclassify.errors.blocked', ['reasons' => implode('; ', $reasonTexts)]),
                ['eligibility' => implode(', ', $eligibility->blockingReasons)]
            );
        }

        // Kein Umgehen von sla.override & F-095 SC-Lead-Mandat
        $impactChanged = ($dto->impact !== null && $dto->impact !== $ticket->impact);
        $urgencyChanged = ($dto->urgency !== null && $dto->urgency !== $ticket->urgency);
        if ($impactChanged || $urgencyChanged) {
            $this->assertCanOverridePriorityAndSla($actor, $permissions, $ticket->serviceCenterId);
        }

        // Kategorie-Validierung gegen zulässige Center-Kategorien (F-044)
        $newCategory = $ticket->category;
        if ($dto->category !== null && trim($dto->category) !== '') {
            $requestedCategory = trim($dto->category);
            if ($requestedCategory !== $ticket->category) {
                $newCategory = $this->validateCategoryForCenter($requestedCategory, $ticket->serviceCenterId);
            }
        }

        // Katalogvorlage & Erhalt ursprünglicher Antrags-Zusatzfelder
        $newCatalogItemId = $ticket->catalogItemId;
        $selectedCatalogItem = null;
        if ($dto->targetType === TicketType::SERVICE_REQUEST && $dto->catalogItemId !== null && $dto->catalogItemId > 0) {
            $selectedCatalogItem = $this->ticketRepository->findCatalogItemById($dto->catalogItemId);
            if ($selectedCatalogItem === null || !$selectedCatalogItem->isActive || $selectedCatalogItem->templateType !== TicketType::SERVICE_REQUEST) {
                throw new ValidationException(Translator::trans('tickets.reclassify.errors.invalid_catalog_item'));
            }
            if ($selectedCatalogItem->id !== $ticket->catalogItemId && $selectedCatalogItem->formSchema !== []) {
                $validator = $this->catalogValidator ?? new ServiceCatalogValidator();
                try {
                    $validator->validateAndNormalize($selectedCatalogItem, $ticket->customFields ?? []);
                } catch (ValidationException) {
                    throw new ValidationException(
                        Translator::trans('tickets.reclassify.errors.catalog_item_missing_required_fields', [
                            'template' => $selectedCatalogItem->name,
                        ]),
                        ['catalog_item_id' => 'missing_required_fields']
                    );
                }
            }
            $newCatalogItemId = $selectedCatalogItem->id;
        }

        // Prioritäts- & SLA-Neubewertung (inkl. automatischer SLA-Aktivierung für fristfreie Vorlagen, F-029)
        $newImpact = $dto->impact ?? $ticket->impact;
        $newUrgency = $dto->urgency ?? $ticket->urgency;
        $newPriority = $ticket->priority;
        $newSlaProfileId = $ticket->slaProfileId;
        $newFirstResponseDueAt = $ticket->firstResponseDueAt;
        $newResolutionDueAt = $ticket->resolutionDueAt;
        $newIsSlaExempt = $ticket->isSlaExempt;
        $slaRecalculated = false;
        $slaActivated = false;

        if ($dto->targetType === TicketType::INCIDENT && $ticket->isSlaExempt) {
            $newIsSlaExempt = false;
            $slaActivated = true;
            $slaRecalculated = true;
        } elseif (
            $dto->targetType === TicketType::SERVICE_REQUEST
            && $selectedCatalogItem !== null
            && !$selectedCatalogItem->isSlaEnabled
        ) {
            $newIsSlaExempt = true;
            $newSlaProfileId = null;
            $newFirstResponseDueAt = null;
            $newResolutionDueAt = null;
            $newPriority = $this->priorityMatrix->calculatePriority($newImpact, $newUrgency);
            $slaRecalculated = true;
        } elseif ($impactChanged || $urgencyChanged) {
            $slaRecalculated = true;
        }

        if ($slaRecalculated && !$newIsSlaExempt) {
            $calculation = $this->priorityMatrix->determinePriorityAndSla(
                impact:           $newImpact,
                urgency:          $newUrgency,
                referenceTimeUtc: $ticket->createdAt,
            );
            $newPriority = $calculation->priority;
            $newSlaProfileId = $calculation->slaProfile?->id;
            $newFirstResponseDueAt = $calculation->firstResponseDueAt;
            $newResolutionDueAt = $calculation->resolutionDueAt;

            if ($newResolutionDueAt !== null && $calculation->slaProfile !== null && $ticket->slaPausedSeconds > 0) {
                $holidays = $this->slaRepository->findHolidaysByCalendar($calculation->slaProfile->calendarCode);
                $newResolutionDueAt = $this->slaCalculator->addNetBusinessSeconds(
                    startUtc:        $newResolutionDueAt,
                    netSecondsToAdd: $ticket->slaPausedSeconds,
                    profile:         $calculation->slaProfile,
                    holidays:        $holidays,
                );
            }
        } elseif (($impactChanged || $urgencyChanged) && $newIsSlaExempt) {
            $newPriority = $this->priorityMatrix->calculatePriority($newImpact, $newUrgency);
        }

        $now = $this->clock->now();
        $oldTicketNumber = $ticket->ticketNumber;
        $oldType = $ticket->type;
        $actorName = $actor->fullName();

        $ownTx = !$inExternalTransaction && !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $newTicketNumber = '';
            $aliasId = 0;
            $updated = false;
            $maxRetries = 12;
            $lastUniqueErr = null;

            for ($attempt = 0; $attempt < $maxRetries; $attempt++) {
                $baseNumber = $this->ticketRepository->nextTicketNumber($dto->targetType->prefix(), $now);
                $candidateNumber = $attempt === 0 ? $baseNumber : Database::incrementSequentialNumber($baseNumber, $attempt);
                try {
                    [$aliasId, $updated] = Database::runWithSavepoint($this->pdo, function () use (
                        $ticket,
                        $oldTicketNumber,
                        $oldType,
                        $candidateNumber,
                        $actor,
                        $reason,
                        $now,
                        $dto,
                        $newCategory,
                        $newCatalogItemId,
                        $newImpact,
                        $newUrgency,
                        $newPriority,
                        $newSlaProfileId,
                        $newFirstResponseDueAt,
                        $newResolutionDueAt,
                        $newIsSlaExempt
                    ): array {
                        $insAliasId = $this->aliasRepository->insert(
                            ticketId:         $ticket->id,
                            aliasNumber:      $oldTicketNumber,
                            previousType:     $oldType,
                            replacedByNumber: $candidateNumber,
                            actorUserId:      $actor->id,
                            reason:           $reason,
                            nowUtc:           $now,
                        );

                        $wasUpdated = $this->ticketRepository->updateReclassificationWithOptimisticLock(
                            ticketId:              $ticket->id,
                            newTicketNumber:       $candidateNumber,
                            newType:               $dto->targetType,
                            category:              $newCategory,
                            catalogItemId:         $newCatalogItemId,
                            impact:                $newImpact,
                            urgency:               $newUrgency,
                            priority:              $newPriority,
                            slaProfileId:          $newSlaProfileId,
                            firstResponseDueAtUtc: $newFirstResponseDueAt,
                            resolutionDueAtUtc:    $newResolutionDueAt,
                            isSlaExempt:           $newIsSlaExempt,
                            expectedVersion:       $dto->expectedVersion,
                            nowUtc:                $now,
                        );

                        return [$insAliasId, $wasUpdated];
                    });
                    $newTicketNumber = $candidateNumber;
                    break;
                } catch (Throwable $e) {
                    if (Database::isUniqueConstraintViolation($e) && ($attempt + 1) < $maxRetries) {
                        $lastUniqueErr = $e;
                        continue;
                    }
                    throw $e;
                }
            }

            if ($newTicketNumber === '') {
                throw $lastUniqueErr ?? new \RuntimeException('Neue Ticketnummer konnte bei der Umklassifizierung nicht eindeutig vergeben werden.');
            }

            if (!$updated) {
                throw new ConflictException(Translator::trans('tickets.reclassify.errors.conflict'));
            }

            $commentBody = Translator::trans('tickets.reclassify.comment_body', [
                'old_type'   => $oldType->label(),
                'old_number' => $oldTicketNumber,
                'new_type'   => $dto->targetType->label(),
                'new_number' => $newTicketNumber,
                'reason'     => $reason,
            ]);
            if ($slaActivated) {
                $commentBody .= "\n" . Translator::trans('tickets.reclassify.comment_sla_activated');
            }

            $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $actor->id,
                body:       $commentBody,
                isInternal: !$dto->addPublicComment,
                nowUtc:     $now,
            );

            try {
                $this->ticketRepository->recordTicketActivity(
                    ticketId:    $ticket->id,
                    nowUtc:      $now,
                    authorName:  $actorName,
                    isRequester: false,
                );
                $this->ticketRepository->markTicketReadByUser($ticket->id, $actor->id, $now);
            } catch (Throwable) {
                // Aktivitäts-Cache darf Transaktion nicht abbrechen
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'ticket_reclassified',
                oldValues:   [
                    'ticket_number'     => $oldTicketNumber,
                    'type'              => $oldType->value,
                    'category'          => $ticket->category,
                    'catalog_item_id'   => $ticket->catalogItemId,
                    'impact'            => $ticket->impact->value,
                    'urgency'           => $ticket->urgency->value,
                    'priority'          => $ticket->priority->value,
                    'sla_profile_id'    => $ticket->slaProfileId,
                    'is_sla_exempt'     => $ticket->isSlaExempt,
                    'resolution_due_at' => $ticket->resolutionDueAt?->format('Y-m-d H:i:s'),
                    'version'           => $ticket->version,
                ],
                newValues:   [
                    'ticket_number'     => $newTicketNumber,
                    'type'              => $dto->targetType->value,
                    'alias_id'          => $aliasId,
                    'alias_number'      => $oldTicketNumber,
                    'category'          => $newCategory,
                    'catalog_item_id'   => $newCatalogItemId,
                    'impact'            => $newImpact->value,
                    'urgency'           => $newUrgency->value,
                    'priority'          => $newPriority->value,
                    'sla_profile_id'    => $newSlaProfileId,
                    'is_sla_exempt'     => $newIsSlaExempt,
                    'resolution_due_at' => $newResolutionDueAt?->format('Y-m-d H:i:s'),
                    'sla_recalculated'  => $slaRecalculated,
                    'sla_activated'     => $slaActivated,
                    'ai_assisted'       => $dto->aiAssisted,
                    'notify_requester'  => $dto->notifyRequester,
                    'reason'            => $reason,
                    'version'           => $ticket->version + 1,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $freshTicket = $this->ticketRepository->findById($ticket->id)
                ?? throw new NotFoundException(Translator::trans('tickets.reclassify.errors.ticket_not_found', ['id' => $ticket->id]));

            $aliasModel = new TicketNumberAlias(
                id:                   $aliasId,
                ticketId:             $ticket->id,
                aliasNumber:          $oldTicketNumber,
                previousType:         $oldType,
                replacedByNumber:     $newTicketNumber,
                reclassifiedByUserId: $actor->id,
                reclassifiedByName:   $actorName,
                reason:               $reason,
                createdAt:            $now,
            );

            $result = new ReclassifyTicketResultDto(
                ticket:          $freshTicket,
                oldTicketNumber: $oldTicketNumber,
                newTicketNumber: $newTicketNumber,
                oldType:         $oldType,
                newType:         $dto->targetType,
                alias:           $aliasModel,
                slaRecalculated: $slaRecalculated,
                slaActivated:    $slaActivated,
            );

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Domain-Event strikt erst nach erfolgreichem Commit dispatchen (Architekturregel 5 & 7)
        if ($ownTx) {
            $this->dispatchReclassifiedEvent($result, $dto, $actorName, $now);
        }

        return $result;
    }

    /**
     * Feuert `TicketReclassifiedEvent` gezielt nach erfolgreichem Commit einer äußeren Transaktion.
     */
    public function dispatchReclassifiedEvent(
        ReclassifyTicketResultDto $result,
        ReclassifyTicketDto $dto,
        ?string $actorName = null,
        ?DateTimeImmutable $occurredAt = null,
    ): void {
        $resolvedActorName = $actorName;
        if ($resolvedActorName === null || trim($resolvedActorName) === '') {
            $actor = $this->userRepository->findById($dto->actorUserId);
            $resolvedActorName = $actor?->fullName() ?? 'Support-Team';
        }

        $this->eventDispatcher->dispatch(new TicketReclassifiedEvent(
            ticket:          $result->ticket,
            oldTicketNumber: $result->oldTicketNumber,
            newTicketNumber: $result->newTicketNumber,
            oldType:         $result->oldType,
            newType:         $result->newType,
            reason:          trim($dto->reason),
            actorUserId:     $dto->actorUserId,
            actorName:       $resolvedActorName,
            notifyRequester: $dto->notifyRequester,
            slaRecalculated: $result->slaRecalculated,
            slaActivated:    $result->slaActivated,
            aiAssisted:      $dto->aiAssisted,
            occurredAt:      $occurredAt ?? $this->clock->now(),
            ipAddress:       $dto->ipAddress,
            userAgent:       $dto->userAgent,
        ));
    }

    // =========================================================================
    // 3. GEFÜHRTER ESKALATIONS-EINSTIEG (MAJOR INCIDENT & PROBLEM MANAGEMENT)
    // =========================================================================

    /**
     * Wandelt eine Service-Anfrage atomar in eine Störung (`INC#`) um und ruft unmittelbar
     * einen Major Incident aus. Bei Validierungs- oder DB-Fehlern erfolgt ein Voll-Rollback.
     *
     * @return array{reclassification: ReclassifyTicketResultDto, majorIncident: MajorIncident}
     */
    public function reclassifyAndDeclareMajor(ReclassifyAndDeclareMajorDto $dto): array
    {
        if ($this->moduleService !== null && !$this->moduleService->isEnabled(SystemModule::MAJOR_INCIDENTS)) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.module_major_disabled'));
        }
        if ($this->majorIncidentService === null) {
            throw new ValidationException(Translator::trans('tickets.reclassify.errors.module_major_disabled'));
        }

        if ($dto->reclassify->targetType !== TicketType::INCIDENT) {
            throw new ValidationException(Translator::trans('tickets.reclassify.errors.escalation_requires_incident'));
        }

        // Vorab-Prüfung aller Major-Incident-Invarianten vor Transaktionsbeginn (verhindert halbe Umwandlungen)
        $impactText = trim($dto->businessImpact);
        $impactLen = function_exists('mb_strlen') ? mb_strlen($impactText, 'UTF-8') : strlen($impactText);
        if ($impactLen < 5) {
            throw new ValidationException(Translator::trans('tickets.reclassify.errors.major_impact_too_short'), [
                'business_impact' => 'min_length',
            ]);
        }

        $safeBridgeUrl = UrlSafetyValidator::assertSafeHttpUrl($dto->bridgeUrl, 'Konferenz-Bridge-URL');

        [$actor, $permissions] = $this->assertActiveStaffActorWithPermission($dto->reclassify->actorUserId, 'ticket.reclassify');
        if (!$actor->isSystemAdmin() && !in_array('major_incident.declare', $permissions, true)) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.major_permission_denied'));
        }

        $ticket = $this->ticketRepository->findById($dto->reclassify->ticketId);
        if ($ticket === null) {
            throw new NotFoundException(Translator::trans('tickets.reclassify.errors.ticket_not_found', ['id' => $dto->reclassify->ticketId]));
        }

        // SC-Lead-Mandat (F-095) fail-closed vorab prüfen
        $this->assertCanLeadCenterForAction($actor, $permissions, $ticket->serviceCenterId, 'major_incident.declare');

        // Vertrauliche Service-Center synchronisieren niemals auf die öffentliche Status-Page (F-094)
        $isConfidential = $this->isConfidentialServiceCenter($ticket->serviceCenterId);
        $effectiveSyncStatusPage = $isConfidential ? false : $dto->syncStatusPage;
        $commanderUserId = ($dto->commanderUserId !== null && $dto->commanderUserId > 0)
            ? $dto->commanderUserId
            : $actor->id;

        $miDto = new DeclareMajorIncidentDto(
            ticketId:             $ticket->id,
            commanderUserId:      $commanderUserId,
            businessImpact:       $impactText,
            bridgeUrl:            $safeBridgeUrl,
            nextBroadcastMinutes: $dto->nextBroadcastMinutes,
            initialMessage:       null,
            autoSetP1:            true,
            syncStatusPage:       $effectiveSyncStatusPage,
            broadcastWebhook:     $dto->broadcastWebhook,
        );

        $now = $this->clock->now();
        $this->pdo->beginTransaction();
        try {
            $reclassResult = $this->reclassify($dto->reclassify, inExternalTransaction: true);

            $majorIncident = $this->majorIncidentService->declareMajorIncident(
                dto:                   $miDto,
                actorUserId:           $actor->id,
                ip:                    $dto->reclassify->ipAddress,
                ua:                    $dto->reclassify->userAgent,
                inExternalTransaction: true,
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $freshTicket = $this->ticketRepository->findById($ticket->id) ?? $reclassResult->ticket;
        $finalReclassResult = new ReclassifyTicketResultDto(
            ticket:          $freshTicket,
            oldTicketNumber: $reclassResult->oldTicketNumber,
            newTicketNumber: $reclassResult->newTicketNumber,
            oldType:         $reclassResult->oldType,
            newType:         $reclassResult->newType,
            alias:           $reclassResult->alias,
            slaRecalculated: $reclassResult->slaRecalculated,
            slaActivated:    $reclassResult->slaActivated,
        );

        // Externe Benachrichtigungen und Side-Effects streng erst nach Commit
        $this->dispatchReclassifiedEvent($finalReclassResult, $dto->reclassify, $actor->fullName(), $now);
        $this->majorIncidentService->dispatchPostDeclareSideEffects($majorIncident, $freshTicket, $miDto, $actor->id, $now);

        return [
            'reclassification' => $finalReclassResult,
            'majorIncident'    => $majorIncident,
        ];
    }

    /**
     * Wandelt eine Service-Anfrage in eine Störung (`INC#`) um und bereitet entweder die
     * Problem-Neuanlage vor (`mode = 'create'`) oder verknüpft atomar mit einem bestehenden Problem (`mode = 'link'`).
     *
     * @return array{reclassification: ReclassifyTicketResultDto, problem: ?Problem}
     */
    public function reclassifyAndLinkProblem(ReclassifyAndLinkProblemDto $dto): array
    {
        if ($this->moduleService !== null && !$this->moduleService->isEnabled(SystemModule::PROBLEM_MANAGEMENT)) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.module_problem_disabled'));
        }
        if ($this->problemService === null) {
            throw new ValidationException(Translator::trans('tickets.reclassify.errors.module_problem_disabled'));
        }

        if ($dto->reclassify->targetType !== TicketType::INCIDENT) {
            throw new ValidationException(Translator::trans('tickets.reclassify.errors.escalation_requires_incident'));
        }

        $mode = trim($dto->mode);
        if (!in_array($mode, ['create', 'link'], true)) {
            throw new ValidationException(Translator::trans('tickets.reclassify.errors.invalid_problem_mode'));
        }

        $requiredProblemPerm = $mode === 'create' ? 'problem.create' : 'problem.link_incident';
        [$actor, $permissions] = $this->assertActiveStaffActorWithPermission($dto->reclassify->actorUserId, 'ticket.reclassify');
        if (!$actor->isSystemAdmin() && !in_array($requiredProblemPerm, $permissions, true)) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.problem_permission_denied'));
        }

        if ($mode === 'create') {
            $reclassResult = $this->reclassify($dto->reclassify, inExternalTransaction: false);
            return [
                'reclassification' => $reclassResult,
                'problem'          => null,
            ];
        }

        $ref = trim((string) ($dto->problemReference ?? ''));
        if ($ref === '') {
            throw new ValidationException(Translator::trans('tickets.messages.problem_number_required'), [
                'problem_number' => 'required',
            ]);
        }

        $problem = null;
        if (ctype_digit($ref) && (int) $ref > 0) {
            $problem = $this->problemService->getProblemById((int) $ref);
        }
        if ($problem === null) {
            $problem = $this->problemService->getProblemByNumber($ref);
        }
        if ($problem === null) {
            throw new NotFoundException(Translator::trans('tickets.messages.problem_not_found', ['query' => $ref]));
        }

        $ticket = $this->ticketRepository->findById($dto->reclassify->ticketId);
        if ($ticket === null) {
            throw new NotFoundException(Translator::trans('tickets.reclassify.errors.ticket_not_found', ['id' => $dto->reclassify->ticketId]));
        }

        // Beidseitige Vertraulichkeits- & Service-Center-Prüfung (Ticket UND Ziel-Problem, Fail-Closed)
        $this->assertConfidentialCenterAccessForActor($actor, $permissions, $ticket->serviceCenterId);
        $this->assertConfidentialCenterAccessForActor($actor, $permissions, $problem->serviceCenterId);

        $now = $this->clock->now();
        $this->pdo->beginTransaction();
        try {
            $reclassResult = $this->reclassify($dto->reclassify, inExternalTransaction: true);

            $this->problemService->linkIncident(
                dto: new LinkIncidentDto(
                    problemId:   $problem->id,
                    incidentId:  $ticket->id,
                    actorUserId: $actor->id,
                ),
                ip:                    $dto->reclassify->ipAddress,
                ua:                    $dto->reclassify->userAgent,
                inExternalTransaction: true,
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->dispatchReclassifiedEvent($reclassResult, $dto->reclassify, $actor->fullName(), $now);

        return [
            'reclassification' => $reclassResult,
            'problem'          => $problem,
        ];
    }

    // =========================================================================
    // 4. INTERNE AUTORISIERUNGS- & VALIDIERUNGSHILFEN (FAIL-CLOSED)
    // =========================================================================

    /**
     * @return array{0: User, 1: list<string>}
     */
    private function assertActiveStaffActorWithPermission(int $actorUserId, string $permission): array
    {
        if ($actorUserId <= 0) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.unauthorized'));
        }

        $actor = $this->userRepository->findById($actorUserId);
        if ($actor === null || !$actor->isActive || $actor->isAnonymized) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.unauthorized'));
        }

        if ($actor->role->isReadOnly()) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.revisor_readonly'));
        }

        $permissions = $actor->isSystemAdmin()
            ? []
            : $this->userRepository->findPermissionSlugsByRoleId($actor->roleId);

        if (!$actor->isSystemAdmin() && !in_array($permission, $permissions, true)) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.permission_denied'));
        }

        return [$actor, $permissions];
    }

    /**
     * @param list<string> $permissions
     */
    private function assertStaffCenterWriteAccess(Ticket $ticket, User $actor, array $permissions): void
    {
        if ($actor->isSystemAdmin() || in_array('service_center.view_all', $permissions, true)) {
            return;
        }

        if ($ticket->serviceCenterId <= 0) {
            return;
        }

        try {
            $center = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
            if ($center === null) {
                return;
            }
            if (!$this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $actor->id)) {
                throw new AuthorizationException(
                    $center->isConfidential
                        ? Translator::trans('tickets.messages.confidential_center_denied')
                        : Translator::trans('tickets.reclassify.errors.center_access_denied')
                );
            }
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Throwable) {
            // Fail-Closed bei Repository-Fehler
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.center_access_denied'));
        }
    }

    /**
     * @param list<string> $permissions
     */
    private function assertConfidentialCenterAccessForActor(User $actor, array $permissions, ?int $serviceCenterId): void
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            return;
        }
        if ($actor->isSystemAdmin() || in_array('service_center.view_all', $permissions, true)) {
            return;
        }

        try {
            $center = $this->serviceCenterRepository->findById($serviceCenterId);
            if ($center === null || !$center->isConfidential) {
                return;
            }
            if (!$this->serviceCenterRepository->isUserAssignedToCenter($serviceCenterId, $actor->id)) {
                throw new AuthorizationException(Translator::trans('tickets.messages.confidential_center_denied'));
            }
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Throwable) {
            // Fail-Closed bei Fehler im Vertraulichkeits-Check
            throw new AuthorizationException(Translator::trans('tickets.messages.confidential_center_denied'));
        }
    }

    /**
     * @param list<string> $permissions
     */
    private function assertCanOverridePriorityAndSla(User $actor, array $permissions, int $serviceCenterId): void
    {
        if ($actor->isSystemAdmin()) {
            return;
        }

        if (!in_array('sla.override', $permissions, true)) {
            throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.sla_override_denied'));
        }

        $this->assertCanLeadCenterForAction($actor, $permissions, $serviceCenterId, 'sla.override');
    }

    /**
     * @param list<string> $permissions
     */
    private function assertCanLeadCenterForAction(User $actor, array $permissions, int $serviceCenterId, string $requiredPermission): void
    {
        if ($actor->isSystemAdmin()) {
            return;
        }

        if ($this->scopeService !== null) {
            $this->scopeService->assertCanLeadCenter(
                userId:             $actor->id,
                roleSlug:           $actor->roleSlug,
                serviceCenterId:    $serviceCenterId,
                requiredPermission: $requiredPermission,
                permissions:        $permissions,
                isReadOnlyRevisor:  $actor->role->isReadOnly(),
            );
            return;
        }

        if ($serviceCenterId > 0) {
            try {
                if (!$this->serviceCenterRepository->isUserLeadOfCenter($serviceCenterId, $actor->id)) {
                    throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.center_lead_required'));
                }
            } catch (AuthorizationException $e) {
                throw $e;
            } catch (Throwable) {
                throw new AuthorizationException(Translator::trans('tickets.reclassify.errors.center_lead_required'));
            }
        }
    }

    private function isConfidentialServiceCenter(int $serviceCenterId): bool
    {
        if ($serviceCenterId <= 0) {
            return false;
        }

        try {
            $center = $this->serviceCenterRepository->findById($serviceCenterId);
            return $center !== null && $center->isConfidential;
        } catch (Throwable) {
            // Fail-Closed: Im Zweifel als vertraulich behandeln (keine öffentliche Status-Page-Synchronisation)
            return true;
        }
    }

    private function validateCategoryForCenter(string $requestedCategory, int $serviceCenterId): string
    {
        if ($this->categoryService === null) {
            return $requestedCategory;
        }

        try {
            $allowedCategories = $this->categoryService->getCategoriesForServiceCenter(
                serviceCenterId: $serviceCenterId,
                scope:           'tickets',
                onlyActive:      true,
            );
        } catch (Throwable) {
            return $requestedCategory;
        }

        if ($allowedCategories === []) {
            return $requestedCategory;
        }

        $lowerReq = function_exists('mb_strtolower') ? mb_strtolower($requestedCategory, 'UTF-8') : strtolower($requestedCategory);
        foreach ($allowedCategories as $cat) {
            $lowerCat = function_exists('mb_strtolower') ? mb_strtolower($cat->name, 'UTF-8') : strtolower($cat->name);
            if ($lowerCat === $lowerReq) {
                return $cat->name;
            }
        }

        throw new ValidationException(
            Translator::trans('tickets.reclassify.errors.invalid_category', ['category' => $requestedCategory]),
            ['category' => 'invalid']
        );
    }
}
