<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCustomGroupDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CustomGroup;
use App\Repositories\CustomGroupRepository;
use PDO;
use Throwable;

/**
 * Service für die Verwaltung von benutzerdefinierten Gruppen und deren Mitgliedern.
 * Architekturregel 3 & 5: Geschäftslogik, Transaktionshoheit und Revisionssicherheit (Audit-Trail).
 */
final readonly class CustomGroupService
{
    public function __construct(
        private PDO $pdo,
        private CustomGroupRepository $customGroupRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<CustomGroup>
     */
    public function listAllGroups(bool $onlyActive = false): array
    {
        return $this->customGroupRepository->findAll($onlyActive);
    }

    public function getGroupById(int $id): CustomGroup
    {
        $group = $this->customGroupRepository->findById($id);
        if ($group === null) {
            throw new NotFoundException("Benutzerdefinierte Gruppe #{$id} wurde nicht gefunden.");
        }

        return $group;
    }

    public function getGroupBySlug(string $slug): ?CustomGroup
    {
        return $this->customGroupRepository->findBySlug($slug);
    }

    public function createGroup(
        SaveCustomGroupDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): CustomGroup {
        $this->validateSaveDto($dto, isCreate: true);

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $groupId = $this->customGroupRepository->insert($dto, $now);

            if (!empty($dto->memberUserIds)) {
                $this->customGroupRepository->syncMembers($groupId, $dto->memberUserIds);
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'custom_group',
                entityId:    $groupId,
                action:      'custom_group_created',
                oldValues:   null,
                newValues:   [
                    'name'            => $dto->name,
                    'slug'            => $dto->slug,
                    'description'     => $dto->description,
                    'is_active'       => $dto->isActive,
                    'member_user_ids' => $dto->memberUserIds,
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

        return $this->getGroupById($groupId);
    }

    public function updateGroup(
        SaveCustomGroupDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): CustomGroup {
        if ($dto->id === null || $dto->id <= 0) {
            throw new ValidationException('Ungültige Gruppen-ID.');
        }

        $existing = $this->getGroupById($dto->id);
        $this->validateSaveDto($dto, isCreate: false);

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->customGroupRepository->update($dto, $now);

            // Mitglieder immer synchronisieren, damit auch das vollständige Leeren einer Gruppe wirksam wird (F-080)
            $this->customGroupRepository->syncMembers($dto->id, $dto->memberUserIds);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'custom_group',
                entityId:    $dto->id,
                action:      'custom_group_updated',
                oldValues:   [
                    'name'            => $existing->name,
                    'slug'            => $existing->slug,
                    'description'     => $existing->description,
                    'is_active'       => $existing->isActive,
                    'member_user_ids' => $existing->memberUserIds,
                ],
                newValues:   [
                    'name'            => $dto->name,
                    'slug'            => $dto->slug,
                    'description'     => $dto->description,
                    'is_active'       => $dto->isActive,
                    'member_user_ids' => array_values(array_unique(array_map('intval', $dto->memberUserIds))),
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

        return $this->getGroupById($dto->id);
    }

    public function deleteGroup(
        int $id,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $existing = $this->getGroupById($id);

        $this->pdo->beginTransaction();
        try {
            $this->customGroupRepository->delete($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'custom_group',
                entityId:    $id,
                action:      'custom_group_deleted',
                oldValues:   [
                    'name' => $existing->name,
                    'slug' => $existing->slug,
                ],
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

    /**
     * @param list<int> $userIds
     */
    public function syncMembers(
        int $groupId,
        array $userIds,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $group = $this->getGroupById($groupId);
        $oldUserIds = $this->customGroupRepository->findMemberUserIds($groupId);

        $this->pdo->beginTransaction();
        try {
            $this->customGroupRepository->syncMembers($groupId, $userIds);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'custom_group',
                entityId:    $groupId,
                action:      'custom_group_members_synced',
                oldValues:   [
                    'group_name' => $group->name,
                    'user_ids'   => $oldUserIds,
                ],
                newValues:   [
                    'group_name' => $group->name,
                    'user_ids'   => array_values(array_unique(array_map('intval', $userIds))),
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

    private function validateSaveDto(SaveCustomGroupDto $dto, bool $isCreate): void
    {
        $errors = [];

        $name = trim($dto->name);
        if (strlen($name) < 2 || strlen($name) > 100) {
            $errors['name'] = 'Der Gruppenname muss zwischen 2 und 100 Zeichen lang sein.';
        }

        $slug = trim(strtolower($dto->slug));
        if (!preg_match('/^[a-z0-9_-]{2,50}$/', $slug)) {
            $errors['slug'] = 'Der technische Schlüssel (Slug) darf nur Kleinbuchstaben, Ziffern, Bindestriche und Unterstriche enthalten (2 bis 50 Zeichen).';
        } else {
            $existing = $this->customGroupRepository->findBySlug($slug);
            if ($existing !== null && ($isCreate || $existing->id !== $dto->id)) {
                $errors['slug'] = "Eine Gruppe mit dem Schlüssel '{$slug}' existiert bereits.";
            }
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }
    }
}
