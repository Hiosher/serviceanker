<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DatabaseConnection;
use App\Core\DemoMode;
use App\Core\EventDispatcher;
use App\Core\Translator;
use App\DTOs\AssignUserPositionDto;
use App\DTOs\CaptureSollEntitlementDto;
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
use App\Enums\CiAccessControlStatus;
use App\Enums\Impact;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignPhase;
use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmSollCaptureProvisionMode;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Enums\WorkflowApproverSource;
use App\Events\ApprovalRequestedEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmEntitlement;
use App\Models\OrgPosition;
use App\Models\ServiceCenter;
use App\Models\User;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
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
        private ?\App\Repositories\IrmCertificationScheduleRepository $scheduleRepository = null,
        private ?IrmServiceAnkerConnectorService $internalConnectorService = null,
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
        bool $actorIsSystemAdmin = false,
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

        $effectiveDto = $dto;
        if ($dto->provisioningType === IrmProvisioningType::INTERNAL_SERVICEANKER) {
            if (!$actorIsSystemAdmin) {
                throw new \App\Exceptions\AuthorizationException(
                    Translator::trans('irm.internal_connector.entitlement_admin_only'),
                    403
                );
            }
            $validated = $this->validateInternalServiceAnkerEntitlementBinding(
                ciId:               $dto->ciId,
                provisioningTarget: $dto->provisioningTarget,
                identifier:         $identifier,
            );
            $effectiveDto = new CreateIrmEntitlementDto(
                ciId:                    $dto->ciId,
                name:                    $name,
                identifier:              $identifier,
                description:             $dto->description,
                riskLevel:               $dto->riskLevel,
                isAutoProvisionable:     true,
                provisioningType:        IrmProvisioningType::INTERNAL_SERVICEANKER,
                provisioningTarget:      $validated['canonical_target'],
                isActive:                $dto->isActive,
                provisioningConnectorId: $validated['connector_id'],
            );
        } elseif ($dto->provisioningConnectorId !== null && $this->connectorRepository !== null) {
            $conn = $this->connectorRepository->findById($dto->provisioningConnectorId);
            if ($conn === null) {
                throw new ValidationException(Translator::trans('irm.connectors.not_found', ['id' => $dto->provisioningConnectorId]));
            }
            if ($conn->isInternalServiceAnker()) {
                throw new ValidationException(Translator::trans('irm.internal_connector.validation_wrong_prov_type'));
            }
            if ($conn->ciId !== null && $conn->ciId !== $dto->ciId) {
                throw new ValidationException(Translator::trans('irm.connectors.validation_ci_mismatch'));
            }
        }

        $this->pdo->beginTransaction();
        try {
            $id = $this->irmRepository->insertEntitlement($effectiveDto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_entitlement',
                entityId:    $id,
                action:      'irm_entitlement_created',
                oldValues:   null,
                newValues:   [
                    'ci_id'                     => $effectiveDto->ciId,
                    'name'                      => $name,
                    'identifier'                => $identifier,
                    'risk_level'                => $effectiveDto->riskLevel->value,
                    'is_auto_provisionable'     => $effectiveDto->isAutoProvisionable,
                    'provisioning_type'         => $effectiveDto->provisioningType->value,
                    'provisioning_target'       => $effectiveDto->provisioningTarget,
                    'provisioning_connector_id' => $effectiveDto->provisioningConnectorId,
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
        bool $actorIsSystemAdmin = false,
    ): IrmEntitlement {
        $ent = $this->irmRepository->findEntitlementById($dto->id);
        if ($ent === null) {
            throw new NotFoundException("Berechtigung #{$dto->id} nicht gefunden.");
        }

        // Schutz bestehender und neuer interner ServiceAnker-Berechtigungen (exklusiv System-Admin, F-124)
        if (
            $ent->provisioningType === IrmProvisioningType::INTERNAL_SERVICEANKER
            || $dto->provisioningType === IrmProvisioningType::INTERNAL_SERVICEANKER
        ) {
            if (!$actorIsSystemAdmin) {
                throw new \App\Exceptions\AuthorizationException(
                    Translator::trans('irm.internal_connector.entitlement_admin_only'),
                    403
                );
            }
        }

        $effectiveDto = $dto;
        if ($dto->provisioningType === IrmProvisioningType::INTERNAL_SERVICEANKER) {
            $validated = $this->validateInternalServiceAnkerEntitlementBinding(
                ciId:               $ent->ciId,
                provisioningTarget: $dto->provisioningTarget,
                identifier:         trim($dto->identifier),
            );
            $effectiveDto = new UpdateIrmEntitlementDto(
                id:                      $dto->id,
                name:                    trim($dto->name),
                identifier:              trim($dto->identifier),
                description:             $dto->description,
                riskLevel:               $dto->riskLevel,
                isAutoProvisionable:     true,
                provisioningType:        IrmProvisioningType::INTERNAL_SERVICEANKER,
                provisioningTarget:      $validated['canonical_target'],
                isActive:                $dto->isActive,
                provisioningConnectorId: $validated['connector_id'],
            );
        } elseif ($dto->provisioningConnectorId !== null && $this->connectorRepository !== null) {
            $conn = $this->connectorRepository->findById($dto->provisioningConnectorId);
            if ($conn === null) {
                throw new ValidationException(Translator::trans('irm.connectors.not_found', ['id' => $dto->provisioningConnectorId]));
            }
            if ($conn->isInternalServiceAnker()) {
                throw new ValidationException(Translator::trans('irm.internal_connector.validation_wrong_prov_type'));
            }
            if ($conn->ciId !== null && $conn->ciId !== $ent->ciId) {
                throw new ValidationException(Translator::trans('irm.connectors.validation_ci_mismatch'));
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->updateEntitlement($effectiveDto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_entitlement',
                entityId:    $effectiveDto->id,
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
                    'name'                      => $effectiveDto->name,
                    'identifier'                => $effectiveDto->identifier,
                    'risk_level'                => $effectiveDto->riskLevel->value,
                    'provisioning_type'         => $effectiveDto->provisioningType->value,
                    'provisioning_target'       => $effectiveDto->provisioningTarget,
                    'provisioning_connector_id' => $effectiveDto->provisioningConnectorId,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->irmRepository->findEntitlementById($effectiveDto->id)
                ?? throw new NotFoundException("Berechtigung #{$effectiveDto->id} konnte nicht geladen werden.");
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Validiert CI-Bindung und kanonisches Ziel für ein `internal_serviceanker`-Entitlement (F-124).
     *
     * @return array{connector_id: int, canonical_target: string}
     */
    private function validateInternalServiceAnkerEntitlementBinding(
        int $ciId,
        ?string $provisioningTarget,
        string $identifier,
    ): array {
        $connRepo = $this->connectorRepository ?? new IrmProvisioningConnectorRepository($this->pdo);
        $systemConnector = $connRepo->findInternalServiceAnker();
        if ($systemConnector === null || $systemConnector->ciId === null || $systemConnector->ciId <= 0) {
            throw new ValidationException(Translator::trans('irm.internal_connector.validation_connector_unbound'));
        }
        if ($systemConnector->ciId !== $ciId) {
            throw new ValidationException(Translator::trans('irm.internal_connector.validation_entitlement_ci_mismatch', [
                'ci' => (string) ($systemConnector->ciName ?? ('#' . $systemConnector->ciId)),
            ]));
        }

        $rawTarget = $provisioningTarget !== null && trim($provisioningTarget) !== ''
            ? trim($provisioningTarget)
            : $identifier;

        if ($this->internalConnectorService !== null) {
            $validated = $this->internalConnectorService->validateTargetOrFail($rawTarget, allowPrivilegedRoles: true);
            return [
                'connector_id'     => $systemConnector->id,
                'canonical_target' => $validated['canonical'],
            ];
        }

        // Fail-Closed Fallback, falls Service ohne DI-Container instanziiert wurde
        $roleRepo = $this->roleRepository ?? new RoleRepository($this->pdo);
        $permRepo = new \App\Repositories\PermissionRepository($this->pdo);
        $roleService = new RoleService($this->pdo, $roleRepo, $permRepo, $this->auditLogger, $this->clock);
        $fallbackSvc = new IrmServiceAnkerConnectorService(
            pdo:                     $this->pdo,
            connectorRepository:     $connRepo,
            irmRepository:           $this->irmRepository,
            targetSystemRepository:  new IrmTargetSystemRepository($this->pdo),
            cmdbRepository:          $this->cmdbRepository,
            userRepository:          $this->userRepository,
            roleRepository:          $roleRepo,
            serviceCenterRepository: new \App\Repositories\ServiceCenterRepository($this->pdo),
            customGroupRepository:   new \App\Repositories\CustomGroupRepository($this->pdo),
            roleService:             $roleService,
            auditLogger:             $this->auditLogger,
            clock:                   $this->clock,
        );
        $validated = $fallbackSvc->validateTargetOrFail($rawTarget, allowPrivilegedRoles: true);

        return [
            'connector_id'     => $systemConnector->id,
            'canonical_target' => $validated['canonical'],
        ];
    }

    /**
     * Prüft, ob eine Berechtigung eine 4AP-/privilegierte ServiceAnker-Rolle oder ein vertrauliches
     * Service-Center über den integrierten Konnektor adressiert (F-125 / SA-AUD-H03).
     */
    public function isPrivilegedServiceAnkerEntitlement(IrmEntitlement $entitlement): bool
    {
        if ($entitlement->provisioningType !== IrmProvisioningType::INTERNAL_SERVICEANKER) {
            return false;
        }

        if ($this->resolveConfidentialServiceCenterForEntitlement($entitlement) !== null) {
            return true;
        }

        $rawTarget = $entitlement->provisioningTarget !== null && trim($entitlement->provisioningTarget) !== ''
            ? trim($entitlement->provisioningTarget)
            : trim($entitlement->identifier);

        if ($this->internalConnectorService !== null) {
            return $this->internalConnectorService->isPrivilegedRoleTarget($rawTarget);
        }

        if (preg_match('/^role:([a-zA-Z0-9_-]{2,50})$/i', $rawTarget, $m) !== 1) {
            return false;
        }

        $slug = strtolower($m[1]);
        if (in_array($slug, ['admin', 'revisor'], true)) {
            return true;
        }

        $roleRepo = $this->roleRepository ?? new RoleRepository($this->pdo);
        $role = $roleRepo->findBySlug($slug);
        if ($role === null) {
            return false;
        }

        $permRepo = new \App\Repositories\PermissionRepository($this->pdo);
        $roleService = new RoleService($this->pdo, $roleRepo, $permRepo, $this->auditLogger, $this->clock);

        return $roleService->isRolePrivileged($role);
    }

    /**
     * Liefert das vertrauliche Service-Center, falls die IRM-Berechtigung über den integrierten
     * ServiceAnker-Konnektor auf ein vertrauliches Service-Center verweist (SA-AUD-H03).
     */
    public function resolveConfidentialServiceCenterForEntitlement(IrmEntitlement $entitlement): ?ServiceCenter
    {
        if ($entitlement->provisioningType !== IrmProvisioningType::INTERNAL_SERVICEANKER) {
            return null;
        }

        $rawTarget = $entitlement->provisioningTarget !== null && trim($entitlement->provisioningTarget) !== ''
            ? trim($entitlement->provisioningTarget)
            : trim($entitlement->identifier);

        if ($this->internalConnectorService !== null) {
            return $this->internalConnectorService->findConfidentialServiceCenterByTarget($rawTarget);
        }

        if (preg_match('/^service_center:([a-zA-Z0-9_-]{2,64}):(agent|lead)$/i', $rawTarget, $m) !== 1) {
            return null;
        }

        try {
            $scRepo = new ServiceCenterRepository($this->pdo);
            $center = $scRepo->findBySlug(strtolower($m[1]));
            return ($center !== null && $center->isConfidential) ? $center : null;
        } catch (Throwable) {
            if (DatabaseConnection::isRealConnection($this->pdo)) {
                throw new AuthorizationException(Translator::trans('irm.internal_connector.confidential_sc_access_denied'), 403);
            }
            return null;
        }
    }

    /**
     * Prüft, ob eine Berechtigung im allgemeinen IRM-Self-Service-Katalog (`/irm/request`) angezeigt
     * werden darf. Vertrauliche Service-Center-Entitlements bleiben vor Nicht-Mitgliedern verborgen (SA-AUD-H03).
     */
    public function canUserAccessEntitlementInCatalog(
        IrmEntitlement $entitlement,
        int $userId,
        string $roleSlug,
        bool $hasServiceCenterViewAll = false,
    ): bool {
        $confCenter = $this->resolveConfidentialServiceCenterForEntitlement($entitlement);
        if ($confCenter === null) {
            return true;
        }

        if (strtolower(trim($roleSlug)) === 'admin' || $hasServiceCenterViewAll) {
            return true;
        }

        return $this->canUserAccessConfidentialServiceCenter($confCenter->id, $userId);
    }

    private function canUserAccessConfidentialServiceCenter(int $serviceCenterId, int $userId): bool
    {
        if ($userId <= 0 || $serviceCenterId <= 0) {
            return false;
        }

        try {
            $actor = $this->userRepository->findById($userId);
            if ($actor !== null && $actor->isActive && !$actor->isAnonymized) {
                if ($actor->isSystemAdmin()) {
                    return true;
                }
                $perms = $this->userRepository->findPermissionSlugsByRoleId($actor->roleId);
                if (in_array('service_center.view_all', $perms, true)) {
                    return true;
                }
            }
        } catch (Throwable) {
            // Weiter zur Mitgliedschaftsprüfung (Fail-Closed bei Fehler)
        }

        if ($this->internalConnectorService !== null) {
            return $this->internalConnectorService->isUserAssignedToServiceCenter($serviceCenterId, $userId);
        }

        try {
            $scRepo = new ServiceCenterRepository($this->pdo);
            return $scRepo->isUserAssignedToCenter($serviceCenterId, $userId);
        } catch (Throwable) {
            return false;
        }
    }

    private function resolveIsActorSystemAdmin(int $actorUserId, ?bool $explicitFlag = null): bool
    {
        if ($explicitFlag !== null) {
            return $explicitFlag;
        }
        if ($actorUserId <= 0) {
            return false;
        }
        $actor = $this->userRepository->findById($actorUserId);

        return $actor !== null && $actor->isActive && !$actor->isAnonymized && $actor->isSystemAdmin();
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
        ?bool $actorIsSystemAdmin = null,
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
        $entitlementsById = [];
        if ($addedIds !== [] || $removedIds !== []) {
            foreach ($this->irmRepository->findAllEntitlements(onlyActive: false) as $ent) {
                $ciPrefix = ($ent->ciName !== null && $ent->ciName !== '') ? $ent->ciName . ': ' : '';
                $labelsById[$ent->id] = $ciPrefix . $ent->name . ' (' . $ent->identifier . ')';
                $entitlementsById[$ent->id] = $ent;
            }

            // F-125 Guard: Nur echte Systemadministratoren (`role_slug === 'admin'`) dürfen 4AP-ServiceAnker-Rollen
            // zu einem Stellen-Sollkonzept hinzufügen oder daraus entfernen.
            $touchesPrivilegedServiceAnker = false;
            foreach (array_merge($addedIds, $removedIds) as $changedEntId) {
                $changedEnt = $entitlementsById[$changedEntId] ?? $this->irmRepository->findEntitlementById($changedEntId);
                if ($changedEnt !== null && $this->isPrivilegedServiceAnkerEntitlement($changedEnt)) {
                    $touchesPrivilegedServiceAnker = true;
                    break;
                }
            }
            if ($touchesPrivilegedServiceAnker && !$this->resolveIsActorSystemAdmin($actorUserId, $actorIsSystemAdmin)) {
                throw new AuthorizationException(
                    Translator::trans('irm.internal_connector.position_blueprint_4ap_admin_only'),
                    403
                );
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

                        $qId = $this->irmRepository->insertQueueItem($ueId, IrmQueueAction::GRANT, IrmQueueStatus::PENDING, $actorUserId > 0 ? $actorUserId : null);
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
                        $qId = $this->irmRepository->insertQueueItem($ueId, IrmQueueAction::GRANT, IrmQueueStatus::PENDING, $actorUserId > 0 ? $actorUserId : null);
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
                        $qId = $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE, IrmQueueStatus::PENDING, $actorUserId > 0 ? $actorUserId : null);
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
                        $qId = $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE, IrmQueueStatus::PENDING, $actorUserId > 0 ? $actorUserId : null);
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
                && $user->isSystemAdmin()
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
                // SA-M03: In-TX Post-Check gegen parallele Admin-Deaktivierung (TOCTOU-Schutz)
                if ($user->isSystemAdmin() && $this->userRepository->countActiveAdmins() < UserService::MIN_ACTIVE_ADMINS) {
                    throw new ValidationException(
                        'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                    );
                }
                // SA-M02 / SA-AUD-M10: Aktive Stellvertretungen sowohl als Stellvertreter als auch als Prinzipal entziehen
                try {
                    $deputyRepo = new \App\Repositories\UserDeputyRepository($this->pdo);
                    $deputyRepo->deactivateByDeputyUserId($dto->userId, $this->clock->now());
                    $deputyRepo->deactivateByPrincipalUserId($dto->userId, $this->clock->now());
                } catch (Throwable) {
                    // Tolerant in isolierten Mock-PDO-Tests
                }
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

                        $qId = $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE, IrmQueueStatus::PENDING, $actorUserId > 0 ? $actorUserId : null);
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
        if (!$entitlement->isActive) {
            throw new ValidationException('Inaktive Berechtigungen können nicht mehr beantragt werden.');
        }

        $justification = trim($dto->justification);
        if (strlen($justification) < 5) {
            throw new ValidationException('Bitte eine nachvollziehbare Begründung für die Berechtigung angeben (mind. 5 Zeichen).');
        }

        $validUntil = null;
        if ($dto->validityType === 'temporary') {
            $rawValidUntil = trim((string) ($dto->validUntil ?? ''));
            if ($rawValidUntil === '') {
                throw new ValidationException('Bei befristeten Berechtigungen muss ein Ablaufdatum angegeben werden.');
            }
            $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $rawValidUntil);
            if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $rawValidUntil) {
                throw new ValidationException('Das Ablaufdatum muss im gültigen ISO-Format JJJJ-MM-TT angegeben werden.');
            }
            $validUntil = $rawValidUntil;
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
        if (!$position->isActive) {
            throw new ValidationException('Für eine deaktivierte organisatorische Stelle können keine Berechtigungen beantragt werden.');
        }

        // F-125 Guard: Nur echte Systemadministratoren dürfen 4AP-ServiceAnker-Rollen in Stellen-Sollkonzepte aufnehmen
        if ($this->isPrivilegedServiceAnkerEntitlement($entitlement) && !$this->resolveIsActorSystemAdmin($dto->requesterId)) {
            throw new AuthorizationException(
                Translator::trans('irm.internal_connector.position_blueprint_4ap_admin_only'),
                403
            );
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

        $confidentialCenter = $this->resolveConfidentialServiceCenterForEntitlement($entitlement);
        $ticketServiceCenterId = $confidentialCenter !== null ? $confidentialCenter->id : 1;

        $today = $this->clock->now()->format('Y-m-d');

        // F-133: Selbstvergabe durch den Fachverantwortlichen für seine eigene aktive Stelle erkennen & prüfen
        $isBusinessOwnerSelfGrant = $this->isBusinessOwnerOfCi($ci, $dto->requesterId)
            && $this->irmRepository->isUserActiveHolderOfPosition($dto->requesterId, $position->id, $today);
        $forcedAccessManagerId = null;
        if ($isBusinessOwnerSelfGrant) {
            $forcedAccessManagerId = $this->assertBusinessOwnerSelfGrantAllowedAndResolveAccessManager(
                ci:          $ci,
                entitlement: $entitlement,
                actorUserId: $dto->requesterId,
                context:     'request',
            );
        }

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

            if ($isBusinessOwnerSelfGrant) {
                $ticketDesc .= "\n\n" . Translator::trans('irm.self_grant.request_ticket_notice');
            }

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
            if ($isBusinessOwnerSelfGrant) {
                $positionCustomFields['business_owner_self_grant'] = true;
                $positionCustomFields['force_manual_ticket'] = true;
                $positionCustomFields['forced_access_manager_id'] = $forcedAccessManagerId;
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
                serviceCenterId: $ticketServiceCenterId,
            );

            $ticketNumber = $this->ticketRepository->assignUniqueTicketNumber($ticketId, 'IRM', $this->clock->now());

            $this->cmdbRepository->linkTicketToAsset($ticketId, $dto->ciId, 'affected');

            if ($confidentialCenter !== null) {
                // SA-AUD-H03: Vertrauliche Service-Center erfordern strikte Freigabe durch vertrauliche SC-Leitung / System-Admin
                $this->insertConfidentialServiceCenterApprovals($ticketId, $confidentialCenter->id);
            } else {
                // Stufe 1: Disziplinarischer Vorgesetzter der Stelle (Fallback ohne Admin-Privileg: Rolle teamlead, F-079)
                $step1ApproverId = $supervisor?->id;
                $this->cmdbRepository->insertApproval(
                    ticketId:   $ticketId,
                    stepNumber: 1,
                    approverId: $step1ApproverId,
                    roleSlug:   'teamlead',
                    status:     ApprovalStatus::PENDING,
                );

                // Stufe 2: Fachverantwortlicher (Business Owner) des CIs (bei zugelassener Selbstvergabe ersetzt durch
                // zwingenden manuellen Auftrag an den personenverschiedenen Berechtigungsmanager, F-133)
                if (!$isBusinessOwnerSelfGrant) {
                    $boId = $ci->businessOwnerId ?? $ci->ownerId;
                    $this->cmdbRepository->insertApproval(
                        ticketId:   $ticketId,
                        stepNumber: 2,
                        approverId: $boId,
                        roleSlug:   'approver',
                        status:     ApprovalStatus::PENDING,
                    );
                }
            }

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
                    'ticket_id'                 => $ticketId,
                    'ticket_number'             => $ticketNumber,
                    'target_position_id'        => $position->id,
                    'entitlement_id'            => $dto->entitlementId,
                    'assignment_type'           => $assignmentType->value,
                    'valid_until'               => $validUntil,
                    'justification'             => $justification,
                    'is_exception'              => false,
                    'business_owner_self_grant' => $isBusinessOwnerSelfGrant,
                    'force_manual_ticket'       => $isBusinessOwnerSelfGrant,
                    'forced_access_manager_id'  => $forcedAccessManagerId,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();

            return [
                'ticket_id'                 => $ticketId,
                'user_entitlement_id'       => $firstUeId,
                'is_exception'              => false,
                'business_owner_self_grant' => $isBusinessOwnerSelfGrant,
                'force_manual_ticket'       => $isBusinessOwnerSelfGrant,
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
        if (!$targetUser->isActive || $targetUser->isAnonymized) {
            throw new ValidationException('Für deaktivierte oder anonymisierte Benutzerkonten können keine Berechtigungen beantragt werden.');
        }

        // SA-AUD-H03: Vertrauliche Service-Center dürfen nicht im freien Self-Service ohne SC-Berechtigung beantragt werden
        $confidentialCenter = $this->resolveConfidentialServiceCenterForEntitlement($entitlement);
        if (
            $confidentialCenter !== null
            && !$this->canUserAccessConfidentialServiceCenter($confidentialCenter->id, $dto->requesterId)
        ) {
            throw new AuthorizationException(
                Translator::trans('irm.internal_connector.confidential_sc_access_denied'),
                403
            );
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

        // F-133: Selbstvergabe durch den Fachverantwortlichen für sich selbst erkennen & zentral prüfen
        $isBusinessOwnerSelfGrant = ($dto->requesterId === $dto->targetUserId)
            && $this->isBusinessOwnerOfCi($ci, $dto->requesterId);
        $forcedAccessManagerId = null;
        if ($isBusinessOwnerSelfGrant) {
            $forcedAccessManagerId = $this->assertBusinessOwnerSelfGrantAllowedAndResolveAccessManager(
                ci:          $ci,
                entitlement: $entitlement,
                actorUserId: $dto->requesterId,
                context:     'request',
            );
        }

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
            if ($isBusinessOwnerSelfGrant) {
                $ticketDesc .= "\n\n" . Translator::trans('irm.self_grant.request_ticket_notice');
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
            if ($isBusinessOwnerSelfGrant) {
                $customFields['business_owner_self_grant'] = true;
                $customFields['force_manual_ticket'] = true;
                $customFields['forced_access_manager_id'] = $forcedAccessManagerId;
            }

            $ticketServiceCenterId = $confidentialCenter !== null ? $confidentialCenter->id : 1;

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
                serviceCenterId: $ticketServiceCenterId,
            );

            $ticketNumber = $this->ticketRepository->assignUniqueTicketNumber($ticketId, 'IRM', $this->clock->now());

            $this->cmdbRepository->linkTicketToAsset($ticketId, $dto->ciId, 'affected');

            if ($confidentialCenter !== null) {
                // SA-AUD-H03: Vertrauliche Service-Center werden im vertraulichen SC abgewickelt und
                // ausschließlich durch vertrauliche SC-Leitung / System-Admin im 4-Augen-Prinzip freigegeben
                $this->insertConfidentialServiceCenterApprovals($ticketId, $confidentialCenter->id);
            } else {
                // Stufe 1: Disziplinarischer Vorgesetzter (Fallback ohne Admin-Privileg: Rolle teamlead, F-079)
                $step1ApproverId = $supervisor?->id;
                $this->cmdbRepository->insertApproval(
                    ticketId:   $ticketId,
                    stepNumber: 1,
                    approverId: $step1ApproverId,
                    roleSlug:   'teamlead',
                    status:     ApprovalStatus::PENDING,
                );

                // Stufe 2: Fachverantwortlicher (Business Owner) des CIs (nur bei Sonderberechtigung / Ausnahme
                // und nicht bei zugelassener Selbstvergabe, da dort stets der manuelle Auftrag an den
                // personenverschiedenen Berechtigungsmanager erzwungen wird, F-133)
                if (!$isSoll && !$isBusinessOwnerSelfGrant) {
                    $boId = $ci->businessOwnerId ?? $ci->ownerId;
                    $this->cmdbRepository->insertApproval(
                        ticketId:   $ticketId,
                        stepNumber: 2,
                        approverId: $boId,
                        roleSlug:   'approver',
                        status:     ApprovalStatus::PENDING,
                    );
                }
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
                'ticket_id'                 => $ticketId,
                'ticket_number'             => $ticketNumber,
                'target_user_id'            => $dto->targetUserId,
                'entitlement_id'            => $dto->entitlementId,
                'assignment_type'           => $assignmentType->value,
                'valid_until'               => $validUntil,
                'justification'             => $justification,
                'is_exception'              => !$isSoll,
                'business_owner_self_grant' => $isBusinessOwnerSelfGrant,
                'force_manual_ticket'       => $isBusinessOwnerSelfGrant,
                'forced_access_manager_id'  => $forcedAccessManagerId,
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
                'ticket_id'                 => $ticketId,
                'user_entitlement_id'       => $ueId,
                'is_exception'              => !$isSoll,
                'business_owner_self_grant' => $isBusinessOwnerSelfGrant,
                'force_manual_ticket'       => $isBusinessOwnerSelfGrant,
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
        $ticketRequesterId = null;
        $forceManualTicket = false;

        try {
            $ticket = $this->ticketRepository->findById($ticketId);
            $customFields = $ticket?->customFields ?? [];
            $targetPositionId = isset($customFields['target_position_id']) ? (int) $customFields['target_position_id'] : null;
            $entitlementId = isset($customFields['entitlement_id']) ? (int) $customFields['entitlement_id'] : null;
            $ticketRequesterId = ($ticket !== null && $ticket->requesterId > 0) ? $ticket->requesterId : null;
            $forceManualTicket = !empty($customFields['force_manual_ticket']) || !empty($customFields['business_owner_self_grant']);
        } catch (Throwable) {
            // Ignore if ticket repository lookup is not possible in mock environment
        }

        // Defense-in-Depth (F-133): Privilegierte 4AP-ServiceAnker-Rechte dürfen niemals per force_manual_ticket
        // die interne 4-Augen-Brücke (F-125) umgehen.
        if ($forceManualTicket && $entitlementId !== null && $entitlementId > 0) {
            try {
                $entObj = $this->irmRepository->findEntitlementById($entitlementId);
                if ($entObj !== null && $this->isPrivilegedServiceAnkerEntitlement($entObj)) {
                    $forceManualTicket = false;
                }
            } catch (Throwable) {
                $forceManualTicket = false;
            }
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
                    $queueId = $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::GRANT, IrmQueueStatus::PENDING, $ticketRequesterId);
                    if ($forceManualTicket && $queueId > 0) {
                        $this->irmRepository->markQueueItemForceManualTicket($queueId, 'business_owner_self_grant');
                    }

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'irm_user_entitlement',
                        entityId:    $ue->id,
                        action:      'irm_ticket_approved_queued_for_provisioning',
                        oldValues:   ['ticket_id' => $ticketId],
                        newValues:   [
                            'queue_action'        => 'grant',
                            'force_manual_ticket' => $forceManualTicket,
                        ],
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
        ?int $actorUserId = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmCertificationCampaign {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Anwendung / CI #{$dto->ciId} nicht gefunden.");
        }

        // F-106: CIs mit explizitem "Kein Berechtigungssystem" sperren
        if (!$ci->accessControlStatus->allowsRecertification()) {
            throw new ValidationException(Translator::trans('irm.combined.error_ci_no_access_control'));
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
                $this->promoteUnknownAccessControlInTransaction($ci, $actorUserId, $ipAddress, $userAgent);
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
                    actorUserId: $actorUserId !== null && $actorUserId > 0 ? $actorUserId : null,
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
                        'trigger_source'     => $dto->triggerSource->value,
                        'scheduled_due_date' => $dto->scheduledDueDate,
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

        // Zweistufige Kombi-Kampagne (Soll-Soll -> Soll-Ist, F-106): Snapshot zwingend vor Start erforderlich
        if ($dto->campaignType === IrmCampaignType::COMBINED) {
            if ($dto->targetSnapshotId === null || $dto->targetSnapshotId <= 0) {
                throw new ValidationException(Translator::trans('irm.combined.error_snapshot_required'));
            }
            $snap = $this->getTargetSystemService()->getSnapshot($dto->targetSnapshotId);
            if ($snap === null || $snap->ciId !== $dto->ciId) {
                throw new ValidationException(Translator::trans('irm.combined.error_snapshot_invalid_for_ci'));
            }

            $activeEntitlements = $this->irmRepository->findActiveUserEntitlementsByCi($dto->ciId);

            $this->pdo->beginTransaction();
            try {
                $this->promoteUnknownAccessControlInTransaction($ci, $actorUserId, $ipAddress, $userAgent);
                $campaignId = $this->irmRepository->insertCampaign($dto);

                foreach ($activeEntitlements as $ue) {
                    $this->irmRepository->insertCertificationItemForPhase(
                        campaignId:        $campaignId,
                        reviewPhase:       IrmCampaignPhase::SOLL_SOLL,
                        userEntitlementId: $ue->id,
                        deltaStatus:       IrmDeltaStatus::CONFORM,
                        userId:            $ue->userId,
                        entitlementId:     $ue->entitlementId,
                    );
                }

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId !== null && $actorUserId > 0 ? $actorUserId : null,
                    entityType:  'irm_certification_campaign',
                    entityId:    $campaignId,
                    action:      'irm_combined_campaign_created',
                    oldValues:   null,
                    newValues:   [
                        'name'               => $name,
                        'ci_id'              => $dto->ciId,
                        'reviewer_id'        => $dto->reviewerId,
                        'deadline'           => $dto->deadline,
                        'campaign_type'      => $dto->campaignType->value,
                        'current_phase'      => IrmCampaignPhase::SOLL_SOLL->value,
                        'target_snapshot_id' => $dto->targetSnapshotId,
                        'trigger_source'     => $dto->triggerSource->value,
                        'scheduled_due_date' => $dto->scheduledDueDate,
                        'phase1_item_count'  => count($activeEntitlements),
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

        // Standard: Soll-Soll Rezertifizierung (F-106: auch bei 0 aktiven Rechten erlaubt zum Aufbau des Soll-Konzepts)
        $activeEntitlements = $this->irmRepository->findActiveUserEntitlementsByCi($dto->ciId);

        $this->pdo->beginTransaction();
        try {
            $this->promoteUnknownAccessControlInTransaction($ci, $actorUserId, $ipAddress, $userAgent);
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
                actorUserId: $actorUserId !== null && $actorUserId > 0 ? $actorUserId : null,
                entityType:  'irm_certification_campaign',
                entityId:    $campaignId,
                action:      'irm_campaign_created',
                oldValues:   null,
                newValues:   [
                    'name'               => $name,
                    'ci_id'              => $dto->ciId,
                    'reviewer_id'        => $dto->reviewerId,
                    'deadline'           => $dto->deadline,
                    'trigger_source'     => $dto->triggerSource->value,
                    'scheduled_due_date' => $dto->scheduledDueDate,
                    'item_count'         => count($activeEntitlements),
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

        $this->assertItemPhaseMutable($campaign, $item);

        $oldDecision = $item->decision;
        $isOverride = $this->assertCanActAsReviewer($campaign, $reviewerId, $item->userId);

        if ($oldDecision === IrmDecision::PENDING) {
            return;
        }

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->resetCertificationItem($itemId);

            $cancelledRevokeJobs = 0;
            if ($item->userEntitlementId !== null && $oldDecision === IrmDecision::REVOKED) {
                $ue = $this->irmRepository->findUserEntitlementById($item->userEntitlementId);
                if ($ue !== null && $ue->status === IrmEntitlementStatus::PENDING_REVOCATION) {
                    $this->irmRepository->updateUserEntitlementStatus($ue->id, IrmEntitlementStatus::ACTIVE);
                }
                // SA-AUD-M09: Bereits eingereihte offene REVOKE-Jobs atomar stornieren, damit der Worker
                // nach dem Zurücksetzen keinen produktiven Rechteentzug mehr ausführt.
                try {
                    $cancelledRevokeJobs = $this->irmRepository->cancelPendingRevokeQueueItemsForUserEntitlement(
                        userEntitlementId: $item->userEntitlementId,
                        reason:            'Storniert: Rezertifizierungs-Entscheidung zurückgesetzt (Kampagne #' . $campaignId . ', Eintrag #' . $itemId . ').',
                        nowUtc:            $this->clock->now(),
                    );
                } catch (Throwable $e) {
                    if (DatabaseConnection::isRealConnection($this->pdo)) {
                        throw $e;
                    }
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
                    'decision'              => 'pending',
                    'campaign_id'           => $campaignId,
                    'is_override'           => $isOverride,
                    'decision_mode'         => $isOverride ? 'override' : ($campaign->reviewerId !== $reviewerId ? 'deputy' : 'regular'),
                    'cancelled_revoke_jobs' => $cancelledRevokeJobs,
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

        $this->assertItemPhaseMutable($campaign, $item);

        $isOverride = $this->assertCanActAsReviewer($campaign, $dto->reviewerId, $item->userId);

        if ($dto->decision === IrmDecision::PENDING) {
            $this->resetCertificationItem($dto->campaignId, $dto->itemId, $dto->reviewerId, $dto->ipAddress, $dto->userAgent);
            return;
        }

        // SA-AUD-M09: Bereits entschiedene Einträge nicht still überschreiben (erst explizit zurücksetzen)
        if ($item->decision !== IrmDecision::PENDING) {
            throw new ConflictException('Dieser Rezertifizierungs-Eintrag wurde bereits entschieden. Bitte setze die Entscheidung zuerst zurück.');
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
                        $this->irmRepository->insertQueueItem($ue->id, IrmQueueAction::REVOKE, IrmQueueStatus::PENDING, $dto->reviewerId > 0 ? $dto->reviewerId : null);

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

                    $realNumber = $this->ticketRepository->assignUniqueTicketNumber($ticketId, 'IRM', $now);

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

            // Prüfen, ob alle Items entschieden sind -> Kampagne abschließen & CI-Turnus atomar fortschreiben (F-105)
            $this->irmRepository->checkAndUpdateCampaignCompletion($dto->campaignId);
            $updatedCampaign = $this->irmRepository->findCampaignById($dto->campaignId);
            if ($updatedCampaign !== null && $updatedCampaign->status === IrmCampaignStatus::COMPLETED) {
                $this->advanceCertificationScheduleOnCompletion(
                    campaignId:     $dto->campaignId,
                    completedAtUtc: $now,
                    actorUserId:    $dto->reviewerId,
                    ipAddress:      $dto->ipAddress,
                    userAgent:      $dto->userAgent,
                );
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

        $this->assertItemPhaseMutable($campaign, $item);

        // SA-M05: Regularisierung darf ausschließlich für noch offene UNAUTHORIZED-Delta-Funde erfolgen
        if ($item->deltaStatus !== IrmDeltaStatus::UNAUTHORIZED) {
            throw new ValidationException('Nur als unberechtigt (Ist ohne Soll) erkannte Einträge können nachträglich legitimiert werden.');
        }
        if ($item->decision !== IrmDecision::PENDING) {
            throw new ValidationException('Dieser Rezertifizierungs-Eintrag wurde bereits entschieden und kann nicht erneut legitimiert werden.');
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

        // SA-M05: Strikte Datumsprüfung (Y-m-d) für optionale Befristung
        $validUntil = ($dto->validUntil !== null && trim($dto->validUntil) !== '') ? trim($dto->validUntil) : null;
        if ($validUntil !== null) {
            $parsedUntil = DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil);
            if ($parsedUntil === false || $parsedUntil->format('Y-m-d') !== $validUntil) {
                throw new ValidationException('Ungültiges Ablaufdatum (erwartetes Format: YYYY-MM-DD).');
            }
        }

        $decisionMode = $isOverride ? 'override' : ($campaign->reviewerId !== $dto->reviewerId ? 'deputy' : 'regular');
        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            // Direktzuweisung (direct_exception) in irm_user_entitlements anlegen (SA-I01: portables :valid_from statt CURRENT_DATE)
            $stmt = $this->pdo->prepare("
                INSERT INTO irm_user_entitlements (
                    user_id, entitlement_id, assignment_type,
                    source_position_id, ticket_id, status,
                    valid_from, valid_until, last_certified_at,
                    last_certified_by, created_at, updated_at
                ) VALUES (
                    :user_id, :entitlement_id, 'direct_exception',
                    NULL, NULL, 'active',
                    :valid_from, :valid_until, :last_certified_at,
                    :last_certified_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':user_id'           => $item->userId,
                ':entitlement_id'    => $item->entitlementId,
                ':valid_from'        => $now->format('Y-m-d'),
                ':valid_until'       => $validUntil,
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
            $updatedCampaign = $this->irmRepository->findCampaignById($dto->campaignId);
            if ($updatedCampaign !== null && $updatedCampaign->status === IrmCampaignStatus::COMPLETED) {
                $this->advanceCertificationScheduleOnCompletion(
                    campaignId:     $dto->campaignId,
                    completedAtUtc: $now,
                    actorUserId:    $dto->reviewerId,
                    ipAddress:      $dto->ipAddress,
                    userAgent:      $dto->userAgent,
                );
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

    /**
     * Erfasst während einer aktiven Soll-Soll-Prüfung (oder Phase 1 einer Kombi-Kampagne)
     * eine fehlende Soll-Berechtigung auf Stellen- oder Personenebene (F-106).
     *
     * Sicherheitsinvarianten:
     * - Strikte 4AP-Selbstbegünstigungssperre: weder Einzelperson = Prüfer noch eine Stelle,
     *   die der Prüfer selbst aktiv besetzt, dürfen nacherfasst werden.
     * - Zwei Provisionierungs-Modi: `document_only` (active ohne Queue) vs. `provision`
     *   (`pending_provisioning` + `GRANT`-Job in `irm_provisioning_queue`).
     *
     * @return array{created_items: int, added_position_blueprint: bool, queued_grants: int}
     */
    public function captureSollEntitlementInCampaign(CaptureSollEntitlementDto $dto): array
    {
        $campaign = $this->irmRepository->findCampaignById($dto->campaignId);
        if ($campaign === null) {
            throw new NotFoundException("Kampagne #{$dto->campaignId} nicht gefunden.");
        }
        if ($campaign->status !== IrmCampaignStatus::ACTIVE) {
            throw new ValidationException(Translator::trans('irm.combined.error_campaign_not_active'));
        }
        if ($campaign->campaignType === IrmCampaignType::SOLL_IST || $campaign->currentPhase !== IrmCampaignPhase::SOLL_SOLL) {
            throw new ValidationException(Translator::trans('irm.combined.error_capture_only_in_phase1'));
        }

        $isOverride = $this->assertCanActAsReviewer($campaign, $dto->reviewerId);

        // SA-C02: Effektive Berechtigungen des Akteurs auflösen (fail-closed)
        $effectiveRoleSlug = strtolower(trim($dto->actorRoleSlug));
        $effectivePerms = array_values(array_map('strval', $dto->actorPermissions));
        if ($effectiveRoleSlug === '' && $effectivePerms === []) {
            $actorUser = $this->userRepository->findById($dto->reviewerId);
            if ($actorUser !== null && $actorUser->isActive && !$actorUser->isAnonymized) {
                $effectiveRoleSlug = strtolower(trim($actorUser->roleSlug));
                try {
                    $effectivePerms = $this->userRepository->findPermissionSlugsByRoleId($actorUser->roleId);
                } catch (Throwable) {
                    $effectivePerms = [];
                }
            }
        }
        $isSystemAdmin = ($effectiveRoleSlug === 'admin');
        $canDirectProvision = $isSystemAdmin
            || in_array('irm.admin', $effectivePerms, true)
            || in_array('irm.entitlements.manage', $effectivePerms, true);
        $canManagePositions = $isSystemAdmin
            || in_array('irm.admin', $effectivePerms, true)
            || in_array('irm.positions.manage', $effectivePerms, true);

        if ($dto->provisionMode === IrmSollCaptureProvisionMode::PROVISION && !$canDirectProvision) {
            throw new AuthorizationException(
                'Zugriff verweigert: Direkte Provisionierung aus einer Rezertifizierungs-Kampagne erfordert die Berechtigung irm.entitlements.manage oder irm.admin.',
                403
            );
        }
        if ($dto->recipientType !== 'user' && !$canManagePositions) {
            throw new AuthorizationException(
                'Zugriff verweigert: Das Ändern von Stellen-Sollkonzepten aus einer Rezertifizierungs-Kampagne erfordert die Berechtigung irm.positions.manage oder irm.admin.',
                403
            );
        }

        $justification = trim($dto->justification);
        $justLen = function_exists('mb_strlen') ? mb_strlen($justification, 'UTF-8') : strlen($justification);
        if ($justLen < 5) {
            throw new ValidationException(Translator::trans('irm.combined.error_capture_justification_required'));
        }

        $entitlement = $this->irmRepository->findEntitlementById($dto->entitlementId);
        if ($entitlement === null || $entitlement->ciId !== $campaign->ciId || !$entitlement->isActive) {
            throw new ValidationException(Translator::trans('irm.combined.error_entitlement_not_for_ci'));
        }

        $validUntil = $dto->validUntil !== null && trim($dto->validUntil) !== '' ? trim($dto->validUntil) : null;
        if ($validUntil !== null) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil, new \DateTimeZone('UTC'));
            if ($parsed === false || $parsed->format('Y-m-d') !== $validUntil) {
                throw new ValidationException(Translator::trans('irm.combined.error_invalid_valid_until'));
            }
        }

        $now = $this->clock->now();
        $todayYmd = $now->format('Y-m-d');
        $targetStatus = $dto->provisionMode === IrmSollCaptureProvisionMode::PROVISION
            ? IrmEntitlementStatus::PENDING_PROVISIONING
            : IrmEntitlementStatus::ACTIVE;

        $recipientType = $dto->recipientType === 'user' ? 'user' : 'position';
        $createdItems = 0;
        $addedBlueprint = false;
        $queuedGrants = 0;
        $forcedManualTickets = 0;

        if ($recipientType === 'user') {
            $targetUserId = (int) ($dto->targetUserId ?? 0);
            if ($targetUserId <= 0) {
                throw new ValidationException(Translator::trans('irm.combined.error_target_user_required'));
            }
            $isSelfCapture = ($targetUserId === $dto->reviewerId);
            $forceManualTicket = false;
            $forcedAccessManagerId = null;

            // F-133: Im Modus document_only ist Selbst-Nacherfassung für ein vollständiges Sollkonzept stets zulässig;
            // im Modus provision greift die zentrale Governance-Policy + zwingender manueller Auftrag an den Berechtigungsmanager.
            if ($isSelfCapture && $dto->provisionMode === IrmSollCaptureProvisionMode::PROVISION) {
                $ci = $this->cmdbRepository->findById($campaign->ciId);
                if ($ci === null) {
                    throw new NotFoundException("Anwendung / CI #{$campaign->ciId} nicht gefunden.");
                }
                $forcedAccessManagerId = $this->assertBusinessOwnerSelfGrantAllowedAndResolveAccessManager(
                    ci:          $ci,
                    entitlement: $entitlement,
                    actorUserId: $dto->reviewerId,
                    context:     'soll_provision',
                );
                $forceManualTicket = true;
            }

            $targetUser = $this->userRepository->findById($targetUserId);
            if ($targetUser === null || !$targetUser->isActive || $targetUser->isAnonymized) {
                throw new ValidationException(Translator::trans('irm.combined.error_target_user_invalid'));
            }

            $existingStatuses = $this->irmRepository->findActiveOrPendingEntitlementStatusesForUser($targetUserId);
            if (isset($existingStatuses[$entitlement->id])) {
                throw new ValidationException(Translator::trans('irm.combined.error_user_entitlement_already_exists'));
            }

            $this->pdo->beginTransaction();
            try {
                $ueId = $this->irmRepository->insertUserEntitlement(
                    userId:           $targetUserId,
                    entitlementId:    $entitlement->id,
                    assignmentType:   IrmAssignmentType::DIRECT_EXCEPTION,
                    sourcePositionId: null,
                    ticketId:         null,
                    status:           $targetStatus,
                    validFrom:        $todayYmd,
                    validUntil:       $validUntil,
                );
                $this->irmRepository->certifyUserEntitlement($ueId, $dto->reviewerId, $now);

                if ($dto->provisionMode === IrmSollCaptureProvisionMode::PROVISION) {
                    $queueId = $this->irmRepository->insertQueueItem($ueId, IrmQueueAction::GRANT, IrmQueueStatus::PENDING, $dto->reviewerId > 0 ? $dto->reviewerId : null);
                    if ($forceManualTicket && $queueId > 0) {
                        $this->irmRepository->markQueueItemForceManualTicket($queueId, 'business_owner_self_grant');
                        $forcedManualTickets++;
                    }
                    $queuedGrants++;
                }

                $this->irmRepository->insertCertificationItemForPhase(
                    campaignId:         $campaign->id,
                    reviewPhase:        IrmCampaignPhase::SOLL_SOLL,
                    userEntitlementId:  $ueId,
                    deltaStatus:        IrmDeltaStatus::CONFORM,
                    userId:             $targetUserId,
                    entitlementId:      $entitlement->id,
                    decision:           IrmDecision::CONFIRMED,
                    comment:            $justification,
                    decidedBy:          $dto->reviewerId,
                    decidedAt:          $now,
                    isAutoResolved:     false,
                    isCapturedInReview: true,
                );
                $createdItems++;

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->reviewerId,
                    entityType:  'irm_certification_campaign',
                    entityId:    $campaign->id,
                    action:      'irm_soll_captured_in_review',
                    oldValues:   null,
                    newValues:   [
                        'recipient_type'           => 'user',
                        'target_user_id'           => $targetUserId,
                        'entitlement_id'           => $entitlement->id,
                        'user_entitlement_id'      => $ueId,
                        'provision_mode'           => $dto->provisionMode->value,
                        'valid_until'              => $validUntil,
                        'justification'            => $justification,
                        'is_override'              => $isOverride,
                        'is_self_capture'          => $isSelfCapture,
                        'force_manual_ticket'      => $forceManualTicket,
                        'forced_access_manager_id' => $forcedAccessManagerId,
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

            return [
                'created_items'            => $createdItems,
                'added_position_blueprint' => false,
                'queued_grants'            => $queuedGrants,
                'forced_manual_tickets'    => $forcedManualTickets,
                'is_self_capture'          => $isSelfCapture,
            ];
        }

        // Organisatorische Stelle (Stellen-Sollkonzept)
        if ($this->isPrivilegedServiceAnkerEntitlement($entitlement) && !$isSystemAdmin) {
            throw new AuthorizationException(
                Translator::trans('irm.internal_connector.position_blueprint_4ap_admin_only'),
                403
            );
        }

        $targetPositionId = (int) ($dto->targetPositionId ?? 0);
        if ($targetPositionId <= 0) {
            throw new ValidationException(Translator::trans('irm.combined.error_target_position_required'));
        }
        $position = $this->irmRepository->findPositionById($targetPositionId);
        if ($position === null || !$position->isActive) {
            throw new ValidationException(Translator::trans('irm.combined.error_target_position_invalid'));
        }

        // F-133: Selbst-Nacherfassung auf eigener Stelle im Modus document_only zulässig (vollständiges Sollkonzept);
        // im Modus provision greift die zentrale Governance-Policy + zwingender manueller Auftrag an den Berechtigungsmanager.
        $isSelfPositionCapture = $this->irmRepository->isUserActiveHolderOfPosition($dto->reviewerId, $targetPositionId, $todayYmd);
        $forceManualTicket = false;
        $forcedAccessManagerId = null;
        if ($isSelfPositionCapture && $dto->provisionMode === IrmSollCaptureProvisionMode::PROVISION) {
            $ci = $this->cmdbRepository->findById($campaign->ciId);
            if ($ci === null) {
                throw new NotFoundException("Anwendung / CI #{$campaign->ciId} nicht gefunden.");
            }
            $forcedAccessManagerId = $this->assertBusinessOwnerSelfGrantAllowedAndResolveAccessManager(
                ci:          $ci,
                entitlement: $entitlement,
                actorUserId: $dto->reviewerId,
                context:     'soll_provision',
            );
            $forceManualTicket = true;
        }

        $holders = $this->irmRepository->findUsersByPosition($targetPositionId, onlyActive: true);

        $this->pdo->beginTransaction();
        try {
            $addedBlueprint = $this->irmRepository->addPositionEntitlement($targetPositionId, $entitlement->id);

            if ($addedBlueprint) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->reviewerId,
                    entityType:  'irm_position_entitlements',
                    entityId:    $targetPositionId,
                    action:      'irm_sollkonzept_updated',
                    oldValues:   null,
                    newValues:   [
                        'added_entitlement_ids' => [$entitlement->id],
                        'added_labels'          => [$entitlement->name . ' (' . $entitlement->identifier . ')'],
                        'campaign_id'           => $campaign->id,
                        'comment'               => $justification,
                        'is_self_capture'       => $isSelfPositionCapture,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            }

            foreach ($holders as $uPos) {
                $existingStatuses = $this->irmRepository->findActiveOrPendingEntitlementStatusesForUser($uPos->userId);
                if (isset($existingStatuses[$entitlement->id])) {
                    continue;
                }

                $ueId = $this->irmRepository->insertUserEntitlement(
                    userId:           $uPos->userId,
                    entitlementId:    $entitlement->id,
                    assignmentType:   IrmAssignmentType::POSITION_BASED,
                    sourcePositionId: $targetPositionId,
                    ticketId:         null,
                    status:           $targetStatus,
                    validFrom:        $todayYmd,
                    validUntil:       null,
                );
                $this->irmRepository->certifyUserEntitlement($ueId, $dto->reviewerId, $now);

                if ($dto->provisionMode === IrmSollCaptureProvisionMode::PROVISION) {
                    $queueId = $this->irmRepository->insertQueueItem($ueId, IrmQueueAction::GRANT, IrmQueueStatus::PENDING, $dto->reviewerId > 0 ? $dto->reviewerId : null);
                    if ($forceManualTicket && $queueId > 0) {
                        $this->irmRepository->markQueueItemForceManualTicket($queueId, 'business_owner_self_grant');
                        $forcedManualTickets++;
                    }
                    $queuedGrants++;
                }

                $this->irmRepository->insertCertificationItemForPhase(
                    campaignId:         $campaign->id,
                    reviewPhase:        IrmCampaignPhase::SOLL_SOLL,
                    userEntitlementId:  $ueId,
                    deltaStatus:        IrmDeltaStatus::CONFORM,
                    userId:             $uPos->userId,
                    entitlementId:      $entitlement->id,
                    decision:           IrmDecision::CONFIRMED,
                    comment:            $justification,
                    decidedBy:          $dto->reviewerId,
                    decidedAt:          $now,
                    isAutoResolved:     false,
                    isCapturedInReview: true,
                );
                $createdItems++;
            }

            if (!$addedBlueprint && $createdItems === 0) {
                throw new ValidationException(Translator::trans('irm.combined.error_position_entitlement_already_exists'));
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->reviewerId,
                entityType:  'irm_certification_campaign',
                entityId:    $campaign->id,
                action:      'irm_soll_captured_in_review',
                oldValues:   null,
                newValues:   [
                    'recipient_type'           => 'position',
                    'target_position_id'       => $targetPositionId,
                    'entitlement_id'           => $entitlement->id,
                    'added_position_blueprint' => $addedBlueprint,
                    'created_items'            => $createdItems,
                    'queued_grants'            => $queuedGrants,
                    'forced_manual_tickets'    => $forcedManualTickets,
                    'provision_mode'           => $dto->provisionMode->value,
                    'justification'            => $justification,
                    'is_override'              => $isOverride,
                    'is_self_capture'          => $isSelfPositionCapture,
                    'force_manual_ticket'      => $forceManualTicket,
                    'forced_access_manager_id' => $forcedAccessManagerId,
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

        return [
            'created_items'            => $createdItems,
            'added_position_blueprint' => $addedBlueprint,
            'queued_grants'            => $queuedGrants,
            'forced_manual_tickets'    => $forcedManualTickets,
            'is_self_capture'          => $isSelfPositionCapture,
        ];
    }

    /**
     * Legt eine fehlende Berechtigung im CI-Katalog direkt aus einer aktiven Phase-1-Kampagne heraus an (F-106).
     */
    public function createEntitlementInCampaign(
        int $campaignId,
        int $reviewerId,
        CreateIrmEntitlementDto $dto,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmEntitlement {
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            throw new NotFoundException("Kampagne #{$campaignId} nicht gefunden.");
        }
        if ($campaign->status !== IrmCampaignStatus::ACTIVE) {
            throw new ValidationException(Translator::trans('irm.combined.error_campaign_not_active'));
        }
        if ($campaign->campaignType === IrmCampaignType::SOLL_IST || $campaign->currentPhase !== IrmCampaignPhase::SOLL_SOLL) {
            throw new ValidationException(Translator::trans('irm.combined.error_capture_only_in_phase1'));
        }

        $this->assertCanActAsReviewer($campaign, $reviewerId);

        // SA-C02: Aus Phase-1-Kampagnen dürfen ausschließlich manuelle Katalog-Berechtigungen angelegt werden
        // (keine automatisierten LDAP-Gruppen- oder Webhook-Provisionierungsziele ohne irm.entitlements.manage).
        if (
            $dto->provisioningType !== IrmProvisioningType::MANUAL_TICKET
            || $dto->isAutoProvisionable
            || ($dto->provisioningTarget !== null && trim($dto->provisioningTarget) !== '')
            || $dto->provisioningConnectorId !== null
        ) {
            throw new AuthorizationException(
                'Zugriff verweigert: Automatisierte Provisionierungsziele (LDAP-Gruppe / Webhook) dürfen nicht aus einer Rezertifizierungs-Kampagne heraus angelegt werden.',
                403
            );
        }

        $scopedDto = new CreateIrmEntitlementDto(
            ciId:                    $campaign->ciId,
            name:                    $dto->name,
            identifier:              $dto->identifier,
            description:             $dto->description,
            riskLevel:               $dto->riskLevel,
            isAutoProvisionable:     false,
            provisioningType:        IrmProvisioningType::MANUAL_TICKET,
            provisioningTarget:      null,
            provisioningConnectorId: null,
        );

        return $this->createEntitlement($scopedDto, $reviewerId, $ipAddress, $userAgent);
    }

    /**
     * Bestätigt bei einer Kampagne ohne Soll-Berechtigungen explizit und begründet "Null-Soll" (F-106).
     * - Bei reinem Soll-Soll: schließt die Kampagne direkt revisionssicher ab (+ Turnus-Fortschreibung).
     * - Bei Kombi-Kampagne: überführt direkt in Phase 2 (Soll-Ist-Abgleich).
     */
    public function confirmZeroSoll(
        int $campaignId,
        int $reviewerId,
        string $justification,
        ?int $overrideSnapshotId = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmCertificationCampaign {
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            throw new NotFoundException("Kampagne #{$campaignId} nicht gefunden.");
        }
        if ($campaign->status !== IrmCampaignStatus::ACTIVE) {
            throw new ValidationException(Translator::trans('irm.combined.error_campaign_not_active'));
        }
        if ($campaign->campaignType === IrmCampaignType::SOLL_IST || $campaign->currentPhase !== IrmCampaignPhase::SOLL_SOLL) {
            throw new ValidationException(Translator::trans('irm.combined.error_capture_only_in_phase1'));
        }

        $this->assertCanActAsReviewer($campaign, $reviewerId);

        $cleanJust = trim($justification);
        $len = function_exists('mb_strlen') ? mb_strlen($cleanJust, 'UTF-8') : strlen($cleanJust);
        if ($len < 5) {
            throw new ValidationException(Translator::trans('irm.combined.error_zero_soll_justification_required'));
        }

        if ($campaign->campaignType === IrmCampaignType::COMBINED) {
            return $this->advanceCombinedCampaignToPhase2(
                campaignId:            $campaignId,
                reviewerId:            $reviewerId,
                overrideSnapshotId:    $overrideSnapshotId,
                zeroSollJustification: $cleanJust,
                ipAddress:             $ipAddress,
                userAgent:             $userAgent,
            );
        }

        $now = $this->clock->now();
        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->recordZeroSollJustification($campaign->id, $cleanJust);
            $this->irmRepository->updateCampaignStatus($campaign->id, IrmCampaignStatus::COMPLETED, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $reviewerId,
                entityType:  'irm_certification_campaign',
                entityId:    $campaign->id,
                action:      'irm_campaign_zero_soll_confirmed',
                oldValues:   ['status' => $campaign->status->value],
                newValues:   [
                    'status'                  => IrmCampaignStatus::COMPLETED->value,
                    'zero_soll_justification' => $cleanJust,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->advanceCertificationScheduleOnCompletion(
                campaignId:     $campaign->id,
                completedAtUtc: $now,
                actorUserId:    $reviewerId,
                ipAddress:      $ipAddress,
                userAgent:      $userAgent,
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->irmRepository->findCampaignById($campaign->id)
            ?? throw new NotFoundException("Kampagne #{$campaign->id} nicht gefunden.");
    }

    /**
     * Schließt eine aktive reine Soll-Soll-Kampagne explizit ab (z. B. nach Nacherfassung in zuvor leerer Kampagne).
     */
    public function completeSollSollCampaign(
        int $campaignId,
        int $reviewerId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmCertificationCampaign {
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            throw new NotFoundException("Kampagne #{$campaignId} nicht gefunden.");
        }
        if ($campaign->status !== IrmCampaignStatus::ACTIVE || $campaign->campaignType !== IrmCampaignType::SOLL_SOLL) {
            throw new ValidationException(Translator::trans('irm.combined.error_campaign_not_active'));
        }

        $this->assertCanActAsReviewer($campaign, $reviewerId);

        $items = $this->irmRepository->findCertificationItems($campaignId);
        foreach ($items as $it) {
            if ($it->decision === IrmDecision::PENDING) {
                throw new ValidationException(Translator::trans('irm.combined.error_phase1_pending_items'));
            }
        }

        $hasSollKonzept = count($items) > 0 || $this->irmRepository->countPositionEntitlementsByCiId($campaign->ciId) > 0;
        if (!$hasSollKonzept) {
            throw new ValidationException(Translator::trans('irm.combined.error_soll_konzept_required'));
        }

        $now = $this->clock->now();
        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->updateCampaignStatus($campaign->id, IrmCampaignStatus::COMPLETED, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $reviewerId,
                entityType:  'irm_certification_campaign',
                entityId:    $campaign->id,
                action:      'irm_campaign_completed',
                oldValues:   ['status' => $campaign->status->value],
                newValues:   ['status' => IrmCampaignStatus::COMPLETED->value, 'item_count' => count($items)],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->advanceCertificationScheduleOnCompletion(
                campaignId:     $campaign->id,
                completedAtUtc: $now,
                actorUserId:    $reviewerId,
                ipAddress:      $ipAddress,
                userAgent:      $userAgent,
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->irmRepository->findCampaignById($campaign->id)
            ?? throw new NotFoundException("Kampagne #{$campaign->id} nicht gefunden.");
    }

    /**
     * Schließt Phase 1 (Soll-Soll) einer zweistufigen Kombi-Kampagne revisionssicher ab und
     * generiert atomar Phase 2 (Soll-Ist-Abgleich) auf Basis des aktualisierten Soll-Standes (F-106).
     *
     * Intelligente Übergangsregeln:
     * - Phase-1-bestätigt & CONFORM -> automatisch als bestätigt übernommen (`is_auto_resolved = 1`).
     * - Phase-1-entzogen & im Snapshot vorhanden (zeitstempel-intelligent):
     *   Snapshot VOR Entzugsentscheidung -> automatisch als "Entzug bereits beauftragt" abgehakt;
     *   neuerer Snapshot NACH Entzugsentscheidung -> offene UNAUTHORIZED-Abweichung.
     * - 0 offene Abweichungen in Phase 2 -> sofortiger Abschluss (`completed`) + Turnus-Fortschreibung.
     */
    public function advanceCombinedCampaignToPhase2(
        int $campaignId,
        int $reviewerId,
        ?int $overrideSnapshotId = null,
        ?string $zeroSollJustification = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmCertificationCampaign {
        $campaign = $this->irmRepository->findCampaignById($campaignId);
        if ($campaign === null) {
            throw new NotFoundException("Kampagne #{$campaignId} nicht gefunden.");
        }
        if ($campaign->status !== IrmCampaignStatus::ACTIVE) {
            throw new ValidationException(Translator::trans('irm.combined.error_campaign_not_active'));
        }
        if ($campaign->campaignType !== IrmCampaignType::COMBINED || $campaign->currentPhase !== IrmCampaignPhase::SOLL_SOLL) {
            throw new ValidationException(Translator::trans('irm.combined.error_not_in_combined_phase1'));
        }

        $this->assertCanActAsReviewer($campaign, $reviewerId);

        $allItems = $this->irmRepository->findCertificationItems($campaignId);
        $phase1Items = array_values(array_filter(
            $allItems,
            static fn(\App\Models\IrmCertificationItem $it): bool => $it->reviewPhase === IrmCampaignPhase::SOLL_SOLL
        ));

        foreach ($phase1Items as $it) {
            if ($it->decision === IrmDecision::PENDING) {
                throw new ValidationException(Translator::trans('irm.combined.error_phase1_pending_items'));
            }
        }

        $cleanZeroJust = $zeroSollJustification !== null && trim($zeroSollJustification) !== ''
            ? trim($zeroSollJustification)
            : null;
        $hasSollKonzept = count($phase1Items) > 0 || $this->irmRepository->countPositionEntitlementsByCiId($campaign->ciId) > 0;
        if (!$hasSollKonzept && $cleanZeroJust === null) {
            throw new ValidationException(Translator::trans('irm.combined.error_soll_konzept_required'));
        }

        $snapshotId = ($overrideSnapshotId !== null && $overrideSnapshotId > 0)
            ? $overrideSnapshotId
            : (int) ($campaign->targetSnapshotId ?? 0);
        if ($snapshotId <= 0) {
            throw new ValidationException(Translator::trans('irm.combined.error_snapshot_required'));
        }

        $snapshot = $this->getTargetSystemService()->getSnapshot($snapshotId);
        if ($snapshot === null || $snapshot->ciId !== $campaign->ciId) {
            throw new ValidationException(Translator::trans('irm.combined.error_snapshot_invalid_for_ci'));
        }

        /** @var array<string, true> $confirmedPhase1Keys */
        $confirmedPhase1Keys = [];
        /** @var array<string, DateTimeImmutable> $revokedPhase1At */
        $revokedPhase1At = [];
        /** @var array<string, true> $revokedPhase1ExcludeKeys */
        $revokedPhase1ExcludeKeys = [];

        foreach ($phase1Items as $it) {
            if ($it->userId === null || $it->entitlementId === null) {
                continue;
            }
            $key = "u{$it->userId}_e{$it->entitlementId}";
            if ($it->decision === IrmDecision::CONFIRMED) {
                $confirmedPhase1Keys[$key] = true;
            } elseif ($it->decision === IrmDecision::REVOKED) {
                $revokedPhase1ExcludeKeys[$key] = true;
                $revokedPhase1At[$key] = $it->decidedAt ?? $campaign->createdAt;
            }
        }

        $reconciledItems = $this->getTargetSystemService()->reconcileSollIstExcluding(
            ciId:              $campaign->ciId,
            snapshotId:        $snapshot->id,
            excludedSollKeys:  $revokedPhase1ExcludeKeys,
        );

        $now = $this->clock->now();
        $phase2PendingCount = 0;
        $autoConformCount = 0;
        $autoRevokedCount = 0;

        $this->pdo->beginTransaction();
        try {
            $this->irmRepository->advanceCampaignToPhase2(
                campaignId:            $campaign->id,
                actorUserId:           $reviewerId,
                completedAtUtc:        $now,
                targetSnapshotId:      $snapshot->id,
                zeroSollJustification: $cleanZeroJust,
            );

            foreach ($reconciledItems as $rec) {
                $key = ($rec['user_id'] !== null && $rec['entitlement_id'] !== null)
                    ? "u{$rec['user_id']}_e{$rec['entitlement_id']}"
                    : null;

                $decision = IrmDecision::PENDING;
                $comment = null;
                $decidedBy = null;
                $decidedAt = null;
                $isAutoResolved = false;

                if ($rec['delta_status'] === IrmDeltaStatus::CONFORM && $key !== null && isset($confirmedPhase1Keys[$key])) {
                    $decision = IrmDecision::CONFIRMED;
                    $comment = Translator::trans('irm.combined.auto_conform_comment');
                    $decidedBy = $reviewerId;
                    $decidedAt = $now;
                    $isAutoResolved = true;
                    $autoConformCount++;
                } elseif ($rec['delta_status'] === IrmDeltaStatus::UNAUTHORIZED && $key !== null && isset($revokedPhase1At[$key])) {
                    // Zeitstempel-intelligent: Snapshot vor Phase-1-Entzug -> bereits beauftragt; Snapshot danach -> noch nicht umgesetzt!
                    if ($snapshot->createdAt <= $revokedPhase1At[$key]) {
                        $decision = IrmDecision::REVOKED;
                        $comment = Translator::trans('irm.combined.auto_revoked_comment');
                        $decidedBy = $reviewerId;
                        $decidedAt = $now;
                        $isAutoResolved = true;
                        $autoRevokedCount++;
                    } else {
                        $decision = IrmDecision::PENDING;
                        $comment = Translator::trans('irm.combined.revocation_not_executed_hint');
                        $phase2PendingCount++;
                    }
                } else {
                    $phase2PendingCount++;
                }

                $this->irmRepository->insertCertificationItemForPhase(
                    campaignId:                  $campaign->id,
                    reviewPhase:                 IrmCampaignPhase::SOLL_IST,
                    userEntitlementId:           $rec['user_entitlement_id'],
                    deltaStatus:                 $rec['delta_status'],
                    snapshotItemId:              $rec['snapshot_item_id'],
                    targetUserIdentifier:        $rec['target_user_identifier'],
                    targetEntitlementIdentifier: $rec['target_entitlement_identifier'],
                    targetAccountName:           $rec['target_account_name'],
                    userId:                      $rec['user_id'],
                    entitlementId:               $rec['entitlement_id'],
                    decision:                    $decision,
                    comment:                     $comment,
                    decidedBy:                   $decidedBy,
                    decidedAt:                   $decidedAt,
                    isAutoResolved:              $isAutoResolved,
                    isCapturedInReview:          false,
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $reviewerId,
                entityType:  'irm_certification_campaign',
                entityId:    $campaign->id,
                action:      'irm_campaign_phase1_completed',
                oldValues:   ['current_phase' => IrmCampaignPhase::SOLL_SOLL->value],
                newValues:   [
                    'current_phase'           => IrmCampaignPhase::SOLL_IST->value,
                    'target_snapshot_id'      => $snapshot->id,
                    'phase1_item_count'       => count($phase1Items),
                    'phase2_total_items'      => count($reconciledItems),
                    'phase2_pending_items'    => $phase2PendingCount,
                    'auto_conform_count'      => $autoConformCount,
                    'auto_revoked_count'      => $autoRevokedCount,
                    'zero_soll_justification' => $cleanZeroJust,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            // 0 offene Abweichungen in Phase 2 -> sofortiger revisionssicherer Abschluss + Turnus-Fortschreibung
            if ($phase2PendingCount === 0) {
                $this->irmRepository->updateCampaignStatus($campaign->id, IrmCampaignStatus::COMPLETED, $now);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $reviewerId,
                    entityType:  'irm_certification_campaign',
                    entityId:    $campaign->id,
                    action:      'irm_combined_campaign_auto_completed_no_deviations',
                    oldValues:   ['status' => IrmCampaignStatus::ACTIVE->value],
                    newValues:   [
                        'status'             => IrmCampaignStatus::COMPLETED->value,
                        'auto_conform_count' => $autoConformCount,
                        'auto_revoked_count' => $autoRevokedCount,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));

                $this->advanceCertificationScheduleOnCompletion(
                    campaignId:     $campaign->id,
                    completedAtUtc: $now,
                    actorUserId:    $reviewerId,
                    ipAddress:      $ipAddress,
                    userAgent:      $userAgent,
                );
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->irmRepository->findCampaignById($campaign->id)
            ?? throw new NotFoundException("Kampagne #{$campaign->id} nicht gefunden.");
    }

    private function assertItemPhaseMutable(
        IrmCertificationCampaign $campaign,
        \App\Models\IrmCertificationItem $item,
    ): void {
        if ($campaign->campaignType === IrmCampaignType::COMBINED
            && $campaign->currentPhase === IrmCampaignPhase::SOLL_IST
            && $item->reviewPhase === IrmCampaignPhase::SOLL_SOLL
        ) {
            throw new ValidationException(Translator::trans('irm.combined.error_phase1_frozen'));
        }
    }

    private function promoteUnknownAccessControlInTransaction(
        ConfigurationItem $ci,
        ?int $actorUserId,
        string $ipAddress,
        string $userAgent,
    ): void {
        if ($ci->accessControlStatus !== CiAccessControlStatus::UNKNOWN) {
            return;
        }
        try {
            $this->cmdbRepository->updateAccessControlStatus($ci->id, CiAccessControlStatus::YES);
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId !== null && $actorUserId > 0 ? $actorUserId : null,
                entityType:  'configuration_item',
                entityId:    $ci->id,
                action:      'ci_access_control_auto_promoted',
                oldValues:   ['access_control_status' => CiAccessControlStatus::UNKNOWN->value],
                newValues:   [
                    'access_control_status' => CiAccessControlStatus::YES->value,
                    'trigger'               => 'irm_certification_campaign',
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));
        } catch (Throwable) {
            // Kompatibilität für Alt-Tests ohne Spalte `access_control_status`
        }
    }

    /**
     * Erzeugt 4-Augen-Genehmigungsschritte für Zugriffsanträge auf vertrauliche Service-Center (SA-AUD-H03):
     * - Falls das vertrauliche Service-Center aktive Teamleitungen besitzt: Stufe 1 = SC-Leitung, Stufe 2 = System-Admin.
     * - Andernfalls: direkte Freigabe durch System-Administrator (`admin`), niemals durch generische externe Rollen.
     */
    private function insertConfidentialServiceCenterApprovals(int $ticketId, int $confidentialServiceCenterId): void
    {
        $hasConfidentialLeads = false;
        try {
            $scRepo = new ServiceCenterRepository($this->pdo);
            $scopeService = new ServiceCenterScopeService($scRepo, $this->userRepository);
            $hasConfidentialLeads = $scopeService->resolveActiveCenterLeadUsers($confidentialServiceCenterId) !== [];
        } catch (Throwable) {
            $hasConfidentialLeads = false;
        }

        if ($hasConfidentialLeads) {
            $this->cmdbRepository->insertApproval(
                ticketId:       $ticketId,
                stepNumber:     1,
                approverId:     null,
                roleSlug:       'teamlead',
                status:         ApprovalStatus::PENDING,
                approverSource: WorkflowApproverSource::SERVICE_CENTER_LEAD->value,
            );
            $this->cmdbRepository->insertApproval(
                ticketId:       $ticketId,
                stepNumber:     2,
                approverId:     null,
                roleSlug:       'admin',
                status:         ApprovalStatus::PENDING,
                approverSource: WorkflowApproverSource::ROLE->value,
            );
            return;
        }

        $this->cmdbRepository->insertApproval(
            ticketId:       $ticketId,
            stepNumber:     1,
            approverId:     null,
            roleSlug:       'admin',
            status:         ApprovalStatus::PENDING,
            approverSource: WorkflowApproverSource::ROLE->value,
        );
    }

    private function advanceCertificationScheduleOnCompletion(
        int $campaignId,
        DateTimeImmutable $completedAtUtc,
        ?int $actorUserId,
        string $ipAddress,
        string $userAgent,
    ): void {
        $scheduleService = new IrmCertificationScheduleService(
            pdo:                $this->pdo,
            scheduleRepository: $this->scheduleRepository ?? new \App\Repositories\IrmCertificationScheduleRepository($this->pdo),
            irmRepository:      $this->irmRepository,
            cmdbRepository:     $this->cmdbRepository,
            userRepository:     $this->userRepository,
            auditLogger:        $this->auditLogger,
            clock:              $this->clock,
            irmService:         $this,
        );
        $scheduleService->advanceScheduleOnCampaignCompletion(
            campaignId:     $campaignId,
            completedAtUtc: $completedAtUtc,
            actorUserId:    $actorUserId,
            ipAddress:      $ipAddress,
            userAgent:      $userAgent,
        );
    }

    // =========================================================================
    // 6. Fachverantwortlichen-Selbstvergabe & Funktionstrennungs-Prüfung (F-133)
    // =========================================================================

    /**
     * Prüft fail-closed anhand von `system_settings`, ob die Selbstvergabe von Berechtigungen
     * durch Fachverantwortliche (mit zwingendem manuellem Auftrag an den Berechtigungsmanager)
     * zentral zugelassen ist (Standard: false, F-133).
     */
    public function isBusinessOwnerSelfGrantAllowed(): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT `setting_value`
                FROM `system_settings`
                WHERE `setting_key` = :key
                LIMIT 1
            ");
            if ($stmt === false) {
                return false;
            }
            $stmt->execute([
                ':key' => IrmCertificationScheduleService::SETTING_ALLOW_BUSINESS_OWNER_SELF_GRANT,
            ]);
            $val = $stmt->fetchColumn();
            return $val !== false && trim((string) $val) === '1';
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Ermittelt alle Benutzer-IDs, die als Fachverantwortliche (Business Owner) für ein CI gelten
     * (Stellenbesetzung über `business_owner_position_id`, direkte Person `business_owner_id` oder Fallback `owner_id`).
     *
     * @return list<int>
     */
    public function resolveBusinessOwnerUserIds(ConfigurationItem $ci): array
    {
        $ids = [];
        if ($ci->businessOwnerPositionId !== null && $ci->businessOwnerPositionId > 0) {
            try {
                foreach ($this->irmRepository->findUsersByPosition($ci->businessOwnerPositionId, onlyActive: true) as $holder) {
                    if ($holder->userId > 0) {
                        $ids[$holder->userId] = $holder->userId;
                    }
                }
            } catch (Throwable) {
                // Tolerant bei isolierten Tests
            }
        }
        if ($ci->businessOwnerId !== null && $ci->businessOwnerId > 0) {
            $ids[$ci->businessOwnerId] = $ci->businessOwnerId;
        }
        if ($ids === [] && $ci->ownerId !== null && $ci->ownerId > 0) {
            $ids[$ci->ownerId] = $ci->ownerId;
        }

        return array_values($ids);
    }

    public function isBusinessOwnerOfCi(ConfigurationItem $ci, int $userId): bool
    {
        return $userId > 0 && in_array($userId, $this->resolveBusinessOwnerUserIds($ci), true);
    }

    /**
     * Prüft, ob am CI ein aktiver, personenverschiedener Berechtigungsmanager (Access Manager)
     * hinterlegt ist (Funktionstrennung für Fachverantwortlichen-Selbstvergabe, F-133).
     *
     * @return array{configured: bool, distinct_user_id: ?int, is_same_as_actor: bool}
     */
    public function resolveAccessManagerStatusForSelfGrant(ConfigurationItem $ci, int $actorUserId): array
    {
        $candidateIds = [];
        if ($ci->accessManagerId !== null && $ci->accessManagerId > 0) {
            $candidateIds[$ci->accessManagerId] = $ci->accessManagerId;
        }
        if ($ci->accessManagerPositionId !== null && $ci->accessManagerPositionId > 0) {
            try {
                $holders = $this->irmRepository->findUsersByPosition($ci->accessManagerPositionId, onlyActive: true);
                foreach ($holders as $holder) {
                    if ($holder->isPrimary && $holder->userId > 0) {
                        $candidateIds[$holder->userId] = $holder->userId;
                    }
                }
                foreach ($holders as $holder) {
                    if (!$holder->isPrimary && $holder->userId > 0) {
                        $candidateIds[$holder->userId] = $holder->userId;
                    }
                }
            } catch (Throwable) {
                // Fail-closed
            }
        }

        $activeCandidates = [];
        foreach ($candidateIds as $uid) {
            try {
                $u = $this->userRepository->findById($uid);
                if ($u !== null && $u->isActive && !$u->isAnonymized) {
                    $activeCandidates[] = $u->id;
                }
            } catch (Throwable) {
                // Fail-closed: nicht auflösbarer Benutzer gilt nicht als aktiver Berechtigungsmanager
            }
        }

        if ($activeCandidates === []) {
            return [
                'configured'       => false,
                'distinct_user_id' => null,
                'is_same_as_actor' => false,
            ];
        }

        foreach ($activeCandidates as $uid) {
            if ($uid !== $actorUserId) {
                return [
                    'configured'       => true,
                    'distinct_user_id' => $uid,
                    'is_same_as_actor' => false,
                ];
            }
        }

        return [
            'configured'       => true,
            'distinct_user_id' => null,
            'is_same_as_actor' => true,
        ];
    }

    /**
     * Erzwingt sämtliche F-133-Schutzleitplanken für eine Fachverantwortlichen-Selbstvergabe
     * und liefert die Benutzer-ID des personenverschiedenen Berechtigungsmanagers.
     */
    private function assertBusinessOwnerSelfGrantAllowedAndResolveAccessManager(
        ConfigurationItem $ci,
        IrmEntitlement $entitlement,
        int $actorUserId,
        string $context,
    ): int {
        // 1. 4AP-ServiceAnker-Rollen & vertrauliche Service-Center sind strikt ausgeschlossen
        if ($this->isPrivilegedServiceAnkerEntitlement($entitlement)) {
            throw new AuthorizationException(
                Translator::trans('irm.self_grant.error_privileged_4ap_excluded'),
                403
            );
        }

        // 2. Zentrale Governance-Einstellung (Standard: false / Fail-Closed)
        if (!$this->isBusinessOwnerSelfGrantAllowed()) {
            $msgKey = $context === 'soll_provision'
                ? 'irm.self_grant.error_soll_provision_disabled'
                : 'irm.self_grant.error_disabled_by_policy';
            throw new AuthorizationException(Translator::trans($msgKey), 403);
        }

        // 3. Funktionstrennung (SoD): Zwingend aktiver, personenverschiedener Berechtigungsmanager am CI
        $amStatus = $this->resolveAccessManagerStatusForSelfGrant($ci, $actorUserId);
        if (!$amStatus['configured']) {
            throw new ValidationException(
                Translator::trans('irm.self_grant.error_no_access_manager', ['ci' => $ci->name])
            );
        }
        if ($amStatus['distinct_user_id'] === null) {
            throw new AuthorizationException(
                Translator::trans('irm.self_grant.error_same_access_manager', ['ci' => $ci->name]),
                403
            );
        }

        return $amStatus['distinct_user_id'];
    }
}
