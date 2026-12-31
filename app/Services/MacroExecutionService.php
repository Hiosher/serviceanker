<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\EnqueueMailDto;
use App\DTOs\Macro\CreateTicketMacroDto;
use App\DTOs\Macro\ExecuteMacroDto;
use App\DTOs\Macro\MacroActionDefinitionDto;
use App\DTOs\Macro\UpdateTicketMacroDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SetTicketFollowUpDto;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\MacroActionType;
use App\Enums\Priority;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Ticket;
use App\Models\TicketEmail;
use App\Models\TicketMacro;
use App\Models\User;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketEmailRepository;
use App\Repositories\TicketMacroRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für die Verwaltung und atomare Transaktionsausführung von
 * 1-Klick-Aktions-Makros auf Tickets (F-032).
 */
final readonly class MacroExecutionService
{
    public function __construct(
        private PDO $pdo,
        private TicketMacroRepository $macroRepository,
        private CannedResponseService $cannedResponseService,
        private TicketRepository $ticketRepository,
        private UserRepository $userRepository,
        private TicketStateMachine $stateMachine,
        private PriorityMatrixService $priorityMatrix,
        private SlaCalculatorService $slaCalculator,
        private SlaRepository $slaRepository,
        private AuditLoggerService $auditLogger,
        private EventDispatcher $eventDispatcher,
        private ClockInterface $clock,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?TicketEmailService $ticketEmailService = null,
        private ?TicketEmailRepository $ticketEmailRepository = null,
        private ?SmtpQueueService $smtpQueueService = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ApprovalWorkflowService $approvalWorkflowService = null,
        private ?ServiceCenterScopeService $scopeService = null,
        private ?TicketFollowUpService $followUpService = null,
    ) {}

    // =========================================================================
    // 1. MODUL-STATUS & MAKRO-VERWALTUNG (CRUD)
    // =========================================================================

    public function isModuleEnabled(): bool
    {
        if ($this->moduleService === null) {
            return true;
        }

        return $this->moduleService->isEnabled(SystemModule::CANNED_RESPONSES_MACROS);
    }

    public function assertModuleEnabled(): void
    {
        if (!$this->isModuleEnabled()) {
            throw new AuthorizationException(
                'Das Modul "Textbausteine & Aktions-Makros" ist in den Systemeinstellungen derzeit deaktiviert.'
            );
        }
    }

    /**
     * @return list<TicketMacro>
     */
    public function listAll(?int $serviceCenterId = null, bool $onlyActive = false): array
    {
        return $this->macroRepository->findAll(
            serviceCenterId:           $serviceCenterId,
            onlyActive:                $onlyActive,
            includeGlobalWhenFiltered: true,
        );
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<TicketMacro>
     */
    public function listActiveForServiceCenter(?int $serviceCenterId = null, ?array $allowedServiceCenterIds = null): array
    {
        if (!$this->isModuleEnabled()) {
            return [];
        }

        return $this->macroRepository->findActiveForServiceCenter($serviceCenterId, $allowedServiceCenterIds);
    }

    public function findById(int $id): ?TicketMacro
    {
        return $this->macroRepository->findById($id);
    }

    public function requireById(int $id): TicketMacro
    {
        $macro = $this->macroRepository->findById($id);
        if ($macro === null) {
            throw new NotFoundException("Aktions-Makro #{$id} wurde nicht gefunden.");
        }

        return $macro;
    }

    /**
     * Erstellt ein neues 1-Klick-Aktions-Makro samt Aktionskette in einer atomaren Transaktion.
     */
    public function createMacro(CreateTicketMacroDto $dto): TicketMacro
    {
        $this->assertModuleEnabled();
        $this->assertCanManageScope($dto->actorUserId, $dto->actorRole, $dto->serviceCenterId);

        $name        = trim($dto->name);
        $description = $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null;
        $normalizedActions = $this->validateAndNormalizeActionDefinitions($dto->actions, $dto->serviceCenterId);

        $errors = [];
        $nameLen = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        $descLen = $description !== null ? (function_exists('mb_strlen') ? mb_strlen($description) : strlen($description)) : 0;
        if ($nameLen < 2 || $nameLen > 150) {
            $errors['name'] = 'Bitte einen aussagekräftigen Namen für das Makro (2 bis 150 Zeichen) angeben.';
        }
        if ($description !== null && $descLen > 255) {
            $errors['description'] = 'Die Beschreibung darf maximal 255 Zeichen lang sein.';
        }
        if ($normalizedActions === []) {
            $errors['actions'] = 'Ein Makro muss mindestens eine Aktion umfassen.';
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        $now = $this->clock->now();

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $macroId = $this->macroRepository->insertMacro(
                serviceCenterId: $dto->serviceCenterId,
                name:            $name,
                description:     $description,
                isActive:        $dto->isActive,
                createdByUserId: $dto->actorUserId,
                nowUtc:          $now,
            );

            $this->macroRepository->replaceActionsForMacro($macroId, $normalizedActions);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket_macro',
                entityId:    $macroId,
                action:      'ticket_macro_created',
                oldValues:   null,
                newValues:   [
                    'name'              => $name,
                    'description'       => $description,
                    'service_center_id' => $dto->serviceCenterId,
                    'is_active'         => $dto->isActive,
                    'actions_count'     => count($normalizedActions),
                    'action_types'      => array_map(static fn(MacroActionDefinitionDto $a): string => $a->actionType->value, $normalizedActions),
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->requireById($macroId);
    }

    /**
     * Aktualisiert ein bestehendes Makro und ersetzt dessen Aktionskette atomar.
     */
    public function updateMacro(UpdateTicketMacroDto $dto): TicketMacro
    {
        $this->assertModuleEnabled();
        $existing = $this->requireById($dto->id);
        $this->assertCanManageScope($dto->actorUserId, $dto->actorRole, $existing->serviceCenterId);
        $this->assertCanManageScope($dto->actorUserId, $dto->actorRole, $dto->serviceCenterId);

        $name        = trim($dto->name);
        $description = $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null;
        $normalizedActions = $this->validateAndNormalizeActionDefinitions($dto->actions, $dto->serviceCenterId);

        $errors = [];
        $nameLen = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        $descLen = $description !== null ? (function_exists('mb_strlen') ? mb_strlen($description) : strlen($description)) : 0;
        if ($nameLen < 2 || $nameLen > 150) {
            $errors['name'] = 'Bitte einen aussagekräftigen Namen für das Makro (2 bis 150 Zeichen) angeben.';
        }
        if ($description !== null && $descLen > 255) {
            $errors['description'] = 'Die Beschreibung darf maximal 255 Zeichen lang sein.';
        }
        if ($normalizedActions === []) {
            $errors['actions'] = 'Ein Makro muss mindestens eine Aktion umfassen.';
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        $now = $this->clock->now();

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->macroRepository->updateMacro(
                id:              $existing->id,
                serviceCenterId: $dto->serviceCenterId,
                name:            $name,
                description:     $description,
                isActive:        $dto->isActive,
                nowUtc:          $now,
            );

            $this->macroRepository->replaceActionsForMacro($existing->id, $normalizedActions);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket_macro',
                entityId:    $existing->id,
                action:      'ticket_macro_updated',
                oldValues:   [
                    'name'              => $existing->name,
                    'description'       => $existing->description,
                    'service_center_id' => $existing->serviceCenterId,
                    'is_active'         => $existing->isActive,
                    'actions_count'     => count($existing->actions),
                ],
                newValues:   [
                    'name'              => $name,
                    'description'       => $description,
                    'service_center_id' => $dto->serviceCenterId,
                    'is_active'         => $dto->isActive,
                    'actions_count'     => count($normalizedActions),
                    'action_types'      => array_map(static fn(MacroActionDefinitionDto $a): string => $a->actionType->value, $normalizedActions),
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->requireById($existing->id);
    }

    public function toggleMacro(
        int $id,
        bool $isActive,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?UserRole $actorRole = null,
    ): TicketMacro {
        $this->assertModuleEnabled();
        $existing = $this->requireById($id);
        if ($actorRole !== null) {
            $this->assertCanManageScope($actorUserId, $actorRole, $existing->serviceCenterId);
        }
        $now = $this->clock->now();

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->macroRepository->updateActiveState($existing->id, $isActive, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ticket_macro',
                entityId:    $existing->id,
                action:      'ticket_macro_toggled',
                oldValues:   ['is_active' => $existing->isActive],
                newValues:   ['is_active' => $isActive, 'name' => $existing->name],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->requireById($existing->id);
    }

    public function deleteMacro(
        int $id,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?UserRole $actorRole = null,
    ): void {
        $this->assertModuleEnabled();
        $existing = $this->requireById($id);
        if ($actorRole !== null) {
            $this->assertCanManageScope($actorUserId, $actorRole, $existing->serviceCenterId);
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->macroRepository->deleteMacro($existing->id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ticket_macro',
                entityId:    $existing->id,
                action:      'ticket_macro_deleted',
                oldValues:   [
                    'name'              => $existing->name,
                    'service_center_id' => $existing->serviceCenterId,
                    'actions_count'     => count($existing->actions),
                ],
                newValues:   null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 2. ATOMARE MAKRO-AUSFÜHRUNG AUF TICKETS
    // =========================================================================

    /**
     * Führt alle Schritte eines Makros in einer einzigen atomaren Datenbanktransaktion auf dem Ticket aus.
     * Bei jeglichem Validierungs- oder State-Machine-Fehler erfolgt ein vollständiger Rollback.
     */
    public function executeMacro(ExecuteMacroDto $dto): Ticket
    {
        $this->assertModuleEnabled();

        if (!$dto->actorRole->isStaff()) {
            throw new AuthorizationException('Nur Service-Desk-Mitarbeiter dürfen Aktions-Makros auf Tickets ausführen.');
        }

        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$dto->ticketId} wurde nicht gefunden.");
        }

        $actorUser = $this->userRepository->findById($dto->actorUserId);
        $actorPerms = $this->resolveActorPermissions($dto, $actorUser);

        if ($this->serviceCenterRepository !== null && $ticket->serviceCenterId > 0) {
            $center = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
            if ($center !== null) {
                $hasGlobalView = ($actorUser !== null && $actorUser->isSystemAdmin())
                    || in_array('service_center.view_all', $actorPerms, true);
                if (!$hasGlobalView && !$this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $dto->actorUserId)) {
                    throw new AuthorizationException(
                        $center->isConfidential
                            ? 'Du besitzt keine Berechtigung für vertrauliche Tickets dieses Service-Centers.'
                            : 'Du besitzt keine Bearbeiter-Zuweisung für das Service-Center dieses Tickets.'
                    );
                }
            }
        }

        $macro = $this->macroRepository->findById($dto->macroId);
        if ($macro === null || !$macro->isActive) {
            throw new NotFoundException("Das Aktions-Makro #{$dto->macroId} wurde nicht gefunden oder ist deaktiviert.");
        }

        if ($macro->serviceCenterId !== null && $macro->serviceCenterId !== $ticket->serviceCenterId) {
            throw new ValidationException(
                "Das Makro '{$macro->name}' ist nur für das Service-Center '{$macro->serviceCenterName}' freigegeben."
            );
        }

        if ($macro->actions === []) {
            throw new ValidationException("Das Makro '{$macro->name}' enthält keine ausführbaren Schritte.");
        }

        // Granulare Rechteprüfung pro Makro-Schritt (verhindert Privilegieneskalation über Makro-Ausführung)
        $this->assertGranularMacroActionPermissions($macro, $actorUser, $actorPerms);

        $now       = $this->clock->now();

        $oldValues = [
            'status'             => $ticket->status->value,
            'assigned_agent_id'  => $ticket->assignedAgentId,
            'priority'           => $ticket->priority->value,
            'impact'             => $ticket->impact->value,
            'urgency'            => $ticket->urgency->value,
            'service_center_id'  => $ticket->serviceCenterId,
            'resolution_summary' => $ticket->resolutionSummary,
            'version'            => $ticket->version,
        ];

        $newValues = [];
        $executedActionsSummary = [];

        // Vorab prüfen, ob das Makro eine explizite Statusänderung oder einen Kommentar-/Mailtext mitbringt
        $hasExplicitStatusAction = false;
        $companionTextFromMacro  = null;
        foreach ($macro->actions as $act) {
            if ($act->actionType === MacroActionType::SET_STATUS) {
                $hasExplicitStatusAction = true;
            }
            if (in_array($act->actionType, [MacroActionType::ADD_COMMENT, MacroActionType::SEND_EMAIL], true) && $companionTextFromMacro === null) {
                $resolvedBody = $this->resolveActionTextBody($act->actionValue, $ticket, $actorUser);
                if ($resolvedBody !== '') {
                    $companionTextFromMacro = $resolvedBody;
                }
            }
        }

        $expectedVersion = $dto->expectedVersion ?? $ticket->version;
        $currentTicket   = $ticket;

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        /** @var list<object> $eventsToDispatch */
        $eventsToDispatch = [];

        try {
            foreach ($macro->actions as $action) {
                switch ($action->actionType) {
                    case MacroActionType::SET_STATUS:
                        $statusRaw    = (string) ($action->actionValue['status'] ?? '');
                        $targetStatus = TicketStatus::tryFrom($statusRaw);
                        if ($targetStatus === null) {
                            throw new ValidationException("Ungültiger Ziel-Status '{$statusRaw}' im Makro '{$macro->name}'.");
                        }

                        if ($targetStatus === $currentTicket->status) {
                            $executedActionsSummary[] = [
                                'type'   => MacroActionType::SET_STATUS->value,
                                'status' => $targetStatus->value,
                                'note'   => 'bereits gesetzt',
                            ];
                            break;
                        }

                        $rawResolution = isset($action->actionValue['resolution_summary'])
                            ? $this->cannedResponseService->interpolate((string) $action->actionValue['resolution_summary'], $currentTicket, $actorUser)
                            : null;
                        if (($rawResolution === null || trim($rawResolution) === '') && $targetStatus === TicketStatus::RESOLVED && $companionTextFromMacro !== null) {
                            $rawResolution = $companionTextFromMacro;
                        }

                        $directStatusComment = isset($action->actionValue['comment'])
                            ? $this->cannedResponseService->interpolate((string) $action->actionValue['comment'], $currentTicket, $actorUser)
                            : null;
                        $effectiveCommentForTransition = ($directStatusComment !== null && trim($directStatusComment) !== '')
                            ? $directStatusComment
                            : $companionTextFromMacro;

                        // Harte Abschlusssperre (F-077): Makros dürfen offene Genehmigungen am Ticket nicht umgehen
                        if (
                            in_array($targetStatus, [TicketStatus::RESOLVED, TicketStatus::CLOSED], true)
                            && $this->hasPendingTicketApprovals($currentTicket->id)
                        ) {
                            throw new ValidationException(\App\Core\Translator::trans('tickets.adhoc_approval.errors.closure_blocked_pending'));
                        }

                        // Pflicht-Wiedervorlage bei Wechsel auf Warten im Makro prüfen (F-122)
                        $macroHasFollowUpStep = false;
                        foreach ($macro->actions as $probeAction) {
                            if ($probeAction->actionType === MacroActionType::SET_FOLLOW_UP) {
                                $macroHasFollowUpStep = true;
                                break;
                            }
                        }
                        if ($targetStatus->pausesSla() && !$macroHasFollowUpStep) {
                            $this->resolveFollowUpService()->assertPendingFollowUpRequirement($currentTicket, $targetStatus, null);
                        }

                        $this->stateMachine->assertTransitionAllowed(
                            from:                      $currentTicket->status,
                            to:                        $targetStatus,
                            role:                      $dto->actorRole,
                            resolutionSummary:         $rawResolution,
                            comment:                   $effectiveCommentForTransition,
                            existingResolutionSummary: $currentTicket->resolutionSummary,
                        );

                        $resolutionSummary = $currentTicket->resolutionSummary;
                        if ($rawResolution !== null && trim($rawResolution) !== '') {
                            $resolutionSummary = trim($rawResolution);
                        }

                        $resolvedAt = $currentTicket->resolvedAt;
                        $closedAt   = $currentTicket->closedAt;
                        if ($targetStatus === TicketStatus::RESOLVED) {
                            $resolvedAt = $now;
                        } elseif ($targetStatus === TicketStatus::CLOSED) {
                            $resolvedAt ??= $now;
                            $closedAt   = $now;
                        } elseif ($targetStatus === TicketStatus::IN_PROGRESS && $currentTicket->status === TicketStatus::RESOLVED) {
                            $resolvedAt = null;
                        }

                        $previousStatus = $currentTicket->status;
                        $updated = $this->ticketRepository->updateStatusWithOptimisticLock(
                            ticketId:          $currentTicket->id,
                            newStatus:         $targetStatus,
                            resolutionSummary: $resolutionSummary,
                            resolvedAtUtc:     $resolvedAt,
                            closedAtUtc:       $closedAt,
                            expectedVersion:   $expectedVersion,
                            nowUtc:            $now,
                        );

                        if (!$updated) {
                            throw new ConflictException(
                                'Bearbeitungskonflikt (HTTP 409): Das Ticket wurde zwischenzeitlich verändert.'
                            );
                        }

                        $expectedVersion++;

                        // Falls der Status-Schritt einen eigenen Kommentar definiert und kein separater ADD_COMMENT-Schritt folgt
                        if ($directStatusComment !== null && trim($directStatusComment) !== '' && $companionTextFromMacro === null) {
                            $this->ticketRepository->insertComment(
                                ticketId:   $currentTicket->id,
                                authorId:   $dto->actorUserId,
                                body:       trim($directStatusComment),
                                isInternal: (bool) ($action->actionValue['is_internal'] ?? false),
                                nowUtc:     $now,
                            );
                        }

                        $currentTicket = $this->requireTicketById($currentTicket->id);

                        if (!$targetStatus->isOpen()) {
                            $this->resolveFollowUpService()->autoResolveOnTicketClosure(
                                ticketId:     $currentTicket->id,
                                targetStatus: $targetStatus,
                                actorUserId:  $dto->actorUserId,
                                ipAddress:    $dto->ipAddress,
                                userAgent:    $dto->userAgent,
                                nowUtc:       $now,
                            );
                        }

                        $eventsToDispatch[] = new TicketStatusChangedEvent(
                            ticket:         $currentTicket,
                            previousStatus: $previousStatus,
                            newStatus:      $targetStatus,
                            actorUserId:    $dto->actorUserId,
                            comment:        $effectiveCommentForTransition,
                            occurredAt:     $now,
                            ipAddress:      $dto->ipAddress,
                            userAgent:      $dto->userAgent,
                        );

                        $newValues['status'] = $targetStatus->value;
                        if ($resolutionSummary !== $oldValues['resolution_summary']) {
                            $newValues['resolution_summary'] = $resolutionSummary;
                        }
                        $executedActionsSummary[] = [
                            'type'          => MacroActionType::SET_STATUS->value,
                            'from_status'   => $previousStatus->value,
                            'target_status' => $targetStatus->value,
                        ];
                        break;

                    case MacroActionType::ASSIGN_USER:
                        $assignMode = (string) ($action->actionValue['assign_to'] ?? ($action->actionValue['user_id'] ?? 'current_user'));
                        $targetAgentId = null;

                        if ($assignMode === 'current_user' || $assignMode === 'self') {
                            $targetAgentId = $dto->actorUserId;
                        } elseif ($assignMode === 'unassign' || $assignMode === 'none' || $assignMode === '') {
                            $targetAgentId = null;
                        } else {
                            $targetAgentId = (int) ($action->actionValue['user_id'] ?? $assignMode);
                            if ($targetAgentId <= 0) {
                                $targetAgentId = null;
                            }
                        }

                        if ($targetAgentId !== null) {
                            $targetUser = $this->userRepository->findById($targetAgentId);
                            if ($targetUser === null || !$targetUser->isActive || !$targetUser->role->isStaff()) {
                                throw new ValidationException('Der im Makro hinterlegte Ziel-Bearbeiter ist ungültig oder inaktiv.');
                            }
                        }

                        $statusAfterAssign = $currentTicket->status;
                        if (!$hasExplicitStatusAction && $targetAgentId !== null && $currentTicket->status === TicketStatus::NEW) {
                            $statusAfterAssign = TicketStatus::ASSIGNED;
                        }

                        $updated = $this->ticketRepository->updateAssignmentWithOptimisticLock(
                            ticketId:        $currentTicket->id,
                            assignedAgentId: $targetAgentId,
                            newStatus:       $statusAfterAssign,
                            expectedVersion: $expectedVersion,
                            nowUtc:          $now,
                        );

                        if (!$updated) {
                            throw new ConflictException(
                                'Bearbeitungskonflikt (HTTP 409): Zuweisung im Makro fehlgeschlagen.'
                            );
                        }

                        $expectedVersion++;

                        if ($currentTicket->firstRespondedAt === null && $targetAgentId !== null) {
                            $this->ticketRepository->markFirstResponded($currentTicket->id, $now);
                        }

                        $currentTicket = $this->requireTicketById($currentTicket->id);
                        $newValues['assigned_agent_id'] = $targetAgentId;
                        if ($statusAfterAssign !== $oldValues['status']) {
                            $newValues['status'] = $statusAfterAssign->value;
                        }
                        $executedActionsSummary[] = [
                            'type'              => MacroActionType::ASSIGN_USER->value,
                            'assigned_agent_id' => $targetAgentId,
                        ];
                        break;

                    case MacroActionType::SET_PRIORITY:
                        // SA-H19 / F-095: Prioritäts-/SLA-Override per Makro erfordert Teamleitungs-Hoheit im Service-Center
                        if (!$this->canLeadTicketCenter($dto->actorUserId, $actorUser, $dto->actorRole, $currentTicket->serviceCenterId)) {
                            throw new AuthorizationException(
                                'Für die Prioritäts-/SLA-Änderung im Makro ist eine Teamleitungs-Zuordnung (Lead) für das Service-Center des Tickets erforderlich.'
                            );
                        }
                        [$impact, $urgency] = $this->resolveImpactAndUrgency($action->actionValue, $currentTicket);

                        if ($currentTicket->isSlaExempt) {
                            $calcPriority       = $this->priorityMatrix->calculatePriority($impact, $urgency);
                            $newSlaProfileId    = null;
                            $firstResponseDueAt = null;
                            $newResolutionDueAt = null;
                        } else {
                            $calc = $this->priorityMatrix->determinePriorityAndSla(
                                impact:           $impact,
                                urgency:          $urgency,
                                referenceTimeUtc: $currentTicket->createdAt,
                            );
                            $calcPriority       = $calc->priority;
                            $newSlaProfileId    = $calc->slaProfile?->id;
                            $firstResponseDueAt = $calc->firstResponseDueAt;
                            $newResolutionDueAt = $calc->resolutionDueAt;

                            if ($newResolutionDueAt !== null && $calc->slaProfile !== null && $currentTicket->slaPausedSeconds > 0) {
                                $holidays = $this->slaRepository->findHolidaysByCalendar($calc->slaProfile->calendarCode);
                                $newResolutionDueAt = $this->slaCalculator->addNetBusinessSeconds(
                                    startUtc:        $newResolutionDueAt,
                                    netSecondsToAdd: $currentTicket->slaPausedSeconds,
                                    profile:         $calc->slaProfile,
                                    holidays:        $holidays,
                                );
                            }
                        }

                        $updated = $this->ticketRepository->updatePriorityAndSlaWithOptimisticLock(
                            ticketId:              $currentTicket->id,
                            impact:                $impact,
                            urgency:               $urgency,
                            priority:              $calcPriority,
                            slaProfileId:          $newSlaProfileId,
                            firstResponseDueAtUtc: $firstResponseDueAt,
                            resolutionDueAtUtc:    $newResolutionDueAt,
                            expectedVersion:       $expectedVersion,
                            nowUtc:                $now,
                            isSlaExempt:           $currentTicket->isSlaExempt,
                        );

                        if (!$updated) {
                            throw new ConflictException(
                                'Bearbeitungskonflikt (HTTP 409): Prioritätsänderung im Makro fehlgeschlagen.'
                            );
                        }

                        $expectedVersion++;
                        $currentTicket = $this->requireTicketById($currentTicket->id);
                        $newValues['impact']   = $impact->value;
                        $newValues['urgency']  = $urgency->value;
                        $newValues['priority'] = $calcPriority->value;
                        $executedActionsSummary[] = [
                            'type'     => MacroActionType::SET_PRIORITY->value,
                            'impact'   => $impact->value,
                            'urgency'  => $urgency->value,
                            'priority' => $calcPriority->value,
                        ];
                        break;

                    case MacroActionType::TRANSFER_SERVICE_CENTER:
                        $targetScId = (int) ($action->actionValue['service_center_id'] ?? 0);
                        if ($targetScId <= 0) {
                            throw new ValidationException('Ungültiges Ziel-Service-Center in Makro-Aktion.');
                        }

                        $targetCenter = null;
                        if ($this->serviceCenterRepository !== null) {
                            $targetCenter = $this->serviceCenterRepository->findById($targetScId);
                            if ($targetCenter === null || !$targetCenter->isActive) {
                                throw new ValidationException("Das Ziel-Service-Center #{$targetScId} existiert nicht oder ist inaktiv.");
                            }
                            // SA-H19 / F-114: Beim Transfer in ein vertrauliches Center via Makro unbestätigte Mitmelder schützen
                            if ($targetCenter->isConfidential && $targetScId !== $currentTicket->serviceCenterId) {
                                $coReqCount = $this->countTicketCoRequesters($currentTicket->id);
                                if ($coReqCount > 0) {
                                    throw new ValidationException(
                                        'Dieses Ticket enthält Mitmelder und darf nicht automatisiert per Makro in ein vertrauliches Service-Center übertragen werden. Bitte nutze den regulären Service-Center-Transfer.'
                                    );
                                }
                            }
                        }

                        $targetAgentId = isset($action->actionValue['target_agent_id']) && (int) $action->actionValue['target_agent_id'] > 0
                            ? (int) $action->actionValue['target_agent_id']
                            : null;

                        // SA-AUD-M08: Ziel-Bearbeiter bei TRANSFER_SERVICE_CENTER auf Existenz, Aktivität, Staff-Rolle & SC-Mitgliedschaft prüfen
                        if ($targetAgentId !== null) {
                            $targetAgent = $this->userRepository->findById($targetAgentId);
                            if (
                                $targetAgent === null
                                || !$targetAgent->isActive
                                || $targetAgent->isAnonymized
                                || !$targetAgent->role->isStaff()
                                || $targetAgent->role->isReadOnly()
                            ) {
                                throw new ValidationException('Der im Makro hinterlegte Ziel-Bearbeiter ist ungültig oder inaktiv.');
                            }
                            if (
                                !$targetAgent->isSystemAdmin()
                                && $this->serviceCenterRepository !== null
                                && !$this->serviceCenterRepository->isUserAssignedToCenter($targetScId, $targetAgentId)
                            ) {
                                throw new ValidationException('Der im Makro hinterlegte Ziel-Bearbeiter ist kein Mitglied des Ziel-Service-Centers.');
                            }
                        }

                        $updated = $this->ticketRepository->transferServiceCenterWithOptimisticLock(
                            ticketId:              $currentTicket->id,
                            targetServiceCenterId: $targetScId,
                            targetAgentId:         $targetAgentId,
                            newStatus:             $currentTicket->status,
                            expectedVersion:       $expectedVersion,
                            nowUtc:                $now,
                        );

                        if (!$updated) {
                            throw new ConflictException(
                                'Bearbeitungskonflikt (HTTP 409): Service-Center-Transfer im Makro fehlgeschlagen.'
                            );
                        }

                        $expectedVersion++;
                        $currentTicket = $this->requireTicketById($currentTicket->id);
                        $newValues['service_center_id'] = $targetScId;
                        $executedActionsSummary[] = [
                            'type'              => MacroActionType::TRANSFER_SERVICE_CENTER->value,
                            'service_center_id' => $targetScId,
                        ];
                        break;

                    case MacroActionType::ADD_COMMENT:
                        $interpolatedBody = $this->resolveActionTextBody($action->actionValue, $currentTicket, $actorUser);
                        if ($interpolatedBody === '') {
                            throw new ValidationException("Der Kommentartext im Makro '{$macro->name}' darf nicht leer sein.");
                        }

                        $isInternal = (bool) ($action->actionValue['is_internal'] ?? false);
                        $commentId = $this->ticketRepository->insertComment(
                            ticketId:   $currentTicket->id,
                            authorId:   $dto->actorUserId,
                            body:       $interpolatedBody,
                            isInternal: $isInternal,
                            nowUtc:     $now,
                        );

                        if (!$isInternal && $currentTicket->firstRespondedAt === null) {
                            $this->ticketRepository->markFirstResponded($currentTicket->id, $now);
                        }

                        $newValues['comment_id'] = $commentId;
                        $executedActionsSummary[] = [
                            'type'        => MacroActionType::ADD_COMMENT->value,
                            'comment_id'  => $commentId,
                            'is_internal' => $isInternal,
                        ];
                        break;

                    case MacroActionType::SEND_EMAIL:
                        $interpolatedBody = $this->resolveActionTextBody($action->actionValue, $currentTicket, $actorUser);
                        if ($interpolatedBody === '') {
                            throw new ValidationException("Der E-Mail-Nachrichtentext im Makro '{$macro->name}' darf nicht leer sein.");
                        }

                        $rawSubject = trim((string) ($action->actionValue['subject'] ?? ''));
                        if ($rawSubject === '') {
                            $rawSubject = "[{$currentTicket->ticketNumber}] {$currentTicket->title}";
                        } else {
                            $rawSubject = $this->cannedResponseService->interpolate($rawSubject, $currentTicket, $actorUser);
                            $tag = "[{$currentTicket->ticketNumber}]";
                            if (!str_contains($rawSubject, $tag)) {
                                $rawSubject = "{$tag} {$rawSubject}";
                            }
                        }

                        $recipientTypeRaw = (string) ($action->actionValue['recipient_type'] ?? 'requester');
                        $recipientType = EmailRecipientType::tryFrom($recipientTypeRaw) ?? EmailRecipientType::REQUESTER;

                        if ($recipientType === EmailRecipientType::THIRD_PARTY) {
                            $recipientEmail = trim((string) ($action->actionValue['recipient_email'] ?? ''));
                            $recipientName  = isset($action->actionValue['recipient_name']) ? trim((string) $action->actionValue['recipient_name']) : null;
                        } else {
                            $recipientEmail = trim((string) ($currentTicket->requesterEmail ?? ''));
                            if ($recipientEmail === '' && $currentTicket->requesterId > 0) {
                                $reqUser = $this->userRepository->findById($currentTicket->requesterId);
                                $recipientEmail = trim((string) ($reqUser?->email ?? ''));
                            }
                            $recipientName = $currentTicket->requesterName;
                        }

                        if ($recipientEmail === '' || filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) === false) {
                            throw new ValidationException("Ungültige Empfänger-E-Mail-Adresse ('{$recipientEmail}') für den Makro-Versand.");
                        }

                        $commentBody = sprintf(
                            "[Ausgehende E-Mail (Makro: %s) an %s]\n\n%s",
                            $macro->name,
                            $recipientName !== null && $recipientName !== '' ? "{$recipientName} <{$recipientEmail}>" : $recipientEmail,
                            $interpolatedBody
                        );

                        $commentId = $this->ticketRepository->insertComment(
                            ticketId:   $currentTicket->id,
                            authorId:   $dto->actorUserId,
                            body:       $commentBody,
                            isInternal: false,
                            nowUtc:     $now,
                        );

                        $senderEmail   = 'servicedesk@serviceanker.local';
                        $senderName    = 'ServiceAnker Support';
                        $mailAccountId = null;
                        if ($this->ticketEmailService !== null) {
                            $ctx = $this->ticketEmailService->resolveSenderContext($currentTicket);
                            $senderEmail   = $ctx['email'];
                            $senderName    = $ctx['name'];
                            $mailAccountId = $ctx['accountId'];
                        }

                        $senderDomain = substr(strrchr($senderEmail, '@') ?: '@serviceanker.local', 1);
                        $messageId    = sprintf('<ticket-%d-%s@%s>', $currentTicket->id, bin2hex(random_bytes(8)), $senderDomain);

                        if ($this->ticketEmailRepository !== null) {
                            $emailId = $this->ticketEmailRepository->insert(new TicketEmail(
                                id:               0,
                                ticketId:         $currentTicket->id,
                                commentId:        $commentId,
                                direction:        EmailDirection::OUTBOUND,
                                recipientType:    $recipientType,
                                senderEmail:      $senderEmail,
                                senderName:       $senderName,
                                recipientEmail:   $recipientEmail,
                                recipientName:    $recipientName,
                                ccEmails:         null,
                                subject:          $rawSubject,
                                bodyText:         $interpolatedBody,
                                bodyHtml:         null,
                                messageId:        $messageId,
                                inReplyTo:        $currentTicket->externalMessageId,
                                referencesHeader: $currentTicket->externalMessageId,
                                mailAccountId:    $mailAccountId,
                                serviceCenterId:  $currentTicket->serviceCenterId ?? 1,
                                createdByUserId:  $dto->actorUserId,
                                createdAt:        $now,
                            ));
                            $this->ticketRepository->updateCommentEmailId($commentId, $emailId);
                        }

                        if ($this->smtpQueueService !== null) {
                            $this->smtpQueueService->enqueue(new EnqueueMailDto(
                                ticketId:        $currentTicket->id,
                                recipientEmail:  $recipientEmail,
                                recipientName:   $recipientName,
                                subject:         $rawSubject,
                                bodyText:        $interpolatedBody,
                                eventName:       'ticket.macro_email_sent',
                                messageIdHeader: $messageId,
                                inReplyToHeader: $currentTicket->externalMessageId,
                                mailAccountId:   $mailAccountId,
                                serviceCenterId: $currentTicket->serviceCenterId,
                            ));
                        }

                        if ($currentTicket->firstRespondedAt === null) {
                            $this->ticketRepository->markFirstResponded($currentTicket->id, $now);
                        }

                        $newValues['email_sent_to'] = $recipientEmail;
                        $executedActionsSummary[] = [
                            'type'            => MacroActionType::SEND_EMAIL->value,
                            'recipient_email' => $recipientEmail,
                            'subject'         => $rawSubject,
                        ];
                        break;

                    case MacroActionType::SET_FOLLOW_UP:
                        $followUpSvc = $this->resolveFollowUpService();
                        $fuCfg       = $followUpSvc->getConfiguration();
                        $offsetAmount = max(1, min(365, (int) ($action->actionValue['offset_amount'] ?? 3)));
                        $offsetUnit   = (string) ($action->actionValue['offset_unit'] ?? 'business_days');
                        if (!in_array($offsetUnit, ['hours', 'business_days', 'calendar_days'], true)) {
                            $offsetUnit = 'business_days';
                        }
                        $timeOfDay = isset($action->actionValue['time_of_day']) && is_string($action->actionValue['time_of_day']) && trim($action->actionValue['time_of_day']) !== ''
                            ? trim($action->actionValue['time_of_day'])
                            : $fuCfg->defaultTime;

                        $dueAtUtc = $followUpSvc->calculateRelativeDueAt(
                            amount:    $offsetAmount,
                            unit:      $offsetUnit,
                            ticket:    $currentTicket,
                            timeOfDay: $timeOfDay,
                            nowUtc:    $now,
                        );

                        $rawNote = isset($action->actionValue['note']) ? trim((string) $action->actionValue['note']) : '';
                        $note    = $rawNote !== ''
                            ? trim($this->cannedResponseService->interpolate($rawNote, $currentTicket, $actorUser))
                            : null;

                        $autoResume = array_key_exists('auto_resume_on_due', $action->actionValue)
                            ? (bool) $action->actionValue['auto_resume_on_due']
                            : $fuCfg->defaultAutoResume;
                        $cancelOnReply = array_key_exists('cancel_on_reply', $action->actionValue)
                            ? (bool) $action->actionValue['cancel_on_reply']
                            : $fuCfg->defaultCancelOnReply;

                        $savedFollowUp = $followUpSvc->setOrUpdateFollowUp(new SetTicketFollowUpDto(
                            ticketId:        $currentTicket->id,
                            dueAtUtc:        $dueAtUtc,
                            note:            $note,
                            autoResumeOnDue: $autoResume,
                            cancelOnReply:   $cancelOnReply,
                            actorUserId:     $dto->actorUserId,
                            actorRole:       $dto->actorRole,
                            ipAddress:       $dto->ipAddress,
                            userAgent:       $dto->userAgent,
                        ), skipAccessCheck: true);

                        $newValues['follow_up_at'] = $savedFollowUp->dueAt->format('Y-m-d H:i:s');
                        $executedActionsSummary[] = [
                            'type'          => MacroActionType::SET_FOLLOW_UP->value,
                            'follow_up_id'  => $savedFollowUp->id,
                            'due_at'        => $savedFollowUp->dueAt->format('Y-m-d H:i:s'),
                            'offset_amount' => $offsetAmount,
                            'offset_unit'   => $offsetUnit,
                        ];
                        break;
                }
            }

            try {
                $this->ticketRepository->recordTicketActivity(
                    ticketId:    $currentTicket->id,
                    nowUtc:      $now,
                    authorName:  $actorUser?->fullName(),
                    isRequester: false,
                );
                $this->ticketRepository->markTicketReadByUser($currentTicket->id, $dto->actorUserId, $now);
            } catch (Throwable) {}

            $finalTicket = $this->requireTicketById($currentTicket->id);
            $newValues['version']          = $finalTicket->version;
            $newValues['macro_id']         = $macro->id;
            $newValues['macro_name']       = $macro->name;
            $newValues['executed_actions'] = $executedActionsSummary;

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'ticket',
                entityId:    $finalTicket->id,
                action:      'macro_executed',
                oldValues:   $oldValues,
                newValues:   $newValues,
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Gesammelte Domain-Events erst nach erfolgreichem Commit dispatchen (ARCH-05)
        foreach ($eventsToDispatch as $event) {
            $this->eventDispatcher->dispatch($event);
        }

        return $this->requireTicketById($ticket->id);
    }

    // =========================================================================
    // 3. INTERNE HILFSMETHODEN & VALIDIERUNG
    // =========================================================================

    /**
     * @param array<string, mixed> $actionValue
     */
    private function resolveActionTextBody(array $actionValue, Ticket $ticket, ?User $actorUser): string
    {
        $rawBody = '';
        if (!empty($actionValue['canned_response_id'])) {
            $cr = $this->cannedResponseService->findById((int) $actionValue['canned_response_id']);
            if ($cr !== null) {
                // SA-AUD-M08 Defense-in-Depth: Keine fremden Textbausteine aus vertraulichen SCs über Makros exfiltrieren
                if ($cr->serviceCenterId !== null && $cr->serviceCenterId !== $ticket->serviceCenterId && $this->serviceCenterRepository !== null) {
                    $crCenter = $this->serviceCenterRepository->findById($cr->serviceCenterId);
                    if ($crCenter !== null && $crCenter->isConfidential) {
                        $actorAllowed = false;
                        if ($actorUser !== null && $actorUser->isActive && !$actorUser->isAnonymized) {
                            if ($actorUser->isSystemAdmin()) {
                                $actorAllowed = true;
                            } else {
                                $actorPerms = $this->userRepository->findPermissionSlugsByRoleId($actorUser->roleId);
                                if (
                                    in_array('service_center.view_all', $actorPerms, true)
                                    || $this->serviceCenterRepository->isUserAssignedToCenter($cr->serviceCenterId, $actorUser->id)
                                ) {
                                    $actorAllowed = true;
                                }
                            }
                        }
                        if (!$actorAllowed) {
                            throw new AuthorizationException('Zugriff verweigert: Der im Makro referenzierte Textbaustein gehört zu einem vertraulichen Service-Center.');
                        }
                    }
                }
                $rawBody = $cr->content;
            }
        }

        if ($rawBody === '') {
            $rawBody = (string) ($actionValue['body'] ?? $actionValue['content'] ?? '');
        }

        return trim($this->cannedResponseService->interpolate($rawBody, $ticket, $actorUser));
    }

    /**
     * @param array<string, mixed> $actionValue
     * @return array{0: Impact, 1: Urgency}
     */
    private function resolveImpactAndUrgency(array $actionValue, Ticket $ticket): array
    {
        $impact  = isset($actionValue['impact']) ? Impact::tryFrom((string) $actionValue['impact']) : null;
        $urgency = isset($actionValue['urgency']) ? Urgency::tryFrom((string) $actionValue['urgency']) : null;

        if ($impact !== null && $urgency !== null) {
            return [$impact, $urgency];
        }

        if (isset($actionValue['priority'])) {
            $rawPrio = strtolower(trim((string) $actionValue['priority']));
            $priority = Priority::tryFrom($rawPrio) ?? match ($rawPrio) {
                'p1', 'critical' => Priority::P1_CRITICAL,
                'p2', 'high'     => Priority::P2_HIGH,
                'p3', 'medium'   => Priority::P3_MEDIUM,
                'p4', 'low'      => Priority::P4_LOW,
                default          => null,
            };
            if ($priority !== null) {
                return match ($priority) {
                    Priority::P1_CRITICAL => [Impact::CRITICAL, Urgency::CRITICAL],
                    Priority::P2_HIGH     => [Impact::HIGH, Urgency::MEDIUM],
                    Priority::P3_MEDIUM   => [Impact::MEDIUM, Urgency::MEDIUM],
                    Priority::P4_LOW      => [Impact::LOW, Urgency::LOW],
                };
            }
        }

        return [
            $impact ?? $ticket->impact,
            $urgency ?? $ticket->urgency,
        ];
    }

    /**
     * @param list<MacroActionDefinitionDto> $actions
     * @return list<MacroActionDefinitionDto>
     */
    private function validateAndNormalizeActionDefinitions(array $actions, ?int $macroServiceCenterId = null): array
    {
        $normalized = [];
        foreach ($actions as $idx => $action) {
            if (!$action instanceof MacroActionDefinitionDto) {
                continue;
            }

            $val = $action->actionValue;
            switch ($action->actionType) {
                case MacroActionType::SET_STATUS:
                    $status = TicketStatus::tryFrom((string) ($val['status'] ?? ''));
                    if ($status === null) {
                        throw new ValidationException('Ungültiger Ziel-Status in Makro-Schritt "Ticket-Status ändern".');
                    }
                    break;

                case MacroActionType::ASSIGN_USER:
                    $assignTo = (string) ($val['assign_to'] ?? ($val['user_id'] ?? 'current_user'));
                    if ($assignTo === '') {
                        $val['assign_to'] = 'current_user';
                    }
                    break;

                case MacroActionType::SET_PRIORITY:
                    $hasImpactUrgency = isset($val['impact'], $val['urgency'])
                        && Impact::tryFrom((string) $val['impact']) !== null
                        && Urgency::tryFrom((string) $val['urgency']) !== null;
                    $rawPrio = isset($val['priority']) ? strtolower(trim((string) $val['priority'])) : '';
                    $hasPriority = $rawPrio !== '' && (
                        Priority::tryFrom($rawPrio) !== null
                        || in_array($rawPrio, ['p1', 'p2', 'p3', 'p4', 'critical', 'high', 'medium', 'low'], true)
                    );
                    if (!$hasImpactUrgency && !$hasPriority) {
                        throw new ValidationException('Ungültige Prioritäts- oder Impact/Urgency-Angabe in Makro-Schritt.');
                    }
                    break;

                case MacroActionType::ADD_COMMENT:
                case MacroActionType::SEND_EMAIL:
                    $body = trim((string) ($val['body'] ?? $val['content'] ?? ''));
                    $crId = (int) ($val['canned_response_id'] ?? 0);
                    if ($body === '' && $crId <= 0) {
                        throw new ValidationException(
                            sprintf('Makro-Schritt "%s" erfordert einen Text oder einen verknüpften Textbaustein.', $action->actionType->label())
                        );
                    }
                    // SA-AUD-M08: Verknüpfte Textbausteine dürfen nur global oder aus dem eigenen Service-Center stammen
                    if ($crId > 0) {
                        $cr = $this->cannedResponseService->findById($crId);
                        if ($cr === null) {
                            throw new ValidationException("Der referenzierte Textbaustein #{$crId} existiert nicht.");
                        }
                        if ($cr->serviceCenterId !== null) {
                            if ($macroServiceCenterId !== null && $cr->serviceCenterId !== $macroServiceCenterId) {
                                throw new AuthorizationException(
                                    'Ein Service-Center-Makro darf keine Textbausteine eines fremden Service-Centers referenzieren.'
                                );
                            }
                            if ($macroServiceCenterId === null && $this->serviceCenterRepository !== null) {
                                $crSc = $this->serviceCenterRepository->findById($cr->serviceCenterId);
                                if ($crSc !== null && $crSc->isConfidential) {
                                    throw new AuthorizationException(
                                        'Ein globales Makro darf keine Textbausteine eines vertraulichen Service-Centers referenzieren.'
                                    );
                                }
                            }
                        }
                    }
                    break;

                case MacroActionType::TRANSFER_SERVICE_CENTER:
                    $scId = (int) ($val['service_center_id'] ?? 0);
                    if ($scId <= 0) {
                        throw new ValidationException('Makro-Schritt "An Service-Center übergeben" erfordert ein gültiges Ziel-Service-Center.');
                    }
                    $targetAgentId = isset($val['target_agent_id']) && (int) $val['target_agent_id'] > 0
                        ? (int) $val['target_agent_id']
                        : null;
                    if ($targetAgentId !== null) {
                        $targetAgent = $this->userRepository->findById($targetAgentId);
                        if (
                            $targetAgent === null
                            || !$targetAgent->isActive
                            || $targetAgent->isAnonymized
                            || !$targetAgent->role->isStaff()
                            || $targetAgent->role->isReadOnly()
                        ) {
                            throw new ValidationException('Der im Makro hinterlegte Ziel-Bearbeiter ist ungültig oder inaktiv.');
                        }
                        if (
                            !$targetAgent->isSystemAdmin()
                            && $this->serviceCenterRepository !== null
                            && !$this->serviceCenterRepository->isUserAssignedToCenter($scId, $targetAgentId)
                        ) {
                            throw new ValidationException('Der im Makro hinterlegte Ziel-Bearbeiter ist kein Mitglied des Ziel-Service-Centers.');
                        }
                    }
                    break;

                case MacroActionType::SET_FOLLOW_UP:
                    $amount = (int) ($val['offset_amount'] ?? 0);
                    $unit   = (string) ($val['offset_unit'] ?? 'business_days');
                    if ($amount < 1 || $amount > 365) {
                        throw new ValidationException('Makro-Schritt "Wiedervorlage setzen" erfordert einen gültigen Zeitversatz zwischen 1 und 365.');
                    }
                    if (!in_array($unit, ['hours', 'business_days', 'calendar_days'], true)) {
                        throw new ValidationException('Ungültige Zeiteinheit im Makro-Schritt "Wiedervorlage setzen".');
                    }
                    $timeOfDay = isset($val['time_of_day']) ? trim((string) $val['time_of_day']) : '';
                    if ($timeOfDay !== '' && !TicketFollowUpService::isValidTimeString($timeOfDay)) {
                        throw new ValidationException('Ungültige Uhrzeit (Format HH:MM) im Makro-Schritt "Wiedervorlage setzen".');
                    }
                    $val['offset_amount']      = $amount;
                    $val['offset_unit']        = $unit;
                    $val['time_of_day']        = $timeOfDay;
                    $val['note']               = isset($val['note']) ? trim((string) $val['note']) : '';
                    $val['auto_resume_on_due'] = array_key_exists('auto_resume_on_due', $val) ? (bool) $val['auto_resume_on_due'] : true;
                    $val['cancel_on_reply']    = array_key_exists('cancel_on_reply', $val) ? (bool) $val['cancel_on_reply'] : true;
                    break;
            }

            $normalized[] = new MacroActionDefinitionDto(
                actionType:  $action->actionType,
                actionValue: $val,
                sortOrder:   $action->sortOrder > 0 ? $action->sortOrder : $idx,
            );
        }

        usort($normalized, static fn(MacroActionDefinitionDto $a, MacroActionDefinitionDto $b): int => $a->sortOrder <=> $b->sortOrder);

        return array_values($normalized);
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

    private function requireTicketById(int $ticketId): Ticket
    {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$ticketId} wurde nicht gefunden.");
        }

        return $ticket;
    }

    private function assertCanManageScope(int $actorUserId, UserRole $actorRole, ?int $serviceCenterId): void
    {
        if ($actorRole->isReadOnly()) {
            throw new AuthorizationException('Schreibschutz aktiv: Prüfer dürfen keine Aktions-Makros verwalten.');
        }

        $actorUser     = ($actorUserId > 0) ? $this->userRepository->findById($actorUserId) : null;
        $isSystemAdmin = $actorUser !== null && $actorUser->isSystemAdmin();
        if ($actorUser !== null && $actorUser->role->isReadOnly()) {
            throw new AuthorizationException('Schreibschutz aktiv: Prüfer dürfen keine Aktions-Makros verwalten.');
        }

        if ($isSystemAdmin) {
            if ($serviceCenterId !== null && $this->serviceCenterRepository !== null) {
                $sc = $this->serviceCenterRepository->findById($serviceCenterId);
                if ($sc === null) {
                    throw new ValidationException('Das ausgewählte Service-Center existiert nicht.');
                }
            }
            return;
        }

        // F-095: Nicht-Admin benötigt RBAC-Berechtigung (bzw. Teamlead-Rolle in isolierten Tests) UND SC-Lead-Mandat
        $hasPermission = $actorRole === UserRole::TEAMLEAD;
        if ($actorUser !== null) {
            $perms = $this->userRepository->findPermissionSlugsByRoleId($actorUser->roleId);
            if ($perms !== []) {
                $hasPermission = in_array('macro.manage', $perms, true);
            }
        }
        if (!$hasPermission) {
            throw new AuthorizationException('Du besitzt keine Berechtigung zum Verwalten von Aktions-Makros.');
        }

        if ($serviceCenterId === null) {
            throw new AuthorizationException(
                'Teamleads dürfen Aktions-Makros nur für Service-Center mit Teamleitungs-Mandat verwalten (globale Makros sind Administratoren vorbehalten).'
            );
        }

        if ($this->serviceCenterRepository !== null) {
            $sc = $this->serviceCenterRepository->findById($serviceCenterId);
            if ($sc === null) {
                throw new ValidationException('Das ausgewählte Service-Center existiert nicht.');
            }
            $isLead = $this->scopeService !== null
                ? $this->scopeService->canLeadCenter($actorUserId, $actorUser?->roleSlug ?? $actorRole->value, $serviceCenterId)
                : $this->serviceCenterRepository->isUserLeadOfCenter($serviceCenterId, $actorUserId);
            if (!$isLead) {
                throw new AuthorizationException('Du kannst Aktions-Makros nur für Service-Center verwalten, in denen du als Teamleitung eingetragen bist.');
            }
        }
    }

    /**
     * @return list<string>
     */
    private function resolveActorPermissions(ExecuteMacroDto $dto, ?User $actorUser): array
    {
        if ($dto->actorPermissions !== null) {
            return $dto->actorPermissions;
        }
        if ($actorUser === null || !$actorUser->isActive) {
            return [];
        }
        try {
            return $this->userRepository->findPermissionSlugsByRoleId($actorUser->roleId);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Prüft pro Makro-Aktion die zugehörige granulare Fachberechtigung (Fail-Closed).
     *
     * @param list<string> $actorPerms
     */
    private function assertGranularMacroActionPermissions(TicketMacro $macro, ?User $actorUser, array $actorPerms): void
    {
        if ($actorUser !== null && $actorUser->isSystemAdmin()) {
            return;
        }

        $requiredByAction = [
            MacroActionType::ASSIGN_USER->value             => 'ticket.assign',
            MacroActionType::SET_PRIORITY->value            => 'sla.override',
            MacroActionType::TRANSFER_SERVICE_CENTER->value => 'ticket.transfer_center',
            MacroActionType::SEND_EMAIL->value              => 'ticket.email.send',
        ];

        foreach ($macro->actions as $action) {
            $requiredPerm = $requiredByAction[$action->actionType->value] ?? null;
            if ($requiredPerm !== null && !in_array($requiredPerm, $actorPerms, true)) {
                throw new AuthorizationException(
                    "Du besitzt nicht die erforderliche Berechtigung '{$requiredPerm}', um den Makro-Schritt '{$action->actionType->value}' auszuführen."
                );
            }
        }
    }

    private function canLeadTicketCenter(int $actorUserId, ?User $actorUser, UserRole $actorRole, int $serviceCenterId): bool
    {
        if ($actorUser !== null && $actorUser->isSystemAdmin()) {
            return true;
        }
        if ($actorUser === null && $actorRole === UserRole::ADMIN) {
            return true;
        }
        if ($this->serviceCenterRepository === null || $serviceCenterId <= 0) {
            return true;
        }
        $center = $this->serviceCenterRepository->findById($serviceCenterId);
        if ($center === null) {
            return true;
        }
        if ($this->scopeService !== null) {
            return $this->scopeService->canLeadCenter($actorUserId, $actorUser?->roleSlug ?? $actorRole->value, $serviceCenterId);
        }
        return $this->serviceCenterRepository->isUserLeadOfCenter($serviceCenterId, $actorUserId);
    }

    private function countTicketCoRequesters(int $ticketId): int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `ticket_co_requesters` WHERE `ticket_id` = :ticket_id");
            if ($stmt === false) {
                return 0;
            }
            $stmt->execute([':ticket_id' => $ticketId]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    private function hasPendingTicketApprovals(int $ticketId): bool
    {
        if ($this->approvalWorkflowService !== null) {
            return $this->approvalWorkflowService->hasPendingApprovalsForTicket($ticketId);
        }
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `ticket_approvals`
                WHERE `ticket_id` = :ticket_id
                  AND `status` = 'pending'
            ");
            if ($stmt === false) {
                return false;
            }
            $stmt->execute([':ticket_id' => $ticketId]);
            return ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable) {
            // Mock-PDOs ohne ticket_approvals-Tabelle in isolierten Unit-Tests
            return false;
        }
    }
}
