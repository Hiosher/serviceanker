<?php
declare(strict_types=1);

namespace Tests\Unit;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__, 2));

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\EmailAuthEvaluationDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\InboundEmailAttachmentDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\InboundThreadActionResultDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveGlobalMailSettingsDto;
use App\Enums\ApplicationDeploymentModel;
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\MailAuthCheckMode;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;
use App\Enums\MailQuarantineStatus;
use App\Enums\Priority;
use App\Enums\ProcurementDocumentCategory;
use App\Enums\ProcurementStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\Listeners\QueueProcurementNotificationMailListener;
use App\Events\ProcurementEmailReceivedEvent;
use App\Events\TicketEmailReceivedEvent;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementAttachment;
use App\Models\AppProcurementEmail;
use App\Models\AppProcurementRequest;
use App\Models\AuditLog;
use App\Models\ChangeComment;
use App\Models\ChangeEmail;
use App\Models\ChangeRequest;
use App\Models\MailAccount;
use App\Models\MailIngestLog;
use App\Models\MailQuarantineAttachment;
use App\Models\ServiceCenter;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketEmail;
use App\Models\User;
use App\Repositories\AppProcurementEmailRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeEmailRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailMonitorRepository;
use App\Repositories\MailSettingsRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketEmailRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AppProcurementPdfService;
use App\Services\AttachmentService;
use App\Services\AuditLoggerService;
use App\Services\ChangeEmailService;
use App\Services\DatabaseMigrationService;
use App\Services\EmailAuthenticationService;
use App\Services\ImapIngestService;
use App\Services\MailMonitorService;
use App\Services\ModuleManagementService;
use App\Services\PriorityMatrixService;
use App\Services\ProcurementEmailService;
use App\Services\ServiceCatalogValidator;
use App\Services\SlaCalculatorService;
use App\Services\SmtpQueueService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use ReflectionClass;
use RuntimeException;

/**
 * Umfassende Unit- & Integrations-Tests für F-118:
 * Sicheres E-Mail-Thread-Matching, RFC-8601-Mail-Auth-Prüfung,
 * Third-Party-Isolation & einheitliche Ingest-Quarantäne.
 */
final class SecureInboundMailThreadingTest
{
    private int $assertions = 0;
    private string $tempDir;
    private DateTimeImmutable $nowUtc;
    private ClockInterface $clock;

    public function __construct()
    {
        $this->tempDir = sys_get_temp_dir() . '/sa_f118_test_' . bin2hex(random_bytes(4));
        $this->nowUtc  = new DateTimeImmutable('2026-12-28 08:00:00', new DateTimeZone('UTC'));
        $now           = $this->nowUtc;
        $this->clock   = new class($now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $t) {}
            public function now(): DateTimeImmutable { return $this->t; }
        };
    }

    public function runAll(): void
    {
        @mkdir($this->tempDir . '/quarantine', 0750, true);
        @mkdir($this->tempDir . '/attachments', 0750, true);
        @mkdir($this->tempDir . '/procurement', 0750, true);

        try {
            $this->testEmailAuthenticationServiceEvaluation();
            $this->testTicketThirdPartyIsolationAndAutoResumeHardening();
            $this->testConfidentialCentersAndStrictSpoofingQuarantineAcrossAllModules();
            $this->testUnifiedQuarantineReleaseDiscardAndRetentionPurge();
            $this->testMigrationsViewsAndTransferOrderParity();

            echo "[OK] SecureInboundMailThreadingTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
        } finally {
            ModuleManagementService::clearCache();
            unset($_ENV['MODULE_TICKETING_ENABLED'], $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'], $_ENV['MODULE_APP_PROCUREMENT_ENABLED']);
            $this->cleanupDir($this->tempDir);
        }
    }

    // =========================================================================
    // 1. RFC-8601 Authentication-Results & geordnete Multi-Header-Auswertung
    // =========================================================================

    private function testEmailAuthenticationServiceEvaluation(): void
    {
        $auth = new EmailAuthenticationService();
        $baseAccount = fn(MailAuthCheckMode $mode, ?string $trusted = null): MailAccount => new MailAccount(
            id: 1, name: 'Support', emailAddress: 'support@corp.de', fromName: 'Support',
            providerType: MailProviderType::IMAP_SMTP, targetServiceCenterId: 1, defaultCategory: 'Allgemein',
            tenantId: null, clientId: null, clientSecretEncrypted: null, graphMailboxUpn: null,
            graphFolder: 'Inbox', graphPostAction: MailPostProcessAction::MARK_READ, graphArchiveFolder: null,
            cachedAccessTokenEncrypted: null, tokenExpiresAt: null,
            imapHost: 'imap.corp.de', imapPort: 993, imapEncryption: 'ssl', imapUsername: 'u', imapPasswordEncrypted: null,
            smtpHost: 'smtp.corp.de', smtpPort: 587, smtpEncryption: 'tls', smtpUsername: 'u', smtpPasswordEncrypted: null,
            isIngestEnabled: true, isOutboundEnabled: true, isDefaultOutbound: true, importAttachments: true,
            lastPolledAt: null, lastPollStatus: null, lastPollMessage: null,
            createdAt: $this->nowUtc, updatedAt: $this->nowUtc,
            authCheckMode: $mode, trustedAuthservId: $trusted,
        );

        // 1. OFF-Modus prüft nicht
        $resOff = $auth->evaluate(new InboundEmailDto('<m1@t>', null, null, 'alice@partner.de', 'Alice', 'Test', 'Body'), $baseAccount(MailAuthCheckMode::OFF));
        $this->assertSame(EmailAuthEvaluationDto::STATUS_NOT_CHECKED, $resOff->status, 'OFF-Modus liefert not_checked.');

        // 2. Geordnete headerLines: Angreifer hängt Fake-Pass NACH dem echten Gateway-Fail an -> oberster Gateway-Fail gewinnt!
        $resOrderedFail = $auth->evaluate(new InboundEmailDto(
            messageId: '<m2@t>', inReplyTo: null, references: null,
            fromEmail: 'alice@partner.de', fromName: 'Evil', subject: 'Spoof', bodyText: 'Body',
            headers: ['authentication-results' => 'attacker.fake; dmarc=pass header.from=partner.de'],
            headerLines: [
                'authentication-results' => [
                    'mx1.corp.de; dmarc=fail header.from=partner.de; spf=fail smtp.mailfrom=evil.attacker',
                    'attacker.fake; dmarc=pass header.from=partner.de',
                ],
            ],
        ), $baseAccount(MailAuthCheckMode::STRICT));
        $this->assertSame(EmailAuthEvaluationDto::STATUS_FAIL, $resOrderedFail->status, 'Oberster Header verdrängt nachgelagerten Fake-Authentication-Results-Header.');

        // 3. trustedAuthservId-Allowlist ignoriert vorgeschalteten nicht-vertrauenswürdigen Header und nimmt mx2.corp.de
        $resTrustedSelect = $auth->evaluate(new InboundEmailDto(
            messageId: '<m3@t>', inReplyTo: null, references: null,
            fromEmail: 'alice@sub.partner.de', fromName: 'Alice', subject: 'Valid', bodyText: 'Body',
            headers: [],
            headerLines: [
                'authentication-results' => [
                    'unknown-hop.example; dmarc=fail header.from=partner.de',
                    'mx2.corp.de; dkim=pass header.d=partner.de',
                ],
            ],
        ), $baseAccount(MailAuthCheckMode::STRICT, 'mx1.corp.de, mx2.corp.de'));
        $this->assertSame(EmailAuthEvaluationDto::STATUS_PASS, $resTrustedSelect->status, 'trustedAuthservId wählt gezielt den vertrauenswürdigen Gateway-Header aus (inkl. Subdomain-DKIM-Alignment).');
        $this->assertSame('mx2.corp.de', $resTrustedSelect->authservId, 'authservId wird korrekt aus dem gewählten Header extrahiert.');

        // 4. Keine vertrauenswürdige Authserv-ID -> STATUS_UNTRUSTED_SERV
        $resUntrustedServ = $auth->evaluate(new InboundEmailDto(
            messageId: '<m4@t>', inReplyTo: null, references: null,
            fromEmail: 'alice@partner.de', fromName: 'Alice', subject: 'Test', bodyText: 'Body',
            headers: ['authentication-results' => 'rogue-mx.example; dmarc=pass header.from=partner.de'],
        ), $baseAccount(MailAuthCheckMode::STRICT, 'mx1.corp.de'));
        $this->assertSame(EmailAuthEvaluationDto::STATUS_UNTRUSTED_SERV, $resUntrustedServ->status, 'Fehlende Übereinstimmung mit trustedAuthservId liefert untrusted_serv.');

        // 5. Fremd-Domain-DKIM ohne Alignment -> STATUS_MISSING (kein Blind-Pass für attacker.org-Signatur)
        $resUnalignedDkim = $auth->evaluate(new InboundEmailDto(
            messageId: '<m5@t>', inReplyTo: null, references: null,
            fromEmail: 'ceo@corp.de', fromName: 'CEO', subject: 'Wire', bodyText: 'Body',
            headers: ['authentication-results' => 'mx1.corp.de; dkim=pass header.d=attacker.org'],
        ), $baseAccount(MailAuthCheckMode::STRICT, 'mx1.corp.de'));
        $this->assertSame(EmailAuthEvaluationDto::STATUS_MISSING, $resUnalignedDkim->status, 'Nicht-aligned DKIM einer Drittdomain reicht nicht für Auth-Pass.');

        // 6. Fehlender Header unter SOFT / STRICT -> STATUS_MISSING
        $resMissing = $auth->evaluate(new InboundEmailDto('<m6@t>', null, null, 'alice@partner.de', 'Alice', 'Test', 'Body'), $baseAccount(MailAuthCheckMode::SOFT));
        $this->assertSame(EmailAuthEvaluationDto::STATUS_MISSING, $resMissing->status, 'Fehlender Header liefert missing.');
    }

    // =========================================================================
    // 2. Ticket: Third-Party-Isolation, Attachments, Notifications & Auto-Resume
    // =========================================================================

    private function testTicketThirdPartyIsolationAndAutoResumeHardening(): void
    {
        $env = $this->createEnvironment();
        /** @var ImapIngestService $ingest */
        $ingest = $env['ingest'];
        $s      = $env['state'];

        // Nicht-vertrauliches SC (1): Tickets in PENDING_CUSTOMER, PENDING_VENDOR und RESOLVED
        $tCust = $this->makeTicket(101, 'INC-2026-00101', TicketStatus::PENDING_CUSTOMER, 1, 10, 'alice@corp.de');
        $tVend = $this->makeTicket(102, 'INC-2026-00102', TicketStatus::PENDING_VENDOR, 1, 10, 'alice@corp.de');
        $tRes  = $this->makeTicket(103, 'INC-2026-00103', TicketStatus::RESOLVED, 1, 10, 'alice@corp.de');
        $s->tickets = [101 => $tCust, 102 => $tVend, 103 => $tRes];

        // Outbound thread contact (known_contact) für Ticket 102 & Ticket 103
        $s->ticketEmails[1] = new TicketEmail(
            id: 1, ticketId: 102, commentId: null, direction: EmailDirection::OUTBOUND,
            recipientType: EmailRecipientType::THIRD_PARTY, senderEmail: 'support@corp.de', senderName: 'Support',
            recipientEmail: 'vendor@supplier.example', recipientName: 'Vendor', ccEmails: 'cc-vendor@supplier.example',
            subject: 'Re: [INC-2026-00102]', bodyText: 'Status?', bodyHtml: null,
            messageId: '<out-102@corp.de>', inReplyTo: null, referencesHeader: null,
            mailAccountId: 1, serviceCenterId: 1, createdByUserId: 2, createdAt: $this->nowUtc,
        );
        $s->ticketEmails[2] = new TicketEmail(
            id: 2, ticketId: 103, commentId: null, direction: EmailDirection::OUTBOUND,
            recipientType: EmailRecipientType::THIRD_PARTY, senderEmail: 'support@corp.de', senderName: 'Support',
            recipientEmail: 'vendor@supplier.example', recipientName: 'Vendor', ccEmails: null,
            subject: 'Re: [INC-2026-00103]', bodyText: 'Erledigt', bodyHtml: null,
            messageId: '<out-103@corp.de>', inReplyTo: null, referencesHeader: null,
            mailAccountId: 1, serviceCenterId: 1, createdByUserId: 2, createdAt: $this->nowUtc,
        );

        // A) Unbekannter Dritter antwortet auf PENDING_CUSTOMER & RESOLVED mit Anhang:
        //    -> Kommentar + Anhang strikt isInternal = true, kein Auto-Resume, kein TicketEmailReceivedEvent
        foreach ([101 => 'INC-2026-00101', 102 => 'INC-2026-00102', 103 => 'INC-2026-00103'] as $tid => $tNum) {
            $res = $ingest->processInboundEmail(new InboundEmailDto(
                messageId: "<third-{$tid}@stranger.example>",
                inReplyTo: null,
                references: null,
                fromEmail: 'stranger@unknown.example',
                fromName: 'Unbekannt',
                subject: "Re: [{$tNum}] Antwort",
                bodyText: 'Unautorisierte Antwort eines externen Dritten.',
                attachments: [new InboundEmailAttachmentDto('info.txt', 'text/plain', 'Interner Anhang eines Dritten.', 28)],
            ));
            $this->assertSame('comment_added', $res['action'], "Drittpartei darf an non-confidential Ticket {$tNum} intern angehängt werden.");
        }

        $this->assertSame(TicketStatus::PENDING_CUSTOMER, $s->tickets[101]->status, 'third_party darf PENDING_CUSTOMER nicht fortsetzen.');
        $this->assertSame(TicketStatus::PENDING_VENDOR, $s->tickets[102]->status, 'third_party darf PENDING_VENDOR nicht fortsetzen.');
        $this->assertSame(TicketStatus::RESOLVED, $s->tickets[103]->status, 'third_party darf RESOLVED nicht wiedereröffnen.');

        foreach ([101, 102, 103] as $tid) {
            $comments = $s->ticketComments[$tid] ?? [];
            $this->assertTrue(count($comments) === 1 && $comments[0]->isInternal, "Ticket {$tid} Kommentar der Drittpartei ist isInternal = true.");
            $atts = array_values(array_filter($s->ticketAttachments, static fn(TicketAttachment $a): bool => $a->ticketId === $tid));
            $this->assertTrue(count($atts) === 1 && $atts[0]->isInternal, "Ticket {$tid} Anhang der Drittpartei ist isInternal = true.");
        }
        $emailReceivedEvents = array_filter($s->dispatchedEvents, static fn($e): bool => $e instanceof TicketEmailReceivedEvent);
        $this->assertSame(0, count($emailReceivedEvents), 'Unbekannte Dritte lösen niemals eine Melder-E-Mail-Benachrichtigung aus.');

        // B) Verifizierter Thread-Kontakt (CC auf Outbound-Mail!) darf PENDING_VENDOR fortsetzen (öffentlich), aber RESOLVED nicht wiedereröffnen
        $resKnownVendor = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<vendor-cc@supplier.example>',
            inReplyTo: '<out-102@corp.de>',
            references: null,
            fromEmail: 'cc-vendor@supplier.example',
            fromName: 'Vendor CC',
            subject: 'Re: [INC-2026-00102] Ersatzteil geliefert',
            bodyText: 'Das Ersatzteil wurde soeben zugestellt.',
        ));
        $this->assertSame('comment_added', $resKnownVendor['action'], 'known_contact aus CC-Empfängern wird akzeptiert.');
        $this->assertSame(TicketStatus::IN_PROGRESS, $s->tickets[102]->status, 'known_contact setzt PENDING_VENDOR auf IN_PROGRESS fort.');
        $lastComment102 = end($s->ticketComments[102]);
        $this->assertTrue($lastComment102 !== false && !$lastComment102->isInternal, 'known_contact Kommentar ist öffentlich.');

        $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<vendor-resolved@supplier.example>',
            inReplyTo: '<out-103@corp.de>',
            references: null,
            fromEmail: 'vendor@supplier.example',
            fromName: 'Vendor',
            subject: 'Re: [INC-2026-00103] Nachklapp',
            bodyText: 'Noch eine späte Rechnungsinformation.',
        ));
        $this->assertSame(TicketStatus::RESOLVED, $s->tickets[103]->status, 'known_contact darf RESOLVED-Ticket NICHT wiedereröffnen.');

        // C) Mitmelder (co_requester) darf RESOLVED wiedereröffnen & PENDING_CUSTOMER fortsetzen
        $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<coreq-cust@corp.de>',
            inReplyTo: null,
            references: null,
            fromEmail: 'bob.coreq@corp.de',
            fromName: 'Bob Mitmelder',
            subject: 'Re: [INC-2026-00101] Rückmeldung',
            bodyText: 'Hier die gewünschte Screenshot-Beschreibung.',
        ));
        $this->assertSame(TicketStatus::IN_PROGRESS, $s->tickets[101]->status, 'co_requester setzt PENDING_CUSTOMER auf IN_PROGRESS fort.');
    }

    // =========================================================================
    // 3. Vertrauliche Center (Ticket/Change/Beschaffung) & Strict-Auth-Quarantäne
    // =========================================================================

    private function testConfidentialCentersAndStrictSpoofingQuarantineAcrossAllModules(): void
    {
        $env    = $this->createEnvironment();
        $s      = $env['state'];
        $ingest = $env['ingest'];

        // Ticket in vertraulichem SC (2) + Strict MailAccount (ID 2)
        $secretTicket = $this->makeTicket(201, 'INC-2026-00201', TicketStatus::IN_PROGRESS, 2, 10, 'alice@corp.de');
        $s->tickets[201] = $secretTicket;
        $s->ticketEmails[20] = new TicketEmail(
            id: 20, ticketId: 201, commentId: null, direction: EmailDirection::OUTBOUND,
            recipientType: EmailRecipientType::THIRD_PARTY, senderEmail: 'hr@corp.de', senderName: 'HR',
            recipientEmail: 'betriebsrat@partner.de', recipientName: 'BR', ccEmails: null,
            subject: 'Re: [INC-2026-00201]', bodyText: 'Bitte prüfen.', bodyHtml: null,
            messageId: '<secret-out-201@corp.de>', inReplyTo: null, referencesHeader: null,
            mailAccountId: 2, serviceCenterId: 2, createdByUserId: 2, createdAt: $this->nowUtc,
        );

        // 1. Vertrauliches Ticket: Fremder nutzt erratene/abgefangene In-Reply-To Message-ID -> Quarantäne (header_bypass_blocked)
        $resBypass = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<evil-bypass-1@attacker.test>',
            inReplyTo: '<secret-out-201@corp.de>',
            references: null,
            fromEmail: 'attacker@evil.test',
            fromName: 'Angreifer',
            subject: 'AW: Rückfrage',
            bodyText: 'Vertraulicher Bypass-Versuch inkl. Anhang.',
            mailAccountId: 1,
            targetServiceCenterId: 2,
            attachments: [new InboundEmailAttachmentDto('beweis.txt', 'text/plain', 'Quarantaene-Anhang-Inhalt', 25)],
        ));
        $this->assertSame('quarantined', $resBypass['action'], 'In-Reply-To umgeht Teilnehmerprüfung im vertraulichen SC niemals -> Quarantäne.');
        $qLogBypass = end($s->ingestLogs);
        $this->assertTrue($qLogBypass instanceof MailIngestLog && $qLogBypass->quarantineReason === 'header_bypass_blocked', 'Quarantäne-Grund header_bypass_blocked protokolliert.');
        $this->assertSame('ticket', $qLogBypass->matchedEntityType, 'Quarantäne merkt zugeordnete Entität (ticket).');
        $this->assertSame(201, $qLogBypass->matchedEntityId, 'Quarantäne merkt zugeordnete Ticket-ID.');
        $this->assertSame('Vertraulicher Bypass-Versuch inkl. Anhang.', $qLogBypass->quarantineBodyText, 'Quarantäne speichert Text-Body für Admin-Freigabe.');
        $qAtts = $s->quarantineAttachments[$qLogBypass->id] ?? [];
        $this->assertSame(1, count($qAtts), 'Quarantäne speichert sichere Anhänge im isolierten Quarantäne-Speicher.');

        // 2. Vertrauliches Ticket: known_contact aus ticket_emails wird akzeptiert
        $resKnownSecret = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<br-reply-1@partner.de>',
            inReplyTo: '<secret-out-201@corp.de>',
            references: null,
            fromEmail: 'betriebsrat@partner.de',
            fromName: 'BR',
            subject: 'Re: [INC-2026-00201]',
            bodyText: 'Einverstanden.',
            mailAccountId: 1,
            targetServiceCenterId: 2,
        ));
        $this->assertSame('comment_added', $resKnownSecret['action'], 'known_contact wird auch bei vertraulichem Ticket akzeptiert.');

        // 3. Fail-Closed bei ServiceCenter-DB-Fehler (SC 99 wirft RuntimeException)
        $tDbErr = $this->makeTicket(202, 'INC-2026-00202', TicketStatus::IN_PROGRESS, 99, 10, 'alice@corp.de');
        $s->tickets[202] = $tDbErr;
        $resFailClosed = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<failclosed@corp.de>',
            inReplyTo: null,
            references: null,
            fromEmail: 'alice@corp.de',
            fromName: 'Alice',
            subject: 'Re: [INC-2026-00202]',
            bodyText: 'Nachfrage',
            mailAccountId: 1,
        ));
        $this->assertSame('quarantined', $resFailClosed['action'], 'DB-Fehler bei Vertraulichkeitsprüfung erzwingt Fail-Closed Quarantäne.');

        // 4. Strict-Modus: Spoofing eines bekannten Benutzers bei Neueröffnung eines Tickets (new_ticket) wird gestoppt
        $resSpoofNewTicket = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<spoof-new-1@attacker.test>',
            inReplyTo: null,
            references: null,
            fromEmail: 'alice@corp.de', // bekannter Systembenutzer ohne Auth-Header auf Strict-Account 2!
            fromName: 'Spoofed Alice',
            subject: 'Dringender neuer Antrag',
            bodyText: 'Bitte sofort Berechtigung einrichten.',
            headers: [],
            mailAccountId: 2,
            targetServiceCenterId: 1,
        ));
        $this->assertSame('quarantined', $resSpoofNewTicket['action'], 'Strict-Modus blockiert Spoofing bekannter Nutzer bereits bei Ticket-Neueröffnung.');
        $qLogSpoofNew = end($s->ingestLogs);
        $this->assertTrue($qLogSpoofNew instanceof MailIngestLog && $qLogSpoofNew->quarantineReason === 'auth_failed_new_ticket', 'Quarantäne-Grund auth_failed_new_ticket dokumentiert.');
        $this->assertSame(0, $s->createdTicketCount, 'Kein Ticket bei blockiertem New-Ticket-Spoofing angelegt.');

        // 5. Strict-Modus: unbekannter Absender mit fehlendem Header (non-confidential) darf als neues Ticket angelegt werden,
        //    aber mit explizitem dmarc=fail wird auch er unter Quarantäne gestellt
        $resUnknownStrictMissing = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<unknown-noauth@partner.de>',
            inReplyTo: null,
            references: null,
            fromEmail: 'external-guest@partner.de',
            fromName: 'Extern',
            subject: 'Allgemeine Anfrage ohne DMARC Header',
            bodyText: 'Frage zu unseren Öffnungszeiten.',
            headers: [],
            mailAccountId: 2,
            targetServiceCenterId: 1,
        ));
        $this->assertSame('ticket_created', $resUnknownStrictMissing['action'], 'Unbekannter Absender ohne Auth-Header darf im Strict-Modus noch ein neues Ticket erstellen.');

        $resUnknownStrictFail = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<unknown-failauth@partner.de>',
            inReplyTo: null,
            references: null,
            fromEmail: 'external-guest@partner.de',
            fromName: 'Extern',
            subject: 'Gefälschte Anfrage',
            bodyText: 'Angriff mit dmarc=fail.',
            headers: ['authentication-results' => 'mx1.corp.de; dmarc=fail header.from=partner.de'],
            mailAccountId: 2,
            targetServiceCenterId: 1,
        ));
        $this->assertSame('quarantined', $resUnknownStrictFail['action'], 'Explizites dmarc=fail quarantäniert auch unbekannte Absender.');

        // 6. Change Management: Vertrauliches Change-In-Reply-To blockiert Fremde (header_bypass_blocked) & Fail-Closed DB
        $s->changes[301] = new ChangeRequest(
            id: 301, changeNumber: 'CHG#2026-12-28-0301', templateId: null, serviceCenterId: 2,
            requesterId: 10, assignedUserId: 2, title: 'Secret Change', description: 'Geheim',
            changeCategory: ChangeCategory::MAINTENANCE, targetType: ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId: null, riskLevel: ChangeRiskLevel::LOW, impact: Impact::LOW, urgency: Urgency::LOW,
            priority: Priority::P3_MEDIUM,
            changePhase: ChangePhase::IMPLEMENTING,
            isEmergencyFastTrack: false, emergencyJustification: null,
            plannedStartAt: $this->nowUtc, plannedEndAt: $this->nowUtc, actualStartAt: null, actualEndAt: null,
            requiresDowntime: false, estimatedDowntimeMinutes: 0, implementationPlan: 'Plan', rollbackPlan: 'Back',
            testPlan: null, communicationPlan: null, customFields: null, publishMaintenanceWindow: false,
            monitoredServiceId: null, broadcastId: null, relatedProblemId: null, relatedKnownErrorId: null,
            pirSummary: null, outcome: null, pirCompletedByUserId: null, pirCompletedAt: null,
            createdAt: $this->nowUtc, updatedAt: $this->nowUtc,
        );
        $s->changeEmails[1] = new ChangeEmail(
            id: 1, changeId: 301, commentId: null, direction: EmailDirection::OUTBOUND,
            recipientType: EmailRecipientType::THIRD_PARTY, fromEmail: 'change@corp.de', toEmail: 'chg-partner@vendor.de',
            ccEmails: null, subject: '[CHG#2026-12-28-0301]', bodyText: 'Info',
            messageId: '<chg-301-out@corp.de>', inReplyTo: null, referencesHeader: null,
            sentByUserId: 2, sentByUserName: 'Agent', mailAccountId: 1, createdAt: $this->nowUtc, isInternal: false,
        );

        $resChgBypass = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<chg-evil@attacker.test>',
            inReplyTo: '<chg-301-out@corp.de>',
            references: null,
            fromEmail: 'outsider@evil.test',
            fromName: 'Outsider',
            subject: 'AW: Wartung',
            bodyText: 'Injected into secret Change via In-Reply-To!',
            mailAccountId: 1,
            targetServiceCenterId: 2,
        ));
        $this->assertSame('quarantined', $resChgBypass['action'], 'Vertraulicher Change blockiert fremden In-Reply-To-Bypass per Quarantäne.');
        $qLogChg = end($s->ingestLogs);
        $this->assertTrue(
            $qLogChg instanceof MailIngestLog
            && $qLogChg->matchedEntityType === 'change'
            && $qLogChg->matchedEntityId === 301
            && $qLogChg->quarantineReason === 'header_bypass_blocked',
            'Change-Quarantäne speichert change/301 und header_bypass_blocked.'
        );
        $this->assertSame(0, count($s->changeComments[301] ?? []), 'Kein Kommentar vor Admin-Freigabe am vertraulichen Change angelegt.');

        // 7. Anwendungsbeschaffung: Non-confidential Third-Party -> intern, skipped_untrusted, keine SLA-Pause-Wiederaufnahme, keine Notification, PDF filtert intern heraus
        $s->procurements[401] = new AppProcurementRequest(
            id: 401, requestNumber: 'APP#2026-12-28-0401', blueprintId: 1,
            title: 'CloudApp', applicationName: 'CloudApp', vendorName: 'Vendor',
            targetVersion: null, deploymentModel: ApplicationDeploymentModel::SAAS,
            status: ProcurementStatus::IN_REVIEW, currentStageKey: 'stage_isb',
            requesterUserId: 10, businessOwnerUserId: null, technicalOwnerUserId: null, serviceCenterId: 1,
            costCenter: null, estimatedUsersCount: null, estimatedOneTimeCost: null, estimatedAnnualCost: null,
            currency: 'EUR', intakeData: [], blueprintSnapshot: [], finalDecisionSummary: null,
            compiledConditionsText: null, linkedCmdbCiId: null, linkedContractId: null, linkedLicenseId: null,
            linkedChangeTicketId: null, finalPdfStoragePath: null, finalPdfSha256: null,
            submittedAt: $this->nowUtc, completedAt: null, createdAt: $this->nowUtc, updatedAt: $this->nowUtc,
            vendorContactName: 'Known Vendor', vendorContactEmail: 'vendor@cloudapp.example',
        );
        $resProcThird = $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<proc-third@stranger.example>',
            inReplyTo: null,
            references: null,
            fromEmail: 'stranger@unverified.example',
            fromName: 'Unbekannt',
            subject: 'Re: [APP#2026-12-28-0401] Angebot',
            bodyText: 'VERSTEHLTES_GEHEIMNIS_INTERNER_DRITTER',
            mailAccountId: 1,
            targetServiceCenterId: 1,
            attachments: [new InboundEmailAttachmentDto('secret_vendor_doc.txt', 'text/plain', 'NICHT_FUER_KI_EXTRAKTION_BESTIMMT', 34)],
        ));
        $this->assertSame('commented_procurement', $resProcThird['action'], 'Third-Party auf non-confidential Beschaffungsakte wird intern abgelegt.');
        $procEmails = $s->procEmails[401] ?? [];
        $this->assertTrue(count($procEmails) === 1 && $procEmails[0]->isInternal, 'Beschaffungs-E-Mail unbekannter Dritter trägt isInternal = true.');
        $procAtts = $s->procAttachments[401] ?? [];
        $this->assertTrue(
            count($procAtts) === 1
            && $procAtts[0]->isInternal
            && $procAtts[0]->extractionStatus === 'skipped_untrusted'
            && $procAtts[0]->extractedText === null,
            'Beschaffungs-Anhang unbekannter Dritter ist isInternal = true mit skipped_untrusted ohne KI-Extrakt.'
        );
        $this->assertSame(0, count($s->mailQueue), 'Keine Antragsteller-/Bearbeiter-E-Mail bei internem Third-Party-Eingang in Beschaffungsakte.');

        // PDF-Dossier für Antragsteller ($excludeInternal: true) darf interne E-Mail & Anhang nicht enthalten
        $pdfService = new AppProcurementPdfService($this->clock, $env['pdo'], $env['auditRepo']);
        $pdfPublic = $pdfService->generateDossierPdf(
            request:         $s->procurements[401],
            attachments:     $procAtts,
            emails:          $procEmails,
            excludeInternal: true,
        );
        $this->assert(!str_contains($pdfPublic, 'stranger@unverified.example'), 'Requester-PDF filtert interne E-Mails unbekannter Dritter heraus.');
        $this->assert(!str_contains($pdfPublic, 'secret_vendor_doc.txt'), 'Requester-PDF filtert interne Anhänge unbekannter Dritter heraus.');
    }

    // =========================================================================
    // 4. Einheitliche Quarantäne: Release (Change/Beschaffung/Ticket), Discard & Retention
    // =========================================================================

    private function testUnifiedQuarantineReleaseDiscardAndRetentionPurge(): void
    {
        $env     = $this->createEnvironment();
        $s       = $env['state'];
        $ingest  = $env['ingest'];
        $monitor = $env['monitor'];

        // Vorbereitung: 1 Change (SC 2), 1 Beschaffung (SC 2)
        $s->changes[501] = new ChangeRequest(
            id: 501, changeNumber: 'CHG#2026-12-28-0501', templateId: null, serviceCenterId: 2,
            requesterId: 10, assignedUserId: 2, title: 'DB Upgrade', description: 'Wartung',
            changeCategory: ChangeCategory::MAINTENANCE, targetType: ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId: null, riskLevel: ChangeRiskLevel::MEDIUM, impact: Impact::LOW, urgency: Urgency::LOW,
            priority: Priority::P3_MEDIUM,
            changePhase: ChangePhase::IMPLEMENTING, isEmergencyFastTrack: false, emergencyJustification: null,
            plannedStartAt: $this->nowUtc, plannedEndAt: $this->nowUtc, actualStartAt: null, actualEndAt: null,
            requiresDowntime: false, estimatedDowntimeMinutes: 0, implementationPlan: 'A', rollbackPlan: 'B',
            testPlan: null, communicationPlan: null, customFields: null, publishMaintenanceWindow: false,
            monitoredServiceId: null, broadcastId: null, relatedProblemId: null, relatedKnownErrorId: null,
            pirSummary: null, outcome: null, pirCompletedByUserId: null, pirCompletedAt: null,
            createdAt: $this->nowUtc, updatedAt: $this->nowUtc,
        );

        $s->procurements[601] = new AppProcurementRequest(
            id: 601, requestNumber: 'APP#2026-12-28-0601', blueprintId: 1,
            title: 'Forensik-Suite', applicationName: 'ForensicX', vendorName: 'FX GmbH',
            targetVersion: null, deploymentModel: ApplicationDeploymentModel::ON_PREMISE,
            status: ProcurementStatus::IN_REVIEW, currentStageKey: 'stage_isb',
            requesterUserId: 10, businessOwnerUserId: null, technicalOwnerUserId: null, serviceCenterId: 2,
            costCenter: null, estimatedUsersCount: null, estimatedOneTimeCost: null, estimatedAnnualCost: null,
            currency: 'EUR', intakeData: [], blueprintSnapshot: [], finalDecisionSummary: null,
            compiledConditionsText: null, linkedCmdbCiId: null, linkedContractId: null, linkedLicenseId: null,
            linkedChangeTicketId: null, finalPdfStoragePath: null, finalPdfSha256: null,
            submittedAt: $this->nowUtc, completedAt: null, createdAt: $this->nowUtc, updatedAt: $this->nowUtc,
            vendorContactName: 'FX Lead', vendorContactEmail: 'lead@fx.example',
        );

        // 1. Quarantäne-Change via Betreff von fremdem Absender an vertrauliches SC -> danach Freigabe an Change
        $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<q-chg-501@ext.example>',
            inReplyTo: null,
            references: null,
            fromEmail: 'partner-neu@ext.example',
            fromName: 'Partner Neu',
            subject: 'Re: [CHG#2026-12-28-0501] Zeitfenster',
            bodyText: 'Wir brauchen 15 Min länger.',
            mailAccountId: 1,
            targetServiceCenterId: 2,
        ));
        $chgLog = end($s->ingestLogs);
        $this->assertTrue($chgLog instanceof MailIngestLog && $chgLog->quarantineStatus === MailQuarantineStatus::PENDING, 'Change-Mail steht in Quarantäne pending.');

        $relChg = $monitor->releaseOrReprocessMail($chgLog->id, 2, null, 'Geprüfter Partner', 'admin', '127.0.0.1', 'UnitTest', 'auto_target');
        $this->assertSame('change', $relChg['entity_type'], 'Quarantäne-Freigabe routet an Ziel-Change.');
        $this->assertSame(501, $relChg['entity_id'], 'Ziel-Change ID 501 stimmt.');
        $this->assertSame(1, count($s->changeComments[501] ?? []), 'Freigegebener Kommentar wurde am Change angelegt.');
        $this->assertSame(MailQuarantineStatus::RELEASED, $s->ingestLogs[$chgLog->id]->quarantineStatus, 'Quarantäne-Status auf released aktualisiert.');

        // 2. Quarantäne-Beschaffung mit Anhang -> Freigabe überträgt Anhang in Akte & bereinigt Quarantäne-Datei
        $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<q-proc-601@ext.example>',
            inReplyTo: null,
            references: null,
            fromEmail: 'vertrieb-neu@fx.example',
            fromName: 'FX Vertrieb',
            subject: 'Re: [APP#2026-12-28-0601] Preisliste',
            bodyText: 'Aktualisierte Preisliste im Anhang.',
            mailAccountId: 1,
            targetServiceCenterId: 2,
            attachments: [new InboundEmailAttachmentDto('preisliste.txt', 'text/plain', 'Preis: 1200 EUR/Jahr', 18)],
        ));
        $procLog = end($s->ingestLogs);
        $this->assertTrue($procLog instanceof MailIngestLog && $procLog->matchedEntityType === 'app_procurement', 'Beschaffungs-Quarantäne angelegt.');
        $qAttBefore = $s->quarantineAttachments[$procLog->id][0] ?? null;
        $this->assertTrue($qAttBefore !== null && is_file($this->tempDir . '/quarantine/' . $qAttBefore->storageFilename), 'Quarantäne-Anhang liegt physisch im Quarantäne-Verzeichnis.');

        $relProc = $monitor->releaseOrReprocessMail($procLog->id, 2, null, 'Freigegeben durch Admin', 'admin', '127.0.0.1', 'UnitTest', 'auto_target');
        $this->assertSame('app_procurement', $relProc['entity_type'], 'Quarantäne-Freigabe routet an Ziel-Beschaffung.');
        $this->assertSame(1, count($s->procAttachments[601] ?? []), 'Anhang wurde aus Quarantäne in Beschaffungsakte importiert.');
        $this->assertTrue(!is_file($this->tempDir . '/quarantine/' . $qAttBefore->storageFilename), 'Quarantäne-Datei auf Platte nach Freigabe gelöscht.');

        // 3. Quarantäne verwerfen (discardQuarantineMail) -> löscht Datei & Text-Body und sperrt nachträgliche Freigabe
        $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<q-discard-1@evil.example>',
            inReplyTo: null,
            references: null,
            fromEmail: 'alice@corp.de',
            fromName: 'Fake Alice',
            subject: 'Passwort-Reset Bitte',
            bodyText: 'GEHEIMER_SPOOFING_INHALT',
            mailAccountId: 2,
            targetServiceCenterId: 1,
            attachments: [new InboundEmailAttachmentDto('payload.txt', 'text/plain', 'verdaechtiger anhang', 20)],
        ));
        $discardLog = end($s->ingestLogs);
        $discardAtt = $s->quarantineAttachments[$discardLog->id][0];

        $monitor->discardQuarantineMail($discardLog->id, 2, 'Klarer Phishing-Versuch', 'admin');
        $this->assertSame(MailQuarantineStatus::DISCARDED, $s->ingestLogs[$discardLog->id]->quarantineStatus, 'Status nach Verwerfen ist discarded.');
        $this->assertSame(null, $s->ingestLogs[$discardLog->id]->quarantineBodyText, 'Quarantäne-Body nach Verwerfen gelöscht.');
        $this->assertTrue(!is_file($this->tempDir . '/quarantine/' . $discardAtt->storageFilename), 'Quarantäne-Anhang nach Verwerfen von Platte gelöscht.');

        $blockedAfterDiscard = false;
        try {
            $monitor->releaseOrReprocessMail($discardLog->id, 2, null, null, 'admin');
        } catch (ValidationException) {
            $blockedAfterDiscard = true;
        }
        $this->assert($blockedAfterDiscard, 'Verworfene Quarantäne-Mail lässt sich nicht mehr freigeben.');

        // 4. Retention-Cleanup (purgeExpiredQuarantine) -> bereinigt abgelaufene Quarantäne nach 30 Tagen
        $ingest->processInboundEmail(new InboundEmailDto(
            messageId: '<q-expire-1@evil.example>',
            inReplyTo: null,
            references: null,
            fromEmail: 'alice@corp.de',
            fromName: 'Fake Alice',
            subject: 'Alter Quarantäne-Eintrag',
            bodyText: 'Abgelaufener Payload.',
            mailAccountId: 2,
            targetServiceCenterId: 1,
            attachments: [new InboundEmailAttachmentDto('old.txt', 'text/plain', 'alter anhang', 12)],
        ));
        $expLog = end($s->ingestLogs);
        $expAtt = $s->quarantineAttachments[$expLog->id][0];

        // Vor Ablauf -> 0 bereinigt
        $earlyPurge = $monitor->purgeExpiredQuarantine($this->nowUtc->modify('+10 days'));
        $this->assertSame(0, $earlyPurge['logs_purged'], 'Noch nicht abgelaufene Quarantäne bleibt vor Ablauf erhalten.');

        // Nach Ablauf (+31 Tage bei 30d Retention) -> bereinigt & Datei gelöscht
        $latePurge = $monitor->purgeExpiredQuarantine($this->nowUtc->modify('+31 days'));
        $this->assertSame(1, $latePurge['logs_purged'], 'Abgelaufener Quarantäne-Eintrag wurde bereinigt.');
        $this->assertSame(1, $latePurge['files_deleted'], 'Abgelaufener Quarantäne-Anhang wurde physisch gelöscht.');
        $this->assertSame(MailQuarantineStatus::EXPIRED, $s->ingestLogs[$expLog->id]->quarantineStatus, 'Status nach Retention-Ablauf ist expired.');
        $this->assertSame(null, $s->ingestLogs[$expLog->id]->quarantineBodyText, 'Text-Body nach Retention-Ablauf gelöscht.');
        $this->assertTrue(!is_file($this->tempDir . '/quarantine/' . $expAtt->storageFilename), 'Datei nach Retention-Ablauf entfernt.');
    }

    // =========================================================================
    // 5. Migrationen, TRANSFER_ORDER, Controller & Views
    // =========================================================================

    private function testMigrationsViewsAndTransferOrderParity(): void
    {
        $root = dirname(__DIR__, 2);
        foreach ([
            $root . '/database/migrations/099_secure_inbound_mail_threading_and_quarantine.sql',
            $root . '/database/migrations/mysql/099_secure_inbound_mail_threading_and_quarantine.sql',
            $root . '/database/migrations/pgsql/099_secure_inbound_mail_threading_and_quarantine.sql',
            $root . '/database/migrations/sqlsrv/099_secure_inbound_mail_threading_and_quarantine.sql',
        ] as $file) {
            $this->assert(is_file($file), 'Migration 099 vorhanden: ' . $file);
            $sql = (string) file_get_contents($file);
            $this->assert(str_contains($sql, 'mail_quarantine_attachments'), 'Migration 099 enthält mail_quarantine_attachments: ' . basename(dirname($file)));
            $this->assert(str_contains($sql, 'auth_check_mode'), 'Migration 099 enthält auth_check_mode: ' . basename(dirname($file)));
            $this->assert(str_contains($sql, 'trusted_authserv_id'), 'Migration 099 enthält trusted_authserv_id: ' . basename(dirname($file)));
            $this->assert(str_contains($sql, 'mail_quarantine_retention_days'), 'Migration 099 enthält mail_quarantine_retention_days: ' . basename(dirname($file)));
        }

        $order = (new DatabaseMigrationService())->getTableTransferOrder();
        $idxLogs = array_search('mail_ingest_logs', $order, true);
        $idxQAtt = array_search('mail_quarantine_attachments', $order, true);
        $this->assert($idxLogs !== false && $idxQAtt !== false && $idxLogs < $idxQAtt, 'TRANSFER_ORDER enthält mail_quarantine_attachments nach mail_ingest_logs.');

        // Change & Beschaffung Controller/View Verifikation für interne Dritt-Einträge
        $chgCtrl = (string) file_get_contents($root . '/app/Controllers/ChangeController.php');
        $this->assert(str_contains($chgCtrl, 'includeInternal: !$isRequesterOnly') && str_contains($chgCtrl, '!$isRequesterOnly ? $this->emailService->listEmailsForChange'), 'ChangeController isoliert interne Kommentare und Change-E-Mails für Endanwender.');
        $chgView = (string) file_get_contents($root . '/views/changes/show.php');
        $this->assert(str_contains($chgView, '$em->isInternal'), 'views/changes/show.php kennzeichnet interne Dritt-E-Mails.');

        $procCtrl = (string) file_get_contents($root . '/app/Controllers/AppProcurementController.php');
        $this->assert(str_contains($procCtrl, 'canSeeInternalProcurementEntries') && str_contains($procCtrl, '!$canSeeInternal'), 'AppProcurementController schützt interne Einträge in Show/Download/PDF.');

        $cronGdpr = (string) file_get_contents($root . '/cli/cron_gdpr_cleanup.php');
        $cronIngest = (string) file_get_contents($root . '/cli/cron_mail_ingest.php');
        $this->assert(str_contains($cronGdpr, 'purgeExpiredQuarantine') && str_contains($cronIngest, 'purgeExpiredQuarantine'), 'Beide Cronjobs führen Quarantäne-Retention-Cleanup aus.');
    }

    // =========================================================================
    // In-Memory-Testinfrastruktur
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function createEnvironment(): array
    {
        $_ENV['MODULE_TICKETING_ENABLED']         = 'true';
        $_ENV['MODULE_CHANGE_MANAGEMENT_ENABLED'] = 'true';
        $_ENV['MODULE_APP_PROCUREMENT_ENABLED']   = 'true';
        ModuleManagementService::clearCache();

        $pdo = new class() extends PDO {
            private bool $inTx = false;
            public function __construct() {}
            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
            public function lastInsertId(?string $name = null): string|false { return '1'; }
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                return $this->prepare($query);
            }
            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                return new class() extends \PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                    public function fetchColumn(int $column = 0): mixed { return false; }
                };
            }
        };

        $now = $this->nowUtc;
        $state = (object) [
            'nextId'                => 1000,
            'createdTicketCount'    => 0,
            'tickets'               => [],
            'ticketComments'        => [],
            'ticketAttachments'     => [],
            'ticketEmails'          => [],
            'changes'               => [],
            'changeComments'        => [],
            'changeEmails'          => [],
            'procurements'          => [],
            'procEmails'            => [],
            'procAttachments'       => [],
            'ingestLogs'            => [],
            'quarantineAttachments' => [],
            'mailQueue'             => [],
            'audits'                => [],
            'dispatchedEvents'      => [],
        ];

        $users = [
            1 => new User(1, 3, UserRole::REQUESTER, 'Melder', 'fallback', 'fallback@corp.de', '', 'Fallback', 'Melder', 'IT', null, true, false, null, 0, null, null, $now, $now, 'requester'),
            2 => new User(2, 2, UserRole::AGENT, 'Agent', 'agent', 'agent@corp.de', '', 'Alex', 'Agent', 'IT', null, true, false, null, 0, null, null, $now, $now, 'agent'),
            10 => new User(10, 3, UserRole::REQUESTER, 'Melder', 'alice', 'alice@corp.de', '', 'Alice', 'Melder', 'Vertrieb', null, true, false, null, 0, null, null, $now, $now, 'requester'),
            11 => new User(11, 3, UserRole::REQUESTER, 'Melder', 'bob', 'bob.coreq@corp.de', '', 'Bob', 'Mitmelder', 'Vertrieb', null, true, false, null, 0, null, null, $now, $now, 'requester'),
        ];

        $userRepo = new class($pdo, $users) extends UserRepository {
            public function __construct(PDO $p, private array $users) { parent::__construct($p); }
            public function findById(int $id): ?User { return $this->users[$id] ?? null; }
            public function findByEmail(string $email): ?User { return $this->findByIdentifier($email); }
            public function findByIdentifier(string $identifier): ?User
            {
                $low = strtolower(trim($identifier));
                foreach ($this->users as $u) {
                    if (strtolower($u->email) === $low || strtolower($u->username) === $low) {
                        return $u;
                    }
                }
                return null;
            }
            public function findAll(): array
            {
                return array_values($this->users);
            }
            public function findByRole(string $role): array
            {
                return array_values(array_filter($this->users, static fn(User $u): bool => $u->role->value === $role));
            }
        };

        $scRepo = new class($pdo, $now) extends ServiceCenterRepository {
            public function __construct(PDO $p, private DateTimeImmutable $now) { parent::__construct($p); }
            public function findById(int $id): ?ServiceCenter
            {
                if ($id === 99) {
                    throw new RuntimeException('Simulated SC DB failure');
                }
                if ($id === 2) {
                    return new ServiceCenter(2, 'hr', 'HR', 'HR Vertraulich', null, null, null, true, true, $this->now, $this->now);
                }
                return new ServiceCenter(1, 'it', 'IT', 'IT Support', null, null, null, false, true, $this->now, $this->now);
            }
            public function isUserAssignedToCenter(int $centerId, int $userId): bool
            {
                return $userId === 2;
            }
            public function isUserLeadOfCenter(int $centerId, int $userId): bool
            {
                return $userId === 2;
            }
        };

        $accounts = [
            1 => new MailAccount(
                id: 1, name: 'IT Support', emailAddress: 'support@corp.de', fromName: 'IT',
                providerType: MailProviderType::IMAP_SMTP, targetServiceCenterId: 1, defaultCategory: 'Allgemein',
                tenantId: null, clientId: null, clientSecretEncrypted: null, graphMailboxUpn: null,
                graphFolder: 'Inbox', graphPostAction: MailPostProcessAction::MARK_READ, graphArchiveFolder: null,
                cachedAccessTokenEncrypted: null, tokenExpiresAt: null,
                imapHost: 'imap.corp.de', imapPort: 993, imapEncryption: 'ssl', imapUsername: 'u', imapPasswordEncrypted: null,
                smtpHost: 'smtp.corp.de', smtpPort: 587, smtpEncryption: 'tls', smtpUsername: 'u', smtpPasswordEncrypted: null,
                isIngestEnabled: true, isOutboundEnabled: true, isDefaultOutbound: true, importAttachments: true,
                lastPolledAt: null, lastPollStatus: null, lastPollMessage: null, createdAt: $now, updatedAt: $now,
                authCheckMode: MailAuthCheckMode::OFF, trustedAuthservId: null,
            ),
            2 => new MailAccount(
                id: 2, name: 'Strict Mail', emailAddress: 'strict@corp.de', fromName: 'Strict',
                providerType: MailProviderType::IMAP_SMTP, targetServiceCenterId: 1, defaultCategory: 'Allgemein',
                tenantId: null, clientId: null, clientSecretEncrypted: null, graphMailboxUpn: null,
                graphFolder: 'Inbox', graphPostAction: MailPostProcessAction::MARK_READ, graphArchiveFolder: null,
                cachedAccessTokenEncrypted: null, tokenExpiresAt: null,
                imapHost: 'imap.corp.de', imapPort: 993, imapEncryption: 'ssl', imapUsername: 'u', imapPasswordEncrypted: null,
                smtpHost: 'smtp.corp.de', smtpPort: 587, smtpEncryption: 'tls', smtpUsername: 'u', smtpPasswordEncrypted: null,
                isIngestEnabled: true, isOutboundEnabled: true, isDefaultOutbound: false, importAttachments: true,
                lastPolledAt: null, lastPollStatus: null, lastPollMessage: null, createdAt: $now, updatedAt: $now,
                authCheckMode: MailAuthCheckMode::STRICT, trustedAuthservId: 'mx1.corp.de',
            ),
        ];

        $mailAccountRepo = new class($pdo, $accounts) extends MailAccountRepository {
            public function __construct(PDO $p, private array $accounts) { parent::__construct($p); }
            public function findById(int $id): ?MailAccount { return $this->accounts[$id] ?? null; }
            public function getAllConfiguredEmailAddresses(): array { return ['support@corp.de', 'strict@corp.de']; }
        };

        $mailSettingsRepo = new class($pdo) extends MailSettingsRepository {
            public function loadGlobalMailSettings(): SaveGlobalMailSettingsDto
            {
                return new SaveGlobalMailSettingsDto(quarantineRetentionDays: 30);
            }
        };

        $ticketRepo = new class($pdo, $state) extends TicketRepository {
            public function __construct(PDO $p, private object $s) { parent::__construct($p); }
            public function findById(int $id): ?Ticket { return $this->s->tickets[$id] ?? null; }
            public function findByTicketNumber(string $num): ?Ticket
            {
                foreach ($this->s->tickets as $t) {
                    if ($t->ticketNumber === $num) { return $t; }
                }
                return null;
            }
            public function nextTicketNumber(string $prefix, DateTimeImmutable $now): string
            {
                return $prefix . '-' . $now->format('Y') . '-' . str_pad((string) ($this->s->nextId + 100), 5, '0', STR_PAD_LEFT);
            }
            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId,
                ?int $assignedAgentId, string $title, string $description, string $category,
                TicketStatus $status, Impact $impact, Urgency $urgency, Priority $priority,
                ?array $customFields, DateTimeImmutable $nowUtc, ?int $serviceCenterId = null,
                ?int $catalogTemplateId = null, ?string $changeType = null, ?int $changeRiskLevel = null
            ): int {
                $id = $this->s->nextId++;
                $this->s->createdTicketCount++;
                $this->s->tickets[$id] = new Ticket(
                    id: $id, ticketNumber: $ticketNumber, type: $type, catalogItemId: $catalogItemId, catalogItemName: null,
                    requesterId: $requesterId, requesterName: 'Melder', requesterDepartment: null,
                    assignedAgentId: $assignedAgentId, assignedAgentName: null, masterTicketId: null,
                    title: $title, description: $description, category: $category, status: $status,
                    impact: $impact, urgency: $urgency, priority: $priority, customFields: $customFields,
                    resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
                    createdAt: $nowUtc, updatedAt: $nowUtc, serviceCenterId: $serviceCenterId ?? 1,
                );
                return $id;
            }
            public function updateTicketNumber(int $id, string $ticketNumber): void
            {
                $t = $this->s->tickets[$id] ?? null;
                if ($t === null) { return; }
                $this->s->tickets[$id] = new Ticket(
                    id: $t->id, ticketNumber: $ticketNumber, type: $t->type, catalogItemId: $t->catalogItemId,
                    catalogItemName: $t->catalogItemName, requesterId: $t->requesterId, requesterName: $t->requesterName,
                    requesterDepartment: $t->requesterDepartment, assignedAgentId: $t->assignedAgentId,
                    assignedAgentName: $t->assignedAgentName, masterTicketId: $t->masterTicketId, title: $t->title,
                    description: $t->description, category: $t->category, status: $t->status, impact: $t->impact,
                    urgency: $t->urgency, priority: $t->priority, customFields: $t->customFields,
                    resolutionSummary: $t->resolutionSummary, version: $t->version, resolvedAt: $t->resolvedAt,
                    closedAt: $t->closedAt, createdAt: $t->createdAt, updatedAt: $t->updatedAt,
                    serviceCenterId: $t->serviceCenterId, requesterEmail: $t->requesterEmail,
                );
            }
            public function updateExternalMessageId(int $id, string $externalMessageId): void {}
            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int
            {
                $cid = $this->s->nextId++;
                $this->s->ticketComments[$ticketId][] = new TicketComment($cid, $ticketId, $authorId, 'User', UserRole::REQUESTER, $body, $isInternal, $nowUtc);
                return $cid;
            }
            public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array
            {
                $all = $this->s->ticketComments[$ticketId] ?? [];
                if ($includeInternal) {
                    return $all;
                }
                return array_values(array_filter($all, static fn(TicketComment $c): bool => !$c->isInternal));
            }
            public function updateCommentEmailId(int $commentId, int $emailId): void {}
            public function updateStatusWithOptimisticLock(int $ticketId, TicketStatus $newStatus, ?string $resolutionSummary, ?DateTimeImmutable $resolvedAtUtc, ?DateTimeImmutable $closedAtUtc, int $expectedVersion, DateTimeImmutable $nowUtc): bool
            {
                $t = $this->s->tickets[$ticketId] ?? null;
                if ($t === null) { return false; }
                $this->s->tickets[$ticketId] = new Ticket(
                    id: $t->id, ticketNumber: $t->ticketNumber, type: $t->type, catalogItemId: $t->catalogItemId,
                    catalogItemName: $t->catalogItemName, requesterId: $t->requesterId, requesterName: $t->requesterName,
                    requesterDepartment: $t->requesterDepartment, assignedAgentId: $t->assignedAgentId,
                    assignedAgentName: $t->assignedAgentName, masterTicketId: $t->masterTicketId, title: $t->title,
                    description: $t->description, category: $t->category, status: $newStatus, impact: $t->impact,
                    urgency: $t->urgency, priority: $t->priority, customFields: $t->customFields,
                    resolutionSummary: $resolutionSummary ?? $t->resolutionSummary, version: $t->version + 1,
                    resolvedAt: $resolvedAtUtc, closedAt: $closedAtUtc, createdAt: $t->createdAt, updatedAt: $nowUtc,
                    serviceCenterId: $t->serviceCenterId, requesterEmail: $t->requesterEmail,
                );
                return true;
            }
            public function clearAutoCloseWarningSentAt(int $ticketId): void {}
            public function recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName = null, bool $isRequester = false): void {}
            public function markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void {}
            public function markFirstResponded(int $ticketId, DateTimeImmutable $nowUtc): void {}
            public function insertAttachment(int $ticketId, ?int $commentId, int $uploadedByUserId, string $originalFilename, string $storedUuidFilename, string $mimeType, int $sizeBytes, string $sha256Hash, bool $isInternal, DateTimeImmutable $nowUtc): int
            {
                $aid = $this->s->nextId++;
                $this->s->ticketAttachments[$aid] = new TicketAttachment($aid, $ticketId, $commentId, $uploadedByUserId, 'User', $originalFilename, $storedUuidFilename, $mimeType, $sizeBytes, $sha256Hash, $isInternal, $nowUtc);
                return $aid;
            }
            public function findAttachmentById(int $id): TicketAttachment { return $this->s->ticketAttachments[$id]; }
        };

        $ticketEmailRepo = new class($pdo, $state) extends TicketEmailRepository {
            public function __construct(PDO $p, private object $s) { parent::__construct($p); }
            public function insert(TicketEmail $email): int
            {
                $id = $this->s->nextId++;
                $this->s->ticketEmails[$id] = new TicketEmail(
                    $id, $email->ticketId, $email->commentId, $email->direction, $email->recipientType,
                    $email->senderEmail, $email->senderName, $email->recipientEmail, $email->recipientName,
                    $email->ccEmails, $email->subject, $email->bodyText, $email->bodyHtml,
                    $email->messageId, $email->inReplyTo, $email->referencesHeader, $email->mailAccountId,
                    $email->serviceCenterId, $email->createdByUserId, $email->createdAt,
                );
                return $id;
            }
            public function updateCommentId(int $emailId, int $commentId): void {}
            public function findById(int $id): ?TicketEmail { return $this->s->ticketEmails[$id] ?? null; }
            public function findByMessageId(string $messageId): ?TicketEmail
            {
                foreach ($this->s->ticketEmails as $e) {
                    if ($e->messageId === trim($messageId)) { return $e; }
                }
                return null;
            }
            public function findOutboundRecipientEmailsByTicketId(int $ticketId): array
            {
                $addrs = [];
                foreach ($this->s->ticketEmails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::OUTBOUND) {
                        $addrs[strtolower(trim($e->recipientEmail))] = true;
                        foreach (preg_split('/[,;]+/', (string) $e->ccEmails) ?: [] as $cc) {
                            $clean = strtolower(trim($cc));
                            if ($clean !== '') { $addrs[$clean] = true; }
                        }
                    }
                }
                return array_keys($addrs);
            }
        };

        $coReqRepo = new class($pdo) extends TicketCoRequesterRepository {
            public function isEmailCoRequesterOnTicket(int $ticketId, string $email): bool
            {
                return $ticketId === 101 && strtolower(trim($email)) === 'bob.coreq@corp.de';
            }
            public function isCoRequester(int $ticketId, int $userId): bool
            {
                return $ticketId === 101 && $userId === 11;
            }
        };

        $slaRepo = new class($pdo, $state, $now) extends SlaRepository {
            public function __construct(PDO $p, private object $s, private DateTimeImmutable $now) { parent::__construct($p); }
            public function hasIngestedMessageId(string $messageId): bool
            {
                foreach ($this->s->ingestLogs as $l) {
                    if ($l->messageId === $messageId) { return true; }
                }
                return false;
            }
            public function countRecentIngestsBySender(string $senderEmail, DateTimeImmutable $sinceUtc): int { return 0; }
            public function findTicketIdByMessageReference(string $ref): ?int { return null; }
            public function insertIngestLog(string $messageId, ?string $inReplyTo, string $senderEmail, string $subject, ?int $ticketId, string $actionTaken, ?string $suppressionReason, DateTimeImmutable $processedAtUtc, ?int $mailAccountId = null, ?int $serviceCenterId = null, ?string $rawHeaders = null): int
            {
                $id = $this->s->nextId++;
                $this->s->ingestLogs[$id] = new MailIngestLog(
                    id: $id, messageId: $messageId, inReplyTo: $inReplyTo, senderEmail: $senderEmail,
                    subject: $subject, ticketId: $ticketId, actionTaken: $actionTaken,
                    suppressionReason: $suppressionReason, processedAt: $processedAtUtc,
                    mailAccountId: $mailAccountId, serviceCenterId: $serviceCenterId, rawHeaders: $rawHeaders,
                );
                return $id;
            }
            public function updateIngestSecurityMetadata(
                int $ingestLogId,
                ?string $quarantineStatus = null,
                ?string $quarantineReason = null,
                ?string $matchedEntityType = null,
                ?int $matchedEntityId = null,
                ?string $matchedVia = null,
                ?string $authVerificationStatus = null,
                ?string $quarantineBodyText = null,
                ?string $quarantineFromName = null,
                ?string $quarantineCcEmails = null,
                ?DateTimeImmutable $quarantineExpiresAtUtc = null,
            ): void {
                $l = $this->s->ingestLogs[$ingestLogId] ?? null;
                if ($l === null) { return; }
                $this->s->ingestLogs[$ingestLogId] = new MailIngestLog(
                    id: $l->id, messageId: $l->messageId, inReplyTo: $l->inReplyTo, senderEmail: $l->senderEmail,
                    subject: $l->subject, ticketId: $l->ticketId, actionTaken: $l->actionTaken,
                    suppressionReason: $l->suppressionReason, processedAt: $l->processedAt,
                    mailAccountId: $l->mailAccountId, serviceCenterId: $l->serviceCenterId, rawHeaders: $l->rawHeaders,
                    reprocessedAt: $l->reprocessedAt, reprocessedByUserId: $l->reprocessedByUserId,
                    quarantineStatus: $quarantineStatus !== null ? MailQuarantineStatus::tryFrom($quarantineStatus) : $l->quarantineStatus,
                    quarantineReason: $quarantineReason ?? $l->quarantineReason,
                    matchedEntityType: $matchedEntityType ?? $l->matchedEntityType,
                    matchedEntityId: $matchedEntityId ?? $l->matchedEntityId,
                    matchedVia: $matchedVia ?? $l->matchedVia,
                    authVerificationStatus: $authVerificationStatus ?? $l->authVerificationStatus,
                    quarantineBodyText: $quarantineBodyText ?? $l->quarantineBodyText,
                    quarantineFromName: $quarantineFromName ?? $l->quarantineFromName,
                    quarantineCcEmails: $quarantineCcEmails ?? $l->quarantineCcEmails,
                    quarantineExpiresAt: $quarantineExpiresAtUtc ?? $l->quarantineExpiresAt,
                    quarantinePurgedAt: $l->quarantinePurgedAt,
                );
            }
            public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $scheduledAtUtc): int
            {
                $this->s->mailQueue[] = $dto;
                return count($this->s->mailQueue);
            }
        };

        $monitorRepo = new class($pdo, $state, $now) extends MailMonitorRepository {
            public function __construct(PDO $p, private object $s, private DateTimeImmutable $now) { parent::__construct($p); }
            public function findIngestLogById(int $id): ?MailIngestLog { return $this->s->ingestLogs[$id] ?? null; }
            public function insertQuarantineAttachment(int $ingestLogId, string $originalFilename, string $storageFilename, string $mimeType, int $fileSizeBytes, string $sha256Hash, DateTimeImmutable $createdAtUtc): int
            {
                $aid = $this->s->nextId++;
                $this->s->quarantineAttachments[$ingestLogId][] = new MailQuarantineAttachment(
                    id: $aid, ingestLogId: $ingestLogId, originalFilename: $originalFilename,
                    storageFilename: $storageFilename, mimeType: $mimeType, fileSizeBytes: $fileSizeBytes,
                    sha256Hash: $sha256Hash, isPurged: false, createdAt: $createdAtUtc,
                );
                return $aid;
            }
            public function findQuarantineAttachmentsByLogId(int $ingestLogId): array
            {
                return array_values(array_filter(
                    $this->s->quarantineAttachments[$ingestLogId] ?? [],
                    static fn(MailQuarantineAttachment $a): bool => !$a->isPurged
                ));
            }
            public function markQuarantineAttachmentPurged(int $attachmentId): void
            {
                foreach ($this->s->quarantineAttachments as $logId => &$list) {
                    foreach ($list as $idx => $a) {
                        if ($a->id === $attachmentId) {
                            $list[$idx] = new MailQuarantineAttachment(
                                $a->id, $a->ingestLogId, $a->originalFilename, $a->storageFilename,
                                $a->mimeType, $a->fileSizeBytes, $a->sha256Hash, true, $a->createdAt
                            );
                        }
                    }
                }
            }
            public function markIngestReleased(int $logId, string $releasedEntityType, int $releasedEntityId, ?int $ticketId, int $userId, DateTimeImmutable $nowUtc): bool
            {
                $l = $this->s->ingestLogs[$logId] ?? null;
                if ($l === null) { return false; }
                $this->s->ingestLogs[$logId] = new MailIngestLog(
                    id: $l->id, messageId: $l->messageId, inReplyTo: $l->inReplyTo, senderEmail: $l->senderEmail,
                    subject: $l->subject, ticketId: $ticketId, actionTaken: 'reprocessed',
                    suppressionReason: $l->suppressionReason, processedAt: $l->processedAt,
                    mailAccountId: $l->mailAccountId, serviceCenterId: $l->serviceCenterId, rawHeaders: $l->rawHeaders,
                    reprocessedAt: $nowUtc, reprocessedByUserId: $userId,
                    quarantineStatus: MailQuarantineStatus::RELEASED, quarantineReason: $l->quarantineReason,
                    matchedEntityType: $releasedEntityType, matchedEntityId: $releasedEntityId,
                    matchedVia: $l->matchedVia, authVerificationStatus: $l->authVerificationStatus,
                    quarantineBodyText: null, quarantineFromName: $l->quarantineFromName,
                    quarantineCcEmails: $l->quarantineCcEmails, quarantineExpiresAt: $l->quarantineExpiresAt,
                    quarantinePurgedAt: $l->quarantineStatus !== null ? $nowUtc : $l->quarantinePurgedAt,
                );
                return true;
            }
            public function markQuarantineDiscarded(int $logId, int $userId, DateTimeImmutable $nowUtc): bool
            {
                $l = $this->s->ingestLogs[$logId] ?? null;
                if ($l === null) { return false; }
                $this->s->ingestLogs[$logId] = new MailIngestLog(
                    id: $l->id, messageId: $l->messageId, inReplyTo: $l->inReplyTo, senderEmail: $l->senderEmail,
                    subject: $l->subject, ticketId: $l->ticketId, actionTaken: $l->actionTaken,
                    suppressionReason: $l->suppressionReason, processedAt: $l->processedAt,
                    mailAccountId: $l->mailAccountId, serviceCenterId: $l->serviceCenterId, rawHeaders: $l->rawHeaders,
                    reprocessedAt: $nowUtc, reprocessedByUserId: $userId,
                    quarantineStatus: MailQuarantineStatus::DISCARDED, quarantineReason: $l->quarantineReason,
                    matchedEntityType: $l->matchedEntityType, matchedEntityId: $l->matchedEntityId,
                    matchedVia: $l->matchedVia, authVerificationStatus: $l->authVerificationStatus,
                    quarantineBodyText: null, quarantineFromName: $l->quarantineFromName,
                    quarantineCcEmails: $l->quarantineCcEmails, quarantineExpiresAt: $l->quarantineExpiresAt,
                    quarantinePurgedAt: $nowUtc,
                );
                return true;
            }
            public function findExpiredQuarantineLogs(DateTimeImmutable $nowUtc, int $limit = 100): array
            {
                $res = [];
                foreach ($this->s->ingestLogs as $l) {
                    if ($l->quarantinePurgedAt === null && $l->quarantineExpiresAt !== null && $l->quarantineExpiresAt <= $nowUtc) {
                        $res[] = $l;
                    }
                }
                return $res;
            }
            public function purgeExpiredQuarantineLogPayload(int $logId, DateTimeImmutable $nowUtc): void
            {
                $l = $this->s->ingestLogs[$logId] ?? null;
                if ($l === null) { return; }
                $this->s->ingestLogs[$logId] = new MailIngestLog(
                    id: $l->id, messageId: $l->messageId, inReplyTo: $l->inReplyTo, senderEmail: $l->senderEmail,
                    subject: $l->subject, ticketId: $l->ticketId, actionTaken: $l->actionTaken,
                    suppressionReason: $l->suppressionReason, processedAt: $l->processedAt,
                    mailAccountId: $l->mailAccountId, serviceCenterId: $l->serviceCenterId, rawHeaders: $l->rawHeaders,
                    reprocessedAt: $l->reprocessedAt, reprocessedByUserId: $l->reprocessedByUserId,
                    quarantineStatus: $l->quarantineStatus === MailQuarantineStatus::PENDING ? MailQuarantineStatus::EXPIRED : $l->quarantineStatus,
                    quarantineReason: $l->quarantineReason, matchedEntityType: $l->matchedEntityType,
                    matchedEntityId: $l->matchedEntityId, matchedVia: $l->matchedVia,
                    authVerificationStatus: $l->authVerificationStatus, quarantineBodyText: null,
                    quarantineFromName: $l->quarantineFromName, quarantineCcEmails: $l->quarantineCcEmails,
                    quarantineExpiresAt: $l->quarantineExpiresAt, quarantinePurgedAt: $nowUtc,
                );
            }
        };

        $auditRepo = new class($pdo, $state) extends AuditLogRepository {
            public function __construct(PDO $p, private object $s) { parent::__construct($p); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int
            {
                $id = $this->s->nextId++;
                $this->s->audits[] = $dto;
                return $id;
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        $dispatcher = new EventDispatcher();
        $dispatcher->listen(TicketEmailReceivedEvent::class, static function (TicketEmailReceivedEvent $event) use ($state): void {
            $state->dispatchedEvents[] = $event;
        });
        $dispatcher->listen(ProcurementEmailReceivedEvent::class, new QueueProcurementNotificationMailListener($slaRepo, $userRepo, $pdo));

        $attService = new AttachmentService($ticketRepo, $this->clock, $this->tempDir . '/attachments');
        $slaCalc    = new SlaCalculatorService($this->clock, $slaRepo);
        $prioMatrix = new PriorityMatrixService($slaCalc, $this->clock, $slaRepo, $auditLogger);

        $ticketService = new TicketService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            slaRepository:           $slaRepo,
            stateMachine:            new TicketStateMachine(),
            catalogValidator:        new ServiceCatalogValidator(),
            priorityMatrix:          $prioMatrix,
            slaCalculator:           $slaCalc,
            attachmentService:       $attService,
            auditLogger:             $auditLogger,
            eventDispatcher:         $dispatcher,
            clock:                   $this->clock,
            serviceCenterRepository: $scRepo,
        );

        $changeRepo = new class($pdo, $state) extends ChangeManagementRepository {
            public function __construct(PDO $p, private object $s) { parent::__construct($p); }
            public function findById(int $id): ?ChangeRequest { return $this->s->changes[$id] ?? null; }
            public function findByNumber(string $num): ?ChangeRequest
            {
                foreach ($this->s->changes as $c) {
                    if ($c->changeNumber === $num) { return $c; }
                }
                return null;
            }
            public function insertComment(int $changeId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $now): int
            {
                $cid = $this->s->nextId++;
                $this->s->changeComments[$changeId][] = new ChangeComment($cid, $changeId, $authorId, 'Agent', 'agent', $body, $isInternal, $now);
                return $cid;
            }
        };

        $changeEmailRepo = new class($pdo, $state) extends ChangeEmailRepository {
            public function __construct(PDO $p, private object $s) { parent::__construct($p); }
            public function insert(int $changeId, ?int $commentId, EmailDirection $direction, EmailRecipientType $recipientType, string $fromEmail, string $toEmail, ?string $ccEmails, string $subject, string $bodyText, ?string $messageId, ?string $inReplyTo, ?string $referencesHeader, ?int $sentByUserId, ?int $mailAccountId, DateTimeImmutable $now): int
            {
                $id = $this->s->nextId++;
                $this->s->changeEmails[$id] = new ChangeEmail($id, $changeId, $commentId, $direction, $recipientType, $fromEmail, $toEmail, $ccEmails, $subject, $bodyText, $messageId, $inReplyTo, $referencesHeader, $sentByUserId, null, $mailAccountId, $now, false);
                return $id;
            }
            public function markEmailInternal(int $emailId, bool $isInternal = true): void
            {
                $e = $this->s->changeEmails[$emailId] ?? null;
                if ($e === null) { return; }
                $this->s->changeEmails[$emailId] = new ChangeEmail($e->id, $e->changeId, $e->commentId, $e->direction, $e->recipientType, $e->fromEmail, $e->toEmail, $e->ccEmails, $e->subject, $e->bodyText, $e->messageId, $e->inReplyTo, $e->referencesHeader, $e->sentByUserId, $e->sentByUserName, $e->mailAccountId, $e->createdAt, $isInternal);
            }
            public function findByChangeId(int $changeId): array
            {
                return array_values(array_filter($this->s->changeEmails, static fn(ChangeEmail $e): bool => $e->changeId === $changeId));
            }
            public function findChangeIdByMessageId(string $messageId): ?int
            {
                foreach ($this->s->changeEmails as $e) {
                    if ($e->messageId === trim($messageId)) { return $e->changeId; }
                }
                return null;
            }
        };

        $smtpStub = new SmtpQueueService($slaRepo, $this->clock, $mailAccountRepo);
        $changeEmailService = new ChangeEmailService(
            pdo:                     $pdo,
            changeRepository:        $changeRepo,
            changeEmailRepository:   $changeEmailRepo,
            auditLogRepository:      $auditRepo,
            smtpQueueService:        $smtpStub,
            clock:                   $this->clock,
            mailAccountRepository:   $mailAccountRepo,
            serviceCenterRepository: $scRepo,
            userRepository:          $userRepo,
        );

        $procRepo = new class($pdo, $state, $now) extends AppProcurementRepository {
            public function __construct(PDO $p, private object $s, private DateTimeImmutable $now) { parent::__construct($p); }
            public function findById(int $id): ?AppProcurementRequest { return $this->s->procurements[$id] ?? null; }
            public function findByRequestNumber(string $num): ?AppProcurementRequest
            {
                foreach ($this->s->procurements as $r) {
                    if ($r->requestNumber === $num) { return $r; }
                }
                return null;
            }
            public function insertAttachment(int $procurementId, ?int $gateInstanceId, int $uploadedByUserId, ProcurementDocumentCategory $category, string $originalFilename, string $storagePath, string $mimeType, int $fileSizeBytes, string $sha256Hash, ?string $extractedText, string $extractionStatus, string $createdAt, ?int $testCaseId = null, ?int $procurementEmailId = null): int
            {
                $aid = $this->s->nextId++;
                $this->s->procAttachments[$procurementId][] = new AppProcurementAttachment(
                    $aid, $procurementId, $gateInstanceId, $uploadedByUserId, $category,
                    $originalFilename, $storagePath, $mimeType, $fileSizeBytes, $sha256Hash,
                    $extractedText, $extractionStatus, $this->now, null, null, $testCaseId, $procurementEmailId, false
                );
                return $aid;
            }
            public function markAttachmentInternal(int $attachmentId, bool $isInternal = true): void
            {
                foreach ($this->s->procAttachments as $pid => &$list) {
                    foreach ($list as $i => $a) {
                        if ($a->id === $attachmentId) {
                            $list[$i] = new AppProcurementAttachment(
                                $a->id, $a->procurementId, $a->gateInstanceId, $a->uploadedByUserId, $a->documentCategory,
                                $a->originalFilename, $a->storagePath, $a->mimeType, $a->fileSizeBytes, $a->sha256Hash,
                                $a->extractedText, $a->extractionStatus, $a->createdAt, $a->uploadedByName, $a->gateTitle,
                                $a->testCaseId, $a->procurementEmailId, $isInternal
                            );
                        }
                    }
                }
            }
            public function ensureEnterpriseGovernanceSchema(): void {}
        };

        $procEmailRepo = new class($pdo, $state) extends AppProcurementEmailRepository {
            public function __construct(PDO $p, private object $s) { parent::__construct($p); }
            public function insert(int $procurementId, ?int $gateInstanceId, EmailDirection $direction, EmailRecipientType $recipientType, string $actionType, string $fromEmail, ?string $fromName, string $toEmail, ?string $toName, ?string $ccEmails, string $subject, string $bodyText, ?string $messageId, ?string $inReplyTo, ?string $referencesHeader, ?int $replyToEmailId, ?int $sentByUserId, ?int $mailAccountId, DateTimeImmutable $now): int
            {
                $id = $this->s->nextId++;
                $this->s->procEmails[$procurementId][] = new AppProcurementEmail(
                    $id, $procurementId, $gateInstanceId, $direction, $recipientType, $actionType,
                    $fromEmail, $fromName, $toEmail, $toName, $ccEmails, $subject, $bodyText,
                    $messageId, $inReplyTo, $referencesHeader, $replyToEmailId, $sentByUserId, null, $mailAccountId, $now, null, false
                );
                return $id;
            }
            public function markEmailInternal(int $emailId, bool $isInternal = true): void
            {
                foreach ($this->s->procEmails as $pid => &$list) {
                    foreach ($list as $i => $e) {
                        if ($e->id === $emailId) {
                            $list[$i] = new AppProcurementEmail(
                                $e->id, $e->procurementId, $e->gateInstanceId, $e->direction, $e->recipientType, $e->actionType,
                                $e->fromEmail, $e->fromName, $e->toEmail, $e->toName, $e->ccEmails, $e->subject, $e->bodyText,
                                $e->messageId, $e->inReplyTo, $e->referencesHeader, $e->replyToEmailId, $e->sentByUserId,
                                $e->sentByUserName, $e->mailAccountId, $e->createdAt, $e->gateTitle, $isInternal
                            );
                        }
                    }
                }
            }
            public function findById(int $id): ?AppProcurementEmail
            {
                foreach ($this->s->procEmails as $list) {
                    foreach ($list as $e) {
                        if ($e->id === $id) { return $e; }
                    }
                }
                return null;
            }
            public function findByProcurementId(int $procurementId): array { return $this->s->procEmails[$procurementId] ?? []; }
            public function findByMessageId(string $messageId): ?AppProcurementEmail
            {
                foreach ($this->s->procEmails as $list) {
                    foreach ($list as $e) {
                        if ($e->messageId === trim($messageId)) { return $e; }
                    }
                }
                return null;
            }
        };

        $procGateRepo = new class($pdo) extends AppProcurementGateRepository {
            public function findById(int $id): ?\App\Models\AppProcurementGateInstance { return null; }
        };

        $procEmailService = new ProcurementEmailService(
            pdo:                     $pdo,
            procurementRepository:   $procRepo,
            gateRepository:          $procGateRepo,
            emailRepository:         $procEmailRepo,
            auditLogRepository:      $auditRepo,
            smtpQueueService:        $smtpStub,
            clock:                   $this->clock,
            mailAccountRepository:   $mailAccountRepo,
            serviceCenterRepository: $scRepo,
            userRepository:          $userRepo,
            eventDispatcher:         $dispatcher,
            storageBaseDir:          $this->tempDir . '/procurement',
        );

        $modService = new ModuleManagementService($pdo);

        $ingest = new ImapIngestService(
            ticketService:           $ticketService,
            ticketRepository:        $ticketRepo,
            slaRepository:           $slaRepo,
            userRepository:          $userRepo,
            clock:                   $this->clock,
            mailAccountRepository:   $mailAccountRepo,
            attachmentService:       $attService,
            mailSettingsRepository:  $mailSettingsRepo,
            ticketEmailRepository:   $ticketEmailRepo,
            eventDispatcher:         $dispatcher,
            auditLogRepository:      $auditRepo,
            moduleService:           $modService,
            changeEmailService:      $changeEmailService,
            serviceCenterRepository: $scRepo,
            procurementEmailService: $procEmailService,
            coRequesterRepository:   $coReqRepo,
            emailAuthService:        new EmailAuthenticationService(),
            mailMonitorRepository:   $monitorRepo,
            quarantineStorageDir:    $this->tempDir . '/quarantine',
        );

        $monitor = new MailMonitorService(
            monitorRepository:       $monitorRepo,
            auditLogger:             $auditLogger,
            clock:                   $this->clock,
            pdo:                     $pdo,
            ticketService:           $ticketService,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            serviceCenterRepository: $scRepo,
            moduleService:           $modService,
            attachmentService:       $attService,
            changeEmailService:      $changeEmailService,
            procurementEmailService: $procEmailService,
            quarantineStorageDir:    $this->tempDir . '/quarantine',
        );

        return compact('pdo', 'state', 'ingest', 'monitor', 'auditRepo');
    }

    private function makeTicket(
        int $id,
        string $number,
        TicketStatus $status,
        int $serviceCenterId,
        int $requesterId,
        string $requesterEmail,
    ): Ticket {
        return new Ticket(
            id: $id, ticketNumber: $number, type: TicketType::INCIDENT, catalogItemId: null, catalogItemName: null,
            requesterId: $requesterId, requesterName: 'Alice Melder', requesterDepartment: 'Vertrieb',
            assignedAgentId: 2, assignedAgentName: 'Alex Agent', masterTicketId: null,
            title: 'Test Ticket ' . $number, description: 'Beschreibung', category: 'Allgemein',
            status: $status, impact: Impact::MEDIUM, urgency: Urgency::MEDIUM, priority: Priority::P3_MEDIUM,
            customFields: null, resolutionSummary: null, version: 1, resolvedAt: null, closedAt: null,
            createdAt: $this->nowUtc, updatedAt: $this->nowUtc, serviceCenterId: $serviceCenterId,
            requesterEmail: $requesterEmail,
        );
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assert($condition, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion fehlgeschlagen (%s): erwartet=%s, erhalten=%s',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $path = $dir . '/' . $f;
            if (is_dir($path)) {
                $this->cleanupDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new SecureInboundMailThreadingTest())->runAll();
}
