<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateCiRelationshipDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\CreateKnownErrorDto;
use App\DTOs\LinkTicketAssetDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateConfigurationItemStatusDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\KedbStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\KnownError;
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
            $ciId = $this->cmdbRepository->insertCi(
                ciNumber:    $dto->ciNumber,
                name:        $dto->name,
                type:        $dto->type,
                status:      $dto->status,
                ownerId:     $dto->ownerId,
                location:    $dto->location,
                ipAddress:   $dto->ipAddress,
                attributes:  $dto->attributes,
                assetTag:    $dto->assetTag !== null && trim($dto->assetTag) !== '' ? trim($dto->assetTag) : null,
                barcodeData: $dto->barcodeData !== null && trim($dto->barcodeData) !== '' ? trim($dto->barcodeData) : null,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'configuration_item',
                entityId:    $ciId,
                action:      'ci_created',
                oldValues:   null,
                newValues:   [
                    'ci_number' => $dto->ciNumber,
                    'name'      => $dto->name,
                    'type'      => $dto->type->value,
                    'status'    => $dto->status->value,
                    'asset_tag' => $dto->assetTag,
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
}

