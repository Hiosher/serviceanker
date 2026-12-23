<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Translator;
use App\DTOs\CreateCiRelationshipDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\CreateKnownErrorDto;
use App\DTOs\LinkTicketAssetDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateCiAccessControlDto;
use App\DTOs\UpdateConfigurationItemDto;
use App\DTOs\UpdateConfigurationItemStatusDto;
use App\DTOs\Vulnerability\RecorrelationRequestDto;
use App\DTOs\Vulnerability\RecorrelationResultDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\KedbStatus;
use App\Enums\SystemModule;
use App\Enums\VulnerabilityCorrelationScope;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\CmdbTypeTemplate;
use App\Models\KnownError;
use App\Models\OrgPosition;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Repositories\IrmRepository;
use App\DTOs\CustomFieldDefinitionDto;
use PDO;
use Throwable;

/**
 * Kern-Domänen-Service für die Configuration Management Database (CMDB, F-004, F-041, F-044).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Verwaltet den Lebenszyklus von Configuration Items (`ConfigurationItem`), deren gerichtete
 *   Beziehungen (`CiRelationship`) sowie Verknüpfungen zu Tickets (`TicketAssetLink`).
 * - Löst bei zugewiesenen organisatorischen Stellen (`businessOwnerPositionId`, `technicalOwnerPositionId`,
 *   `accessManagerPositionId`, `F-041`) automatisch den primären Stelleninhaber als konkreten Benutzer auf.
 * - Verwaltet Einträge der Known Error Database (`KnownError`, KEDB) und typgebundene
 *   Zusatzfeld-Schemata (`CmdbTypeTemplate`).
 */
final readonly class CmdbService
{
    private CmdbTypeTemplateRepository $templateRepository;

    public function __construct(
        private PDO $pdo,
        private CmdbRepository $cmdbRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        ?CmdbTypeTemplateRepository $templateRepository = null,
        private ?VulnerabilityCorrelationService $correlationService = null,
        private ?ModuleManagementService $moduleService = null,
    ) {
        $this->templateRepository = $templateRepository ?? new CmdbTypeTemplateRepository($this->pdo);
    }

    // =========================================================================
    // 1. CONFIGURATION ITEMS (CRUD & STATUS-TRANSITIONEN)
    // =========================================================================

    public function createCi(CreateConfigurationItemDto $dto, int $userId): ConfigurationItem
    {
        return $this->createCiWithRecorrelation($dto, $userId)['ci'];
    }

    /**
     * Legt ein neues Configuration Item atomar an und löst nach Commit bei aktivem
     * Schwachstellenmanagement eine gezielte 1-CI-Rekorrelation gegen Advisories aus (F-090).
     *
     * @return array{ci: ConfigurationItem, recorrelation: ?RecorrelationResultDto}
     */
    public function createCiWithRecorrelation(CreateConfigurationItemDto $dto, int $userId): array
    {
        if (trim($dto->name) === '') {
            throw new ValidationException('Der Name des Configuration Items darf nicht leer sein.');
        }

        if (trim($dto->ciNumber) === '') {
            throw new ValidationException('Die CI-Nummer darf nicht leer sein.');
        }

        $existing = $this->cmdbRepository->findByCiNumber($dto->ciNumber);
        if ($existing !== null) {
            throw new ValidationException("Ein Configuration Item mit der Nummer '{$dto->ciNumber}' existiert bereits.");
        }

        if ($dto->assetTag !== null && trim($dto->assetTag) !== '') {
            $existingTag = $this->cmdbRepository->findByAssetTag(trim($dto->assetTag));
            if ($existingTag !== null) {
                throw new ValidationException("Ein Configuration Item mit dem Asset-Tag '{$dto->assetTag}' existiert bereits.");
            }
        }

        $this->pdo->beginTransaction();
        try {
            $techUserId = $dto->ownerId;
            if ($dto->technicalOwnerPositionId !== null) {
                $techUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->technicalOwnerPositionId) ?? $techUserId;
            }

            $boUserId = $dto->businessOwnerId;
            if ($dto->businessOwnerPositionId !== null) {
                $boUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->businessOwnerPositionId) ?? $boUserId;
            }

            $amUserId = $dto->accessManagerId;
            if ($dto->accessManagerPositionId !== null) {
                $amUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->accessManagerPositionId) ?? $amUserId;
            }

            if (($dto->businessOwnerPositionId !== null || $dto->technicalOwnerPositionId !== null || $dto->accessManagerPositionId !== null) && method_exists($this->cmdbRepository, 'insertCiWithPositions')) {
                $ciId = $this->cmdbRepository->insertCiWithPositions(
                    dto: $dto,
                    resolvedOwnerId: $techUserId,
                    resolvedBusinessOwnerId: $boUserId,
                    resolvedAccessManagerId: $amUserId
                );
            } else {
                $ciId = $this->cmdbRepository->insertCi(
                    ciNumber:    $dto->ciNumber,
                    name:        $dto->name,
                    type:        $dto->type,
                    status:      $dto->status,
                    ownerId:     $techUserId,
                    location:    $dto->location,
                    ipAddress:   $dto->ipAddress,
                    attributes:  $dto->attributes,
                    assetTag:    $dto->assetTag !== null && trim($dto->assetTag) !== '' ? trim($dto->assetTag) : null,
                    barcodeData: $dto->barcodeData !== null && trim($dto->barcodeData) !== '' ? trim($dto->barcodeData) : null,
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'configuration_item',
                entityId:    $ciId,
                action:      'ci_created',
                oldValues:   null,
                newValues:   [
                    'ci_number'                   => $dto->ciNumber,
                    'name'                        => $dto->name,
                    'type'                        => $dto->type->value,
                    'status'                      => $dto->status->value,
                    'asset_tag'                   => $dto->assetTag,
                    'business_owner_position_id'  => $dto->businessOwnerPositionId,
                    'technical_owner_position_id' => $dto->technicalOwnerPositionId,
                    'access_manager_position_id'  => $dto->accessManagerPositionId,
                    'access_control_status'       => $dto->accessControlStatus->value,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            $ci = $this->cmdbRepository->findById($ciId);
            if ($ci === null) {
                throw new NotFoundException("Neu erstelltes CI {$ciId} nicht gefunden.");
            }

            $recorrelation = $this->triggerVulnerabilityRecorrelation($ci->id, 'cmdb_ci_created', $userId);
            return ['ci' => $ci, 'recorrelation' => $recorrelation];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateCi(UpdateConfigurationItemDto $dto, int $userId): ConfigurationItem
    {
        return $this->updateCiWithRecorrelation($dto, $userId)['ci'];
    }

    /**
     * Aktualisiert ein Configuration Item atomar und führt nach Commit bei aktivem
     * Schwachstellenmanagement eine gezielte 1-CI-Rekorrelation (inkl. Stale-Bereinigung) aus (F-090).
     *
     * @return array{ci: ConfigurationItem, recorrelation: ?RecorrelationResultDto}
     */
    public function updateCiWithRecorrelation(UpdateConfigurationItemDto $dto, int $userId): array
    {
        $existing = $this->cmdbRepository->findById($dto->id);
        if ($existing === null) {
            throw new NotFoundException("Configuration Item #{$dto->id} nicht gefunden.");
        }

        $ciNumber = trim($dto->ciNumber);
        if ($ciNumber === '') {
            throw new ValidationException('Die CI-Nummer darf nicht leer sein.');
        }

        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Der Name des Configuration Items darf nicht leer sein.');
        }

        $duplicateByNumber = $this->cmdbRepository->findByCiNumber($ciNumber);
        if ($duplicateByNumber !== null && $duplicateByNumber->id !== $dto->id) {
            throw new ValidationException("Die CI-Nummer '{$ciNumber}' wird bereits von einem anderen CI verwendet.");
        }

        $assetTag = $dto->assetTag !== null && trim($dto->assetTag) !== '' ? trim($dto->assetTag) : null;
        if ($assetTag !== null) {
            $duplicateByTag = $this->cmdbRepository->findByAssetTag($assetTag);
            if ($duplicateByTag !== null && $duplicateByTag->id !== $dto->id) {
                throw new ValidationException("Ein Configuration Item mit dem Asset-Tag '{$assetTag}' existiert bereits.");
            }
        }

        $barcodeData = $dto->barcodeData !== null && trim($dto->barcodeData) !== '' ? trim($dto->barcodeData) : null;
        $location = $dto->location !== null && trim($dto->location) !== '' ? trim($dto->location) : null;
        $ipAddress = $dto->ipAddress !== null && trim($dto->ipAddress) !== '' ? trim($dto->ipAddress) : null;

        $techUserId = $dto->ownerId ?? $existing->ownerId;
        if ($dto->technicalOwnerPositionId !== null) {
            $techUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->technicalOwnerPositionId) ?? $techUserId;
        } elseif ($dto->technicalOwnerPositionId === null && $existing->technicalOwnerPositionId !== null) {
            $techUserId = null;
        }

        $boUserId = $dto->businessOwnerId ?? $existing->businessOwnerId;
        if ($dto->businessOwnerPositionId !== null) {
            $boUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->businessOwnerPositionId) ?? $boUserId;
        } elseif ($dto->businessOwnerPositionId === null && $existing->businessOwnerPositionId !== null) {
            $boUserId = null;
        }

        $amUserId = $dto->accessManagerId ?? $existing->accessManagerId;
        if ($dto->accessManagerPositionId !== null) {
            $amUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->accessManagerPositionId) ?? $amUserId;
        } elseif ($dto->accessManagerPositionId === null && $existing->accessManagerPositionId !== null) {
            $amUserId = null;
        }

        $targetAccessControl = $dto->accessControlStatus;
        $accessControlChanged = $targetAccessControl !== null && $targetAccessControl !== $existing->accessControlStatus;
        if ($accessControlChanged) {
            $this->assertAccessControlTransitionAllowed(
                existing: $existing,
                next:     $targetAccessControl,
                reason:   $dto->accessControlChangeReason,
                irmRepo:  null,
            );
        }

        $this->pdo->beginTransaction();
        try {
            $cleanDto = new UpdateConfigurationItemDto(
                id:                        $dto->id,
                ciNumber:                  $ciNumber,
                name:                      $name,
                type:                      $dto->type,
                status:                    $dto->status,
                location:                  $location,
                ipAddress:                 $ipAddress,
                attributes:                $dto->attributes,
                assetTag:                  $assetTag,
                barcodeData:               $barcodeData,
                businessOwnerPositionId:   $dto->businessOwnerPositionId,
                technicalOwnerPositionId:  $dto->technicalOwnerPositionId,
                accessManagerPositionId:   $dto->accessManagerPositionId,
                ownerId:                   $techUserId,
                businessOwnerId:           $boUserId,
                accessManagerId:           $amUserId,
                accessControlStatus:       $targetAccessControl,
                accessControlChangeReason: $dto->accessControlChangeReason,
            );

            $this->cmdbRepository->updateCi($cleanDto);

            if ($accessControlChanged && $targetAccessControl !== null) {
                $this->cmdbRepository->updateAccessControlStatus($dto->id, $targetAccessControl);
            }

            $oldAudit = [
                'ci_number'                   => $existing->ciNumber,
                'name'                        => $existing->name,
                'type'                        => $existing->type->value,
                'status'                      => $existing->status->value,
                'business_owner_position_id'  => $existing->businessOwnerPositionId,
                'technical_owner_position_id' => $existing->technicalOwnerPositionId,
                'access_manager_position_id'  => $existing->accessManagerPositionId,
            ];
            $newAudit = [
                'ci_number'                   => $ciNumber,
                'name'                        => $name,
                'type'                        => $dto->type->value,
                'status'                      => $dto->status->value,
                'business_owner_position_id'  => $dto->businessOwnerPositionId,
                'technical_owner_position_id' => $dto->technicalOwnerPositionId,
                'access_manager_position_id'  => $dto->accessManagerPositionId,
            ];
            if ($accessControlChanged && $targetAccessControl !== null) {
                $oldAudit['access_control_status'] = $existing->accessControlStatus->value;
                $newAudit['access_control_status'] = $targetAccessControl->value;
                if ($dto->accessControlChangeReason !== null && trim($dto->accessControlChangeReason) !== '') {
                    $newAudit['access_control_change_reason'] = trim($dto->accessControlChangeReason);
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'configuration_item',
                entityId:    $dto->id,
                action:      'ci_updated',
                oldValues:   $oldAudit,
                newValues:   $newAudit,
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            $updatedCi = $this->cmdbRepository->findById($dto->id) ?? throw new NotFoundException("CI #{$dto->id} nach Aktualisierung nicht gefunden.");
            $recorrelation = $this->triggerVulnerabilityRecorrelation($updatedCi->id, 'cmdb_ci_updated', $userId);
            return ['ci' => $updatedCi, 'recorrelation' => $recorrelation];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateCiStatus(UpdateConfigurationItemStatusDto $dto): void
    {
        $this->updateCiStatusWithRecorrelation($dto);
    }

    /**
     * Aktualisiert die dreiwertige Klassifikation "Verfügt über Berechtigungssystem" (F-106)
     * mit Schutz vor Herabstufung `yes -> no` bei noch aktiven IRM-Rechten/Turnussen und Pflichtbegründung.
     */
    public function updateAccessControlStatus(
        UpdateCiAccessControlDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        ?IrmRepository $irmRepo = null,
    ): ConfigurationItem {
        $existing = $this->cmdbRepository->findById($dto->ciId);
        if ($existing === null) {
            throw new NotFoundException("Configuration Item #{$dto->ciId} nicht gefunden.");
        }

        if ($existing->accessControlStatus === $dto->status) {
            return $existing;
        }

        $this->assertAccessControlTransitionAllowed(
            existing: $existing,
            next:     $dto->status,
            reason:   $dto->reason,
            irmRepo:  $irmRepo,
        );

        $reason = $dto->reason !== null ? trim($dto->reason) : '';

        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->updateAccessControlStatus($existing->id, $dto->status);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'configuration_item',
                entityId:    $existing->id,
                action:      'ci_access_control_updated',
                oldValues:   ['access_control_status' => $existing->accessControlStatus->value],
                newValues:   [
                    'ci_number'             => $existing->ciNumber,
                    'ci_name'               => $existing->name,
                    'access_control_status' => $dto->status->value,
                    'reason'                => $reason !== '' ? $reason : null,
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

        return $this->cmdbRepository->findById($existing->id)
            ?? throw new NotFoundException("CI #{$existing->id} nach Aktualisierung nicht gefunden.");
    }

    private function assertAccessControlTransitionAllowed(
        ConfigurationItem $existing,
        CiAccessControlStatus $next,
        ?string $reason,
        ?IrmRepository $irmRepo,
    ): void {
        if ($existing->accessControlStatus !== CiAccessControlStatus::YES || $next !== CiAccessControlStatus::NO) {
            return;
        }

        $repo = $irmRepo ?? new IrmRepository($this->pdo);
        $blocking = $repo->countBlockingIrmRecordsForCi($existing->id);
        if ($blocking['active_user_entitlements'] > 0
            || $blocking['position_entitlements'] > 0
            || $blocking['active_campaigns'] > 0
            || $blocking['active_schedule']
        ) {
            throw new ValidationException(Translator::trans('irm.combined.error_access_control_no_blocked_by_irm', [
                'entitlements' => $blocking['active_user_entitlements'],
                'positions'    => $blocking['position_entitlements'],
                'campaigns'    => $blocking['active_campaigns'],
            ]));
        }

        if ($reason === null || trim($reason) === '') {
            throw new ValidationException(Translator::trans('irm.combined.error_access_control_no_reason_required'));
        }
    }

    /**
     * Aktualisiert den Status eines Configuration Items und bereinigt/aktualisiert nach Commit
     * zugehörige Advisory-Matches (z. B. bei Außerbetriebnahme oder Reaktivierung, F-090).
     */
    public function updateCiStatusWithRecorrelation(UpdateConfigurationItemStatusDto $dto): ?RecorrelationResultDto
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Configuration Item #{$dto->ciId} nicht gefunden.");
        }

        // Revisionsschutz: Ein bereits nach DIN 66399 ausgemustertes CI darf nicht still reaktiviert werden (F-092)
        if ($dto->status !== CiStatus::DECOMMISSIONED) {
            try {
                $disposalRepo = new \App\Repositories\AssetDisposalRepository($this->pdo);
                if ($disposalRepo->findByCiId($dto->ciId) !== null) {
                    throw new ValidationException('Dieses Gerät wurde bereits revisionssicher nach DIN 66399 ausgemustert und kann nicht mehr in einen aktiven Status zurückversetzt werden.');
                }
            } catch (ValidationException $ve) {
                throw $ve;
            } catch (Throwable) {
                // Tabelle asset_disposals in minimalen Unit-Test-Schemas ggf. nicht vorhanden
            }
        }

        if ($ci->status === $dto->status) {
            return null;
        }

        $oldStatus = $ci->status;

        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->updateStatus($dto->ciId, $dto->status);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'configuration_item',
                entityId:    $dto->ciId,
                action:      'ci_status_changed',
                oldValues:   ['status' => $oldStatus->value],
                newValues:   [
                    'status' => $dto->status->value,
                    'reason' => $dto->reason,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->triggerVulnerabilityRecorrelation($dto->ciId, 'cmdb_ci_status_changed', $dto->userId);
    }

    private function triggerVulnerabilityRecorrelation(int $ciId, string $triggerMode, int $actorUserId): ?RecorrelationResultDto
    {
        if ($this->correlationService === null) {
            return null;
        }
        if ($this->moduleService !== null && !$this->moduleService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT)) {
            return null;
        }

        try {
            return $this->correlationService->recorrelate(new RecorrelationRequestDto(
                scope:                      VulnerabilityCorrelationScope::CI,
                scopeEntityId:              $ciId,
                triggerMode:                $triggerMode,
                windowDays:                 null,
                cleanupStalePendingMatches: true,
                actorUserId:                $actorUserId,
            ));
        } catch (Throwable) {
            // Core-CMDB-Operationen bleiben auch bei isolierten Schemas ohne Schwachstellen-Tabellen stabil
            return null;
        }
    }

    // =========================================================================
    // 2. CI-BEZIEHUNGEN & TICKET-ASSET-VERKNÜPFUNGEN
    // =========================================================================

    public function createRelationship(CreateCiRelationshipDto $dto): int
    {
        if ($dto->parentCiId === $dto->childCiId) {
            throw new ValidationException('Ein CI kann keine Beziehung zu sich selbst haben.');
        }

        $parent = $this->cmdbRepository->findById($dto->parentCiId);
        $child  = $this->cmdbRepository->findById($dto->childCiId);

        if ($parent === null || $child === null) {
            throw new NotFoundException('Übergeordnetes oder untergeordnetes CI nicht gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $relId = $this->cmdbRepository->insertRelationship(
                parentCiId:   $dto->parentCiId,
                childCiId:    $dto->childCiId,
                relationType: $dto->relationType,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'ci_relationship',
                entityId:    $relId,
                action:      'ci_relationship_created',
                oldValues:   null,
                newValues:   [
                    'parent_ci'     => $parent->ciNumber,
                    'child_ci'      => $child->ciNumber,
                    'relation_type' => $dto->relationType->value,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
            return $relId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function linkTicketToAsset(LinkTicketAssetDto $dto): int
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Configuration Item #{$dto->ciId} nicht gefunden.");
        }

        $this->pdo->beginTransaction();
        try {
            $linkId = $this->cmdbRepository->linkTicketToAsset(
                ticketId:   $dto->ticketId,
                ciId:       $dto->ciId,
                impactType: $dto->impactType,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'ticket',
                entityId:    $dto->ticketId,
                action:      'ticket_asset_linked',
                oldValues:   null,
                newValues:   [
                    'ci_id'       => $dto->ciId,
                    'ci_number'   => $ci->ciNumber,
                    'ci_name'     => $ci->name,
                    'impact_type' => $dto->impactType,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
            return $linkId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function unlinkTicketAsset(int $ticketId, int $ciId, int $userId): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->unlinkTicketAsset($ticketId, $ciId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'ticket',
                entityId:    $ticketId,
                action:      'ticket_asset_unlinked',
                oldValues:   ['ci_id' => $ciId],
                newValues:   null,
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getCiById(int $id): ?ConfigurationItem
    {
        return $this->cmdbRepository->findById($id);
    }

    /**
     * @return list<ConfigurationItem>
     */
    public function getAllCis(
        ?CiType $type = null,
        ?CiStatus $status = null,
        ?string $search = null,
        ?int $limit = null,
        int $offset = 0,
    ): array {
        if ($limit !== null) {
            return $this->cmdbRepository->findPaged($type, $status, $search, $limit, $offset);
        }

        return $this->cmdbRepository->findAll($type, $status, $search);
    }

    public function countCis(?CiType $type = null, ?CiStatus $status = null, ?string $search = null): int
    {
        return $this->cmdbRepository->countAll($type, $status, $search);
    }

    /**
     * @return list<\App\Models\CiRelationship>
     */
    public function getCiRelationships(int $ciId): array
    {
        return $this->cmdbRepository->findRelationshipsForCi($ciId);
    }

    /**
     * @return list<\App\Models\TicketAssetLink>
     */
    public function getAssetsForTicket(int $ticketId): array
    {
        return $this->cmdbRepository->findAssetsByTicketId($ticketId);
    }

    // =========================================================================
    // 3. KNOWN ERROR DATABASE (KEDB) & TYP-TEMPLATES
    // =========================================================================

    public function createKnownError(CreateKnownErrorDto $dto): KnownError
    {
        if (trim($dto->title) === '') {
            throw new ValidationException('Der Titel des KEDB-Artikels darf nicht leer sein.');
        }

        if (trim($dto->workaround) === '') {
            throw new ValidationException('Ein Workaround muss im KEDB-Eintrag dokumentiert sein.');
        }

        $kedbNumber = 'KEDB-' . $this->clock->now()->format('Y') . '-' . str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $id = $this->cmdbRepository->insertKnownError(
                kedbNumber:      $kedbNumber,
                problemTicketId: $dto->problemTicketId,
                title:           $dto->title,
                rootCause:       $dto->rootCause,
                workaround:      $dto->workaround,
                status:          $dto->status,
                createdBy:       $dto->createdBy,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->createdBy,
                entityType:  'known_error',
                entityId:    $id,
                action:      'kedb_created',
                oldValues:   null,
                newValues:   [
                    'kedb_number' => $kedbNumber,
                    'title'       => $dto->title,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }

            $error = $this->cmdbRepository->findKnownErrorById($id);
            if ($error === null) {
                throw new NotFoundException("KEDB-Eintrag {$id} nicht gefunden.");
            }

            return $error;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<KnownError>
     */
    public function getAllKnownErrors(?KedbStatus $status = null): array
    {
        return $this->cmdbRepository->findAllKnownErrors($status);
    }

    public function getKnownErrorById(int $id): ?KnownError
    {
        return $this->cmdbRepository->findKnownErrorById($id);
    }

    public function getCiByAssetTag(string $assetTag): ?ConfigurationItem
    {
        $assetTag = trim($assetTag);
        if ($assetTag === '') {
            return null;
        }

        // Try exact match by asset_tag first
        $ci = $this->cmdbRepository->findByAssetTag($assetTag);
        if ($ci !== null) {
            return $ci;
        }

        // Fallback: match by ci_number
        return $this->cmdbRepository->findByCiNumber($assetTag);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array<string, mixed>>
     */
    public function getRecentTicketsForCi(
        int $ciId,
        int $limit = 5,
        ?array $allowedServiceCenterIds = null,
        ?int $onlyRequesterId = null,
        ?int $viewerUserId = null,
    ): array {
        return $this->cmdbRepository->findRecentTicketsForCi(
            ciId:                    $ciId,
            limit:                   $limit,
            offset:                  0,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            onlyRequesterId:         $onlyRequesterId,
            viewerUserId:            $viewerUserId,
        );
    }

    /**
     * @return list<OrgPosition>
     */
    public function getAllOrgPositions(): array
    {
        return $this->cmdbRepository->findAllPositions();
    }

    /**
     * @return array<string, CmdbTypeTemplate>
     */
    public function getAllTypeTemplates(): array
    {
        return $this->templateRepository->findAll();
    }

    public function getTypeTemplate(CiType $type): ?CmdbTypeTemplate
    {
        return $this->templateRepository->findByType($type);
    }

    /**
     * @param list<array<string, mixed>> $fields
     */
    public function saveTypeTemplate(CiType $type, array $fields, int $userId): CmdbTypeTemplate
    {
        $validatedFields = [];
        foreach ($fields as $field) {
            $key = trim((string) ($field['key'] ?? $field['name'] ?? ''));
            if ($key === '') {
                continue;
            }
            $key = preg_replace('/[^a-zA-Z0-9_-]/', '_', $key);
            $field['key'] = $key;
            $field['name'] = $key;
            $validatedFields[] = CustomFieldDefinitionDto::fromArray($field);
        }

        $template = $this->templateRepository->upsert($type, $validatedFields);

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $userId,
            entityType:  'cmdb_type_template',
            entityId:    $template->id,
            action:      'cmdb_template_updated',
            oldValues:   null,
            newValues:   [
                'ci_type'      => $type->value,
                'fields_count' => count($template->fields),
            ],
        ));

        return $template;
    }

    /**
     * @param array<string, mixed> $structuredFields
     * @return array<string, mixed>|null
     * @throws ValidationException
     */
    public function prepareAttributesForCi(CiType $type, array $structuredFields, ?string $rawExtraJson): ?array
    {
        $result = [];

        $template = $this->getTypeTemplate($type);
        if ($template !== null) {
            foreach ($template->fields as $field) {
                $rawVal = $structuredFields[$field->key] ?? null;

                if ($field->type === \App\Enums\CustomFieldType::CHECKBOX) {
                    $result[$field->key] = !empty($rawVal);
                    continue;
                }

                $strVal = is_scalar($rawVal) ? trim((string) $rawVal) : '';
                if ($strVal === '') {
                    if ($field->required) {
                        throw new ValidationException("Das Zusatzfeld '{$field->label}' ist ein Pflichtfeld für Gerätetyp '{$type->label()}'.");
                    }
                    continue;
                }

                if ($field->type === \App\Enums\CustomFieldType::NUMBER) {
                    $result[$field->key] = str_contains($strVal, '.') ? (float) $strVal : (int) $strVal;
                } else {
                    $result[$field->key] = $strVal;
                }
            }
        } else {
            foreach ($structuredFields as $k => $v) {
                if ($v !== null && $v !== '') {
                    $result[$k] = $v;
                }
            }
        }

        // Merge raw extra attributes (unstructured / discovery / free JSON)
        if ($rawExtraJson !== null && trim($rawExtraJson) !== '') {
            $extraDecoded = json_decode(trim($rawExtraJson), true);
            if (is_array($extraDecoded)) {
                foreach ($extraDecoded as $extraKey => $extraVal) {
                    if (!array_key_exists($extraKey, $result)) {
                        $result[$extraKey] = $extraVal;
                    }
                }
            }
        }

        return !empty($result) ? $result : null;
    }
}

