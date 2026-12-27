<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\DemoMode;
use App\DTOs\CreateIrmProvisioningConnectorDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateIrmProvisioningConnectorDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\Impact;
use App\Enums\IrmAssignmentType;
use App\Enums\IrmConnectorAuthType;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\IrmRiskLevel;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\IrmEntitlement;
use App\Models\IrmProvisioningConnector;
use App\Models\IrmProvisioningQueueItem;
use App\Models\IrmUserEntitlement;
use App\Models\OrgPosition;
use App\Models\UserPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use App\Repositories\IrmRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\DatabaseMigrationService;
use App\Services\IrmProvisioningConnectorService;
use App\Services\IrmProvisioningService;
use App\Services\IrmService;
use DateTimeImmutable;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
require_once dirname(__DIR__, 2) . '/app/Core/View.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit-Tests für F-100: IRM-Ergonomie, Anwendungs-Provisionierungs-Konnektoren (Webhooks),
 * Vorlagen-Bearbeitung, Bulk-Rezertifizierungs-Fix & manueller Queue-Fallback mit Ticket-Verlinkung.
 */
final class IrmUsabilityAndConnectorsTest
{
    private string $rootDir;
    private int $assertions = 0;
    private PDO $pdo;
    private ClockInterface $clock;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        if (getenv('APP_KEY') === false && !isset($_ENV['APP_KEY'])) {
            $testKey = 'f100-unit-test-key-32-bytes-minimum-1234';
            putenv('APP_KEY=' . $testKey);
            $_ENV['APP_KEY'] = $testKey;
        }
        $this->rootDir = dirname(__DIR__, 2);
        $this->pdo = new class extends PDO {
            public bool $inTx = false;
            public int $commits = 0;
            public int $rollbacks = 0;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; $this->commits++; return true; }
            public function rollBack(): bool { $this->inTx = false; $this->rollbacks++; return true; }
            public function inTransaction(): bool { return $this->inTx; }
        };
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-22 10:30:00', new \DateTimeZone('UTC'));
            }
        };
    }

    public function runAll(): void
    {
        $this->testRequestCiFilteringAndControllerLogic();
        $this->testPositionBlueprintMandatoryCommentAndDeltaAudit();
        $this->testProvisioningConnectorCrudSecurityAndAntiRebinding();
        $this->testProvisioningConnectorWebhookDispatchAndTest();
        $this->testWebhookQueueProcessingAndMissingConnectorFailClosed();
        $this->testConvertFailedQueueJobToManualAndDirectManualTicketLink();
        $this->testStaleProcessingAutoRecoveryAndManualResetStuckJob();
        $this->testCertificationBulkCheckboxDeduplicationAndJsLoader();
        $this->testTemplatesEditUiDemoModeAndTransferOrder();

        echo "✅ [OK] IrmUsabilityAndConnectorsTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion failed: %s (expected %s, got %s)',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function testRequestCiFilteringAndControllerLogic(): void
    {
        $controllerSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Irm/AccessRequestController.php');
        $viewSrc = (string) file_get_contents($this->rootDir . '/views/irm/request_index.php');

        $this->assert(
            str_contains($controllerSrc, '$ciIdsWithEntitlements[$ent->ciId] = true;'),
            'AccessRequestController filtert CIs anhand aktiver Berechtigungen'
        );
        $this->assert(
            str_contains($controllerSrc, '!isset($ciIdsWithEntitlements[$selectedCiId])'),
            'AccessRequestController setzt ungültige ci_id-Vorauswahl ohne aktive Berechtigungen zurück'
        );
        $this->assert(
            str_contains($viewSrc, "irm.request.no_cis_available"),
            'request_index.php zeigt klaren Hinweis, wenn kein CI aktive Berechtigungen besitzt'
        );
    }

    private function testPositionBlueprintMandatoryCommentAndDeltaAudit(): void
    {
        $now = $this->clock->now();
        $position = new OrgPosition(
            id: 5,
            name: 'Buchhaltung',
            code: 'POS-FIN-01',
            description: null,
            department: 'Finanzen',
            supervisorPositionId: null,
            isActive: true,
            createdAt: $now,
            updatedAt: $now,
        );
        $ent1 = new IrmEntitlement(
            id: 101, ciId: 10, name: 'SAP Lesen', identifier: 'SAP_READ', description: null,
            riskLevel: IrmRiskLevel::LOW, isAutoProvisionable: false, provisioningType: IrmProvisioningType::MANUAL_TICKET,
            provisioningTarget: null, isActive: true, createdAt: $now, updatedAt: $now, ciName: 'SAP ERP'
        );
        $ent2 = new IrmEntitlement(
            id: 102, ciId: 10, name: 'SAP Buchen', identifier: 'SAP_POST', description: null,
            riskLevel: IrmRiskLevel::HIGH, isAutoProvisionable: true, provisioningType: IrmProvisioningType::WEBHOOK,
            provisioningTarget: 'ROLE_POST', isActive: true, createdAt: $now, updatedAt: $now, ciName: 'SAP ERP'
        );

        $syncedIds = [];
        $irmRepo = new class($this->pdo, $position, [$ent1, $ent2], $syncedIds) extends IrmRepository {
            public array $synced = [];
            public function __construct(
                PDO $pdo,
                private OrgPosition $pos,
                private array $ents,
                array &$syncedRef
            ) {
                parent::__construct($pdo);
            }
            public function findPositionById(int $id): ?OrgPosition { return $id === $this->pos->id ? $this->pos : null; }
            public function findEntitlementIdsForPosition(int $positionId): array { return [101]; }
            public function findAllEntitlements(bool $onlyActive = false, ?int $limit = null, int $offset = 0): array { return $this->ents; }
            public function syncPositionEntitlements(int $positionId, array $entitlementIds): void { $this->synced = $entitlementIds; }
        };

        $recordedAudits = [];
        $auditRepo = new class($this->pdo, $recordedAudits) extends AuditLogRepository {
            public array $logs = [];
            public function __construct(PDO $pdo, array &$ref) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };

        $service = new IrmService(
            pdo:              $this->pdo,
            irmRepository:    $irmRepo,
            ticketRepository: new TicketRepository($this->pdo),
            cmdbRepository:   new CmdbRepository($this->pdo),
            userRepository:   new UserRepository($this->pdo),
            auditLogger:      new AuditLoggerService($auditRepo, $this->clock),
            clock:            $this->clock,
        );

        // 1. Leerer oder zu kurzer Kommentar muss abgelehnt werden
        $rejected = false;
        try {
            $service->syncPositionEntitlements(5, [102], 1, '127.0.0.1', 'Test', 'abc');
        } catch (ValidationException) {
            $rejected = true;
        }
        $this->assert($rejected, 'syncPositionEntitlements lehnt Kommentar unter 5 Zeichen ab');
        $this->assertSame(0, count($auditRepo->logs), 'Kein Audit-Log bei abgelehnter Sollkonzept-Änderung');

        // 2. Gültiger Kommentar speichert Delta, Labels und Kommentar revisionssicher im Audit-Log
        $service->syncPositionEntitlements(5, [102], 7, '10.0.0.5', 'PHPUnit', 'Freigabe durch Fachbereich laut Ticket #42');
        $this->assertSame([102], $irmRepo->synced, 'Neue Soll-Berechtigungen wurden synchronisiert');
        $this->assertSame(1, count($auditRepo->logs), 'Genau 1 Audit-Log-Eintrag erzeugt');

        /** @var RecordAuditLogDto $log */
        $log = $auditRepo->logs[0];
        $this->assertSame('irm_sollkonzept_updated', $log->action, 'Audit-Aktion ist irm_sollkonzept_updated');
        $this->assertSame([102], $log->newValues['added_entitlement_ids'] ?? [], 'Hinzugefügte Entitlement-ID erfasst');
        $this->assertSame([101], $log->newValues['removed_entitlement_ids'] ?? [], 'Entfernte Entitlement-ID erfasst');
        $this->assertSame(['SAP ERP: SAP Buchen (SAP_POST)'], $log->newValues['added_labels'] ?? [], 'Hinzugefügtes Label erfasst');
        $this->assertSame(['SAP ERP: SAP Lesen (SAP_READ)'], $log->newValues['removed_labels'] ?? [], 'Entferntes Label erfasst');
        $this->assertSame('Freigabe durch Fachbereich laut Ticket #42', $log->newValues['comment'] ?? '', 'Kommentar im Audit-Log gespeichert');

        // 3. View enthält Anwendungsfilter, Pflichtkommentar und Änderungshistorie
        $posView = (string) file_get_contents($this->rootDir . '/views/irm/positions_show.php');
        $this->assert(str_contains($posView, 'data-irm-blueprint-filter="true"'), 'positions_show.php enthält Anwendungsfilter');
        $this->assert(str_contains($posView, 'name="comment"') && str_contains($posView, 'required'), 'positions_show.php enthält Pflichtkommentar');
        $this->assert(str_contains($posView, 'irm.positions_show.history_heading'), 'positions_show.php rendert die Änderungshistorie');
    }

    private function testProvisioningConnectorCrudSecurityAndAntiRebinding(): void
    {
        $now = $this->clock->now();
        $ci = new ConfigurationItem(
            id: 12, ciNumber: 'CI-SAP-01', name: 'SAP ERP', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL,
            ownerId: 1, ownerName: 'Owner', location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now
        );

        $store = [];
        $connRepo = $this->createInMemoryConnectorRepo($store, $ci);
        $cmdbRepo = $this->createMockCmdbRepo([12 => $ci]);
        $auditLogs = [];
        $auditRepo = $this->createInMemoryAuditRepo($auditLogs);

        $service = new IrmProvisioningConnectorService(
            pdo:                 $this->pdo,
            connectorRepository: $connRepo,
            cmdbRepository:      $cmdbRepo,
            auditLogger:         new AuditLoggerService($auditRepo, $this->clock),
            clock:               $this->clock,
        );

        // 1. SSRF-Schutz gegen Cloud-Metadaten & Loopback
        $ssrfBlocked = false;
        try {
            $service->createConnector(new CreateIrmProvisioningConnectorDto(
                name: 'Evil Metadata',
                ciId: 12,
                targetUrl: 'http://169.254.169.254/latest/meta-data/',
                httpMethod: 'POST',
                authType: IrmConnectorAuthType::NONE,
            ), 1);
        } catch (ValidationException) {
            $ssrfBlocked = true;
        }
        $this->assert($ssrfBlocked, 'SSRF gegen Cloud-Metadaten (169.254.169.254) wird blockiert');

        // 2. Header-Injection-Schutz bei API-Key-Header
        $headerBlocked = false;
        try {
            $service->createConnector(new CreateIrmProvisioningConnectorDto(
                name: 'Bad Header',
                ciId: 12,
                targetUrl: 'https://api.example.org/provision',
                httpMethod: 'POST',
                authType: IrmConnectorAuthType::API_KEY_HEADER,
                authHeaderName: "X-Key\r\nEvil: 1",
                authSecret: 'super-secret',
            ), 1);
        } catch (ValidationException) {
            $headerBlocked = true;
        }
        $this->assert($headerBlocked, 'CRLF im Auth-Header-Namen wird abgelehnt');

        // 3. Erfolgreiche Anlage verschlüsselt Secret und protokolliert kein Klartext-Secret im Audit-Log
        $created = $service->createConnector(new CreateIrmProvisioningConnectorDto(
            name: 'SAP Webhook',
            ciId: 12,
            targetUrl: 'https://api.example.org/sap/provision',
            httpMethod: 'POST',
            authType: IrmConnectorAuthType::BEARER,
            authSecret: 'my-top-secret-token-123',
            timeoutSeconds: 12,
        ), 1);
        $this->assert($created->hasSecret(), 'Konnektor meldet hinterlegtes Secret');
        $this->assert($created->authSecretEncrypted !== 'my-top-secret-token-123', 'Secret wird verschlüsselt gespeichert');
        $this->assertSame('my-top-secret-token-123', Crypto::decrypt($created->authSecretEncrypted), 'Secret lässt sich via Crypto::decrypt entschlüsseln');
        $auditJson = json_encode($auditLogs[0]->newValues ?? []);
        $this->assert(!str_contains((string) $auditJson, 'my-top-secret-token-123'), 'Klartext-Secret landet niemals im Audit-Log');

        // 4. Anti-Credential-Rebinding: URL-Änderung ohne erneute Secret-Eingabe wird strikt blockiert
        $rebindingBlocked = false;
        try {
            $service->updateConnector(new UpdateIrmProvisioningConnectorDto(
                id: $created->id,
                name: 'SAP Webhook',
                ciId: 12,
                targetUrl: 'https://attacker.example.net/steal',
                httpMethod: 'POST',
                authType: IrmConnectorAuthType::BEARER,
                authSecret: null,
            ), 1);
        } catch (ValidationException) {
            $rebindingBlocked = true;
        }
        $this->assert($rebindingBlocked, 'Anti-Credential-Rebinding blockiert URL-Änderung ohne erneutes Secret');

        // 5. Metadaten-Update bei gleicher Ziel-URL behält bestehendes verschlüsseltes Secret bei
        $updated = $service->updateConnector(new UpdateIrmProvisioningConnectorDto(
            id: $created->id,
            name: 'SAP Webhook Prod',
            ciId: 12,
            targetUrl: 'https://api.example.org/sap/provision',
            httpMethod: 'PUT',
            authType: IrmConnectorAuthType::BEARER,
            authSecret: null,
            timeoutSeconds: 15,
            isActive: true,
        ), 1);
        $this->assertSame('SAP Webhook Prod', $updated->name, 'Konnektorname aktualisiert');
        $this->assertSame('PUT', $updated->httpMethod, 'HTTP-Methode aktualisiert');
        $this->assertSame('my-top-secret-token-123', Crypto::decrypt($updated->authSecretEncrypted), 'Secret bei unveränderter URL erhalten');
    }

    private function testProvisioningConnectorWebhookDispatchAndTest(): void
    {
        $now = $this->clock->now();
        $ci = new ConfigurationItem(
            id: 12, ciNumber: 'CI-SAP-01', name: 'SAP ERP', type: CiType::SOFTWARE, status: CiStatus::OPERATIONAL,
            ownerId: 1, ownerName: 'Owner', location: null, ipAddress: null, attributes: null, createdAt: $now, updatedAt: $now
        );

        $store = [];
        $connRepo = $this->createInMemoryConnectorRepo($store, $ci);
        $cmdbRepo = $this->createMockCmdbRepo([12 => $ci]);
        $auditLogs = [];
        $auditRepo = $this->createInMemoryAuditRepo($auditLogs);

        $capturedRequests = [];
        $transport = static function (string $url, string $method, array $headers, string $body, int $timeout, array $safe) use (&$capturedRequests): array {
            $capturedRequests[] = [
                'url'     => $url,
                'method'  => $method,
                'headers' => $headers,
                'body'    => $body,
                'timeout' => $timeout,
            ];
            return ['success' => true, 'http_code' => 202, 'error' => null, 'response_body' => '{"ok":true}'];
        };

        $service = new IrmProvisioningConnectorService(
            pdo:                 $this->pdo,
            connectorRepository: $connRepo,
            cmdbRepository:      $cmdbRepo,
            auditLogger:         new AuditLoggerService($auditRepo, $this->clock),
            clock:               $this->clock,
            httpTransport:       $transport,
        );

        $conn = $service->createConnector(new CreateIrmProvisioningConnectorDto(
            name: 'n8n HMAC Gateway',
            ciId: 12,
            targetUrl: 'https://hooks.example.org/irm',
            httpMethod: 'POST',
            authType: IrmConnectorAuthType::HMAC_SHA256,
            authSecret: 'hmac-signing-key-999',
        ), 1);

        // 1. Live-Verbindungstest
        $testRes = $service->testConnector($conn->id, 1);
        $this->assertSame(true, $testRes['success'], 'Verbindungstest erfolgreich');
        $this->assertSame(202, $testRes['http_code'], 'HTTP 202 zurückgemeldet');
        $reloaded = $connRepo->findById($conn->id);
        $this->assertSame('ok', $reloaded?->lastTestStatus, 'Teststatus ok am Konnektor gespeichert');

        // 2. Provisionierungs-Dispatch inkl. HMAC-SHA256-Signatur prüfen
        $qItem = new IrmProvisioningQueueItem(
            id: 77, userEntitlementId: 501, action: IrmQueueAction::GRANT, status: IrmQueueStatus::PENDING,
            attempts: 0, errorMessage: null, scheduledAt: $now, processedAt: null, createdAt: $now,
            userId: 9, userName: 'Anna Beispiel', userEmail: 'anna@example.org', userLdapDn: null,
            entitlementName: 'SAP Admin', entitlementIdentifier: 'SAP_ADM',
            provisioningType: IrmProvisioningType::WEBHOOK, provisioningTarget: 'ROLE_SAP_ADM',
            ciId: 12, ciName: 'SAP ERP', provisioningConnectorId: $conn->id
        );

        $dispatchRes = $service->dispatchProvisioningRequest($conn, $qItem);
        $this->assertSame(202, $dispatchRes['http_code'], 'Provisioning-Webhook lieferte HTTP 202');

        $lastReq = end($capturedRequests);
        $expectedSig = 'X-ServiceAnker-Signature: sha256=' . hash_hmac('sha256', $lastReq['body'], 'hmac-signing-key-999');
        $this->assert(in_array($expectedSig, $lastReq['headers'], true), 'Korrekte HMAC-SHA256-Signatur im Header gesendet');
        $decodedBody = json_decode($lastReq['body'], true);
        $this->assertSame('irm.provisioning.grant', $decodedBody['event'] ?? null, 'Event-Name irm.provisioning.grant im Payload');
        $this->assertSame('ROLE_SAP_ADM', $decodedBody['entitlement']['provisioning_target'] ?? null, 'provisioning_target im Payload');

        // 3. Fail-Closed bei beschädigtem Chiffretext (kein Fallback auf Klartext!)
        $corrupted = new IrmProvisioningConnector(
            id: 99, name: 'Corrupted', ciId: 12, targetUrl: 'https://hooks.example.org/irm', httpMethod: 'POST',
            authType: IrmConnectorAuthType::BEARER, authHeaderName: null, authSecretEncrypted: 'not-valid-base64-ciphertext',
            timeoutSeconds: 10, isActive: true, lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
            createdAt: $now, updatedAt: $now
        );
        $decryptFailed = false;
        try {
            $service->dispatchProvisioningRequest($corrupted, $qItem);
        } catch (RuntimeException) {
            $decryptFailed = true;
        }
        $this->assert($decryptFailed, 'Beschädigtes Secret bricht strikt fail-closed ab');
    }

    private function testWebhookQueueProcessingAndMissingConnectorFailClosed(): void
    {
        $now = $this->clock->now();
        $qItem = new IrmProvisioningQueueItem(
            id: 88, userEntitlementId: 601, action: IrmQueueAction::GRANT, status: IrmQueueStatus::PENDING,
            attempts: 2, errorMessage: null, scheduledAt: $now, processedAt: null, createdAt: $now,
            userId: 9, userName: 'Max', userEmail: 'max@example.org', userLdapDn: null,
            entitlementName: 'CRM Admin', entitlementIdentifier: 'CRM_ADM',
            provisioningType: IrmProvisioningType::WEBHOOK, provisioningTarget: 'CRM_ADM',
            ciId: 99, ciName: 'CRM Cloud'
        );

        $updatedStatuses = [];
        $irmRepo = new class($this->pdo, [$qItem], $updatedStatuses) extends IrmRepository {
            public array $statusHistory = [];
            public function __construct(PDO $pdo, private array $pending, array &$ref) { parent::__construct($pdo); }
            public function findStaleProcessingQueueItems(DateTimeImmutable $cutoffUtc, int $limit = 50): array { return []; }
            public function findPendingQueueItems(int $limit = 50): array { return $this->pending; }
            public function claimQueueItemForProcessing(int $id, ?DateTimeImmutable $nowUtc = null): bool {
                $this->statusHistory[] = ['id' => $id, 'status' => IrmQueueStatus::PROCESSING, 'attempts' => 0, 'error' => null];
                return true;
            }
            public function updateQueueItemStatus(int $id, IrmQueueStatus $status, int $attempts, ?string $errorMessage, ?DateTimeImmutable $processedAt = null): void {
                $this->statusHistory[] = ['id' => $id, 'status' => $status, 'attempts' => $attempts, 'error' => $errorMessage];
            }
        };

        $auditLogs = [];
        $provService = new IrmProvisioningService(
            pdo:              $this->pdo,
            irmRepository:    $irmRepo,
            ticketRepository: new TicketRepository($this->pdo),
            auditLogger:      new AuditLoggerService($this->createInMemoryAuditRepo($auditLogs), $this->clock),
            clock:            $this->clock,
            connectorService: null,
        );

        $res = $provService->processBatch(10);
        $this->assertSame(1, $res['failed'], 'Webhook-Job ohne konfigurierten Konnektor schlägt fehl statt stillem No-Op');
        $lastStatus = end($irmRepo->statusHistory);
        $this->assertSame(IrmQueueStatus::FAILED, $lastStatus['status'], 'Nach 3. Versuch wechselt Webhook-Job in Status FAILED');
    }

    private function testConvertFailedQueueJobToManualAndDirectManualTicketLink(): void
    {
        $now = $this->clock->now();
        $failedLdapJob = new IrmProvisioningQueueItem(
            id: 55, userEntitlementId: 701, action: IrmQueueAction::GRANT, status: IrmQueueStatus::FAILED,
            attempts: 3, errorMessage: 'LDAP-DN für Benutzer konnte nicht ermittelt werden.',
            scheduledAt: $now, processedAt: null, createdAt: $now,
            userId: 15, userName: 'Lena Test', userEmail: 'lena@example.org', userLdapDn: null,
            entitlementName: 'VPN Zugang', entitlementIdentifier: 'SG_VPN',
            provisioningType: IrmProvisioningType::LDAP_GROUP, provisioningTarget: 'CN=SG_VPN,DC=corp,DC=local',
            ciId: 20, ciName: 'VPN Gateway', accessManagerId: null, accessManagerPositionId: 44
        );

        $holder = new UserPosition(
            id: 1, userId: 33, positionId: 44, isPrimary: true, validFrom: '2026-01-01', validUntil: null,
            createdAt: $now, userName: 'Access Manager'
        );

        $irmRepo = new class($this->pdo, $failedLdapJob, [$holder]) extends IrmRepository {
            public array $linkedTickets = [];
            public array $queueStatuses = [];
            public array $entStatuses = [];
            public function __construct(PDO $pdo, private IrmProvisioningQueueItem $item, private array $holders) { parent::__construct($pdo); }
            public function findQueueItemById(int $id): ?IrmProvisioningQueueItem { return $id === $this->item->id ? $this->item : null; }
            public function findUsersByPosition(int $positionId, bool $onlyActive = true): array { return $positionId === 44 ? $this->holders : []; }
            public function linkManualTicketToQueueItem(int $id, int $ticketId): void { $this->linkedTickets[$id] = $ticketId; }
            public function updateQueueItemStatus(int $id, IrmQueueStatus $status, int $attempts, ?string $errorMessage, ?DateTimeImmutable $processedAt = null): void {
                $this->queueStatuses[$id] = $status;
            }
            public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void { $this->entStatuses[$id] = $status; }
        };

        $ticketRepo = new class($this->pdo) extends TicketRepository {
            public array $inserted = [];
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId, ?int $assignedAgentId,
                string $title, string $description, string $category, TicketStatus $status, Impact $impact,
                Urgency $urgency, Priority $priority, ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1,
                ?int $affectedCiId = null, ?int $problemId = null
            ): int {
                $id = count($this->inserted) + 900;
                $this->inserted[$id] = ['title' => $title, 'description' => $description, 'custom_fields' => $customFields, 'assigned' => $assignedAgentId];
                return $id;
            }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $nowUtc): string { return 'IRM#2026-12-22-001'; }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
        };

        $auditLogs = [];
        $provService = new IrmProvisioningService(
            pdo:              $this->pdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            auditLogger:      new AuditLoggerService($this->createInMemoryAuditRepo($auditLogs), $this->clock),
            clock:            $this->clock,
        );

        $ticketInfo = $provService->convertFailedJobToManual(55, 1, '127.0.0.1', 'PHPUnit');
        $this->assertSame(900, $ticketInfo['ticket_id'], 'Manuelles Ticket #900 erzeugt');
        $this->assertSame('IRM#2026-12-22-001', $ticketInfo['ticket_number'], 'Ticketnummer zurückgegeben');
        $this->assertSame(900, $irmRepo->linkedTickets[55] ?? null, 'manual_ticket_id am Queue-Job #55 verlinkt');
        $this->assertSame(IrmQueueStatus::COMPLETED, $irmRepo->queueStatuses[55] ?? null, 'Queue-Job #55 auf COMPLETED gesetzt');
        $this->assertSame(IrmEntitlementStatus::ACTIVE, $irmRepo->entStatuses[701] ?? null, 'User-Entitlement auf ACTIVE gesetzt');
        $this->assertSame(33, $ticketRepo->inserted[900]['assigned'] ?? null, 'Berechtigungsmanager über access_manager_position_id (#44 -> User #33) direkt via insertTicket zugewiesen');
        $this->assert(
            !str_contains((string) file_get_contents($this->rootDir . '/app/Services/IrmProvisioningService.php'), '->assignTicket('),
            'IrmProvisioningService ruft kein undefiniertes TicketRepository::assignTicket() auf'
        );
        $this->assert(
            str_contains((string) file_get_contents($this->rootDir . '/views/irm/queue_index.php'), 'irm-queue-table'),
            'queue_index.php nutzt das kompakte 6-Spalten-Layout (.irm-queue-table)'
        );
        $this->assert(
            str_contains($ticketRepo->inserted[900]['description'], 'LDAP-DN für Benutzer konnte nicht ermittelt werden.'),
            'Ursprüngliche Fehlermeldung wird im manuellen Ticket dokumentiert'
        );
        $this->assertSame('irm_provisioning_converted_manual', $auditLogs[0]->action ?? null, 'Audit-Log irm_provisioning_converted_manual geschrieben');
    }

    private function testStaleProcessingAutoRecoveryAndManualResetStuckJob(): void
    {
        $now = $this->clock->now();
        $oldScheduled = $now->modify('-30 minutes');

        $stalePendingManual = new IrmProvisioningQueueItem(
            id: 301, userEntitlementId: 901, action: IrmQueueAction::GRANT, status: IrmQueueStatus::PROCESSING,
            attempts: 1, errorMessage: null, scheduledAt: $oldScheduled, processedAt: null, createdAt: $oldScheduled,
            userId: 15, userName: 'Lena Test', userEmail: 'lena@example.org', userLdapDn: null,
            entitlementName: 'SAP Zahlungsfreigabe', entitlementIdentifier: 'SAP_PAYMENT_RELEASE',
            provisioningType: IrmProvisioningType::MANUAL_TICKET, provisioningTarget: null,
            ciId: 20, ciName: 'SAP ERP', accessManagerId: 33
        );
        $staleAlreadyActive = new IrmProvisioningQueueItem(
            id: 302, userEntitlementId: 902, action: IrmQueueAction::GRANT, status: IrmQueueStatus::PROCESSING,
            attempts: 1, errorMessage: null, scheduledAt: $oldScheduled, processedAt: null, createdAt: $oldScheduled,
            userId: 15, userName: 'Lena Test', userEmail: 'lena@example.org', userLdapDn: null,
            entitlementName: 'SAP Anzeige', entitlementIdentifier: 'SAP_FI_DISPLAY',
            provisioningType: IrmProvisioningType::MANUAL_TICKET, provisioningTarget: null,
            ciId: 20, ciName: 'SAP ERP', accessManagerId: 33
        );
        $completedJob = new IrmProvisioningQueueItem(
            id: 303, userEntitlementId: 902, action: IrmQueueAction::GRANT, status: IrmQueueStatus::COMPLETED,
            attempts: 1, errorMessage: null, scheduledAt: $oldScheduled, processedAt: $now, createdAt: $oldScheduled
        );

        $uePending = new IrmUserEntitlement(
            901, 15, 100, IrmAssignmentType::DIRECT_EXCEPTION, null, null,
            IrmEntitlementStatus::PENDING_PROVISIONING, '2026-12-01', null, null, null, $oldScheduled, $oldScheduled
        );
        $ueActive = new IrmUserEntitlement(
            902, 15, 101, IrmAssignmentType::DIRECT_EXCEPTION, null, null,
            IrmEntitlementStatus::ACTIVE, '2026-12-01', null, null, null, $oldScheduled, $oldScheduled
        );

        $irmRepo = new class($this->pdo, [301 => $stalePendingManual, 302 => $staleAlreadyActive, 303 => $completedJob], [901 => $uePending, 902 => $ueActive]) extends IrmRepository {
            /** @var array<int, array{status: IrmQueueStatus, error: ?string}> */
            public array $resetResults = [];
            /** @var array<int, IrmQueueStatus> */
            public array $finalStatuses = [];
            /** @var array<int, int> */
            public array $linkedTickets = [];
            /** @var array<int, IrmEntitlementStatus> */
            public array $entStatuses = [];

            /**
             * @param array<int, IrmProvisioningQueueItem> $items
             * @param array<int, IrmUserEntitlement> $ues
             */
            public function __construct(PDO $pdo, public array $items, private array $ues) { parent::__construct($pdo); }
            public function findQueueItemById(int $id): ?IrmProvisioningQueueItem { return $this->items[$id] ?? null; }
            public function findUserEntitlementById(int $id): ?IrmUserEntitlement { return $this->ues[$id] ?? null; }
            public function findStaleProcessingQueueItems(DateTimeImmutable $cutoffUtc, int $limit = 50): array {
                return array_values(array_filter(
                    $this->items,
                    static fn(IrmProvisioningQueueItem $i): bool => $i->status === IrmQueueStatus::PROCESSING && $i->scheduledAt <= $cutoffUtc
                ));
            }
            public function findPendingQueueItems(int $limit = 50): array {
                return array_values(array_filter(
                    $this->items,
                    static fn(IrmProvisioningQueueItem $i): bool => $i->status === IrmQueueStatus::PENDING
                ));
            }
            public function claimQueueItemForProcessing(int $id, ?DateTimeImmutable $nowUtc = null): bool {
                $item = $this->items[$id] ?? null;
                if ($item === null || $item->status !== IrmQueueStatus::PENDING) {
                    return false;
                }
                $this->items[$id] = new IrmProvisioningQueueItem(
                    $item->id, $item->userEntitlementId, $item->action, IrmQueueStatus::PROCESSING,
                    $item->attempts, null, $nowUtc ?? $item->scheduledAt, null, $item->createdAt,
                    $item->userId, $item->userName, $item->userEmail, $item->userLdapDn,
                    $item->entitlementName, $item->entitlementIdentifier, $item->provisioningType,
                    $item->provisioningTarget, $item->ciId, $item->ciName, $item->accessManagerId
                );
                return true;
            }
            public function resetStuckProcessingQueueItem(int $id, IrmQueueStatus $targetStatus, ?string $errorMessage, ?DateTimeImmutable $nowUtc = null): int {
                $item = $this->items[$id] ?? null;
                if ($item === null || $item->status !== IrmQueueStatus::PROCESSING) {
                    return 0;
                }
                $this->resetResults[$id] = ['status' => $targetStatus, 'error' => $errorMessage];
                $this->items[$id] = new IrmProvisioningQueueItem(
                    $item->id, $item->userEntitlementId, $item->action, $targetStatus,
                    $item->attempts, $errorMessage, $nowUtc ?? $item->scheduledAt, null, $item->createdAt,
                    $item->userId, $item->userName, $item->userEmail, $item->userLdapDn,
                    $item->entitlementName, $item->entitlementIdentifier, $item->provisioningType,
                    $item->provisioningTarget, $item->ciId, $item->ciName, $item->accessManagerId
                );
                return 1;
            }
            public function linkManualTicketToQueueItem(int $id, int $ticketId): void { $this->linkedTickets[$id] = $ticketId; }
            public function updateQueueItemStatus(int $id, IrmQueueStatus $status, int $attempts, ?string $errorMessage, ?DateTimeImmutable $processedAt = null): void {
                $this->finalStatuses[$id] = $status;
            }
            public function updateUserEntitlementStatus(int $id, IrmEntitlementStatus $status): void { $this->entStatuses[$id] = $status; }
        };

        $ticketRepo = new class($this->pdo) extends TicketRepository {
            public int $count = 0;
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId, ?int $assignedAgentId,
                string $title, string $description, string $category, TicketStatus $status, Impact $impact,
                Urgency $urgency, Priority $priority, ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1,
                ?int $affectedCiId = null, ?int $problemId = null
            ): int {
                $this->count++;
                return 1200 + $this->count;
            }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $nowUtc): string { return 'IRM#2026-12-22-099'; }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
        };

        $auditLogs = [];
        $provService = new IrmProvisioningService(
            pdo:              $this->pdo,
            irmRepository:    $irmRepo,
            ticketRepository: $ticketRepo,
            auditLogger:      new AuditLoggerService($this->createInMemoryAuditRepo($auditLogs), $this->clock),
            clock:            $this->clock,
        );

        // 1. Automatische Stale-Recovery im processBatch(): #301 -> PENDING -> verarbeitet & COMPLETED; #302 (bereits ACTIVE) -> FAILED (SA-H06)
        $res = $provService->processBatch(10);
        $this->assertSame(IrmQueueStatus::PENDING, $irmRepo->resetResults[301]['status'] ?? null, 'Verwaister Job #301 mit pending_provisioning wird automatisch auf PENDING zurückgesetzt');
        $this->assertSame(IrmQueueStatus::FAILED, $irmRepo->resetResults[302]['status'] ?? null, 'SA-H06: Verwaister Job #302 mit bereits aktiver Berechtigung wird auf FAILED statt PENDING gesetzt');
        $this->assertSame(1, $res['processed'], 'Genau der gültige wiederhergestellte Job #301 wird verarbeitet');
        $this->assertSame(1, $res['manual_tickets'], 'Manuelles Ticket für wiederhergestellten Job #301 erzeugt');
        $this->assertSame(IrmQueueStatus::COMPLETED, $irmRepo->finalStatuses[301] ?? null, 'Job #301 schließt nach Ticket-Erstellung mit COMPLETED ab');
        $this->assertSame(1201, $irmRepo->linkedTickets[301] ?? null, 'Manuelles Ticket #1201 an Job #301 verlinkt');

        // 2. Manueller Reset: Zurücksetzen auf PROCESSING für gezielte Tests von resetStuckProcessingJob()
        $irmRepo->items[301] = $stalePendingManual;
        $irmRepo->items[302] = $staleAlreadyActive;
        $tmpLockBase = sys_get_temp_dir() . '/sa_irm_reset_test_' . bin2hex(random_bytes(4));
        @mkdir($tmpLockBase . '/storage/locks', 0775, true);

        try {
            // 2a. Abgeschlossener Job darf nicht zurückgesetzt werden
            $blockedCompleted = false;
            try {
                $provService->resetStuckProcessingJob(303, 1, '127.0.0.1', 'Test', $tmpLockBase);
            } catch (ValidationException) {
                $blockedCompleted = true;
            }
            $this->assert($blockedCompleted, 'resetStuckProcessingJob blockiert abgeschlossene Jobs');

            // 2b. Gültiger hängender Job -> PENDING + Audit-Log
            $status301 = $provService->resetStuckProcessingJob(301, 1, '127.0.0.1', 'Test', $tmpLockBase);
            $this->assertSame(IrmQueueStatus::PENDING, $status301, 'Manueller Reset setzt hängenden Job #301 auf PENDING zurück');

            // 2c. Mismatch-Job (Berechtigung bereits ACTIVE) -> FAILED (SA-H06)
            $status302 = $provService->resetStuckProcessingJob(302, 1, '127.0.0.1', 'Test', $tmpLockBase);
            $this->assertSame(IrmQueueStatus::FAILED, $status302, 'SA-H06: Manueller Reset markiert Job #302 mit aktiver Berechtigung als FAILED');

            // 2d. Aktiver Worker-Lock blockiert manuellen Reset fail-closed
            $irmRepo->items[301] = $stalePendingManual;
            $lockFile = $tmpLockBase . '/storage/locks/cron_irm_provision.lock';
            $holderScript = sprintf(
                '$f = fopen(%s, "c+"); flock($f, LOCK_EX); echo "LOCKED\n"; fflush(STDOUT); fgets(STDIN); flock($f, LOCK_UN); fclose($f);',
                var_export($lockFile, true)
            );
            $proc = proc_open([PHP_BINARY ?: 'php', '-r', $holderScript], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $this->assert(is_resource($proc) && fgets($pipes[1]) === "LOCKED\n", 'Test-Kindprozess hält cron_irm_provision.lock');
            try {
                $blockedRunning = false;
                try {
                    $provService->resetStuckProcessingJob(301, 1, '127.0.0.1', 'Test', $tmpLockBase);
                } catch (ValidationException) {
                    $blockedRunning = true;
                }
                $this->assert($blockedRunning, 'resetStuckProcessingJob verweigert Eingriff bei aktivem cron_irm_provision-Worker');
            } finally {
                fwrite($pipes[0], "DONE\n");
                fclose($pipes[0]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
            }
        } finally {
            @unlink($tmpLockBase . '/storage/locks/cron_irm_provision.lock');
            @rmdir($tmpLockBase . '/storage/locks');
            @rmdir($tmpLockBase . '/storage');
            @rmdir($tmpLockBase);
        }

        // 3. View-Prüfung: queue_index.php bietet reset-stuck für PROCESSING und keinen Retry-Button für PENDING
        $queueView = (string) file_get_contents($this->rootDir . '/views/irm/queue_index.php');
        $this->assert(str_contains($queueView, '/reset-stuck'), 'queue_index.php enthält Reset-Formular für hängende processing-Jobs');
        $this->assert(
            !str_contains($queueView, 'IrmQueueStatus::FAILED || $item->status === \App\Enums\IrmQueueStatus::PENDING'),
            'queue_index.php zeigt keinen fehlerhaften Wiederholen-Button mehr bei Status PENDING'
        );
    }

    private function testCertificationBulkCheckboxDeduplicationAndJsLoader(): void
    {
        $certView = (string) file_get_contents($this->rootDir . '/views/irm/certification_show.php');
        $appJs = (string) file_get_contents($this->rootDir . '/public/assets/js/app.js');

        $this->assertSame(
            1,
            substr_count($certView, 'id="irm-bulk-decide-form"'),
            'certification_show.php enthält id="irm-bulk-decide-form" genau einmal (Duplikat entfernt)'
        );
        $this->assertSame(
            1,
            substr_count($certView, 'id="irm-bulk-select-all"'),
            'certification_show.php enthält id="irm-bulk-select-all" genau einmal'
        );
        $this->assert(
            str_contains($appJs, '[data-irm-bulk-form]'),
            'app.js lädt irm.js auch bei Soll-Soll-Rezertifizierungen über [data-irm-bulk-form]'
        );
    }

    private function testTemplatesEditUiDemoModeAndTransferOrder(): void
    {
        $tmplView = (string) file_get_contents($this->rootDir . '/views/irm/actual_entitlements_templates.php');
        $irmJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/irm.js');
        $cmdbView = (string) file_get_contents($this->rootDir . '/views/cmdb/show.php');
        $webhooksView = (string) file_get_contents($this->rootDir . '/views/admin/webhooks.php');
        $routesSrc = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');

        $this->assert(str_contains($tmplView, 'data-irm-template-edit="true"'), 'Import-Vorlagen-View bietet Bearbeiten-Button');
        $this->assert(str_contains($tmplView, 'id="modal-edit-target-template"'), 'Import-Vorlagen-View enthält Bearbeiten-Modal');
        $this->assert(str_contains($irmJs, 'initIrmTemplateEditModal'), 'irm.js initialisiert Template-Bearbeitungsmodal');
        $this->assert(str_contains($cmdbView, '/irm/entitlements/connectors?ci_id='), 'CMDB-Detailansicht verlinkt direkt in IRM-Provisionierungs-Schnittstellen');
        $this->assert(str_contains($webhooksView, '/irm/entitlements/connectors'), 'Admin-Webhooks verlinken auf IRM-Anwendungs-Schnittstellen');

        $posConnectors = strpos($routesSrc, "'/irm/entitlements/connectors'");
        $posUpdateWildcard = strpos($routesSrc, "'/irm/entitlements/{id}'");
        $this->assert($posConnectors !== false && $posUpdateWildcard !== false && $posConnectors < $posUpdateWildcard, 'Konnektor-Routen sind vor /irm/entitlements/{id} registriert');

        $this->assert(DemoMode::isReadOnlyIntegrationPath('/irm/entitlements/connectors'), 'DemoMode schützt /irm/entitlements/connectors als schreibgeschützte Integration');

        $ref = new \ReflectionClass(DatabaseMigrationService::class);
        /** @var list<string> $order */
        $order = $ref->getConstant('TRANSFER_ORDER');
        $connIdx = array_search('irm_provisioning_connectors', $order, true);
        $entIdx = array_search('irm_entitlements', $order, true);
        $this->assert($connIdx !== false && $entIdx !== false && $connIdx < $entIdx, 'TRANSFER_ORDER enthält irm_provisioning_connectors vor irm_entitlements');
    }

    /**
     * @param array<int, IrmProvisioningConnector> $store
     */
    private function createInMemoryConnectorRepo(array &$store, ConfigurationItem $ci): IrmProvisioningConnectorRepository
    {
        $now = $this->clock->now();
        return new class($this->pdo, $store, $ci, $now) extends IrmProvisioningConnectorRepository {
            private int $nextId = 1;
            public function __construct(
                PDO $pdo,
                private array &$store,
                private ConfigurationItem $ci,
                private DateTimeImmutable $now
            ) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?IrmProvisioningConnector { return $this->store[$id] ?? null; }
            public function insert(CreateIrmProvisioningConnectorDto $dto, ?string $encryptedSecret): int {
                $id = $this->nextId++;
                $this->store[$id] = new IrmProvisioningConnector(
                    id: $id, name: $dto->name, ciId: $dto->ciId, targetUrl: $dto->targetUrl,
                    httpMethod: $dto->httpMethod, authType: $dto->authType, authHeaderName: $dto->authHeaderName,
                    authSecretEncrypted: $encryptedSecret, timeoutSeconds: $dto->timeoutSeconds,
                    isActive: $dto->isActive, lastTestedAt: null, lastTestStatus: null, lastTestMessage: null,
                    createdAt: $this->now, updatedAt: $this->now, ciName: $dto->ciId === $this->ci->id ? $this->ci->name : null
                );
                return $id;
            }
            public function update(UpdateIrmProvisioningConnectorDto $dto, ?string $encryptedSecret): void {
                $prev = $this->store[$dto->id] ?? null;
                if ($prev === null) { return; }
                $this->store[$dto->id] = new IrmProvisioningConnector(
                    id: $dto->id, name: $dto->name, ciId: $dto->ciId, targetUrl: $dto->targetUrl,
                    httpMethod: $dto->httpMethod, authType: $dto->authType, authHeaderName: $dto->authHeaderName,
                    authSecretEncrypted: $encryptedSecret, timeoutSeconds: $dto->timeoutSeconds,
                    isActive: $dto->isActive, lastTestedAt: $prev->lastTestedAt, lastTestStatus: $prev->lastTestStatus,
                    lastTestMessage: $prev->lastTestMessage, createdAt: $prev->createdAt, updatedAt: $this->now,
                    ciName: $dto->ciId === $this->ci->id ? $this->ci->name : null
                );
            }
            public function recordTestResult(int $id, string $status, ?string $message, DateTimeImmutable $testedAtUtc): void {
                $prev = $this->store[$id] ?? null;
                if ($prev === null) { return; }
                $this->store[$id] = new IrmProvisioningConnector(
                    id: $prev->id, name: $prev->name, ciId: $prev->ciId, targetUrl: $prev->targetUrl,
                    httpMethod: $prev->httpMethod, authType: $prev->authType, authHeaderName: $prev->authHeaderName,
                    authSecretEncrypted: $prev->authSecretEncrypted, timeoutSeconds: $prev->timeoutSeconds,
                    isActive: $prev->isActive, lastTestedAt: $testedAtUtc, lastTestStatus: $status,
                    lastTestMessage: $message, createdAt: $prev->createdAt, updatedAt: $this->now, ciName: $prev->ciName
                );
            }
        };
    }

    /**
     * @param array<int, ConfigurationItem> $cis
     */
    private function createMockCmdbRepo(array $cis): CmdbRepository
    {
        return new class($this->pdo, $cis) extends CmdbRepository {
            public function __construct(PDO $pdo, private array $cis) { parent::__construct($pdo); }
            public function findById(int $id): ?ConfigurationItem { return $this->cis[$id] ?? null; }
        };
    }

    /**
     * @param list<RecordAuditLogDto> $logs
     */
    private function createInMemoryAuditRepo(array &$logs): AuditLogRepository
    {
        return new class($this->pdo, $logs) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$logs) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };
    }
}
