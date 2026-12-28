<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\CreateMonitoringTokenDto;
use App\DTOs\CreateWebhookSubscriptionDto;
use App\DTOs\MonitoringAlertDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateWebhookSubscriptionDto;
use App\Enums\ApprovalStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\WebhookPayloadFormat;
use App\Enums\WebhookStatus;
use App\Events\ApprovalRequestedEvent;
use App\Events\Listeners\QueueWebhookEventListener;
use App\Events\SlaBreachedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Events\TicketTransferredEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\MonitoringApiToken;
use App\Models\Ticket;
use App\Models\TicketApproval;
use App\Models\WebhookQueueItem;
use App\Models\WebhookSubscription;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\MonitoringTokenRepository;
use App\Repositories\TicketRepository;
use App\Repositories\WebhookRepository;
use App\Services\AuditLoggerService;
use App\Services\MonitoringIngestService;
use App\Services\WebhookQueueService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockWebhookPdo')) {
    final class MockWebhookPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
    }
}

/**
 * Unit-Test-Suite für Feature F-011:
 * Webhook- & Event-Automation-Engine (Outbound Webhooks & Inbound REST Trigger)
 */
final class WebhookEventAutomationTest
{
    private MockWebhookPdo $pdo;
    private ClockInterface $clock;
    private int $assertions = 0;

    public function __construct()
    {
        $this->pdo = new MockWebhookPdo();
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-17 18:00:00');
            }
        };
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-011: Webhook- & Event-Automation..." . PHP_EOL;

        $this->testWebhookStatusAndFormatEnums();
        $this->testWebhookSubscriptionModel();
        $this->testWebhookQueueItemModel();
        $this->testMonitoringApiTokenModel();
        $this->testPayloadFormattingGenericJson();
        $this->testPayloadFormattingMsTeams();
        $this->testPayloadFormattingSlack();
        $this->testSensitiveDataMasking();
        $this->testHmacSha256SignatureGeneration();
        $this->testQueueWebhookEventListener();
        $this->testWebhookQueueBatchProcessingSuccess();
        $this->testWebhookQueueBatchProcessingFailureAndBackoff();
        $this->testWebhookQueueManualRetry();
        $this->testWebhookSubscriptionTestPing();
        $this->testMonitoringTokenLifecycleAndAuthentication();
        $this->testMonitoringIngestCreatesNewIncidentWithCiMatching();
        $this->testMonitoringIngestAlarmDeduplication();
        $this->testMonitoringIngestRecoveryHandling();

        echo "✅ [OK] WebhookEventAutomationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    public function testWebhookStatusAndFormatEnums(): void
    {
        $this->assertSame('queued', WebhookStatus::QUEUED->value, 'WebhookStatus QUEUED');
        $this->assertSame('sending', WebhookStatus::SENDING->value, 'WebhookStatus SENDING');
        $this->assertSame('success', WebhookStatus::SUCCESS->value, 'WebhookStatus SUCCESS');
        $this->assertSame('failed', WebhookStatus::FAILED->value, 'WebhookStatus FAILED');

        $this->assertStringContains('Warteschlange', WebhookStatus::QUEUED->label(), 'QUEUED label');
        $this->assertStringContains('Erfolgreich', WebhookStatus::SUCCESS->label(), 'SUCCESS label');
        $this->assertSame('badge-success', WebhookStatus::SUCCESS->badgeClass(), 'SUCCESS badge');
        $this->assertSame('badge-danger', WebhookStatus::FAILED->badgeClass(), 'FAILED badge');

        $this->assertSame('generic_json', WebhookPayloadFormat::GENERIC_JSON->value, 'GENERIC_JSON value');
        $this->assertSame('ms_teams', WebhookPayloadFormat::MS_TEAMS->value, 'MS_TEAMS value');
        $this->assertSame('slack', WebhookPayloadFormat::SLACK->value, 'SLACK value');

        $this->assertStringContains('Teams', WebhookPayloadFormat::MS_TEAMS->label(), 'MS Teams label');
        $this->assertStringContains('Slack', WebhookPayloadFormat::SLACK->label(), 'Slack label');
    }

    public function testWebhookSubscriptionModel(): void
    {
        $sub = WebhookSubscription::fromDatabaseRow([
            'id'                        => 1,
            'name'                      => 'Teams Notfallrunde',
            'target_url'                => 'https://outlook.office.com/webhook/test',
            'http_method'               => 'POST',
            'secret_token'              => \App\Core\Crypto::encrypt('secret-hmac-123'),
            'subscribed_events'         => json_encode(['ticket.created', 'sla.breached']),
            'filter_service_center_id'  => 2,
            'payload_format'            => 'ms_teams',
            'is_active'                 => 1,
            'created_at'                => '2026-10-17 12:00:00',
            'service_center_name'       => 'IT Notfall-Center',
        ]);

        $this->assertSame(1, $sub->id, 'Subscription ID');
        $this->assertSame('Teams Notfallrunde', $sub->name, 'Subscription Name');
        $this->assertSame(WebhookPayloadFormat::MS_TEAMS, $sub->payloadFormat, 'Format Enum');
        $this->assertSame(2, $sub->filterServiceCenterId, 'Service Center ID');
        $this->assertTrue($sub->isActive, 'Subscription is active');
        $this->assertTrue($sub->subscribesTo('ticket.created'), 'Subscribes to ticket.created');
        $this->assertTrue($sub->subscribesTo('sla.breached'), 'Subscribes to sla.breached');
        $this->assertFalse($sub->subscribesTo('ticket.status_changed'), 'Does not subscribe to ticket.status_changed');

        // Wildcard subscription test
        $wildcardSub = WebhookSubscription::fromDatabaseRow([
            'id'                => 2,
            'name'              => 'All Events',
            'target_url'        => 'https://example.com/api',
            'subscribed_events' => '["*"]',
        ]);
        $this->assertTrue($wildcardSub->subscribesTo('anything.new'), 'Wildcard matches all events');
    }

    public function testWebhookQueueItemModel(): void
    {
        $item = WebhookQueueItem::fromDatabaseRow([
            'id'                => 42,
            'subscription_id'   => 1,
            'event_name'        => 'ticket.created',
            'payload_json'      => '{"test":true}',
            'status'            => 'failed',
            'attempts'          => 3,
            'last_http_code'    => 500,
            'last_error'        => 'Internal Server Error',
            'scheduled_at'      => '2026-10-17 18:05:00',
            'delivered_at'      => null,
            'created_at'        => '2026-10-17 18:00:00',
            'subscription_name' => 'Slack Alerting',
            'target_url'        => 'https://hooks.slack.com/services/test',
            'secret_token'      => \App\Core\Crypto::encrypt('sec-key'),
        ]);

        $this->assertSame(42, $item->id, 'Queue Item ID');
        $this->assertSame(WebhookStatus::FAILED, $item->status, 'Status Enum');
        $this->assertSame(3, $item->attempts, 'Attempts count');
        $this->assertSame(500, $item->lastHttpCode, 'HTTP code');
        $this->assertSame('Internal Server Error', $item->lastError, 'Last error');
        $this->assertSame('Slack Alerting', $item->subscriptionName, 'Subscription Name');
    }

    public function testMonitoringApiTokenModel(): void
    {
        $token = MonitoringApiToken::fromDatabaseRow([
            'id'                        => 5,
            'name'                      => 'Zabbix Agent Cluster',
            'token_hash'                => 'hash-123456',
            'default_service_center_id' => 1,
            'is_active'                 => 1,
            'last_used_at'              => '2026-10-17 16:00:00',
            'created_at'                => '2026-10-17 10:00:00',
            'service_center_name'       => 'IT Service Desk',
        ]);

        $this->assertSame(5, $token->id, 'Token ID');
        $this->assertSame('Zabbix Agent Cluster', $token->name, 'Token Name');
        $this->assertTrue($token->isActive, 'Token is active');
        $this->assertNotNull($token->lastUsedAt, 'Last used is set');
    }

    public function testPayloadFormattingGenericJson(): void
    {
        $sub = WebhookSubscription::fromDatabaseRow([
            'id'             => 1,
            'name'           => 'Custom REST API',
            'target_url'     => 'https://api.example.com/events',
            'payload_format' => 'generic_json',
        ]);

        $mockRepo = $this->createMockWebhookRepository();
        $service = new WebhookQueueService($mockRepo, $this->clock);

        $payloadJson = $service->formatPayload($sub, 'ticket.created', [
            'ticket' => [
                'ticket_number' => 'INC-2026-00001',
                'title'         => 'Mailserver down',
                'priority'      => 'p1_critical',
            ],
        ]);

        $decoded = json_decode($payloadJson, true);
        $this->assertSame('ticket.created', $decoded['event'], 'Envelope event matches');
        $this->assertSame('2026-10-17T18:00:00Z', $decoded['timestamp'], 'Envelope timestamp matches');
        $this->assertSame('INC-2026-00001', $decoded['data']['ticket']['ticket_number'], 'Ticket number in data');
    }

    public function testPayloadFormattingMsTeams(): void
    {
        $sub = WebhookSubscription::fromDatabaseRow([
            'id'             => 1,
            'name'           => 'Teams Channel',
            'target_url'     => 'https://outlook.office.com/webhook/...',
            'payload_format' => 'ms_teams',
        ]);

        $mockRepo = $this->createMockWebhookRepository();
        $service = new WebhookQueueService($mockRepo, $this->clock);

        $payloadJson = $service->formatPayload($sub, 'ticket.created', [
            'ticket' => [
                'ticket_number'       => 'INC-2026-00001',
                'title'               => 'Critical DB Cluster Failure',
                'priority'            => 'p1_critical',
                'status'              => 'new',
                'description'         => 'Database master is unreachable',
                'service_center_name' => 'IT Infrastructure',
                'requester_name'      => 'Admin User',
                'url'                 => 'https://serviceanker.local/tickets/1',
            ],
        ]);

        $card = json_decode($payloadJson, true);
        $this->assertSame('MessageCard', $card['@type'], 'Teams MessageCard type');
        $this->assertSame('D63384', $card['themeColor'], 'Theme color for P1 Critical');
        $this->assertStringContains('[INC-2026-00001]', $card['title'], 'Card title contains ticket number');
        $this->assertTrue(!empty($card['sections'][0]['facts']), 'Card has facts');
        $this->assertSame('OpenUri', $card['potentialAction'][0]['@type'], 'OpenUri action present');
        $this->assertSame('https://serviceanker.local/tickets/1', $card['potentialAction'][0]['targets'][0]['uri'], 'Ticket link action');
    }

    public function testPayloadFormattingSlack(): void
    {
        $sub = WebhookSubscription::fromDatabaseRow([
            'id'             => 1,
            'name'           => 'Slack Alerts',
            'target_url'     => 'https://hooks.slack.com/services/...',
            'payload_format' => 'slack',
        ]);

        $mockRepo = $this->createMockWebhookRepository();
        $service = new WebhookQueueService($mockRepo, $this->clock);

        $payloadJson = $service->formatPayload($sub, 'ticket.created', [
            'ticket' => [
                'ticket_number'       => 'INC-2026-00001',
                'title'               => 'Switch outage',
                'priority'            => 'p1_critical',
                'status'              => 'new',
                'description'         => 'Core switch offline',
                'service_center_name' => 'Network Operations',
                'url'                 => 'https://serviceanker.local/tickets/1',
            ],
        ]);

        $decoded = json_decode($payloadJson, true);
        $this->assertStringContains('INC-2026-00001', $decoded['text'], 'Slack text has ticket number');
        $this->assertSame('danger', $decoded['attachments'][0]['color'], 'Slack danger color for P1');
        $this->assertSame('https://serviceanker.local/tickets/1', $decoded['attachments'][0]['title_link'], 'Title link');
        $this->assertSame('ServiceAnker Webhooks', $decoded['attachments'][0]['footer'], 'Footer');
    }

    public function testSensitiveDataMasking(): void
    {
        $mockRepo = $this->createMockWebhookRepository();
        $service = new WebhookQueueService($mockRepo, $this->clock);

        $dataWithSecrets = [
            'ticket' => [
                'ticket_number' => 'INC-01',
                'title'         => 'VPN Credentials reset',
                'custom_fields' => [
                    'password'   => 'SuperSecret123!',
                    'api_key'    => 'key-9876543210',
                    'auth_token' => 'jwt.token.abc',
                    'username'   => 'john.doe',
                ],
            ],
            'secret_header' => 'xyz-auth',
        ];

        $masked = $service->maskSensitiveData($dataWithSecrets);

        $this->assertSame('INC-01', $masked['ticket']['ticket_number'], 'Normal fields unmasked');
        $this->assertSame('john.doe', $masked['ticket']['custom_fields']['username'], 'Username unmasked');
        $this->assertSame('********', $masked['ticket']['custom_fields']['password'], 'Password masked');
        $this->assertSame('********', $masked['ticket']['custom_fields']['api_key'], 'API key masked');
        $this->assertSame('********', $masked['ticket']['custom_fields']['auth_token'], 'Auth token masked');
        $this->assertSame('********', $masked['secret_header'], 'Secret header masked');
    }

    public function testHmacSha256SignatureGeneration(): void
    {
        $mockRepo = $this->createMockWebhookRepository();
        $service = new WebhookQueueService($mockRepo, $this->clock);

        $secret = 'my-super-secret-hmac-key';
        $payload = '{"event":"ticket.created","test":true}';
        $capturedHeaders = [];

        $customTransport = function (string $url, string $method, string $payloadJson, array $headers) use (&$capturedHeaders) {
            $capturedHeaders = $headers;
            return ['http_code' => 200, 'response' => 'OK'];
        };

        $service->sendPayload(
            url:             'https://example.com/webhook',
            method:          'POST',
            payloadJson:     $payload,
            secretToken:     $secret,
            eventName:       'ticket.created',
            customTransport: $customTransport,
        );

        $expectedSig = 'sha256=' . hash_hmac('sha256', $payload, $secret);
        $this->assertNotNull($capturedHeaders['X-ServiceAnker-Signature'] ?? null, 'Signature header present');
        $this->assertSame($expectedSig, $capturedHeaders['X-ServiceAnker-Signature'], 'HMAC signature matches exactly');
        $this->assertSame('ticket.created', $capturedHeaders['X-ServiceAnker-Event'], 'Event header present');
        $this->assertSame('application/json', $capturedHeaders['Content-Type'], 'Content-Type header');
    }

    public function testQueueWebhookEventListener(): void
    {
        $enqueuedItems = [];
        $mockRepo = new class($this->pdo, $enqueuedItems) extends WebhookRepository {
            public function __construct(PDO $pdo, public array &$enqueuedItems) {
                parent::__construct($pdo);
            }
            public function findActiveSubscriptionsForEvent(string $eventName, ?int $serviceCenterId = null): array {
                return [
                    WebhookSubscription::fromDatabaseRow([
                        'id'                => 10,
                        'name'              => 'Broadcaster',
                        'target_url'        => 'https://example.com/webhook',
                        'subscribed_events' => json_encode([$eventName]),
                        'payload_format'    => 'generic_json',
                    ]),
                ];
            }
            public function enqueue(int $subscriptionId, string $eventName, string $payloadJson, DateTimeImmutable $scheduledAt): int {
                $this->enqueuedItems[] = [
                    'sub_id'     => $subscriptionId,
                    'event_name' => $eventName,
                    'payload'    => json_decode($payloadJson, true),
                ];
                return count($this->enqueuedItems);
            }
        };

        $webhookService = new WebhookQueueService($mockRepo, $this->clock);
        $listener = new QueueWebhookEventListener($webhookService);

        $testTicket = new Ticket(
            id:                  101,
            ticketNumber:        'INC-2026-00101',
            type:                TicketType::INCIDENT,
            catalogItemId:       null,
            catalogItemName:     null,
            requesterId:         1,
            requesterName:       'Admin User',
            requesterDepartment: 'IT',
            assignedAgentId:     null,
            assignedAgentName:   null,
            masterTicketId:      null,
            title:               'Database unreachable',
            description:         'MySQL service halted',
            category:            'Infrastruktur',
            status:              TicketStatus::NEW,
            impact:              Impact::CRITICAL,
            urgency:             Urgency::CRITICAL,
            priority:            Priority::P1_CRITICAL,
            customFields:        null,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           new DateTimeImmutable('2026-10-17 18:00:00'),
            updatedAt:           new DateTimeImmutable('2026-10-17 18:00:00'),
            serviceCenterId:     1,
        );

        // 1. TicketCreatedEvent
        $listener->handle(new TicketCreatedEvent(
            ticket:      $testTicket,
            actorUserId: 1,
            occurredAt:  new DateTimeImmutable('2026-10-17 18:00:00'),
        ));
        $this->assertSame(1, count($enqueuedItems), 'TicketCreatedEvent enqueued');
        $this->assertSame('ticket.created', $enqueuedItems[0]['event_name'], 'Event name matches');

        // 2. TicketStatusChangedEvent
        $listener->handle(new TicketStatusChangedEvent(
            ticket:         $testTicket,
            previousStatus: TicketStatus::NEW,
            newStatus:      TicketStatus::IN_PROGRESS,
            comment:        'Started work',
            actorUserId:    1,
            occurredAt:     new DateTimeImmutable('2026-10-17 18:05:00'),
        ));
        $this->assertSame(2, count($enqueuedItems), 'TicketStatusChangedEvent enqueued');
        $this->assertSame('ticket.status_changed', $enqueuedItems[1]['event_name'], 'Event name matches');

        // 3. TicketTransferredEvent
        $srcCenter = new \App\Models\ServiceCenter(id: 1, slug: 'it', codePrefix: 'IT', name: 'IT Center');
        $tgtCenter = new \App\Models\ServiceCenter(id: 2, slug: 'hr', codePrefix: 'HR', name: 'HR Center');
        $listener->handle(new TicketTransferredEvent(
            ticket:              $testTicket,
            sourceServiceCenter: $srcCenter,
            targetServiceCenter: $tgtCenter,
            actorUserId:         1,
            transferReason:      'Wrong department',
            occurredAt:          new DateTimeImmutable('2026-10-17 18:10:00'),
        ));
        $this->assertSame(3, count($enqueuedItems), 'TicketTransferredEvent enqueued');
        $this->assertSame('ticket.transferred', $enqueuedItems[2]['event_name'], 'Event name matches');

        // 4. SlaBreachedEvent
        $listener->handle(new SlaBreachedEvent(
            ticket:              $testTicket,
            isBreach:            true,
            occurredAt:          new DateTimeImmutable('2026-10-17 18:15:00'),
            slaProfileName:      'P1 Mission Critical',
            consumedPercentage:  '105%',
        ));
        $this->assertSame(4, count($enqueuedItems), 'SlaBreachedEvent enqueued');
        $this->assertSame('sla.breached', $enqueuedItems[3]['event_name'], 'Event name matches');

        // 5. ApprovalRequestedEvent
        $approval = new TicketApproval(
            id:           99,
            ticketId:     101,
            stepNumber:   1,
            approverId:   null,
            approverName: null,
            roleSlug:     'teamlead',
            status:       ApprovalStatus::PENDING,
            comment:      null,
            decidedAt:    null,
            createdAt:    new DateTimeImmutable('2026-10-17 18:00:00'),
        );
        $listener->handle(new ApprovalRequestedEvent(
            ticket:     $testTicket,
            approval:   $approval,
            occurredAt: new DateTimeImmutable('2026-10-17 18:20:00'),
        ));
        $this->assertSame(5, count($enqueuedItems), 'ApprovalRequestedEvent enqueued');
        $this->assertSame('approval.requested', $enqueuedItems[4]['event_name'], 'Event name matches');
    }

    public function testWebhookQueueBatchProcessingSuccess(): void
    {
        $queueStorage = [
            WebhookQueueItem::fromDatabaseRow([
                'id'              => 1,
                'subscription_id' => 1,
                'event_name'      => 'ticket.created',
                'payload_json'    => '{"test":true}',
                'status'          => 'queued',
                'attempts'        => 0,
                'scheduled_at'    => '2026-10-17 17:59:00',
                'created_at'      => '2026-10-17 17:59:00',
                'target_url'      => 'https://example.com/ok',
            ]),
        ];
        $successMarked = false;

        $mockRepo = new class($this->pdo, $queueStorage, $successMarked) extends WebhookRepository {
            public function __construct(PDO $pdo, public array &$queueStorage, public bool &$successMarked) {
                parent::__construct($pdo);
            }
            public function findPendingQueueBatch(DateTimeImmutable $nowUtc, int $limit = 25): array {
                return $this->queueStorage;
            }
            public function markQueueSending(int $id): bool {
                return true;
            }
            public function markQueueSuccess(int $id, int $httpCode, DateTimeImmutable $deliveredAt): void {
                $this->successMarked = true;
            }
        };

        $service = new WebhookQueueService($mockRepo, $this->clock);

        $customTransport = static function (string $url, string $method, string $payloadJson, array $headers) {
            return ['http_code' => 200, 'response' => '{"success":true}'];
        };

        $result = $service->processBatch(25, $customTransport);

        $this->assertSame(1, $result['processed'], '1 item processed');
        $this->assertSame(1, $result['sent'], '1 item successfully sent');
        $this->assertSame(0, $result['failed'], '0 items failed');
        $this->assertTrue($successMarked, 'markQueueSuccess called on repository');
    }

    public function testWebhookQueueBatchProcessingFailureAndBackoff(): void
    {
        $queueStorage = [
            WebhookQueueItem::fromDatabaseRow([
                'id'              => 2,
                'subscription_id' => 1,
                'event_name'      => 'ticket.created',
                'payload_json'    => '{"test":true}',
                'status'          => 'queued',
                'attempts'        => 1,
                'scheduled_at'    => '2026-10-17 17:59:00',
                'created_at'      => '2026-10-17 17:59:00',
                'target_url'      => 'https://example.com/failing',
            ]),
        ];
        $failedMarked = false;
        $failedIsFinal = null;

        $mockRepo = new class($this->pdo, $queueStorage, $failedMarked, $failedIsFinal) extends WebhookRepository {
            public function __construct(PDO $pdo, public array &$queueStorage, public bool &$failedMarked, public ?bool &$failedIsFinal) {
                parent::__construct($pdo);
            }
            public function findPendingQueueBatch(DateTimeImmutable $nowUtc, int $limit = 25): array {
                return $this->queueStorage;
            }
            public function markQueueSending(int $id): bool {
                return true;
            }
            public function markQueueFailed(int $id, ?int $httpCode, string $error, bool $isFinal, DateTimeImmutable $nextRetryAt): void {
                $this->failedMarked = true;
                $this->failedIsFinal = $isFinal;
            }
        };

        $service = new WebhookQueueService($mockRepo, $this->clock);

        $customTransport = static function (string $url, string $method, string $payloadJson, array $headers) {
            return ['http_code' => 503, 'response' => 'Service Unavailable'];
        };

        $result = $service->processBatch(25, $customTransport);

        $this->assertSame(1, $result['processed'], '1 item processed');
        $this->assertSame(0, $result['sent'], '0 items sent');
        $this->assertSame(1, $result['failed'], '1 item failed');
        $this->assertTrue($failedMarked, 'markQueueFailed was called');
        $this->assertFalse($failedIsFinal, 'attempt 2 is not yet final');
    }

    public function testWebhookQueueManualRetry(): void
    {
        $item = WebhookQueueItem::fromDatabaseRow([
            'id'              => 9,
            'subscription_id' => 1,
            'event_name'      => 'ticket.created',
            'payload_json'    => '{}',
            'status'          => 'failed',
            'attempts'        => 5,
            'scheduled_at'    => '2026-10-17 12:00:00',
            'created_at'      => '2026-10-17 12:00:00',
        ]);
        $resetCalled = false;

        $mockRepo = new class($this->pdo, $item, $resetCalled) extends WebhookRepository {
            public function __construct(PDO $pdo, public WebhookQueueItem $item, public bool &$resetCalled) {
                parent::__construct($pdo);
            }
            public function findQueueItemById(int $id): ?WebhookQueueItem {
                return $this->item;
            }
            public function resetQueueItemForRetry(int $id, DateTimeImmutable $scheduledAt): void {
                $this->resetCalled = true;
            }
        };

        $auditMock = $this->createMockAuditLogger();
        $service = new WebhookQueueService($mockRepo, $this->clock, $auditMock);

        $service->retryQueueItem(9, 1);
        $this->assertTrue($resetCalled, 'resetQueueItemForRetry was invoked');
    }

    public function testWebhookSubscriptionTestPing(): void
    {
        $sub = WebhookSubscription::fromDatabaseRow([
            'id'             => 7,
            'name'           => 'Test Destination',
            'target_url'     => 'https://example.com/test-endpoint',
            'http_method'    => 'POST',
            'secret_token'   => \App\Core\Crypto::encrypt('test-sec'),
            'payload_format' => 'generic_json',
        ]);

        $mockRepo = new class($this->pdo, $sub) extends WebhookRepository {
            public function __construct(PDO $pdo, public WebhookSubscription $sub) {
                parent::__construct($pdo);
            }
            public function findSubscriptionById(int $id): ?WebhookSubscription {
                return $this->sub;
            }
        };

        $auditMock = $this->createMockAuditLogger();
        $service = new WebhookQueueService($mockRepo, $this->clock, $auditMock);

        $customTransport = static function (string $url, string $method, string $payloadJson, array $headers) {
            return ['http_code' => 200, 'response' => '{"ack":true}'];
        };

        $result = $service->testSubscription(7, $customTransport, 1);

        $this->assertTrue($result['success'], 'Test call marked success');
        $this->assertSame(200, $result['http_code'], 'HTTP code 200 returned');
        $this->assertNull($result['error'], 'Error is null on success');
    }

    public function testMonitoringTokenLifecycleAndAuthentication(): void
    {
        $tokens = [];
        $mockTokenRepo = new class($this->pdo, $tokens) extends MonitoringTokenRepository {
            public function __construct(PDO $pdo, public array &$tokens) {
                parent::__construct($pdo);
            }
            public function insert(
                string $name,
                string $tokenHash,
                ?int $defaultServiceCenterId,
                bool $isActive,
                DateTimeImmutable $nowUtc,
                bool $allowCmdbAutoLink = true,
                ?array $allowedCiTypes = null,
                ?array $allowedLocations = null,
                ?array $allowedCiNumberPrefixes = null,
            ): int {
                $id = count($this->tokens) + 1;
                $this->tokens[$id] = [
                    'id'                         => $id,
                    'name'                       => $name,
                    'token_hash'                 => $tokenHash,
                    'default_service_center_id'  => $defaultServiceCenterId,
                    'allow_cmdb_auto_link'       => $allowCmdbAutoLink ? 1 : 0,
                    'allowed_ci_types'           => $allowedCiTypes !== null ? json_encode($allowedCiTypes) : null,
                    'allowed_locations'          => $allowedLocations !== null ? json_encode($allowedLocations) : null,
                    'allowed_ci_number_prefixes' => $allowedCiNumberPrefixes !== null ? json_encode($allowedCiNumberPrefixes) : null,
                    'is_active'                  => $isActive ? 1 : 0,
                    'last_used_at'               => null,
                    'created_at'                 => $nowUtc->format('Y-m-d H:i:s'),
                ];
                return $id;
            }
            public function findById(int $id): ?MonitoringApiToken {
                return isset($this->tokens[$id]) ? MonitoringApiToken::fromDatabaseRow($this->tokens[$id]) : null;
            }
            public function findByTokenHash(string $hash): ?MonitoringApiToken {
                foreach ($this->tokens as $row) {
                    if ($row['token_hash'] === $hash) {
                        return MonitoringApiToken::fromDatabaseRow($row);
                    }
                }
                return null;
            }
            public function updateLastUsed(int $id, DateTimeImmutable $usedAt): void {
                if (isset($this->tokens[$id])) {
                    $this->tokens[$id]['last_used_at'] = $usedAt->format('Y-m-d H:i:s');
                }
            }
        };

        $mockTicketRepo = $this->createMockTicketRepository();
        $mockCmdbRepo   = $this->createMockCmdbRepository();
        $auditMock      = $this->createMockAuditLogger();

        $service = new MonitoringIngestService(
            tokenRepository:  $mockTokenRepo,
            ticketRepository: $mockTicketRepo,
            cmdbRepository:   $mockCmdbRepo,
            clock:            $this->clock,
            pdo:              $this->pdo,
            auditLogger:      $auditMock,
        );

        // 1. Create Token
        $created = $service->createToken(new CreateMonitoringTokenDto(
            name:                   'Zabbix Ingest',
            defaultServiceCenterId: 1,
            isActive:               true,
        ), 1);

        $this->assertTrue(strlen($created['token']) >= 32, 'Plain token generated');
        $this->assertSame('Zabbix Ingest', $created['model']->name, 'Token name matches');

        // 2. Authenticate Token
        $authModel = $service->authenticateToken($created['token']);
        $this->assertSame($created['model']->id, $authModel->id, 'Authentication succeeds with valid token');

        // 3. Authenticate with Bearer prefix
        $authBearer = $service->authenticateToken('Bearer ' . $created['token']);
        $this->assertSame($created['model']->id, $authBearer->id, 'Authentication succeeds with Bearer prefix');

        // 4. Authenticate with invalid token -> AuthorizationException
        $exceptionThrown = false;
        try {
            $service->authenticateToken('invalid-secret-token');
        } catch (AuthorizationException $e) {
            $exceptionThrown = true;
        }
        $this->assertTrue($exceptionThrown, 'Invalid token throws AuthorizationException');
    }

    public function testMonitoringIngestCreatesNewIncidentWithCiMatching(): void
    {
        $mockTokenRepo = $this->createMockTokenRepository();
        $mockTicketRepo = $this->createMockTicketRepository();
        $mockCmdbRepo = $this->createMockCmdbRepository();
        $auditMock = $this->createMockAuditLogger();
        $eventDispatched = false;

        $dispatcher = new EventDispatcher();
        $dispatcher->listen(TicketCreatedEvent::class, function (TicketCreatedEvent $e) use (&$eventDispatched) {
            $eventDispatched = true;
        });

        $service = new MonitoringIngestService(
            tokenRepository:  $mockTokenRepo,
            ticketRepository: $mockTicketRepo,
            cmdbRepository:   $mockCmdbRepo,
            clock:            $this->clock,
            pdo:              $this->pdo,
            eventDispatcher:  $dispatcher,
            auditLogger:      $auditMock,
        );

        $dto = new MonitoringAlertDto(
            alertId:         'ZBX-99881',
            title:           'Database Cluster Node 1 High Load',
            description:     'CPU load is 99% for 5 minutes',
            severity:        'critical',
            host:            'srv-db-01',
            ipAddress:       '10.0.1.5',
            serviceCenterId: 1,
            status:          'problem',
        );

        $result = $service->ingest($dto);

        $this->assertSame('created', $result['action'], 'Action is created');
        $this->assertTrue($result['ticket_id'] > 0, 'Ticket ID assigned');
        $this->assertStringContains('INC#', $result['ticket_number'], 'Ticket number formatted correctly');
        $this->assertSame(42, $result['ci_id'], 'CI was matched to srv-db-01');
        $this->assertTrue($eventDispatched, 'TicketCreatedEvent was dispatched');
    }

    public function testMonitoringIngestAlarmDeduplication(): void
    {
        $mockTokenRepo = $this->createMockTokenRepository();
        $mockTicketRepo = $this->createMockTicketRepository();
        $mockCmdbRepo = $this->createMockCmdbRepository();
        $auditMock = $this->createMockAuditLogger();

        $service = new MonitoringIngestService(
            tokenRepository:  $mockTokenRepo,
            ticketRepository: $mockTicketRepo,
            cmdbRepository:   $mockCmdbRepo,
            clock:            $this->clock,
            pdo:              $this->pdo,
            auditLogger:      $auditMock,
        );

        // Erster Alarm erstellt Incident
        $dto1 = new MonitoringAlertDto(
            alertId:     'ALERT-DEDUP-001',
            title:       'Memory Exhaustion',
            description: 'RAM > 95%',
            severity:    'high',
            status:      'problem',
        );
        $res1 = $service->ingest($dto1);
        $this->assertSame('created', $res1['action'], 'First alert creates ticket');
        $firstTicketId = $res1['ticket_id'];

        // Zweiter Alarm mit derselben alert_id darf KEINEN neuen Incident erstellen!
        $dto2 = new MonitoringAlertDto(
            alertId:     'ALERT-DEDUP-001',
            title:       'Memory Exhaustion (Still Firing)',
            description: 'RAM still > 95%',
            severity:    'high',
            status:      'problem',
        );
        $res2 = $service->ingest($dto2);

        $this->assertSame('updated_existing', $res2['action'], 'Second alert updates existing ticket (deduplicated)');
        $this->assertSame($firstTicketId, $res2['ticket_id'], 'Ticket ID is identical');
    }

    public function testMonitoringIngestRecoveryHandling(): void
    {
        $mockTokenRepo = $this->createMockTokenRepository();
        $mockTicketRepo = $this->createMockTicketRepository();
        $mockCmdbRepo = $this->createMockCmdbRepository();
        $auditMock = $this->createMockAuditLogger();

        $service = new MonitoringIngestService(
            tokenRepository:  $mockTokenRepo,
            ticketRepository: $mockTicketRepo,
            cmdbRepository:   $mockCmdbRepo,
            clock:            $this->clock,
            pdo:              $this->pdo,
            auditLogger:      $auditMock,
        );

        // 1. Alert problem
        $dtoProblem = new MonitoringAlertDto(
            alertId:     'ALERT-REC-001',
            title:       'Disk full',
            description: 'Disk /var is 100% full',
            severity:    'critical',
            status:      'problem',
        );
        $resProblem = $service->ingest($dtoProblem);
        $this->assertSame('created', $resProblem['action'], 'Problem creates incident');

        // 2. Alert recovery
        $dtoRecovery = new MonitoringAlertDto(
            alertId:     'ALERT-REC-001',
            title:       'Disk full resolved',
            description: 'Disk /var freed up to 45%',
            severity:    'ok',
            status:      'resolved',
        );
        $resRecovery = $service->ingest($dtoRecovery);

        $this->assertSame('updated_existing_recovery', $resRecovery['action'], 'Recovery updates existing incident');
        $this->assertSame($resProblem['ticket_id'], $resRecovery['ticket_id'], 'Recovery attached to correct ticket');
    }

    // =========================================================================
    // Mock Helper Factories
    // =========================================================================

    private function createMockWebhookRepository(): WebhookRepository
    {
        return new class($this->pdo) extends WebhookRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
        };
    }

    private function createMockTokenRepository(): MonitoringTokenRepository
    {
        return new class($this->pdo) extends MonitoringTokenRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function findByTokenHash(string $hash): ?MonitoringApiToken {
                return MonitoringApiToken::fromDatabaseRow([
                    'id'                        => 1,
                    'name'                      => 'Active Token',
                    'token_hash'                => $hash,
                    'default_service_center_id' => 1,
                    'is_active'                 => 1,
                    'last_used_at'              => null,
                    'created_at'                => '2026-10-17 12:00:00',
                ]);
            }
            public function updateLastUsed(int $id, DateTimeImmutable $usedAt): void {}
        };
    }

    private function createMockTicketRepository(): TicketRepository
    {
        return new class($this->pdo) extends TicketRepository {
            private array $tickets = [];
            private array $comments = [];
            private int $autoId = 0;

            public function __construct(PDO $pdo) { parent::__construct($pdo); }

            public function insertTicket(
                string $ticketNumber,
                TicketType $type,
                ?int $catalogItemId,
                int $requesterId,
                ?int $assignedAgentId,
                string $title,
                string $description,
                string $category,
                TicketStatus $status,
                Impact $impact,
                Urgency $urgency,
                Priority $priority,
                ?array $customFields,
                DateTimeImmutable $nowUtc,
                int $serviceCenterId = 1,
            ): int {
                $this->autoId++;
                $this->tickets[$this->autoId] = [
                    'id'                => $this->autoId,
                    'ticket_number'     => $ticketNumber,
                    'type'              => $type->value,
                    'catalog_item_id'   => $catalogItemId,
                    'requester_id'      => $requesterId,
                    'assigned_agent_id' => $assignedAgentId,
                    'title'             => $title,
                    'description'       => $description,
                    'category'          => $category,
                    'status'            => $status->value,
                    'impact'            => $impact->value,
                    'urgency'           => $urgency->value,
                    'priority'          => $priority->value,
                    'custom_fields'     => $customFields ? json_encode($customFields) : null,
                    'version'           => 1,
                    'created_at'        => $nowUtc->format('Y-m-d H:i:s'),
                    'updated_at'        => $nowUtc->format('Y-m-d H:i:s'),
                    'service_center_id' => $serviceCenterId,
                    'external_alarm_id' => null,
                ];
                return $this->autoId;
            }

            public function updateExternalAlarmId(int $ticketId, ?string $externalAlarmId): void {
                if (isset($this->tickets[$ticketId])) {
                    $this->tickets[$ticketId]['external_alarm_id'] = $externalAlarmId;
                }
            }

            public function findOpenByExternalAlarmId(string $externalAlarmId, ?int $serviceCenterId = null): ?Ticket {
                foreach ($this->tickets as $row) {
                    if (($row['external_alarm_id'] ?? null) === $externalAlarmId
                        && !in_array($row['status'], ['resolved', 'closed'], true)
                        && ($serviceCenterId === null || (int) ($row['service_center_id'] ?? 0) === $serviceCenterId)) {
                        return $this->hydrateRow($row);
                    }
                }
                return null;
            }

            public function findById(int $id): ?Ticket {
                return isset($this->tickets[$id]) ? $this->hydrateRow($this->tickets[$id]) : null;
            }

            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int {
                $this->comments[] = [
                    'ticket_id' => $ticketId,
                    'author_id' => $authorId,
                    'content'   => $body,
                ];
                return count($this->comments);
            }

            private function hydrateRow(array $row): Ticket {
                return new Ticket(
                    id:                  (int) $row['id'],
                    ticketNumber:        (string) $row['ticket_number'],
                    type:                TicketType::from((string) $row['type']),
                    catalogItemId:       null,
                    catalogItemName:     null,
                    requesterId:         (int) $row['requester_id'],
                    requesterName:       'Requester User',
                    requesterDepartment: null,
                    assignedAgentId:     null,
                    assignedAgentName:   null,
                    masterTicketId:      null,
                    title:               (string) $row['title'],
                    description:         (string) $row['description'],
                    category:            (string) $row['category'],
                    status:              TicketStatus::from((string) $row['status']),
                    impact:              Impact::from((string) $row['impact']),
                    urgency:             Urgency::from((string) $row['urgency']),
                    priority:            Priority::from((string) $row['priority']),
                    customFields:        !empty($row['custom_fields']) ? json_decode($row['custom_fields'], true) : null,
                    resolutionSummary:   null,
                    version:             (int) $row['version'],
                    resolvedAt:          null,
                    closedAt:            null,
                    createdAt:           new DateTimeImmutable((string) $row['created_at']),
                    updatedAt:           new DateTimeImmutable((string) $row['updated_at']),
                    serviceCenterId:     (int) $row['service_center_id'],
                    serviceCenterName:   'IT Service Desk',
                    externalAlarmId:     $row['external_alarm_id'] ?? null,
                );
            }
        };
    }

    private function createMockCmdbRepository(): CmdbRepository
    {
        return new class($this->pdo) extends CmdbRepository {
            public array $linkedAssets = [];

            public function __construct(PDO $pdo) { parent::__construct($pdo); }

            public function findByNameOrHost(string $host): ?ConfigurationItem {
                if ($host === 'srv-db-01' || $host === '10.0.1.5') {
                    return ConfigurationItem::fromDatabaseRow([
                        'id'         => 42,
                        'ci_number'  => 'CI-2026-00042',
                        'name'       => 'srv-db-01',
                        'type'       => 'server',
                        'status'     => 'operational',
                        'ip_address' => '10.0.1.5',
                        'created_at' => '2026-01-01 00:00:00',
                        'updated_at' => '2026-01-01 00:00:00',
                    ]);
                }
                return null;
            }

            public function linkTicketToAsset(int $ticketId, int $ciId, string $impactType = 'affected'): int {
                $this->linkedAssets[] = ['ticket_id' => $ticketId, 'ci_id' => $ciId];
                return count($this->linkedAssets);
            }
        };
    }

    private function createMockAuditLogger(): AuditLoggerService
    {
        $mockAuditRepo = new class($this->pdo) extends AuditLogRepository {
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $nowUtc): int { return 1; }
        };

        return new AuditLoggerService($mockAuditRepo, $this->clock);
    }

    // =========================================================================
    // Assertion Helpers
    // =========================================================================

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $eStr = var_export($expected, true);
            $aStr = var_export($actual, true);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$eStr}, Erhalten: {$aStr})");
        }
    }

    private function assertNotNull(mixed $val, string $message): void
    {
        $this->assertions++;
        if ($val === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }

    private function assertNull(mixed $val, string $message): void
    {
        $this->assertions++;
        if ($val !== null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist nicht null)");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} ('{$needle}' nicht in '{$haystack}')");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new WebhookEventAutomationTest())->runAll();
}
