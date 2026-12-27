<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\Core\Translator;
use App\DTOs\AddTicketCollaborationDto;
use App\DTOs\CompleteTicketCollaborationDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RemoveTicketCollaborationDto;
use App\Enums\TicketCollaborationStatus;
use App\Enums\TicketCollaborationTargetType;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketCollaborationAddedEvent;
use App\Events\TicketCollaborationCompletedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Ticket;
use App\Models\TicketCollaboration;
use App\Models\User;
use App\Repositories\CustomGroupRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketCollaborationRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Service für direkte Ticket-Beteiligungen und Zuarbeiten ohne Service-Center-Transfer (F-077).
 *
 * Fachliche & Sicherheits-Invarianten:
 * - Unterstützt 5 Ziel-Typen: aktive Benutzer (inkl. Nicht-Staff), Custom Groups, LDAP-Gruppen,
 *   IRM-Stellen (`org_positions`) und Service-Center.
 * - Anti-Leak: Der ursprüngliche Melder (`ticket.requester_id`) darf niemals als interner
 *   Zuarbeiter hinzugezogen werden (Schutz vor Einsicht in interne Bearbeiter-Notizen).
 * - Vertrauliche Service-Center (`is_confidential`): Externe Zuarbeiten erfordern eine
 *   explizite Bestätigung (`confidentialAcknowledged = true`) und werden im Audit-Trail markiert.
 * - Beim Entfernen (`removed`) erlischt der Sonderzugriff auf das Ticket sofort (Fail-Closed).
 * - Transaktionshoheit & Audit-Trail in derselben Transaktion; Domain-Events erst nach `commit()`.
 */
final readonly class TicketCollaborationService
{
    public function __construct(
        private PDO $pdo,
        private TicketCollaborationRepository $collaborationRepository,
        private TicketRepository $ticketRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private EventDispatcher $eventDispatcher,
        private ClockInterface $clock,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?CustomGroupRepository $customGroupRepository = null,
        private ?IrmRepository $irmRepository = null,
        private ?LdapGroupMappingRepository $ldapGroupMappingRepository = null,
        private ?TicketCoRequesterRepository $coRequesterRepository = null,
    ) {}

    // =========================================================================
    // 1. ZUARBEIT HINZUFÜGEN, ERLEDIGEN & ENTFERNEN
    // =========================================================================

    public function addCollaboration(AddTicketCollaborationDto $dto): TicketCollaboration
    {
        $ticket = $this->requireTicket($dto->ticketId);
        if ($ticket->status === TicketStatus::CLOSED) {
            throw new ValidationException(Translator::trans('tickets.collaboration.errors.ticket_closed'));
        }

        $actor = $this->assertCanManageCollaborations($ticket, $dto->actorUserId);

        $requestNote = trim($dto->requestNote);
        if ($requestNote === '') {
            throw new ValidationException(Translator::trans('tickets.collaboration.errors.note_required'), [
                'request_note' => 'Pflichtfeld',
            ]);
        }

        $targetUserId = null;
        $targetCustomGroupId = null;
        $targetLdapGroupName = null;
        $targetPositionId = null;
        $targetServiceCenterId = null;
        $targetLabel = '';

        switch ($dto->targetType) {
            case TicketCollaborationTargetType::USER:
                $uid = (int) ($dto->targetUserId ?? 0);
                if ($uid <= 0) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.target_required'));
                }
                if ($uid === $ticket->requesterId || $this->isTicketRequesterOrCoRequester($ticket, $uid)) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.cannot_add_requester'));
                }
                $targetUser = $this->userRepository->findById($uid);
                if ($targetUser === null || !$targetUser->isActive) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.invalid_user'));
                }
                $targetUserId = $targetUser->id;
                $targetLabel = $targetUser->fullName();
                break;

            case TicketCollaborationTargetType::CUSTOM_GROUP:
                $gid = (int) ($dto->targetCustomGroupId ?? 0);
                if ($gid <= 0) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.target_required'));
                }
                $groupRepo = $this->customGroupRepository ?? new CustomGroupRepository($this->pdo);
                $group = $groupRepo->findById($gid);
                if ($group === null || !$group->isActive) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.invalid_group'));
                }
                $targetCustomGroupId = $group->id;
                $targetLabel = $group->name;
                break;

            case TicketCollaborationTargetType::LDAP_GROUP:
                $lgName = trim((string) ($dto->targetLdapGroupName ?? ''));
                if ($lgName === '') {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.target_required'));
                }
                $targetLdapGroupName = $lgName;
                $targetLabel = $lgName;
                break;

            case TicketCollaborationTargetType::IRM_POSITION:
                $posId = (int) ($dto->targetPositionId ?? 0);
                if ($posId <= 0) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.target_required'));
                }
                $irmRepo = $this->irmRepository ?? new IrmRepository($this->pdo);
                $position = $irmRepo->findPositionById($posId);
                if ($position === null || !$position->isActive) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.invalid_position'));
                }
                $targetPositionId = $position->id;
                $targetLabel = $position->name;
                break;

            case TicketCollaborationTargetType::SERVICE_CENTER:
                $scId = (int) ($dto->targetServiceCenterId ?? 0);
                if ($scId <= 0) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.target_required'));
                }
                if ($scId === $ticket->serviceCenterId) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.same_service_center'));
                }
                $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
                $sc = $scRepo->findById($scId);
                if ($sc === null || !$sc->isActive) {
                    throw new ValidationException(Translator::trans('tickets.collaboration.errors.invalid_service_center'));
                }
                $targetServiceCenterId = $sc->id;
                $targetLabel = $sc->name;
                break;
        }

        // Vertrauliche Service-Center: Bewusste Bestätigung für externe Ziele erzwingen (Security-Invariante)
        $isConfidentialDisclosure = $this->requiresConfidentialAcknowledgement(
            $ticket,
            $dto->targetType,
            $targetUserId,
            $targetServiceCenterId,
        );
        if ($isConfidentialDisclosure && !$dto->confidentialAcknowledged) {
            throw new ValidationException(Translator::trans('tickets.collaboration.errors.confidential_ack_required'), [
                'confidential_acknowledged' => 'required',
            ]);
        }

        if ($this->collaborationRepository->hasOpenDuplicate(
            $ticket->id,
            $dto->targetType,
            $targetUserId,
            $targetCustomGroupId,
            $targetLdapGroupName,
            $targetPositionId,
            $targetServiceCenterId,
        )) {
            throw new ValidationException(Translator::trans('tickets.collaboration.errors.duplicate_open'));
        }

        $now = $this->clock->now();
        $collabId = 0;

        $this->pdo->beginTransaction();
        try {
            $collabId = $this->collaborationRepository->insert(
                ticketId:                 $ticket->id,
                targetType:               $dto->targetType,
                targetUserId:             $targetUserId,
                targetCustomGroupId:      $targetCustomGroupId,
                targetLdapGroupName:      $targetLdapGroupName,
                targetPositionId:         $targetPositionId,
                targetServiceCenterId:    $targetServiceCenterId,
                requestNote:              $requestNote,
                requestedByUserId:        $actor->id,
                confidentialAcknowledged: $isConfidentialDisclosure && $dto->confidentialAcknowledged,
                nowUtc:                   $now,
            );

            $internalBody = Translator::trans('tickets.collaboration.system_comment_added', [
                'target' => $targetLabel,
                'type'   => $dto->targetType->label(),
                'note'   => $requestNote,
            ]);
            $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $actor->id,
                body:       $internalBody,
                isInternal: true,
                nowUtc:     $now,
            );

            try {
                $this->ticketRepository->recordTicketActivity($ticket->id, $now, $actor->fullName(), false);
                $this->ticketRepository->markTicketReadByUser($ticket->id, $actor->id, $now);
            } catch (Throwable) {
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket_collaboration',
                entityId:    $collabId,
                action:      'ticket_collaboration_added',
                oldValues:   null,
                newValues:   [
                    'ticket_id'                 => $ticket->id,
                    'target_type'               => $dto->targetType->value,
                    'target_user_id'            => $targetUserId,
                    'target_custom_group_id'    => $targetCustomGroupId,
                    'target_ldap_group_name'    => $targetLdapGroupName,
                    'target_position_id'        => $targetPositionId,
                    'target_service_center_id'  => $targetServiceCenterId,
                    'target_label'              => $targetLabel,
                    'confidential_disclosure'   => $isConfidentialDisclosure,
                    'confidential_acknowledged' => $isConfidentialDisclosure && $dto->confidentialAcknowledged,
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

        $collaboration = $this->collaborationRepository->findById($collabId)
            ?? throw new RuntimeException('Gespeicherte Zuarbeit konnte nicht geladen werden.');

        $freshTicket = $this->ticketRepository->findById($ticket->id) ?? $ticket;
        $this->eventDispatcher->dispatch(new TicketCollaborationAddedEvent(
            ticket:        $freshTicket,
            collaboration: $collaboration,
            actorUserId:   $actor->id,
            occurredAt:    $now,
        ));

        return $collaboration;
    }

    public function completeCollaboration(CompleteTicketCollaborationDto $dto): TicketCollaboration
    {
        $ticket = $this->requireTicket($dto->ticketId);
        $collab = $this->collaborationRepository->findById($dto->collaborationId);
        if ($collab === null || $collab->ticketId !== $ticket->id) {
            throw new NotFoundException(Translator::trans('tickets.collaboration.errors.not_found'));
        }

        if ($collab->status !== TicketCollaborationStatus::OPEN) {
            throw new ValidationException(Translator::trans('tickets.collaboration.errors.not_open'));
        }

        $actor = $this->userRepository->findById($dto->actorUserId);
        if ($actor === null || !$actor->isActive) {
            throw new AuthorizationException(Translator::trans('tickets.collaboration.errors.unauthorized'));
        }

        $isBlockedRequester = $actor->id === $ticket->requesterId
            || ($this->coRequesterRepository !== null && $this->coRequesterRepository->isActiveCoRequester($ticket->id, $actor->id));
        $isMatchingTarget = !$isBlockedRequester && $this->doesUserMatchCollaboration($collab, $actor->id);
        $canManageAsStaff = !$isBlockedRequester && $this->hasStaffCollaborationPermission($ticket, $actor, allowTicketWork: true);
        if (!$isMatchingTarget && !$canManageAsStaff) {
            throw new AuthorizationException(Translator::trans('tickets.collaboration.errors.cannot_complete'));
        }

        $cleanNote = trim((string) ($dto->completionNote ?? ''));
        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->collaborationRepository->markCompleted(
                id:                $collab->id,
                completedByUserId: $actor->id,
                completionNote:    $cleanNote !== '' ? $cleanNote : null,
                nowUtc:            $now,
            );

            $commentKey = $cleanNote !== ''
                ? 'tickets.collaboration.system_comment_completed_with_note'
                : 'tickets.collaboration.system_comment_completed';
            $commentBody = Translator::trans($commentKey, [
                'target' => $collab->targetDisplayName(),
                'actor'  => $actor->fullName(),
                'note'   => $cleanNote,
            ]);

            $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $actor->id,
                body:       $commentBody,
                isInternal: true,
                nowUtc:     $now,
            );

            try {
                $this->ticketRepository->recordTicketActivity($ticket->id, $now, $actor->fullName(), false);
                $this->ticketRepository->markTicketReadByUser($ticket->id, $actor->id, $now);
            } catch (Throwable) {
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket_collaboration',
                entityId:    $collab->id,
                action:      'ticket_collaboration_completed',
                oldValues:   ['status' => $collab->status->value],
                newValues:   [
                    'ticket_id'       => $ticket->id,
                    'status'          => TicketCollaborationStatus::COMPLETED->value,
                    'completion_note' => $cleanNote !== '' ? $cleanNote : null,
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

        $updated = $this->collaborationRepository->findById($collab->id) ?? $collab;
        $freshTicket = $this->ticketRepository->findById($ticket->id) ?? $ticket;
        $this->eventDispatcher->dispatch(new TicketCollaborationCompletedEvent(
            ticket:        $freshTicket,
            collaboration: $updated,
            actorUserId:   $actor->id,
            occurredAt:    $now,
        ));

        return $updated;
    }

    public function removeCollaboration(RemoveTicketCollaborationDto $dto): TicketCollaboration
    {
        $ticket = $this->requireTicket($dto->ticketId);
        $actor = $this->assertCanManageCollaborations($ticket, $dto->actorUserId);

        $collab = $this->collaborationRepository->findById($dto->collaborationId);
        if ($collab === null || $collab->ticketId !== $ticket->id) {
            throw new NotFoundException(Translator::trans('tickets.collaboration.errors.not_found'));
        }

        if ($collab->status === TicketCollaborationStatus::REMOVED) {
            throw new ValidationException(Translator::trans('tickets.collaboration.errors.already_removed'));
        }

        $reason = trim((string) ($dto->removalReason ?? ''));
        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->collaborationRepository->markRemoved(
                id:              $collab->id,
                removedByUserId: $actor->id,
                removalReason:   $reason !== '' ? $reason : null,
                nowUtc:          $now,
            );

            $commentKey = $reason !== ''
                ? 'tickets.collaboration.system_comment_removed_with_reason'
                : 'tickets.collaboration.system_comment_removed';
            $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $actor->id,
                body:       Translator::trans($commentKey, [
                    'target' => $collab->targetDisplayName(),
                    'reason' => $reason,
                ]),
                isInternal: true,
                nowUtc:     $now,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actor->id,
                entityType:  'ticket_collaboration',
                entityId:    $collab->id,
                action:      'ticket_collaboration_removed',
                oldValues:   ['status' => $collab->status->value],
                newValues:   [
                    'ticket_id'      => $ticket->id,
                    'status'         => TicketCollaborationStatus::REMOVED->value,
                    'removal_reason' => $reason !== '' ? $reason : null,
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

        return $this->collaborationRepository->findById($collab->id) ?? $collab;
    }

    // =========================================================================
    // 2. ZUGRIFFS-, MATCHING- & EMPFÄNGER-AUFLÖSUNG
    // =========================================================================

    /**
     * @return list<TicketCollaboration>
     */
    public function listForTicket(int $ticketId, bool $includeRemoved = true): array
    {
        return $this->collaborationRepository->findByTicketId($ticketId, $includeRemoved);
    }

    public function doesUserMatchCollaboration(TicketCollaboration $collab, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return match ($collab->targetType) {
            TicketCollaborationTargetType::USER => $collab->targetUserId === $userId,
            TicketCollaborationTargetType::CUSTOM_GROUP => $this->isUserInCustomGroup($collab->targetCustomGroupId, $userId),
            TicketCollaborationTargetType::LDAP_GROUP => $this->isUserInLdapGroup($collab->targetLdapGroupName, $userId),
            TicketCollaborationTargetType::IRM_POSITION => $this->isUserInPosition($collab->targetPositionId, $userId),
            TicketCollaborationTargetType::SERVICE_CENTER => $this->isUserInServiceCenter($collab->targetServiceCenterId, $userId),
        };
    }

    /**
     * Prüft, ob der Benutzer durch eine aktive (nicht entfernte) Zuarbeit Zugriff auf das Ticket hat.
     * Anti-Leak: Der ursprüngliche Melder erhält niemals über diesen Pfad internen Zuarbeiter-Zugriff.
     */
    public function isUserActiveCollaboratorOnTicket(int $ticketId, int $userId, ?int $ticketRequesterId = null): bool
    {
        if ($userId <= 0 || ($ticketRequesterId !== null && $ticketRequesterId === $userId)) {
            return false;
        }
        if ($this->isBlockedRequesterForTicketId($ticketId, $userId)) {
            return false;
        }

        $active = $this->collaborationRepository->findByTicketId($ticketId, includeRemoved: false);
        foreach ($active as $collab) {
            if ($collab->status->grantsTicketAccess() && $this->doesUserMatchCollaboration($collab, $userId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Liefert alle offenen Zuarbeiten am Ticket, die sich direkt oder über Gruppe/Stelle/Center
     * an den angegebenen Benutzer richten (für das persönliche Handlungs-Banner).
     *
     * @return list<TicketCollaboration>
     */
    public function findOpenCollaborationsForUserOnTicket(int $ticketId, int $userId, ?int $ticketRequesterId = null): array
    {
        if ($userId <= 0 || ($ticketRequesterId !== null && $ticketRequesterId === $userId) || $this->isBlockedRequesterForTicketId($ticketId, $userId)) {
            return [];
        }

        $result = [];
        foreach ($this->collaborationRepository->findByTicketId($ticketId, includeRemoved: false) as $collab) {
            if ($collab->status === TicketCollaborationStatus::OPEN && $this->doesUserMatchCollaboration($collab, $userId)) {
                $result[] = $collab;
            }
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    public function findTicketIdsForCollaboratorUser(int $userId, bool $onlyOpen = false): array
    {
        return $this->collaborationRepository->findTicketIdsForUser($userId, $onlyOpen);
    }

    /**
     * Löst alle aktiven Ziel-Benutzer einer Zuarbeit für asynchrone E-Mail-Benachrichtigungen auf.
     *
     * @return list<User>
     */
    public function resolveRecipientUsers(TicketCollaboration $collab, ?int $excludeUserId = null): array
    {
        $userIds = [];

        switch ($collab->targetType) {
            case TicketCollaborationTargetType::USER:
                if ($collab->targetUserId !== null) {
                    $userIds[] = $collab->targetUserId;
                }
                break;

            case TicketCollaborationTargetType::CUSTOM_GROUP:
                if ($collab->targetCustomGroupId !== null) {
                    $groupRepo = $this->customGroupRepository ?? new CustomGroupRepository($this->pdo);
                    $userIds = $groupRepo->findMemberUserIds($collab->targetCustomGroupId);
                }
                break;

            case TicketCollaborationTargetType::LDAP_GROUP:
                if ($collab->targetLdapGroupName !== null && trim($collab->targetLdapGroupName) !== '') {
                    try {
                        $stmt = $this->pdo->prepare("
                            SELECT DISTINCT u.`id`
                            FROM `ldap_group_mappings` lgm
                            INNER JOIN `users` u ON u.`role_id` = lgm.`target_role_id`
                            WHERE lgm.`group_name` = :group_name
                              AND u.`is_active` = 1
                        ");
                        $stmt->execute([':group_name' => $collab->targetLdapGroupName]);
                        $userIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                    } catch (Throwable) {
                    }
                }
                break;

            case TicketCollaborationTargetType::IRM_POSITION:
                if ($collab->targetPositionId !== null) {
                    $irmRepo = $this->irmRepository ?? new IrmRepository($this->pdo);
                    foreach ($irmRepo->findUsersByPosition($collab->targetPositionId, onlyActive: true) as $up) {
                        $userIds[] = $up->userId;
                    }
                }
                break;

            case TicketCollaborationTargetType::SERVICE_CENTER:
                if ($collab->targetServiceCenterId !== null) {
                    $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
                    $userIds = $scRepo->findAssignedUserIds($collab->targetServiceCenterId);
                }
                break;
        }

        $ticket = $this->ticketRepository->findById($collab->ticketId);
        $blockedRequesterIds = $ticket !== null ? $this->getBlockedRequesterIds($ticket) : [];

        $users = [];
        foreach (array_values(array_unique(array_map('intval', $userIds))) as $uid) {
            if ($uid <= 0 || $uid === $excludeUserId || in_array($uid, $blockedRequesterIds, true)) {
                continue;
            }
            $u = $this->userRepository->findById($uid);
            if ($u !== null && $u->isActive && trim($u->email) !== '') {
                $users[] = $u;
            }
        }

        return $users;
    }

    // =========================================================================
    // 3. INTERNE HELFER (RBAC & VERTRAULICHKEIT)
    // =========================================================================

    private function isTicketRequesterOrCoRequester(Ticket $ticket, int $userId): bool
    {
        return in_array($userId, $this->getBlockedRequesterIds($ticket), true);
    }

    /**
     * Liefert alle Melder-IDs eines Tickets (Hauptmelder, Ersteller bei Im-Auftrag, aktive Mitmelder)
     * für den durchgängigen Anti-Leak-Schutz gegen interne Zuarbeiten (F-077 / F-114).
     *
     * @return list<int>
     */
    private function getBlockedRequesterIds(Ticket $ticket): array
    {
        $blocked = [$ticket->requesterId];
        if ($ticket->createdByUserId !== null && $ticket->createdByUserId > 0) {
            $blocked[] = $ticket->createdByUserId;
        }
        try {
            $coReqRepo = $this->coRequesterRepository ?? new TicketCoRequesterRepository($this->pdo);
            foreach ($coReqRepo->findUserIdsByTicketId($ticket->id) as $coUid) {
                $blocked[] = $coUid;
            }
        } catch (Throwable) {
        }

        return array_values(array_unique($blocked));
    }

    private function isBlockedRequesterForTicketId(int $ticketId, int $userId): bool
    {
        try {
            $coReqRepo = $this->coRequesterRepository ?? new TicketCoRequesterRepository($this->pdo);
            if ($coReqRepo->isCoRequester($ticketId, $userId)) {
                return true;
            }
            $ticket = $this->ticketRepository->findById($ticketId);
            if ($ticket !== null && ($ticket->requesterId === $userId || ($ticket->createdByUserId !== null && $ticket->createdByUserId === $userId))) {
                return true;
            }
        } catch (Throwable) {
        }

        return false;
    }

    private function requireTicket(int $ticketId): Ticket
    {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$ticketId} wurde nicht gefunden.");
        }

        return $ticket;
    }

    private function assertCanManageCollaborations(Ticket $ticket, int $actorUserId): User
    {
        $actor = $this->userRepository->findById($actorUserId);
        if ($actor === null || !$actor->isActive) {
            throw new AuthorizationException(Translator::trans('tickets.collaboration.errors.unauthorized'));
        }

        if (!$this->hasStaffCollaborationPermission($ticket, $actor, allowTicketWork: false)) {
            throw new AuthorizationException(Translator::trans('tickets.collaboration.errors.missing_permission'));
        }

        return $actor;
    }

    private function hasStaffCollaborationPermission(Ticket $ticket, User $actor, bool $allowTicketWork): bool
    {
        if ($actor->isSystemAdmin()) {
            return true;
        }

        $perms = $this->userRepository->findPermissionSlugsByRoleId($actor->roleId);
        $hasPerm = in_array('ticket.collaborate', $perms, true)
            || ($allowTicketWork && in_array('ticket.work', $perms, true));
        if (!$hasPerm) {
            return false;
        }

        if (in_array('service_center.view_all', $perms, true)) {
            return true;
        }

        $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        return $scRepo->isUserAssignedToCenter($ticket->serviceCenterId, $actor->id);
    }

    private function requiresConfidentialAcknowledgement(
        Ticket $ticket,
        TicketCollaborationTargetType $targetType,
        ?int $targetUserId,
        ?int $targetServiceCenterId,
    ): bool {
        $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        $center = $scRepo->findById($ticket->serviceCenterId);
        if ($center === null || !$center->isConfidential) {
            return false;
        }

        if ($targetType === TicketCollaborationTargetType::USER && $targetUserId !== null) {
            // Nur Mitglieder desselben vertraulichen Centers sind intern; alle anderen sind extern
            return !$scRepo->isUserAssignedToCenter($ticket->serviceCenterId, $targetUserId);
        }

        if ($targetType === TicketCollaborationTargetType::SERVICE_CENTER) {
            return $targetServiceCenterId !== $ticket->serviceCenterId;
        }

        // Gruppen, LDAP-Gruppen & IRM-Stellen können Personen außerhalb des vertraulichen Centers umfassen
        return true;
    }

    private function isUserInCustomGroup(?int $groupId, int $userId): bool
    {
        if ($groupId === null || $groupId <= 0) {
            return false;
        }
        try {
            $groupRepo = $this->customGroupRepository ?? new CustomGroupRepository($this->pdo);
            return in_array($userId, $groupRepo->findMemberUserIds($groupId), true);
        } catch (Throwable) {
            return false;
        }
    }

    private function isUserInLdapGroup(?string $groupName, int $userId): bool
    {
        if ($groupName === null || trim($groupName) === '') {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `ldap_group_mappings` lgm
                INNER JOIN `users` u ON u.`id` = :user_id
                WHERE lgm.`group_name` = :group_name
                  AND u.`role_id` = lgm.`target_role_id`
            ");
            $stmt->execute([
                ':group_name' => $groupName,
                ':user_id'    => $userId,
            ]);
            if ((int) $stmt->fetchColumn() > 0) {
                return true;
            }
        } catch (Throwable) {
        }

        return false;
    }

    private function isUserInPosition(?int $positionId, int $userId): bool
    {
        if ($positionId === null || $positionId <= 0) {
            return false;
        }
        try {
            $irmRepo = $this->irmRepository ?? new IrmRepository($this->pdo);
            foreach ($irmRepo->findUsersByPosition($positionId, onlyActive: true) as $up) {
                if ($up->userId === $userId) {
                    return true;
                }
            }
        } catch (Throwable) {
        }

        return false;
    }

    private function isUserInServiceCenter(?int $serviceCenterId, int $userId): bool
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            return false;
        }
        try {
            $scRepo = $this->serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
            return $scRepo->isUserAssignedToCenter($serviceCenterId, $userId);
        } catch (Throwable) {
            return false;
        }
    }
}
