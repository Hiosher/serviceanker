<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateCiRelationshipDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\CreateKnownErrorDto;
use App\DTOs\LinkTicketAssetDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateConfigurationItemDto;
use App\DTOs\UpdateConfigurationItemStatusDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\KedbStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\KnownError;
use App\Models\OrgPosition;
use App\Repositories\CmdbRepository;
use PDO;
use Throwable;

final readonly class CmdbService
{
    public function __construct(
        private PDO $pdo,
        private CmdbRepository $cmdbRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
    ) {}

    public function createCi(CreateConfigurationItemDto $dto, int $userId): ConfigurationItem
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
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            $ci = $this->cmdbRepository->findById($ciId);
            if ($ci === null) {
                throw new NotFoundException("Neu erstelltes CI {$ciId} nicht gefunden.");
            }

            return $ci;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateCi(UpdateConfigurationItemDto $dto, int $userId): ConfigurationItem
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
            );

            $this->cmdbRepository->updateCi($cleanDto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'configuration_item',
                entityId:    $dto->id,
                action:      'ci_updated',
                oldValues:   [
                    'ci_number'                   => $existing->ciNumber,
                    'name'                        => $existing->name,
                    'type'                        => $existing->type->value,
                    'status'                      => $existing->status->value,
                    'business_owner_position_id'  => $existing->businessOwnerPositionId,
                    'technical_owner_position_id' => $existing->technicalOwnerPositionId,
                    'access_manager_position_id'  => $existing->accessManagerPositionId,
                ],
                newValues:   [
                    'ci_number'                   => $ciNumber,
                    'name'                        => $name,
                    'type'                        => $dto->type->value,
                    'status'                      => $dto->status->value,
                    'business_owner_position_id'  => $dto->businessOwnerPositionId,
                    'technical_owner_position_id' => $dto->technicalOwnerPositionId,
                    'access_manager_position_id'  => $dto->accessManagerPositionId,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            return $this->cmdbRepository->findById($dto->id) ?? throw new NotFoundException("CI #{$dto->id} nach Aktualisierung nicht gefunden.");
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateCiStatus(UpdateConfigurationItemStatusDto $dto): void
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Configuration Item #{$dto->ciId} nicht gefunden.");
        }

        if ($ci->status === $dto->status) {
            return;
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
    }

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
    public function getAllCis(?CiType $type = null, ?CiStatus $status = null, ?string $search = null): array
    {
        return $this->cmdbRepository->findAll($type, $status, $search);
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

    public function createKnownError(CreateKnownErrorDto $dto): KnownError
    {
        if (trim($dto->title) === '') {
            throw new ValidationException('Der Titel des KEDB-Artikels darf nicht leer sein.');
        }

        if (trim($dto->workaround) === '') {
            throw new ValidationException('Ein Workaround muss im KEDB-Eintrag dokumentiert sein.');
        }

        $kedbNumber = 'KEDB-' . $this->clock->now()->format('Y') . '-' . str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);

        $this->pdo->beginTransaction();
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

            $this->pdo->commit();

            $error = $this->cmdbRepository->findKnownErrorById($id);
            if ($error === null) {
                throw new NotFoundException("KEDB-Eintrag {$id} nicht gefunden.");
            }

            return $error;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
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
     * @return list<array<string, mixed>>
     */
    public function getRecentTicketsForCi(int $ciId, int $limit = 5): array
    {
        return $this->cmdbRepository->findRecentTicketsForCi($ciId, $limit);
    }

    /**
     * @return list<OrgPosition>
     */
    public function getAllOrgPositions(): array
    {
        return $this->cmdbRepository->findAllPositions();
    }
}

