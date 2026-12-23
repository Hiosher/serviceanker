<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DemoMode;
use App\Core\EventDispatcher;
use App\Core\Translator;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\CreateCertificationCampaignDto;
use App\DTOs\CreateIrmEntitlementDto;
use App\DTOs\CreateOrgPositionDto;
use App\DTOs\DecideCertificationItemDto;
use App\DTOs\EndUserPositionDto;
use App\DTOs\IrmDeltaResultDto;
use App\DTOs\MoveUserPositionDto;
use App\DTOs\ProcessUserDepartureDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RegularizeCertificationItemDto;
use App\DTOs\RequestEntitlementDto;
use App\DTOs\UpdateIrmEntitlementDto;
use App\DTOs\UpdateOrgPositionDto;
use App\Enums\ApprovalStatus;
use App\Enums\Impact;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\ApprovalRequestedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmEntitlement;
use App\Models\OrgPosition;
use App\Models\User;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\RoleRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Zentraler Domänen-Service für das Identity & Rights Management (F-014 / F-058 / F-100 / F-103).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Orchestriert organisatorische Stellen (`org_positions`), CI-bezogene Berechtigungen (`irm_entitlements`),
 *   automatisierte JML-Delta-Prozesse (Joiner/Mover/Stellenbeendigung/Leaver), die 2-stufige Antrags-Policy-Engine
 *   (Vorgesetzten- und System-Owner-Freigabe) sowie Access-Review-/Rezertifizierungskampagnen.
 * - Transaktionshoheit (Architekturregel 5) und lückenloser Append-Only Audit-Trail (Architekturregel 7).
 */
final readonly class IrmService
{
    public function __construct(
        private PDO $pdo,
        private IrmRepository $irmRepository,
        private TicketRepository $ticketRepository,
        private CmdbRepository $cmdbRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?EventDispatcher $eventDispatcher = null,
        private ?IrmTargetSystemService $targetSystemService = null,
        private ?IrmProvisioningConnectorRepository $connectorRepository = null,
        private ?RoleRepository $roleRepository = null,
    ) {}

    public function getTargetSystemService(): IrmTargetSystemService
    {
        if ($this->targetSystemService !== null) {
            return $this->targetSystemService;
        }

        $targetRepo = new IrmTargetSystemRepository($this->pdo);
        return new IrmTargetSystemService(
            pdo:              $this->pdo,
            targetSystemRepo: $targetRepo,
            irmRepo:          $this->irmRepository,
            cmdbRepo:         $this->cmdbRepository,
            userRepo:         $this->userRepository,
            auditLogger:      $this->auditLogger,
            clock:            $this->clock,
        );
    }

    // =========================================================================
    // 1. Organisatorische Stellen (org_positions)
    // =========================================================================

    public function createPosition(
        CreateOrgPositionDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): OrgPosition {
        $name = trim($dto->name);
        $code = trim($dto->code);

        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException('Bitte einen gültigen Namen für die Stelle angeben (1-150 Zeichen).');
        }
        if ($code === '' || strlen($code) > 50) {
            throw new ValidationException('Bitte ein eindeutiges Stellenkürzel (Code) angeben (1-50 Zeichen).');
        }

        $existing = $this->irmRepository->findPositionByCode($code);
        if ($existing !== null) {
            throw new ValidationException("Das Stellenkürzel '{$code}' ist bereits vergeben.");
        }

        if ($dto->supervisorPositionId !== null) {
            $sup = $this->irmRepository->findPositionById($dto->supervisorPositionId);
            if ($sup === null) {
                throw new ValidationException('Die übergeordnete Führungskraft-Stelle existiert nicht.');
            }
        }

        $this->pdo->beginTransaction();
        try {
            $id = $this->irmRepository->insertPosition($dto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'org_position',
                entityId:    $id,
                action:      'org_position_created',
                oldValues:   null,
                newValues:   [
                    'name'                   => $name,
                    'code'                   => $code,
                    'department'             => $dto->department,
                    'supervisor_position_id' => $dto->supervisorPositionId,
                    'is_active'              => $dto->isActive,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->irmRepository->findPositionById($id)
                ?? throw new NotFoundException("Neu erstellte Stelle #{$id} konnte nicht geladen werden.");
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updatePosition(
        UpdateOrgPositionDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): OrgPosition {
        $position = $this->irmRepository->findPositionById($dto->id);
        if ($position === null) {
            throw new NotFoundException("Stelle #{$dto->id} nicht gefunden.");
        }

        $name = trim($dto->name);
        $code = trim($dto->code);

        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException('Bitte einen gültigen Namen für die Stelle angeben (1-150 Zeichen).');
        }
        if ($code === '' || strlen($code) > 50) {
            throw new ValidationException('Bitte ein eindeutiges Stellenkürzel (Code) angeben (1-50 Zeichen).');
        }

        $existing = $this->irmRepository->findPositionByCode($code);
        if ($existing !== null && $existing->id !== $dto->id) {
            throw new ValidationException("Das Stellenkürzel '{$code}' ist bereits durch eine andere Stelle belegt.");
        }

        if ($dto->supervisorPositionId !== null) {
            if ($dto->supervisorPositionId === $dto->id) {
                throw new ValidationException('Eine Stelle kann nicht ihr eigener Vorgesetzter sein (Zirkelbezug).');
            }
            $sup = $this->irmRepository->findPositionById($dto->supervisorPositionId);
            if ($sup === null) {
                throw new ValidationException('Die übergeordnete Führungskraft-Stelle existiert nicht.');
            }
        }

        $oldValues = [
            'name'                   => $position->name,
            'code'                   => $position->code,
            'department'             => $position->department,
            'supervisor_position_id' => $position->supervisorPositionId,
            'is_active'              => $position->isActive,
        ];

        $newValues = [
            'name'                   => $name,
            'code'                   => $code,
            'department'             => $dto->department,
            'supervisor_position_id' => $dto->supervisorPositionId,
            'is_active'              => $dto->isActive,
        ];

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->updatePosition($dto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'org_position',
                entityId:    $dto->id,
                action:      'org_position_updated',
                oldValues:   $oldValues,
                newValues:   $newValues,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->irmRepository->findPositionById($dto->id)
                ?? throw new NotFoundException("Aktualisierte Stelle #{$dto->id} konnte nicht geladen werden.");
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deletePosition(
        int $id,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): void {
        $position = $this->irmRepository->findPositionById($id);
        if ($position === null) {
            throw new NotFoundException("Stelle #{$id} nicht gefunden.");
        }

        $users = $this->irmRepository->findUsersByPosition($id, onlyActive: true);
        if (!empty($users)) {
            throw new ValidationException('Die Stelle kann nicht gelöscht werden, da ihr noch aktive Mitarbeiter zugeordnet sind.');
        }

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->deletePosition($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'org_position',
                entityId:    $id,
                action:      'org_position_deleted',
                oldValues:   ['name' => $position->name, 'code' => $position->code],
                newValues:   null,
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

    // =========================================================================
    // 2. Berechtigungen an CIs & Sollkonzept
    // =========================================================================

    public function createEntitlement(
        CreateIrmEntitlementDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmEntitlement {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Das Ziel-CI #{$dto->ciId} existiert nicht.");
        }

        $name = trim($dto->name);
        $identifier = trim($dto->identifier);

        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException('Bitte einen aussagekräftigen Namen für die Berechtigung eingeben.');
        }
        if ($identifier === '' || strlen($identifier) > 100) {
            throw new ValidationException('Bitte eine technische Kennung (Identifier) eingeben.');
        }

        if ($dto->provisioningConnectorId !== null && $this->connectorRepository !== null) {
            $conn = $this->connectorRepository->findById($dto->provisioningConnectorId);
            if ($conn === null) {
                throw new ValidationException(Translator::trans('irm.connectors.not_found', ['id' => $dto->provisioningConnectorId]));
            }
            if ($conn->ciId !== null && $conn->ciId !== $dto->ciId) {
                throw new ValidationException(Translator::trans('irm.connectors.validation_ci_mismatch'));
            }
        }

        $this->pdo->beginTransaction();
        try {
            $id = $this->irmRepository->insertEntitlement($dto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_entitlement',
                entityId:    $id,
                action:      'irm_entitlement_created',
                oldValues:   null,
                newValues:   [
                    'ci_id'                     => $dto->ciId,
                    'name'                      => $name,
                    'identifier'                => $identifier,
                    'risk_level'                => $dto->riskLevel->value,
                    'is_auto_provisionable'     => $dto->isAutoProvisionable,
                    'provisioning_type'         => $dto->provisioningType->value,
                    'provisioning_target'       => $dto->provisioningTarget,
                    'provisioning_connector_id' => $dto->provisioningConnectorId,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->irmRepository->findEntitlementById($id)
                ?? throw new NotFoundException("Berechtigung #{$id} konnte nicht geladen werden.");
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateEntitlement(
        UpdateIrmEntitlementDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmEntitlement {
        $ent = $this->irmRepository->findEntitlementById($dto->id);
        if ($ent === null) {
            throw new NotFoundException("Berechtigung #{$dto->id} nicht gefunden.");
        }

        if ($dto->provisioningConnectorId !== null && $this->connectorRepository !== null) {
            $conn = $this->connectorRepository->findById($dto->provisioningConnectorId);
            if ($conn === null) {
                throw new ValidationException(Translator::trans('irm.connectors.not_found', ['id' => $dto->provisioningConnectorId]));
            }
            if ($conn->ciId !== null && $conn->ciId !== $ent->ciId) {
                throw new ValidationException(Translator::trans('irm.connectors.validation_ci_mismatch'));
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->updateEntitlement($dto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_entitlement',
                entityId:    $dto->id,
                action:      'irm_entitlement_updated',
                oldValues:   [
                    'name'                      => $ent->name,
                    'identifier'                => $ent->identifier,
                    'risk_level'                => $ent->riskLevel->value,
                    'provisioning_type'         => $ent->provisioningType->value,
                    'provisioning_target'       => $ent->provisioningTarget,
                    'provisioning_connector_id' => $ent->provisioningConnectorId,
                ],
                newValues:   [
                    'name'                      => $dto->name,
                    'identifier'                => $dto->identifier,
                    'risk_level'                => $dto->riskLevel->value,
                    'provisioning_type'         => $dto->provisioningType->value,
                    'provisioning_target'       => $dto->provisioningTarget,
                    'provisioning_connector_id' => $dto->provisioningConnectorId,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->irmRepository->findEntitlementById($dto->id)
                ?? throw new NotFoundException("Berechtigung #{$dto->id} konnte nicht geladen werden.");
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param list<int> $entitlementIds
     */
    public function syncPositionEntitlements(
        int $positionId,
        array $entitlementIds,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        string $comment = '',
    ): void {
        $position = $this->irmRepository->findPositionById($positionId);
        if ($position === null) {
            throw new NotFoundException("Stelle #{$positionId} nicht gefunden.");
        }

        // Revisionssicherheit (F-100): Jede Änderung am Stellen-Sollkonzept erfordert einen nachvollziehbaren Kommentar.
        $cleanComment = trim($comment);
        $commentLen = function_exists('mb_strlen') ? mb_strlen($cleanComment, 'UTF-8') : strlen($cleanComment);
        if ($commentLen < 5) {
            throw new ValidationException(Translator::trans('irm.messages.position_blueprint_comment_required'));
        }
        if ($commentLen > 1000) {
            $cleanComment = function_exists('mb_substr')
                ? mb_substr($cleanComment, 0, 1000, 'UTF-8')
                : substr($cleanComment, 0, 1000);
        }

        $existing = $this->irmRepository->findEntitlementIdsForPosition($positionId);
        $existingNormalized = array_values(array_unique(array_filter(array_map('intval', $existing), static fn(int $v): bool => $v > 0)));
        sort($existingNormalized);

        $nextNormalized = array_values(array_unique(array_filter(array_map('intval', $entitlementIds), static fn(int $v): bool => $v > 0)));
        sort($nextNormalized);

        $addedIds = array_values(array_diff($nextNormalized, $existingNormalized));
        $removedIds = array_values(array_diff($existingNormalized, $nextNormalized));

        $labelsById = [];
        if ($addedIds !== [] || $removedIds !== []) {
            foreach ($this->irmRepository->findAllEntitlements(onlyActive: false) as $ent) {
                $ciPrefix = ($ent->ciName !== null && $ent->ciName !== '') ? $ent->ciName . ': ' : '';
                $labelsById[$ent->id] = $ciPrefix . $ent->name . ' (' . $ent->identifier . ')';
            }
        }

        $addedLabels = array_values(array_map(
            static fn(int $id): string => $labelsById[$id] ?? ('#' . $id),
            $addedIds
        ));
        $removedLabels = array_values(array_map(
            static fn(int $id): string => $labelsById[$id] ?? ('#' . $id),
            $removedIds
        ));

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->syncPositionEntitlements($positionId, $nextNormalized);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_position_entitlements',
                entityId:    $positionId,
                action:      'irm_sollkonzept_updated',
                oldValues:   ['entitlement_ids' => $existingNormalized],
                newValues:   [
                    'entitlement_ids'         => $nextNormalized,
                    'added_entitlement_ids'   => $addedIds,
                    'removed_entitlement_ids' => $removedIds,
                    'added_labels'            => $addedLabels,
                    'removed_labels'          => $removedLabels,
                    'comment'                 => $cleanComment,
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

    // =========================================================================
    // 3. JML-Lebenszyklus & Delta-Steuerung (Joiner, Mover, Leaver)
    // =========================================================================

    /**
     * Eintritt (Joiner) bzw. neue Stellenzuweisung:
     * Weist dem Mitarbeiter eine organisatorische Stelle zu und ermittelt alle Soll-Berechtigungen,
     * die automatisch in die Provisionierungs-Queue eingereiht werden.
     */
    public function assignUserToPosition(
        AssignUserPositionDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        bool $evaluateSollEntitlements = true,
    ): IrmDeltaResultDto {
        $user = $this->userRepository->findById($dto->userId);
        if ($user === null) {
            throw new NotFoundException("Benutzer #{$dto->userId} nicht gefunden.");
        }
        if (!$user->isActive) {
            throw new ValidationException(Translator::trans('irm.messages.jml_user_inactive'));
        }

        $pos = $this->irmRepository->findPositionById($dto->positionId);
        if ($pos === null) {
            throw new NotFoundException("Stelle #{$dto->positionId} nicht gefunden.");
        }
        if (!$pos->isActive) {
            throw new ValidationException(Translator::trans('irm.messages.jml_position_inactive'));
        }

        $today = $this->clock->now()->format('Y-m-d');
        $validFrom = $this->parseIsoDate($dto->validFrom, $today);
        $validUntil = null;
        if ($dto->validUntil !== null && trim($dto->validUntil) !== '') {
            $validUntil = $this->parseIsoDate($dto->validUntil, null);
            if ($validUntil < $validFrom) {
                throw new ValidationException(Translator::trans('irm.messages.jml_invalid_date_range'));
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->assignUserToPosition(
                userId:     $dto->userId,
                positionId: $dto->positionId,
                isPrimary:  $dto->isPrimary,
                validFrom:  $validFrom,
                validUntil: $validUntil,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user_position',
                entityId:    $dto->userId,
                action:      'user_assigned_to_position',
                oldValues:   null,
                newValues:   [
                    'user_id'     => $dto->userId,
                    'position_id' => $dto->positionId,
                    'position'    => $pos->name,
                    'is_primary'  => $dto->isPrimary,
                    'valid_from'  => $validFrom,
                    'valid_until' => $validUntil,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $addedIds = [];
            $queuedJobIds = [];

            if ($evaluateSollEntitlements) {
                // Sollkonzept der Zielstelle ermitteln
                $sollEntitlementIds = $this->irmRepository->findEntitlementIdsForPosition($dto->positionId);

                // Bestehende Ist-Berechtigungen des Benutzers abrufen
                $existingEntitlements = $this->irmRepository->findUserEntitlements($dto->userId);
                $activeOrPendingIds = [];
                foreach ($existingEntitlements as $ue) {
                    if ($ue->status === IrmEntitlementStatus::ACTIVE || $ue->status === IrmEntitlementStatus::PENDING_PROVISIONING) {
                        $activeOrPendingIds[] = $ue->entitlementId;
                    }
                }

                foreach ($sollEntitlementIds as $entId) {
                    if (!in_array($entId, $activeOrPendingIds, true)) {
                        $ueId = $this->irmRepository->insertUserEntitlement(
                            userId:             $dto->userId,
                            entitlementId:      $entId,
                            assignmentType:     IrmAssignmentType::POSITION_BASED,
                            sourcePositionId:   $dto->positionId,
                            ticketId:           null,
                            status:             IrmEntitlementStatus::PENDING_PROVISIONING,
                            validFrom:          $validFrom,
                            validUntil:         null,
                        );
                        $addedIds[] = $entId;

                        $qId = $this->irmRepository->insertQueueItem($ueId, IrmQueueAction::GRANT);
                        $queuedJobIds[] = $qId;

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $actorUserId,
                            entityType:  'irm_user_entitlement',
                            entityId:    $ueId,
                            action:      'irm_entitlement_granted_by_position',
                            oldValues:   null,
                            newValues:   [
                                'user_id'        => $dto->userId,
                                'entitlement_id' => $entId,
                                'position_id'    => $dto->positionId,
                                'action'         => 'grant',
                            ],
                            ipAddress:   $ipAddress,
                            userAgent:   $userAgent,
                        ));
                    }
                }
            }

            $this->pdo->commit();

            return new IrmDeltaResultDto(
                userId:                $dto->userId,
                addedEntitlementIds:   $addedIds,
                revokedEntitlementIds: [],
                queuedJobIds:          $queuedJobIds,
            );
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Stellenwechsel (Mover, F-103):
     * Beendet die alte Stelle zum Vortag des Stichtags (inklusive `valid_until`-Semantik),
     * weist die neue Stelle ab Stichtag zu und berechnet bei aktivem IRM das Sollkonzept-Delta:
     * - Delta_Neu: wird provisioniert (GRANT)
     * - Delta_Alt: wird entzogen (REVOKE), sofern nicht durch andere aktive Stellen oder Ausnahmen gedeckt.
     */
    public function moveUserPosition(
        MoveUserPositionDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        bool $evaluateSollEntitlements = true,
    ): IrmDeltaResultDto {
        $user = $this->userRepository->findById($dto->userId);
        if ($user === null) {
            throw new NotFoundException("Benutzer #{$dto->userId} nicht gefunden.");
        }
        if (!$user->isActive) {
            throw new ValidationException(Translator::trans('irm.messages.jml_user_inactive'));
        }

        if ($dto->oldPositionId === $dto->newPositionId) {
            throw new ValidationException(Translator::trans('irm.messages.mover_same_position'));
        }

        $oldPos = $this->irmRepository->findPositionById($dto->oldPositionId);
        $newPos = $this->irmRepository->findPositionById($dto->newPositionId);
        if ($oldPos === null || $newPos === null) {
            throw new NotFoundException('Alte oder neue Stelle nicht gefunden.');
        }
        if (!$newPos->isActive) {
            throw new ValidationException(Translator::trans('irm.messages.jml_position_inactive'));
        }

        $today = $this->clock->now()->format('Y-m-d');
        $effectiveDate = $this->resolveImmediateEffectiveDate($dto->effectiveDate, $today);
        // Warum: `valid_until` wird in allen Abfragen und Views inklusiv (`>= CURRENT_DATE()`) geprüft.
        // Das Enddatum auf `effectiveDate - 1 Tag` stellt sicher, dass die alte Stelle ab dem Stichtag
        // sofort als beendet gilt und nahtlos an die neue Stelle ab `effectiveDate` anschließt.
        $endDate = (new DateTimeImmutable($effectiveDate))->modify('-1 day')->format('Y-m-d');
        $cleanComment = $this->normalizeOptionalComment($dto->comment);

        $currentActivePositions = $this->irmRepository->findUserPositions($dto->userId, onlyActive: true);
        $holdsOldPosition = false;
        foreach ($currentActivePositions as $up) {
            if ($up->positionId === $dto->oldPositionId) {
                $holdsOldPosition = true;
                break;
            }
        }
        if (!$holdsOldPosition) {
            throw new ValidationException(Translator::trans('irm.messages.mover_source_not_held'));
        }

        $this->pdo->beginTransaction();
        try {
            // 1. Alte Stelle zum Vortag des Wechseldatums beenden
            $this->irmRepository->endUserPosition($dto->userId, $dto->oldPositionId, $endDate);

            // 2. Neue Stelle ab Stichtag zuweisen
            $this->irmRepository->assignUserToPosition(
                userId:     $dto->userId,
                positionId: $dto->newPositionId,
                isPrimary:  $dto->isPrimary,
                validFrom:  $effectiveDate,
                validUntil: null,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user_position',
                entityId:    $dto->userId,
                action:      'user_position_changed',
                oldValues:   [
                    'position_id' => $dto->oldPositionId,
                    'position'    => $oldPos->name,
                ],
                newValues:   [
                    'position_id'              => $dto->newPositionId,
                    'position'                 => $newPos->name,
                    'is_primary'               => $dto->isPrimary,
                    'effective_date'           => $effectiveDate,
                    'old_position_valid_until' => $endDate,
                    'comment'                  => $cleanComment !== '' ? $cleanComment : null,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $addedIds = [];
            $revokedIds = [];
            $queuedJobIds = [];

            if ($evaluateSollEntitlements) {
                // 3. Delta über alle verbleibenden aktiven Stellen des Benutzers ermitteln
                $activeUserPositions = $this->irmRepository->findUserPositions($dto->userId, onlyActive: true);
                $activePositionIds = [];
                foreach ($activeUserPositions as $up) {
                    if ($up->positionId !== $dto->oldPositionId) {
                        $activePositionIds[] = $up->positionId;
                    }
                }
                if (!in_array($dto->newPositionId, $activePositionIds, true)) {
                    $activePositionIds[] = $dto->newPositionId;
                }
                $activePositionIds = array_values(array_unique($activePositionIds));

                $targetSollIds = $this->irmRepository->findEntitlementIdsForPositions($activePositionIds);

                $currentEntitlements = $this->irmRepository->findUserEntitlements($dto->userId);
                $currentActiveIds = [];
                $positionBasedList = [];
                foreach ($currentEntitlements as $ue) {
                    if ($ue->status === IrmEntitlementStatus::ACTIVE || $ue->status === IrmEntitlementStatus::PENDING_PROVISIONING) {
                        $currentActiveIds[] = $ue->entitlementId;
                        if ($ue->assignmentType === IrmAssignmentType::POSITION_BASED) {
                            $positionBasedList[] = $ue;
                        }
                    }
                }

                // 3a. Neu hinzukommende Rechte provisionieren
                foreach ($targetSollIds as $targetId) {
                    if (!in_array($targetId, $currentActiveIds, true)) {
                        $ueId = $this->irmRepository->insertUserEntitlement(
                            userId:             $dto->userId,
                            entitlementId:      $targetId,
                            assignmentType:     IrmAssignmentType::POSITION_BASED,
                            sourcePositionId:   $dto->newPositionId,
                            ticketId:           null,
                            status:             IrmEntitlementStatus::PENDING_PROVISIONING,
                            validFrom:          $effectiveDate,
                            validUntil:         null,
                        );
                        $addedIds[] = $targetId;
                        $qId = $this->irmRepository->insertQueueItem($ueId, IrmQueueAction::GRANT);
                        $queuedJobIds[] = $qId;

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $actorUserId,
                            entityType:  'irm_user_entitlement',
                            entityId:    $ueId,
                            action:      'irm_entitlement_granted_by_mover',
                            oldValues:   null,
                            newValues:   [
                                'entitlement_id' => $targetId,
                                'position_id'    => $dto->newPositionId,
                                'effective_date' => $effectiveDate,
                            ],
                            ipAddress:   $ipAddress,
                            userAgent:   $userAgent,
                        ));
                    }
                }

                // 3b. Nicht mehr im Sollkonzept enthaltene stellenbasierte Rechte entziehen
                foreach ($positionBasedList as $ue) {
                    if (!in_array($ue->entitlementId, $targetSollIds, true)) {
                        $this->irmRepository->updateUserEntitlementStatus($ue->id, IrmEntitlementStatus::PENDING_REVOCATION);
                        $revokedIds[] = $ue->entitlementId;
                        $qId = $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE);
                        $queuedJobIds[] = $qId;

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $actorUserId,
                            entityType:  'irm_user_entitlement',
                            entityId:    $ue->id,
                            action:      'irm_entitlement_revoked_by_mover',
                            oldValues:   ['status' => $ue->status->value, 'entitlement_id' => $ue->entitlementId],
                            newValues:   [
                                'status'         => IrmEntitlementStatus::PENDING_REVOCATION->value,
                                'action'         => 'revoke',
                                'effective_date' => $effectiveDate,
                            ],
                            ipAddress:   $ipAddress,
                            userAgent:   $userAgent,
                        ));
                    }
                }
            }

            $this->pdo->commit();

            return new IrmDeltaResultDto(
                userId:                $dto->userId,
                addedEntitlementIds:   $addedIds,
                revokedEntitlementIds: $revokedIds,
                queuedJobIds:          $queuedJobIds,
            );
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Abwärtskompatibler Wrapper für Stellenwechsel (Mover).
     */
    public function changeUserPosition(
        int $userId,
        int $oldPositionId,
        int $newPositionId,
        bool $isPrimary,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        bool $evaluateSollEntitlements = true,
    ): IrmDeltaResultDto {
        return $this->moveUserPosition(
            dto: new MoveUserPositionDto(
                userId:        $userId,
                oldPositionId: $oldPositionId,
                newPositionId: $newPositionId,
                isPrimary:     $isPrimary,
            ),
            actorUserId:              $actorUserId,
            ipAddress:                $ipAddress,
            userAgent:                $userAgent,
            evaluateSollEntitlements: $evaluateSollEntitlements,
        );
    }

    /**
     * Beendet eine einzelne aktive Stellenbesetzung (z. B. Aufgabe einer Zweitstelle / Stellvertretung, F-103).
     * Entzieht bei aktivem IRM ausschließlich stellenbasierte Rechte, die durch keine verbleibende
     * aktive Stelle mehr gedeckt sind; direkte Sonderrechte und das Benutzerkonto bleiben unverändert.
     */
    public function endUserPositionAssignment(
        EndUserPositionDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        bool $evaluateSollEntitlements = true,
    ): IrmDeltaResultDto {
        $user = $this->userRepository->findById($dto->userId);
        if ($user === null) {
            throw new NotFoundException("Benutzer #{$dto->userId} nicht gefunden.");
        }

        $pos = $this->irmRepository->findPositionById($dto->positionId);
        if ($pos === null) {
            throw new NotFoundException("Stelle #{$dto->positionId} nicht gefunden.");
        }

        $today = $this->clock->now()->format('Y-m-d');
        $effectiveDate = $this->resolveImmediateEffectiveDate($dto->effectiveDate, $today);
        $endDate = (new DateTimeImmutable($effectiveDate))->modify('-1 day')->format('Y-m-d');
        $cleanComment = $this->normalizeOptionalComment($dto->comment);

        $currentActivePositions = $this->irmRepository->findUserPositions($dto->userId, onlyActive: true);
        $holdsPosition = false;
        foreach ($currentActivePositions as $up) {
            if ($up->positionId === $dto->positionId) {
                $holdsPosition = true;
                break;
            }
        }
        if (!$holdsPosition) {
            throw new ValidationException(Translator::trans('irm.messages.end_position_not_held'));
        }

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->endUserPosition($dto->userId, $dto->positionId, $endDate);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user_position',
                entityId:    $dto->userId,
                action:      'user_position_ended',
                oldValues:   [
                    'position_id' => $dto->positionId,
                    'position'    => $pos->name,
                ],
                newValues:   [
                    'position_id'    => $dto->positionId,
                    'position'       => $pos->name,
                    'effective_date' => $effectiveDate,
                    'valid_until'    => $endDate,
                    'comment'        => $cleanComment !== '' ? $cleanComment : null,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $revokedIds = [];
            $queuedJobIds = [];

            if ($evaluateSollEntitlements) {
                $remainingPositions = $this->irmRepository->findUserPositions($dto->userId, onlyActive: true);
                $remainingPositionIds = [];
                foreach ($remainingPositions as $up) {
                    if ($up->positionId !== $dto->positionId) {
                        $remainingPositionIds[] = $up->positionId;
                    }
                }
                $remainingPositionIds = array_values(array_unique($remainingPositionIds));
                $targetSollIds = $this->irmRepository->findEntitlementIdsForPositions($remainingPositionIds);

                $currentEntitlements = $this->irmRepository->findUserEntitlements($dto->userId);
                foreach ($currentEntitlements as $ue) {
                    if (
                        ($ue->status === IrmEntitlementStatus::ACTIVE || $ue->status === IrmEntitlementStatus::PENDING_PROVISIONING)
                        && $ue->assignmentType === IrmAssignmentType::POSITION_BASED
                        && !in_array($ue->entitlementId, $targetSollIds, true)
                    ) {
                        $this->irmRepository->updateUserEntitlementStatus($ue->id, IrmEntitlementStatus::PENDING_REVOCATION);
                        $revokedIds[] = $ue->entitlementId;
                        $qId = $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE);
                        $queuedJobIds[] = $qId;

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $actorUserId,
                            entityType:  'irm_user_entitlement',
                            entityId:    $ue->id,
                            action:      'irm_entitlement_revoked_by_position_end',
                            oldValues:   ['status' => $ue->status->value, 'entitlement_id' => $ue->entitlementId],
                            newValues:   [
                                'status'         => IrmEntitlementStatus::PENDING_REVOCATION->value,
                                'action'         => 'revoke',
                                'position_id'    => $dto->positionId,
                                'effective_date' => $effectiveDate,
                            ],
                            ipAddress:   $ipAddress,
                            userAgent:   $userAgent,
                        ));
                    }
                }
            }

            $this->pdo->commit();

            return new IrmDeltaResultDto(
                userId:                $dto->userId,
                addedEntitlementIds:   [],
                revokedEntitlementIds: $revokedIds,
                queuedJobIds:          $queuedJobIds,
            );
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Austritt (Leaver, F-103):
     * Beendet alle aktiven Stellenbesetzungen zum Vortag des Stichtags, entzieht bei aktivem IRM
     * ausnahmslos ALLE aktiven und anstehenden Berechtigungen (inkl. direkter Sonderrechte)
     * und deaktiviert optional – unter Wahrung aller Sicherheits- und Lockout-Invarianten – das Benutzerkonto.
     */
    public function processUserDeparture(
        ProcessUserDepartureDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        bool $evaluateSollEntitlements = true,
        ?bool $actorIsSystemAdmin = null,
        ?bool $actorCanManageUsers = null,
    ): IrmDeltaResultDto {
        $user = $this->userRepository->findById($dto->userId);
        if ($user === null) {
            throw new NotFoundException("Benutzer #{$dto->userId} nicht gefunden.");
        }

        $today = $this->clock->now()->format('Y-m-d');
        $effectiveDate = $this->resolveImmediateEffectiveDate($dto->effectiveDate, $today);
        $endDate = (new DateTimeImmutable($effectiveDate))->modify('-1 day')->format('Y-m-d');
        $cleanComment = $this->normalizeOptionalComment($dto->comment);

        if ($dto->deactivateAccount) {
            if ($dto->userId === $actorUserId) {
                throw new ValidationException(Translator::trans('irm.messages.leaver_self_deactivate_forbidden'));
            }
            if ($actorCanManageUsers === false) {
                throw new AuthorizationException(Translator::trans('irm.messages.leaver_deactivate_permission_denied'));
            }
            if ($actorIsSystemAdmin === false && $this->isPrivilegedUserAccount($user)) {
                throw new AuthorizationException(Translator::trans('irm.messages.leaver_privileged_deactivate_forbidden'));
            }
            DemoMode::assertDemoAccountMutable($user->username, Translator::trans('irm.messages.leaver_demo_action_label'));

            if (
                $user->isActive
                && ($user->isSystemAdmin() || $user->role === UserRole::ADMIN)
                && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS
            ) {
                throw new ValidationException(
                    'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                );
            }
        }

        $activePositionsBefore = $this->irmRepository->findUserPositions($dto->userId, onlyActive: true);
        $endedPositionIds = array_values(array_unique(array_map(static fn($up): int => $up->positionId, $activePositionsBefore)));
        $endedPositionNames = array_values(array_filter(array_map(static fn($up): ?string => $up->positionName, $activePositionsBefore)));

        $this->pdo->beginTransaction();
        try {
            // Alle aktiven Stellen zum Vortag des Austrittsdatums beenden
            $this->irmRepository->endAllUserPositions($dto->userId, $endDate);

            $accountDeactivated = false;
            if ($dto->deactivateAccount && $user->isActive) {
                $this->userRepository->deactivateUser($dto->userId, $this->clock->now());
                $accountDeactivated = true;
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user',
                entityId:    $dto->userId,
                action:      'user_departure_processed',
                oldValues:   [
                    'is_active'           => $user->isActive,
                    'active_position_ids' => $endedPositionIds,
                ],
                newValues:   [
                    'is_active'             => $accountDeactivated ? false : $user->isActive,
                    'account_deactivated'   => $accountDeactivated,
                    'departure_date'        => $effectiveDate,
                    'positions_valid_until' => $endDate,
                    'ended_positions'       => $endedPositionNames,
                    'comment'               => $cleanComment !== '' ? $cleanComment : null,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $revokedIds = [];
            $queuedJobIds = [];

            if ($evaluateSollEntitlements) {
                $activeEntitlements = $this->irmRepository->findUserEntitlements($dto->userId);

                foreach ($activeEntitlements as $ue) {
                    if ($ue->status === IrmEntitlementStatus::ACTIVE || $ue->status === IrmEntitlementStatus::PENDING_PROVISIONING) {
                        $this->irmRepository->updateUserEntitlementStatus($ue->id, IrmEntitlementStatus::PENDING_REVOCATION);
                        $revokedIds[] = $ue->entitlementId;

                        $qId = $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE);
                        $queuedJobIds[] = $qId;

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $actorUserId,
                            entityType:  'irm_user_entitlement',
                            entityId:    $ue->id,
                            action:      'irm_entitlement_revoked_by_leaver',
                            oldValues:   ['status' => $ue->status->value],
                            newValues:   [
                                'status'         => IrmEntitlementStatus::PENDING_REVOCATION->value,
                                'departure_date' => $effectiveDate,
                            ],
                            ipAddress:   $ipAddress,
                            userAgent:   $userAgent,
                        ));
                    }
                }
            }

            $this->pdo->commit();

            return new IrmDeltaResultDto(
                userId:                $dto->userId,
                addedEntitlementIds:   [],
                revokedEntitlementIds: $revokedIds,
                queuedJobIds:          $queuedJobIds,
            );
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Abwärtskompatibler Wrapper für Austritt (Leaver).
     */
    public function handleUserDeparture(
        int $userId,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        bool $deactivateAccount = true,
        bool $evaluateSollEntitlements = true,
    ): IrmDeltaResultDto {
        return $this->processUserDeparture(
            dto: new ProcessUserDepartureDto(
                userId:            $userId,
                deactivateAccount: $deactivateAccount,
            ),
            actorUserId:              $actorUserId,
            ipAddress:                $ipAddress,
            userAgent:                $userAgent,
            evaluateSollEntitlements: $evaluateSollEntitlements,
        );
    }

    private function parseIsoDate(string $rawDate, ?string $fallback): string
    {
        $clean = trim($rawDate);
        if ($clean === '') {
            if ($fallback !== null) {
                return $fallback;
            }
            throw new ValidationException(Translator::trans('irm.messages.jml_invalid_date'));
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $clean);
        if ($parsed === false || $parsed->format('Y-m-d') !== $clean) {
            throw new ValidationException(Translator::trans('irm.messages.jml_invalid_date'));
        }

        return $clean;
    }

    private function resolveImmediateEffectiveDate(string $rawDate, string $today): string
    {
        $date = $this->parseIsoDate($rawDate, $today);
        if ($date > $today) {
            throw new ValidationException(Translator::trans('irm.messages.jml_future_date_not_supported'));
        }

        return $date;
    }

    private function normalizeOptionalComment(string $comment): string
    {
        $clean = trim($comment);
        $len = function_exists('mb_strlen') ? mb_strlen($clean, 'UTF-8') : strlen($clean);
        if ($len > 1000) {
            return function_exists('mb_substr')
                ? mb_substr($clean, 0, 1000, 'UTF-8')
                : substr($clean, 0, 1000);
        }

        return $clean;
    }

    /**
     * Prüft fail-closed, ob ein Benutzerkonto privilegiert ist (System-Admin, Revisor oder 4AP-Rolle),
     * sodass nur ein echter System-Administrator (`role_slug === 'admin'`) dessen Konto deaktivieren darf.
     */
    private function isPrivilegedUserAccount(User $user): bool
    {
        if (
            $user->isSystemAdmin()
            || $user->role === UserRole::ADMIN
            || $user->role === UserRole::REVISOR
            || $user->roleSlug === 'revisor'
        ) {
            return true;
        }

        try {
            $roleRepo = $this->roleRepository ?? new RoleRepository($this->pdo);
            $perms = $roleRepo->findPermissionSlugsByRoleId($user->roleId);
            if ($perms === []) {
                return false;
            }

            $dualControlSlugs = RoleService::DUAL_CONTROL_PERMISSIONS;
            try {
                $stmt = $this->pdo->query("SELECT `slug` FROM `permissions` WHERE `requires_dual_control` = 1");
                if ($stmt !== false) {
                    $dbSlugs = array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                    if ($dbSlugs !== []) {
                        $dualControlSlugs = array_values(array_unique(array_merge($dualControlSlugs, $dbSlugs)));
                    }
                }
            } catch (Throwable) {
                // Fallback auf Konstantenliste bei Minimal-Test-DB
            }

            return array_intersect($perms, $dualControlSlugs) !== [];
        } catch (Throwable) {
            return true;
        }
    }

    // =========================================================================
    // 4. Berechtigungsantrag & Policy-Engine (Service-Katalog)
    // =========================================================================

    /**
     * Ermittelt alle für einen Empfänger (Stelle oder Einzelperson) bereits vorhandenen
     * oder laufend beantragten Berechtigungen samt normalisiertem Status (F-104).
     *
     * Rückgabewerte je `entitlement_id`:
     * - Stelle (`position`): `'soll'` (im Sollkonzept) oder `'pending'` (offener Stellenantrag)
     * - Einzelperson (`user`): `'active'` (aktiv zugewiesen) oder `'pending'` (`pending_provisioning`)
     *
     * @return array<int, 'soll'|'active'|'pending'>
     */
    public function getRecipientEntitlementStatuses(string $recipientType, int $recipientId): array
    {
        if ($recipientId <= 0) {
            throw new ValidationException(Translator::trans('irm.messages.request_invalid_recipient'));
        }

        if ($recipientType === 'position') {
            $position = $this->irmRepository->findPositionById($recipientId);
            if ($position === null || !$position->isActive) {
                throw new NotFoundException(Translator::trans('irm.messages.position_not_found', ['id' => $recipientId]));
            }

            $statuses = [];
            foreach ($this->irmRepository->findPendingPositionEntitlementIds($position->id) as $entId) {
                if ($entId > 0) {
                    $statuses[$entId] = 'pending';
                }
            }
            // Warum Sollkonzept nach offenen Anträgen eintragen: Bestehendes Sollrecht hat Vorrang.
            foreach ($this->irmRepository->findEntitlementIdsForPosition($position->id) as $entId) {
                if ($entId > 0) {
                    $statuses[$entId] = 'soll';
                }
            }

            return $statuses;
        }

        if ($recipientType === 'user') {
            $user = $this->userRepository->findById($recipientId);
            if ($user === null) {
                throw new NotFoundException(Translator::trans('irm.messages.request_user_not_found', ['id' => $recipientId]));
            }

            return $this->irmRepository->findActiveOrPendingEntitlementStatusesForUser($user->id);
        }

        throw new ValidationException(Translator::trans('irm.messages.request_invalid_recipient'));
    }

    /**
     * @return array{ticket_id: int, user_entitlement_id: int, is_exception: bool}
     */
    public function requestEntitlement(RequestEntitlementDto $dto): array
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Die gewählte Anwendung / CI #{$dto->ciId} existiert nicht.");
        }

        $entitlement = $this->irmRepository->findEntitlementById($dto->entitlementId);
        if ($entitlement === null || $entitlement->ciId !== $dto->ciId) {
            throw new NotFoundException("Die Berechtigung #{$dto->entitlementId} gehört nicht zur gewählten Anwendung.");
        }

        $justification = trim($dto->justification);
        if (strlen($justification) < 5) {
            throw new ValidationException('Bitte eine nachvollziehbare Begründung für die Berechtigung angeben (mind. 5 Zeichen).');
        }

        $validUntil = null;
        if ($dto->validityType === 'temporary') {
            if (empty($dto->validUntil)) {
                throw new ValidationException('Bei befristeten Berechtigungen muss ein Ablaufdatum angegeben werden.');
            }
            $validUntil = $dto->validUntil;
        }

        $isPositionRecipient = ($dto->recipientType === 'position' || ($dto->targetPositionId !== null && $dto->targetPositionId > 0 && $dto->targetUserId === null));

        if ($isPositionRecipient) {
            return $this->requestPositionEntitlement($dto, $ci, $entitlement, $justification, $validUntil);
        }

        return $this->requestUserEntitlement($dto, $ci, $entitlement, $justification, $validUntil);
    }

    private function requestPositionEntitlement(
        RequestEntitlementDto $dto,
        ConfigurationItem $ci,
        IrmEntitlement $entitlement,
        string $justification,
        ?string $validUntil,
    ): array {
        if ($dto->targetPositionId === null || $dto->targetPositionId <= 0) {
            throw new ValidationException('Bitte eine gültige organisatorische Stelle als Berechtigungsempfänger auswählen.');
        }

        $position = $this->irmRepository->findPositionById($dto->targetPositionId);
        if ($position === null) {
            throw new NotFoundException("Die gewählte organisatorische Stelle #{$dto->targetPositionId} existiert nicht.");
        }

        // Prüfen, ob Berechtigung bereits im Sollkonzept der Stelle hinterlegt ist oder bereits beantragt wurde (F-104)
        $existingPosEntitlements = $this->irmRepository->findEntitlementIdsForPosition($position->id);
        if (in_array($dto->entitlementId, $existingPosEntitlements, true)) {
            throw new ValidationException(Translator::trans('irm.messages.request_duplicate_position_soll', [
                'entitlement' => $entitlement->name,
                'position'    => $position->name,
            ]));
        }

        $pendingPosEntitlements = $this->irmRepository->findPendingPositionEntitlementIds($position->id);
        if (in_array($dto->entitlementId, $pendingPosEntitlements, true)) {
            throw new ValidationException(Translator::trans('irm.messages.request_duplicate_position_pending', [
                'entitlement' => $entitlement->name,
                'position'    => $position->name,
            ]));
        }

        $assignmentType = IrmAssignmentType::POSITION_BASED;
        $supervisor = $this->irmRepository->findSupervisorUserForPosition($position->id);
        if ($supervisor === null) {
            $supervisor = $this->irmRepository->findSupervisorUserForUser($dto->requesterId);
        }

        $today = $this->clock->now()->format('Y-m-d');
        $tempNum = 'TMP-' . bin2hex(random_bytes(8));

        $this->pdo->beginTransaction();
        try {
            $title = sprintf(
                "Berechtigungsantrag: %s (%s) für Stelle %s",
                $entitlement->name,
                $ci->name,
                $position->name
            );

            $ticketDesc = sprintf(
                "Antrag auf Berechtigung im IRM:\n- System/Anwendung: %s\n- Berechtigung: %s (%s)\n- Berechtigungsempfänger: Organisatorische Stelle %s (%s)\n- Abteilung: %s\n- Typ: %s\n- Befristet bis: %s\n\nFachliche Begründung:\n%s",
                $ci->name,
                $entitlement->name,
                $entitlement->identifier,
                $position->name,
                $position->code,
                $position->department ?? '–',
                $assignmentType->label(),
                $validUntil ?? 'Dauerhaft',
                $justification
            );

            $catalogItem = $this->ticketRepository->findCatalogItemBySlug('irm-access-request');
            $catalogItemId = $catalogItem?->id;

            $positionCustomFields = [
                'recipient_type'     => 'position',
                'target_position_id' => $position->id,
                'target_position'    => $position->name . ' (' . $position->code . ')',
                'ci_id'              => $dto->ciId,
                'ci_name'            => $ci->name . ($ci->ciNumber !== '' ? ' (' . $ci->ciNumber . ')' : ''),
                'entitlement_id'     => $dto->entitlementId,
                'entitlement_name'   => $entitlement->name . ($entitlement->identifier !== '' ? ' (' . $entitlement->identifier . ')' : ''),
                'validity_type'      => $dto->validityType,
                'justification'      => $justification,
                'is_exception'       => false,
            ];
            if ($validUntil !== null && $validUntil !== '') {
                $positionCustomFields['valid_until'] = $validUntil;
            }

            $ticketId = $this->ticketRepository->insertTicket(
                ticketNumber:    $tempNum,
                type:            TicketType::SERVICE_REQUEST,
                catalogItemId:   $catalogItemId,
                requesterId:     $dto->requesterId,
                assignedAgentId: null,
                title:           $title,
                description:     $ticketDesc,
                category:        'Zugriff & Identität',
                status:          \App\Enums\TicketStatus::NEW,
                impact:          $catalogItem?->defaultImpact ?? \App\Enums\Impact::LOW,
                urgency:         \App\Enums\Urgency::MEDIUM,
                priority:        Priority::P3_MEDIUM,
                customFields:    $positionCustomFields,
                nowUtc:          $this->clock->now(),
                serviceCenterId: 1,
            );

            $ticketNumber = $this->ticketRepository->nextTicketNumber('IRM', $this->clock->now());
            $this->ticketRepository->updateTicketNumber($ticketId, $ticketNumber);

            $this->cmdbRepository->linkTicketToAsset($ticketId, $dto->ciId, 'affected');

            // Stufe 1: Disziplinarischer Vorgesetzter der Stelle (Fallback ohne Admin-Privileg: Rolle teamlead, F-079)
            $step1ApproverId = $supervisor?->id;
            $this->cmdbRepository->insertApproval(
                ticketId:   $ticketId,
                stepNumber: 1,
                approverId: $step1ApproverId,
                roleSlug:   'teamlead',
                status:     ApprovalStatus::PENDING,
            );

            // Stufe 2: Fachverantwortlicher (Business Owner) des CIs (Fallback ohne Admin-Privileg: Rolle approver, F-079)
            $boId = $ci->businessOwnerId ?? $ci->ownerId;
            $this->cmdbRepository->insertApproval(
                ticketId:   $ticketId,
                stepNumber: 2,
                approverId: $boId,
                roleSlug:   'approver',
                status:     ApprovalStatus::PENDING,
            );

            // Bestehende Nutzer der Stelle ermitteln und User-Entitlements in 'pending_provisioning' anlegen
            $activeUsersInPos = $this->irmRepository->findUsersByPosition($position->id, onlyActive: true);
            $firstUeId = null;
            foreach ($activeUsersInPos as $uPos) {
                $ueId = $this->irmRepository->insertUserEntitlement(
                    userId:           $uPos->userId,
                    entitlementId:    $dto->entitlementId,
                    assignmentType:   IrmAssignmentType::POSITION_BASED,
                    sourcePositionId: $position->id,
                    ticketId:         $ticketId,
                    status:           IrmEntitlementStatus::PENDING_PROVISIONING,
                    validFrom:        $today,
                    validUntil:       $validUntil,
                );
                if ($firstUeId === null) {
                    $firstUeId = $ueId;
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->requesterId,
                entityType:  'org_position',
                entityId:    $position->id,
                action:      'irm_position_access_requested',
                oldValues:   null,
                newValues:   [
                    'ticket_id'          => $ticketId,
                    'ticket_number'      => $ticketNumber,
                    'target_position_id' => $position->id,
                    'entitlement_id'     => $dto->entitlementId,
                    'assignment_type'    => $assignmentType->value,
                    'valid_until'        => $validUntil,
                    'justification'      => $justification,
                    'is_exception'       => false,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();

            return [
                'ticket_id'           => $ticketId,
                'user_entitlement_id' => $firstUeId,
                'is_exception'        => false,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function requestUserEntitlement(
        RequestEntitlementDto $dto,
        ConfigurationItem $ci,
        IrmEntitlement $entitlement,
        string $justification,
        ?string $validUntil,
    ): array {
        if ($dto->targetUserId === null || $dto->targetUserId <= 0) {
            throw new ValidationException('Bitte einen gültigen Benutzer als Berechtigungsempfänger auswählen.');
        }

        $targetUser = $this->userRepository->findById($dto->targetUserId);
        if ($targetUser === null) {
            throw new NotFoundException("Der gewählte Benutzer #{$dto->targetUserId} existiert nicht.");
        }

        $exceptionJustification = $dto->exceptionJustification !== null ? trim($dto->exceptionJustification) : null;

        // Falls gesonderte Ausnahmebegründung vorhanden -> zwingend personengebundenes Sonderrecht (Ausnahme)
        if ($exceptionJustification !== null) {
            if (strlen($exceptionJustification) < 5) {
                throw new ValidationException('Für personengebundene Sonderrechte ist eine gesonderte Ausnahmebegründung erforderlich (mind. 5 Zeichen).');
            }
            $isSoll = false;
            $assignmentType = IrmAssignmentType::DIRECT_EXCEPTION;
        } else {
            // Sollkonzept-Prüfung: Gehört die Berechtigung zum Standard der aktiven Stellen des Benutzers?
            $activeUserPositions = $this->irmRepository->findUserPositions($dto->targetUserId, onlyActive: true);
            $positionIds = array_map(static fn($p) => $p->positionId, $activeUserPositions);
            $sollEntitlementIds = $this->irmRepository->findEntitlementIdsForPositions($positionIds);

            $isSoll = in_array($dto->entitlementId, $sollEntitlementIds, true);
            $assignmentType = $isSoll ? IrmAssignmentType::POSITION_BASED : IrmAssignmentType::DIRECT_EXCEPTION;

            if (!$isSoll && empty($justification)) {
                throw new ValidationException('Sonderberechtigungen / Abweichungen vom Sollkonzept erfordern zwingend eine Begründung.');
            }
        }

        // Fail-Closed-Duplikatsprüfung für Einzelpersonen (F-104):
        // Bereits aktive oder laufend beantragte Rechte dürfen nicht doppelt beantragt werden.
        $existingUserStatuses = $this->irmRepository->findActiveOrPendingEntitlementStatusesForUser($targetUser->id);
        if (isset($existingUserStatuses[$dto->entitlementId])) {
            $msgKey = $existingUserStatuses[$dto->entitlementId] === 'active'
                ? 'irm.messages.request_duplicate_user_active'
                : 'irm.messages.request_duplicate_user_pending';
            throw new ValidationException(Translator::trans($msgKey, [
                'entitlement' => $entitlement->name,
                'user'        => $targetUser->fullName(),
            ]));
        }

        // Primäre Stelle & Vorgesetzter des Nutzers ermitteln
        $supervisor = $this->irmRepository->findSupervisorUserForUser($dto->targetUserId);
        $primaryPos = $this->irmRepository->findPrimaryPositionForUser($dto->targetUserId);

        $today = $this->clock->now()->format('Y-m-d');
        $tempNum = 'TMP-' . bin2hex(random_bytes(8));

        $this->pdo->beginTransaction();
        try {
            $titlePrefix = !$isSoll ? 'Berechtigungsantrag (Sonderrecht)' : 'Berechtigungsantrag';
            $title = sprintf(
                "%s: %s (%s) für %s",
                $titlePrefix,
                $entitlement->name,
                $ci->name,
                $targetUser->fullName()
            );

            $ticketDesc = sprintf(
                "Antrag auf Berechtigung im IRM:\n- System/Anwendung: %s\n- Berechtigung: %s (%s)\n- Empfänger: %s (%s)\n- Typ: %s\n- Befristet bis: %s\n\nFachliche Begründung:\n%s",
                $ci->name,
                $entitlement->name,
                $entitlement->identifier,
                $targetUser->fullName(),
                $targetUser->email,
                $assignmentType->label(),
                $validUntil ?? 'Dauerhaft',
                $justification
            );

            if ($exceptionJustification !== null) {
                $ticketDesc .= sprintf("\n\nGesonderte Begründung für das Sonderrecht (Ausnahme):\n%s", $exceptionJustification);
            }

            $catalogItem = $this->ticketRepository->findCatalogItemBySlug('irm-access-request');
            $catalogItemId = $catalogItem?->id;

            $customFields = [
                'recipient_type'   => 'user',
                'ci_id'            => $dto->ciId,
                'ci_name'          => $ci->name . ($ci->ciNumber !== '' ? ' (' . $ci->ciNumber . ')' : ''),
                'entitlement_id'   => $dto->entitlementId,
                'entitlement_name' => $entitlement->name . ($entitlement->identifier !== '' ? ' (' . $entitlement->identifier . ')' : ''),
                'target_user_id'   => $dto->targetUserId,
                'target_user'      => $targetUser->fullName() . ($targetUser->username !== '' ? ' (' . $targetUser->username . ')' : ''),
                'validity_type'    => $dto->validityType,
                'justification'    => $justification,
                'is_exception'     => !$isSoll,
            ];
            if ($validUntil !== null && $validUntil !== '') {
                $customFields['valid_until'] = $validUntil;
            }

            if ($exceptionJustification !== null) {
                $customFields['exception_justification'] = $exceptionJustification;
            }

            $ticketId = $this->ticketRepository->insertTicket(
                ticketNumber:    $tempNum,
                type:            TicketType::SERVICE_REQUEST,
                catalogItemId:   $catalogItemId,
                requesterId:     $dto->requesterId,
                assignedAgentId: null,
                title:           $title,
                description:     $ticketDesc,
                category:        'Zugriff & Identität',
                status:          \App\Enums\TicketStatus::NEW,
                impact:          $catalogItem?->defaultImpact ?? \App\Enums\Impact::LOW,
                urgency:         \App\Enums\Urgency::MEDIUM,
                priority:        Priority::P3_MEDIUM,
                customFields:    $customFields,
                nowUtc:          $this->clock->now(),
                serviceCenterId: 1,
            );

            $ticketNumber = $this->ticketRepository->nextTicketNumber('IRM', $this->clock->now());
            $this->ticketRepository->updateTicketNumber($ticketId, $ticketNumber);

            $this->cmdbRepository->linkTicketToAsset($ticketId, $dto->ciId, 'affected');

            // Stufe 1: Disziplinarischer Vorgesetzter (Fallback ohne Admin-Privileg: Rolle teamlead, F-079)
            $step1ApproverId = $supervisor?->id;
            $this->cmdbRepository->insertApproval(
                ticketId:   $ticketId,
                stepNumber: 1,
                approverId: $step1ApproverId,
                roleSlug:   'teamlead',
                status:     ApprovalStatus::PENDING,
            );

            // Stufe 2: Fachverantwortlicher (Business Owner) des CIs (nur bei Sonderberechtigung / Ausnahme, Fallback: approver)
            if (!$isSoll) {
                $boId = $ci->businessOwnerId ?? $ci->ownerId;
                $this->cmdbRepository->insertApproval(
                    ticketId:   $ticketId,
                    stepNumber: 2,
                    approverId: $boId,
                    roleSlug:   'approver',
                    status:     ApprovalStatus::PENDING,
                );
            }

            $ueId = $this->irmRepository->insertUserEntitlement(
                userId:             $dto->targetUserId,
                entitlementId:      $dto->entitlementId,
                assignmentType:     $assignmentType,
                sourcePositionId:   $primaryPos?->positionId,
                ticketId:           $ticketId,
                status:             IrmEntitlementStatus::PENDING_PROVISIONING,
                validFrom:          $today,
                validUntil:         $validUntil,
            );

            $newValues = [
                'ticket_id'       => $ticketId,
                'ticket_number'   => $ticketNumber,
                'target_user_id'  => $dto->targetUserId,
                'entitlement_id'  => $dto->entitlementId,
                'assignment_type' => $assignmentType->value,
                'valid_until'     => $validUntil,
                'justification'   => $justification,
                'is_exception'    => !$isSoll,
            ];
            if ($exceptionJustification !== null) {
                $newValues['exception_justification'] = $exceptionJustification;
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->requesterId,
                entityType:  'irm_user_entitlement',
                entityId:    $ueId,
                action:      'irm_access_requested',
                oldValues:   null,
                newValues:   $newValues,
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();

            return [
                'ticket_id'           => $ticketId,
                'user_entitlement_id' => $ueId,
                'is_exception'        => !$isSoll,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Callback wenn ein Ticket vollständig genehmigt wurde.
     */
    public function onTicketApproved(int $ticketId): void
    {
        $targetPositionId = null;
        $entitlementId = null;

        try {
            $ticket = $this->ticketRepository->findById($ticketId);
            $customFields = $ticket?->customFields ?? [];
            $targetPositionId = isset($customFields['target_position_id']) ? (int) $customFields['target_position_id'] : null;
            $entitlementId = isset($customFields['entitlement_id']) ? (int) $customFields['entitlement_id'] : null;
        } catch (Throwable) {
            // Ignore if ticket repository lookup is not possible in mock environment
        }

        $this->pdo->beginTransaction();
        try {
            // Wenn der Antrag für eine Position war: Berechtigung ins Sollkonzept der Position aufnehmen
            if ($targetPositionId !== null && $targetPositionId > 0 && $entitlementId !== null && $entitlementId > 0) {
                $this->irmRepository->assignEntitlementToPosition($targetPositionId, $entitlementId);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: null,
                    entityType:  'irm_position_entitlements',
                    entityId:    $targetPositionId,
                    action:      'irm_position_entitlement_added_via_ticket',
                    oldValues:   null,
                    newValues:   [
                        'position_id'    => $targetPositionId,
                        'entitlement_id' => $entitlementId,
                        'ticket_id'      => $ticketId,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'System/ApprovalEngine',
                ));
            }

            $userEntitlements = $this->irmRepository->findUserEntitlementsByTicketId($ticketId);
            if (empty($userEntitlements)) {
                $single = $this->irmRepository->findUserEntitlementByTicketId($ticketId);
                if ($single !== null) {
                    $userEntitlements = [$single];
                }
            }

            foreach ($userEntitlements as $ue) {
                if ($ue->status === IrmEntitlementStatus::PENDING_PROVISIONING) {
                    $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::GRANT);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'irm_user_entitlement',
                        entityId:    $ue->id,
                        action:      'irm_ticket_approved_queued_for_provisioning',
                        oldValues:   ['ticket_id' => $ticketId],
                        newValues:   ['queue_action' => 'grant'],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'System/ApprovalEngine',
                    ));
                }
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Callback wenn ein Ticket-Genehmigungsschritt abgelehnt wurde.
     */
    public function onTicketRejected(int $ticketId, ?int $actorUserId = null): void
    {
        $userEntitlements = $this->irmRepository->findUserEntitlementsByTicketId($ticketId);
        if (empty($userEntitlements)) {
            $single = $this->irmRepository->findUserEntitlementByTicketId($ticketId);
            if ($single !== null) {
                $userEntitlements = [$single];
            }
        }

        if (empty($userEntitlements)) {
            return;
        }

        $this->pdo->beginTransaction();
        try {
            foreach ($userEntitlements as $ue) {
                $this->irmRepository->updateUserEntitlementStatus($ue->id, IrmEntitlementStatus::REVOKED);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'irm_user_entitlement',
                    entityId:    $ue->id,
                    action:      'irm_request_rejected',
                    oldValues:   ['status' => $ue->status->value],
                    newValues:   ['status' => IrmEntitlementStatus::REVOKED->value, 'ticket_id' => $ticketId],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'System/ApprovalEngine',
                ));
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 5. Rezertifizierung & Access Reviews
    // =========================================================================

    public function createCampaign(
        CreateCertificationCampaignDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmCertificationCampaign {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Anwendung / CI #{$dto->ciId} nicht gefunden.");
        }

        $reviewer = $this->userRepository->findById($dto->reviewerId);
        if ($reviewer === null) {
            throw new NotFoundException("Rezertifizierer #{$dto->reviewerId} nicht gefunden.");
        }

        $name = trim($dto->name);
        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException('Bitte einen aussagekräftigen Namen für die Kampagne angeben.');
        }

        if ($dto->campaignType === IrmCampaignType::SOLL_IST) {
            if ($dto->targetSnapshotId === null || $dto->targetSnapshotId <= 0) {
                throw new ValidationException('Für eine Soll-Ist Rezertifizierung muss ein Zielsystem-Snapshot ausgewählt werden.');
            }

            $reconciledItems = $this->getTargetSystemService()->reconcileSollIst($dto->ciId, $dto->targetSnapshotId);
            if (empty($reconciledItems)) {
                throw new ValidationException("Für den ausgewählten Snapshot existieren weder Soll- noch Ist-Berechtigungen zum Abgleich.");
            }

            $this->pdo->beginTransaction();
            try {
                $campaignId = $this->irmRepository->insertCampaign($dto);

                foreach ($reconciledItems as $rec) {
                    $this->irmRepository->insertCertificationItem(
                        campaignId:                   $campaignId,
                        userEntitlementId:            $rec['user_entitlement_id'],
                        deltaStatus:                  $rec['delta_status'],
                        snapshotItemId:               $rec['snapshot_item_id'],
                        targetUserIdentifier:         $rec['target_user_identifier'],
                        targetEntitlementIdentifier:  $rec['target_entitlement_identifier'],
                        targetAccountName:            $rec['target_account_name'],
                        userId:                       $rec['user_id'],
                        entitlementId:                $rec['entitlement_id'],
                    );
                }

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'irm_certification_campaign',
                    entityId:    $campaignId,
                    action:      'irm_soll_ist_campaign_created',
                    oldValues:   null,
                    newValues:   [
                        'name'               => $name,
                        'ci_id'              => $dto->ciId,
                        'reviewer_id'        => $dto->reviewerId,
                        'deadline'           => $dto->deadline,
                        'campaign_type'      => $dto->campaignType->value,
                        'target_snapshot_id' => $dto->targetSnapshotId,
                        'item_count'         => count($reconciledItems),
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));

                $this->pdo->commit();

                return $this->irmRepository->findCampaignById($campaignId)
                    ?? throw new NotFoundException("Kampagne #{$campaignId} konnte nicht geladen werden.");
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }

        // Standard: Soll-Soll Rezertifizierung (Interne Dokumentation)
        $activeEntitlements = $this->irmRepository->findActiveUserEntitlementsByCi($dto->ciId);
        if (empty($activeEntitlements)) {
            throw new ValidationException("Für das CI '{$ci->name}' existieren aktuell keine aktiven Berechtigungen zur Rezertifizierung.");
        }

        $this->pdo->beginTransaction();
        try {
            $campaignId = $this->irmRepository->insertCampaign($dto);

            foreach ($activeEntitlements as $ue) {
                $this->irmRepository->insertCertificationItem(
                    campaignId:        $campaignId,
                    userEntitlementId: $ue->id,
                    deltaStatus:       IrmDeltaStatus::CONFORM,
                    userId:            $ue->userId,
                    entitlementId:     $ue->entitlementId,
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_certification_campaign',
                entityId:    $campaignId,
                action:      'irm_campaign_created',
                oldValues:   null,
                newValues:   [
                    'name'        => $name,
                    'ci_id'       => $dto->ciId,
                    'reviewer_id' => $dto->reviewerId,
                    'deadline'    => $dto->deadline,
                    'item_count'  => count($activeEntitlements),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->irmRepository->findCampaignById($campaignId)
                ?? throw new NotFoundException("Kampagne #{$campaignId} konnte nicht geladen werden.");
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function resetCertificationItem(
        int $campaignId,
        int $itemId,
        int $reviewerId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            throw new NotFoundException("Kampagne #{$campaignId} nicht gefunden.");
        }

        if ($campaign->status !== IrmCampaignStatus::ACTIVE) {
            throw new ValidationException('Diese Rezertifizierungs-Kampagne ist bereits abgeschlossen oder storniert. Nachträgliche Änderungen sind nicht mehr zulässig.');
        }

        $item = $this->irmRepository->findCertificationItemById($itemId);
        if ($item === null || $item->campaignId !== $campaignId) {
            throw new NotFoundException("Rezertifizierungs-Eintrag #{$itemId} gehört nicht zur Kampagne.");
        }

        $oldDecision = $item->decision;
        $isOverride = $this->assertCanActAsReviewer($campaign, $reviewerId, $item->userId);

        if ($oldDecision === IrmDecision::PENDING) {
            return;
        }

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->resetCertificationItem($itemId);

            if ($item->userEntitlementId !== null && $oldDecision === IrmDecision::REVOKED) {
                $ue = $this->irmRepository->findUserEntitlementById($item->userEntitlementId);
                if ($ue !== null && $ue->status === IrmEntitlementStatus::PENDING_REVOCATION) {
                    $this->irmRepository->updateUserEntitlementStatus($ue->id, IrmEntitlementStatus::ACTIVE);
                }
            }

            if ($campaign->status === IrmCampaignStatus::COMPLETED) {
                $this->irmRepository->updateCampaignStatus($campaign->id, IrmCampaignStatus::ACTIVE);
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $reviewerId,
                entityType:  'irm_certification_item',
                entityId:    $item->id,
                action:      'irm_access_review_reset',
                oldValues:   ['decision' => $oldDecision->value],
                newValues:   [
                    'decision'      => 'pending',
                    'campaign_id'   => $campaignId,
                    'is_override'   => $isOverride,
                    'decision_mode' => $isOverride ? 'override' : ($campaign->reviewerId !== $reviewerId ? 'deputy' : 'regular'),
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

    public function decideCertificationItem(DecideCertificationItemDto $dto): void
    {
        $campaign = $this->irmRepository->findCampaignById($dto->campaignId);
        if ($campaign === null) {
            throw new NotFoundException("Kampagne #{$dto->campaignId} nicht gefunden.");
        }

        if ($campaign->status !== IrmCampaignStatus::ACTIVE) {
            throw new ValidationException('Diese Rezertifizierungs-Kampagne ist bereits abgeschlossen oder storniert. Nachträgliche Entscheidungen sind nicht mehr zulässig.');
        }

        $item = $this->irmRepository->findCertificationItemById($dto->itemId);
        if ($item === null || $item->campaignId !== $dto->campaignId) {
            throw new NotFoundException("Rezertifizierungs-Eintrag #{$dto->itemId} gehört nicht zur Kampagne.");
        }

        $isOverride = $this->assertCanActAsReviewer($campaign, $dto->reviewerId, $item->userId);

        if ($dto->decision === IrmDecision::PENDING) {
            $this->resetCertificationItem($dto->campaignId, $dto->itemId, $dto->reviewerId, $dto->ipAddress, $dto->userAgent);
            return;
        }

        $trimmedComment = $dto->comment !== null && trim($dto->comment) !== '' ? trim($dto->comment) : null;
        if ($isOverride && $trimmedComment === null) {
            throw new ValidationException(
                \App\Core\Translator::trans('irm.messages.override_comment_required'),
                ['comment' => \App\Core\Translator::trans('irm.messages.override_comment_required')]
            );
        }

        $decisionMode = $isOverride ? 'override' : ($campaign->reviewerId !== $dto->reviewerId ? 'deputy' : 'regular');
        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->decideCertificationItem(
                itemId:          $dto->itemId,
                decision:        $dto->decision,
                comment:         $trimmedComment,
                decidedByUserId: $dto->reviewerId,
                decidedAt:       $now,
                isOverride:      $isOverride,
            );

            // 1. Bekannte Zuweisung in ServiceAnker (irm_user_entitlements)
            if ($item->userEntitlementId !== null) {
                $ue = $this->irmRepository->findUserEntitlementById($item->userEntitlementId);
                if ($ue !== null) {
                    if ($dto->decision === IrmDecision::CONFIRMED) {
                        $this->irmRepository->certifyUserEntitlement($ue->id, $dto->reviewerId, $now);

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $dto->reviewerId,
                            entityType:  'irm_user_entitlement',
                            entityId:    $ue->id,
                            action:      'irm_access_review_confirmed',
                            oldValues:   ['decision' => 'pending'],
                            newValues:   [
                                'decision'      => 'confirmed',
                                'campaign_id'   => $dto->campaignId,
                                'comment'       => $trimmedComment,
                                'is_override'   => $isOverride,
                                'decision_mode' => $decisionMode,
                            ],
                            ipAddress:   $dto->ipAddress,
                            userAgent:   $dto->userAgent,
                        ));
                    } elseif ($dto->decision === IrmDecision::REVOKED) {
                        $this->irmRepository->updateUserEntitlementStatus($ue->id, IrmEntitlementStatus::PENDING_REVOCATION);
                        $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE);

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $dto->reviewerId,
                            entityType:  'irm_user_entitlement',
                            entityId:    $ue->id,
                            action:      'irm_access_review_revoked',
                            oldValues:   ['status' => $ue->status->value],
                            newValues:   [
                                'status'        => IrmEntitlementStatus::PENDING_REVOCATION->value,
                                'campaign_id'   => $dto->campaignId,
                                'comment'       => $trimmedComment,
                                'is_override'   => $isOverride,
                                'decision_mode' => $decisionMode,
                            ],
                            ipAddress:   $dto->ipAddress,
                            userAgent:   $dto->userAgent,
                        ));
                    }
                }
            } else {
                // 2. Soll-Ist Abweichung ohne vorheriges irm_user_entitlements (z. B. unberechtigtes Recht oder verwaistes Konto)
                if ($dto->decision === IrmDecision::REVOKED) {
                    $ci = $this->cmdbRepository->findById($campaign->ciId);
                    $targetUser = $item->userName ?: ($item->targetUserIdentifier ?? 'Unbekanntes Konto');
                    $targetEnt = $item->entitlementName ?: ($item->targetEntitlementIdentifier ?? 'Unbekannte Berechtigung');

                    $title = sprintf(
                        "[IRM Soll-Ist Entzug] %s: %s in %s",
                        $item->deltaStatus === IrmDeltaStatus::ORPHAN ? 'Verwaistes Konto bereinigen' : 'Unberechtigte Berechtigung entziehen',
                        $targetUser,
                        $ci?->name ?? 'Anwendung'
                    );

                    $desc = sprintf(
                        "Im Rahmen der Soll-Ist Rezertifizierung '%s' wurde für folgenden Eintrag der Entzug angeordnet:\n\n" .
                        "- Abweichung: %s\n" .
                        "- Benutzer/Konto: %s (%s)\n" .
                        "- Berechtigung: %s (%s)\n" .
                        "- Anwendung (CI): %s\n" .
                        "- Begründung / Notiz des Prüfers: %s\n\n" .
                        "Handlungsanweisung:\n" .
                        "Bitte diese Berechtigung bzw. dieses Konto im Zielsystem manuell entfernen und dieses Ticket anschließend schließen.",
                        $campaign->name,
                        $item->deltaStatus->label(),
                        $targetUser,
                        $item->userEmail ?? $item->targetUserIdentifier ?? '–',
                        $targetEnt,
                        $item->entitlementIdentifier ?? $item->targetEntitlementIdentifier ?? '–',
                        $ci?->name ?? '–',
                        $dto->comment ?? 'Keine Notiz'
                    );

                    $assignedAgent = $ci?->accessManagerId ?? $ci?->ownerId ?? $dto->reviewerId;
                    $tempNumber = 'REQ-TMP-' . bin2hex(random_bytes(6));

                    $certCustomFields = [
                        'campaign_id'      => $dto->campaignId,
                        'campaign_name'    => $campaign->name,
                        'cert_item_id'     => $item->id,
                        'delta_status'     => $item->deltaStatus->value,
                        'ci_id'            => $campaign->ciId,
                        'target_user'      => $targetUser,
                        'entitlement_name' => $targetEnt,
                    ];
                    if ($ci !== null) {
                        $certCustomFields['ci_name'] = $ci->name . ($ci->ciNumber !== '' ? ' (' . $ci->ciNumber . ')' : '');
                    }

                    $ticketId = $this->ticketRepository->insertTicket(
                        ticketNumber:    $tempNumber,
                        type:            TicketType::SERVICE_REQUEST,
                        catalogItemId:   null,
                        requesterId:     $item->userId ?? $dto->reviewerId,
                        assignedAgentId: $assignedAgent,
                        title:           $title,
                        description:     $desc,
                        category:        'Zugriff & Identität',
                        status:          \App\Enums\TicketStatus::NEW,
                        impact:          Impact::LOW,
                        urgency:         Urgency::MEDIUM,
                        priority:        Priority::P3_MEDIUM,
                        customFields:    $certCustomFields,
                        nowUtc:          $now,
                        serviceCenterId: 1,
                    );

                    $realNumber = $this->ticketRepository->nextTicketNumber('IRM', $now);
                    $this->ticketRepository->updateTicketNumber($ticketId, $realNumber);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->reviewerId,
                        entityType:  'irm_certification_item',
                        entityId:    $item->id,
                        action:      'irm_soll_ist_revocation_ticket_created',
                        oldValues:   null,
                        newValues:   [
                            'campaign_id'   => $dto->campaignId,
                            'ticket_id'     => $ticketId,
                            'ticket_number' => $realNumber,
                            'delta_status'  => $item->deltaStatus->value,
                            'comment'       => $trimmedComment,
                            'is_override'   => $isOverride,
                            'decision_mode' => $decisionMode,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));
                }
            }

            // Prüfen, ob alle Items entschieden sind -> Kampagne abschließen
            $this->irmRepository->checkAndUpdateCampaignCompletion($dto->campaignId);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Legitimiert eine unberechtigte Ist-Berechtigung (Regularisierung als direct_exception).
     */
    public function regularizeCertificationItem(RegularizeCertificationItemDto $dto): void
    {
        $campaign = $this->irmRepository->findCampaignById($dto->campaignId);
        if ($campaign === null) {
            throw new NotFoundException("Kampagne #{$dto->campaignId} nicht gefunden.");
        }

        if ($campaign->status !== IrmCampaignStatus::ACTIVE) {
            throw new ValidationException('Diese Rezertifizierungs-Kampagne ist bereits abgeschlossen oder storniert. Nachträgliche Ausnahmen sind nicht mehr zulässig.');
        }

        $item = $this->irmRepository->findCertificationItemById($dto->itemId);
        if ($item === null || $item->campaignId !== $dto->campaignId) {
            throw new NotFoundException("Rezertifizierungs-Eintrag #{$dto->itemId} gehört nicht zur Kampagne.");
        }

        $isOverride = $this->assertCanActAsReviewer($campaign, $dto->reviewerId, $item->userId);

        if ($item->userId === null) {
            throw new ValidationException('Dieses Zielsystem-Konto ist keinem Benutzer in ServiceAnker zugeordnet. Bitte zuerst die Zuordnung herstellen.');
        }

        if ($item->entitlementId === null) {
            throw new ValidationException('Die Berechtigung konnte im ServiceAnker-Katalog nicht gefunden werden. Bitte zuerst das Entitlement im CI anlegen.');
        }

        $justification = trim($dto->justification);
        if ($justification === '') {
            throw new ValidationException('Bitte eine Begründung für die nachträgliche Legitimierung (Ausnahme) angeben.');
        }

        $decisionMode = $isOverride ? 'override' : ($campaign->reviewerId !== $dto->reviewerId ? 'deputy' : 'regular');
        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            // Direktzuweisung (direct_exception) in irm_user_entitlements anlegen
            $stmt = $this->pdo->prepare("
                INSERT INTO irm_user_entitlements (
                    user_id, entitlement_id, assignment_type,
                    source_position_id, ticket_id, status,
                    valid_from, valid_until, last_certified_at,
                    last_certified_by, created_at, updated_at
                ) VALUES (
                    :user_id, :entitlement_id, 'direct_exception',
                    NULL, NULL, 'active',
                    CURRENT_DATE, :valid_until, :last_certified_at,
                    :last_certified_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':user_id'           => $item->userId,
                ':entitlement_id'    => $item->entitlementId,
                ':valid_until'       => $dto->validUntil,
                ':last_certified_at' => $now->format('Y-m-d H:i:s'),
                ':last_certified_by' => $dto->reviewerId,
            ]);

            $newUeId = (int) $this->pdo->lastInsertId();

            $this->irmRepository->regularizeCertificationItem(
                itemId:                       $dto->itemId,
                regularizedUserEntitlementId: $newUeId,
                decidedByUserId:              $dto->reviewerId,
                decidedAt:                    $now,
                comment:                      $justification,
                isOverride:                   $isOverride,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->reviewerId,
                entityType:  'irm_certification_item',
                entityId:    $item->id,
                action:      'irm_access_review_regularized',
                oldValues:   ['delta_status' => $item->deltaStatus->value],
                newValues:   [
                    'campaign_id'         => $dto->campaignId,
                    'user_id'             => $item->userId,
                    'entitlement_id'      => $item->entitlementId,
                    'user_entitlement_id' => $newUeId,
                    'valid_until'         => $dto->validUntil,
                    'justification'       => $justification,
                    'is_override'         => $isOverride,
                    'decision_mode'       => $decisionMode,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->irmRepository->checkAndUpdateCampaignCompletion($dto->campaignId);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ermittelt die Reviewer-Autorisierung für eine IRM-Rezertifizierungs-Kampagne (F-079):
     * - Direkter Reviewer (`campaign->reviewerId`) oder aktiver persönlicher Stellvertreter (`user_deputies`)
     * - Alternativ explizites, 4AP-geschütztes Sonderrecht `approval.override` (kein pauschaler Admin-Override!)
     * - Selbst-Rezertifizierung eigener Rechte bleibt auch mit `approval.override` streng gesperrt.
     *
     * @return array{authorized: bool, is_override: bool, self_review_blocked: bool}
     */
    public function resolveCertificationReviewerAuthorization(
        IrmCertificationCampaign $campaign,
        int $actorUserId,
        ?int $subjectUserId = null,
    ): array {
        if ($actorUserId <= 0) {
            return ['authorized' => false, 'is_override' => false, 'self_review_blocked' => false];
        }

        if ($subjectUserId !== null && $subjectUserId === $actorUserId) {
            return ['authorized' => false, 'is_override' => false, 'self_review_blocked' => true];
        }

        if ($campaign->reviewerId === $actorUserId) {
            return ['authorized' => true, 'is_override' => false, 'self_review_blocked' => false];
        }

        // Aktiver persönlicher Stellvertreter des zugewiesenen Reviewers (`user_deputies`, F-079)
        try {
            $deputyRepo = new \App\Repositories\UserDeputyRepository($this->pdo);
            if ($deputyRepo->isDeputyFor($campaign->reviewerId, $actorUserId, $this->clock->now())) {
                return ['authorized' => true, 'is_override' => false, 'self_review_blocked' => false];
            }
        } catch (Throwable) {
            // Bei fehlender Tabelle ignorieren
        }

        // Sonderrecht `approval.override` (4AP / STRICT_PERMISSIONS – kein pauschaler Admin-Override, kein Revisor)
        try {
            $actor = $this->userRepository->findById($actorUserId);
            if ($actor !== null && $actor->isActive && !$actor->isAnonymized && $actor->role !== \App\Enums\UserRole::REVISOR) {
                $perms = $this->userRepository->findPermissionSlugsByRoleId($actor->roleId);
                if (in_array('approval.override', $perms, true)) {
                    return ['authorized' => true, 'is_override' => true, 'self_review_blocked' => false];
                }
            }
        } catch (Throwable) {
            // Fail-closed
        }

        return ['authorized' => false, 'is_override' => false, 'self_review_blocked' => false];
    }

    private function assertCanActAsReviewer(
        IrmCertificationCampaign $campaign,
        int $actorUserId,
        ?int $subjectUserId = null,
    ): bool {
        $auth = $this->resolveCertificationReviewerAuthorization($campaign, $actorUserId, $subjectUserId);
        if ($auth['self_review_blocked']) {
            throw new AuthorizationException('Selbst-Rezertifizierung eigener Berechtigungen ist nicht zulässig (Vier-Augen-Prinzip).');
        }
        if (!$auth['authorized']) {
            throw new AuthorizationException('Du bist nicht als zuständiger Reviewer für diese Rezertifizierungs-Kampagne eingetragen.');
        }

        return $auth['is_override'];
    }
}
