<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\ApplyWorkaroundDto;
use App\DTOs\AssignTicketDto;
use App\DTOs\ChangeTicketStatusDto;
use App\DTOs\CreateIncidentDto;
use App\DTOs\CreateProblemOrChangeDto;
use App\DTOs\CreateServiceRequestDto;
use App\DTOs\LinkMasterTicketDto;
use App\DTOs\OverrideTicketPriorityDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SetTicketFollowUpDto;
use App\DTOs\SlaMetricsDto;
use App\DTOs\TicketFilterDto;
use App\DTOs\TicketHeartbeatDto;
use App\DTOs\TransferTicketServiceCenterDto;
use App\Enums\CustomFieldType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\UserRole;
use App\Events\TicketAssignedEvent;
use App\Events\TicketCommentedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;
use App\Models\SlaPause;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketCoRequester;
use App\Models\TicketLock;
use App\Models\TicketSubtask;
use App\Models\User;
use App\Repositories\CmdbRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Zentraler ITIL-v4 Ticketing-Service (Meilenstein 2 & 3).
 * Kapselt Incident Management, Service Request Fulfillment (inkl. JSON-Schema-Validierung),
 * State-Machine-Übergänge, Prioritäts-Matrix & Netto-SLA-Steuerung, Event-Dispatching,
 * öffentliche vs. interne Kommunikation, Dateianhänge, Optimistic Locking und Agent Collision Detection.
 *
 * Alle zustandsändernden Operationen laufen atomar mit dem Audit-Log in einer DB-Transaktion (Architekturregel 5).
 */
final readonly class TicketService
{
    public const HEARTBEAT_TTL_SECONDS = 60;
    public const HEARTBEAT_CLEANUP_PROBABILITY_DIVISOR = 25;

    public function __construct(
        private PDO $pdo,
        private TicketRepository $ticketRepository,
        private UserRepository $userRepository,
        private SlaRepository $slaRepository,
        private TicketStateMachine $stateMachine,
        private ServiceCatalogValidator $catalogValidator,
        private PriorityMatrixService $priorityMatrix,
        private SlaCalculatorService $slaCalculator,
        private AttachmentService $attachmentService,
        private AuditLoggerService $auditLogger,
        private EventDispatcher $eventDispatcher,
        private ClockInterface $clock,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?TicketTransferService $ticketTransferService = null,
        private ?CmdbRepository $cmdbRepository = null,
        private ?ApprovalWorkflowService $approvalWorkflowService = null,
        private ?TicketCollaborationService $collaborationService = null,
        private ?ServiceCenterScopeService $scopeService = null,
        private ?TicketCoRequesterService $coRequesterService = null,
        private ?TicketFollowUpService $followUpService = null,
    ) {}

    // =========================================================================
    // 1. KATALOG-, SICHTBARKEITS- & TICKET-ABFRAGEN
    // =========================================================================

    /**
     * @return list<ServiceCatalogItem>
     */
    public function listActiveCatalogItems(): array
    {
        return $this->ticketRepository->findAllActiveCatalogItems();
    }

    public function getCatalogItemById(int $id): ?ServiceCatalogItem
    {
        return $this->ticketRepository->findCatalogItemById($id);
    }

    /**
     * @return list<User>
     */
    public function listAssignableStaff(): array
    {
        return $this->userRepository->findAssignableStaff();
    }

    /**
     * Öffentlicher Adapter auf die fail-closed Service-Center-Sichtbarkeit eines Benutzers (F-122).
     *
     * @return list<int>|null
     */
    public function getAllowedServiceCenterIdsForUser(int $viewerUserId, bool $canViewAll): ?array
    {
        return $this->resolveAllowedServiceCenterIds($viewerUserId, $canViewAll);
    }

    /**
     * Ermittelt die für einen Benutzer zulässigen Service-Center-IDs (`null` = keine Center-Beschränkung).
     * Verhindert Informationsabfluss aus vertraulichen oder fremden Service-Centern in Listen und Statistiken (F-002 / F-076).
     *
     * @return list<int>|null
     */
    private function resolveAllowedServiceCenterIds(int $viewerUserId, bool $canViewAll): ?array
    {
        if (!$canViewAll) {
            return null;
        }

        $user = $this->userRepository->findById($viewerUserId);
        $hasGlobalView = false;
        if ($user !== null) {
            if ($user->isSystemAdmin() || $user->role === UserRole::REVISOR) {
                $hasGlobalView = true;
            } else {
                $perms = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
                $hasGlobalView = in_array('service_center.view_all', $perms, true);
            }
        }

        if (!$hasGlobalView && $this->serviceCenterRepository !== null) {
            $centers = $this->serviceCenterRepository->findCentersForUser($viewerUserId);
            return array_map(fn(ServiceCenter $c) => $c->id, $centers);
        }

        return null;
    }

    /**
     * Ermittelt die aktiven Zuarbeits-, offenen Genehmigungs- und Mitmelder-Ticket-IDs für einen Benutzer (F-077 / F-114).
     *
     * @return array{collaborations: list<int>, open_collaborations: list<int>, pending_approvals: list<int>, co_requested: list<int>}
     */
    public function getUserInvolvementTicketIds(int $userId, string $roleSlug = ''): array
    {
        if ($userId <= 0) {
            return [
                'collaborations'      => [],
                'open_collaborations' => [],
                'pending_approvals'   => [],
                'co_requested'        => [],
            ];
        }

        $effectiveRoleSlug = $roleSlug;
        if ($effectiveRoleSlug === '') {
            try {
                $u = $this->userRepository->findById($userId);
                $effectiveRoleSlug = $u?->role->value ?? 'requester';
            } catch (Throwable) {
                $effectiveRoleSlug = 'requester';
            }
        }

        $allCollabIds = [];
        $openCollabIds = [];
        if ($this->collaborationService !== null) {
            try {
                $allCollabIds = $this->collaborationService->findTicketIdsForCollaboratorUser($userId, onlyOpen: false);
                $openCollabIds = $this->collaborationService->findTicketIdsForCollaboratorUser($userId, onlyOpen: true);
            } catch (Throwable) {
            }
        }

        $pendingApprovalIds = [];
        if ($this->approvalWorkflowService !== null) {
            try {
                $pendingApprovalIds = $this->approvalWorkflowService->findTicketIdsWithPendingApprovalsForUser($userId, $effectiveRoleSlug);
            } catch (Throwable) {
            }
        }

        $coRequestedIds = [];
        if ($this->coRequesterService !== null) {
            try {
                $coRequestedIds = $this->coRequesterService->findTicketIdsForCoRequesterUser($userId);
            } catch (Throwable) {
            }
        }

        return [
            'collaborations'      => $allCollabIds,
            'open_collaborations' => $openCollabIds,
            'pending_approvals'   => $pendingApprovalIds,
            'co_requested'        => $coRequestedIds,
        ];
    }

    /**
     * @return array{collaborations: int, open_collaborations: int, pending_approvals: int, co_requested: int}
     */
    public function getInvolvementCountsForUser(int $userId, string $roleSlug = ''): array
    {
        $ids = $this->getUserInvolvementTicketIds($userId, $roleSlug);
        return [
            'collaborations'      => count($ids['collaborations']),
            'open_collaborations' => count($ids['open_collaborations']),
            'pending_approvals'   => count($ids['pending_approvals']),
            'co_requested'        => count($ids['co_requested']),
        ];
    }

    /**
     * @return array{total: int, open_incidents: int, open_requests: int, pending: int}
     */
    public function getSummaryStatsForUser(int $userId, bool $canViewAll, ?int $serviceCenterId = null, string $roleSlug = ''): array
    {
        $allowedCenterIds = $this->resolveAllowedServiceCenterIds($userId, $canViewAll);
        $involvement = $this->getUserInvolvementTicketIds($userId, $roleSlug);
        $extraVisibleIds = array_values(array_unique(array_merge(
            $involvement['collaborations'],
            $involvement['pending_approvals'],
            $involvement['co_requested'],
        )));

        if ($extraVisibleIds === []) {
            return $this->ticketRepository->getSummaryStats(
                requesterId:             $canViewAll ? null : $userId,
                allowedServiceCenterIds: $allowedCenterIds,
                serviceCenterId:         $serviceCenterId,
            );
        }

        return $this->ticketRepository->getSummaryStatsWithExtraVisible(
            requesterId:             $canViewAll ? null : $userId,
            allowedServiceCenterIds: $allowedCenterIds,
            serviceCenterId:         $serviceCenterId,
            extraVisibleTicketIds:   $extraVisibleIds,
        );
    }

    /**
     * Erstellt den um Sichtbarkeits-, Center- und Beteiligungsregeln ergänzten Ticket-Filter (F-077 / F-094).
     */
    private function buildEffectiveFilterForUser(
        TicketFilterDto $filter,
        int $viewerUserId,
        bool $canViewAll,
        string $viewerRoleSlug = '',
    ): TicketFilterDto {
        $allowedCenterIds = $this->resolveAllowedServiceCenterIds($viewerUserId, $canViewAll);
        $involvement = $this->getUserInvolvementTicketIds($viewerUserId, $viewerRoleSlug);
        $extraVisibleIds = array_values(array_unique(array_merge(
            $involvement['collaborations'],
            $involvement['pending_approvals'],
            $involvement['co_requested'],
        )));

        $onlyTicketIds = null;
        if ($filter->involvementFilter === 'collaborations') {
            $onlyTicketIds = $involvement['collaborations'];
        } elseif ($filter->involvementFilter === 'pending_approvals') {
            $onlyTicketIds = $involvement['pending_approvals'];
        } elseif ($filter->involvementFilter === 'co_requested') {
            $onlyTicketIds = $involvement['co_requested'];
        }

        return $canViewAll
            ? new TicketFilterDto(
                type:                    $filter->type,
                status:                  $filter->status,
                priority:                $filter->priority,
                requesterId:             $filter->requesterId,
                assignedAgentId:         $filter->assignedAgentId,
                searchQuery:             $filter->searchQuery,
                limit:                   $filter->limit,
                serviceCenterId:         $filter->serviceCenterId,
                allowedServiceCenterIds: $allowedCenterIds,
                offset:                  $filter->offset,
                sortBy:                  $filter->sortBy,
                sortOrder:               $filter->sortOrder,
                activityFilter:          $filter->activityFilter,
                viewerUserId:            $viewerUserId,
                statusGroup:             $filter->statusGroup,
                onlyUnassigned:          $filter->onlyUnassigned,
                involvementFilter:       $filter->involvementFilter,
                extraVisibleTicketIds:   $extraVisibleIds,
                onlyTicketIds:           $onlyTicketIds,
                isRequesterPerspective:  $filter->isRequesterPerspective,
                hideScheduledFollowUps:  $filter->hideScheduledFollowUps,
                followUpScope:           $filter->followUpScope,
            )
            : new TicketFilterDto(
                type:                    $filter->type,
                status:                  $filter->status,
                priority:                $filter->priority,
                requesterId:             $viewerUserId,
                assignedAgentId:         null,
                searchQuery:             $filter->searchQuery,
                limit:                   $filter->limit,
                serviceCenterId:         $filter->serviceCenterId,
                offset:                  $filter->offset,
                sortBy:                  $filter->sortBy,
                sortOrder:               $filter->sortOrder,
                activityFilter:          $filter->activityFilter,
                viewerUserId:            $viewerUserId,
                statusGroup:             $filter->statusGroup,
                onlyUnassigned:          false,
                involvementFilter:       $filter->involvementFilter,
                extraVisibleTicketIds:   $extraVisibleIds,
                onlyTicketIds:           $onlyTicketIds,
                isRequesterPerspective:  true,
                hideScheduledFollowUps:  false,
                followUpScope:           null,
            );
    }

    /**
     * Zählt gefilterte Tickets unter exakt denselben Sichtbarkeits- und Mandantenregeln wie `listTicketsForUser()` (F-094).
     */
    public function countTicketsForUser(
        TicketFilterDto $filter,
        int $viewerUserId,
        bool $canViewAll,
        string $viewerRoleSlug = '',
    ): int {
        $effectiveFilter = $this->buildEffectiveFilterForUser($filter, $viewerUserId, $canViewAll, $viewerRoleSlug);
        return $this->ticketRepository->countByFilter($effectiveFilter);
    }

    /**
     * Listet Tickets unter strikter Beachtung der Sichtbarkeitsregeln (ticket.view.all vs. ticket.view.own)
     * sowie aktiver Ticket-Beteiligungen und offener Genehmigungen (F-077).
     *
     * @return list<Ticket>
     */
    public function listTicketsForUser(
        TicketFilterDto $filter,
        int $viewerUserId,
        bool $canViewAll,
        string $viewerRoleSlug = '',
    ): array {
        $effectiveFilter = $this->buildEffectiveFilterForUser($filter, $viewerUserId, $canViewAll, $viewerRoleSlug);
        return $this->ticketRepository->findByFilter($effectiveFilter);
    }

    /**
     * Lädt alle Details eines Tickets (inkl. Netto-SLA-Metriken, SLA-Pausen und generierten Sub-Tasks)
     * und gewährt aktiven Hinzugezogenen sowie berechtigten Genehmigern (F-077) gezielten Vollzugriff
     * inkl. interner Notizen, während reine Melder streng auf öffentliche Inhalte beschränkt bleiben.
     *
     * @return array{
     *     ticket: Ticket,
     *     catalogItem: ?ServiceCatalogItem,
     *     comments: list<TicketComment>,
     *     attachments: list<TicketAttachment>,
     *     allowedNextStatuses: list<TicketStatus>,
     *     slaMetrics: SlaMetricsDto,
     *     slaPauses: list<SlaPause>,
     *     subtasks: list<TicketSubtask>,
     *     isActiveCollaborator: bool,
     *     isActiveApprover: bool,
     *     hasStaffCenterAccess: bool,
     *     coRequesters: list<TicketCoRequester>,
     *     isPrimaryRequester: bool,
     *     isCoRequester: bool,
     *     canManageCoRequesters: bool,
     *     canChangePrimaryRequester: bool,
     *     requiresCoRequesterConfidentialAck: bool
     * }
     */
    public function getTicketDetailsForUser(
        int $ticketId,
        int $viewerUserId,
        UserRole $viewerRole,
        bool $canViewAll,
        ?string $viewerRoleSlug = null,
    ): array {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$ticketId} wurde nicht gefunden.");
        }

        $roleSlug = $viewerRoleSlug ?? $viewerRole->value;
        $isPrimaryRequester = ($ticket->requesterId === $viewerUserId);
        $isCoRequester = !$isPrimaryRequester
            && $this->coRequesterService !== null
            && $this->coRequesterService->isCoRequester($ticket->id, $viewerUserId);
        $isAnyRequester = $isPrimaryRequester || $isCoRequester;

        $hasStaffCenterAccess = $this->hasConfidentialStaffAccess($ticket, $viewerUserId)
            && $this->hasRegularStaffCenterMembership($ticket, $viewerUserId, $viewerRole);
        $isActiveCollaborator = !$isAnyRequester
            && $this->collaborationService !== null
            && $this->collaborationService->isUserActiveCollaboratorOnTicket($ticket->id, $viewerUserId, $ticket->requesterId);
        $isActiveApprover = !$isAnyRequester
            && $this->approvalWorkflowService !== null
            && $this->approvalWorkflowService->isUserAuthorizedApproverForTicket($ticket->id, $viewerUserId, $roleSlug);
        $hasInvolvementAccess = $isActiveCollaborator || $isActiveApprover;

        if (!$hasInvolvementAccess) {
            if (!$canViewAll && !$isAnyRequester) {
                throw new AuthorizationException('Du bist nur berechtigt, deine eigenen gemeldeten Tickets einzusehen.');
            }
            $this->assertConfidentialAccess($ticket, $viewerUserId);
        }

        // SA-H19: Interne Notizen & Anhänge nur für Beteiligte, berechtigte Center-Mitarbeiter oder Revisoren (niemals für Melder mit fremder Agentenrolle)
        $canSeeInternal = $hasInvolvementAccess
            || $hasStaffCenterAccess
            || ($viewerRole === UserRole::REVISOR && $this->hasConfidentialStaffAccess($ticket, $viewerUserId));

        if ($hasStaffCenterAccess) {
            $effectiveRole = $viewerRole;
            $allowedNextStatuses = $this->stateMachine->allowedNextStatuses($ticket->status, $effectiveRole);
        } elseif ($isAnyRequester) {
            $effectiveRole = UserRole::REQUESTER;
            $allowedNextStatuses = $this->stateMachine->allowedNextStatuses($ticket->status, $effectiveRole);
        } else {
            // Hinzugezogene & externe Genehmiger dürfen das Ticket nicht im Status umstellen
            $allowedNextStatuses = [];
        }

        $catalogItem = $ticket->catalogItemId !== null
            ? $this->ticketRepository->findCatalogItemById($ticket->catalogItemId)
            : null;

        $slaPauses  = $this->slaRepository->findPausesByTicketId($ticket->id);
        $slaMetrics = $this->slaCalculator->evaluateTicketSla($ticket, null, $slaPauses);
        $subtasks   = $this->slaRepository->findSubtasksByTicketId($ticket->id);

        $coRequesters = $this->coRequesterService !== null
            ? $this->coRequesterService->listCoRequesters($ticket->id)
            : [];
        $canManageCoRequesters = $this->coRequesterService !== null
            && $this->coRequesterService->canUserAddCoRequester($ticket, $viewerUserId);
        $viewerUserObj = $viewerUserId > 0 ? $this->userRepository->findById($viewerUserId) : null;
        $canChangePrimaryRequester = $this->coRequesterService !== null
            && $ticket->status !== TicketStatus::CLOSED
            && $viewerUserObj !== null
            && $this->coRequesterService->hasStaffManagePermission($ticket, $viewerUserObj);
        $requiresCoRequesterConfidentialAck = $canChangePrimaryRequester
            && $this->coRequesterService !== null
            && $this->coRequesterService->requiresConfidentialAcknowledgement($ticket, null);

        return [
            'ticket'                             => $ticket,
            'catalogItem'                        => $catalogItem,
            'comments'                           => $this->ticketRepository->findCommentsByTicketId($ticket->id, $canSeeInternal),
            'attachments'                        => $this->ticketRepository->findAttachmentsByTicketId($ticket->id, $canSeeInternal),
            'allowedNextStatuses'                => $allowedNextStatuses,
            'slaMetrics'                         => $slaMetrics,
            'slaPauses'                          => $slaPauses,
            'subtasks'                           => $subtasks,
            'isActiveCollaborator'               => $isActiveCollaborator,
            'isActiveApprover'                   => $isActiveApprover,
            'hasStaffCenterAccess'               => $hasStaffCenterAccess,
            'coRequesters'                       => $coRequesters,
            'isPrimaryRequester'                 => $isPrimaryRequester,
            'isCoRequester'                      => $isCoRequester,
            'canManageCoRequesters'              => $canManageCoRequesters,
            'canChangePrimaryRequester'          => $canChangePrimaryRequester,
            'requiresCoRequesterConfidentialAck' => $requiresCoRequesterConfidentialAck,
        ];
    }

    // =========================================================================
    // 2. TICKET-ERSTELLUNG (INCIDENT & SERVICE REQUEST FULFILLMENT)
    // =========================================================================

    /**
     * Erstellt ein neues Incident-Ticket (Störungsmeldung) atomar inkl. Prioritäts-Matrix,
     * SLA-Timer-Start, Event-Dispatching, Dateianhang und Audit-Log.
     */
    public function createIncident(CreateIncidentDto $dto): Ticket
    {
        $title       = trim($dto->title);
        $description = trim($dto->description);
        $category    = trim($dto->category);

        $errors = [];
        if (strlen($title) < 5 || strlen($title) > 255) {
            $errors['title'] = 'Bitte einen aussagekräftigen Betreff (5 bis 255 Zeichen) eingeben.';
        }
        if (strlen($description) < 10) {
            $errors['description'] = 'Bitte die Störung detailliert beschreiben (mindestens 10 Zeichen).';
        }
        // Kategorie ist seit F-127 (Option A) bei Störungen optional (Abwärtskompatibilität für Bestands-API/Vorlagen gewahrt)

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        $priority = $this->priorityMatrix->calculatePriority($dto->impact, $dto->urgency);
        $now      = $this->clock->now();
        $tempNum  = 'TMP-' . bin2hex(random_bytes(8));

        $effectiveCreatorId = ($dto->createdByUserId !== null && $dto->createdByUserId > 0)
            ? $dto->createdByUserId
            : $dto->requesterId;
        $isOnBehalf = ($effectiveCreatorId !== $dto->requesterId);
        $isStaffCreator = $this->isStaffCreatorUser($effectiveCreatorId);

        $primaryRequester = null;
        try {
            $primaryRequester = $this->userRepository->findById($dto->requesterId);
        } catch (Throwable) {
            $primaryRequester = null;
        }
        if ($isOnBehalf && ($primaryRequester === null || !$primaryRequester->isActive || $primaryRequester->isAnonymized)) {
            throw new ValidationException(\App\Core\Translator::trans('tickets.co_requesters.errors.invalid_user'));
        }

        // F-127: Einheitliche Routing-Auflösung (CI 1st -> CI 2nd -> Vorlage -> Manuell 1st-Level -> Bereich -> Regel -> Fallback)
        $intakeService = new IncidentIntakeService(
            pdo:                     $this->pdo,
            serviceCenterRepository: $this->serviceCenterRepository,
            ticketRepository:        $this->ticketRepository,
            slaRepository:           $this->slaRepository,
        );
        $resolvedRouting = $intakeService->resolveRouting(
            ciId:                         $dto->ciId,
            catalogItemId:                $dto->catalogItemId,
            intakeAreaId:                 $dto->intakeAreaId,
            manualServiceCenterId:        $dto->serviceCenterId,
            category:                     $category,
            isStaffCreator:               $isStaffCreator,
            requesterUser:                $primaryRequester,
            canViewAllCmdb:               $isStaffCreator,
            requireExplicitServiceCenter: $dto->requireExplicitServiceCenter,
        );
        $serviceCenterId = $resolvedRouting->serviceCenterId;
        $resolvedCatalogItemId = $resolvedRouting->catalogItemId;
        $resolvedIntakeAreaId = $resolvedRouting->intakeAreaId;
        $resolvedCiId = $resolvedRouting->ciId;

        $resolvedCatalogItem = null;
        if ($resolvedCatalogItemId !== null) {
            try {
                $resolvedCatalogItem = $this->ticketRepository->findCatalogItemById($resolvedCatalogItemId);
                // Optionale Vorlagen-Kategorie im Hintergrund übernehmen, falls im Formular keine Kategorie erfasst wurde
                if ($category === '' && $resolvedCatalogItem !== null && trim($resolvedCatalogItem->category) !== '') {
                    $category = trim($resolvedCatalogItem->category);
                }
            } catch (Throwable) {}
        }

        // F-127: Unveränderlichen Erfassungs-Snapshot bei Portal-Störungen zusammenstellen
        $intakeSnapshot = null;
        if ($dto->captureIntakeSnapshot) {
            $snapshotAreaName = null;
            if ($resolvedIntakeAreaId !== null) {
                try {
                    $snapshotAreaName = (new \App\Repositories\IncidentIntakeAreaRepository($this->pdo))
                        ->findById($resolvedIntakeAreaId)?->name;
                } catch (Throwable) {
                    $snapshotAreaName = null;
                }
            }
            $snapshotCiNumber = null;
            $snapshotCiName = null;
            $snapshotCiLocation = null;
            if ($resolvedCiId !== null) {
                try {
                    $ciForSnapshot = (new \App\Repositories\CmdbRepository($this->pdo))->findById($resolvedCiId);
                    if ($ciForSnapshot !== null) {
                        $snapshotCiNumber = $ciForSnapshot->ciNumber;
                        $snapshotCiName = $ciForSnapshot->name;
                        $snapshotCiLocation = $ciForSnapshot->displayLocation();
                    }
                } catch (Throwable) {
                }
            }
            $intakeSnapshot = new \App\DTOs\TicketIntakeSnapshotDto(
                impact:            $dto->impact,
                urgency:           $dto->urgency,
                intakeAreaId:      $resolvedIntakeAreaId,
                intakeAreaName:    $snapshotAreaName,
                catalogItemId:     $resolvedCatalogItemId,
                catalogItemName:   $resolvedCatalogItem?->name,
                ciId:              $resolvedCiId,
                ciNumber:          $snapshotCiNumber,
                ciName:            $snapshotCiName,
                ciLocation:        $snapshotCiLocation,
                requesterLocation: $primaryRequester?->locationPath,
            );
        }

        $initialCoRequesterIds = $this->coRequesterService !== null
            ? $this->coRequesterService->validateInitialCoRequestersForCreation(
                primaryRequesterId:      $dto->requesterId,
                creatorUserId:           $effectiveCreatorId,
                isStaffCreator:          $isStaffCreator,
                serviceCenterId:         $serviceCenterId,
                catalogItemId:           $resolvedCatalogItemId,
                requestedCoRequesterIds: $dto->coRequesterUserIds,
            )
            : [];

        $storedAttachment = null;
        $this->pdo->beginTransaction();
        try {
            $ticketId = $this->ticketRepository->insertTicket(
                ticketNumber:    $tempNum,
                type:            TicketType::INCIDENT,
                catalogItemId:   $resolvedCatalogItemId,
                requesterId:     $dto->requesterId,
                assignedAgentId: null,
                title:           $title,
                description:     $description,
                category:        $category,
                status:          TicketStatus::NEW,
                impact:          $dto->impact,
                urgency:         $dto->urgency,
                priority:        $priority,
                customFields:    null,
                nowUtc:          $now,
                serviceCenterId: $serviceCenterId,
            );

            try {
                $this->ticketRepository->setCreatedByUserId($ticketId, $effectiveCreatorId);
            } catch (Throwable) {}

            if ($resolvedIntakeAreaId !== null) {
                $this->ticketRepository->setIntakeAreaId($ticketId, $resolvedIntakeAreaId);
            }

            if ($intakeSnapshot !== null) {
                $this->ticketRepository->setIntakeSnapshot($ticketId, $intakeSnapshot);
            }

            if ($resolvedCiId !== null) {
                try {
                    (new \App\Repositories\CmdbRepository($this->pdo))->linkTicketToAsset($ticketId, $resolvedCiId, 'affected');
                } catch (Throwable) {
                    // Minimal-Schema ohne ticket_asset_links tolerieren
                }
            }

            if ($initialCoRequesterIds !== [] && $this->coRequesterService !== null) {
                $this->coRequesterService->persistInitialCoRequestersInTransaction(
                    ticketId:                 $ticketId,
                    coRequesterUserIds:       $initialCoRequesterIds,
                    addedByUserId:            $effectiveCreatorId,
                    confidentialAcknowledged: false,
                    nowUtc:                   $now,
                );
            }

            $ticketNumber = $this->ticketRepository->assignUniqueTicketNumber($ticketId, TicketType::INCIDENT->prefix(), $now);

            // Erstanlage (Version 1, noch kein Kommentarverlauf) darf kein Kundenantwort-Flag setzen,
            // damit in der Queue weder das Badge "Kundenantwort" noch ein falscher Antwort-Akteur erscheint.
            try {
                $this->ticketRepository->recordTicketActivity(
                    ticketId:    $ticketId,
                    nowUtc:      $now,
                    authorName:  null,
                    isRequester: false,
                );
                $this->ticketRepository->markTicketReadByUser($ticketId, $effectiveCreatorId, $now);
            } catch (Throwable) {}

            if ($dto->attachment !== null && !$dto->attachment->isEmptyUpload()) {
                $storedAttachment = $this->attachmentService->storeUploadedAttachment(
                    ticketId:         $ticketId,
                    commentId:        null,
                    uploadedByUserId: $effectiveCreatorId,
                    file:             $dto->attachment,
                    isInternal:       false,
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $effectiveCreatorId,
                entityType:  'ticket',
                entityId:    $ticketId,
                action:      'incident_created',
                oldValues:   null,
                newValues:   [
                    'ticket_number'         => $ticketNumber,
                    'type'                  => TicketType::INCIDENT->value,
                    'service_center_id'     => $serviceCenterId,
                    'routing_source'        => $resolvedRouting->routingSource,
                    'ci_id'                 => $resolvedCiId,
                    'catalog_item_id'       => $resolvedCatalogItemId,
                    'intake_area_id'        => $resolvedIntakeAreaId,
                    'requester_id'          => $dto->requesterId,
                    'created_by_user_id'    => $effectiveCreatorId,
                    'on_behalf'             => $isOnBehalf,
                    'co_requester_user_ids' => $initialCoRequesterIds,
                    'title'                 => $title,
                    'category'              => $category,
                    'impact'                => $dto->impact->value,
                    'urgency'               => $dto->urgency->value,
                    'priority'              => $priority->value,
                    'status'                => TicketStatus::NEW->value,
                    'attachment'            => $storedAttachment?->originalFilename,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $createdTicket = $this->requireTicketById($ticketId);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($storedAttachment !== null) {
                $this->attachmentService->deletePhysicalFile($storedAttachment->storedUuidFilename);
            }
            throw $e;
        }

        // Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        $this->eventDispatcher->dispatch(new TicketCreatedEvent(
            ticket:      $createdTicket,
            actorUserId: $effectiveCreatorId,
            occurredAt:  $now,
            ipAddress:   $dto->ipAddress,
            userAgent:   $dto->userAgent,
        ));

        return $this->requireTicketById($ticketId);
    }

    /**
     * Erstellt einen neuen Service Request auf Basis eines Service-Katalog-Eintrags
     * inklusive JSON-Schema-Validierung, Prioritäts-Matrix, SLA-Timer-Start und Sub-Task-Generierung.
     */
    public function createServiceRequest(CreateServiceRequestDto $dto): Ticket
    {
        $catalogItem = $this->ticketRepository->findCatalogItemById($dto->catalogItemId);
        if ($catalogItem === null || !$catalogItem->isActive) {
            throw new ValidationException('Bitte eine gültige Service-Leistung aus dem Service-Katalog auswählen.', [
                'catalog_item_id' => 'Ungültiger Katalog-Eintrag',
            ]);
        }

        $title       = trim($dto->title);
        $description = trim($dto->description);

        $errors = [];
        if (strlen($title) < 5 || strlen($title) > 255) {
            $errors['title'] = 'Bitte einen aussagekräftigen Betreff (5 bis 255 Zeichen) eingeben.';
        }
        if (strlen($description) < 10) {
            $errors['description'] = 'Bitte die Anfrage und Begründung beschreiben (mindestens 10 Zeichen).';
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        // Dynamische Zusatzfelder gegen das JSON-Schema des Katalog-Eintrags validieren
        $validatedCustomFields = $this->catalogValidator->validateAndNormalize($catalogItem, $dto->customFields);

        $impact   = $catalogItem->defaultImpact;
        $priority = $this->priorityMatrix->calculatePriority($impact, $dto->urgency);
        $now      = $this->clock->now();
        $tempNum  = 'TMP-' . bin2hex(random_bytes(8));

        $serviceCenterId = $this->resolveServiceCenterId($catalogItem->id, $catalogItem->category, $dto->serviceCenterId);
        $effectiveCreatorId = ($dto->createdByUserId !== null && $dto->createdByUserId > 0)
            ? $dto->createdByUserId
            : $dto->requesterId;
        $isOnBehalf = ($effectiveCreatorId !== $dto->requesterId);
        $isStaffCreator = $this->isStaffCreatorUser($effectiveCreatorId);

        // SA-M13: Interne Katalogvorlagen (is_public = 0) dürfen nicht von reinen Endanwendern instanziiert werden
        if (!$catalogItem->isPublic && !$isStaffCreator) {
            throw new AuthorizationException('Diese interne Service-Katalogvorlage steht nur für berechtigte Bearbeiter zur Verfügung.', 403);
        }

        if ($isOnBehalf) {
            $targetPrimary = $this->userRepository->findById($dto->requesterId);
            if ($targetPrimary === null || !$targetPrimary->isActive || $targetPrimary->isAnonymized) {
                throw new ValidationException(\App\Core\Translator::trans('tickets.co_requesters.errors.invalid_user'));
            }
        }

        $initialCoRequesterIds = $this->coRequesterService !== null
            ? $this->coRequesterService->validateInitialCoRequestersForCreation(
                primaryRequesterId:      $dto->requesterId,
                creatorUserId:           $effectiveCreatorId,
                isStaffCreator:          $isStaffCreator,
                serviceCenterId:         $serviceCenterId,
                catalogItemId:           $catalogItem->id,
                requestedCoRequesterIds: $dto->coRequesterUserIds,
            )
            : [];

        $storedAttachment = null;
        $this->pdo->beginTransaction();
        try {
            $ticketId = $this->ticketRepository->insertTicket(
                ticketNumber:    $tempNum,
                type:            TicketType::SERVICE_REQUEST,
                catalogItemId:   $catalogItem->id,
                requesterId:     $dto->requesterId,
                assignedAgentId: null,
                title:           $title,
                description:     $description,
                category:        $catalogItem->category,
                status:          TicketStatus::NEW,
                impact:          $impact,
                urgency:         $dto->urgency,
                priority:        $priority,
                customFields:    $validatedCustomFields,
                nowUtc:          $now,
                serviceCenterId: $serviceCenterId,
            );

            try {
                $this->ticketRepository->setCreatedByUserId($ticketId, $effectiveCreatorId);
            } catch (Throwable) {}

            if ($initialCoRequesterIds !== [] && $this->coRequesterService !== null) {
                $this->coRequesterService->persistInitialCoRequestersInTransaction(
                    ticketId:                 $ticketId,
                    coRequesterUserIds:       $initialCoRequesterIds,
                    addedByUserId:            $effectiveCreatorId,
                    confidentialAcknowledged: false,
                    nowUtc:                   $now,
                );
            }

            $ticketNumber = $this->ticketRepository->assignUniqueTicketNumber($ticketId, TicketType::SERVICE_REQUEST->prefix(), $now);

            // Erstanlage (Version 1, noch kein Kommentarverlauf) darf kein Kundenantwort-Flag setzen,
            // damit in der Queue weder das Badge "Kundenantwort" noch ein falscher Antwort-Akteur erscheint.
            try {
                $this->ticketRepository->recordTicketActivity(
                    ticketId:    $ticketId,
                    nowUtc:      $now,
                    authorName:  null,
                    isRequester: false,
                );
                $this->ticketRepository->markTicketReadByUser($ticketId, $effectiveCreatorId, $now);
            } catch (Throwable) {}

            if ($dto->attachment !== null && !$dto->attachment->isEmptyUpload()) {
                $storedAttachment = $this->attachmentService->storeUploadedAttachment(
                    ticketId:         $ticketId,
                    commentId:        null,
                    uploadedByUserId: $effectiveCreatorId,
                    file:             $dto->attachment,
                    isInternal:       false,
                );
            }

            // CMDB-Assets automatisch verknüpfen (F-015)
            if ($this->cmdbRepository !== null) {
                foreach ($catalogItem->formSchema as $field) {
                    $fieldName = (string) ($field['name'] ?? $field['key'] ?? '');
                    $fieldType = (string) ($field['type'] ?? '');
                    if ($fieldType === CustomFieldType::CMDB_CI->value && !empty($validatedCustomFields[$fieldName])) {
                        $ciId = (int) $validatedCustomFields[$fieldName];
                        if ($ciId > 0) {
                            $this->cmdbRepository->linkTicketToAsset($ticketId, $ciId, 'affected');
                        }
                    }
                }
            }

            // Mehrstufige Genehmigungsworkflows initialisieren (F-015)
            if ($this->approvalWorkflowService !== null) {
                $this->approvalWorkflowService->initializeApprovalsForTicket(
                    ticketId:         $ticketId,
                    type:             TicketType::SERVICE_REQUEST,
                    requiresApproval: $catalogItem->requiresApproval,
                    catalogItem:      $catalogItem,
                    customFields:     $validatedCustomFields,
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $effectiveCreatorId,
                entityType:  'ticket',
                entityId:    $ticketId,
                action:      'service_request_created',
                oldValues:   null,
                newValues:   [
                    'ticket_number'         => $ticketNumber,
                    'type'                  => TicketType::SERVICE_REQUEST->value,
                    'service_center_id'     => $serviceCenterId,
                    'requester_id'          => $dto->requesterId,
                    'created_by_user_id'    => $effectiveCreatorId,
                    'on_behalf'             => $isOnBehalf,
                    'co_requester_user_ids' => $initialCoRequesterIds,
                    'catalog_item_id'       => $catalogItem->id,
                    'catalog_name'          => $catalogItem->name,
                    'title'                 => $title,
                    'priority'              => $priority->value,
                    'custom_fields'         => $validatedCustomFields,
                    'attachment'            => $storedAttachment?->originalFilename,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $createdTicket = $this->requireTicketById($ticketId);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($storedAttachment !== null) {
                $this->attachmentService->deletePhysicalFile($storedAttachment->storedUuidFilename);
            }
            throw $e;
        }

        // Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        $this->eventDispatcher->dispatch(new TicketCreatedEvent(
            ticket:      $createdTicket,
            actorUserId: $effectiveCreatorId,
            occurredAt:  $now,
            ipAddress:   $dto->ipAddress,
            userAgent:   $dto->userAgent,
        ));

        return $this->requireTicketById($ticketId);
    }

    // =========================================================================
    // 3. STATUSÜBERGÄNGE, PRIORITÄTS-/SLA-OVERRIDE, SUBTASKS & ZUWEISUNG
    // =========================================================================

    /**
     * Führt einen Statuswechsel über die TicketStateMachine unter Prüfung von Pflichtfeldern
     * und Optimistic Locking durch, feuert TicketStatusChangedEvent (SLA-Pause, Child-Vererbung, Mail-Queue)
     * und protokolliert alles atomar in derselben DB-Transaktion.
     */
    public function changeStatus(ChangeTicketStatusDto $dto): Ticket
    {
        $ticket = $this->requireTicketById($dto->ticketId);
        $this->assertConfidentialAccess($ticket, $dto->actorUserId);

        $isAnyRequester = $this->isUserRequesterOrCoRequester($ticket, $dto->actorUserId);
        $hasStaffCenterAccess = $this->hasConfidentialStaffAccess($ticket, $dto->actorUserId)
            && $this->hasRegularStaffCenterMembership($ticket, $dto->actorUserId, $dto->actorRole);
        if ((!$dto->actorRole->isStaff() || !$hasStaffCenterAccess) && !$isAnyRequester) {
            throw new AuthorizationException('Du bist nicht berechtigt, den Status dieses Tickets zu ändern.');
        }

        // Ohne Staff-Center-Zugriff handeln Haupt- & Mitmelder (unabhängig von ihrer Basisrolle, z. B. Approver oder Staff eines fremden Centers) mit Requester-Rechten; Revisor bleibt stets Read-Only
        $effectiveRole = $dto->actorRole === UserRole::REVISOR
            ? UserRole::REVISOR
            : ((!$hasStaffCenterAccess && $isAnyRequester) ? UserRole::REQUESTER : $dto->actorRole);

        // Harte Abschlusssperre (F-077): Tickets mit offenen Genehmigungen dürfen nicht gelöst/geschlossen werden
        if (
            in_array($dto->targetStatus, [TicketStatus::RESOLVED, TicketStatus::CLOSED], true)
            && $this->approvalWorkflowService !== null
            && $this->approvalWorkflowService->hasPendingApprovalsForTicket($ticket->id)
        ) {
            throw new ValidationException(\App\Core\Translator::trans('tickets.adhoc_approval.errors.closure_blocked_pending'));
        }

        $this->stateMachine->assertTransitionAllowed(
            from:                      $ticket->status,
            to:                        $dto->targetStatus,
            role:                      $effectiveRole,
            resolutionSummary:         $dto->resolutionSummary,
            comment:                   $dto->comment,
            existingResolutionSummary: $ticket->resolutionSummary,
        );

        // Optionale Pflicht-Wiedervorlage bei Wechsel in Warten-Status prüfen (F-122)
        if ($effectiveRole->isStaff() && !$effectiveRole->isReadOnly()) {
            $this->resolveFollowUpService()->assertPendingFollowUpRequirement(
                ticket:         $ticket,
                targetStatus:   $dto->targetStatus,
                inlineDueAtUtc: $dto->followUpDueAtUtc,
            );
        }

        $now = $this->clock->now();

        $resolutionSummary = $ticket->resolutionSummary;
        if ($dto->resolutionSummary !== null && trim($dto->resolutionSummary) !== '') {
            $resolutionSummary = trim($dto->resolutionSummary);
        }

        $resolvedAt = $ticket->resolvedAt;
        $closedAt   = $ticket->closedAt;

        if ($dto->targetStatus === TicketStatus::RESOLVED) {
            $resolvedAt = $now;
            $closedAt   = null;
        } elseif ($dto->targetStatus === TicketStatus::CLOSED) {
            $resolvedAt ??= $now;
            $closedAt   = $now;
        } elseif ($dto->targetStatus->isOpen() && in_array($ticket->status, [TicketStatus::RESOLVED, TicketStatus::CLOSED], true)) {
            // Wiedereröffnung nach Lösung/Schließung setzt resolvedAt und closedAt zurück
            $resolvedAt = null;
            $closedAt   = null;
        }

        $cleanComment = trim((string) $dto->comment);
        $isInternalComment = $effectiveRole->isStaff() ? $dto->isInternalComment : false;

        $this->pdo->beginTransaction();
        try {
            $updated = $this->ticketRepository->updateStatusWithOptimisticLock(
                ticketId:          $ticket->id,
                newStatus:         $dto->targetStatus,
                resolutionSummary: $resolutionSummary,
                resolvedAtUtc:     $resolvedAt,
                closedAtUtc:       $closedAt,
                expectedVersion:   $dto->expectedVersion,
                nowUtc:            $now,
            );

            if (!$updated) {
                throw new ConflictException(
                    'Bearbeitungskonflikt (HTTP 409): Das Ticket wurde zwischenzeitlich von einem anderen Bearbeiter aktualisiert. Bitte Seite neu laden.'
                );
            }

            // Neue Gelöst-Phase oder Wiedereröffnung startet den Auto-Close-Vorwarnzyklus sauber neu (auto_close_exempt bleibt erhalten, F-112)
            if (
                $dto->targetStatus === TicketStatus::RESOLVED
                || ($dto->targetStatus->isOpen() && in_array($ticket->status, [TicketStatus::RESOLVED, TicketStatus::CLOSED], true))
            ) {
                $this->ticketRepository->clearAutoCloseWarningSentAt($ticket->id);
            }

            // Wiedervorlage-Lebenszyklus atomar mit Statuswechsel synchronisieren (F-122)
            $followUpSvc = $this->resolveFollowUpService();
            if (!$dto->targetStatus->isOpen()) {
                $followUpSvc->autoResolveOnTicketClosure(
                    ticketId:     $ticket->id,
                    targetStatus: $dto->targetStatus,
                    actorUserId:  $dto->actorUserId,
                    ipAddress:    $dto->ipAddress,
                    userAgent:    $dto->userAgent,
                    nowUtc:       $now,
                );
            } elseif ($dto->followUpDueAtUtc !== null && $effectiveRole->isStaff() && !$effectiveRole->isReadOnly()) {
                $fuCfg = $followUpSvc->getConfiguration();
                $followUpSvc->setOrUpdateFollowUp(new SetTicketFollowUpDto(
                    ticketId:        $ticket->id,
                    dueAtUtc:        $dto->followUpDueAtUtc,
                    note:            $dto->followUpNote,
                    autoResumeOnDue: $dto->followUpAutoResume ?? $fuCfg->defaultAutoResume,
                    cancelOnReply:   $dto->followUpCancelOnReply ?? $fuCfg->defaultCancelOnReply,
                    actorUserId:     $dto->actorUserId,
                    actorRole:       $effectiveRole,
                    ipAddress:       $dto->ipAddress,
                    userAgent:       $dto->userAgent,
                ), skipAccessCheck: true);
            }

            if ($cleanComment !== '') {
                $this->ticketRepository->insertComment(
                    ticketId:   $ticket->id,
                    authorId:   $dto->actorUserId,
                    body:       $cleanComment,
                    isInternal: $isInternalComment,
                    nowUtc:     $now,
                );
            }

            $actorName = null;
            try {
                $actorUser = $this->userRepository->findById($dto->actorUserId);
                $actorName = $actorUser?->fullName();
            } catch (Throwable) {}

            // Nur echte Melder-Statuswechsel (ohne Staff-Center-Hoheit) markieren eine Kundenantwort
            $isRequesterAction = ($effectiveRole === UserRole::REQUESTER);
            try {
                $this->ticketRepository->recordTicketActivity(
                    ticketId:    $ticket->id,
                    nowUtc:      $now,
                    authorName:  $actorName,
                    isRequester: $isRequesterAction,
                );
                $this->ticketRepository->markTicketReadByUser($ticket->id, $dto->actorUserId, $now);
            } catch (Throwable) {}

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'status_changed',
                oldValues:   [
                    'status'             => $ticket->status->value,
                    'resolution_summary' => $ticket->resolutionSummary,
                    'version'            => $ticket->version,
                ],
                newValues:   [
                    'status'             => $dto->targetStatus->value,
                    'resolution_summary' => $resolutionSummary,
                    'sla_paused'         => $dto->targetStatus->pausesSla(),
                    'version'            => $ticket->version + 1,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $updatedTicket = $this->requireTicketById($ticket->id);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        $this->eventDispatcher->dispatch(new TicketStatusChangedEvent(
            ticket:         $updatedTicket,
            previousStatus: $ticket->status,
            newStatus:      $dto->targetStatus,
            actorUserId:    $dto->actorUserId,
            comment:        $cleanComment !== '' ? $cleanComment : null,
            occurredAt:     $now,
            ipAddress:      $dto->ipAddress,
            userAgent:      $dto->userAgent,
        ));

        return $this->requireTicketById($ticket->id);
    }

    /**
     * Übersteuert Auswirkung (Impact), Dringlichkeit (Urgency) sowie das resultierende
     * SLA-Profil mit Pflichtbegründung (Berechtigung sla.override) unter Optimistic Locking.
     */
    public function overridePriorityAndSla(OverrideTicketPriorityDto $dto): Ticket
    {
        if (!$dto->actorRole->isStaff()) {
            throw new AuthorizationException('Nur berechtigte IT-Verantwortliche dürfen die Prioritäts-Matrix übersteuern.');
        }

        $reason = trim($dto->reason);
        if (strlen($reason) < 10) {
            throw new ValidationException('Für eine SLA-/Prioritäts-Übersteuerung ist eine revisionssichere Pflichtbegründung (mindestens 10 Zeichen) erforderlich.');
        }

        $ticket      = $this->requireTicketById($dto->ticketId);
        $this->assertConfidentialAccess($ticket, $dto->actorUserId, true);

        // F-095: SC-gebundene Teamlead-Prüfung für sla.override (echter System-Admin oder SC-Lead)
        if ($this->scopeService !== null || $this->serviceCenterRepository !== null) {
            $actorUser     = $this->userRepository->findById($dto->actorUserId);
            $actorRoleSlug = $actorUser?->roleSlug ?? $dto->actorRole->value;
            $isRevisor     = $actorUser !== null && $actorUser->role->isReadOnly();
            if ($isRevisor) {
                throw new AuthorizationException('Schreibschutz aktiv: Prüfer dürfen keine SLA- oder Prioritäts-Übersteuerungen vornehmen.');
            }
            if ($actorRoleSlug !== 'admin') {
                if ($this->scopeService !== null) {
                    $perms = $actorUser !== null ? $this->userRepository->findPermissionSlugsByRoleId($actorUser->roleId) : null;
                    $this->scopeService->assertCanLeadCenter(
                        userId:             $dto->actorUserId,
                        roleSlug:           $actorRoleSlug,
                        serviceCenterId:    $ticket->serviceCenterId,
                        requiredPermission: 'sla.override',
                        permissions:        $perms,
                        isReadOnlyRevisor:  false,
                    );
                } elseif ($ticket->serviceCenterId > 0) {
                    if (!$this->serviceCenterRepository->isUserLeadOfCenter($ticket->serviceCenterId, $dto->actorUserId)) {
                        throw new AuthorizationException(
                            'Du bist in diesem Service-Center nicht als Teamleitung eingetragen und darfst hier keine Prioritäten oder SLAs übersteuern.'
                        );
                    }
                }
            }
        }

        $now         = $this->clock->now();

        // Fristfrei-Logik (F-029): Im Standard fristfrei bleiben, auf Wunsch per enableSla reaktivierbar
        $isExempt = $ticket->isSlaExempt;
        if ($isExempt && $dto->enableSla === true) {
            $isExempt = false;
        }

        if ($isExempt) {
            $calculationPriority = $this->priorityMatrix->calculatePriority($dto->impact, $dto->urgency);
            $newSlaProfileId     = null;
            $newSlaProfileName   = null;
            $firstResponseDueAt  = null;
            $newResolutionDueAt  = null;
        } else {
            $calculation = $this->priorityMatrix->determinePriorityAndSla(
                impact:           $dto->impact,
                urgency:          $dto->urgency,
                referenceTimeUtc: $ticket->createdAt,
            );
            $calculationPriority = $calculation->priority;
            $newSlaProfileId     = $calculation->slaProfile?->id;
            $newSlaProfileName   = $calculation->slaProfile?->name;
            $firstResponseDueAt  = $calculation->firstResponseDueAt;
            $newResolutionDueAt  = $calculation->resolutionDueAt;

            if ($newResolutionDueAt !== null && $calculation->slaProfile !== null && $ticket->slaPausedSeconds > 0) {
                $holidays = $this->slaRepository->findHolidaysByCalendar($calculation->slaProfile->calendarCode);
                $newResolutionDueAt = $this->slaCalculator->addNetBusinessSeconds(
                    startUtc:        $newResolutionDueAt,
                    netSecondsToAdd: $ticket->slaPausedSeconds,
                    profile:         $calculation->slaProfile,
                    holidays:        $holidays,
                );
            }
        }

        $this->pdo->beginTransaction();
        try {
            $updated = $this->ticketRepository->updatePriorityAndSlaWithOptimisticLock(
                ticketId:             $ticket->id,
                impact:               $dto->impact,
                urgency:              $dto->urgency,
                priority:             $calculationPriority,
                slaProfileId:         $newSlaProfileId,
                firstResponseDueAtUtc: $firstResponseDueAt,
                resolutionDueAtUtc:   $newResolutionDueAt,
                expectedVersion:      $dto->expectedVersion,
                nowUtc:               $now,
                isSlaExempt:          $isExempt,
            );

            if (!$updated) {
                throw new ConflictException(
                    'Bearbeitungskonflikt (HTTP 409): Das Ticket wurde zwischenzeitlich von einem anderen Bearbeiter geändert.'
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'priority_sla_overridden',
                oldValues:   [
                    'impact'            => $ticket->impact->value,
                    'urgency'           => $ticket->urgency->value,
                    'priority'          => $ticket->priority->value,
                    'sla_profile_id'    => $ticket->slaProfileId,
                    'is_sla_exempt'     => $ticket->isSlaExempt,
                    'resolution_due_at' => $ticket->resolutionDueAt?->format('Y-m-d H:i:s'),
                    'version'           => $ticket->version,
                ],
                newValues:   [
                    'impact'            => $dto->impact->value,
                    'urgency'           => $dto->urgency->value,
                    'priority'          => $calculationPriority->value,
                    'sla_profile_id'    => $newSlaProfileId,
                    'sla_profile_name'  => $newSlaProfileName,
                    'is_sla_exempt'     => $isExempt,
                    'resolution_due_at' => $newResolutionDueAt?->format('Y-m-d H:i:s'),
                    'reason'            => $reason,
                    'version'           => $ticket->version + 1,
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

        return $this->requireTicketById($ticket->id);
    }

    /**
     * Schaltet den Erledigungsstatus einer automatisch generierten Teilaufgabe (Sub-Task) um.
     */
    public function toggleSubtask(
        int $ticketId,
        int $subtaskId,
        int $actorUserId,
        UserRole $actorRole,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): TicketSubtask {
        if (!$actorRole->isStaff()) {
            throw new AuthorizationException('Nur IT-Service-Desk-Mitarbeiter dürfen Teilaufgaben (Sub-Tasks) abhaken.');
        }

        $ticket  = $this->requireTicketById($ticketId);
        $this->assertStaffCenterWriteAccess($ticket, $actorUserId, $actorRole);
        $subtask = $this->slaRepository->findSubtaskById($subtaskId);
        if ($subtask === null || $subtask->ticketId !== $ticket->id) {
            throw new NotFoundException('Die angeforderte Teilaufgabe existiert nicht.');
        }

        $newCompletedState = !$subtask->isCompleted;
        $now               = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->slaRepository->updateSubtaskCompletion(
                subtaskId:         $subtask->id,
                isCompleted:       $newCompletedState,
                completedByUserId: $actorUserId,
                completedAtUtc:    $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'subtask_toggled',
                oldValues:   [
                    'subtask_id'   => $subtask->id,
                    'is_completed' => $subtask->isCompleted,
                ],
                newValues:   [
                    'subtask_id'     => $subtask->id,
                    'title'          => $subtask->title,
                    'assigned_group' => $subtask->assignedGroup,
                    'is_completed'   => $newCompletedState,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            if ($newCompletedState && $this->approvalWorkflowService !== null) {
                $this->approvalWorkflowService->handleStepCompletion('ticket_subtask', $subtask->id, $actorUserId);
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->slaRepository->findSubtaskById($subtask->id)
            ?? throw new RuntimeException('Aktualisierte Teilaufgabe konnte nicht geladen werden.');
    }

    /**
     * Weist ein Ticket einem Agenten zu (oder hebt die Zuweisung auf) unter Prüfung von Optimistic Locking.
     */
    public function assignAgent(AssignTicketDto $dto): Ticket
    {
        if (!$dto->actorRole->isStaff()) {
            throw new AuthorizationException('Nur IT-Service-Desk-Mitarbeiter dürfen Ticket-Zuweisungen ändern.');
        }

        $ticket = $this->requireTicketById($dto->ticketId);
        $this->assertStaffCenterWriteAccess($ticket, $dto->actorUserId, $dto->actorRole);

        $targetAgentName = null;
        if ($dto->assignedAgentId !== null) {
            $agent = $this->userRepository->findById($dto->assignedAgentId);
            if ($agent === null || !$agent->isActive || !$agent->role->isStaff()) {
                throw new ValidationException('Der ausgewählte Bearbeiter ist ungültig oder kein aktiver IT-Agent.');
            }
            $targetAgentName = $agent->fullName();
        }

        $newStatus = $ticket->status;
        if ($dto->assignedAgentId !== null && $ticket->status === TicketStatus::NEW) {
            $newStatus = TicketStatus::ASSIGNED;
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $updated = $this->ticketRepository->updateAssignmentWithOptimisticLock(
                ticketId:        $ticket->id,
                assignedAgentId: $dto->assignedAgentId,
                newStatus:       $newStatus,
                expectedVersion: $dto->expectedVersion,
                nowUtc:          $now,
            );

            if (!$updated) {
                throw new ConflictException(
                    'Bearbeitungskonflikt (HTTP 409): Das Ticket wurde zwischenzeitlich von einem anderen Bearbeiter geändert.'
                );
            }

            if ($ticket->firstRespondedAt === null && $dto->assignedAgentId !== null) {
                $this->ticketRepository->markFirstResponded($ticket->id, $now);
            }

            $actorName = null;
            try {
                $actorUser = $this->userRepository->findById($dto->actorUserId);
                $actorName = $actorUser?->fullName();
            } catch (Throwable) {}

            try {
                $this->ticketRepository->recordTicketActivity(
                    ticketId:    $ticket->id,
                    nowUtc:      $now,
                    authorName:  $actorName,
                    isRequester: false,
                );
                $this->ticketRepository->markTicketReadByUser($ticket->id, $dto->actorUserId, $now);
            } catch (Throwable) {}

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'assigned',
                oldValues:   [
                    'assigned_agent_id'   => $ticket->assignedAgentId,
                    'assigned_agent_name' => $ticket->assignedAgentName,
                    'status'              => $ticket->status->value,
                    'version'             => $ticket->version,
                ],
                newValues:   [
                    'assigned_agent_id'   => $dto->assignedAgentId,
                    'assigned_agent_name' => $targetAgentName,
                    'status'              => $newStatus->value,
                    'version'             => $ticket->version + 1,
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

        $fresh = $this->requireTicketById($ticket->id);

        if ($dto->assignedAgentId !== null && $dto->assignedAgentId !== $ticket->assignedAgentId && isset($agent) && $agent !== null) {
            $this->eventDispatcher->dispatch(new TicketAssignedEvent(
                ticket:        $fresh,
                assignedAgent: $agent,
                actorUserId:   $dto->actorUserId,
                occurredAt:    $now,
                ipAddress:     $dto->ipAddress,
                userAgent:     $dto->userAgent,
            ));
        }

        return $fresh;
    }

    // =========================================================================
    // 4. KOMMENTARE, DATEIANHÄNGE, COLLISION-HEARTBEAT & ROUTING
    // =========================================================================

    /**
     * Fügt eine öffentliche Kunden-Nachricht oder eine interne Agenten-Notiz (optional mit Dateianhang) hinzu.
     */
    public function addComment(AddTicketCommentDto $dto): TicketComment
    {
        $ticket = $this->requireTicketById($dto->ticketId);

        $isAnyRequester = !$dto->isEmail && $this->isUserRequesterOrCoRequester($ticket, $dto->authorId);
        $hasRegularStaffAccess = $dto->isEmail
            ? true
            : ($this->hasConfidentialStaffAccess($ticket, $dto->authorId) && $this->hasRegularStaffCenterMembership($ticket, $dto->authorId, $dto->authorRole));
        $isActiveCollaborator = !$dto->isEmail && !$isAnyRequester
            && $this->collaborationService !== null
            && $this->collaborationService->isUserActiveCollaboratorOnTicket($ticket->id, $dto->authorId, $ticket->requesterId);
        $effectiveRoleSlug = $dto->authorRoleSlug ?? $dto->authorRole->value;
        $isActiveApprover = !$dto->isEmail && !$isAnyRequester
            && $this->approvalWorkflowService !== null
            && $this->approvalWorkflowService->isUserAuthorizedApproverForTicket($ticket->id, $dto->authorId, $effectiveRoleSlug);
        $hasInvolvementAccess = $isActiveCollaborator || $isActiveApprover;

        if (!$dto->isEmail && !$hasInvolvementAccess) {
            $this->assertConfidentialAccess($ticket, $dto->authorId);
        }

        if (!$dto->isEmail && !$hasRegularStaffAccess && !$hasInvolvementAccess && !$isAnyRequester) {
            throw new AuthorizationException('Du bist nicht berechtigt, dieses Ticket zu kommentieren.');
        }

        $effectiveIsInternal = $dto->isInternal || ($dto->isEmail && $dto->participantRole === 'third_party');

        if (!$dto->isEmail && $hasInvolvementAccess && !$hasRegularStaffAccess && !$isAnyRequester && !$effectiveIsInternal) {
            throw new AuthorizationException(\App\Core\Translator::trans('tickets.collaboration.errors.internal_only_for_collaborator'));
        }

        if ($dto->isInternal && !$dto->isEmail && !$hasRegularStaffAccess && !$hasInvolvementAccess) {
            throw new AuthorizationException('Nur IT-Support-Bearbeiter mit Center-Berechtigung dürfen interne Agenten-Notizen verfassen.');
        }

        $body = trim($dto->body);
        $hasAttachment = $dto->attachment !== null && !$dto->attachment->isEmptyUpload();

        if ($body === '' && !$hasAttachment) {
            throw new ValidationException('Bitte einen Nachrichtentext eingeben oder eine Datei anhängen.');
        }

        if ($body === '' && $hasAttachment) {
            $body = '[Dateianhang hochgeladen: ' . $dto->attachment->originalName . ']';
        }

        $now = $this->clock->now();
        $storedAttachment = null;

        $this->pdo->beginTransaction();
        try {
            $commentId = $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $dto->authorId,
                body:       $body,
                isInternal: $effectiveIsInternal,
                nowUtc:     $now,
            );

            if ($dto->isEmail && $dto->emailId !== null) {
                $this->ticketRepository->updateCommentEmailId($commentId, $dto->emailId);
            }

            if ($hasAttachment && $dto->attachment !== null) {
                $storedAttachment = $this->attachmentService->storeUploadedAttachment(
                    ticketId:         $ticket->id,
                    commentId:        $commentId,
                    uploadedByUserId: $dto->authorId,
                    file:             $dto->attachment,
                    isInternal:       $effectiveIsInternal,
                );
            }

            if ($dto->authorRole->isStaff() && !$effectiveIsInternal && $ticket->firstRespondedAt === null) {
                $this->ticketRepository->markFirstResponded($ticket->id, $now);
            }

            // Auto-Resume nur für verifizierte Teilnehmer (F-118):
            // - PENDING_CUSTOMER / RESOLVED ausschließlich durch Melder oder Mitmelder
            // - PENDING_VENDOR zusätzlich durch aktiv angeschriebene Thread-Kontakte (known_contact)
            // - Unbekannte Dritte (third_party / interne Notiz) ändern niemals den Ticketstatus
            $isVerifiedRequesterRole = $isAnyRequester || ($dto->isEmail && in_array($dto->participantRole, ['requester', 'co_requester', null], true));
            $canResumeVendorRole     = $dto->isEmail && $dto->participantRole !== 'third_party';
            $autoResumed = false;
            $previousPendingStatus = null;
            $resetResolutionTimestamps = false;
            if (!$effectiveIsInternal) {
                if ($ticket->status === TicketStatus::PENDING_CUSTOMER && $isVerifiedRequesterRole) {
                    $previousPendingStatus = TicketStatus::PENDING_CUSTOMER;
                } elseif ($ticket->status === TicketStatus::PENDING_VENDOR && $canResumeVendorRole) {
                    $previousPendingStatus = TicketStatus::PENDING_VENDOR;
                } elseif (
                    $ticket->status === TicketStatus::RESOLVED
                    && $isVerifiedRequesterRole
                    && $this->stateMachine->canTransition(TicketStatus::RESOLVED, TicketStatus::IN_PROGRESS, UserRole::REQUESTER)
                ) {
                    $previousPendingStatus = TicketStatus::RESOLVED;
                    $resetResolutionTimestamps = true;
                }
            }

            if ($previousPendingStatus !== null) {
                $this->ticketRepository->updateStatusWithOptimisticLock(
                    ticketId:          $ticket->id,
                    newStatus:         TicketStatus::IN_PROGRESS,
                    resolutionSummary: $ticket->resolutionSummary,
                    resolvedAtUtc:     $resetResolutionTimestamps ? null : $ticket->resolvedAt,
                    closedAtUtc:       $resetResolutionTimestamps ? null : $ticket->closedAt,
                    expectedVersion:   $ticket->version,
                    nowUtc:            $now,
                );
                if ($resetResolutionTimestamps) {
                    $this->ticketRepository->clearAutoCloseWarningSentAt($ticket->id);
                }
                $autoResumed = true;
            }

            $isStaffAuthor = $dto->authorRole->isStaff();
            $isRequesterAction = !$effectiveIsInternal
                && ($dto->participantRole !== 'third_party')
                && (!$isStaffAuthor || $dto->isEmail || $isAnyRequester);
            $authorName = null;
            if ($dto->authorId > 0) {
                try {
                    $authorUser = $this->userRepository->findById($dto->authorId);
                    $authorName = $authorUser?->fullName();
                } catch (Throwable) {}
            }
            if ($authorName === null) {
                $authorName = $isRequesterAction ? $ticket->requesterName : 'Support-Team';
            }

            try {
                $this->ticketRepository->recordTicketActivity(
                    ticketId:    $ticket->id,
                    nowUtc:      $now,
                    authorName:  $authorName,
                    isRequester: $isRequesterAction,
                );

                if ($dto->authorId > 0) {
                    $this->ticketRepository->markTicketReadByUser($ticket->id, $dto->authorId, $now);
                }
            } catch (Throwable) {}

            // Eingehende verifizierte Antworten (Melder, Mitmelder, known_contact) heben optional aktive Wiedervorlagen auf (F-122)
            if (!$effectiveIsInternal) {
                $replyParticipantRole = $dto->isEmail
                    ? ($dto->participantRole ?? 'requester')
                    : (($isAnyRequester && (!$dto->authorRole->isStaff() || !$hasRegularStaffAccess)) ? 'requester' : 'staff');
                if (in_array($replyParticipantRole, ['requester', 'co_requester', 'known_contact'], true)) {
                    $this->resolveFollowUpService()->handleIncomingExternalReply(
                        ticketId:        $ticket->id,
                        actorUserId:     $dto->authorId > 0 ? $dto->authorId : null,
                        participantRole: $replyParticipantRole,
                        actorName:       $authorName,
                        ipAddress:       $dto->ipAddress,
                        userAgent:       $dto->userAgent,
                        nowUtc:          $now,
                    );
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->authorId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      $effectiveIsInternal ? 'internal_note_added' : 'public_comment_added',
                oldValues:   $autoResumed && $previousPendingStatus !== null ? ['status' => $previousPendingStatus->value] : null,
                newValues:   [
                    'comment_id'          => $commentId,
                    'is_internal'         => $effectiveIsInternal,
                    'is_email'            => $dto->isEmail,
                    'email_id'            => $dto->emailId,
                    'participant_role'    => $dto->participantRole,
                    'attachment_filename' => $storedAttachment?->originalFilename,
                    'auto_resumed_status' => $autoResumed ? TicketStatus::IN_PROGRESS->value : null,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $resumedTicket = null;
            if ($autoResumed && $previousPendingStatus !== null) {
                $resumedTicket = $this->requireTicketById($ticket->id);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($storedAttachment !== null) {
                $this->attachmentService->deletePhysicalFile($storedAttachment->storedUuidFilename);
            }
            throw $e;
        }

        // Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        if ($autoResumed && $previousPendingStatus !== null && $resumedTicket !== null) {
            $this->eventDispatcher->dispatch(new TicketStatusChangedEvent(
                ticket:         $resumedTicket,
                previousStatus: $previousPendingStatus,
                newStatus:      TicketStatus::IN_PROGRESS,
                actorUserId:    $dto->authorId,
                comment:        $body,
                occurredAt:     $now,
                ipAddress:      $dto->ipAddress,
                userAgent:      $dto->userAgent,
            ));
        }

        $comments = $this->ticketRepository->findCommentsByTicketId($ticket->id, true);
        foreach ($comments as $comment) {
            if ($comment->id === $commentId) {
                // Öffentliche Portal-Kommentare benachrichtigen die jeweils übrigen Melder (F-114);
                // bei automatischer Wiedereröffnung/Resume informiert bereits TicketStatusChangedEvent.
                if (!$dto->isInternal && !$dto->isEmail && !$autoResumed) {
                    try {
                        $freshTicket = $this->ticketRepository->findById($ticket->id) ?? $ticket;
                        $this->eventDispatcher->dispatch(new TicketCommentedEvent(
                            ticket:        $freshTicket,
                            comment:       $comment,
                            authorUserId:  $dto->authorId > 0 ? $dto->authorId : null,
                            authorName:    $authorName ?? $comment->authorName,
                            isStaffAuthor: $isStaffAuthor && !$isAnyRequester,
                            isEmail:       false,
                            occurredAt:    $now,
                        ));
                    } catch (Throwable) {
                    }
                }
                return $comment;
            }
        }

        throw new RuntimeException('Erstellter Kommentar konnte nicht geladen werden.');
    }

    /**
     * Prüft Berechtigungen zum Datei-Download (insb. Schutz interner Anhänge vor Requestern)
     * und gibt das TicketAttachment samt sicherem Dateipfad außerhalb von public/ zurück.
     *
     * @return array{attachment: TicketAttachment, absolutePath: string}
     */
    public function getAuthorizedAttachmentForDownload(
        int $ticketId,
        int $attachmentId,
        int $viewerUserId,
        UserRole $viewerRole,
        bool $canViewAll,
        ?string $viewerRoleSlug = null,
    ): array {
        $ticket = $this->requireTicketById($ticketId);
        $roleSlug = $viewerRoleSlug ?? $viewerRole->value;

        $isAnyRequester = $this->isUserRequesterOrCoRequester($ticket, $viewerUserId);
        $hasStaffCenterAccess = $this->hasConfidentialStaffAccess($ticket, $viewerUserId)
            && $this->hasRegularStaffCenterMembership($ticket, $viewerUserId, $viewerRole);
        $isActiveCollaborator = !$isAnyRequester
            && $this->collaborationService !== null
            && $this->collaborationService->isUserActiveCollaboratorOnTicket($ticket->id, $viewerUserId, $ticket->requesterId);
        $isActiveApprover = !$isAnyRequester
            && $this->approvalWorkflowService !== null
            && $this->approvalWorkflowService->isUserAuthorizedApproverForTicket($ticket->id, $viewerUserId, $roleSlug);
        $hasInvolvementAccess = $isActiveCollaborator || $isActiveApprover;

        if (!$hasInvolvementAccess) {
            if (!$canViewAll && !$isAnyRequester) {
                throw new AuthorizationException('Zugriff auf diesen Dateianhang verweigert.');
            }
            $this->assertConfidentialAccess($ticket, $viewerUserId);
        }

        $attachment = $this->ticketRepository->findAttachmentById($attachmentId);
        if ($attachment === null || $attachment->ticketId !== $ticket->id) {
            throw new NotFoundException('Dateianhang wurde nicht gefunden.');
        }

        $canSeeInternal = $hasInvolvementAccess
            || $hasStaffCenterAccess
            || ($viewerRole === UserRole::REVISOR && $this->hasConfidentialStaffAccess($ticket, $viewerUserId));
        if ($attachment->isInternal && !$canSeeInternal) {
            throw new AuthorizationException('Zugriff verweigert: Dieser Dateianhang gehört zu einer internen Agenten-Notiz.');
        }

        $absolutePath = $this->attachmentService->resolveAbsoluteFilePath($attachment);
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            throw new NotFoundException('Die physische Datei des Anhangs ist auf dem Speichersystem nicht verfügbar.');
        }

        return [
            'attachment'   => $attachment,
            'absolutePath' => $absolutePath,
        ];
    }

    /**
     * Verarbeitet einen Agent-Collision-Detection-Heartbeat und gibt andere aktive Bearbeiter
     * sowie den aktuellen Versionsstand (für Optimistic-Locking-Warnungen) zurück.
     *
     * @return array{activeLocks: list<TicketLock>, currentVersion: int, currentStatus: string, isOutdated: bool}
     */
    public function recordHeartbeatAndDetectCollisions(
        TicketHeartbeatDto $dto,
        UserRole $viewerRole,
        bool $canViewAll,
        ?bool $forceCleanup = null,
    ): array {
        $ticket = $this->requireTicketById($dto->ticketId);

        if (!$canViewAll && !$this->isUserRequesterOrCoRequester($ticket, $dto->userId)) {
            throw new AuthorizationException('Keine Berechtigung für dieses Ticket.');
        }
        $this->assertConfidentialAccess($ticket, $dto->userId);

        $now       = $this->clock->now();
        $threshold = $now->modify('-' . self::HEARTBEAT_TTL_SECONDS . ' seconds');

        // Entlastet Schreibsperren auf ticket_locks (F-123): abgelaufene Einträge werden bereits in
        // findActiveLocksForTicket() herausgefiltert; globales DELETE läuft probabilistisch + im CLI-Worker.
        $shouldCleanup = $forceCleanup ?? (random_int(1, self::HEARTBEAT_CLEANUP_PROBABILITY_DIVISOR) === 1);
        if ($shouldCleanup) {
            $this->ticketRepository->deleteExpiredHeartbeats($threshold);
        }

        if (!$viewerRole->isReadOnly()) {
            $this->ticketRepository->upsertHeartbeat(
                ticketId: $ticket->id,
                userId:   $dto->userId,
                mode:     $dto->mode,
                nowUtc:   $now,
            );
        }

        $activeLocks = $this->ticketRepository->findActiveLocksForTicket(
            ticketId:      $ticket->id,
            excludeUserId: $dto->userId,
            thresholdUtc:  $threshold,
        );

        return [
            'activeLocks'   => $activeLocks,
            'currentVersion'=> $ticket->version,
            'currentStatus' => $ticket->status->label(),
            'isOutdated'    => $dto->clientVersion > 0 && $ticket->version !== $dto->clientVersion,
        ];
    }

    /**
     * Erstellt ein Change- oder Problem-Ticket (Meilenstein 4).
     */
    public function createProblemOrChange(
        CreateProblemOrChangeDto $dto,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): Ticket {
        $title = trim($dto->title);
        $description = trim($dto->description);
        $category = trim($dto->category);

        if ($title === '') {
            throw new ValidationException('Bitte einen aussagekräftigen Titel angeben.');
        }
        if ($description === '') {
            throw new ValidationException('Bitte eine detaillierte Beschreibung angeben.');
        }

        $priority = $this->priorityMatrix->calculatePriority($dto->impact, $dto->urgency);
        $now      = $this->clock->now();
        $tempNum  = 'TMP-' . bin2hex(random_bytes(8));
        $serviceCenterId = $dto->serviceCenterId ?? 1;

        $this->pdo->beginTransaction();
        try {
            $ticketId = $this->ticketRepository->insertTicket(
                ticketNumber:    $tempNum,
                type:            $dto->type,
                catalogItemId:   null,
                requesterId:     $dto->creatorId,
                assignedAgentId: null,
                title:           $title,
                description:     $description,
                category:        $category,
                status:          TicketStatus::NEW,
                impact:          $dto->impact,
                urgency:         $dto->urgency,
                priority:        $priority,
                customFields:    $dto->customFields,
                nowUtc:          $now,
                serviceCenterId: $serviceCenterId,
            );

            $ticketNumber = $this->ticketRepository->assignUniqueTicketNumber($ticketId, $dto->type->prefix(), $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->creatorId,
                entityType:  'ticket',
                entityId:    $ticketId,
                action:      'problem_created',
                oldValues:   null,
                newValues:   [
                    'ticket_number'     => $ticketNumber,
                    'type'              => $dto->type->value,
                    'service_center_id' => $serviceCenterId,
                    'title'             => $title,
                    'category'          => $category,
                    'priority'          => $priority->value,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $createdTicket = $this->requireTicketById($ticketId);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        $this->eventDispatcher->dispatch(new TicketCreatedEvent(
            ticket:      $createdTicket,
            actorUserId: $dto->creatorId,
            occurredAt:  $now,
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return $createdTicket;
    }

    /**
     * Koppelt ein Child-Ticket an ein führendes Master-/Problem-Ticket (Major Incident Bündelung).
     */
    public function linkMasterTicket(
        LinkMasterTicketDto $dto,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $actor = $this->userRepository->findById($dto->userId);
        if ($actor === null || !$actor->isActive || !$actor->role->isStaff()) {
            throw new AuthorizationException('Nur aktive IT-Service-Desk-Mitarbeiter dürfen Master-Tickets verknüpfen.');
        }

        $childTicket  = $this->requireTicketById($dto->childTicketId);
        $masterTicket = $this->requireTicketById($dto->masterTicketId);
        $this->assertStaffCenterWriteAccess($childTicket, $dto->userId, $actor->role);
        $this->assertStaffCenterWriteAccess($masterTicket, $dto->userId, $actor->role);

        if ($childTicket->id === $masterTicket->id) {
            throw new ValidationException('Ein Ticket kann nicht an sich selbst gekoppelt werden.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->ticketRepository->updateMasterTicketId($childTicket->id, $masterTicket->id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'ticket',
                entityId:    $childTicket->id,
                action:      'master_ticket_linked',
                oldValues:   [
                    'master_ticket_id' => $childTicket->masterTicketId,
                ],
                newValues:   [
                    'master_ticket_id'     => $masterTicket->id,
                    'master_ticket_number' => $masterTicket->ticketNumber,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Wendet einen bekannten KEDB-Workaround auf ein Incident-Ticket an.
     */
    public function applyWorkaround(
        ApplyWorkaroundDto $dto,
        string $workaroundText,
        string $kedbNumber,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $actor = $this->userRepository->findById($dto->agentId);
        if ($actor === null || !$actor->isActive || !$actor->role->isStaff()) {
            throw new AuthorizationException('Nur aktive IT-Service-Desk-Mitarbeiter dürfen KEDB-Workarounds anwenden.');
        }

        $ticket = $this->requireTicketById($dto->ticketId);
        $this->assertStaffCenterWriteAccess($ticket, $dto->agentId, $actor->role);

        $body = sprintf(
            "[KEDB Workaround angewendet aus %s]:\n%s",
            $kedbNumber,
            $workaroundText
        );

        $this->addComment(new AddTicketCommentDto(
            ticketId:   $ticket->id,
            authorId:   $dto->agentId,
            authorRole: $actor->role,
            body:       $body,
            isInternal: !$dto->addPublicComment,
            attachment: null,
            ipAddress:  $ipAddress,
            userAgent:  $userAgent,
        ));
    }

    private function hasRegularStaffCenterMembership(Ticket $ticket, int $actorUserId, UserRole $actorRole): bool
    {
        if (!$actorRole->isStaff()) {
            return false;
        }
        if ($this->serviceCenterRepository === null || $ticket->serviceCenterId <= 0) {
            return true;
        }
        if ($actorUserId <= 0) {
            return false;
        }
        $user = $this->userRepository->findById($actorUserId);
        if ($user !== null && $user->isActive) {
            if ($user->isSystemAdmin()) {
                return true;
            }
            $perms = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
            if (in_array('service_center.view_all', $perms, true)) {
                return true;
            }
        } elseif ($user === null && $actorRole === UserRole::ADMIN) {
            return true;
        }
        $center = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        if ($center === null) {
            return true;
        }

        return $this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $actorUserId);
    }

    private function hasConfidentialStaffAccess(Ticket $ticket, int $actorUserId): bool
    {
        if ($this->serviceCenterRepository === null || $ticket->serviceCenterId <= 0) {
            return true;
        }

        $center = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
        if ($center === null || !$center->isConfidential) {
            return true;
        }

        if ($actorUserId <= 0) {
            return false;
        }

        $user = $this->userRepository->findById($actorUserId);
        if ($user !== null && $user->isActive) {
            if ($user->isSystemAdmin() || $user->role === UserRole::REVISOR) {
                return true;
            }
            $perms = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
            if (in_array('service_center.view_all', $perms, true)) {
                return true;
            }
        }

        return $this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $actorUserId);
    }

    private function isUserRequesterOrCoRequester(Ticket $ticket, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        if ($ticket->requesterId === $userId) {
            return true;
        }

        return $this->coRequesterService !== null
            && $this->coRequesterService->isCoRequester($ticket->id, $userId);
    }

    private function isStaffCreatorUser(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $u = $this->userRepository->findById($userId);
            if ($u === null || !$u->isActive || $u->role === UserRole::REVISOR) {
                return false;
            }
            if ($u->isSystemAdmin() || $u->role->isStaff()) {
                return true;
            }
            $perms = $this->userRepository->findPermissionSlugsByRoleId($u->roleId);
            return in_array('ticket.work', $perms, true);
        } catch (Throwable) {
            return false;
        }
    }

    private function resolveFollowUpService(): TicketFollowUpService
    {
        if ($this->followUpService !== null) {
            return $this->followUpService;
        }

        return new TicketFollowUpService(
            pdo:                     $this->pdo,
            ticketRepository:        $this->ticketRepository,
            slaRepository:           $this->slaRepository,
            userRepository:          $this->userRepository,
            auditLogger:             $this->auditLogger,
            eventDispatcher:         $this->eventDispatcher,
            clock:                   $this->clock,
            serviceCenterRepository: $this->serviceCenterRepository,
        );
    }

    private function assertStaffCenterWriteAccess(Ticket $ticket, int $actorUserId, UserRole $actorRole): void
    {
        $this->assertConfidentialAccess($ticket, $actorUserId, true);
        if (!$this->hasRegularStaffCenterMembership($ticket, $actorUserId, $actorRole)) {
            throw new AuthorizationException('Du besitzt keine Bearbeiter-Zuweisung für das Service-Center dieses Tickets.');
        }
    }

    private function assertConfidentialAccess(Ticket $ticket, int $actorUserId, bool $requireStaffCenterMembership = false): void
    {
        if (!$requireStaffCenterMembership && $this->isUserRequesterOrCoRequester($ticket, $actorUserId)) {
            return;
        }
        if (!$this->hasConfidentialStaffAccess($ticket, $actorUserId)) {
            throw new AuthorizationException('Du besitzt keine Berechtigung für vertrauliche Tickets dieses Service-Centers.');
        }
    }

    private function requireTicketById(int $ticketId): Ticket
    {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Das angeforderte Ticket #{$ticketId} existiert nicht.");
        }
        return $ticket;
    }

    /**
     * Verschiebt ein Ticket an ein anderes Service-Center (F-002 ESM).
     */
    public function transferServiceCenter(TransferTicketServiceCenterDto $dto): Ticket
    {
        if ($this->ticketTransferService !== null) {
            return $this->ticketTransferService->transferToServiceCenter($dto);
        }

        $transferService = new TicketTransferService(
            $this->pdo,
            $this->ticketRepository,
            $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo),
            $this->userRepository,
            $this->auditLogger,
            $this->eventDispatcher,
            $this->clock,
        );

        return $transferService->transferToServiceCenter($dto);
    }

    /**
     * Ermittelt das zuständige Service-Center beim Anlegen eines Tickets gemäß ITIL/ESM-Routingregeln (F-002):
     * 1. Vorlagen-Vorgabe (default_service_center_id)
     * 2. Spezifische Routing-Regel (target_service_center_id) überschreibt die Vorlage
     * 3. Explizite Ersteller-Auswahl oder Standard (IT [ID 1])
     */
    public function resolveServiceCenterId(?int $catalogItemId, ?string $category, ?int $dtoServiceCenterId): int
    {
        $candidateId = ($dtoServiceCenterId !== null && $dtoServiceCenterId > 0) ? $dtoServiceCenterId : 1;

        $catalogSlug = null;
        if ($catalogItemId !== null && $catalogItemId > 0) {
            $catItem = $this->ticketRepository->findCatalogItemById($catalogItemId);
            if ($catItem !== null) {
                if ($catItem->defaultServiceCenterId !== null && $catItem->defaultServiceCenterId > 0) {
                    $candidateId = $catItem->defaultServiceCenterId;
                }
                $catalogSlug = $catItem->slug;
                if ($category === null || $category === '') {
                    $category = $catItem->category;
                }
            }
        }

        // Aktive Routing-Regeln prüfen (target_service_center_id hat Vorrang vor Vorlage)
        $rules = $this->slaRepository->findActiveRoutingRules();
        foreach ($rules as $rule) {
            $matchesCatalog  = $catalogSlug !== null && $rule->matchCatalogSlug !== null && $rule->matchCatalogSlug === $catalogSlug;
            $matchesCategory = $category !== null && $rule->matchCategory !== null && $rule->matchCatalogSlug === null && strcasecmp($rule->matchCategory, $category) === 0;

            if (($matchesCatalog || $matchesCategory) && $rule->targetServiceCenterId !== null) {
                $candidateId = $rule->targetServiceCenterId;
                break;
            }
        }

        return $candidateId;
    }

    /**
     * Markiert ein Ticket für den angegebenen Benutzer atomar als gelesen.
     */
    public function markTicketRead(int $ticketId, int $userId): void
    {
        if ($ticketId <= 0 || $userId <= 0) {
            return;
        }
        $this->ticketRepository->markTicketReadByUser($ticketId, $userId, $this->clock->now());
    }
}

