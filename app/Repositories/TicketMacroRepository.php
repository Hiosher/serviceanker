<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Macro\MacroActionDefinitionDto;
use App\Enums\MacroActionType;
use App\Models\TicketMacro;
use App\Models\TicketMacroAction;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Reine PDO-Persistenzschicht für 1-Klick-Aktions-Makros und deren Aktionsketten (F-032).
 * Keine Geschäftslogik gemäß Architekturregel 2.
 */
class TicketMacroRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
        CannedResponseRepository::ensureSchemaOnPdo($this->pdo);
    }

    public function findById(int $id): ?TicketMacro
    {
        $stmt = $this->pdo->prepare("
            SELECT m.*,
                   sc.name AS service_center_name,
                   u.first_name AS creator_first_name,
                   u.last_name AS creator_last_name
            FROM `ticket_macros` m
            LEFT JOIN `service_centers` sc ON sc.id = m.service_center_id
            LEFT JOIN `users` u ON u.id = m.created_by_user_id
            WHERE m.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $actions = $this->findActionsByMacroId((int) $row['id']);
        return $this->hydrateMacro($row, $actions);
    }

    /**
     * @return list<TicketMacro>
     */
    public function findAll(
        ?int $serviceCenterId = null,
        bool $onlyActive = false,
        bool $includeGlobalWhenFiltered = true,
        ?array $allowedServiceCenterIds = null,
    ): array {
        $sql = "
            SELECT m.*,
                   sc.name AS service_center_name,
                   u.first_name AS creator_first_name,
                   u.last_name AS creator_last_name
            FROM `ticket_macros` m
            LEFT JOIN `service_centers` sc ON sc.id = m.service_center_id
            LEFT JOIN `users` u ON u.id = m.created_by_user_id
            WHERE 1=1
        ";
        $params = [];

        if ($onlyActive) {
            $sql .= " AND m.`is_active` = 1";
        }

        if ($serviceCenterId !== null) {
            if ($includeGlobalWhenFiltered) {
                $sql .= " AND (m.`service_center_id` IS NULL OR m.`service_center_id` = :sc_id)";
            } else {
                $sql .= " AND m.`service_center_id` = :sc_id";
            }
            $params[':sc_id'] = $serviceCenterId;
        } elseif ($allowedServiceCenterIds !== null) {
            if ($allowedServiceCenterIds === []) {
                $sql .= " AND m.`service_center_id` IS NULL";
            } else {
                $ph = [];
                foreach (array_values(array_unique($allowedServiceCenterIds)) as $idx => $ascId) {
                    $k = ':tm_asc_' . $idx;
                    $ph[] = $k;
                    $params[$k] = $ascId;
                }
                $sql .= " AND (m.`service_center_id` IS NULL OR m.`service_center_id` IN (" . implode(', ', $ph) . "))";
            }
        }

        $sql .= " ORDER BY m.`name` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }

        $macroIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
        $actionsByMacro = $this->findActionsForMacroIds($macroIds);

        $macros = [];
        foreach ($rows as $row) {
            $mId = (int) $row['id'];
            $macros[] = $this->hydrateMacro($row, $actionsByMacro[$mId] ?? []);
        }

        return $macros;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<TicketMacro>
     */
    public function findActiveForServiceCenter(?int $serviceCenterId = null, ?array $allowedServiceCenterIds = null): array
    {
        return $this->findAll(
            serviceCenterId:           $serviceCenterId,
            onlyActive:                true,
            includeGlobalWhenFiltered: true,
            allowedServiceCenterIds:   $allowedServiceCenterIds,
        );
    }

    /**
     * @return list<TicketMacroAction>
     */
    public function findActionsByMacroId(int $macroId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `ticket_macro_actions`
            WHERE `macro_id` = :macro_id
            ORDER BY `sort_order` ASC, `id` ASC
        ");
        $stmt->execute([':macro_id' => $macroId]);

        $actions = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $hydrated = $this->hydrateAction($row);
            if ($hydrated !== null) {
                $actions[] = $hydrated;
            }
        }

        return $actions;
    }

    /**
     * @param list<int> $macroIds
     * @return array<int, list<TicketMacroAction>>
     */
    private function findActionsForMacroIds(array $macroIds): array
    {
        if ($macroIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($macroIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `ticket_macro_actions`
            WHERE `macro_id` IN ({$placeholders})
            ORDER BY `sort_order` ASC, `id` ASC
        ");
        $stmt->execute(array_values($macroIds));

        $grouped = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $hydrated = $this->hydrateAction($row);
            if ($hydrated !== null) {
                $grouped[$hydrated->macroId][] = $hydrated;
            }
        }

        return $grouped;
    }

    public function insertMacro(
        ?int $serviceCenterId,
        string $name,
        ?string $description,
        bool $isActive,
        int $createdByUserId,
        DateTimeImmutable $nowUtc,
    ): int {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_macros` (
                `service_center_id`,
                `name`,
                `description`,
                `is_active`,
                `created_by_user_id`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :service_center_id,
                :name,
                :description,
                :is_active,
                :created_by_user_id,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':service_center_id'  => $serviceCenterId,
            ':name'               => $name,
            ':description'        => $description,
            ':is_active'          => $isActive ? 1 : 0,
            ':created_by_user_id' => $createdByUserId,
            ':created_at'         => $nowStr,
            ':updated_at'         => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateMacro(
        int $id,
        ?int $serviceCenterId,
        string $name,
        ?string $description,
        bool $isActive,
        DateTimeImmutable $nowUtc,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_macros`
            SET `service_center_id` = :service_center_id,
                `name`              = :name,
                `description`       = :description,
                `is_active`         = :is_active,
                `updated_at`        = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'                => $id,
            ':service_center_id' => $serviceCenterId,
            ':name'              => $name,
            ':description'       => $description,
            ':is_active'         => $isActive ? 1 : 0,
            ':updated_at'        => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Ersetzt alle Einzelschritte eines Makros (innerhalb einer aktiven Service-Transaktion).
     *
     * @param list<MacroActionDefinitionDto> $actions
     */
    public function replaceActionsForMacro(int $macroId, array $actions): void
    {
        $delStmt = $this->pdo->prepare("DELETE FROM `ticket_macro_actions` WHERE `macro_id` = :macro_id");
        $delStmt->execute([':macro_id' => $macroId]);

        $insStmt = $this->pdo->prepare("
            INSERT INTO `ticket_macro_actions` (
                `macro_id`,
                `action_type`,
                `action_value`,
                `sort_order`
            ) VALUES (
                :macro_id,
                :action_type,
                :action_value,
                :sort_order
            )
        ");

        foreach ($actions as $index => $action) {
            $insStmt->execute([
                ':macro_id'     => $macroId,
                ':action_type'  => $action->actionType->value,
                ':action_value' => json_encode($action->actionValue, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':sort_order'   => $action->sortOrder > 0 ? $action->sortOrder : $index,
            ]);
        }
    }

    public function updateActiveState(int $id, bool $isActive, DateTimeImmutable $nowUtc): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_macros`
            SET `is_active`  = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'         => $id,
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function deleteMacro(int $id): bool
    {
        $delActions = $this->pdo->prepare("DELETE FROM `ticket_macro_actions` WHERE `macro_id` = :macro_id");
        $delActions->execute([':macro_id' => $id]);

        $stmt = $this->pdo->prepare("DELETE FROM `ticket_macros` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @param list<TicketMacroAction> $actions
     */
    private function hydrateMacro(array $row, array $actions): TicketMacro
    {
        $firstName = trim((string) ($row['creator_first_name'] ?? ''));
        $lastName  = trim((string) ($row['creator_last_name'] ?? ''));
        $creatorName = trim($firstName . ' ' . $lastName);

        return new TicketMacro(
            id:                (int) $row['id'],
            serviceCenterId:   isset($row['service_center_id']) && $row['service_center_id'] !== null ? (int) $row['service_center_id'] : null,
            name:              (string) $row['name'],
            description:       isset($row['description']) && $row['description'] !== null && $row['description'] !== '' ? (string) $row['description'] : null,
            isActive:          (bool) $row['is_active'],
            createdByUserId:   (int) $row['created_by_user_id'],
            createdAt:         new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:         new DateTimeImmutable((string) ($row['updated_at'] ?? $row['created_at']), $this->utc),
            actions:           $actions,
            serviceCenterName: isset($row['service_center_name']) && $row['service_center_name'] !== null ? (string) $row['service_center_name'] : null,
            createdByUserName: $creatorName !== '' ? $creatorName : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateAction(array $row): ?TicketMacroAction
    {
        $type = MacroActionType::tryFrom((string) ($row['action_type'] ?? ''));
        if ($type === null) {
            return null;
        }

        $rawVal = $row['action_value'] ?? '{}';
        $decoded = is_string($rawVal) ? json_decode($rawVal, true) : (is_array($rawVal) ? $rawVal : []);
        if (!is_array($decoded)) {
            $decoded = [];
        }

        return new TicketMacroAction(
            id:          (int) $row['id'],
            macroId:     (int) $row['macro_id'],
            actionType:  $type,
            actionValue: $decoded,
            sortOrder:   (int) ($row['sort_order'] ?? 0),
        );
    }
}

