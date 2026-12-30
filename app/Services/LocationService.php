<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\CreateLocationDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateLocationDto;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Location;
use App\Repositories\AuditLogRepository;
use App\Repositories\LocationRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für die hierarchische Standortverwaltung (Standort -> Gebäude -> Etage -> Raum, F-126).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Erzwingt die zulässige Eltern-Kind-Hierarchie (`LocationType::allowedParentTypes()`), Zyklusfreiheit
 *   beim Umhängen (`parent_id`) und case-insensitive Namenseindeutigkeit je Geschwisterebene.
 * - Synchronisiert bei Umbenennung oder Verschiebung eines Standorts den formatierten Klartextpfad
 *   (`configuration_items.location`) aller verknüpften CIs im gesamten Teilbaum atomar.
 * - Schützt aktiv referenzierte Standorte (Unterstandorte, CIs, Benutzer) vor Löschung (Architekturregel 5).
 */
class LocationService
{
    private LocationRepository $locationRepository;
    private AuditLogRepository $auditLogRepository;
    private ClockInterface $clock;

    public function __construct(
        private PDO $pdo,
        ?LocationRepository $locationRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ClockInterface $clock = null,
    ) {
        $this->locationRepository = $locationRepository ?? new LocationRepository($this->pdo);
        $this->auditLogRepository = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->clock              = $clock ?? new SystemClock();
    }

    /**
     * @return list<Location>
     */
    public function listTree(bool $onlyActive = false, bool $includeUsageCounts = false): array
    {
        return $this->locationRepository->findAllTree($onlyActive, $includeUsageCounts);
    }

    public function getById(int $id): ?Location
    {
        return $this->locationRepository->findById($id);
    }

    /**
     * Liefert die ID des angegebenen Standorts sowie aller direkten und indirekten Nachkommen
     * (z. B. für hierarchische CMDB-Filterung nach Gebäude/Etage).
     *
     * @return list<int>
     */
    public function getSubtreeIds(int $locationId): array
    {
        return $this->locationRepository->findSubtreeIds($locationId);
    }

    /**
     * Validiert einen Standort für eine neue Zuweisung (CI oder Benutzer) und gibt das Modell zurück.
     * Deaktivierte Standorte werden fail-closed abgewiesen.
     */
    public function assertActiveLocation(int $locationId): Location
    {
        $location = $this->locationRepository->findById($locationId);
        if ($location === null) {
            throw new ValidationException(Translator::trans('locations.errors.not_found'), [
                'location_id' => Translator::trans('locations.errors.not_found'),
            ]);
        }

        // Prüfen, ob Knoten selbst sowie alle Vorfahren aktiv sind
        $activeIds = [];
        foreach ($this->locationRepository->findAllTree(onlyActive: true, includeUsageCounts: false) as $activeLoc) {
            $activeIds[$activeLoc->id] = true;
        }
        if (!$location->isActive || !isset($activeIds[$location->id])) {
            throw new ValidationException(Translator::trans('locations.errors.inactive'), [
                'location_id' => Translator::trans('locations.errors.inactive'),
            ]);
        }

        return $location;
    }

    public function createLocation(CreateLocationDto $dto): Location
    {
        $name = trim($dto->name);
        $code = $dto->code !== null && trim($dto->code) !== '' ? trim($dto->code) : null;
        $description = $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null;
        $parentId = $dto->parentId !== null && $dto->parentId > 0 ? $dto->parentId : null;
        $sortOrder = max(0, min(99999, $dto->sortOrder));

        $this->validateFields($name, $code, $description);
        $this->validateParentAndHierarchy($dto->type, $parentId, null);

        if ($this->locationRepository->existsSiblingWithName($parentId, $name, null)) {
            throw new ValidationException(Translator::trans('locations.errors.duplicate_name'), [
                'name' => Translator::trans('locations.errors.duplicate_name'),
            ]);
        }

        $nowUtc = $this->clock->now();
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $id = $this->locationRepository->insert(
                parentId:    $parentId,
                type:        $dto->type,
                name:        $name,
                code:        $code,
                description: $description,
                sortOrder:   $sortOrder,
                isActive:    $dto->isActive,
                nowUtc:      $nowUtc,
            );

            $created = $this->locationRepository->findById($id);
            if ($created === null) {
                throw new \RuntimeException(Translator::trans('locations.errors.not_found'));
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId > 0 ? $dto->actorUserId : null,
                entityType:  'location',
                entityId:    $id,
                action:      'location_created',
                oldValues:   null,
                newValues:   [
                    'parent_id'   => $created->parentId,
                    'type'        => $created->type->value,
                    'name'        => $created->name,
                    'code'        => $created->code,
                    'full_path'   => $created->fullPath,
                    'sort_order'  => $created->sortOrder,
                    'is_active'   => $created->isActive,
                ],
                ipAddress:   $dto->ipAddress !== '' ? $dto->ipAddress : null,
                userAgent:   $dto->userAgent !== '' ? $dto->userAgent : null,
            ));

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $created;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateLocation(UpdateLocationDto $dto): Location
    {
        $existing = $this->locationRepository->findById($dto->id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('locations.errors.not_found'));
        }

        $name = trim($dto->name);
        $code = $dto->code !== null && trim($dto->code) !== '' ? trim($dto->code) : null;
        $description = $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null;
        $parentId = $dto->parentId !== null && $dto->parentId > 0 ? $dto->parentId : null;
        $sortOrder = max(0, min(99999, $dto->sortOrder));

        $this->validateFields($name, $code, $description);
        $this->validateParentAndHierarchy($dto->type, $parentId, $dto->id);

        // Prüfen, ob bestehende Kinder mit einem geänderten Typ dieses Knotens vereinbar bleiben
        if ($dto->type !== $existing->type) {
            $allTree = $this->locationRepository->findAllTree(false, false);
            foreach ($allTree as $node) {
                if ($node->parentId === $dto->id && !$node->type->isParentTypeAllowed($dto->type)) {
                    throw new ValidationException(Translator::trans('locations.errors.type_change_blocked_by_children'), [
                        'type' => Translator::trans('locations.errors.type_change_blocked_by_children'),
                    ]);
                }
            }
        }

        if ($this->locationRepository->existsSiblingWithName($parentId, $name, $dto->id)) {
            throw new ValidationException(Translator::trans('locations.errors.duplicate_name'), [
                'name' => Translator::trans('locations.errors.duplicate_name'),
            ]);
        }

        $nowUtc = $this->clock->now();
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->locationRepository->update(
                id:          $dto->id,
                parentId:    $parentId,
                type:        $dto->type,
                name:        $name,
                code:        $code,
                description: $description,
                sortOrder:   $sortOrder,
                isActive:    $dto->isActive,
                nowUtc:      $nowUtc,
            );

            $updated = $this->locationRepository->findById($dto->id);
            if ($updated === null) {
                throw new NotFoundException(Translator::trans('locations.errors.not_found'));
            }

            // Klartext-Standortpfad aller betroffenen CIs im Teilbaum synchronisieren
            if ($existing->fullPath !== $updated->fullPath) {
                $this->syncSubtreeCiPaths($dto->id, $nowUtc);
            }

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId > 0 ? $dto->actorUserId : null,
                entityType:  'location',
                entityId:    $dto->id,
                action:      'location_updated',
                oldValues:   [
                    'parent_id'   => $existing->parentId,
                    'type'        => $existing->type->value,
                    'name'        => $existing->name,
                    'code'        => $existing->code,
                    'description' => $existing->description,
                    'full_path'   => $existing->fullPath,
                    'sort_order'  => $existing->sortOrder,
                    'is_active'   => $existing->isActive,
                ],
                newValues:   [
                    'parent_id'   => $updated->parentId,
                    'type'        => $updated->type->value,
                    'name'        => $updated->name,
                    'code'        => $updated->code,
                    'description' => $updated->description,
                    'full_path'   => $updated->fullPath,
                    'sort_order'  => $updated->sortOrder,
                    'is_active'   => $updated->isActive,
                ],
                ipAddress:   $dto->ipAddress !== '' ? $dto->ipAddress : null,
                userAgent:   $dto->userAgent !== '' ? $dto->userAgent : null,
            ));

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $updated;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleActive(
        int $id,
        int $actorUserId = 0,
        string $ipAddress = '',
        string $userAgent = '',
    ): Location {
        $existing = $this->locationRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('locations.errors.not_found'));
        }

        $nextActive = !$existing->isActive;
        if ($nextActive && $existing->parentId !== null) {
            $parent = $this->locationRepository->findById($existing->parentId);
            if ($parent !== null && !$parent->isActive) {
                throw new ValidationException(Translator::trans('locations.errors.parent_inactive'));
            }
        }

        $nowUtc = $this->clock->now();
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->locationRepository->setActive($id, $nextActive, $nowUtc);
            $updated = $this->locationRepository->findById($id) ?? $existing;

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'location',
                entityId:    $id,
                action:      'location_toggled',
                oldValues:   ['is_active' => $existing->isActive, 'full_path' => $existing->fullPath],
                newValues:   ['is_active' => $nextActive, 'full_path' => $updated->fullPath],
                ipAddress:   $ipAddress !== '' ? $ipAddress : null,
                userAgent:   $userAgent !== '' ? $userAgent : null,
            ));

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $updated;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteLocation(
        int $id,
        int $actorUserId = 0,
        string $ipAddress = '',
        string $userAgent = '',
    ): void {
        $existing = $this->locationRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('locations.errors.not_found'));
        }

        $childrenCount = $this->locationRepository->countChildren($id);
        if ($childrenCount > 0) {
            throw new ValidationException(Translator::trans('locations.errors.delete_blocked_children', [
                'count' => $childrenCount,
            ]));
        }

        $ciCount = $this->locationRepository->countLinkedCis($id);
        if ($ciCount > 0) {
            throw new ValidationException(Translator::trans('locations.errors.delete_blocked_cis', [
                'count' => $ciCount,
            ]));
        }

        $userCount = $this->locationRepository->countLinkedUsers($id);
        if ($userCount > 0) {
            throw new ValidationException(Translator::trans('locations.errors.delete_blocked_users', [
                'count' => $userCount,
            ]));
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->locationRepository->delete($id);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'location',
                entityId:    $id,
                action:      'location_deleted',
                oldValues:   [
                    'parent_id' => $existing->parentId,
                    'type'      => $existing->type->value,
                    'name'      => $existing->name,
                    'code'      => $existing->code,
                    'full_path' => $existing->fullPath,
                ],
                newValues:   null,
                ipAddress:   $ipAddress !== '' ? $ipAddress : null,
                userAgent:   $userAgent !== '' ? $userAgent : null,
            ));

            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function validateFields(string $name, ?string $code, ?string $description): void
    {
        $strLen = static fn(string $s): int => function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
        $errors = [];
        if ($name === '' || $strLen($name) < 1 || $strLen($name) > 150) {
            $errors['name'] = Translator::trans('locations.errors.invalid_name');
        }
        if ($code !== null && $strLen($code) > 50) {
            $errors['code'] = Translator::trans('locations.errors.invalid_code');
        }
        if ($description !== null && $strLen($description) > 500) {
            $errors['description'] = Translator::trans('locations.errors.invalid_description');
        }
        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }
    }

    private function validateParentAndHierarchy(\App\Enums\LocationType $type, ?int $parentId, ?int $selfId): void
    {
        if ($parentId === null) {
            if (!$type->isParentTypeAllowed(null)) {
                throw new ValidationException(Translator::trans('locations.errors.parent_required'), [
                    'parent_id' => Translator::trans('locations.errors.parent_required'),
                ]);
            }
            return;
        }

        if ($selfId !== null && $parentId === $selfId) {
            throw new ValidationException(Translator::trans('locations.errors.cycle_detected'), [
                'parent_id' => Translator::trans('locations.errors.cycle_detected'),
            ]);
        }

        $parent = $this->locationRepository->findById($parentId);
        if ($parent === null) {
            throw new ValidationException(Translator::trans('locations.errors.parent_not_found'), [
                'parent_id' => Translator::trans('locations.errors.parent_not_found'),
            ]);
        }

        if (!$parent->isActive) {
            throw new ValidationException(Translator::trans('locations.errors.parent_inactive'), [
                'parent_id' => Translator::trans('locations.errors.parent_inactive'),
            ]);
        }

        if (!$type->isParentTypeAllowed($parent->type)) {
            throw new ValidationException(Translator::trans('locations.errors.invalid_hierarchy', [
                'type'        => $type->label(),
                'parent_type' => $parent->type->label(),
            ]), [
                'parent_id' => Translator::trans('locations.errors.invalid_hierarchy', [
                    'type'        => $type->label(),
                    'parent_type' => $parent->type->label(),
                ]),
            ]);
        }

        // Zyklusschutz beim Umhängen: neuer Elternknoten darf kein eigener Nachkomme sein
        if ($selfId !== null) {
            $subtreeIds = $this->locationRepository->findSubtreeIds($selfId);
            if (in_array($parentId, $subtreeIds, true)) {
                throw new ValidationException(Translator::trans('locations.errors.cycle_detected'), [
                    'parent_id' => Translator::trans('locations.errors.cycle_detected'),
                ]);
            }
        }
    }

    private function syncSubtreeCiPaths(int $rootLocationId, \DateTimeImmutable $nowUtc): void
    {
        $subtreeIds = $this->locationRepository->findSubtreeIds($rootLocationId);
        if ($subtreeIds === []) {
            return;
        }
        $paths = $this->locationRepository->resolveFullPathsByIds($subtreeIds);
        foreach ($paths as $locId => $fullPath) {
            $this->locationRepository->syncCiLocationText($locId, $fullPath, $nowUtc);
        }
    }
}
