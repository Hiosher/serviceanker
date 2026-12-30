<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\Core\Translator;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveIncidentIntakeAreaDto;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\IncidentIntakeArea;
use App\Repositories\AuditLogRepository;
use App\Repositories\IncidentIntakeAreaRepository;
use App\Repositories\ServiceCenterRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für administrativ gepflegte Störungs-Einstiegsbereiche (`incident_intake_areas`, F-127).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Hält die Stufe-1-Einstiegsbereiche der geführten Störungserfassung bewusst schlank
 *   (`MAX_ACTIVE_AREAS = 8`, kein Wildwuchs).
 * - Validiert Slug-Eindeutigkeit, Icon-Allowlist (`IncidentIntakeArea::ALLOWED_ICONS`) sowie
 *   optionale Verknüpfung zu aktiven Service-Centern und CI-Typ-Schlüsseln.
 * - Schützt aktiv von Störungsvorlagen genutzte Bereiche vor Löschung und protokolliert jede
 *   Änderung atomar im `AuditLogRepository` (Architekturregel 5).
 */
class IncidentIntakeAreaService
{
    public const MAX_ACTIVE_AREAS = 8;

    private IncidentIntakeAreaRepository $areaRepository;
    private AuditLogRepository $auditLogRepository;
    private ServiceCenterRepository $serviceCenterRepository;
    private ClockInterface $clock;

    public function __construct(
        private PDO $pdo,
        ?IncidentIntakeAreaRepository $areaRepository = null,
        ?AuditLogRepository $auditLogRepository = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
        ?ClockInterface $clock = null,
    ) {
        $this->areaRepository          = $areaRepository ?? new IncidentIntakeAreaRepository($this->pdo);
        $this->auditLogRepository      = $auditLogRepository ?? new AuditLogRepository($this->pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        $this->clock                   = $clock ?? new SystemClock();
    }

    /**
     * @return list<IncidentIntakeArea>
     */
    public function listAll(): array
    {
        return $this->areaRepository->findAll(onlyActive: false);
    }

    /**
     * @return list<IncidentIntakeArea>
     */
    public function listActive(): array
    {
        return $this->areaRepository->findAll(onlyActive: true);
    }

    public function getById(int $id): ?IncidentIntakeArea
    {
        return $this->areaRepository->findById($id);
    }

    public function saveArea(SaveIncidentIntakeAreaDto $dto): IncidentIntakeArea
    {
        $isEdit = $dto->id !== null && $dto->id > 0;
        $existing = null;
        if ($isEdit) {
            $existing = $this->areaRepository->findById($dto->id);
            if ($existing === null) {
                throw new NotFoundException(Translator::trans('admin.intake_areas.errors.not_found'));
            }
        }

        $name = trim($dto->name);
        $strLen = static fn(string $s): int => function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
        $errors = [];

        if ($name === '' || $strLen($name) < 2 || $strLen($name) > 100) {
            $errors['name'] = Translator::trans('admin.intake_areas.errors.invalid_name');
        }

        $slug = $this->normalizeSlug($dto->slug, $name);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 60) {
            $errors['slug'] = Translator::trans('admin.intake_areas.errors.invalid_slug');
        }

        $desc = $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null;
        if ($desc !== null && $strLen($desc) > 255) {
            $errors['description'] = Translator::trans('admin.intake_areas.errors.invalid_description');
        }

        $icon = trim($dto->icon);
        if (!IncidentIntakeArea::isAllowedIcon($icon)) {
            $icon = IncidentIntakeArea::DEFAULT_ICON;
        }

        $cleanCiTypes = [];
        foreach ($dto->ciTypes as $rawType) {
            $k = strtolower(trim((string) $rawType));
            if ($k !== '' && preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $k) === 1 && !in_array($k, $cleanCiTypes, true)) {
                $cleanCiTypes[] = $k;
            }
        }

        $defaultScId = $dto->defaultServiceCenterId !== null && $dto->defaultServiceCenterId > 0
            ? $dto->defaultServiceCenterId
            : null;
        if ($defaultScId !== null) {
            $sc = $this->serviceCenterRepository->findById($defaultScId);
            if ($sc === null || !$sc->isActive) {
                $errors['default_service_center_id'] = Translator::trans('admin.intake_areas.errors.invalid_service_center');
            }
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        $slugMatch = $this->areaRepository->findBySlug($slug);
        if ($slugMatch !== null && (!$isEdit || $slugMatch->id !== $existing->id)) {
            throw new ConflictException(Translator::trans('admin.intake_areas.errors.duplicate_slug', ['slug' => $slug]));
        }

        // Wildwuchs-Schutz: maximal MAX_ACTIVE_AREAS aktive Bereiche zulassen
        if ($dto->isActive) {
            $activeOthers = $this->areaRepository->countActive($isEdit ? $existing->id : null);
            if ($activeOthers >= self::MAX_ACTIVE_AREAS) {
                throw new ValidationException(Translator::trans('admin.intake_areas.errors.max_active_reached', [
                    'max' => self::MAX_ACTIVE_AREAS,
                ]));
            }
        }

        $normalizedDto = new SaveIncidentIntakeAreaDto(
            id:                     $dto->id,
            name:                   $name,
            slug:                   $slug,
            description:            $desc,
            icon:                   $icon,
            ciTypes:                $cleanCiTypes,
            defaultServiceCenterId: $defaultScId,
            sortOrder:              max(0, min(99999, $dto->sortOrder)),
            isActive:               $dto->isActive,
            actorUserId:            $dto->actorUserId,
            ipAddress:              $dto->ipAddress,
            userAgent:              $dto->userAgent,
        );

        $nowUtc = $this->clock->now();
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            if ($isEdit) {
                $this->areaRepository->update($existing->id, $normalizedDto, $slug, $nowUtc);
                $entityId = $existing->id;
                $action = 'intake_area_updated';
                $oldValues = $this->extractAuditValues($existing);
            } else {
                $entityId = $this->areaRepository->insert($normalizedDto, $slug, $nowUtc);
                $action = 'intake_area_created';
                $oldValues = null;
            }

            $saved = $this->areaRepository->findById($entityId) ?? new IncidentIntakeArea(
                id:                     $entityId,
                slug:                   $slug,
                name:                   $name,
                description:            $desc,
                icon:                   $icon,
                ciTypes:                $cleanCiTypes,
                defaultServiceCenterId: $defaultScId,
                sortOrder:              $normalizedDto->sortOrder,
                isActive:               $normalizedDto->isActive,
            );

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId > 0 ? $dto->actorUserId : null,
                entityType:  'incident_intake_area',
                entityId:    $entityId,
                action:      $action,
                oldValues:   $oldValues,
                newValues:   $this->extractAuditValues($saved),
                ipAddress:   $dto->ipAddress !== '' ? $dto->ipAddress : null,
                userAgent:   $dto->userAgent !== '' ? $dto->userAgent : null,
            ));

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $saved;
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
    ): IncidentIntakeArea {
        $existing = $this->areaRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('admin.intake_areas.errors.not_found'));
        }

        $nextActive = !$existing->isActive;
        if ($nextActive) {
            $activeOthers = $this->areaRepository->countActive($id);
            if ($activeOthers >= self::MAX_ACTIVE_AREAS) {
                throw new ValidationException(Translator::trans('admin.intake_areas.errors.max_active_reached', [
                    'max' => self::MAX_ACTIVE_AREAS,
                ]));
            }
        }

        $nowUtc = $this->clock->now();
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->areaRepository->setActive($id, $nextActive, $nowUtc);
            $updated = $this->areaRepository->findById($id) ?? $existing;

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'incident_intake_area',
                entityId:    $id,
                action:      'intake_area_toggled',
                oldValues:   ['is_active' => $existing->isActive, 'name' => $existing->name],
                newValues:   ['is_active' => $nextActive, 'name' => $updated->name],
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

    public function deleteArea(
        int $id,
        int $actorUserId = 0,
        string $ipAddress = '',
        string $userAgent = '',
    ): void {
        $existing = $this->areaRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('admin.intake_areas.errors.not_found'));
        }

        $tplCount = $this->areaRepository->countLinkedTemplates($id);
        if ($tplCount > 0) {
            throw new ValidationException(Translator::trans('admin.intake_areas.errors.delete_blocked_templates', [
                'count' => $tplCount,
            ]));
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->areaRepository->delete($id);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'incident_intake_area',
                entityId:    $id,
                action:      'intake_area_deleted',
                oldValues:   $this->extractAuditValues($existing),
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

    private function normalizeSlug(string $rawSlug, string $fallbackName): string
    {
        $source = trim($rawSlug) !== '' ? trim($rawSlug) : trim($fallbackName);
        $lower = function_exists('mb_strtolower') ? mb_strtolower($source, 'UTF-8') : strtolower($source);
        $trans = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $lower);
        $clean = trim((string) preg_replace('/[^a-z0-9]+/', '-', $trans), '-');
        return $clean !== '' ? substr($clean, 0, 60) : 'area-' . time();
    }

    /**
     * @return array<string, mixed>
     */
    private function extractAuditValues(IncidentIntakeArea $area): array
    {
        return [
            'id'                        => $area->id,
            'slug'                      => $area->slug,
            'name'                      => $area->name,
            'description'               => $area->description,
            'icon'                      => $area->icon,
            'ci_types'                  => $area->ciTypes,
            'default_service_center_id' => $area->defaultServiceCenterId,
            'sort_order'                => $area->sortOrder,
            'is_active'                 => $area->isActive,
        ];
    }
}
