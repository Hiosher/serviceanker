<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveIncidentIntakeAreaDto;
use App\Models\IncidentIntakeArea;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Reine PDO-Persistenz für Störungs-Einstiegsbereiche (`incident_intake_areas`, F-127).
 */
class IncidentIntakeAreaRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * @return list<IncidentIntakeArea>
     */
    public function findAll(bool $onlyActive = false): array
    {
        try {
            $where = $onlyActive ? 'WHERE a.`is_active` = 1' : '';
            $stmt = $this->pdo->query("
                SELECT a.*,
                       sc.`name` AS `default_service_center_name`,
                       (SELECT COUNT(*) FROM `service_catalog_items` sci WHERE sci.`intake_area_id` = a.`id`) AS `template_count`
                FROM `incident_intake_areas` a
                LEFT JOIN `service_centers` sc ON sc.`id` = a.`default_service_center_id`
                {$where}
                ORDER BY a.`is_active` DESC, a.`sort_order` ASC, a.`name` ASC, a.`id` ASC
            ");
            if ($stmt === false) {
                return [];
            }

            $areas = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $areas[] = IncidentIntakeArea::fromDatabaseRow($row);
            }
            return $areas;
        } catch (Throwable) {
            return [];
        }
    }

    public function findById(int $id): ?IncidentIntakeArea
    {
        if ($id <= 0) {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT a.*,
                       sc.`name` AS `default_service_center_name`,
                       (SELECT COUNT(*) FROM `service_catalog_items` sci WHERE sci.`intake_area_id` = a.`id`) AS `template_count`
                FROM `incident_intake_areas` a
                LEFT JOIN `service_centers` sc ON sc.`id` = a.`default_service_center_id`
                WHERE a.`id` = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? IncidentIntakeArea::fromDatabaseRow($row) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function findBySlug(string $slug): ?IncidentIntakeArea
    {
        $clean = trim($slug);
        if ($clean === '') {
            return null;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT a.*,
                       sc.`name` AS `default_service_center_name`,
                       (SELECT COUNT(*) FROM `service_catalog_items` sci WHERE sci.`intake_area_id` = a.`id`) AS `template_count`
                FROM `incident_intake_areas` a
                LEFT JOIN `service_centers` sc ON sc.`id` = a.`default_service_center_id`
                WHERE a.`slug` = :slug
                LIMIT 1
            ");
            $stmt->execute([':slug' => $clean]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? IncidentIntakeArea::fromDatabaseRow($row) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function countActive(?int $excludeId = null): int
    {
        try {
            if ($excludeId !== null && $excludeId > 0) {
                $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `incident_intake_areas` WHERE `is_active` = 1 AND `id` != :exclude_id");
                $stmt->execute([':exclude_id' => $excludeId]);
            } else {
                $stmt = $this->pdo->query("SELECT COUNT(*) FROM `incident_intake_areas` WHERE `is_active` = 1");
            }
            return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    public function countLinkedTemplates(int $areaId): int
    {
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `service_catalog_items` WHERE `intake_area_id` = :id");
            $stmt->execute([':id' => $areaId]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    public function insert(SaveIncidentIntakeAreaDto $dto, string $normalizedSlug, DateTimeImmutable $nowUtc): int
    {
        $ts = $nowUtc->format('Y-m-d H:i:s');
        $ciTypesJson = $dto->ciTypes !== []
            ? (string) json_encode(array_values($dto->ciTypes), JSON_UNESCAPED_UNICODE)
            : null;

        $stmt = $this->pdo->prepare("
            INSERT INTO `incident_intake_areas`
                (`slug`, `name`, `description`, `icon`, `ci_types_json`, `default_service_center_id`, `sort_order`, `is_active`, `created_at`, `updated_at`)
            VALUES
                (:slug, :name, :description, :icon, :ci_types_json, :default_sc_id, :sort_order, :is_active, :created_at, :updated_at)
        ");
        $stmt->execute([
            ':slug'          => $normalizedSlug,
            ':name'          => trim($dto->name),
            ':description'   => $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
            ':icon'          => $dto->icon,
            ':ci_types_json' => $ciTypesJson,
            ':default_sc_id' => $dto->defaultServiceCenterId !== null && $dto->defaultServiceCenterId > 0 ? $dto->defaultServiceCenterId : null,
            ':sort_order'    => $dto->sortOrder,
            ':is_active'     => $dto->isActive ? 1 : 0,
            ':created_at'    => $ts,
            ':updated_at'    => $ts,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, SaveIncidentIntakeAreaDto $dto, string $normalizedSlug, DateTimeImmutable $nowUtc): void
    {
        $ts = $nowUtc->format('Y-m-d H:i:s');
        $ciTypesJson = $dto->ciTypes !== []
            ? (string) json_encode(array_values($dto->ciTypes), JSON_UNESCAPED_UNICODE)
            : null;

        $stmt = $this->pdo->prepare("
            UPDATE `incident_intake_areas`
            SET `slug` = :slug,
                `name` = :name,
                `description` = :description,
                `icon` = :icon,
                `ci_types_json` = :ci_types_json,
                `default_service_center_id` = :default_sc_id,
                `sort_order` = :sort_order,
                `is_active` = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':slug'          => $normalizedSlug,
            ':name'          => trim($dto->name),
            ':description'   => $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
            ':icon'          => $dto->icon,
            ':ci_types_json' => $ciTypesJson,
            ':default_sc_id' => $dto->defaultServiceCenterId !== null && $dto->defaultServiceCenterId > 0 ? $dto->defaultServiceCenterId : null,
            ':sort_order'    => $dto->sortOrder,
            ':is_active'     => $dto->isActive ? 1 : 0,
            ':updated_at'    => $ts,
            ':id'            => $id,
        ]);
    }

    public function setActive(int $id, bool $isActive, DateTimeImmutable $nowUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `incident_intake_areas`
            SET `is_active` = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $nowUtc->format('Y-m-d H:i:s'),
            ':id'         => $id,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `incident_intake_areas` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }
}
