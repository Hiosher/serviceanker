<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\CreateIncidentDto;
use App\DTOs\MailMonitorStatsDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveGlobalMailSettingsDto;
use App\DTOs\SaveMailCenterProfileDto;
use App\DTOs\SenderMailboxCheckResultDto;
use App\Enums\Impact;
use App\Enums\MailProviderType;
use App\Enums\MailQueueStatus;
use App\Enums\MailSyncStatus;
use App\Enums\Priority;
use App\Enums\SenderMailboxCheckStatus;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\MailAccount;
use App\Models\MailCenterProfile;
use App\Models\MailIngestLog;
use App\Models\MailQueueItem;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\MailMonitorRepository;
use App\Repositories\MailSettingsRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\MailAdministrationService;
use App\Services\MailMonitorService;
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
        public ?string $lastPreparedSql = null;
        public ?array $lastExecutedParams = null;

        public function __construct() {}
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }

        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            $this->lastPreparedSql = $query;
            return new class($this, $query) extends \PDOStatement {
                public function __construct(private MockPdo $pdoMock, private string $sql) {}

                public function execute(?array $params = null): bool
                {
                    $this->pdoMock->lastExecutedParams = $params;
                    preg_match_all('/:([a-zA-Z0-9_]+)/', $this->sql, $matches);
                    $counts = array_count_values($matches[1]);
                    foreach ($counts as $param => $cnt) {
                        if ($cnt > 1) {
                            throw new \PDOException("SQLSTATE[HY093]: Invalid parameter number (doppelter Parameter :{$param})");
                        }
                    }
                    if ($params !== null) {
                        foreach (array_keys($counts) as $param) {
                            if (!array_key_exists($param, $params) && !array_key_exists(':' . $param, $params)) {
                                throw new \PDOException("SQLSTATE[HY093]: Invalid parameter number (fehlender Parameter :{$param})");
                            }
                        }
                    }
                    return true;
                }

                public function rowCount(): int
                {
                    return 1;
                }
            };
        }
    }
}

if (!class_exists(ArrayBox::class)) {
    class ArrayBox
    {
        /** @var array<int|string, mixed> */
        public array $items;

        public function __construct(array $initial = [])
        {
            $this->items = $initial;
        }
    }
}

final class MailAdministrationAndMonitorTest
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
        $this->testMailCenterProfileAndIngestModels();
        $this->testMailAdministrationServiceCenterProfileCRUDAndAudit();
        $this->testMailAdministrationGlobalSettingsValidationAndAudit();
        $this->testSenderInboundMailboxCheck();
        $this->testEffectiveSenderResolutionAndFallbacks();
        $this->testMailMonitorQueueStatsAndFiltering();
        $this->testMailMonitorSingleQueueRetryAndAudit();
        $this->testMailMonitorBatchQueueRetryAndAudit();
        $this->testMailMonitorQueueCancelAndAudit();
        $this->testMailMonitorReprocessSuppressedMailToTicket();
        $this->testRbacRevisorAndTeamleadScoping();
        $this->testMailMonitorRepositoryCancelQueueItemSql();

        echo "[OK] MailAdministrationAndMonitorTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testStrictTypingAndDtoImmutability(): void
    {
        $classes = [
            SaveMailCenterProfileDto::class,
            SaveGlobalMailSettingsDto::class,
            SenderMailboxCheckResultDto::class,
            MailMonitorStatsDto::class,
            MailCenterProfile::class,
            MailIngestLog::class,
            MailQueueItem::class,
            MailQueueStatus::class,
            SenderMailboxCheckStatus::class,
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
        // 1. MailQueueStatus
        $this->assertSame('queued', MailQueueStatus::QUEUED->value, 'QUEUED value');
        $this->assertSame('sending', MailQueueStatus::SENDING->value, 'SENDING value');
        $this->assertSame('sent', MailQueueStatus::SENT->value, 'SENT value');
        $this->assertSame('failed', MailQueueStatus::FAILED->value, 'FAILED value');
        $this->assertSame('cancelled', MailQueueStatus::CANCELLED->value, 'CANCELLED value');

        $this->assertSame('In Warteschlange', MailQueueStatus::QUEUED->label(), 'QUEUED label');
        $this->assertSame('Abgebrochen', MailQueueStatus::CANCELLED->label(), 'CANCELLED label');
        $this->assertSame('badge-secondary', MailQueueStatus::CANCELLED->badgeClass(), 'CANCELLED badge');
    }

    private function testMailCenterProfileAndIngestModels(): void
    {
        $profile = new MailCenterProfile(
            id:                          1,
            serviceCenterId:             2,
            inboundAccountId:          10,
            outboundAccountId:         11,
            senderDisplayName:         'ServiceAnker HR Support',
            emailSignatureHtml:        '<p>HR Signatur</p>',
            emailSignatureText:        'HR Signatur Plain',
            autoReplyEnabled:          true,
            autoReplySubjectTemplate: 'Eingangsbestätigung: [{ticket_number}] {subject}',
            autoReplyBodyTemplate:    'Ihre Anfrage wurde empfangen.',
            createdAt:                 $this->fixedTime,
            updatedAt:                 $this->fixedTime,
            serviceCenterName:         'Personal (HR)',
        );

        $this->assertSame(1, $profile->id, 'profile id');
        $this->assertSame(2, $profile->serviceCenterId, 'profile center id');
        $this->assertSame('ServiceAnker HR Support', $profile->senderDisplayName, 'display name');
        $this->assertTrue($profile->autoReplyEnabled, 'auto reply enabled');

        $arr = $profile->toArray();
        $this->assertSame('Personal (HR)', $arr['service_center_name'], 'toArray center name');

        $ingestLog = new MailIngestLog(
            id:                     5,
            messageId:              '<test-msg-123@domain.de>',
            inReplyTo:              null,
            senderEmail:            'sender@firma.de',
            subject:                'Hilfe gesucht',
            ticketId:               null,
            actionTaken:            'suppressed_rate_limit',
            suppressionReason:      'Rate-Limit überschritten',
            processedAt:            $this->fixedTime,
            mailAccountId:          10,
            serviceCenterId:        2,
            rawHeaders:             '{"auto-submitted":"no"}',
        );

        $this->assertTrue($ingestLog->isSuppressed(), 'Ingest log isSuppressed');
        $this->assertFalse($ingestLog->isReprocessed(), 'Ingest log not reprocessed yet');
    }

    private function testMailAdministrationServiceCenterProfileCRUDAndAudit(): void
    {
        $auditBox = new ArrayBox();
        $mockAuditLogger = $this->createMockAuditLogger($auditBox);

        $profilesBox = new ArrayBox();
        $mockProfileRepo = $this->createMockCenterProfileRepository($profilesBox);

        $accountsDb = [
            10 => $this->createDummyAccount(10, 'IT-Helpdesk', 'it@firma.de', true, true, false, 1),
            20 => $this->createDummyAccount(20, 'HR-Inbound', 'hr-in@firma.de', true, false, false, 2),
            21 => $this->createDummyAccount(21, 'HR-Outbound', 'hr-out@firma.de', false, true, false, 2),
            99 => $this->createDummyAccount(99, 'Inactive-Mail', 'inact@firma.de', false, false, false, 2),
        ];
        $mockAccountRepo = $this->createMockMailAccountRepository($accountsDb);
        $mockCenterRepo  = $this->createMockServiceCenterRepository();
        $mockSettingsRepo = $this->createMockSettingsRepository();

        $service = new MailAdministrationService(
            profileRepository:       $mockProfileRepo,
            settingsRepository:      $mockSettingsRepo,
            mailAccountRepository:   $mockAccountRepo,
            serviceCenterRepository: $mockCenterRepo,
            auditLogger:             $mockAuditLogger,
            clock:                   $this->clock,
            pdo:                     $this->pdo,
        );

        // 1. Validierung: Ungültiges Center
        $invalidCenterDto = new SaveMailCenterProfileDto(
            serviceCenterId: 999, // existiert nicht
        );
        $caught = false;
        try {
            $service->saveCenterProfile($invalidCenterDto);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Service-Center (ID 999) existiert nicht'), 'Invalid center error');
        }
        $this->assertTrue($caught, 'ValidationException bei ungültigem Service-Center erwartet');

        // 2. Validierung: Inbound-Postfach hat Ingest deaktiviert
        $invalidInboundDto = new SaveMailCenterProfileDto(
            serviceCenterId:   2,
            inboundAccountId:  21, // isIngestEnabled = false
        );
        $caught = false;
        try {
            $service->saveCenterProfile($invalidInboundDto);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'nicht für den E-Mail-Empfang aktiviert'), 'Inbound disabled error');
        }
        $this->assertTrue($caught, 'ValidationException bei inaktivem Inbound-Postfach erwartet');

        // 2b. Validierung: CRLF-Header-Injection in E-Mail-Adresse ablehnen
        $crlfEmailDto = new SaveGlobalMailSettingsDto(
            fallbackSenderEmail: "support@firma.de\r\nBcc: evil@example.com",
        );
        $caughtCrlf = false;
        try {
            $service->saveGlobalSettings($crlfEmailDto);
        } catch (ValidationException $e) {
            $caughtCrlf = true;
        }
        $this->assertTrue($caughtCrlf, 'ValidationException bei CRLF-Injection in fallbackSenderEmail');

        // 3. Erfolgreiches Speichern eines Profils
        $validDto = new SaveMailCenterProfileDto(
            serviceCenterId:          2,
            inboundAccountId:         20,
            outboundAccountId:        21,
            senderDisplayName:        'HR ServiceDesk',
            emailSignatureHtml:       '<p>Mit freundlichen Grüßen, Ihr HR-Team</p>',
            emailSignatureText:       "Mit freundlichen Grüßen,\nIhr HR-Team",
            autoReplyEnabled:         true,
            autoReplySubjectTemplate: 'HR-Eingangsbestätigung: [{ticket_number}] {subject}',
            autoReplyBodyTemplate:    'Ihre HR-Anfrage wurde erfasst.',
        );

        $saved = $service->saveCenterProfile($validDto, userId: 42);
        $this->assertSame(2, $saved->serviceCenterId, 'Saved center id');
        $this->assertSame('HR ServiceDesk', $saved->senderDisplayName, 'Saved sender name');

        // Audit-Log Überprüfung
        $this->assertSame(1, count($auditBox->items), '1 Audit-Log erzeugt');
        $this->assertSame('mail_center_profile', $auditBox->items[0]->entityType, 'Audit entityType');
        $this->assertSame('created', $auditBox->items[0]->action, 'Audit action created');
        $this->assertSame(42, $auditBox->items[0]->actorUserId, 'Audit actorUserId');
    }

    private function testMailAdministrationGlobalSettingsValidationAndAudit(): void
    {
        $auditBox = new ArrayBox();
        $mockAuditLogger = $this->createMockAuditLogger($auditBox);
        $mockSettingsRepo = $this->createMockSettingsRepository();

        $service = new MailAdministrationService(
            profileRepository:       $this->createMockCenterProfileRepository(),
            settingsRepository:      $mockSettingsRepo,
            mailAccountRepository:   $this->createMockMailAccountRepository([]),
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
            auditLogger:             $mockAuditLogger,
            clock:                   $this->clock,
            pdo:                     $this->pdo,
        );

        // 1. Initial Defaults
        $initial = $service->getGlobalSettings();
        $this->assertSame(15, $initial->rateLimitWindowMinutes, 'Default window 15 min');
        $this->assertSame(5, $initial->rateLimitMaxEmails, 'Default max 5 emails');
        $this->assertSame(10, $initial->maxAttachmentSizeMb, 'Default max 10 MB');

        // 2. Validierung: Ungültige E-Mail
        $invalidEmailDto = new SaveGlobalMailSettingsDto(
            fallbackSenderEmail: 'ungueltige-email',
        );
        $caught = false;
        try {
            $service->saveGlobalSettings($invalidEmailDto);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Fallback-Absender-E-Mail-Adresse ist ungültig'), 'Invalid fallback email');
        }
        $this->assertTrue($caught, 'ValidationException bei ungültiger E-Mail');

        // 2b. Validierung: CRLF-Header-Injection in E-Mail-Adresse ablehnen
        $crlfEmailDto = new SaveGlobalMailSettingsDto(
            fallbackSenderEmail: "support@firma.de\r\nBcc: evil@example.com",
        );
        $caughtCrlf = false;
        try {
            $service->saveGlobalSettings($crlfEmailDto);
        } catch (ValidationException $e) {
            $caughtCrlf = true;
        }
        $this->assertTrue($caughtCrlf, 'ValidationException bei CRLF-Injection in fallbackSenderEmail');

        // 3. Erfolgreiches Speichern
        $validDto = new SaveGlobalMailSettingsDto(
            rateLimitWindowMinutes: 30,
            rateLimitMaxEmails:     10,
            maxAttachmentSizeMb:    25,
            globalDisclaimerHtml:   '<small>Vertraulich ServiceAnker</small>',
            globalDisclaimerText:   '-- Vertraulich ServiceAnker',
            fallbackSenderName:     'Konzern Service Desk',
            fallbackSenderEmail:    'support@firma.de',
            loopProtectionEnabled:  true,
            autoReplyEnabled:       true,
        );

        $service->saveGlobalSettings($validDto, userId: 7);

        $updated = $service->getGlobalSettings();
        $this->assertSame(30, $updated->rateLimitWindowMinutes, 'Updated window');
        $this->assertSame(10, $updated->rateLimitMaxEmails, 'Updated max emails');
        $this->assertSame(25, $updated->maxAttachmentSizeMb, 'Updated attachment size');

        $this->assertSame(1, count($auditBox->items), 'Audit log recorded for settings');
        $this->assertSame('system_settings', $auditBox->items[0]->entityType, 'Audit entityType system_settings');
        $this->assertSame('mail_settings_updated', $auditBox->items[0]->action, 'Audit action mail_settings_updated');
    }

    private function testSenderInboundMailboxCheck(): void
    {
        $accountsDb = [
            1 => $this->createDummyAccount(
                id:                1,
                name:              'IT Service Desk',
                email:             'servicedesk@firma.de',
                inboundEnabled:    true,
                outboundEnabled:   true,
                isDefaultOutbound: true,
                serviceCenterId:   1,
                providerType:      MailProviderType::MS_GRAPH,
                graphMailboxUpn:   'shared-it@firma.de',
                lastPollStatus:    MailSyncStatus::SUCCESS,
            ),
            2 => $this->createDummyAccount(
                id:                2,
                name:              'No-Reply Versand',
                email:             'noreply@firma.de',
                inboundEnabled:    false,
                outboundEnabled:   true,
                isDefaultOutbound: false,
                serviceCenterId:   1,
                providerType:      MailProviderType::IMAP_SMTP,
                graphMailboxUpn:   'stale-upn@firma.de',
            ),
            3 => $this->createDummyAccount(
                id:                3,
                name:              'HR Postfach (Fehler)',
                email:             'hr@firma.de',
                inboundEnabled:    true,
                outboundEnabled:   true,
                isDefaultOutbound: false,
                serviceCenterId:   2,
                providerType:      MailProviderType::IMAP_SMTP,
                graphMailboxUpn:   null,
                lastPollStatus:    MailSyncStatus::FAILED,
            ),
            4 => $this->createDummyAccount(
                id:                4,
                name:              'Priorität Inaktiv Direkt',
                email:             'shared-priority@firma.de',
                inboundEnabled:    false,
                outboundEnabled:   true,
                isDefaultOutbound: false,
                serviceCenterId:   1,
                providerType:      MailProviderType::IMAP_SMTP,
                graphMailboxUpn:   null,
            ),
            5 => $this->createDummyAccount(
                id:                5,
                name:              'Priorität Aktiv UPN',
                email:             'alias-priority@firma.de',
                inboundEnabled:    true,
                outboundEnabled:   true,
                isDefaultOutbound: false,
                serviceCenterId:   1,
                providerType:      MailProviderType::MS_GRAPH,
                graphMailboxUpn:   'shared-priority@firma.de',
            ),
        ];

        $service = new MailAdministrationService(
            profileRepository:       $this->createMockCenterProfileRepository(),
            settingsRepository:      $this->createMockSettingsRepository(),
            mailAccountRepository:   $this->createMockMailAccountRepository($accountsDb),
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
            auditLogger:             $this->createMockAuditLogger(),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
        );

        // 1. Direkter Treffer, aktiv (case-insensitive & getrimmt)
        $resActive = $service->checkSenderInboundMailbox('  ServiceDesk@Firma.de  ');
        $this->assertSame(SenderMailboxCheckStatus::ACTIVE, $resActive->status, 'Direct active status');
        $this->assertTrue($resActive->isInboundActive(), 'isInboundActive true');
        $this->assertSame('servicedesk@firma.de', $resActive->email, 'Normalized email');
        $this->assertSame(1, $resActive->accountId, 'Matched account id 1');
        $this->assertSame('IT Service Desk', $resActive->accountName, 'Matched account name');
        $this->assertFalse($resActive->matchedViaGraphUpn, 'Direct match not via UPN');
        $this->assertSame('success', $resActive->lastPollStatus, 'lastPollStatus success');

        // 2. Treffer über MS Graph Shared-Mailbox-UPN
        $resUpn = $service->checkSenderInboundMailbox('SHARED-IT@firma.de');
        $this->assertSame(SenderMailboxCheckStatus::ACTIVE, $resUpn->status, 'Graph UPN active status');
        $this->assertSame(1, $resUpn->accountId, 'Graph UPN account id 1');
        $this->assertTrue($resUpn->matchedViaGraphUpn, 'Matched via Graph UPN');

        // 3. Vorhandenes Postfach, aber E-Mail-Abruf deaktiviert
        $resInactive = $service->checkSenderInboundMailbox('noreply@firma.de');
        $this->assertSame(SenderMailboxCheckStatus::INACTIVE, $resInactive->status, 'Inactive inbound status');
        $this->assertFalse($resInactive->isInboundActive(), 'isInboundActive false for inactive');
        $this->assertSame(2, $resInactive->accountId, 'Matched inactive account id 2');
        $this->assertFalse($resInactive->isIngestEnabled, 'isIngestEnabled false');

        // 4. IMAP/SMTP-Konto darf veraltete graphMailboxUpn NICHT matchen
        $resStaleUpn = $service->checkSenderInboundMailbox('stale-upn@firma.de');
        $this->assertSame(SenderMailboxCheckStatus::MISSING, $resStaleUpn->status, 'IMAP account ignores stale graphMailboxUpn');

        // 5. Kein passendes Postfach vorhanden
        $resMissing = $service->checkSenderInboundMailbox('unbekannt@firma.de');
        $this->assertSame(SenderMailboxCheckStatus::MISSING, $resMissing->status, 'Missing mailbox status');
        $this->assertSame(null, $resMissing->accountId, 'Missing mailbox has null accountId');
        $this->assertFalse($resMissing->isInboundActive(), 'Missing mailbox isInboundActive false');

        // 6. Ungültige Adressen (leer, Syntaxfehler, CRLF-Injection)
        $this->assertSame(SenderMailboxCheckStatus::INVALID, $service->checkSenderInboundMailbox('')->status, 'Empty email invalid');
        $this->assertSame(SenderMailboxCheckStatus::INVALID, $service->checkSenderInboundMailbox('kein-at-zeichen')->status, 'Malformed email invalid');
        $this->assertSame(SenderMailboxCheckStatus::INVALID, $service->checkSenderInboundMailbox("servicedesk@firma.de\nX-Injected: 1")->status, 'CRLF email invalid');

        // 7. Aktives Postfach über UPN gewinnt gegenüber inaktivem Direkt-Treffer
        $resPriority = $service->checkSenderInboundMailbox('shared-priority@firma.de');
        $this->assertSame(SenderMailboxCheckStatus::ACTIVE, $resPriority->status, 'Active UPN beats inactive direct match');
        $this->assertSame(5, $resPriority->accountId, 'Priority picks active account 5');
        $this->assertTrue($resPriority->matchedViaGraphUpn, 'Priority matched via UPN');

        // 8. Fehlerhafter letzter Abruf wird im DTO mitgegeben
        $resFailedPoll = $service->checkSenderInboundMailbox('hr@firma.de');
        $this->assertSame(SenderMailboxCheckStatus::ACTIVE, $resFailedPoll->status, 'Active despite last poll failure');
        $this->assertSame('failed', $resFailedPoll->lastPollStatus, 'lastPollStatus failed propagated');

        // 9. Vorab geladene Kontenliste wird respektiert
        $resPreloaded = $service->checkSenderInboundMailbox('servicedesk@firma.de', preloadedAccounts: []);
        $this->assertSame(SenderMailboxCheckStatus::MISSING, $resPreloaded->status, 'Empty preloadedAccounts yields missing');

        // 10. Serialisierung über toArray()
        $arr = $resActive->toArray();
        $this->assertSame('active', $arr['status'], 'toArray status');
        $this->assertSame(1, $arr['account_id'], 'toArray account_id');
        $this->assertSame('IT Service Desk', $arr['account_name'], 'toArray account_name');
    }

    private function testEffectiveSenderResolutionAndFallbacks(): void
    {
        $profilesBox = new ArrayBox();
        $accountsDb = [
            1 => $this->createDummyAccount(1, 'IT ServiceDesk Outbound', 'it-out@firma.de', true, true, true, 1),
            2 => $this->createDummyAccount(2, 'HR Shared Mailbox', 'hr-out@firma.de', true, true, false, 2),
        ];

        $mockProfileRepo = $this->createMockCenterProfileRepository($profilesBox);
        $mockAccountRepo = $this->createMockMailAccountRepository($accountsDb);
        $mockSettingsRepo = $this->createMockSettingsRepository();

        $service = new MailAdministrationService(
            profileRepository:       $mockProfileRepo,
            settingsRepository:      $mockSettingsRepo,
            mailAccountRepository:   $mockAccountRepo,
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
            auditLogger:             $this->createMockAuditLogger(),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
        );

        // Fall 1: Center 1 hat kein spezifisches Profil -> Nutzt Default Outbound Account & Globalen Disclaimer
        $effective1 = $service->resolveEffectiveSender(serviceCenterId: 1);
        $this->assertSame('it-out@firma.de', $effective1['fromEmail'], 'Center 1 from email');
        $this->assertSame(1, $effective1['outboundAccountId'], 'Center 1 outbound account id');

        // Fall 2: Center 2 hat ein spezifisches Profil
        $profile2 = new SaveMailCenterProfileDto(
            serviceCenterId:    2,
            outboundAccountId:  2,
            senderDisplayName:  'HR Service Center',
            emailSignatureHtml: '<b>HR Datenschutzhinweis</b>',
            emailSignatureText: 'HR Datenschutzhinweis',
            autoReplyEnabled:   false,
        );
        $service->saveCenterProfile($profile2);

        $effective2 = $service->resolveEffectiveSender(serviceCenterId: 2);
        $this->assertSame('hr-out@firma.de', $effective2['fromEmail'], 'Center 2 from email');
        $this->assertSame('HR Service Center', $effective2['fromName'], 'Center 2 from display name');
        $this->assertSame(2, $effective2['outboundAccountId'], 'Center 2 outbound account id');
        $this->assertFalse($effective2['autoReplyEnabled'], 'Center 2 auto reply disabled');
        $this->assertTrue(str_contains($effective2['signatureHtml'], 'HR Datenschutzhinweis'), 'Signature contains HR note');
    }

    private function testMailMonitorQueueStatsAndFiltering(): void
    {
        $queueBox = new ArrayBox([
            1 => $this->createDummyQueueItem(1, 1, 'user1@firma.de', 'Ticket 1', MailQueueStatus::QUEUED, 0, 1),
            2 => $this->createDummyQueueItem(2, 1, 'user2@firma.de', 'Ticket 2', MailQueueStatus::FAILED, 3, 1, 'SMTP 550 User unknown'),
            3 => $this->createDummyQueueItem(3, 2, 'hr-user@firma.de', 'HR Betreff', MailQueueStatus::SENT, 1, 2),
            4 => $this->createDummyQueueItem(4, 2, 'hr-colleague@firma.de', 'HR Storno', MailQueueStatus::CANCELLED, 1, 2),
        ]);

        $ingestBox = new ArrayBox([
            101 => $this->createDummyIngestLog(101, 'sender1@firma.de', 'Auto-Reply', 'suppressed_loop_header', 1),
            102 => $this->createDummyIngestLog(102, 'sender2@firma.de', 'Neue Störung', 'ticket_created', 1, 55),
        ]);

        $monitorRepo = $this->createMockMailMonitorRepository($queueBox, $ingestBox);

        $monitorService = new MailMonitorService(
            monitorRepository:       $monitorRepo,
            auditLogger:             $this->createMockAuditLogger(),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
            ticketService:           $this->createMockTicketService(),
            ticketRepository:        $this->createMockTicketRepository(),
            userRepository:          $this->createMockUserRepository(),
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
        );

        $stats = $monitorService->getStats();
        $this->assertSame(1, $stats->queuedCount, 'Queued count');
        $this->assertSame(1, $stats->failedCount, 'Failed count');
        $this->assertSame(1, $stats->sentCount24h, 'Sent count');
        $this->assertSame(1, $stats->cancelledCount, 'Cancelled count');

        // Filterung nach Status
        $failedItems = $monitorService->getQueueItems(status: MailQueueStatus::FAILED);
        $this->assertSame(1, count($failedItems), '1 failed queue item');
        $this->assertSame(2, $failedItems[0]->id, 'Failed item ID');

        // Filterung nach Service-Center
        $center2Items = $monitorService->getQueueItems(serviceCenterId: 2);
        $this->assertSame(2, count($center2Items), '2 items in center 2');

        // Suche
        $searched = $monitorService->getQueueItems(search: 'user2@firma.de');
        $this->assertSame(1, count($searched), '1 item found by search');
    }

    private function testMailMonitorSingleQueueRetryAndAudit(): void
    {
        $queueBox = new ArrayBox([
            2 => $this->createDummyQueueItem(2, 1, 'user2@firma.de', 'Ticket 2', MailQueueStatus::FAILED, 3, 1, 'SMTP 550 User unknown'),
            3 => $this->createDummyQueueItem(3, 1, 'user3@firma.de', 'Ticket 3', MailQueueStatus::SENT, 1, 1),
        ]);
        $auditBox = new ArrayBox();

        $monitorService = new MailMonitorService(
            monitorRepository:       $this->createMockMailMonitorRepository($queueBox),
            auditLogger:             $this->createMockAuditLogger($auditBox),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
            ticketService:           $this->createMockTicketService(),
            ticketRepository:        $this->createMockTicketRepository(),
            userRepository:          $this->createMockUserRepository(),
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
        );

        // 1. Bereits versendete Mail darf nicht erneut eingereiht werden
        $caught = false;
        try {
            $monitorService->retryQueueItem(id: 3, actingUserId: 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Bereits erfolgreich versendete E-Mails können nicht erneut eingereiht werden'), 'Sent retry error');
        }
        $this->assertTrue($caught, 'ValidationException bei Retry von SENT erwartet');

        // 2. Fehlgeschlagene Mail erfolgreich erneut einreihen
        $success = $monitorService->retryQueueItem(id: 2, actingUserId: 42);
        $this->assertTrue($success, 'Retry returned true');

        $retriedItem = $queueBox->items[2];
        $this->assertSame(MailQueueStatus::QUEUED, $retriedItem->status, 'Status reset to QUEUED');
        $this->assertSame(0, $retriedItem->attempts, 'Attempts reset to 0');
        $this->assertSame($this->fixedTime->format('Y-m-d H:i:s'), $retriedItem->lastRetriedAt?->format('Y-m-d H:i:s'), 'lastRetriedAt set');

        // 3. Revisionssicherer Audit-Trail
        $this->assertSame(1, count($auditBox->items), 'Audit log for retry');
        $this->assertSame('mail_queue', $auditBox->items[0]->entityType, 'Audit entityType mail_queue');
        $this->assertSame(2, $auditBox->items[0]->entityId, 'Audit entityId');
        $this->assertSame('retried', $auditBox->items[0]->action, 'Audit action retried');
        $this->assertSame(42, $auditBox->items[0]->actorUserId, 'Audit actorUserId');
    }

    private function testMailMonitorBatchQueueRetryAndAudit(): void
    {
        $queueBox = new ArrayBox([
            1 => $this->createDummyQueueItem(1, 1, 'fail1@firma.de', 'T1', MailQueueStatus::FAILED, 3, 1),
            2 => $this->createDummyQueueItem(2, 1, 'fail2@firma.de', 'T2', MailQueueStatus::FAILED, 3, 1),
            3 => $this->createDummyQueueItem(3, 2, 'fail3@firma.de', 'T3', MailQueueStatus::FAILED, 3, 2),
        ]);
        $auditBox = new ArrayBox();

        $monitorService = new MailMonitorService(
            monitorRepository:       $this->createMockMailMonitorRepository($queueBox),
            auditLogger:             $this->createMockAuditLogger($auditBox),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
            ticketService:           $this->createMockTicketService(),
            ticketRepository:        $this->createMockTicketRepository(),
            userRepository:          $this->createMockUserRepository(),
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
        );

        // Batch Retry für Center 1
        $count = $monitorService->retryFailedBatch(serviceCenterId: 1, actingUserId: 10);
        $this->assertSame(2, $count, '2 items retried in Center 1');

        $this->assertSame(MailQueueStatus::QUEUED, $queueBox->items[1]->status, 'Item 1 is queued');
        $this->assertSame(MailQueueStatus::QUEUED, $queueBox->items[2]->status, 'Item 2 is queued');
        $this->assertSame(MailQueueStatus::FAILED, $queueBox->items[3]->status, 'Item 3 in Center 2 remains failed');

        $this->assertSame(1, count($auditBox->items), 'Batch retry audit log');
        $this->assertSame('batch_retried', $auditBox->items[0]->action, 'Audit action batch_retried');
    }

    private function testMailMonitorQueueCancelAndAudit(): void
    {
        $queueBox = new ArrayBox([
            1 => $this->createDummyQueueItem(1, 1, 'loop@firma.de', 'Loop Mail', MailQueueStatus::QUEUED, 0, 1),
            2 => $this->createDummyQueueItem(2, 1, 'sent@firma.de', 'Sent Mail', MailQueueStatus::SENT, 1, 1),
        ]);
        $auditBox = new ArrayBox();

        $monitorService = new MailMonitorService(
            monitorRepository:       $this->createMockMailMonitorRepository($queueBox),
            auditLogger:             $this->createMockAuditLogger($auditBox),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
            ticketService:           $this->createMockTicketService(),
            ticketRepository:        $this->createMockTicketRepository(),
            userRepository:          $this->createMockUserRepository(),
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
        );

        // 1. Sent Mail kann nicht abgebrochen werden
        $caught = false;
        try {
            $monitorService->cancelQueueItem(id: 2, actingUserId: 1);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Bereits versendete Nachrichten können nicht storniert werden'), 'Sent cancel error');
        }
        $this->assertTrue($caught, 'ValidationException bei Cancel von SENT');

        // 2. Queued Mail erfolgreich abbrechen
        $success = $monitorService->cancelQueueItem(id: 1, actingUserId: 99, reason: 'Endlosschleife gestoppt');
        $this->assertTrue($success, 'Cancel returned true');

        $cancelledItem = $queueBox->items[1];
        $this->assertSame(MailQueueStatus::CANCELLED, $cancelledItem->status, 'Status is CANCELLED');
        $this->assertSame(99, $cancelledItem->cancelledByUserId, 'cancelledByUserId set');
        $this->assertSame($this->fixedTime->format('Y-m-d H:i:s'), $cancelledItem->cancelledAt?->format('Y-m-d H:i:s'), 'cancelledAt set');

        // Audit Log
        $this->assertSame(1, count($auditBox->items), 'Audit log for cancel');
        $this->assertSame('cancelled', $auditBox->items[0]->action, 'Audit action cancelled');
        $this->assertSame('Endlosschleife gestoppt', $auditBox->items[0]->newValues['reason'] ?? '', 'Audit cancel reason');
    }

    private function testMailMonitorReprocessSuppressedMailToTicket(): void
    {
        $ingestBox = new ArrayBox([
            500 => $this->createDummyIngestLog(500, 'kunde@partner.de', 'Dringende Anfrage', 'suppressed_rate_limit', 1),
        ]);
        $auditBox = new ArrayBox();

        $ticketService = $this->createMockTicketService();
        $monitorService = new MailMonitorService(
            monitorRepository:       $this->createMockMailMonitorRepository(null, $ingestBox),
            auditLogger:             $this->createMockAuditLogger($auditBox),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
            ticketService:           $ticketService,
            ticketRepository:        $this->createMockTicketRepository(),
            userRepository:          $this->createMockUserRepository(),
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
        );

        // Reprozessieren
        $ticketId = $monitorService->reprocessSuppressedMail(
            logId:                 500,
            actingUserId:          15,
            targetServiceCenterId: 1,
            customComment:         'Ausnahmsweise freigegeben nach Rücksprache mit Kunden.',
        );

        $this->assertSame(1001, $ticketId, 'Created ticket id');

        $log = $ingestBox->items[500];
        $this->assertSame('reprocessed', $log->actionTaken, 'Action taken updated to reprocessed');
        $this->assertSame(1001, $log->ticketId, 'Ticket id set on log');
        $this->assertSame(15, $log->reprocessedByUserId, 'Reprocessed by user id');
        $this->assertSame($this->fixedTime->format('Y-m-d H:i:s'), $log->reprocessedAt?->format('Y-m-d H:i:s'), 'Reprocessed at set');

        // Re-Reprozessieren muss abgelehnt werden
        $caught = false;
        try {
            $monitorService->reprocessSuppressedMail(logId: 500, actingUserId: 15);
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'bereits erfolgreich reprozessiert'), 'Already reprocessed error');
        }
        $this->assertTrue($caught, 'ValidationException bei Mehrfach-Reprozessierung');

        // Audit Log
        $this->assertSame(1, count($auditBox->items), 'Audit log for reprocess');
        $this->assertSame('mail_ingest_log', $auditBox->items[0]->entityType, 'Audit entityType mail_ingest_log');
        $this->assertSame('reprocessed', $auditBox->items[0]->action, 'Audit action reprocessed');
    }

    private function testRbacRevisorAndTeamleadScoping(): void
    {
        $queueBox = new ArrayBox([
            10 => $this->createDummyQueueItem(10, 1, 'it-mail@firma.de', 'IT Mail', MailQueueStatus::FAILED, 3, 1),
            20 => $this->createDummyQueueItem(20, 2, 'hr-mail@firma.de', 'HR Mail', MailQueueStatus::FAILED, 3, 2),
        ]);
        $ingestBox = new ArrayBox([
            100 => $this->createDummyIngestLog(100, 'it@partner.de', 'IT Ingest', 'suppressed_loop_header', 1),
            200 => $this->createDummyIngestLog(200, 'hr@partner.de', 'HR Ingest', 'suppressed_loop_header', 2),
        ]);

        $centerRepo = $this->createMockServiceCenterRepository(); // User 50 ist nur Center 1 (IT) zugeordnet
        $monitorService = new MailMonitorService(
            monitorRepository:       $this->createMockMailMonitorRepository($queueBox, $ingestBox),
            auditLogger:             $this->createMockAuditLogger(),
            clock:                   $this->clock,
            pdo:                     $this->pdo,
            ticketService:           $this->createMockTicketService(),
            ticketRepository:        $this->createMockTicketRepository(),
            userRepository:          $this->createMockUserRepository(),
            serviceCenterRepository: $centerRepo,
        );

        // 1. Revisor Schreibschutz
        $caught = false;
        try {
            $monitorService->retryQueueItem(id: 10, actingUserId: 99, userRole: 'revisor');
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Schreibschutz aktiv'), 'Revisor write blocked');
        }
        $this->assertTrue($caught, 'Revisor must be blocked from retry');

        $caught = false;
        try {
            $monitorService->cancelQueueItem(id: 10, actingUserId: 99, userRole: 'revisor');
        } catch (ValidationException $e) {
            $caught = true;
        }
        $this->assertTrue($caught, 'Revisor must be blocked from cancel');

        $caught = false;
        try {
            $monitorService->reprocessSuppressedMail(logId: 100, actingUserId: 99, userRole: 'revisor');
        } catch (ValidationException $e) {
            $caught = true;
        }
        $this->assertTrue($caught, 'Revisor must be blocked from reprocess');

        // 2. Teamlead Scoping: User 50 (Teamlead in Center 1) versucht Center 2 (HR) zu retryen
        $caught = false;
        try {
            $monitorService->retryQueueItem(id: 20, actingUserId: 50, userRole: 'teamlead');
        } catch (ValidationException $e) {
            $caught = true;
            $this->assertTrue(str_contains($e->getMessage(), 'Zugriff verweigert'), 'Teamlead cross-center blocked');
        }
        $this->assertTrue($caught, 'Teamlead cross-center operation must be blocked');

        // Aber in eigenem Center 1 ist Teamlead autorisiert:
        $success = $monitorService->retryQueueItem(id: 10, actingUserId: 50, userRole: 'teamlead');
        $this->assertTrue($success, 'Teamlead can retry items within own center');
    }

    private function testMailMonitorRepositoryCancelQueueItemSql(): void
    {
        $mockPdo = new MockPdo();
        $realRepo = new MailMonitorRepository($mockPdo);

        $now = new DateTimeImmutable('2026-10-17 12:00:00');
        $result = $realRepo->cancelQueueItem(id: 1, userId: 42, cancelledAtUtc: $now);

        $this->assertTrue($result, 'cancelQueueItem should succeed');
        $this->assertTrue($mockPdo->lastPreparedSql !== null, 'Prepared SQL should be present');
        $this->assertTrue(str_contains((string) $mockPdo->lastPreparedSql, ':not_cancelled_status'), 'Should use distinct placeholder');
        $this->assertSame(42, $mockPdo->lastExecutedParams[':cancelled_by_user_id'] ?? null, 'cancelled_by_user_id should match');
        $this->assertSame(1, $mockPdo->lastExecutedParams[':id'] ?? null, 'id should match');
    }

    // ------------------------------------------------------------------------
    // Hilfsmethoden & Mocks
    // ------------------------------------------------------------------------

    private function createDummyAccount(
        int $id,
        string $name,
        string $email,
        bool $inboundEnabled,
        bool $outboundEnabled,
        bool $isDefaultOutbound,
        int $serviceCenterId,
        MailProviderType $providerType = MailProviderType::MS_GRAPH,
        ?string $graphMailboxUpn = null,
        ?MailSyncStatus $lastPollStatus = null,
    ): MailAccount {
        return new MailAccount(
            id:                     $id,
            name:                   $name,
            emailAddress:           $email,
            fromName:               $name,
            providerType:           $providerType,
            targetServiceCenterId:  $serviceCenterId,
            defaultCategory:        'E-Mail & Kommunikation',
            tenantId:               'tenant-123',
            clientId:               'client-123',
            clientSecretEncrypted:  'enc-secret',
            graphMailboxUpn:        $graphMailboxUpn ?? ($providerType === MailProviderType::MS_GRAPH ? $email : null),
            graphFolder:            'Inbox',
            graphPostAction:        \App\Enums\MailPostProcessAction::MARK_READ,
            graphArchiveFolder:     null,
            cachedAccessTokenEncrypted: null,
            tokenExpiresAt:         null,
            imapHost:               null,
            imapPort:               null,
            imapEncryption:         null,
            imapUsername:           null,
            imapPasswordEncrypted:  null,
            smtpHost:               null,
            smtpPort:               null,
            smtpEncryption:         null,
            smtpUsername:           null,
            smtpPasswordEncrypted:  null,
            isIngestEnabled:        $inboundEnabled,
            isOutboundEnabled:      $outboundEnabled,
            isDefaultOutbound:      $isDefaultOutbound,
            importAttachments:      true,
            lastPolledAt:           null,
            lastPollStatus:         $lastPollStatus,
            lastPollMessage:        null,
            createdAt:              $this->fixedTime,
            updatedAt:              $this->fixedTime,
        );
    }

    private function createDummyQueueItem(
        int $id,
        ?int $ticketId,
        string $email,
        string $subject,
        MailQueueStatus $status,
        int $attempts,
        ?int $serviceCenterId,
        ?string $lastError = null,
    ): MailQueueItem {
        return new MailQueueItem(
            id:                  $id,
            ticketId:            $ticketId,
            recipientEmail:      $email,
            recipientName:       'Empfänger',
            subject:             $subject,
            bodyText:            'Text',
            eventName:           'ticket.created',
            messageIdHeader:     "<msg-{$id}@serviceanker.local>",
            inReplyToHeader:     null,
            status:              $status,
            attempts:            $attempts,
            maxAttempts:         3,
            lastError:           $lastError,
            scheduledAt:         $this->fixedTime,
            sentAt:              $status === MailQueueStatus::SENT ? $this->fixedTime : null,
            createdAt:           $this->fixedTime,
            mailAccountId:       1,
            serviceCenterId:     $serviceCenterId,
            cancelledAt:         $status === MailQueueStatus::CANCELLED ? $this->fixedTime : null,
            cancelledByUserId:   $status === MailQueueStatus::CANCELLED ? 1 : null,
            lastRetriedAt:       null,
        );
    }

    private function createDummyIngestLog(
        int $id,
        string $sender,
        string $subject,
        string $actionTaken,
        ?int $serviceCenterId,
        ?int $ticketId = null,
    ): MailIngestLog {
        return new MailIngestLog(
            id:                     $id,
            messageId:              "<ingest-{$id}@domain.de>",
            inReplyTo:              null,
            senderEmail:            $sender,
            subject:                $subject,
            ticketId:               $ticketId,
            actionTaken:            $actionTaken,
            suppressionReason:      str_starts_with($actionTaken, 'suppressed_') ? 'Test-Grund' : null,
            processedAt:            $this->fixedTime,
            mailAccountId:          1,
            serviceCenterId:        $serviceCenterId,
            rawHeaders:             '{}',
        );
    }

    private function createMockAuditLogger(?ArrayBox $auditBox = null): AuditLoggerService
    {
        $box = $auditBox ?? new ArrayBox();
        $repo = new class($this->pdo, $box) extends AuditLogRepository {
            public function __construct(PDO $pdo, private ArrayBox $box) {
                parent::__construct($pdo);
            }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int {
                $this->box->items[] = $dto;
                return count($this->box->items);
            }
        };

        return new AuditLoggerService($repo, $this->clock);
    }

    private function createMockCenterProfileRepository(?ArrayBox $profilesBox = null): MailCenterProfileRepository
    {
        $box = $profilesBox ?? new ArrayBox();
        return new class($this->pdo, $box) extends MailCenterProfileRepository {
            public function __construct(PDO $pdo, private ArrayBox $box) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?MailCenterProfile {
                foreach ($this->box->items as $p) {
                    if ($p->id === $id) return $p;
                }
                return null;
            }
            public function findByServiceCenterId(int $serviceCenterId): ?MailCenterProfile {
                return $this->box->items[$serviceCenterId] ?? null;
            }
            public function findAll(): array {
                return array_values($this->box->items);
            }
            public function save(SaveMailCenterProfileDto $dto, DateTimeImmutable $nowUtc): MailCenterProfile {
                $id = $this->box->items[$dto->serviceCenterId]->id ?? count($this->box->items) + 1;
                $p = new MailCenterProfile(
                    id:                          $id,
                    serviceCenterId:             $dto->serviceCenterId,
                    inboundAccountId:          $dto->inboundAccountId,
                    outboundAccountId:         $dto->outboundAccountId,
                    senderDisplayName:         $dto->senderDisplayName,
                    emailSignatureHtml:        $dto->emailSignatureHtml,
                    emailSignatureText:        $dto->emailSignatureText,
                    autoReplyEnabled:          $dto->autoReplyEnabled,
                    autoReplySubjectTemplate: $dto->autoReplySubjectTemplate,
                    autoReplyBodyTemplate:    $dto->autoReplyBodyTemplate,
                    createdAt:                 $nowUtc,
                    updatedAt:                 $nowUtc,
                );
                $this->box->items[$dto->serviceCenterId] = $p;
                return $p;
            }
        };
    }

    private function createMockSettingsRepository(): MailSettingsRepository
    {
        return new class($this->pdo) extends MailSettingsRepository {
            private array $settings = [
                'mail_rate_limit_window_minutes' => '15',
                'mail_rate_limit_max_emails'     => '5',
                'mail_max_attachment_size_mb'    => '10',
                'mail_global_disclaimer_html'    => '',
                'mail_global_disclaimer_text'    => '',
                'mail_fallback_sender_name'      => 'ServiceAnker Service Desk',
                'mail_fallback_sender_email'     => 'servicedesk@serviceanker.local',
                'mail_loop_protection_enabled'   => '1',
                'mail_auto_reply_enabled'        => '1',
            ];
            public function get(string $key, ?string $default = null): ?string {
                return $this->settings[$key] ?? $default;
            }
            public function getAll(): array {
                return $this->settings;
            }
            public function set(string $key, ?string $value, DateTimeImmutable $nowUtc): void {
                $this->settings[$key] = (string) $value;
            }
        };
    }

    private function createMockMailAccountRepository(array $accountsDb): MailAccountRepository
    {
        return new class($this->pdo, $accountsDb) extends MailAccountRepository {
            public function __construct(PDO $pdo, private array $accounts) {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?MailAccount {
                return $this->accounts[$id] ?? null;
            }
            public function findAll(): array {
                return array_values($this->accounts);
            }
            public function findDefaultOutboundAccount(): ?MailAccount {
                foreach ($this->accounts as $acc) {
                    if ($acc->isDefaultOutbound) return $acc;
                }
                return null;
            }
        };
    }

    private function createMockServiceCenterRepository(): ServiceCenterRepository
    {
        return new class($this->pdo) extends ServiceCenterRepository {
            public function findById(int $id): ?ServiceCenter {
                if ($id === 1) return new ServiceCenter(1, 'it', 'IT', 'IT-Service', null, null, null, false, true, new DateTimeImmutable(), new DateTimeImmutable());
                if ($id === 2) return new ServiceCenter(2, 'hr', 'HR', 'Personal (HR)', null, null, null, true, true, new DateTimeImmutable(), new DateTimeImmutable());
                return null;
            }
            public function findAll(): array {
                return [
                    $this->findById(1),
                    $this->findById(2),
                ];
            }
            public function findCentersForUser(int $userId): array {
                if ($userId === 50) {
                    return [$this->findById(1)]; // User 50 ist nur Center 1 zugeordnet
                }
                return $this->findAll();
            }
            public function findLeadCentersForUser(int $userId): array {
                return $this->findCentersForUser($userId);
            }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool {
                if ($userId === 50) {
                    return $centerId === 1; // User 50 nur in Center 1
                }
                return true;
            }
            public function isUserLeadOfCenter(int $centerId, int $userId): bool {
                return $this->isUserAssignedToCenter($centerId, $userId);
            }
        };
    }

    private function createMockMailMonitorRepository(?ArrayBox $queueBox = null, ?ArrayBox $ingestBox = null): MailMonitorRepository
    {
        $qBox = $queueBox ?? new ArrayBox();
        $iBox = $ingestBox ?? new ArrayBox();

        return new class($this->pdo, $qBox, $iBox) extends MailMonitorRepository {
            public function __construct(PDO $pdo, private ArrayBox $queueBox, private ArrayBox $ingestBox) {
                parent::__construct($pdo);
            }
            public function findQueueItems(?MailQueueStatus $status = null, ?int $serviceCenterId = null, ?string $search = null, int $limit = 50, int $offset = 0): array {
                $results = [];
                foreach ($this->queueBox->items as $item) {
                    if ($status !== null && $item->status !== $status) continue;
                    if ($serviceCenterId !== null && $item->serviceCenterId !== $serviceCenterId) continue;
                    if ($search !== null && !str_contains($item->recipientEmail, $search) && !str_contains($item->subject, $search)) continue;
                    $results[] = $item;
                }
                return $results;
            }
            public function countQueueItems(?MailQueueStatus $status = null, ?int $serviceCenterId = null, ?string $search = null): int {
                return count($this->findQueueItems($status, $serviceCenterId, $search));
            }
            public function findQueueItemById(int $id): ?MailQueueItem {
                return $this->queueBox->items[$id] ?? null;
            }
            public function retryQueueItem(int $id, DateTimeImmutable $scheduledAtUtc, DateTimeImmutable $nowUtc): bool {
                if (!isset($this->queueBox->items[$id])) return false;
                $old = $this->queueBox->items[$id];
                $this->queueBox->items[$id] = new MailQueueItem(
                    id: $old->id, ticketId: $old->ticketId, recipientEmail: $old->recipientEmail, recipientName: $old->recipientName,
                    subject: $old->subject, bodyText: $old->bodyText, eventName: $old->eventName, messageIdHeader: $old->messageIdHeader,
                    inReplyToHeader: $old->inReplyToHeader, status: MailQueueStatus::QUEUED, attempts: 0, maxAttempts: $old->maxAttempts,
                    lastError: null, scheduledAt: $scheduledAtUtc, sentAt: $old->sentAt, createdAt: $old->createdAt, mailAccountId: $old->mailAccountId,
                    serviceCenterId: $old->serviceCenterId, cancelledAt: null, cancelledByUserId: null, lastRetriedAt: $nowUtc,
                );
                return true;
            }
            public function retryFailedBatch(?int $serviceCenterId, DateTimeImmutable $scheduledAtUtc, DateTimeImmutable $nowUtc): int {
                $count = 0;
                foreach ($this->queueBox->items as $id => $item) {
                    if ($item->status === MailQueueStatus::FAILED) {
                        if ($serviceCenterId !== null && $item->serviceCenterId !== $serviceCenterId) continue;
                        $this->retryQueueItem($id, $scheduledAtUtc, $nowUtc);
                        $count++;
                    }
                }
                return $count;
            }
            public function cancelQueueItem(int $id, int $userId, DateTimeImmutable $cancelledAtUtc): bool {
                if (!isset($this->queueBox->items[$id])) return false;
                $old = $this->queueBox->items[$id];
                $this->queueBox->items[$id] = new MailQueueItem(
                    id: $old->id, ticketId: $old->ticketId, recipientEmail: $old->recipientEmail, recipientName: $old->recipientName,
                    subject: $old->subject, bodyText: $old->bodyText, eventName: $old->eventName, messageIdHeader: $old->messageIdHeader,
                    inReplyToHeader: $old->inReplyToHeader, status: MailQueueStatus::CANCELLED, attempts: $old->attempts, maxAttempts: $old->maxAttempts,
                    lastError: $old->lastError, scheduledAt: $old->scheduledAt, sentAt: $old->sentAt, createdAt: $old->createdAt, mailAccountId: $old->mailAccountId,
                    serviceCenterId: $old->serviceCenterId, cancelledAt: $cancelledAtUtc, cancelledByUserId: $userId, lastRetriedAt: $old->lastRetriedAt,
                );
                return true;
            }
            public function findIngestLogs(?string $actionTaken = null, ?int $serviceCenterId = null, ?string $search = null, int $limit = 50, int $offset = 0): array {
                $results = [];
                foreach ($this->ingestBox->items as $item) {
                    if ($actionTaken !== null && $item->actionTaken !== $actionTaken) continue;
                    if ($serviceCenterId !== null && $item->serviceCenterId !== $serviceCenterId) continue;
                    if ($search !== null && !str_contains($item->senderEmail, $search) && !str_contains($item->subject, $search)) continue;
                    $results[] = $item;
                }
                return $results;
            }
            public function countIngestLogs(?string $actionTaken = null, ?int $serviceCenterId = null, ?string $search = null): int {
                return count($this->findIngestLogs($actionTaken, $serviceCenterId, $search));
            }
            public function findIngestLogById(int $id): ?MailIngestLog {
                return $this->ingestBox->items[$id] ?? null;
            }
            public function markIngestReprocessed(int $logId, int $ticketId, int $userId, DateTimeImmutable $nowUtc): bool {
                if (!isset($this->ingestBox->items[$logId])) return false;
                $old = $this->ingestBox->items[$logId];
                $this->ingestBox->items[$logId] = new MailIngestLog(
                    id: $old->id, messageId: $old->messageId, inReplyTo: $old->inReplyTo, senderEmail: $old->senderEmail,
                    subject: $old->subject, ticketId: $ticketId, actionTaken: 'reprocessed', suppressionReason: $old->suppressionReason,
                    processedAt: $old->processedAt, mailAccountId: $old->mailAccountId, serviceCenterId: $old->serviceCenterId,
                    rawHeaders: $old->rawHeaders, reprocessedAt: $nowUtc, reprocessedByUserId: $userId,
                );
                return true;
            }
            public function getMonitorStats(?int $serviceCenterId, DateTimeImmutable $nowUtc): MailMonitorStatsDto {
                $q = 0; $s = 0; $sent = 0; $f = 0; $c = 0;
                foreach ($this->queueBox->items as $item) {
                    if ($serviceCenterId !== null && $item->serviceCenterId !== $serviceCenterId) continue;
                    if ($item->status === MailQueueStatus::QUEUED) $q++;
                    if ($item->status === MailQueueStatus::SENDING) $s++;
                    if ($item->status === MailQueueStatus::SENT) $sent++;
                    if ($item->status === MailQueueStatus::FAILED) $f++;
                    if ($item->status === MailQueueStatus::CANCELLED) $c++;
                }
                $ingTotal = 0; $ingSupp = 0; $ingCreated = 0;
                foreach ($this->ingestBox->items as $log) {
                    if ($serviceCenterId !== null && $log->serviceCenterId !== $serviceCenterId) continue;
                    $ingTotal++;
                    if ($log->isSuppressed()) $ingSupp++;
                    if (in_array($log->actionTaken, ['ticket_created', 'reprocessed'], true)) $ingCreated++;
                }
                return new MailMonitorStatsDto($q, $s, $sent, $f, $c, $ingTotal, $ingSupp, $ingCreated);
            }
        };
    }

    private function createMockUserRepository(): UserRepository
    {
        return new class($this->pdo) extends UserRepository {
            public function findByEmail(string $email): ?User {
                return new User(10, 4, UserRole::REQUESTER, 'Requester', 'kunde1', $email, 'hash', 'Kunde', 'Eins', null, null, true, false, null, 0, null, null, new DateTimeImmutable(), new DateTimeImmutable());
            }
            public function findById(int $id): ?User {
                return new User($id, 4, UserRole::REQUESTER, 'Requester', 'kunde1', 'kunde@partner.de', 'hash', 'Kunde', 'Eins', null, null, true, false, null, 0, null, null, new DateTimeImmutable(), new DateTimeImmutable());
            }
            public function findByRole(string $role): array {
                return [$this->findById(10)];
            }
        };
    }

    private function createMockTicketRepository(): TicketRepository
    {
        return new class($this->pdo) extends TicketRepository {
            public function findById(int $id): ?Ticket {
                return null;
            }
        };
    }

    private function createMockTicketService(): TicketService
    {
        $ticketRepo = new class($this->pdo) extends TicketRepository {
            public function insertTicket(string $ticketNumber, \App\Enums\TicketType $type, ?int $catalogItemId, int $requesterId, ?int $assignedAgentId, string $title, string $description, string $category, TicketStatus $status, Impact $impact, Urgency $urgency, \App\Enums\Priority $priority, ?array $customFields, DateTimeImmutable $nowUtc, int $serviceCenterId = 1): int {
                return 1001;
            }
            public function findById(int $id): ?Ticket {
                return new Ticket(
                    id:                  1001,
                    ticketNumber:        'INC-2026-01001',
                    type:                \App\Enums\TicketType::INCIDENT,
                    catalogItemId:       null,
                    catalogItemName:     null,
                    requesterId:         10,
                    requesterName:       'Kunde Eins',
                    requesterDepartment: null,
                    assignedAgentId:     null,
                    assignedAgentName:   null,
                    masterTicketId:      null,
                    title:               'Dringende Anfrage',
                    description:         'Beschreibung',
                    category:            'E-Mail & Kommunikation',
                    status:              TicketStatus::NEW,
                    impact:              Impact::MEDIUM,
                    urgency:             Urgency::MEDIUM,
                    priority:            Priority::P3_MEDIUM,
                    customFields:        null,
                    resolutionSummary:   null,
                    version:             1,
                    resolvedAt:          null,
                    closedAt:            null,
                    createdAt:           new DateTimeImmutable(),
                    updatedAt:           new DateTimeImmutable(),
                    serviceCenterId:     1,
                );
            }
            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {}
            public function updateExternalMessageId(int $ticketId, string $messageId): void {}
        };

        $slaRepo = new class($this->pdo) extends SlaRepository {
            public function findActiveRoutingRules(): array { return []; }
            public function findPausesByTicketId(int $ticketId): array { return []; }
            public function findSubtasksByTicketId(int $ticketId): array { return []; }
            public function getStandardPriority(Impact $i, Urgency $u): \App\Enums\Priority { return \App\Enums\Priority::P3_MEDIUM; }
        };

        $priorityMatrix = (new \ReflectionClass(\App\Services\PriorityMatrixService::class))->newInstanceWithoutConstructor();

        return new TicketService(
            pdo:                     $this->pdo,
            ticketRepository:        $ticketRepo,
            userRepository:          $this->createMockUserRepository(),
            slaRepository:           $slaRepo,
            stateMachine:            new \App\Services\TicketStateMachine(),
            catalogValidator:        new \App\Services\ServiceCatalogValidator(),
            priorityMatrix:          $priorityMatrix,
            slaCalculator:           new \App\Services\SlaCalculatorService($this->clock, $slaRepo),
            attachmentService:       new \App\Services\AttachmentService($ticketRepo, $this->clock),
            auditLogger:             $this->createMockAuditLogger(),
            eventDispatcher:         new \App\Core\EventDispatcher(),
            clock:                   $this->clock,
            serviceCenterRepository: $this->createMockServiceCenterRepository(),
        );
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
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new MailAdministrationAndMonitorTest())->runAll();
}
