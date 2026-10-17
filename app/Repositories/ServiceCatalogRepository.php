<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Models\ServiceCatalogItem;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle Datenbankoperationen für Service-Katalog- und Incident-Vorlagen (F-001).
 * Architekturregel 3: Enthält keine Geschäftslogik und keine Transaktionssteuerung.
 */
class ServiceCatalogRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<ServiceCatalogItem>
     */
    public function findAllForAdmin(?TicketType $type = null): array
    {
        $sql = "
            SELECT *
            FROM `service_catalog_items`
        ";
        $params = [];

        if ($type !== null) {
            $sql .= " WHERE `template_type` = :template_type";
            $params[':template_type'] = $type->value;
        }

        $sql .= " ORDER BY `sort_order` ASC, `category` ASC, `name` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    /**
     * @return list<ServiceCatalogItem>
     */
    public function findActiveByType(TicketType $type, bool $onlyPublic = true): array
    {
        $sql = "
            SELECT *
            FROM `service_catalog_items`
            WHERE `is_active` = 1
              AND `template_type` = :template_type
        ";
        $params = [':template_type' => $type->value];

        if ($onlyPublic) {
            $sql .= " AND `is_public` = 1";
        }

        $sql .= " ORDER BY `sort_order` ASC, `category` ASC, `name` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    /**
     * @return list<ServiceCatalogItem>
     */
    public function findAllActive(bool $onlyPublic = false): array
    {
        $sql = "
            SELECT *
            FROM `service_catalog_items`
            WHERE `is_active` = 1
        ";
        if ($onlyPublic) {
            $sql .= " AND `is_public` = 1";
        }
        $sql .= " ORDER BY `sort_order` ASC, `category` ASC, `name` ASC";

        $stmt = $this->pdo->query($sql);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    public function findById(int $id): ?ServiceCatalogItem
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `service_catalog_items`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findBySlug(string $slug): ?ServiceCatalogItem
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `service_catalog_items`
            WHERE `slug` = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return list<string>
     */
    public function findDistinctCategories(): array
    {
        $stmt = $this->pdo->query("
            SELECT DISTINCT `category`
            FROM `service_catalog_items`
            ORDER BY `category` ASC
        ");

        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function insert(ServiceCatalogItem $item): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `service_catalog_items` (
                `slug`,
                `template_type`,
                `name`,
                `category`,
                `description`,
                `default_title_prefix`,
                `default_description_template`,
                `form_schema`,
                `default_impact`,
                `default_urgency`,
                `default_priority`,
                `requires_approval`,
                `is_public`,
                `is_active`,
                `sort_order`,
                `default_service_center_id`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :slug,
                :template_type,
                :name,
                :category,
                :description,
                :default_title_prefix,
                :default_description_template,
                :form_schema,
                :default_impact,
                :default_urgency,
                :default_priority,
                :requires_approval,
                :is_public,
                :is_active,
                :sort_order,
                :default_service_center_id,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':slug'                         => $item->slug,
            ':template_type'                => $item->templateType->value,
            ':name'                         => $item->name,
            ':category'                     => $item->category,
            ':description'                  => $item->description,
            ':default_title_prefix'         => $item->defaultTitlePrefix,
            ':default_description_template' => $item->defaultDescriptionTemplate,
            ':form_schema'                  => json_encode($item->formSchema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ':default_impact'               => $item->defaultImpact->value,
            ':default_urgency'              => $item->defaultUrgency->value,
            ':default_priority'             => $item->defaultPriority->value,
            ':requires_approval'            => $item->requiresApproval ? 1 : 0,
            ':is_public'                    => $item->isPublic ? 1 : 0,
            ':is_active'                    => $item->isActive ? 1 : 0,
            ':sort_order'                   => $item->sortOrder,
            ':default_service_center_id'    => $item->defaultServiceCenterId ?? 1,
            ':created_at'                   => $item->createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'                   => $item->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(ServiceCatalogItem $item): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `service_catalog_items`
            SET
                `slug`                         = :slug,
                `template_type`                = :template_type,
                `name`                         = :name,
                `category`                     = :category,
                `description`                  = :description,
                `default_title_prefix`         = :default_title_prefix,
                `default_description_template` = :default_description_template,
                `form_schema`                  = :form_schema,
                `default_impact`               = :default_impact,
                `default_urgency`              = :default_urgency,
                `default_priority`             = :default_priority,
                `requires_approval`            = :requires_approval,
                `is_public`                    = :is_public,
                `is_active`                    = :is_active,
                `sort_order`                   = :sort_order,
                `default_service_center_id`    = :default_service_center_id,
                `updated_at`                   = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'                           => $item->id,
            ':slug'                         => $item->slug,
            ':template_type'                => $item->templateType->value,
            ':name'                         => $item->name,
            ':category'                     => $item->category,
            ':description'                  => $item->description,
            ':default_title_prefix'         => $item->defaultTitlePrefix,
            ':default_description_template' => $item->defaultDescriptionTemplate,
            ':form_schema'                  => json_encode($item->formSchema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ':default_impact'               => $item->defaultImpact->value,
            ':default_urgency'              => $item->defaultUrgency->value,
            ':default_priority'             => $item->defaultPriority->value,
            ':requires_approval'            => $item->requiresApproval ? 1 : 0,
            ':is_public'                    => $item->isPublic ? 1 : 0,
            ':is_active'                    => $item->isActive ? 1 : 0,
            ':sort_order'                   => $item->sortOrder,
            ':default_service_center_id'    => $item->defaultServiceCenterId ?? 1,
            ':updated_at'                   => $item->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function toggleActive(int $id, bool $isActive, DateTimeImmutable $updatedAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `service_catalog_items`
            SET `is_active` = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'         => $id,
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `service_catalog_items` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }

    public function hasReferencedTickets(int $id): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `tickets`
            WHERE `catalog_item_id` = :id
        ");
        $stmt->execute([':id' => $id]);

        return ((int) $stmt->fetchColumn()) > 0;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ServiceCatalogItem
    {
        $schema = isset($row['form_schema']) && is_string($row['form_schema'])
            ? json_decode($row['form_schema'], true)
            : [];

        $templateType = isset($row['template_type']) && is_string($row['template_type']) && $row['template_type'] !== ''
            ? TicketType::tryFrom($row['template_type']) ?? TicketType::SERVICE_REQUEST
            : TicketType::SERVICE_REQUEST;

        return new ServiceCatalogItem(
            id:                         (int) $row['id'],
            slug:                       (string) $row['slug'],
            name:                       (string) $row['name'],
            category:                   (string) $row['category'],
            description:                (string) $row['description'],
            formSchema:                 is_array($schema) ? array_values($schema) : [],
            defaultImpact:              Impact::from((string) $row['default_impact']),
            defaultUrgency:             Urgency::from((string) $row['default_urgency']),
            defaultPriority:            Priority::from((string) $row['default_priority']),
            requiresApproval:           (bool) $row['requires_approval'],
            isActive:                   (bool) $row['is_active'],
            createdAt:                  new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:                  new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            templateType:               $templateType,
            defaultTitlePrefix:         isset($row['default_title_prefix']) && is_string($row['default_title_prefix']) ? $row['default_title_prefix'] : null,
            defaultDescriptionTemplate: isset($row['default_description_template']) && is_string($row['default_description_template']) ? $row['default_description_template'] : null,
            isPublic:                   isset($row['is_public']) ? (bool) $row['is_public'] : true,
            sortOrder:                  isset($row['sort_order']) ? (int) $row['sort_order'] : 100,
            defaultServiceCenterId:     isset($row['default_service_center_id']) ? (int) $row['default_service_center_id'] : null,
        );
    }
}
