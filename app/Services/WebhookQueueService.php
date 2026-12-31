<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateWebhookSubscriptionDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateWebhookSubscriptionDto;
use App\Enums\Priority;
use App\Enums\WebhookPayloadFormat;
use App\Enums\WebhookStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\WebhookQueueItem;
use App\Models\WebhookSubscription;
use App\Repositories\WebhookRepository;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für ausgehende Webhooks, ChatOps-Karten (Teams/Slack/Discord) und die asynchrone Dispatch-Queue (F-011).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Signiert ausgehende JSON-Payloads optional mittels `X-ServiceAnker-Signature: sha256=<HMAC>` zur Authentizitätsprüfung.
 * - Validiert Ziel-URLs gegen SSRF-Risiken (Blockade von Loopback-, Link-Local- und Cloud-Metadata-IPs wie `169.254.169.254`
 *   im Produktivbetrieb) und verarbeitet Zustellfehler über exponentielles Backoff in `webhook_queue`.
 */
final readonly class WebhookQueueService
{
    private DateTimeZone $utc;

    public function __construct(
        private WebhookRepository $webhookRepository,
        private ClockInterface $clock,
        private ?AuditLoggerService $auditLogger = null,
        private ?PDO $pdo = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. Subscription Management (CRUD & Audit)
    // =========================================================================

    public function getSubscriptionById(int $id): ?WebhookSubscription
    {
        return $this->webhookRepository->findSubscriptionById($id);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<WebhookSubscription>
     */
    public function getAllSubscriptions(?int $serviceCenterId = null, ?array $allowedServiceCenterIds = null): array
    {
        return $this->webhookRepository->findAllSubscriptions($serviceCenterId, $allowedServiceCenterIds);
    }

    public function getQueueItemById(int $queueId): ?WebhookQueueItem
    {
        return $this->webhookRepository->findQueueItemById($queueId);
    }

    public function createSubscription(CreateWebhookSubscriptionDto $dto, int $actorUserId = 0): int
    {
        $name = trim($dto->name);
        $url  = trim($dto->targetUrl);

        if ($name === '') {
            throw new ValidationException('Der Name des Webhook-Abonnements darf nicht leer sein.');
        }

        $this->validateTargetUrl($url);
        $httpMethod = $this->normalizeHttpMethod($dto->httpMethod);

        $events = !empty($dto->subscribedEvents) ? $dto->subscribedEvents : ['*'];
        $now = $this->clock->now();

        $startedTx = ($this->pdo !== null && !$this->pdo->inTransaction());
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $subId = $this->webhookRepository->insertSubscription(
                name:                  $name,
                targetUrl:             $url,
                httpMethod:            $httpMethod,
                secretToken:           $dto->secretToken,
                subscribedEvents:      $events,
                filterServiceCenterId: $dto->filterServiceCenterId,
                payloadFormat:         $dto->payloadFormat,
                isActive:              $dto->isActive,
                nowUtc:                $now,
            );

            if ($this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'webhook_subscription',
                    entityId:    $subId,
                    action:      'webhook_subscription_created',
                    oldValues:   null,
                    newValues:   [
                        'name'           => $name,
                        'target_url'     => $url,
                        'payload_format' => $dto->payloadFormat->value,
                        'events'         => $events,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/App',
                ));
            }

            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $subId;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateSubscription(UpdateWebhookSubscriptionDto $dto, int $actorUserId = 0): void
    {
        $sub = $this->webhookRepository->findSubscriptionById($dto->id);
        if ($sub === null) {
            throw new NotFoundException("Webhook-Abonnement #{$dto->id} nicht gefunden.");
        }

        $name = trim($dto->name);
        $url  = trim($dto->targetUrl);

        if ($name === '') {
            throw new ValidationException('Der Name des Webhook-Abonnements darf nicht leer sein.');
        }

        $this->validateTargetUrl($url);
        $httpMethod = $this->normalizeHttpMethod($dto->httpMethod);
        $preservedSecret = null;
        if ($dto->secretToken !== null && $dto->secretToken !== '') {
            $preservedSecret = $dto->secretToken;
        } elseif ($sub->hasStoredSecret()) {
            // SA-M10: Anti-Credential-Rebinding inkl. URL-Pfad (relevant für Multi-Tenant-Webhooks wie Slack/Teams)
            $oldUrl = parse_url($sub->targetUrl);
            $newUrl = parse_url($url);
            $oldScheme = strtolower((string) ($oldUrl['scheme'] ?? ''));
            $newScheme = strtolower((string) ($newUrl['scheme'] ?? ''));
            $oldPort = (int) ($oldUrl['port'] ?? ($oldScheme === 'https' ? 443 : 80));
            $newPort = (int) ($newUrl['port'] ?? ($newScheme === 'https' ? 443 : 80));
            $oldPath = rtrim((string) ($oldUrl['path'] ?? ''), '/');
            $newPath = rtrim((string) ($newUrl['path'] ?? ''), '/');
            $sameEndpoint = strtolower((string) ($oldUrl['host'] ?? '')) === strtolower((string) ($newUrl['host'] ?? ''))
                && $oldPort === $newPort
                && $oldPath === $newPath
                && !($oldScheme === 'https' && $newScheme !== 'https');
            if (!$sameEndpoint) {
                throw new ValidationException('Bei Änderung der Ziel-URL (Host/Port/Pfad/Protokoll) muss das Webhook-Secret aus Sicherheitsgründen neu eingegeben werden.');
            }
            $preservedSecret = $sub->resolveSecretTokenOrFail();
        }

        $events = !empty($dto->subscribedEvents) ? $dto->subscribedEvents : ['*'];

        $startedTx = ($this->pdo !== null && !$this->pdo->inTransaction());
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->webhookRepository->updateSubscription(
                id:                    $dto->id,
                name:                  $name,
                targetUrl:             $url,
                httpMethod:            $httpMethod,
                secretToken:           $preservedSecret,
                subscribedEvents:      $events,
                filterServiceCenterId: $dto->filterServiceCenterId,
                payloadFormat:         $dto->payloadFormat,
                isActive:              $dto->isActive,
            );

            if ($this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'webhook_subscription',
                    entityId:    $dto->id,
                    action:      'webhook_subscription_updated',
                    oldValues:   [
                        'name'           => $sub->name,
                        'target_url'     => $sub->targetUrl,
                        'payload_format' => $sub->payloadFormat->value,
                    ],
                    newValues:   [
                        'name'           => $name,
                        'target_url'     => $url,
                        'payload_format' => $dto->payloadFormat->value,
                        'events'         => $events,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/App',
                ));
            }

            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleSubscription(int $id, int $actorUserId = 0): void
    {
        $sub = $this->webhookRepository->findSubscriptionById($id);
        if ($sub === null) {
            throw new NotFoundException("Webhook-Abonnement #{$id} nicht gefunden.");
        }

        $newActive = !$sub->isActive;
        $startedTx = ($this->pdo !== null && !$this->pdo->inTransaction());
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->webhookRepository->toggleSubscription($id, $newActive);

            if ($this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'webhook_subscription',
                    entityId:    $id,
                    action:      'webhook_subscription_toggled',
                    oldValues:   ['is_active' => $sub->isActive ? 1 : 0],
                    newValues:   ['is_active' => $newActive ? 1 : 0],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/App',
                ));
            }

            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteSubscription(int $id, int $actorUserId = 0): void
    {
        $sub = $this->webhookRepository->findSubscriptionById($id);
        if ($sub === null) {
            throw new NotFoundException("Webhook-Abonnement #{$id} nicht gefunden.");
        }

        $startedTx = ($this->pdo !== null && !$this->pdo->inTransaction());
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->webhookRepository->deleteSubscription($id);

            if ($this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'webhook_subscription',
                    entityId:    $id,
                    action:      'webhook_subscription_deleted',
                    oldValues:   ['name' => $sub->name, 'target_url' => $sub->targetUrl],
                    newValues:   null,
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/App',
                ));
            }

            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 2. Event Formatting & Queue Ingestion
    // =========================================================================

    /**
     * Reiht ein Event asynchron für alle passenden Abonnenten in die Queue ein.
     *
     * @param array<string, mixed> $eventData
     */
    public function enqueueEvent(string $eventName, array $eventData, ?int $serviceCenterId = null): int
    {
        $subscriptions = $this->webhookRepository->findActiveSubscriptionsForEvent($eventName, $serviceCenterId);
        if (empty($subscriptions)) {
            return 0;
        }

        $now = $this->clock->now();
        $enqueued = 0;

        foreach ($subscriptions as $sub) {
            $payloadJson = $this->formatPayload($sub, $eventName, $eventData);
            $this->webhookRepository->enqueue($sub->id, $eventName, $payloadJson, $now);
            $enqueued++;
        }

        return $enqueued;
    }

    /**
     * Formatiert das Event je nach Zielformat (generic_json, ms_teams, slack)
     * und maskiert sensible Daten.
     *
     * @param array<string, mixed> $eventData
     */
    public function formatPayload(WebhookSubscription $sub, string $eventName, array $eventData): string
    {
        $sanitizedData = $this->maskSensitiveData($eventData);

        return match ($sub->payloadFormat) {
            WebhookPayloadFormat::GENERIC_JSON => $this->formatGenericJson($eventName, $sanitizedData),
            WebhookPayloadFormat::MS_TEAMS    => $this->formatMsTeamsCard($eventName, $sanitizedData),
            WebhookPayloadFormat::SLACK       => $this->formatSlackPayload($eventName, $sanitizedData),
        };
    }

    /**
     * Maskiert vertrauliche Daten (Passwörter, API-Keys, Auth-Tokens) rekursiv.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function maskSensitiveData(array $data): array
    {
        $sensitiveKeys = ['password', 'secret', 'token', 'auth', 'api_key', 'pass', 'credentials', 'private_key'];
        $result = [];

        foreach ($data as $key => $value) {
            $keyLower = strtolower((string) $key);
            $isSensitive = false;
            foreach ($sensitiveKeys as $pattern) {
                if (str_contains($keyLower, $pattern)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive && is_string($value) && $value !== '') {
                $result[$key] = '********';
            } elseif (is_array($value)) {
                $result[$key] = $this->maskSensitiveData($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function formatGenericJson(string $eventName, array $data): string
    {
        $envelope = [
            'event'     => $eventName,
            'timestamp' => $this->clock->now()->format('Y-m-d\TH:i:s\Z'),
            'data'      => $data,
        ];

        return json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function formatMsTeamsCard(string $eventName, array $data): string
    {
        $ticket = $data['ticket'] ?? $data;
        $ticketNumber = (string) ($ticket['ticket_number'] ?? 'N/A');
        $title = (string) ($ticket['title'] ?? $eventName);
        $priority = (string) ($ticket['priority'] ?? 'p3_medium');
        $status = (string) ($ticket['status'] ?? 'new');
        $description = (string) ($ticket['description'] ?? '');
        $serviceCenter = (string) ($ticket['service_center_name'] ?? 'IT Service Desk');
        $ticketUrl = (string) ($ticket['url'] ?? '');

        $themeColor = match ($priority) {
            'p1_critical' => 'D63384',
            'p2_high'     => 'FD7E14',
            'p3_medium'   => '0D6EFD',
            default       => '6C757D',
        };

        $prefix = str_contains($priority, 'p1') ? '🚨 [P1-CRITICAL] ' : '';

        $facts = [
            ['name' => 'Ticket-Nr.:', 'value' => $ticketNumber],
            ['name' => 'Priorität:', 'value' => strtoupper(str_replace('_', ' ', $priority))],
            ['name' => 'Status:', 'value' => ucfirst(str_replace('_', ' ', $status))],
            ['name' => 'Service-Center:', 'value' => $serviceCenter],
        ];

        if (!empty($ticket['requester_name'])) {
            $facts[] = ['name' => 'Melder:', 'value' => (string) $ticket['requester_name']];
        }

        $card = [
            '@type'      => 'MessageCard',
            '@context'   => 'https://schema.org/extensions',
            'summary'    => "ServiceAnker: [{$ticketNumber}] {$title}",
            'themeColor' => $themeColor,
            'title'      => "{$prefix}[{$ticketNumber}] {$title}",
            'sections'   => [
                [
                    'activityTitle' => "ServiceAnker Event: {$eventName}",
                    'facts'         => $facts,
                    'text'          => $description !== '' ? substr($description, 0, 500) : null,
                ],
            ],
        ];

        if ($ticketUrl !== '') {
            $card['potentialAction'] = [
                [
                    '@type'   => 'OpenUri',
                    'name'    => 'Ticket in ServiceAnker öffnen',
                    'targets' => [
                        ['os' => 'default', 'uri' => $ticketUrl],
                    ],
                ],
            ];
        }

        return json_encode($card, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function formatSlackPayload(string $eventName, array $data): string
    {
        $ticket = $data['ticket'] ?? $data;
        $ticketNumber = (string) ($ticket['ticket_number'] ?? 'N/A');
        $title = (string) ($ticket['title'] ?? $eventName);
        $priority = (string) ($ticket['priority'] ?? 'p3_medium');
        $status = (string) ($ticket['status'] ?? 'new');
        $description = (string) ($ticket['description'] ?? '');
        $serviceCenter = (string) ($ticket['service_center_name'] ?? 'IT Service Desk');
        $ticketUrl = (string) ($ticket['url'] ?? '');

        $color = match ($priority) {
            'p1_critical' => 'danger',
            'p2_high'     => 'warning',
            default       => '#0D6EFD',
        };

        $prefix = str_contains($priority, 'p1') ? '🚨 *[P1-CRITICAL]* ' : '';

        $fields = [
            ['title' => 'Ticket-Nr.', 'value' => $ticketNumber, 'short' => true],
            ['title' => 'Priorität', 'value' => strtoupper(str_replace('_', ' ', $priority)), 'short' => true],
            ['title' => 'Status', 'value' => ucfirst(str_replace('_', ' ', $status)), 'short' => true],
            ['title' => 'Service-Center', 'value' => $serviceCenter, 'short' => true],
        ];

        $attachment = [
            'color'      => $color,
            'title'      => "[{$ticketNumber}] {$title}",
            'title_link' => $ticketUrl !== '' ? $ticketUrl : null,
            'fields'     => $fields,
            'text'       => $description !== '' ? substr($description, 0, 500) : null,
            'footer'     => 'ServiceAnker Webhooks',
            'ts'         => $this->clock->now()->getTimestamp(),
        ];

        $payload = [
            'text'        => "{$prefix}ServiceAnker Webhook: *{$eventName}* für Ticket *{$ticketNumber}*",
            'attachments' => [$attachment],
        ];

        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // =========================================================================
    // 3. Queue Processing & HTTP Dispatching
    // =========================================================================

    /**
     * Verarbeitet fällige Einträge in der Webhook-Warteschlange.
     *
     * @param Closure(string, string, string, array<string, string>): array{http_code: int, response: string}|null $customTransport
     * @return array{processed: int, sent: int, failed: int}
     */
    public function processBatch(int $limit = 25, ?Closure $customTransport = null): array
    {
        $nowUtc  = $this->clock->now()->setTimezone($this->utc);
        $pending = $this->webhookRepository->findPendingQueueBatch($nowUtc, $limit);

        $processed = 0;
        $sent      = 0;
        $failed    = 0;

        foreach ($pending as $item) {
            if (!$this->webhookRepository->markQueueSending($item->id)) {
                continue;
            }

            $processed++;
            $targetUrl = $item->targetUrl ?? '';

            try {
                if ($targetUrl === '') {
                    throw new RuntimeException('Keine gültige Ziel-URL hinterlegt.');
                }
                // SA-M10: Fail-Closed-Entschlüsselung unmittelbar vor Signierung/Versand
                $secretToken = $item->resolveSecretTokenOrFail();

                $res = $this->sendPayload(
                    url:             $targetUrl,
                    method:          $item->httpMethod,
                    payloadJson:     $item->payloadJson,
                    secretToken:     $secretToken,
                    eventName:       $item->eventName,
                    customTransport: $customTransport,
                );

                $httpCode = $res['http_code'];
                if ($httpCode >= 200 && $httpCode < 300) {
                    $this->webhookRepository->markQueueSuccess($item->id, $httpCode, $this->clock->now());
                    $sent++;
                } else {
                    throw new RuntimeException("HTTP {$httpCode}: " . substr($res['response'], 0, 300));
                }
            } catch (Throwable $e) {
                $attemptNumber = $item->attempts + 1;
                $isFinal       = $attemptNumber >= 5;
                // Exponentieller Backoff: 2^attempt Minuten (max. 60 Min)
                $backoffMins   = min(60, (int) pow(2, $attemptNumber));
                $nextRetryUtc  = $nowUtc->modify("+{$backoffMins} minutes");

                $this->webhookRepository->markQueueFailed(
                    id:          $item->id,
                    httpCode:    isset($res['http_code']) ? (int) $res['http_code'] : null,
                    error:       $e->getMessage(),
                    isFinal:     $isFinal,
                    nextRetryAt: $nextRetryUtc,
                );
                $failed++;
            }
        }

        return [
            'processed' => $processed,
            'sent'      => $sent,
            'failed'    => $failed,
        ];
    }

    /**
     * Führt einen synchronen Testaufruf für ein Abonnement aus.
     *
     * @param Closure(string, string, string, array<string, string>): array{http_code: int, response: string}|null $customTransport
     * @return array{success: bool, http_code: ?int, response: string, error: ?string}
     */
    public function testSubscription(int $subscriptionId, ?Closure $customTransport = null, int $actorUserId = 0): array
    {
        $sub = $this->webhookRepository->findSubscriptionById($subscriptionId);
        if ($sub === null) {
            throw new NotFoundException("Webhook-Abonnement #{$subscriptionId} nicht gefunden.");
        }

        $testEventData = [
            'ticket' => [
                'id'                  => 9999,
                'ticket_number'       => 'INC-TEST-0001',
                'type'                => 'incident',
                'title'               => 'Test-Alarmierung: Outbound Webhook Integration',
                'description'         => 'Dies ist ein automatisierter Testaufruf der ServiceAnker Webhook-Engine.',
                'status'              => 'new',
                'priority'            => 'p1_critical',
                'urgency'             => 'critical',
                'impact'              => 'critical',
                'service_center_name' => $sub->serviceCenterName ?? 'IT Service Desk',
                'requester_name'      => 'Systemadministrator',
                'created_at'          => $this->clock->now()->format('Y-m-d\TH:i:s\Z'),
                'url'                 => 'https://serviceanker.local/tickets/9999',
            ],
        ];

        $payloadJson = $this->formatPayload($sub, 'ticket.created', $testEventData);

        try {
            $secretToken = $sub->resolveSecretTokenOrFail();
            $res = $this->sendPayload(
                url:             $sub->targetUrl,
                method:          $sub->httpMethod,
                payloadJson:     $payloadJson,
                secretToken:     $secretToken,
                eventName:       'test.ping',
                customTransport: $customTransport,
            );

            $httpCode = $res['http_code'];
            $success  = ($httpCode >= 200 && $httpCode < 300);

            if ($this->auditLogger !== null) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $actorUserId,
                    entityType:  'webhook_subscription',
                    entityId:    $sub->id,
                    action:      'webhook_test_dispatched',
                    oldValues:   null,
                    newValues:   [
                        'target_url' => $sub->targetUrl,
                        'http_code'  => $httpCode,
                        'success'    => $success,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/App',
                ));
            }

            return [
                'success'   => $success,
                'http_code' => $httpCode,
                'response'  => $res['response'],
                'error'     => $success ? null : "HTTP {$httpCode}",
            ];
        } catch (Throwable $e) {
            return [
                'success'   => false,
                'http_code' => null,
                'response'  => '',
                'error'     => $e->getMessage(),
            ];
        }
    }

    /**
     * Setzt einen fehlgeschlagenen Queue-Eintrag manuell zurück.
     */
    public function retryQueueItem(int $queueId, int $actorUserId = 0): void
    {
        $item = $this->webhookRepository->findQueueItemById($queueId);
        if ($item === null) {
            throw new NotFoundException("Queue-Eintrag #{$queueId} nicht gefunden.");
        }

        $now = $this->clock->now();
        $this->webhookRepository->resetQueueItemForRetry($queueId, $now);

        if ($this->auditLogger !== null) {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'webhook_queue',
                entityId:    $queueId,
                action:      'webhook_queue_retried',
                oldValues:   ['status' => $item->status->value, 'attempts' => $item->attempts],
                newValues:   ['status' => WebhookStatus::QUEUED->value, 'attempts' => 0],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));
        }
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<WebhookQueueItem>
     */
    public function getRecentQueueItems(
        int $limit = 50,
        ?string $statusFilter = null,
        ?array $allowedServiceCenterIds = null,
        int $offset = 0,
    ): array {
        return $this->webhookRepository->findRecentQueueItems($limit, $statusFilter, $allowedServiceCenterIds, $offset);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countQueueItems(?string $statusFilter = null, ?array $allowedServiceCenterIds = null): int
    {
        return $this->webhookRepository->countQueueItems($statusFilter, $allowedServiceCenterIds);
    }

    /**
     * Führt den HTTP-Aufruf durch und signiert via HMAC-SHA256 falls Secret vorhanden.
     *
     * @param Closure(string, string, string, array<string, string>): array{http_code: int, response: string}|null $customTransport
     * @return array{http_code: int, response: string}
     */
    public function sendPayload(
        string $url,
        string $method,
        string $payloadJson,
        ?string $secretToken,
        string $eventName,
        ?Closure $customTransport = null,
    ): array {
        $headers = [
            'Content-Type'         => 'application/json',
            'User-Agent'           => 'ServiceAnker-Webhook-Engine/1.0',
            'X-ServiceAnker-Event' => $eventName,
        ];

        if ($secretToken !== null && $secretToken !== '') {
            $signature = 'sha256=' . hash_hmac('sha256', $payloadJson, $secretToken);
            $headers['X-ServiceAnker-Signature'] = $signature;
        }

        if ($customTransport !== null) {
            return $customTransport($url, $method, $payloadJson, $headers);
        }

        // Erneute SSRF-/DNS-Validierung unmittelbar vor dem Netzwerkzugriff (Schutz vor DNS-Rebinding)
        $validatedUrl = \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($url, allowPrivate: false, resolveDns: true, contextLabel: 'Webhook', requireDnsResolution: true);

        // Standard HTTP-Client via cURL (Fail-Closed: kein unsicherer file_get_contents()-Fallback ohne DNS-Pinning)
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL-Erweiterung (ext-curl) ist für den sicheren Webhook-Versand erforderlich.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('cURL-Initialisierung für Webhook-Versand fehlgeschlagen.');
        }
        $formattedHeaders = [];
        foreach ($headers as $k => $v) {
            $safeHeaderVal = str_replace(["\r", "\n", "\0"], '', (string) $v);
            $formattedHeaders[] = "{$k}: {$safeHeaderVal}";
        }

        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payloadJson);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $formattedHeaders);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        \App\Core\UrlSafetyValidator::applyCurlOptions($ch, $validatedUrl['host'], $validatedUrl['port'], $validatedUrl['resolved_ips']);

        $execResult = \App\Core\UrlSafetyValidator::execCurlBounded($ch, 2 * 1024 * 1024);
        curl_close($ch);

        if ($execResult['truncated']) {
            throw new RuntimeException('Webhook-Antwort überschreitet die maximal zulässige Größe.');
        }
        if ($execResult['body'] === false) {
            throw new RuntimeException("cURL-Verbindungsfehler: {$execResult['error']}");
        }

        return [
            'http_code' => $execResult['http_code'],
            'response'  => $execResult['body'],
        ];
    }

    private function normalizeHttpMethod(string $method): string
    {
        $upper = strtoupper(trim($method));
        if (!in_array($upper, ['POST', 'PUT', 'PATCH', 'GET'], true)) {
            throw new ValidationException('Ungültige HTTP-Methode für Webhook. Zulässig sind GET, POST, PUT oder PATCH.');
        }
        return $upper;
    }

    private function validateTargetUrl(string $url): void
    {
        \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($url, allowPrivate: false, resolveDns: true, contextLabel: 'Webhook');
    }
}
