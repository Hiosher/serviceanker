<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\Core\Translator;
use App\DTOs\AddTicketCoRequesterDto;
use App\DTOs\ChangePrimaryRequesterDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RemoveTicketCoRequesterDto;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketCoRequesterAddedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Ticket;
use App\Models\TicketCoRequester;
use App\Models\User;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für zusätzliche Melder (Mitmelder / Co-Requester), Selbst-Austritt
 * und nachträglichen Hauptmelder-Wechsel bei Incidents und Service Requests (F-114).
 *
 * Fachliche & Sicherheits-Invarianten:
 * - Exakt 1 Hauptmelder (`tickets.requester_id`) + 0..20 aktive Mitmelder (`ticket_co_requesters`).
 * - Nur aktive, nicht anonymisierte ServiceAnker-Benutzerkonten sind als Mitmelder zulässig.
 * - Beidseitige Anti-Leak- & 4AP-Grenze: Bereits aktive interne Zuarbeiter (`F-077`) sowie aktive
 *   oder bereits entschiedene Genehmiger am selben Ticket dürfen nicht als Mitmelder oder neuer
 *   Hauptmelder hinzugefügt werden.
 * - Vertrauliche Service-Center (`is_confidential`): Endanwender-Mitmelder und „Im Auftrag“ sind
 *   über `service_centers.allow_requester_co_requesters` (Standard: deaktiviert bei vertraulichen
 *   Centern) sowie `service_catalog_items.allow_co_requesters`/`allow_on_behalf_of` steuerbar;
 *   Staff mit `ticket.work` benötigt bei externen Personen eine explizite Bestätigung
 *   (`confidential_acknowledged = true`).
 * - Transaktionshoheit & Audit-Trail in derselben DB-Transaktion; Domain-Events erst nach `commit()`.
 */
final readonly class TicketCoRequesterService
{
    public const MAX_CO_REQUESTERS_PER_TICKET = 20;

    public function __construct(
        private PDO $pdo,
        private TicketCoRequesterRepository $coRequesterRepository,
        private TicketRepository $ticketRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private EventDispatcher $eventDispatcher,
        private ClockInterface $clock,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?TicketCollaborationService $collaborationService = null,
        private ?ApprovalWorkflowService $approvalWorkflowService = null,
    ) {}

    // =========================================================================
    // 1. ABFRAGEN, RECHTE- & KONFIGURATIONSPRÜFUNGEN
    // =========================================================================

    /**
     * @return list<TicketCoRequester>
     */
    public function listCoRequesters(int $ticketId): array
    {
        return $this->coRequesterRepository->findByTicketId($ticketId);
    }

    /**
     * @return list<int>
     */
    public function findCoRequesterUserIds(int $ticketId): array
    {
        return $this->coRequesterRepository->findUserIdsByTicketId($ticketId);
    }

    /**
     * @return list<int>
     */
    public function findTicketIdsForCoRequesterUser(int $userId): array
    {
        return $this->coRequesterRepository->findTicketIdsForCoRequesterUser($userId);
    }

    public function isCoRequester(int $ticketId, int $userId): bool
    {
        return $this->coRequesterRepository->isCoRequester($ticketId, $userId);
    }

    public function isAnyRequester(Ticket $ticket, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        if ($ticket->requesterId === $userId) {
            return true;
        }

        return $this->coRequesterRepository->isCoRequester($ticket->id, $userId);
    }

    /**
     * Liefert alle aktiven Melder (Hauptmelder + Mitmelder) dedupliziert für E-Mail-Benachrichtigungen.
     *
     * @return list<User>
     */
    public function resolveAllRequesterUsers(Ticket $ticket): array
    {
        $ids = array_merge([$ticket->requesterId], $this->coRequesterRepository->findUserIdsByTicketId($ticket->id));
        $users = [];
        foreach (array_values(array_unique(array_map('intval', $ids))) as $uid) {
            if ($uid <= 0) {
                continue;
            }
            $u = $this->userRepository->findById($uid);
            if ($u !== null && $u->isActive && !$u->isAnonymized && trim($u->email) !== '') {
                $users[] = $u;
            }
        }

        return $users;
    }

    /**
     * Prüft, ob Endanwender (Nicht-Staff) für dieses Service-Center und diese Vorlage
     * Tickets „Im Auftrag von“ erstellen dürfen.
     */
    public function canEndUserUseOnBehalfOf(?int $serviceCenterId, ?int $catalogItemId = null): bool
    {
        if ($serviceCenterId !== null && $serviceCenterId > 0) {
            $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
            try {
                $center = $scRepo->findById($serviceCenterId);
                if ($center !== null && !$center->allowRequesterCoRequesters) {
                    return false;
                }
            } catch (Throwable) {
                // Fail-Closed bei Vertraulichkeits-Unsicherheit
                return false;
            }
        }

        if ($catalogItemId !== null && $catalogItemId > 0) {
            try {
                $item = $this->ticketRepository->findCatalogItemById($catalogItemId);
                if ($item !== null && !$item->allowOnBehalfOf) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }

    /**
     * Prüft, ob Endanwender (Nicht-Staff) für dieses Service-Center und diese Vorlage
     * weitere Melder (Mitmelder) hinzufügen dürfen.
     */
    public function canEndUserManageCoRequesters(?int $serviceCenterId, ?int $catalogItemId = null): bool
    {
        if ($serviceCenterId !== null && $serviceCenterId > 0) {
            $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
            try {
                $center = $scRepo->findById($serviceCenterId);
                if ($center !== null && !$center->allowRequesterCoRequesters) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        if ($catalogItemId !== null && $catalogItemId > 0) {
            try {
                $item = $this->ticketRepository->findCatalogItemById($catalogItemId);
                if ($item !== null && !$item->allowCoRequesters) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }

    /**
     * Prüft, ob ein Bearbeiter (Staff) die operative Berechtigung (`ticket.work` + Center-Zugehörigkeit)
     * besitzt, Mitmelder zu verwalten oder den Hauptmelder zu wechseln.
     */
    public function hasStaffManagePermission(Ticket $ticket, User $actor): bool
    {
        if (!$actor->isActive || $actor->isAnonymized || $actor->role === UserRole::REVISOR) {
            return false;
        }

        // Admin-Wildcard strikt nur für System-Admin (`role_slug === 'admin'`)
        if ($actor->isSystemAdmin()) {
            return true;
        }

        $perms = $this->userRepository->findPermissionSlugsByRoleId($actor->roleId);
        if (!in_array('ticket.work', $perms, true)) {
            return false;
        }

        if (in_array('service_center.view_all', $perms, true)) {
            return true;
        }

        if ($this->serviceCenterRepository !== null) {
            return $this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $actor->id);
        }

        return true;
    }

    /**
     * Prüft, ob ein bestimmter Benutzer im Ticket-Detail Mitmelder hinzufügen darf.
     */
    public function canUserAddCoRequester(Ticket $ticket, int $userId): bool
    {
        if ($userId <= 0 || $ticket->status === TicketStatus::CLOSED) {
            return false;
        }

        $actor = $this->userRepository->findById($userId);
        if ($actor === null || !$actor->isActive || $actor->isAnonymized || $actor->role === UserRole::REVISOR) {
            return false;
        }

        if ($this->hasStaffManagePermission($ticket, $actor)) {
            return true;
        }

        return $ticket->requesterId === $actor->id
            && $this->canEndUserManageCoRequesters($ticket->serviceCenterId, $ticket->catalogItemId);
    }

    /**
     * Prüft, ob das Hinzufügen eines Benutzers zu einem Ticket eine explizite Vertraulichkeits-Bestätigung
     * durch Staff erfordert (vertrauliches Service-Center & Zielperson außerhalb des Centers).
     */
    public function requiresConfidentialAcknowledgement(Ticket $ticket, ?int $targetUserId = null): bool
    {
        $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        try {
            $center = $scRepo->findById($ticket->serviceCenterId);
        } catch (Throwable) {
            return false;
        }

        if ($center === null || !$center->isConfidential) {
            return false;
        }

        if ($targetUserId === null || $targetUserId <= 0) {
            return true;
        }

        $targetUser = $this->userRepository->findById($targetUserId);
        if ($targetUser !== null && $targetUser->isActive) {
            if ($targetUser->isSystemAdmin() || $targetUser->role === UserRole::REVISOR) {
                return false;
            }
            $perms = $this->userRepository->findPermissionSlugsByRoleId($targetUser->roleId);
            if (in_array('service_center.view_all', $perms, true)) {
                return false;
            }
            if ($scRepo->isUserAssignedToCenter($ticket->serviceCenterId, $targetUser->id)) {
                return false;
            }
        }

        return true;
    }

    // =========================================================================
    // 2. INITIALE MITMELDER BEI TICKET-ERSTELLUNG (TRANSAKTIONS-HELFER)
    // =========================================================================

    /**
     * Validiert und normalisiert initiale Mitmelder-IDs vor dem Speichern eines neuen Tickets.
     * Muss vor Beginn der DB-Transaktion in TicketService aufgerufen werden.
     *
     * @param list<int> $requestedCoRequesterIds
     * @return list<int>
     */
    public function validateInitialCoRequestersForCreation(
        int $primaryRequesterId,
        int $creatorUserId,
        bool $isStaffCreator,
        int $serviceCenterId,
        ?int $catalogItemId,
        array $requestedCoRequesterIds,
    ): array {
        $isOnBehalf = ($creatorUserId > 0 && $creatorUserId !== $primaryRequesterId);

        if (!$isStaffCreator) {
            if ($isOnBehalf && !$this->canEndUserUseOnBehalfOf($serviceCenterId, $catalogItemId)) {
                throw new ValidationException(Translator::trans('tickets.co_requesters.errors.on_behalf_disabled'));
            }
            if ($requestedCoRequesterIds !== [] && !$this->canEndUserManageCoRequesters($serviceCenterId, $catalogItemId)) {
                throw new ValidationException(Translator::trans('tickets.co_requesters.errors.disabled_for_end_users'));
            }
        }

        $normalized = [];
        foreach ($requestedCoRequesterIds as $rawId) {
            $uid = (int) $rawId;
            if ($uid > 0 && $uid !== $primaryRequesterId && !in_array($uid, $normalized, true)) {
                $normalized[] = $uid;
            }
        }

        // Endanwender, die im Auftrag melden, bleiben automatisch als Mitmelder beteiligt;
        // Bearbeiter (Staff) werden bei „Im Auftrag“ ausdrücklich NICHT automatisch Mitmelder (F-114).
        if ($isOnBehalf && !$isStaffCreator && !in_array($creatorUserId, $normalized, true)) {
            array_unshift($normalized, $creatorUserId);
        }

        if (count($normalized) > self::MAX_CO_REQUESTERS_PER_TICKET) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.max_limit_reached', [
                'max' => self::MAX_CO_REQUESTERS_PER_TICKET,
            ]));
        }

        foreach ($normalized as $uid) {
            $u = $this->userRepository->findById($uid);
            if ($u === null || !$u->isActive || $u->isAnonymized) {
                throw new ValidationException(Translator::trans('tickets.co_requesters.errors.invalid_user'));
            }
        }

        return $normalized;
    }

    /**
     * Persistiert vorvalidierte initiale Mitmelder innerhalb einer laufenden Ticket-Erstellungs-Transaktion.
     *
     * @param list<int> $coRequesterUserIds
     */
    public function persistInitialCoRequestersInTransaction(
        int $ticketId,
        array $coRequesterUserIds,
        int $addedByUserId,
        bool $confidentialAcknowledged,
        \DateTimeImmutable $nowUtc,
    ): void {
        foreach ($coRequesterUserIds as $uid) {
            if ($uid <= 0) {
                continue;
            }
            $this->coRequesterRepository->insert(
                ticketId:                 $ticketId,
                userId:                   $uid,
                addedByUserId:            $addedByUserId,
                confidentialAcknowledged: $confidentialAcknowledged,
                nowUtc:                   $nowUtc,
            );
        }
    }

    // =========================================================================
    // 3. MITMELDER HINZUFÜGEN, ENTFERNEN (INKL. SELBST-AUSTRITT) & HAUPTMELDER-WECHSEL
    // =========================================================================

    public function addCoRequester(AddTicketCoRequesterDto $dto): TicketCoRequester
    {
        $ticket = $this->requireTicket($dto->ticketId);
        if ($ticket->status === TicketStatus::CLOSED) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.ticket_closed'));
        }

        $actor = $this->userRepository->findById($dto->actorUserId);
        if ($actor === null || !$actor->isActive || $actor->isAnonymized || $actor->role === UserRole::REVISOR) {
            throw new AuthorizationException(Translator::trans('tickets.co_requesters.errors.unauthorized'));
        }

        $isStaffManager = $this->hasStaffManagePermission($ticket, $actor);
        $isPrimaryRequester = ($ticket->requesterId === $actor->id);

        if (!$isStaffManager) {
            if (!$isPrimaryRequester) {
                throw new AuthorizationException(Translator::trans('tickets.co_requesters.errors.only_primary_or_staff'));
            }
            if (!$this->canEndUserManageCoRequesters($ticket->serviceCenterId, $ticket->catalogItemId)) {
                throw new AuthorizationException(Translator::trans('tickets.co_requesters.errors.disabled_for_end_users'));
            }
        }

        if ($dto->targetUserId <= 0) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.user_required'));
        }
        if ($dto->targetUserId === $ticket->requesterId) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.already_primary'));
        }

        $targetUser = $this->userRepository->findById($dto->targetUserId);
        if ($targetUser === null || !$targetUser->isActive || $targetUser->isAnonymized) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.invalid_user'));
        }

        if ($this->coRequesterRepository->isCoRequester($ticket->id, $targetUser->id)) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.already_added'));
        }

        $currentCount = $this->coRequesterRepository->countByTicketId($ticket->id);
        if ($currentCount >= self::MAX_CO_REQUESTERS_PER_TICKET) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.max_limit_reached', [
                'max' => self::MAX_CO_REQUESTERS_PER_TICKET,
            ]));
        }

        // Beidseitige Anti-Leak- & 4AP-Grenze gegen bestehende interne Zuarbeiter und Genehmiger
        $this->assertTargetNotConflictingWithInternalOrApprover($ticket, $targetUser);

        $requiresConfAck = $isStaffManager && $this->requiresConfidentialAcknowledgement($ticket, $targetUser->id);
        if ($requiresConfAck && !$dto->confidentialAcknowledged) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.confidential_ack_required'), [
                'confidential_acknowledged' => 'required',
            ]);
        }

        $now = $this->clock->now();
        $coReqId = 0;

        $this->pdo->beginTransaction();
        try {
            $coReqId = $this->coRequesterRepository->insert(
                ticketId:                 $ticket->id,
                userId:                   $targetUser->id,
                addedByUserId:            $actor->id,
                confidentialAcknowledged: $requiresConfAck && $dto->confidentialAcknowledged,
                nowUtc:                   $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket_co_requester',
                entityId:    $coReqId,
                action:      'ticket_co_requester_added',
                oldValues:   null,
                newValues:   [
                    'ticket_id'                 => $ticket->id,
                    'ticket_number'             => $ticket->ticketNumber,
                    'user_id'                   => $targetUser->id,
                    'user_name'                 => $targetUser->fullName(),
                    'added_by_staff'            => $isStaffManager,
                    'confidential_acknowledged' => $requiresConfAck && $dto->confidentialAcknowledged,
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

        // Domain-Event erst nach erfolgreichem Commit feuern (Architekturregel 7)
        $freshTicket = $this->ticketRepository->findById($ticket->id) ?? $ticket;
        try {
            $this->eventDispatcher->dispatch(new TicketCoRequesterAddedEvent(
                ticket:            $freshTicket,
                coRequester:       $targetUser,
                actorUserId:       $actor->id,
                actorName:         $actor->fullName(),
                isOnBehalfCreator: false,
                occurredAt:        $now,
            ));
        } catch (Throwable) {
            // Mail-Queueing darf die abgeschlossene DB-Transaktion nicht nachträglich scheitern lassen
        }

        foreach ($this->coRequesterRepository->findByTicketId($ticket->id) as $item) {
            if ($item->id === $coReqId || $item->userId === $targetUser->id) {
                return $item;
            }
        }

        throw new RuntimeException('Hinzugefügter Mitmelder konnte nicht geladen werden.');
    }

    public function removeCoRequester(RemoveTicketCoRequesterDto $dto): void
    {
        $ticket = $this->requireTicket($dto->ticketId);
        if ($ticket->status === TicketStatus::CLOSED) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.ticket_closed'));
        }

        $actor = $this->userRepository->findById($dto->actorUserId);
        if ($actor === null || !$actor->isActive || $actor->isAnonymized || $actor->role === UserRole::REVISOR) {
            throw new AuthorizationException(Translator::trans('tickets.co_requesters.errors.unauthorized'));
        }

        $existing = null;
        foreach ($this->coRequesterRepository->findByTicketId($ticket->id) as $item) {
            if ($item->userId === $dto->targetUserId) {
                $existing = $item;
                break;
            }
        }
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('tickets.co_requesters.errors.not_found'));
        }

        $isSelfLeave = ($actor->id === $dto->targetUserId);
        $isStaffManager = $this->hasStaffManagePermission($ticket, $actor);
        $isPrimaryRequester = ($ticket->requesterId === $actor->id);

        if (!$isSelfLeave && !$isStaffManager && !$isPrimaryRequester) {
            throw new AuthorizationException(Translator::trans('tickets.co_requesters.errors.cannot_remove'));
        }

        $this->pdo->beginTransaction();
        try {
            $this->coRequesterRepository->deleteByTicketAndUser($ticket->id, $dto->targetUserId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket_co_requester',
                entityId:    $existing->id,
                action:      $isSelfLeave ? 'ticket_co_requester_self_left' : 'ticket_co_requester_removed',
                oldValues:   [
                    'ticket_id'     => $ticket->id,
                    'ticket_number' => $ticket->ticketNumber,
                    'user_id'       => $existing->userId,
                    'user_name'     => $existing->userName,
                ],
                newValues:   null,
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
    }

    public function changePrimaryRequester(ChangePrimaryRequesterDto $dto): Ticket
    {
        $ticket = $this->requireTicket($dto->ticketId);
        if ($ticket->status === TicketStatus::CLOSED) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.ticket_closed'));
        }

        $actor = $this->userRepository->findById($dto->actorUserId);
        if ($actor === null || !$this->hasStaffManagePermission($ticket, $actor)) {
            throw new AuthorizationException(Translator::trans('tickets.co_requesters.errors.only_staff_primary_change'));
        }

        if ($dto->newRequesterUserId <= 0) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.user_required'));
        }
        if ($dto->newRequesterUserId === $ticket->requesterId) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.already_primary'));
        }

        $newPrimary = $this->userRepository->findById($dto->newRequesterUserId);
        if ($newPrimary === null || !$newPrimary->isActive || $newPrimary->isAnonymized) {
            throw new ValidationException(Translator::trans('tickets.co_requesters.errors.invalid_user'));
        }

        $wasAlreadyCoRequester = $this->coRequesterRepository->isCoRequester($ticket->id, $newPrimary->id);
        if (!$wasAlreadyCoRequester) {
            $this->assertTargetNotConflictingWithInternalOrApprover($ticket, $newPrimary);

            $requiresConfAck = $this->requiresConfidentialAcknowledgement($ticket, $newPrimary->id);
            if ($requiresConfAck && !$dto->confidentialAcknowledged) {
                throw new ValidationException(Translator::trans('tickets.co_requesters.errors.confidential_ack_required'), [
                    'confidential_acknowledged' => 'required',
                ]);
            }
        }

        $now = $this->clock->now();
        $oldRequesterId = $ticket->requesterId;
        $oldRequesterName = $ticket->requesterName;
        $keptPreviousAsCoRequester = false;

        $this->pdo->beginTransaction();
        try {
            if ($wasAlreadyCoRequester) {
                $this->coRequesterRepository->deleteByTicketAndUser($ticket->id, $newPrimary->id);
            }

            $this->ticketRepository->updatePrimaryRequester($ticket->id, $newPrimary->id, $now);

            if ($dto->keepPreviousAsCoRequester && $oldRequesterId > 0) {
                $prevUser = $this->userRepository->findById($oldRequesterId);
                $currentCount = $this->coRequesterRepository->countByTicketId($ticket->id);
                if (
                    $prevUser !== null
                    && $prevUser->isActive
                    && !$prevUser->isAnonymized
                    && $currentCount < self::MAX_CO_REQUESTERS_PER_TICKET
                    && !$this->coRequesterRepository->isCoRequester($ticket->id, $oldRequesterId)
                ) {
                    $this->coRequesterRepository->insert(
                        ticketId:                 $ticket->id,
                        userId:                   $oldRequesterId,
                        addedByUserId:            $actor->id,
                        confidentialAcknowledged: $dto->confidentialAcknowledged,
                        nowUtc:                   $now,
                    );
                    $keptPreviousAsCoRequester = true;
                }
            }

            $noteKey = $keptPreviousAsCoRequester
                ? 'tickets.co_requesters.system_comment_primary_changed_kept'
                : 'tickets.co_requesters.system_comment_primary_changed';
            $internalNote = Translator::trans($noteKey, [
                'old_name' => $oldRequesterName,
                'new_name' => $newPrimary->fullName(),
            ]);
            $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $actor->id,
                body:       $internalNote,
                isInternal: true,
                nowUtc:     $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'primary_requester_changed',
                oldValues:   [
                    'requester_id'   => $oldRequesterId,
                    'requester_name' => $oldRequesterName,
                ],
                newValues:   [
                    'requester_id'                 => $newPrimary->id,
                    'requester_name'               => $newPrimary->fullName(),
                    'kept_previous_as_co_requester' => $keptPreviousAsCoRequester,
                    'confidential_acknowledged'    => $dto->confidentialAcknowledged,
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

        return $this->requireTicket($ticket->id);
    }

    // =========================================================================
    // 4. INTERNE HELFER (4AP- & ANTI-LEAK-SCHUTZ)
    // =========================================================================

    private function requireTicket(int $ticketId): Ticket
    {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$ticketId} wurde nicht gefunden.");
        }

        return $ticket;
    }

    private function assertTargetNotConflictingWithInternalOrApprover(Ticket $ticket, User $targetUser): void
    {
        // Anti-Leak: Ein aktiver interner Zuarbeiter (F-077) darf nicht gleichzeitig Melder sein (SA-M17: Fail-Closed)
        if ($this->collaborationService !== null) {
            try {
                if ($this->collaborationService->isUserActiveCollaboratorOnTicket($ticket->id, $targetUser->id, null)) {
                    throw new ValidationException(Translator::trans('tickets.co_requesters.errors.conflict_with_collaborator'));
                }
            } catch (ValidationException $e) {
                throw $e;
            } catch (Throwable $e) {
                $msg = strtolower($e->getMessage());
                if (!str_contains($msg, 'uninitialized') && !str_contains($msg, 'no such table')) {
                    throw new ValidationException('Konfliktprüfung gegen interne Zuarbeiten fehlgeschlagen. Vorgang aus Sicherheitsgründen abgebrochen.');
                }
            }
        }

        // 4AP: Ein aktiver oder bereits entschiedener Genehmiger am selben Ticket darf nicht Melder werden (SA-M17: Fail-Closed)
        if ($this->approvalWorkflowService !== null) {
            try {
                if ($this->approvalWorkflowService->isUserAuthorizedApproverForTicket($ticket->id, $targetUser->id, $targetUser->roleSlug)) {
                    throw new ValidationException(Translator::trans('tickets.co_requesters.errors.conflict_with_approver'));
                }
            } catch (ValidationException $e) {
                throw $e;
            } catch (Throwable $e) {
                $msg = strtolower($e->getMessage());
                if (!str_contains($msg, 'uninitialized') && !str_contains($msg, 'no such table')) {
                    throw new ValidationException('Konfliktprüfung gegen aktive Genehmiger fehlgeschlagen. Vorgang aus Sicherheitsgründen abgebrochen.');
                }
            }
        }
    }
}
