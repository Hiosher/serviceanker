<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\WebhookPayloadFormat;
use App\Enums\WebhookStatus;
use App\Models\WebhookQueueItem;
use App\Models\WebhookSubscription;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class WebhookRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. Webhook Subscriptions (Abonnements)
    // =========================================================================

    public function findSubscriptionById(int $id): ?WebhookSubscription
    {
        $stmt = $this->pdo->prepare("
            SELECT ws.*, sc.name AS service_center_name
            FROM `webhook_subscriptions` ws
            LEFT JOIN `service_centers` sc ON sc.id = ws.filter_service_center_id
            WHERE ws.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? WebhookSubscription::fromDatabaseRow($row) : null;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<WebhookSubscription>
     */
    public function findAllSubscriptions(?int $serviceCenterId = null, ?array $allowedServiceCenterIds = null): array
    {
        $sql = "
            SELECT ws.*, sc.name AS service_center_name
            FROM `webhook_subscriptions` ws
            LEFT JOIN `service_centers` sc ON sc.id = ws.filter_service_center_id
            WHERE 1=1
        ";
        $params = [];

        if ($serviceCenterId !== null) {
            $sql .= " AND (ws.filter_service_center_id IS NULL OR ws.filter_service_center_id = :sc_id) ";
            $params[':sc_id'] = $serviceCenterId;
        }

        if ($allowedServiceCenterIds !== null) {
            if ($allowedServiceCenterIds === []) {
                $sql .= " AND ws.filter_service_center_id IS NULL ";
            } else {
                $ph = [];
                foreach (array_values(array_unique($allowedServiceCenterIds)) as $idx => $scId) {
                    $k = ':asc_' . $idx;
                    $ph[] = $k;
                    $params[$k] = $scId;
                }
                $sql .= " AND (ws.filter_service_center_id IS NULL OR ws.filter_service_center_id IN (" . implode(', ', $ph) . ")) ";
            }
        }

        $sql .= " ORDER BY ws.id ASC ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $list = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $list[] = WebhookSubscription::fromDatabaseRow($row);
        }

        return $list;
    }

    /**
     * Ermittelt alle aktiven Webhook-Abonnements, die auf das gegebene Event lauschen.
     * Schließt globale Abonnements (`filter_service_center_id IS NULL`) strikt aus, sobald
     * das auslösende Service-Center als vertraulich markiert ist (SA-H10).
     *
     * @return list<WebhookSubscription>
     */
    public function findActiveSubscriptionsForEvent(string $eventName, ?int $serviceCenterId = null): array
    {
        $sql = "
            SELECT ws.*, sc.name AS service_center_name
            FROM `webhook_subscriptions` ws
            LEFT JOIN `service_centers` sc ON sc.id = ws.filter_service_center_id
            WHERE ws.is_active = 1
        ";
        $params = [];

        if ($serviceCenterId !== null) {
            $sql .= "
                AND (
                    ws.filter_service_center_id = :sc_id
                    OR (
                        ws.filter_service_center_id IS NULL
                        AND NOT EXISTS (
                            SELECT 1
                            FROM `service_centers` sc_evt
                            WHERE sc_evt.`id` = :sc_id_conf
                              AND sc_evt.`is_confidential` = 1
                        )
                    )
                )
            ";
            $params[':sc_id'] = $serviceCenterId;
            $params[':sc_id_conf'] = $serviceCenterId;
        }

        $sql .= " ORDER BY ws.id ASC ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $matching = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $sub = WebhookSubscription::fromDatabaseRow($row);
            if ($sub->subscribesTo($eventName)) {
                $matching[] = $sub;
            }
        }

        return $matching;
    }

    /**
     * @param list<string> $subscribedEvents
     */
    public function insertSubscription(
        string $name,
        string $targetUrl,
        string $httpMethod,
        ?string $secretToken,
        array $subscribedEvents,
        ?int $filterServiceCenterId,
        WebhookPayloadFormat $payloadFormat,
        bool $isActive,
        DateTimeImmutable $nowUtc,
    ): int {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `webhook_subscriptions` (
                `name`,
                `target_url`,
                `http_method`,
                `secret_token`,
                `subscribed_events`,
                `filter_service_center_id`,
                `payload_format`,
                `is_active`,
                `created_at`
            ) VALUES (
                :name,
                :target_url,
                :http_method,
                :secret_token,
                :subscribed_events,
                :filter_service_center_id,
                :payload_format,
                :is_active,
                :created_at
            )
        ");

        $encryptedSecret = null;
        if ($secretToken !== null && $secretToken !== '') {
            $encryptedSecret = \App\Core\Crypto::encrypt($secretToken);
            if ($encryptedSecret === null) {
                throw new \RuntimeException('Verschlüsselung des Webhook-Secret-Tokens fehlgeschlagen.');
            }
        }

        $stmt->execute([
            ':name'                     => $name,
            ':target_url'                => $targetUrl,
            ':http_method'               => strtoupper($httpMethod),
            ':secret_token'              => $encryptedSecret,
            ':subscribed_events'         => json_encode(array_values($subscribedEvents), JSON_THROW_ON_ERROR),
            ':filter_service_center_id'  => $filterServiceCenterId,
            ':payload_format'            => $payloadFormat->value,
            ':is_active'                 => $isActive ? 1 : 0,
            ':created_at'                => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param list<string> $subscribedEvents
     */
    public function updateSubscription(
        int $id,
        string $name,
        string $targetUrl,
        string $httpMethod,
        ?string $secretToken,
        array $subscribedEvents,
        ?int $filterServiceCenterId,
        WebhookPayloadFormat $payloadFormat,
        bool $isActive,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `webhook_subscriptions`
            SET `name` = :name,
                `target_url` = :target_url,
                `http_method` = :http_method,
                `secret_token` = :secret_token,
                `subscribed_events` = :subscribed_events,
                `filter_service_center_id` = :filter_service_center_id,
                `payload_format` = :payload_format,
                `is_active` = :is_active
            WHERE `id` = :id
        ");

        $encryptedSecret = null;
        if ($secretToken !== null && $secretToken !== '') {
            $encryptedSecret = \App\Core\Crypto::encrypt($secretToken);
            if ($encryptedSecret === null) {
                throw new \RuntimeException('Verschlüsselung des Webhook-Secret-Tokens fehlgeschlagen.');
            }
        }

        $stmt->execute([
            ':id'                        => $id,
            ':name'                     => $name,
            ':target_url'                => $targetUrl,
            ':http_method'               => strtoupper($httpMethod),
            ':secret_token'              => $encryptedSecret,
            ':subscribed_events'         => json_encode(array_values($subscribedEvents), JSON_THROW_ON_ERROR),
            ':filter_service_center_id'  => $filterServiceCenterId,
            ':payload_format'            => $payloadFormat->value,
            ':is_active'                 => $isActive ? 1 : 0,
        ]);
    }

    public function toggleSubscription(int $id, bool $isActive): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `webhook_subscriptions`
            SET `is_active` = :is_active
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':is_active' => $isActive ? 1 : 0,
        ]);
    }

    public function deleteSubscription(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `webhook_subscriptions` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }

    // =========================================================================
    // 2. Webhook Queue & Dispatching
    // =========================================================================

    public function enqueue(
        int $subscriptionId,
        string $eventName,
        string $payloadJson,
        DateTimeImmutable $scheduledAt,
    ): int {
        $timestamp = $scheduledAt->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `webhook_queue` (
                `subscription_id`,
                `event_name`,
                `payload_json`,
                `status`,
                `attempts`,
                `scheduled_at`,
                `created_at`
            ) VALUES (
                :sub_id,
                :event_name,
                :payload_json,
                'queued',
                0,
                :scheduled_at,
                :created_at
            )
        ");

        $stmt->execute([
            ':sub_id'       => $subscriptionId,
            ':event_name'   => $eventName,
            ':payload_json' => $payloadJson,
            ':scheduled_at' => $timestamp,
            ':created_at'   => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findQueueItemById(int $id): ?WebhookQueueItem
    {
        $stmt = $this->pdo->prepare("
            SELECT wq.*, ws.name AS subscription_name, ws.target_url, ws.secret_token, ws.http_method
            FROM `webhook_queue` wq
            INNER JOIN `webhook_subscriptions` ws ON ws.id = wq.subscription_id
            WHERE wq.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? WebhookQueueItem::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<WebhookQueueItem>
     */
    public function findPendingQueueBatch(DateTimeImmutable $nowUtc, int $limit = 25): array
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $safeLimit = max(1, min(500, $limit));

        $stmt = $this->pdo->prepare("
            SELECT wq.*, ws.name AS subscription_name, ws.target_url, ws.secret_token, ws.http_method
            FROM `webhook_queue` wq
            INNER JOIN `webhook_subscriptions` ws ON ws.id = wq.subscription_id
            WHERE wq.status = 'queued'
              AND wq.scheduled_at <= :now
              AND ws.is_active = 1
            ORDER BY wq.scheduled_at ASC, wq.id ASC
            LIMIT {$safeLimit}
        ");
        $stmt->execute([':now' => $timestamp]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = WebhookQueueItem::fromDatabaseRow($row);
        }

        return $items;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<WebhookQueueItem>
     */
    public function findRecentQueueItems(
        int $limit = 50,
        ?string $statusFilter = null,
        ?array $allowedServiceCenterIds = null,
        int $offset = 0,
    ): array {
        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);
        $sql = "
            SELECT wq.*, ws.name AS subscription_name, ws.target_url, ws.secret_token, ws.http_method
            FROM `webhook_queue` wq
            INNER JOIN `webhook_subscriptions` ws ON ws.id = wq.subscription_id
            WHERE 1=1
        ";
        $params = [];
        $this->appendQueueFilters($sql, $params, $statusFilter, $allowedServiceCenterIds);

        $sql .= " ORDER BY wq.id DESC LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = WebhookQueueItem::fromDatabaseRow($row);
        }

        return $items;
    }

    /**
     * Zählt Einträge der Webhook-Warteschlange mit identischer Status- und Service-Center-Isolation (F-129).
     *
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countQueueItems(?string $statusFilter = null, ?array $allowedServiceCenterIds = null): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM `webhook_queue` wq
            INNER JOIN `webhook_subscriptions` ws ON ws.id = wq.subscription_id
            WHERE 1=1
        ";
        $params = [];
        $this->appendQueueFilters($sql, $params, $statusFilter, $allowedServiceCenterIds);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $params
     * @param list<int>|null $allowedServiceCenterIds
     */
    private function appendQueueFilters(
        string &$sql,
        array &$params,
        ?string $statusFilter,
        ?array $allowedServiceCenterIds,
    ): void {
        if ($statusFilter !== null && $statusFilter !== '') {
            $sql .= " AND wq.status = :status ";
            $params[':status'] = $statusFilter;
        }

        if ($allowedServiceCenterIds !== null) {
            if ($allowedServiceCenterIds === []) {
                $sql .= " AND ws.filter_service_center_id IS NULL ";
            } else {
                $ph = [];
                foreach (array_values(array_unique($allowedServiceCenterIds)) as $idx => $scId) {
                    $k = ':qsc_' . $idx;
                    $ph[] = $k;
                    $params[$k] = $scId;
                }
                $sql .= " AND (ws.filter_service_center_id IS NULL OR ws.filter_service_center_id IN (" . implode(', ', $ph) . ")) ";
            }
        }
    }

    public function markQueueSending(int $id): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `webhook_queue`
            SET `status` = 'sending'
            WHERE `id` = :id AND `status` = 'queued'
        ");
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() > 0;
    }

    public function markQueueSuccess(int $id, int $httpCode, DateTimeImmutable $deliveredAt): void
    {
        $timestamp = $deliveredAt->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `webhook_queue`
            SET `status` = 'success',
                `last_http_code` = :http_code,
                `last_error` = NULL,
                `delivered_at` = :delivered_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'           => $id,
            ':http_code'    => $httpCode,
            ':delivered_at' => $timestamp,
        ]);
    }

    public function markQueueFailed(
        int $id,
        ?int $httpCode,
        string $error,
        bool $isFinal,
        DateTimeImmutable $nextRetryAt,
    ): void {
        $timestamp = $nextRetryAt->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $newStatus = $isFinal ? WebhookStatus::FAILED->value : WebhookStatus::QUEUED->value;

        $stmt = $this->pdo->prepare("
            UPDATE `webhook_queue`
            SET `status` = :status,
                `attempts` = `attempts` + 1,
                `last_http_code` = :http_code,
                `last_error` = :error,
                `scheduled_at` = :scheduled_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'           => $id,
            ':status'       => $newStatus,
            ':http_code'    => $httpCode,
            ':error'        => substr($error, 0, 4000),
            ':scheduled_at' => $timestamp,
        ]);
    }

    public function resetQueueItemForRetry(int $id, DateTimeImmutable $scheduledAt): void
    {
        $timestamp = $scheduledAt->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `webhook_queue`
            SET `status` = 'queued',
                `attempts` = 0,
                `scheduled_at` = :scheduled_at,
                `last_error` = NULL
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'           => $id,
            ':scheduled_at' => $timestamp,
        ]);
    }
}
