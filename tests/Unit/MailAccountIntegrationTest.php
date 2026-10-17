<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Session;
use App\DTOs\InboundEmailAttachmentDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\MsGraphTokenResponseDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveMailAccountDto;
use App\DTOs\TestMsGraphConnectionDto;
use App\Enums\Impact;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;
use App\Enums\MailSyncStatus;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Exceptions\ValidationException;
use App\Models\MailAccount;
use App\Models\MailQueueItem;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\Contracts\MsGraphClientInterface;
use App\Services\ImapIngestService;
use App\Services\MailAccountService;
use App\Services\MsGraphClientService;
use App\Services\SmtpQueueService;
use App\Services\TicketService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists(MockPdo::class)) {
    class MockPdo extends PDO
    {
        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
    }
}

final class MailAccountIntegrationTest
{
    private int $assertions = 0;
    private MockPdo $pdo;
    private ClockInterface $clock;
    private DateTimeImmutable $fixedTime;

    public function __construct()
    {
        $this->fixedTime = new DateTimeImmutable('2026-10-17 12:00:00');
        $this->clock = new class($this->fixedTime) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
        $this->pdo = new MockPdo();
    }

    public function runAll(): void
    {
        $this->testStrictTypingAndDtoImmutability();
        $this->testEnums();
        $this->testMailAccountModelAndSecretsMasking();
        $this->testMsGraphClientServiceTokenAndFolder();
        $this->testMsGraphClientServiceUnreadMessagesAndAttachments();
        $this->testMsGraphClientServiceSendMailHeaders();
        $this->testMailAccountServiceValidationAndEncryption();
        $this->testMailAccountServiceAuditTrailAtomicTransaction();
        $this->testMultiAccountServiceCenterRouting();
        $this->testLoopProtectionBlocksAllConfiguredAccountAddresses();
        $this->testAttachmentIngestValidatesMagicBytesAndStoresOutsideWebroot();
        $this->testSmtpQueueRoutingToMsGraphAndServiceCenter();
        $this->testContainerResolutionForMailAccountControllerAndServices();
        $this->testCsrfHelperAndMailViewsRendering();

        echo "[OK] MailAccountIntegrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testStrictTypingAndDtoImmutability(): void
    {
        $classes = [
            SaveMailAccountDto::class,
            TestMsGraphConnectionDto::class,
            MsGraphTokenResponseDto::class,
            InboundEmailAttachmentDto::class,
            MailAccount::class,
            MailProviderType::class,
            MailPostProcessAction::class,
            MailSyncStatus::class,
        ];

        foreach ($classes as $class) {
            $ref = new ReflectionClass($class);
            if ($ref->isEnum()) {
                $this->assertTrue($ref->isEnum(), "{$class} muss ein Backed Enum sein.");
                continue;
            }
            $this->assertTrue($ref->isReadOnly(), "{$class} muss eine readonly class sein.");
        }
    }

    private function testEnums(): void
    {
        $this->assertSame('ms_graph', MailProviderType::MS_GRAPH->value, 'MailProviderType::MS_GRAPH Value');
        $this->assertSame('imap_smtp', MailProviderType::IMAP_SMTP->value, 'MailProviderType::IMAP_SMTP Value');
        $this->assertTrue(MailProviderType::MS_GRAPH->isMsGraph(), 'isMsGraph');
        $this->assertFalse(MailProviderType::MS_GRAPH->isImapSmtp(), 'isImapSmtp false');
        $this->assertTrue(MailProviderType::IMAP_SMTP->isImapSmtp(), 'isImapSmtp');

        $this->assertSame('mark_read', MailPostProcessAction::MARK_READ->value, 'MARK_READ value');
        $this->assertSame('move_to_archive', MailPostProcessAction::MOVE_TO_ARCHIVE->value, 'MOVE_TO_ARCHIVE value');
        $this->assertSame('delete', MailPostProcessAction::DELETE->value, 'DELETE value');

        $this->assertSame('badge-success', MailSyncStatus::SUCCESS->badgeClass(), 'SUCCESS badgeClass');
        $this->assertSame('badge-danger', MailSyncStatus::FAILED->badgeClass(), 'FAILED badgeClass');
        $this->assertSame('Warnung', MailSyncStatus::WARNING->label(), 'WARNING label');
    }

    private function testMailAccountModelAndSecretsMasking(): void
    {
        $account = new MailAccount(
            id:                         1,
            name:                       'IT-Helpdesk M365',
            emailAddress:               'it-support@firma.de',
            fromName:                   'IT Support Service Desk',
            providerType:               MailProviderType::MS_GRAPH,
            targetServiceCenterId:      1,
            defaultCategory:            'E-Mail & Kommunikation',
            tenantId:                   '1111-tenant-id',
            clientId:                   '2222-client-id',
            clientSecretEncrypted:      Crypto::encrypt('geheimes-client-secret'),
            graphMailboxUpn:            'it-support@firma.de',
            graphFolder:                'Inbox',
            graphPostAction:            MailPostProcessAction::MARK_READ,
            graphArchiveFolder:         'Archive',
            cachedAccessTokenEncrypted: Crypto::encrypt('jwt-bearer-token'),
            tokenExpiresAt:             $this->fixedTime->modify('+3500 seconds'),
            imapHost:                   null,
            imapPort:                   null,
            imapEncryption:             null,
            imapUsername:               null,
            imapPasswordEncrypted:      null,
            smtpHost:                   null,
            smtpPort:                   null,
            smtpEncryption:             null,
            smtpUsername:               null,
            smtpPasswordEncrypted:      null,
            isIngestEnabled:            true,
            isOutboundEnabled:          true,
            isDefaultOutbound:          true,
            importAttachments:          true,
            lastPolledAt:               $this->fixedTime,
            lastPollStatus:             MailSyncStatus::SUCCESS,
            lastPollMessage:            '5 Mails importiert',
            createdAt:                  $this->fixedTime,
            updatedAt:                  $this->fixedTime,
            serviceCenterName:          'IT-Service',
        );

        $this->assertTrue($account->hasClientSecret(), 'Account muss hasClientSecret=true melden');
        $this->assertFalse($account->hasImapPassword(), 'Account hat kein IMAP-Passwort');
        $this->assertTrue($account->hasCachedToken(), 'Account hat gecachten Token');
        $this->assertFalse($account->isTokenExpired($this->fixedTime), 'Token läuft in 3500s ab, darf nicht als abgelaufen gelten');
        $this->assertTrue($account->isTokenExpired($this->fixedTime->modify('+3400 seconds')), 'Token mit <300s Restzeit muss als abgelaufen gelten');

        $arr = $account->toArrayWithoutSecrets();
        $this->assertFalse(isset($arr['client_secret_encrypted']), 'Array darf kein client_secret_encrypted enthalten');
        $this->assertFalse(isset($arr['cached_access_token_encrypted']), 'Array darf kein cached_access_token_encrypted enthalten');
        $this->assertSame(true, $arr['has_client_secret'], 'Array enthält has_client_secret Flag');
        $this->assertSame('it-support@firma.de', $arr['email_address'], 'Email-Adresse korrekt');
    }

    private function testMsGraphClientServiceTokenAndFolder(): void
    {
        $mockHandler = function (string $method, string $url, array $headers, ?string $body): array {
            if (str_contains($url, '/oauth2/v2.0/token')) {
                return [
                    'status'  => 200,
                    'body'    => json_encode([
                        'token_type'   => 'Bearer',
                        'expires_in'   => 3600,
                        'access_token' => 'mock-jwt-access-token-12345',
                    ]),
                    'headers' => [],
                ];
            }
            if (str_contains($url, '/mailFolders/Inbox')) {
                return [
                    'status'  => 200,
                    'body'    => json_encode([
                        'id'              => 'inbox-id-123',
                        'displayName'     => 'Inbox',
                        'totalItemCount'  => 42,
                        'unreadItemCount' => 3,
                    ]),
                    'headers' => [],
                ];
            }
            return ['status' => 404, 'body' => 'Not Found', 'headers' => []];
        };

        $client = new MsGraphClientService($this->clock, $mockHandler);

        $tokenResponse = $client->acquireToken('tenant-1', 'client-1', 'secret-1');
        $this->assertSame('mock-jwt-access-token-12345', $tokenResponse->accessToken, 'Access Token korrekt bezogen');
        $this->assertSame(3600, $tokenResponse->expiresInSeconds, 'ExpiresIn korrekt');

        $folder = $client->fetchFolderInfo($tokenResponse->accessToken, 'test@firma.de', 'Inbox');
        $this->assertSame('Inbox', $folder['displayName'], 'Folder displayName');
        $this->assertSame(3, $folder['unreadItemCount'], 'unreadItemCount');
        $this->assertSame(42, $folder['totalItemCount'], 'totalItemCount');
    }

    private function testMsGraphClientServiceUnreadMessagesAndAttachments(): void
    {
        $markedReadId = null;
        $mockHandler = function (string $method, string $url, array $headers, ?string $body) use (&$markedReadId): array {
            if ($method === 'GET' && str_contains($url, '/mailFolders/Inbox/messages')) {
                return [
                    'status'  => 200,
                    'body'    => json_encode([
                        'value' => [
                            [
                                'id'                 => 'msg-graph-999',
                                'internetMessageId'  => '<msg-999@m365.corp>',
                                'subject'            => 'Drucker in Etage 2 druckt Streifen',
                                'from'               => [
                                    'emailAddress' => [
                                        'address' => 'mitarbeiter@firma.de',
                                        'name'    => 'Max Mustermann',
                                    ],
                                ],
                                'body'               => [
                                    'contentType' => 'html',
                                    'content'     => '<p>Hallo Support,<br>der Drucker hat Streifen.<br>Viele Grüße</p>',
                                ],
                                'hasAttachments'     => true,
                                'receivedDateTime'   => '2026-10-17T11:45:00Z',
                                'internetMessageHeaders' => [
                                    ['name' => 'Auto-Submitted', 'value' => 'no'],
                                    ['name' => 'X-Custom-Header', 'value' => 'test-val'],
                                ],
                            ],
                        ],
                    ]),
                    'headers' => [],
                ];
            }
            if ($method === 'GET' && str_contains($url, '/messages/msg-graph-999/attachments')) {
                return [
                    'status'  => 200,
                    'body'    => json_encode([
                        'value' => [
                            [
                                '@odata.type'  => '#microsoft.graph.fileAttachment',
                                'id'           => 'att-1',
                                'name'         => 'scan_fehler.pdf',
                                'contentType'  => 'application/pdf',
                                'size'         => 14,
                                'contentBytes' => base64_encode('%PDF-1.4 test bytes'),
                                'isInline'     => false,
                            ],
                        ],
                    ]),
                    'headers' => [],
                ];
            }
            if ($method === 'PATCH' && str_contains($url, '/messages/msg-graph-999')) {
                $markedReadId = 'msg-graph-999';
                return ['status' => 200, 'body' => json_encode(['isRead' => true]), 'headers' => []];
            }
            return ['status' => 200, 'body' => '{}', 'headers' => []];
        };

        $client = new MsGraphClientService($this->clock, $mockHandler);
        $messages = $client->fetchUnreadMessages('dummy-token', 'support@firma.de', 'Inbox');

        $this->assertSame(1, count($messages), 'Genau eine Nachricht geladen');
        $msg = $messages[0];
        $this->assertSame('<msg-999@m365.corp>', $msg->messageId, 'InternetMessageId korrekt');
        $this->assertSame('Drucker in Etage 2 druckt Streifen', $msg->subject, 'Betreff korrekt');
        $this->assertSame('mitarbeiter@firma.de', $msg->fromEmail, 'Absender E-Mail');
        $this->assertTrue(str_contains($msg->bodyText, 'der Drucker hat Streifen.'), 'HTML Body sauber in Plaintext konvertiert');
        $this->assertSame(1, count($msg->attachments), 'Anhang geladen');
        $this->assertSame('scan_fehler.pdf', $msg->attachments[0]->fileName, 'Anhang Dateiname');
        $this->assertSame('%PDF-1.4 test bytes', $msg->attachments[0]->contentBytes, 'Anhang Content decodiert');

        $client->markAsRead('dummy-token', 'support@firma.de', 'msg-graph-999');
        $this->assertSame('msg-graph-999', $markedReadId, 'Nachricht als gelesen markiert');
    }

    private function testMsGraphClientServiceSendMailHeaders(): void
    {
        $capturedPayload = null;
        $mockHandler = function (string $method, string $url, array $headers, ?string $body) use (&$capturedPayload): array {
            if ($method === 'POST' && str_contains($url, '/sendMail')) {
                $capturedPayload = json_decode($body ?? '', true);
                return ['status' => 202, 'body' => '', 'headers' => []];
            }
            return ['status' => 400, 'body' => '', 'headers' => []];
        };

        $client = new MsGraphClientService($this->clock, $mockHandler);

        $queueItem = new MailQueueItem(
            id:              101,
            ticketId:        5,
            recipientEmail:  'kunde@extern.de',
            recipientName:   'Kunde Extern',
            subject:         '[INC-2026-00005] Ticket gelöst',
            bodyText:        'Ihr Anliegen wurde erfolgreich gelöst.',
            eventName:       'ticket.resolved',
            messageIdHeader: '<out-101@serviceanker.local>',
            inReplyToHeader: '<in-original@extern.de>',
            status:          \App\Enums\MailQueueStatus::SENDING,
            attempts:        1,
            maxAttempts:     3,
            lastError:       null,
            scheduledAt:     $this->fixedTime,
            sentAt:          null,
            createdAt:       $this->fixedTime,
            mailAccountId:   1,
        );

        $client->sendMail('dummy-token', 'servicedesk@firma.de', $queueItem, 'servicedesk@firma.de', 'IT Helpdesk');

        $this->assertTrue($capturedPayload !== null, 'SendMail Payload wurde übermittelt');
        $message = $capturedPayload['message'] ?? [];
        $this->assertSame('[INC-2026-00005] Ticket gelöst', $message['subject'], 'Betreff');
        $this->assertSame('servicedesk@firma.de', $message['from']['emailAddress']['address'], 'From Address');
        $this->assertSame('kunde@extern.de', $message['toRecipients'][0]['emailAddress']['address'], 'To Address');

        // RFC-3834 Header überprüfen
        $headers = $message['internetMessageHeaders'] ?? [];
        $headerMap = [];
        foreach ($headers as $h) {
            $headerMap[strtolower($h['name'])] = $h['value'];
        }

        $this->assertSame('auto-generated', $headerMap['auto-submitted'] ?? null, 'RFC-3834 Auto-Submitted Header');
        $this->assertSame('All', $headerMap['x-auto-response-suppress'] ?? null, 'Exchange X-Auto-Response-Suppress Header');
        $this->assertSame('bulk', $headerMap['precedence'] ?? null, 'Precedence Header');
        $this->assertSame('<out-101@serviceanker.local>', $headerMap['message-id'] ?? null, 'Message-ID Header');
        $this->assertSame('<in-original@extern.de>', $headerMap['in-reply-to'] ?? null, 'In-Reply-To Header');
    }

    private function testMailAccountServiceValidationAndEncryption(): void
    {
        $storage = [];
        $accountRepo = $this->createMockMailAccountRepo($storage);
        $scRepo = $this->createMockServiceCenterRepo();
        $auditLogs = [];
        $auditRepo = $this->createMockAuditLogRepo($auditLogs);
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        $mockClient = $this->createDummyMsGraphClient();

        $service = new MailAccountService(
            mailAccountRepository:  $accountRepo,
            serviceCenterRepository: $scRepo,
            auditLogger:             $auditLogger,
            msGraphClient:           $mockClient,
            clock:                   $this->clock,
            pdo:                     $this->pdo,
        );

        // 1. Validierungsfehler bei fehlendem Namen
        try {
            $service->saveAccount(new SaveMailAccountDto(
                name:                  '',
                emailAddress:          'it@firma.de',
                fromName:              'IT',
                providerType:          MailProviderType::MS_GRAPH,
                targetServiceCenterId: 1,
            ));
            $this->assertTrue(false, 'ValidationException bei leerem Namen erwartet');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'Anzeigenamen'), 'Fehlermeldung für Anzeigename');
        }

        // 2. Validierungsfehler bei ungültiger E-Mail
        try {
            $service->saveAccount(new SaveMailAccountDto(
                name:                  'IT Desk',
                emailAddress:          'keine-gueltige-mail',
                fromName:              'IT',
                providerType:          MailProviderType::MS_GRAPH,
                targetServiceCenterId: 1,
            ));
            $this->assertTrue(false, 'ValidationException bei ungültiger E-Mail erwartet');
        } catch (ValidationException $e) {
            $this->assertTrue(str_contains($e->getMessage(), 'gültige primäre E-Mail'), 'Fehlermeldung für E-Mail');
        }

        // 3. Erfolgreiches Anlegen mit AES-256-GCM Verschlüsselung des Client-Secrets
        $rawSecret = 'super-geheimes-entra-id-secret-12345';
        $accId = $service->saveAccount(new SaveMailAccountDto(
            name:                  'IT Helpdesk M365',
            emailAddress:          'it-support@firma.de',
            fromName:              'IT Helpdesk',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 1,
            tenantId:              'tenant-uuid-1111',
            clientId:              'client-uuid-2222',
            clientSecret:          $rawSecret,
            graphFolder:           'Inbox',
        ));

        $this->assertSame(1, $accId, 'Account-ID muss 1 sein');
        $rawSecrets = $accountRepo->findRawSecretsById(1);
        $encryptedSecret = $rawSecrets['client_secret_encrypted'] ?? '';
        $this->assertTrue(!empty($encryptedSecret), 'Client Secret muss verschlüsselt gespeichert sein');
        $this->assertFalse(str_contains($encryptedSecret, $rawSecret), 'Ciphertext darf das Klartext-Secret niemals enthalten');

        // Entschlüsselung prüfen
        $decrypted = Crypto::decrypt($encryptedSecret);
        $this->assertSame($rawSecret, $decrypted, 'Entschlüsseltes Secret muss dem Klartext entsprechen');

        // 4. Update ohne Secret-Feld: Bestehendes Secret muss beibehalten werden
        $service->saveAccount(new SaveMailAccountDto(
            name:                  'IT Helpdesk M365 Aktualisiert',
            emailAddress:          'it-support@firma.de',
            fromName:              'IT Helpdesk Neuer Name',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 1,
            tenantId:              'tenant-uuid-1111',
            clientId:              'client-uuid-2222',
            clientSecret:          null, // Leer gelassen!
            graphFolder:           'Inbox',
        ), existingId: 1);

        $rawSecretsAfterUpdate = $accountRepo->findRawSecretsById(1);
        $this->assertSame($encryptedSecret, $rawSecretsAfterUpdate['client_secret_encrypted'], 'Bestehendes Secret muss nach Update erhalten bleiben');
    }

    private function testMailAccountServiceAuditTrailAtomicTransaction(): void
    {
        $storage = [];
        $accountRepo = $this->createMockMailAccountRepo($storage);
        $auditLogs = [];
        $auditRepo = $this->createMockAuditLogRepo($auditLogs);
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        $service = new MailAccountService(
            mailAccountRepository:  $accountRepo,
            serviceCenterRepository: null,
            auditLogger:             $auditLogger,
            msGraphClient:           $this->createDummyMsGraphClient(),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
        );

        $id = $service->saveAccount(new SaveMailAccountDto(
            name:                  'HR Service Mailbox',
            emailAddress:          'personal@firma.de',
            fromName:              'Personalabteilung',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 3,
            tenantId:              'tenant-hr',
            clientId:              'client-hr',
            clientSecret:          'secret-hr',
        ), userId: 42);

        $this->assertSame(1, count($auditLogs), 'Genau ein Audit-Log bei Anlage');
        $log = $auditLogs[0];
        $this->assertSame('mail_account', $log->entityType, 'Entity-Type');
        $this->assertSame($id, $log->entityId, 'Entity-ID');
        $this->assertSame('created', $log->action, 'Action');
        $this->assertSame(42, $log->actorUserId, 'Actor User ID');

        // Prüfen, dass niemals Klartext-Secrets im Audit-Log landen
        $newValues = $log->newValues ?? [];
        $this->assertFalse(isset($newValues['client_secret']), 'newValues darf kein client_secret enthalten');
        $this->assertFalse(isset($newValues['client_secret_encrypted']), 'newValues darf kein client_secret_encrypted enthalten');

        // Status-Toggle testen
        $service->toggleStatus($id, 'is_ingest_enabled', userId: 42);
        $this->assertSame(2, count($auditLogs), 'Zweiter Audit-Log bei Status-Toggle');
        $this->assertSame('status_toggled', $auditLogs[1]->action, 'Action status_toggled');

        // Löschen testen
        $service->deleteAccount($id, userId: 42);
        $this->assertSame(3, count($auditLogs), 'Dritter Audit-Log bei Löschung');
        $this->assertSame('deleted', $auditLogs[2]->action, 'Action deleted');
    }

    private function testMultiAccountServiceCenterRouting(): void
    {
        // 2 Postfächer: 1 für IT (Center 1), 1 für HR (Center 3)
        $storage = [];
        $accountRepo = $this->createMockMailAccountRepo($storage);

        $accountRepo->insert(new SaveMailAccountDto(
            name:                  'IT Helpdesk',
            emailAddress:          'it-support@firma.de',
            fromName:              'IT Desk',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 1,
            defaultCategory:       'IT-Infrastruktur',
        ), 'sec1', null, null);

        $accountRepo->insert(new SaveMailAccountDto(
            name:                  'HR Mailbox',
            emailAddress:          'hr-service@firma.de',
            fromName:              'HR Desk',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 3,
            defaultCategory:       'Personal & Verträge',
        ), 'sec2', null, null);

        $createdIncidents = [];
        $ticketRepo = null;
        $ticketService = $this->createMockTicketService($createdIncidents, $ticketRepo);
        $slaRepo = $this->createMockSlaRepo();
        $userRepo = $this->createMockUserRepo();

        $ingestService = new ImapIngestService(
            ticketService:         $ticketService,
            ticketRepository:      $ticketRepo,
            slaRepository:         $slaRepo,
            userRepository:        $userRepo,
            clock:                 $this->clock,
            mailAccountRepository: $accountRepo,
        );

        // 1. Mail über IT-Postfach verarbeiten
        $itMail = new InboundEmailDto(
            messageId:             '<msg-it-1@firma.de>',
            inReplyTo:             null,
            references:            null,
            fromEmail:             'user@firma.de',
            fromName:              'User EINS',
            subject:               'Monitor geht nicht an',
            bodyText:              'Mein Bildschirm bleibt schwarz.',
            mailAccountId:         1,
            targetServiceCenterId: 1,
            defaultCategory:       'IT-Infrastruktur',
        );

        $res1 = $ingestService->processInboundEmail($itMail);
        $this->assertSame('ticket_created', $res1['action'], 'IT Ticket erstellt');
        $this->assertSame(1, $createdIncidents[1]->serviceCenterId, 'IT Ticket muss Center ID 1 erhalten');
        $this->assertSame('IT-Infrastruktur', $createdIncidents[1]->category, 'Kategorie aus MailAccount');

        // 2. Mail über HR-Postfach verarbeiten
        $hrMail = new InboundEmailDto(
            messageId:             '<msg-hr-2@firma.de>',
            inReplyTo:             null,
            references:            null,
            fromEmail:             'bewerber@extern.de',
            fromName:              'Bewerber Zwei',
            subject:               'Bewerbung als Softwareentwickler',
            bodyText:              'Anbei meine Unterlagen zur Bewerbung.',
            mailAccountId:         2,
            targetServiceCenterId: 3,
            defaultCategory:       'Personal & Verträge',
        );

        $res2 = $ingestService->processInboundEmail($hrMail);
        $this->assertSame('ticket_created', $res2['action'], 'HR Ticket erstellt');
        $this->assertSame(3, $createdIncidents[2]->serviceCenterId, 'HR Ticket muss Center ID 3 erhalten');
        $this->assertSame('Personal & Verträge', $createdIncidents[2]->category, 'Kategorie aus HR MailAccount');
    }

    private function testLoopProtectionBlocksAllConfiguredAccountAddresses(): void
    {
        $storage = [];
        $accountRepo = $this->createMockMailAccountRepo($storage);

        $accountRepo->insert(new SaveMailAccountDto(
            name:                  'IT Helpdesk',
            emailAddress:          'it-support@firma.de',
            fromName:              'IT Desk',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 1,
            graphMailboxUpn:       'it-shared@firma.de',
        ), 'sec1', null, null);

        $accountRepo->insert(new SaveMailAccountDto(
            name:                  'HR Service',
            emailAddress:          'hr-team@firma.de',
            fromName:              'HR Desk',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 3,
        ), 'sec2', null, null);

        $ingestService = new ImapIngestService(
            ticketService:         $this->createMockTicketService(),
            ticketRepository:      $this->createMockTicketRepo(),
            slaRepository:         $this->createMockSlaRepo(),
            userRepository:        $this->createMockUserRepo(),
            clock:                 $this->clock,
            mailAccountRepository: $accountRepo,
        );

        // a) Sender ist die IT-Helpdesk-Adresse
        $check1 = $ingestService->evaluateLoopProtectionHeaders('it-support@firma.de', 'Ticket Update', []);
        $this->assertTrue($check1['suppressed'], 'Eigene IT-Postfachadresse muss blockiert werden');

        // b) Sender ist die IT-Shared-Mailbox-UPN
        $check2 = $ingestService->evaluateLoopProtectionHeaders('it-shared@firma.de', 'Ticket Update', []);
        $this->assertTrue($check2['suppressed'], 'Eigene UPN-Adresse muss blockiert werden');

        // c) Sender ist die HR-Team-Adresse
        $check3 = $ingestService->evaluateLoopProtectionHeaders('hr-team@firma.de', 'Bewerbung', []);
        $this->assertTrue($check3['suppressed'], 'Eigene HR-Postfachadresse muss blockiert werden');

        // d) Sender ist regulärer externer Benutzer
        $check4 = $ingestService->evaluateLoopProtectionHeaders('kunde@extern.de', 'Anfrage', []);
        $this->assertFalse($check4['suppressed'], 'Reguläre Absender dürfen nicht unterdrückt werden');
    }

    private function testAttachmentIngestValidatesMagicBytesAndStoresOutsideWebroot(): void
    {
        $tempDir = sys_get_temp_dir() . '/serviceanker_test_att_' . bin2hex(random_bytes(4));
        mkdir($tempDir, 0775, true);

        try {
            $ticketRepo = $this->createMockTicketRepo();
            $attService = new AttachmentService($ticketRepo, $this->clock, $tempDir);

            // 1. Gültiges PDF (Magic Bytes %PDF)
            $pdfBytes = "%PDF-1.5\nValid PDF content test bytes...";
            $att = $attService->storeRawAttachment(
                ticketId:         10,
                commentId:        null,
                uploadedByUserId: 1,
                originalFilename: 'anleitung.pdf',
                contentBytes:     $pdfBytes,
            );

            $this->assertTrue($att !== null, 'Gültiges PDF muss erfolgreich gespeichert werden');
            $this->assertSame('application/pdf', $att->mimeType, 'MIME-Type erkannt');
            $this->assertTrue(is_file($tempDir . '/' . $att->storedUuidFilename), 'Datei liegt im Speicherverzeichnis');
            $this->assertSame($pdfBytes, file_get_contents($tempDir . '/' . $att->storedUuidFilename), 'Inhalt unverändert');

            // 2. Nicht erlaubter Dateityp (z.B. PHP-Script oder EXE)
            $phpBytes = "<?php echo 'malicious';";
            $badAtt = $attService->storeRawAttachment(
                ticketId:         10,
                commentId:        null,
                uploadedByUserId: 1,
                originalFilename: 'shell.php',
                contentBytes:     $phpBytes,
            );

            $this->assertNull($badAtt, 'PHP-Datei darf durch Magic-Byte-Prüfung nicht gespeichert werden');
        } finally {
            $files = glob($tempDir . '/*');
            foreach ($files as $f) @unlink($f);
            @rmdir($tempDir);
        }
    }

    private function testSmtpQueueRoutingToMsGraphAndServiceCenter(): void
    {
        $storage = [];
        $accountRepo = $this->createMockMailAccountRepo($storage);

        // IT Account (Center 1)
        $accountRepo->insert(new SaveMailAccountDto(
            name:                  'IT Helpdesk M365',
            emailAddress:          'it-support@firma.de',
            fromName:              'IT Helpdesk',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 1,
            tenantId:              't1',
            clientId:              'c1',
            clientSecret:          's1',
            isOutboundEnabled:     true,
        ), Crypto::encrypt('s1'), null, null);

        // HR Account (Center 3)
        $accountRepo->insert(new SaveMailAccountDto(
            name:                  'HR Service M365',
            emailAddress:          'hr-team@firma.de',
            fromName:              'HR Service Desk',
            providerType:          MailProviderType::MS_GRAPH,
            targetServiceCenterId: 3,
            tenantId:              't3',
            clientId:              'c3',
            clientSecret:          's3',
            isOutboundEnabled:     true,
        ), Crypto::encrypt('s3'), null, null);

        $sentMails = [];
        $mockGraphClient = new class($sentMails) implements MsGraphClientInterface {
            public function __construct(private array &$sent) {}
            public function acquireToken(string $tenantId, string $clientId, string $clientSecret): MsGraphTokenResponseDto {
                return new MsGraphTokenResponseDto('jwt-token', 3600, new DateTimeImmutable('+1 hour'));
            }
            public function fetchFolderInfo(string $accessToken, string $mailboxUpn, string $folder = 'Inbox'): array { return []; }
            public function fetchUnreadMessages(string $accessToken, string $mailboxUpn, string $folder = 'Inbox', int $top = 25): array { return []; }
            public function fetchAttachments(string $accessToken, string $mailboxUpn, string $messageId): array { return []; }
            public function markAsRead(string $accessToken, string $mailboxUpn, string $messageId): void {}
            public function moveToFolder(string $accessToken, string $mailboxUpn, string $messageId, string $destinationFolderIdOrName): void {}
            public function deleteMessage(string $accessToken, string $mailboxUpn, string $messageId): void {}
            public function sendMail(string $accessToken, string $mailboxUpn, MailQueueItem $item, string $fromAddress, string $fromName): void {
                $this->sent[] = [
                    'upn'         => $mailboxUpn,
                    'fromAddress' => $fromAddress,
                    'fromName'    => $fromName,
                    'recipient'   => $item->recipientEmail,
                    'subject'     => $item->subject,
                ];
            }
            public function sendRawMail(string $accessToken, string $mailboxUpn, string $toEmail, ?string $toName, string $subject, string $bodyText, string $fromAddress, string $fromName, ?string $inReplyTo = null, array $extraHeaders = []): void {}
        };

        $mailAccountService = new MailAccountService(
            mailAccountRepository:  $accountRepo,
            serviceCenterRepository: null,
            auditLogger:             new AuditLoggerService($this->createMockAuditLogRepo($unused), $this->clock),
            msGraphClient:           $mockGraphClient,
            clock:                   $this->clock,
            pdo:                     $this->pdo,
        );

        $ticketRepo = $this->createMockTicketRepo();
        $slaRepo    = $this->createMockSlaRepo();

        $queueService = new SmtpQueueService(
            slaRepository:         $slaRepo,
            clock:                 $this->clock,
            mailAccountRepository: $accountRepo,
            mailAccountService:    $mailAccountService,
            msGraphClient:         $mockGraphClient,
            ticketRepository:      $ticketRepo,
        );

        // a) Mail für ein HR-Ticket (Center 3) versenden
        $queueItemHr = new MailQueueItem(
            id:              201,
            ticketId:        30, // Ticket 30 gehört zu Center 3
            recipientEmail:  'mitarbeiter@firma.de',
            recipientName:   'Mitarbeiter',
            subject:         '[SRQ-2026-00030] Urlaubsantrag genehmigt',
            bodyText:        'Ihr Antrag wurde freigegeben.',
            eventName:       'ticket.approved',
            messageIdHeader: '<out-201@serviceanker.local>',
            inReplyToHeader: null,
            status:          \App\Enums\MailQueueStatus::QUEUED,
            attempts:        0,
            maxAttempts:     3,
            lastError:       null,
            scheduledAt:     $this->fixedTime,
            sentAt:          null,
            createdAt:       $this->fixedTime,
        );

        $queueService->sendQueueItem($queueItemHr);

        $this->assertSame(1, count($sentMails), 'Genau eine E-Mail versendet');
        $this->assertSame('hr-team@firma.de', $sentMails[0]['fromAddress'], 'Ausgehender Versand erfolgte über HR-Postfach');
        $this->assertSame('HR Service Desk', $sentMails[0]['fromName'], 'Ausgehender Absendername');
    }

    // =========================================================================
    // Helpers & Mock Repositories
    // =========================================================================

    private function createMockMailAccountRepo(array &$storage): MailAccountRepository
    {
        return new class($this->pdo, $storage) extends MailAccountRepository {
            public function __construct(PDO $pdo, private array &$storage) { parent::__construct($pdo); }

            public function findById(int $id): ?MailAccount {
                foreach ($this->storage as $row) {
                    if ((int)$row['id'] === $id) {
                        return $this->toModel($row);
                    }
                }
                return null;
            }

            public function findAll(): array {
                $res = [];
                foreach ($this->storage as $row) {
                    $res[] = $this->toModel($row);
                }
                return $res;
            }

            public function findAllActiveForIngest(): array {
                $res = [];
                foreach ($this->storage as $row) {
                    if (!empty($row['is_ingest_enabled'])) {
                        $res[] = $this->toModel($row);
                    }
                }
                return $res;
            }

            public function findOutboundAccountForServiceCenter(int $serviceCenterId): ?MailAccount {
                foreach ($this->storage as $row) {
                    if ((int)$row['target_service_center_id'] === $serviceCenterId && !empty($row['is_outbound_enabled'])) {
                        return $this->toModel($row);
                    }
                }
                return null;
            }

            public function findDefaultOutboundAccount(): ?MailAccount {
                foreach ($this->storage as $row) {
                    if (!empty($row['is_default_outbound']) && !empty($row['is_outbound_enabled'])) {
                        return $this->toModel($row);
                    }
                }
                return null;
            }

            public function findRawSecretsById(int $id): ?array {
                foreach ($this->storage as $row) {
                    if ((int)$row['id'] === $id) {
                        return [
                            'client_secret_encrypted'       => $row['client_secret_encrypted'] ?? null,
                            'imap_password_encrypted'       => $row['imap_password_encrypted'] ?? null,
                            'smtp_password_encrypted'       => $row['smtp_password_encrypted'] ?? null,
                            'cached_access_token_encrypted' => $row['cached_access_token_encrypted'] ?? null,
                            'token_expires_at'              => $row['token_expires_at'] ?? null,
                        ];
                    }
                }
                return null;
            }

            public function insert(SaveMailAccountDto $dto, ?string $encryptedClientSecret, ?string $encryptedImapPass, ?string $encryptedSmtpPass): int {
                $newId = count($this->storage) + 1;
                $row = [
                    'id'                       => $newId,
                    'name'                     => $dto->name,
                    'email_address'            => strtolower(trim($dto->emailAddress)),
                    'from_name'                => $dto->fromName,
                    'provider_type'            => $dto->providerType->value,
                    'target_service_center_id' => $dto->targetServiceCenterId,
                    'default_category'         => $dto->defaultCategory,
                    'tenant_id'                => $dto->tenantId,
                    'client_id'                => $dto->clientId,
                    'client_secret_encrypted'  => $encryptedClientSecret,
                    'graph_mailbox_upn'        => $dto->graphMailboxUpn,
                    'graph_folder'             => $dto->graphFolder,
                    'graph_post_action'        => $dto->graphPostAction->value,
                    'graph_archive_folder'     => $dto->graphArchiveFolder,
                    'imap_host'                => $dto->imapHost,
                    'imap_port'                => $dto->imapPort,
                    'imap_encryption'          => $dto->imapEncryption,
                    'imap_username'            => $dto->imapUsername,
                    'imap_password_encrypted'  => $encryptedImapPass,
                    'smtp_host'                => $dto->smtpHost,
                    'smtp_port'                => $dto->smtpPort,
                    'smtp_encryption'          => $dto->smtpEncryption,
                    'smtp_username'            => $dto->smtpUsername,
                    'smtp_password_encrypted'  => $encryptedSmtpPass,
                    'is_ingest_enabled'        => $dto->isIngestEnabled ? 1 : 0,
                    'is_outbound_enabled'      => $dto->isOutboundEnabled ? 1 : 0,
                    'is_default_outbound'      => $dto->isDefaultOutbound ? 1 : 0,
                    'import_attachments'       => $dto->importAttachments ? 1 : 0,
                    'cached_access_token_encrypted' => null,
                    'token_expires_at'         => null,
                    'last_polled_at'           => null,
                    'last_poll_status'         => null,
                    'last_poll_message'        => null,
                    'created_at'               => '2026-10-17 12:00:00',
                    'updated_at'               => '2026-10-17 12:00:00',
                    'service_center_name'      => 'Center #' . $dto->targetServiceCenterId,
                ];
                $this->storage[] = $row;
                return $newId;
            }

            public function update(int $id, SaveMailAccountDto $dto, ?string $encryptedClientSecret, ?string $encryptedImapPass, ?string $encryptedSmtpPass): void {
                foreach ($this->storage as &$row) {
                    if ((int)$row['id'] === $id) {
                        $row['name']                     = $dto->name;
                        $row['email_address']            = strtolower(trim($dto->emailAddress));
                        $row['from_name']                = $dto->fromName;
                        $row['provider_type']            = $dto->providerType->value;
                        $row['target_service_center_id'] = $dto->targetServiceCenterId;
                        $row['default_category']         = $dto->defaultCategory;
                        $row['tenant_id']                = $dto->tenantId;
                        $row['client_id']                = $dto->clientId;
                        $row['client_secret_encrypted']  = $encryptedClientSecret;
                        $row['graph_mailbox_upn']        = $dto->graphMailboxUpn;
                        $row['graph_folder']             = $dto->graphFolder;
                        $row['graph_post_action']        = $dto->graphPostAction->value;
                        $row['graph_archive_folder']     = $dto->graphArchiveFolder;
                        $row['imap_password_encrypted']  = $encryptedImapPass;
                        $row['smtp_password_encrypted']  = $encryptedSmtpPass;
                        $row['is_ingest_enabled']        = $dto->isIngestEnabled ? 1 : 0;
                        $row['is_outbound_enabled']      = $dto->isOutboundEnabled ? 1 : 0;
                        $row['is_default_outbound']      = $dto->isDefaultOutbound ? 1 : 0;
                        $row['import_attachments']       = $dto->importAttachments ? 1 : 0;
                        return;
                    }
                }
            }

            public function updateCachedToken(int $id, string $encryptedToken, DateTimeImmutable $expiresAtUtc): void {
                foreach ($this->storage as &$row) {
                    if ((int)$row['id'] === $id) {
                        $row['cached_access_token_encrypted'] = $encryptedToken;
                        $row['token_expires_at'] = $expiresAtUtc->format('Y-m-d H:i:s');
                        return;
                    }
                }
            }

            public function updatePollStatus(int $id, MailSyncStatus $status, string $message, DateTimeImmutable $polledAtUtc): void {
                foreach ($this->storage as &$row) {
                    if ((int)$row['id'] === $id) {
                        $row['last_polled_at']    = $polledAtUtc->format('Y-m-d H:i:s');
                        $row['last_poll_status']  = $status->value;
                        $row['last_poll_message'] = $message;
                        return;
                    }
                }
            }

            public function toggleActive(int $id, string $field): void {
                foreach ($this->storage as &$row) {
                    if ((int)$row['id'] === $id) {
                        $row[$field] = empty($row[$field]) ? 1 : 0;
                        return;
                    }
                }
            }

            public function resetDefaultOutboundExcept(int $exceptId): void {
                foreach ($this->storage as &$row) {
                    if ((int)$row['id'] !== $exceptId) {
                        $row['is_default_outbound'] = 0;
                    }
                }
            }

            public function delete(int $id): void {
                $this->storage = array_values(array_filter($this->storage, fn($r) => (int)$r['id'] !== $id));
            }

            public function getAllConfiguredEmailAddresses(): array {
                $addrs = [];
                foreach ($this->storage as $row) {
                    if (!empty($row['email_address'])) $addrs[] = strtolower(trim((string)$row['email_address']));
                    if (!empty($row['graph_mailbox_upn'])) $addrs[] = strtolower(trim((string)$row['graph_mailbox_upn']));
                }
                return array_values(array_unique($addrs));
            }

            private function toModel(array $r): MailAccount {
                return new MailAccount(
                    id:                         (int)$r['id'],
                    name:                       (string)$r['name'],
                    emailAddress:               (string)$r['email_address'],
                    fromName:                   (string)($r['from_name'] ?? 'Desk'),
                    providerType:               MailProviderType::from((string)$r['provider_type']),
                    targetServiceCenterId:      (int)$r['target_service_center_id'],
                    defaultCategory:            (string)($r['default_category'] ?? 'Allgemein'),
                    tenantId:                   $r['tenant_id'] ?? null,
                    clientId:                   $r['client_id'] ?? null,
                    clientSecretEncrypted:      $r['client_secret_encrypted'] ?? null,
                    graphMailboxUpn:            $r['graph_mailbox_upn'] ?? null,
                    graphFolder:                $r['graph_folder'] ?? 'Inbox',
                    graphPostAction:            MailPostProcessAction::from((string)($r['graph_post_action'] ?? 'mark_read')),
                    graphArchiveFolder:         $r['graph_archive_folder'] ?? 'Archive',
                    cachedAccessTokenEncrypted: $r['cached_access_token_encrypted'] ?? null,
                    tokenExpiresAt:             !empty($r['token_expires_at']) ? new DateTimeImmutable((string)$r['token_expires_at']) : null,
                    imapHost:                   $r['imap_host'] ?? null,
                    imapPort:                   isset($r['imap_port']) ? (int)$r['imap_port'] : 993,
                    imapEncryption:             $r['imap_encryption'] ?? 'ssl',
                    imapUsername:               $r['imap_username'] ?? null,
                    imapPasswordEncrypted:      $r['imap_password_encrypted'] ?? null,
                    smtpHost:                   $r['smtp_host'] ?? null,
                    smtpPort:                   isset($r['smtp_port']) ? (int)$r['smtp_port'] : 587,
                    smtpEncryption:             $r['smtp_encryption'] ?? 'starttls',
                    smtpUsername:               $r['smtp_username'] ?? null,
                    smtpPasswordEncrypted:      $r['smtp_password_encrypted'] ?? null,
                    isIngestEnabled:            (bool)($r['is_ingest_enabled'] ?? 1),
                    isOutboundEnabled:          (bool)($r['is_outbound_enabled'] ?? 1),
                    isDefaultOutbound:          (bool)($r['is_default_outbound'] ?? 0),
                    importAttachments:          (bool)($r['import_attachments'] ?? 1),
                    lastPolledAt:               !empty($r['last_polled_at']) ? new DateTimeImmutable((string)$r['last_polled_at']) : null,
                    lastPollStatus:             !empty($r['last_poll_status']) ? MailSyncStatus::from((string)$r['last_poll_status']) : null,
                    lastPollMessage:            $r['last_poll_message'] ?? null,
                    createdAt:                  new DateTimeImmutable((string)($r['created_at'] ?? '2026-10-17 12:00:00')),
                    updatedAt:                  new DateTimeImmutable((string)($r['updated_at'] ?? '2026-10-17 12:00:00')),
                    serviceCenterName:          $r['service_center_name'] ?? null,
                );
            }
        };
    }

    private function createMockServiceCenterRepo(): ServiceCenterRepository
    {
        return new class($this->pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter {
                if ($id === 1) {
                    return new ServiceCenter(1, 'it', 'IT', 'IT-Service', null, 'it@serviceanker.local', null, false, true, new DateTimeImmutable(), new DateTimeImmutable());
                }
                if ($id === 3) {
                    return new ServiceCenter(3, 'hr', 'HR', 'Personal (HR)', null, 'hr@serviceanker.local', null, true, true, new DateTimeImmutable(), new DateTimeImmutable());
                }
                return null;
            }
        };
    }

    private function createMockAuditLogRepo(?array &$auditLogs = null): AuditLogRepository
    {
        if ($auditLogs === null) {
            $auditLogs = [];
        }
        return new class($this->pdo, $auditLogs) extends AuditLogRepository {
            public function __construct(PDO $pdo, private array &$logs) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };
    }

    private function createMockTicketService(array &$createdTickets = [], ?TicketRepository &$ticketRepoOut = null): TicketService
    {
        $ticketRepo = new class($this->pdo, $createdTickets) extends TicketRepository {
            public function __construct(PDO $pdo, private array &$created) {
                parent::__construct($pdo);
            }
            public function insertTicket(string $ticketNumber, \App\Enums\TicketType $type, ?int $catalogItemId, int $requesterId, ?int $assignedAgentId, string $title, string $description, string $category, TicketStatus $status, Impact $impact, Urgency $urgency, \App\Enums\Priority $priority, ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1): int {
                $id = count($this->created) + 1;
                $ticket = new Ticket(
                    id:                  $id,
                    ticketNumber:        $ticketNumber,
                    type:                $type,
                    catalogItemId:       $catalogItemId,
                    catalogItemName:     null,
                    requesterId:         $requesterId,
                    requesterName:       'Requester User',
                    requesterDepartment: null,
                    assignedAgentId:     $assignedAgentId,
                    assignedAgentName:   null,
                    masterTicketId:      null,
                    title:               $title,
                    description:         $description,
                    category:            $category,
                    status:              $status,
                    impact:              $impact,
                    urgency:             $urgency,
                    priority:            $priority,
                    customFields:        $customFields,
                    resolutionSummary:   null,
                    version:             1,
                    resolvedAt:          null,
                    closedAt:            null,
                    createdAt:           $nowUtc,
                    updatedAt:           $nowUtc,
                    serviceCenterId:     $serviceCenterId,
                );
                $this->created[$id] = $ticket;
                return $id;
            }
            public function findById(int $id): ?Ticket {
                return $this->created[$id] ?? null;
            }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {
                if (isset($this->created[$ticketId])) {
                    $t = $this->created[$ticketId];
                    $this->created[$ticketId] = new Ticket(
                        id:                  $t->id,
                        ticketNumber:        $ticketNumber,
                        type:                $t->type,
                        catalogItemId:       $t->catalogItemId,
                        catalogItemName:     $t->catalogItemName,
                        requesterId:         $t->requesterId,
                        requesterName:       $t->requesterName,
                        requesterDepartment: $t->requesterDepartment,
                        assignedAgentId:     $t->assignedAgentId,
                        assignedAgentName:   $t->assignedAgentName,
                        masterTicketId:      $t->masterTicketId,
                        title:               $t->title,
                        description:         $t->description,
                        category:            $t->category,
                        status:              $t->status,
                        impact:              $t->impact,
                        urgency:             $t->urgency,
                        priority:            $t->priority,
                        customFields:        $t->customFields,
                        resolutionSummary:   $t->resolutionSummary,
                        version:             $t->version,
                        resolvedAt:          $t->resolvedAt,
                        closedAt:            $t->closedAt,
                        createdAt:           $t->createdAt,
                        updatedAt:           $t->updatedAt,
                        serviceCenterId:     $t->serviceCenterId,
                    );
                }
            }
            public function updateExternalMessageId(int $ticketId, string $messageId): void {}
            public function findByTicketNumber(string $ticketNumber): ?Ticket { return null; }
        };

        $ticketRepoOut = $ticketRepo;

        $slaRepo = new class($this->pdo) extends SlaRepository {
            public function findActiveRoutingRules(): array { return []; }
            public function findPausesByTicketId(int $ticketId): array { return []; }
            public function findSubtasksByTicketId(int $ticketId): array { return []; }
            public function getStandardPriority(Impact $i, Urgency $u): \App\Enums\Priority { return \App\Enums\Priority::P3_MEDIUM; }
        };

        $priorityMatrix = (new \ReflectionClass(\App\Services\PriorityMatrixService::class))->newInstanceWithoutConstructor();

        $userRepo = $this->createMockUserRepo();
        $auditLogger = new AuditLoggerService($this->createMockAuditLogRepo($unused), $this->clock);

        return new TicketService(
            pdo:                     $this->pdo,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            slaRepository:           $slaRepo,
            stateMachine:            new \App\Services\TicketStateMachine(),
            catalogValidator:        new \App\Services\ServiceCatalogValidator(),
            priorityMatrix:          $priorityMatrix,
            slaCalculator:           new \App\Services\SlaCalculatorService($this->clock, $slaRepo),
            attachmentService:       new AttachmentService($ticketRepo, $this->clock),
            auditLogger:             $auditLogger,
            eventDispatcher:         new \App\Core\EventDispatcher(),
            clock:                   $this->clock,
            serviceCenterRepository: $this->createMockServiceCenterRepo(),
        );
    }

    private function createMockTicketRepo(): TicketRepository
    {
        return new class($this->pdo) extends TicketRepository {
            private array $attachments = [];
            public function findByTicketNumber(string $ticketNumber): ?Ticket { return null; }
            public function updateExternalMessageId(int $ticketId, string $messageId): void {}
            public function findById(int $id): ?Ticket {
                if ($id === 30) {
                    return new Ticket(
                        id:                  30,
                        ticketNumber:        'SRQ-2026-00030',
                        type:                \App\Enums\TicketType::SERVICE_REQUEST,
                        catalogItemId:       null,
                        catalogItemName:     null,
                        requesterId:         1,
                        requesterName:       'Requester User',
                        requesterDepartment: null,
                        assignedAgentId:     null,
                        assignedAgentName:   null,
                        masterTicketId:      null,
                        title:               'Test',
                        description:         'Desc',
                        category:            'HR',
                        status:              TicketStatus::IN_PROGRESS,
                        impact:              Impact::MEDIUM,
                        urgency:             Urgency::MEDIUM,
                        priority:            \App\Enums\Priority::P3_MEDIUM,
                        customFields:        null,
                        resolutionSummary:   null,
                        version:             1,
                        resolvedAt:          null,
                        closedAt:            null,
                        createdAt:           new DateTimeImmutable(),
                        updatedAt:           new DateTimeImmutable(),
                        serviceCenterId:     3,
                    );
                }
                return null;
            }
            public function insertAttachment(int $ticketId, ?int $commentId, int $uploadedByUserId, string $originalFilename, string $storedUuidFilename, string $mimeType, int $sizeBytes, string $sha256Hash, bool $isInternal, DateTimeImmutable $nowUtc): int {
                $newId = count($this->attachments) + 1;
                $this->attachments[$newId] = new \App\Models\TicketAttachment(
                    id:                 $newId,
                    ticketId:           $ticketId,
                    commentId:          $commentId,
                    uploadedByUserId:   $uploadedByUserId,
                    uploaderName:       'System / Mail Ingest',
                    originalFilename:   $originalFilename,
                    storedUuidFilename: $storedUuidFilename,
                    mimeType:           $mimeType,
                    sizeBytes:          $sizeBytes,
                    sha256Hash:         $sha256Hash,
                    isInternal:         $isInternal,
                    createdAt:          $nowUtc,
                );
                return $newId;
            }
            public function findAttachmentById(int $id): ?\App\Models\TicketAttachment {
                return $this->attachments[$id] ?? null;
            }
        };
    }

    private function createMockSlaRepo(): SlaRepository
    {
        return new class($this->pdo) extends SlaRepository {
            public function hasIngestedMessageId(string $messageId): bool { return false; }
            public function countRecentIngestsBySender(string $senderEmail, DateTimeImmutable $sinceUtc): int { return 0; }
            public function insertIngestLog(string $messageId, ?string $inReplyTo, string $senderEmail, string $subject, ?int $ticketId, string $actionTaken, ?string $suppressionReason, DateTimeImmutable $processedAtUtc, ?int $mailAccountId = null, ?int $serviceCenterId = null, ?string $rawHeaders = null): int { return 1; }
            public function findTicketIdByMessageReference(string $ref): ?int { return null; }
        };
    }

    private function createMockUserRepo(): UserRepository
    {
        return new class($this->pdo) extends UserRepository {
            public function findByIdentifier(string $ident): ?User {
                return new User(
                    id: 1,
                    roleId: 4,
                    role: \App\Enums\UserRole::REQUESTER,
                    roleName: 'Requester',
                    username: 'user1',
                    email: 'user@firma.de',
                    passwordHash: 'hash',
                    firstName: 'User',
                    lastName: 'Eins',
                    department: null,
                    phone: null,
                    isActive: true,
                    isAnonymized: false,
                    anonymizedAt: null,
                    failedLoginAttempts: 0,
                    lockedUntil: null,
                    lastLoginAt: null,
                    createdAt: new DateTimeImmutable(),
                    updatedAt: new DateTimeImmutable(),
                );
            }
            public function findAll(): array {
                return [$this->findByIdentifier('user')];
            }
        };
    }

    private function testContainerResolutionForMailAccountControllerAndServices(): void
    {
        $container = \App\Core\Container::getInstance();
        $container->instance(PDO::class, $this->pdo);
        $container->instance(ClockInterface::class, $this->clock);

        $this->assertTrue($container->has(PDO::class), 'Container has() sollte true für PDO zurückgeben');
        $this->assertTrue($container->has(ClockInterface::class), 'Container has() sollte true für ClockInterface zurückgeben');
        $this->assertFalse($container->has('NonExistentServiceClass'), 'Container has() sollte false für unbekannte Services zurückgeben');

        // MsGraphClientService enthält ein optionales ?Closure $httpHandler = null im Konstruktor
        // Dies darf nicht mehr 'Klasse ist nicht instanziierbar: Closure' auslösen
        $graphClient = $container->get(MsGraphClientService::class);
        $this->assertTrue($graphClient instanceof MsGraphClientService, 'MsGraphClientService muss via Autowiring instanziierbar sein');

        $container->singleton(
            MsGraphClientInterface::class,
            static fn(\App\Core\Container $c): MsGraphClientInterface => $c->get(MsGraphClientService::class)
        );

        $mailAccountController = $container->get(\App\Controllers\Admin\MailAccountController::class);
        $this->assertTrue($mailAccountController instanceof \App\Controllers\Admin\MailAccountController, 'MailAccountController muss via Container auflösbar sein');

        $apiController = $container->get(\App\Controllers\Api\MailAccountApiController::class);
        $this->assertTrue($apiController instanceof \App\Controllers\Api\MailAccountApiController, 'MailAccountApiController muss via Container auflösbar sein');
    }

    private function testCsrfHelperAndMailViewsRendering(): void
    {
        // 1. Csrf helper functionality
        $_SESSION['csrf_token'] = 'test-token-123456';
        $this->assertSame('test-token-123456', Csrf::token(), 'Csrf::token() muss Session-Token zurückgeben');
        $this->assertTrue(Csrf::validate('test-token-123456'), 'Csrf::validate() muss für passendes Token true liefern');
        $this->assertFalse(Csrf::validate('wrong-token'), 'Csrf::validate() muss für falsches Token false liefern');
        $this->assertFalse(Csrf::validate(null), 'Csrf::validate() muss für null false liefern');

        $fieldHtml = Csrf::tokenField();
        $this->assertTrue(str_contains($fieldHtml, 'name="_csrf_token"'), 'tokenField muss name="_csrf_token" enthalten');
        $this->assertTrue(str_contains($fieldHtml, 'value="test-token-123456"'), 'tokenField muss das maskierte Token enthalten');

        // 2. Render views/admin/mail_accounts/form.php without errors (create mode)
        require_once dirname(__DIR__, 2) . '/app/Core/View.php';
        $account = null;
        $serviceCenters = [
            new ServiceCenter(1, 'it-service', 'IT', 'IT Support', 'IT Support Center', isConfidential: false),
        ];
        $isEdit = false;
        $actionUrl = '/admin/mail-accounts';
        $providerType = MailProviderType::MS_GRAPH;

        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/mail_accounts/form.php';
        $formHtml = (string) ob_get_clean();

        $this->assertTrue(str_contains($formHtml, 'name="_csrf_token"'), 'form.php muss CSRF-Hidden-Input rendern');
        $this->assertTrue(str_contains($formHtml, 'test-token-123456'), 'form.php muss CSRF-Token-Wert enthalten');

        // 3. Render views/admin/mail_accounts/index.php
        $accounts = [];
        ob_start();
        require dirname(__DIR__, 2) . '/views/admin/mail_accounts/index.php';
        $indexHtml = (string) ob_get_clean();

        $this->assertTrue(str_contains($indexHtml, 'E-Mail-Postfächer'), 'index.php muss Überschrift enthalten');
    }

    private function createDummyMsGraphClient(): MsGraphClientInterface
    {
        return new class implements MsGraphClientInterface {
            public function acquireToken(string $tenantId, string $clientId, string $clientSecret): MsGraphTokenResponseDto {
                return new MsGraphTokenResponseDto('mock-token', 3600, new DateTimeImmutable('+1 hour'));
            }
            public function fetchFolderInfo(string $accessToken, string $mailboxUpn, string $folder = 'Inbox'): array {
                return ['id' => 'f1', 'displayName' => 'Inbox', 'totalItemCount' => 10, 'unreadItemCount' => 2];
            }
            public function fetchUnreadMessages(string $accessToken, string $mailboxUpn, string $folder = 'Inbox', int $top = 25): array { return []; }
            public function fetchAttachments(string $accessToken, string $mailboxUpn, string $messageId): array { return []; }
            public function markAsRead(string $accessToken, string $mailboxUpn, string $messageId): void {}
            public function moveToFolder(string $accessToken, string $mailboxUpn, string $messageId, string $destinationFolderIdOrName): void {}
            public function deleteMessage(string $accessToken, string $mailboxUpn, string $messageId): void {}
            public function sendMail(string $accessToken, string $mailboxUpn, MailQueueItem $item, string $fromAddress, string $fromName): void {}
            public function sendRawMail(string $accessToken, string $mailboxUpn, string $toEmail, ?string $toName, string $subject, string $bodyText, string $fromAddress, string $fromName, ?string $inReplyTo = null, array $extraHeaders = []): void {}
        };
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $expStr = is_scalar($expected) ? (string)$expected : json_encode($expected);
            $actStr = is_scalar($actual) ? (string)$actual : json_encode($actual);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }

    private function assertNull(mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($actual !== null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist nicht null)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new MailAccountIntegrationTest())->runAll();
}
