<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\ChangeTicketStatusDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SendTicketEmailDto;
use App\DTOs\UploadedFileDto;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\TicketEmailReceivedEvent;
use App\Events\TicketEmailSentEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\AuditLog;
use App\Models\MailAccount;
use App\Models\MailCenterProfile;
use App\Models\MailQueueItem;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketEmail;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketEmailRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\AttachmentService;
use App\Services\ImapIngestService;
use App\Services\SmtpQueueService;
use App\Services\TicketEmailService;
use App\Services\TicketService;
use App\Services\TicketStateMachine;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class TicketEmailCommunicationTest
{
    private int $assertions = 0;
    private DateTimeImmutable $fixedTime;
    private ClockInterface $clock;
    private DateTimeZone $utc;

    public function __construct()
    {
        $this->utc = new DateTimeZone('UTC');
        $this->fixedTime = new DateTimeImmutable('2026-10-17 12:00:00', $this->utc);
        $this->clock = new class($this->fixedTime) implements ClockInterface {
            public function __construct(private DateTimeImmutable $time) {}
            public function now(): DateTimeImmutable { return $this->time; }
        };
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-013: Ticket-basierte E-Mail-Kommunikation & Inbound Reply-Threading..." . PHP_EOL;

        $this->testStrictTypingAndDtoImmutability();
        $this->testEnums();
        $this->testTicketEmailModelAndArrayExport();
        $this->testTicketEmailRepositoryCrudAndThread();
        $this->testSenderContextResolutionHierarchy();
        $this->testOutboundEmailToRequesterWithSlaPause();
        $this->testOutboundEmailToThirdPartyWithPendingVendor();
        $this->testOutboundValidationAndAuthorizationRules();
        $this->testInboundReplyMatchingThreeTierPriority();
        $this->testInboundReplyFromRequesterAutoResumesSla();
        $this->testInboundReplyFromThirdPartyAutoResumesSla();
        $this->testTicketRequesterEmailHydrationAndModel();
        $this->testInboundThirdPartySenderNameAttribution();
        $this->testReplyToInboundEmailThreadingAndCommentPrefix();
        $this->testForwardInboundEmailThreadingAndCommentPrefix();
        $this->testImapIngestCreatesInitialTicketEmail();

        echo "✅ [OK] TicketEmailCommunicationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    public function testStrictTypingAndDtoImmutability(): void
    {
        $dtoClasses = [
            SendTicketEmailDto::class,
            TicketEmail::class,
            TicketEmailSentEvent::class,
            TicketEmailReceivedEvent::class,
        ];

        foreach ($dtoClasses as $class) {
            $ref = new ReflectionClass($class);
            $this->assertTrue($ref->isReadOnly(), "Klasse {$class} muss readonly sein.");
            $this->assertTrue($ref->isFinal(), "Klasse {$class} muss final sein.");
        }
    }

    public function testEnums(): void
    {
        $this->assertSame('outbound', EmailDirection::OUTBOUND->value, 'EmailDirection OUTBOUND Value');
        $this->assertSame('inbound', EmailDirection::INBOUND->value, 'EmailDirection INBOUND Value');
        $this->assertTrue(EmailDirection::OUTBOUND->isOutbound(), 'EmailDirection isOutbound');
        $this->assertFalse(EmailDirection::OUTBOUND->isInbound(), 'EmailDirection isInbound False');
        $this->assertTrue(EmailDirection::INBOUND->isInbound(), 'EmailDirection isInbound');
        $this->assertFalse(EmailDirection::INBOUND->isOutbound(), 'EmailDirection isOutbound False');

        $this->assertSame('requester', EmailRecipientType::REQUESTER->value, 'EmailRecipientType REQUESTER Value');
        $this->assertSame('third_party', EmailRecipientType::THIRD_PARTY->value, 'EmailRecipientType THIRD_PARTY Value');
        $this->assertTrue(EmailRecipientType::REQUESTER->isRequester(), 'EmailRecipientType isRequester');
        $this->assertFalse(EmailRecipientType::REQUESTER->isThirdParty(), 'EmailRecipientType isThirdParty False');
        $this->assertTrue(EmailRecipientType::THIRD_PARTY->isThirdParty(), 'EmailRecipientType isThirdParty');
    }

    public function testTicketEmailModelAndArrayExport(): void
    {
        $email = new TicketEmail(
            id:                 42,
            ticketId:           10,
            commentId:          100,
            direction:          EmailDirection::OUTBOUND,
            recipientType:      EmailRecipientType::REQUESTER,
            senderEmail:        'it-support@unternehmen.de',
            senderName:         'IT Support Desk',
            recipientEmail:     'kunde@extern.de',
            recipientName:      'Max Melder',
            ccEmails:           'chef@extern.de, team@extern.de',
            subject:            '[INC-2026-00042] Rechner defekt',
            bodyText:           'Sehr geehrter Herr Melder...',
            bodyHtml:           '<p>Sehr geehrter Herr Melder...</p>',
            messageId:          '<ticket-10-abc@unternehmen.de>',
            inReplyTo:          '<msg-123@ingest>',
            referencesHeader:   '<root-001@ingest> <msg-123@ingest>',
            mailAccountId:      5,
            serviceCenterId:    2,
            createdByUserId:    3,
            createdAt:          $this->fixedTime,
        );

        $arr = $email->toArray();
        $this->assertSame(42, $arr['id'], 'TicketEmail toArray id');
        $this->assertSame(10, $arr['ticket_id'], 'TicketEmail toArray ticket_id');
        $this->assertSame('outbound', $arr['direction'], 'TicketEmail toArray direction');
        $this->assertSame('requester', $arr['recipient_type'], 'TicketEmail toArray recipient_type');
        $this->assertSame('it-support@unternehmen.de', $arr['sender_email'], 'TicketEmail toArray sender_email');
        $this->assertSame('<ticket-10-abc@unternehmen.de>', $arr['message_id'], 'TicketEmail toArray message_id');
    }

    public function testTicketEmailRepositoryCrudAndThread(): void
    {
        $storage = [];
        $lastId = 0;

        $pdo = $this->createMockPdo();
        $repo = new class($pdo, $storage, $lastId) extends TicketEmailRepository {
            public function __construct(
                PDO $pdo,
                public array &$emails,
                public int &$idSeq
            ) {
                parent::__construct($pdo);
            }

            public function insert(TicketEmail $email): int
            {
                $this->idSeq++;
                $new = new TicketEmail(
                    id:                 $this->idSeq,
                    ticketId:           $email->ticketId,
                    commentId:          $email->commentId,
                    direction:          $email->direction,
                    recipientType:      $email->recipientType,
                    senderEmail:        $email->senderEmail,
                    senderName:         $email->senderName,
                    recipientEmail:     $email->recipientEmail,
                    recipientName:      $email->recipientName,
                    ccEmails:           $email->ccEmails,
                    subject:            $email->subject,
                    bodyText:           $email->bodyText,
                    bodyHtml:           $email->bodyHtml,
                    messageId:          $email->messageId,
                    inReplyTo:          $email->inReplyTo,
                    referencesHeader:   $email->referencesHeader,
                    mailAccountId:      $email->mailAccountId,
                    serviceCenterId:    $email->serviceCenterId,
                    createdByUserId:    $email->createdByUserId,
                    createdAt:          $email->createdAt,
                );
                $this->emails[$this->idSeq] = $new;
                return $this->idSeq;
            }

            public function findById(int $id): ?TicketEmail
            {
                return $this->emails[$id] ?? null;
            }

            public function findByMessageId(string $messageId): ?TicketEmail
            {
                foreach ($this->emails as $e) {
                    if ($e->messageId === $messageId) {
                        return $e;
                    }
                }
                return null;
            }

            public function findByInReplyTo(string $inReplyTo): array
            {
                $res = [];
                foreach ($this->emails as $e) {
                    if ($e->inReplyTo === $inReplyTo) {
                        $res[] = $e;
                    }
                }
                return $res;
            }

            public function findThreadByTicketId(int $ticketId): array
            {
                $res = [];
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId) {
                        $res[] = $e;
                    }
                }
                return $res;
            }

            public function findLatestOutboundByTicketId(int $ticketId): ?TicketEmail
            {
                $latest = null;
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::OUTBOUND) {
                        if ($latest === null || $e->createdAt >= $latest->createdAt) {
                            $latest = $e;
                        }
                    }
                }
                return $latest;
            }

            public function findLatestInboundByTicketId(int $ticketId): ?TicketEmail
            {
                $latest = null;
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::INBOUND) {
                        if ($latest === null || $e->createdAt >= $latest->createdAt) {
                            $latest = $e;
                        }
                    }
                }
                return $latest;
            }

            public function findInitialInboundByTicketId(int $ticketId): ?TicketEmail
            {
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::INBOUND && $e->commentId === null) {
                        return $e;
                    }
                }
                return null;
            }

            public function updateCommentId(int $emailId, int $commentId): void
            {
                if (isset($this->emails[$emailId])) {
                    $old = $this->emails[$emailId];
                    $this->emails[$emailId] = new TicketEmail(
                        id:                 $old->id,
                        ticketId:           $old->ticketId,
                        commentId:          $commentId,
                        direction:          $old->direction,
                        recipientType:      $old->recipientType,
                        senderEmail:        $old->senderEmail,
                        senderName:         $old->senderName,
                        recipientEmail:     $old->recipientEmail,
                        recipientName:      $old->recipientName,
                        ccEmails:           $old->ccEmails,
                        subject:            $old->subject,
                        bodyText:           $old->bodyText,
                        bodyHtml:           $old->bodyHtml,
                        messageId:          $old->messageId,
                        inReplyTo:          $old->inReplyTo,
                        referencesHeader:   $old->referencesHeader,
                        mailAccountId:      $old->mailAccountId,
                        serviceCenterId:    $old->serviceCenterId,
                        createdByUserId:    $old->createdByUserId,
                        createdAt:          $old->createdAt,
                    );
                }
            }
        };

        $e1 = new TicketEmail(
            id: 0,
            ticketId: 10,
            commentId: null,
            direction: EmailDirection::OUTBOUND,
            recipientType: EmailRecipientType::REQUESTER,
            senderEmail: 'it-support@firma.de',
            senderName: 'IT Support',
            recipientEmail: 'user@firma.de',
            recipientName: 'User',
            ccEmails: null,
            subject: '[INC-2026-00001] Test',
            bodyText: 'Hallo User',
            bodyHtml: null,
            messageId: '<ticket-10-1@firma.de>',
            inReplyTo: null,
            referencesHeader: null,
            mailAccountId: 1,
            serviceCenterId: 1,
            createdByUserId: 2,
            createdAt: $this->fixedTime,
        );

        $id1 = $repo->insert($e1);
        $this->assertSame(1, $id1, 'Insert TicketEmail ID 1');

        $repo->updateCommentId($id1, 99);
        $found = $repo->findById($id1);
        $this->assertSame(99, $found->commentId, 'Update commentId verified');

        $byMsg = $repo->findByMessageId('<ticket-10-1@firma.de>');
        $this->assertSame($id1, $byMsg?->id, 'FindByMessageId matched');

        $latest = $repo->findLatestOutboundByTicketId(10);
        $this->assertSame($id1, $latest?->id, 'FindLatestOutbound matched');

        $thread = $repo->findThreadByTicketId(10);
        $this->assertSame(1, count($thread), 'Thread count matches');
    }

    public function testSenderContextResolutionHierarchy(): void
    {
        $pdo = $this->createMockPdo();
        $ticketRepo = $this->createMockTicketRepository();
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $smtpQueue = $this->createMockSmtpQueueService();
        $stateMachine = new TicketStateMachine();
        $userRepo = $this->createMockUserRepository();

        $accounts = [
            1 => $this->createSampleMailAccount(1, 'Company IT ServiceDesk', 'it-support@company.com', 1, true, false),
            2 => $this->createSampleMailAccount(2, 'Global ServiceDesk', 'servicedesk-global@company.com', 0, true, true),
        ];

        $centerProfiles = [
            1 => new MailCenterProfile(
                id: 1,
                serviceCenterId: 1,
                inboundAccountId: 1,
                outboundAccountId: 1,
                senderDisplayName: 'IT-Helpdesk Zentrum',
                emailSignatureHtml: '<p>Freundliche Grüße<br>IT-Helpdesk</p>',
                emailSignatureText: "Freundliche Grüße\nIT-Helpdesk",
                autoReplyEnabled: true,
                autoReplySubjectTemplate: 'Ticket erhalten',
                autoReplyBodyTemplate: 'Ihre Anfrage wird bearbeitet.',
                createdAt: $this->fixedTime,
                updatedAt: $this->fixedTime,
                serviceCenterName: 'IT Operations',
            ),
        ];

        $profileRepo = new class($pdo, $centerProfiles) extends MailCenterProfileRepository {
            public function __construct(PDO $pdo, private array $profiles) { parent::__construct($pdo); }
            public function findByServiceCenterId(int $serviceCenterId): ?MailCenterProfile {
                return $this->profiles[$serviceCenterId] ?? null;
            }
        };

        $accountRepo = new class($pdo, $accounts) extends MailAccountRepository {
            public function __construct(PDO $pdo, private array $accounts) { parent::__construct($pdo); }
            public function findById(int $id): ?MailAccount { return $this->accounts[$id] ?? null; }
            public function findOutboundAccountForServiceCenter(int $scId): ?MailAccount {
                foreach ($this->accounts as $a) {
                    if ($a->targetServiceCenterId === $scId && $a->isOutboundEnabled) return $a;
                }
                return null;
            }
            public function findDefaultOutboundAccount(): ?MailAccount {
                foreach ($this->accounts as $a) {
                    if ($a->isDefaultOutbound && $a->isOutboundEnabled) return $a;
                }
                return null;
            }
        };

        $service = new TicketEmailService(
            pdo: $pdo,
            ticketRepository: $ticketRepo,
            ticketEmailRepository: $ticketEmailRepo,
            auditLogRepository: $auditRepo,
            smtpQueueService: $smtpQueue,
            ticketStateMachine: $stateMachine,
            clock: $this->clock,
            mailCenterProfileRepository: $profileRepo,
            mailAccountRepository: $accountRepo,
            userRepository: $userRepo,
        );

        // 1. Center mit spezifischem Profil
        $ticketWithProfile = $this->createSampleTicket(1, serviceCenterId: 1);
        $ctx1 = $service->resolveSenderContext($ticketWithProfile);
        $this->assertSame('it-support@company.com', $ctx1['email'], 'Sender email from Center Profile');
        $this->assertSame('IT-Helpdesk Zentrum', $ctx1['name'], 'Sender display name from Center Profile');
        $this->assertSame(1, $ctx1['accountId'], 'Account ID from Center Profile');
        $this->assertTrue(str_contains($ctx1['signatureText'] ?? '', 'IT-Helpdesk'), 'Signature text loaded');

        // 2. Center ohne Profil, aber mit Fallback auf Standard-Account
        $ticketNoProfile = $this->createSampleTicket(2, serviceCenterId: 99);
        $ctx2 = $service->resolveSenderContext($ticketNoProfile);
        $this->assertSame('servicedesk-global@company.com', $ctx2['email'], 'Fallback to default outbound account email');
        $this->assertSame(2, $ctx2['accountId'], 'Fallback to default outbound account ID');
    }

    public function testOutboundEmailToRequesterWithSlaPause(): void
    {
        $pdo = $this->createMockPdo();
        $ticket = $this->createSampleTicket(10, serviceCenterId: 1, status: TicketStatus::IN_PROGRESS);

        $ticketRepo = $this->createMockTicketRepository([$ticket]);
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $slaRepo = $this->createMockSlaRepository();
        $smtpQueue = $this->createMockSmtpQueueService($slaRepo);
        $stateMachine = new TicketStateMachine();
        $userRepo = $this->createMockUserRepository();
        $profileRepo = $this->createMockMailCenterProfileRepository();
        $accountRepo = $this->createMockMailAccountRepository();

        $dispatchedEvents = [];
        $dispatcher = $this->createMockEventDispatcher($dispatchedEvents);

        $service = new TicketEmailService(
            pdo: $pdo,
            ticketRepository: $ticketRepo,
            ticketEmailRepository: $ticketEmailRepo,
            auditLogRepository: $auditRepo,
            smtpQueueService: $smtpQueue,
            ticketStateMachine: $stateMachine,
            clock: $this->clock,
            mailCenterProfileRepository: $profileRepo,
            mailAccountRepository: $accountRepo,
            userRepository: $userRepo,
            attachmentService: null,
            eventDispatcher: $dispatcher,
        );

        $dto = new SendTicketEmailDto(
            ticketId:         10,
            authorId:         2,
            authorRole:       UserRole::AGENT,
            recipientType:    EmailRecipientType::REQUESTER,
            recipientEmail:   'melder@kunde.de',
            recipientName:    'Max Melder',
            ccEmails:         null,
            subject:          'Rückfrage zu Ihrem Rechner-Problem',
            body:             'Können Sie uns die Fehlermeldung genauer beschreiben?',
            transitionStatus: TicketStatus::PENDING_CUSTOMER,
            attachment:       null,
            ipAddress:        '192.168.1.50',
            userAgent:        'ServiceAnker WebApp',
        );

        $persisted = $service->sendEmail($dto);

        // Assertions
        $this->assertSame(10, $persisted->ticketId, 'Persisted email ticketId');
        $this->assertSame(EmailDirection::OUTBOUND, $persisted->direction, 'Direction is outbound');
        $this->assertSame(EmailRecipientType::REQUESTER, $persisted->recipientType, 'RecipientType is requester');
        $this->assertTrue(str_starts_with($persisted->subject, '[INC-2026-00010]'), 'Subject has ticket tag');
        $this->assertTrue(str_starts_with($persisted->messageId, '<ticket-10-'), 'MessageId format is correct');
        $this->assertSame('it-support@unternehmen.de', $persisted->senderEmail, 'Sender is center email');

        // Status transition & SLA-Pause
        $updatedTicket = $ticketRepo->findById(10);
        $this->assertSame(TicketStatus::PENDING_CUSTOMER, $updatedTicket->status, 'Ticket status transitioned to pending_customer');
        $this->assertTrue($updatedTicket->status->pausesSla(), 'Status pauses Netto-SLA');

        // Audit-Trail
        $auditLogs = $auditRepo->logs;
        $this->assertSame(1, count($auditLogs), 'Audit log recorded');
        $this->assertSame('ticket_email_sent', $auditLogs[0]->action, 'Audit action is ticket_email_sent');
        $this->assertSame('melder@kunde.de', $auditLogs[0]->newValues['recipient_email'], 'Audit recipient logged');

        // Mail-Queue
        $queued = $slaRepo->queued;
        $this->assertSame(1, count($queued), 'Mail queued in mail_queue');
        $this->assertSame('ticket.email_sent', $queued[0]->eventName, 'Queue eventName correct');
        $this->assertSame($persisted->messageId, $queued[0]->messageIdHeader, 'Queue messageIdHeader correct');

        // Events (TicketEmailSentEvent + TicketStatusChangedEvent bei Statuswechsel, SA-H19)
        $this->assertSame(2, count($dispatchedEvents), 'TicketEmailSentEvent und TicketStatusChangedEvent dispatched');
        $this->assertTrue($dispatchedEvents[0] instanceof TicketEmailSentEvent, 'First dispatched event is TicketEmailSentEvent');
        $this->assertTrue($dispatchedEvents[1] instanceof \App\Events\TicketStatusChangedEvent, 'Second dispatched event is TicketStatusChangedEvent');
    }

    public function testOutboundEmailToThirdPartyWithPendingVendor(): void
    {
        $pdo = $this->createMockPdo();
        $ticket = $this->createSampleTicket(20, serviceCenterId: 1, status: TicketStatus::IN_PROGRESS);

        $ticketRepo = $this->createMockTicketRepository([$ticket]);
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $smtpQueue = $this->createMockSmtpQueueService();
        $stateMachine = new TicketStateMachine();
        $userRepo = $this->createMockUserRepository();
        $profileRepo = $this->createMockMailCenterProfileRepository();
        $accountRepo = $this->createMockMailAccountRepository();

        $service = new TicketEmailService(
            pdo: $pdo,
            ticketRepository: $ticketRepo,
            ticketEmailRepository: $ticketEmailRepo,
            auditLogRepository: $auditRepo,
            smtpQueueService: $smtpQueue,
            ticketStateMachine: $stateMachine,
            clock: $this->clock,
            mailCenterProfileRepository: $profileRepo,
            mailAccountRepository: $accountRepo,
            userRepository: $userRepo,
        );

        $dto = new SendTicketEmailDto(
            ticketId:         20,
            authorId:         2,
            authorRole:       UserRole::AGENT,
            recipientType:    EmailRecipientType::THIRD_PARTY,
            recipientEmail:   'support@dell.com',
            recipientName:    'Dell Hardware Support',
            ccEmails:         'teamlead@unternehmen.de',
            subject:          'Garantiefall Mainboard-Tausch',
            body:             'Bitte um Vor-Ort-Techniker für Service Tag #12345.',
            transitionStatus: TicketStatus::PENDING_VENDOR,
            attachment:       null,
            ipAddress:        '127.0.0.1',
            userAgent:        'PHPUnit',
        );

        $email = $service->sendEmail($dto);

        $this->assertSame(EmailRecipientType::THIRD_PARTY, $email->recipientType, 'RecipientType is third_party');
        $this->assertSame('support@dell.com', $email->recipientEmail, 'Recipient is Dell support');
        $this->assertSame('teamlead@unternehmen.de', $email->ccEmails, 'CC email persisted');

        $updatedTicket = $ticketRepo->findById(20);
        $this->assertSame(TicketStatus::PENDING_VENDOR, $updatedTicket->status, 'Status changed to pending_vendor');
        $this->assertTrue($updatedTicket->status->pausesSla(), 'pending_vendor pauses SLA');
    }

    public function testOutboundValidationAndAuthorizationRules(): void
    {
        $pdo = $this->createMockPdo();
        $ticket = $this->createSampleTicket(30);
        $ticketRepo = $this->createMockTicketRepository([$ticket]);
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $smtpQueue = $this->createMockSmtpQueueService();
        $stateMachine = new TicketStateMachine();

        $service = new TicketEmailService(
            pdo: $pdo,
            ticketRepository: $ticketRepo,
            ticketEmailRepository: $ticketEmailRepo,
            auditLogRepository: $auditRepo,
            smtpQueueService: $smtpQueue,
            ticketStateMachine: $stateMachine,
            clock: $this->clock,
            mailCenterProfileRepository: $this->createMockMailCenterProfileRepository(),
            mailAccountRepository: $this->createMockMailAccountRepository(),
            userRepository: $this->createMockUserRepository(),
        );

        // 1. Requester darf keine Ticket-Mails versenden (nur Agent/Staff)
        try {
            $service->sendEmail(new SendTicketEmailDto(
                ticketId: 30, authorId: 5, authorRole: UserRole::REQUESTER,
                recipientType: EmailRecipientType::REQUESTER, recipientEmail: 'test@kunde.de',
                recipientName: null, ccEmails: null, subject: 'Test', body: 'Test Body',
                transitionStatus: null, attachment: null, ipAddress: '127.0.0.1', userAgent: 'Test'
            ));
            $this->assertTrue(false, 'Requester must not send email');
        } catch (AuthorizationException) {
            $this->assertTrue(true, 'AuthorizationException thrown for Requester');
        }

        // 2. Ungültige E-Mail-Adresse
        try {
            $service->sendEmail(new SendTicketEmailDto(
                ticketId: 30, authorId: 2, authorRole: UserRole::AGENT,
                recipientType: EmailRecipientType::REQUESTER, recipientEmail: 'keine-gueltige-mail',
                recipientName: null, ccEmails: null, subject: 'Test', body: 'Test Body',
                transitionStatus: null, attachment: null, ipAddress: '127.0.0.1', userAgent: 'Test'
            ));
            $this->assertTrue(false, 'Invalid email must fail');
        } catch (ValidationException) {
            $this->assertTrue(true, 'ValidationException for invalid recipient email');
        }

        // 3. Ungültige CC-E-Mail-Adresse
        try {
            $service->sendEmail(new SendTicketEmailDto(
                ticketId: 30, authorId: 2, authorRole: UserRole::AGENT,
                recipientType: EmailRecipientType::REQUESTER, recipientEmail: 'gueltig@kunde.de',
                recipientName: null, ccEmails: 'gueltig@cc.de, ungueltig-cc', subject: 'Test', body: 'Test Body',
                transitionStatus: null, attachment: null, ipAddress: '127.0.0.1', userAgent: 'Test'
            ));
            $this->assertTrue(false, 'Invalid CC must fail');
        } catch (ValidationException) {
            $this->assertTrue(true, 'ValidationException for invalid CC email');
        }
    }

    public function testInboundReplyMatchingThreeTierPriority(): void
    {
        $pdo = $this->createMockPdo();
        $ticket = $this->createSampleTicket(50, ticketNumber: 'INC-2026-00050');
        $ticketRepo = $this->createMockTicketRepository([$ticket]);
        $ticketEmailRepo = $this->createMockTicketEmailRepository();

        // Bestehende Outbound-Mail anlegen
        $outboundMail = new TicketEmail(
            id: 1, ticketId: 50, commentId: 10, direction: EmailDirection::OUTBOUND,
            recipientType: EmailRecipientType::REQUESTER, senderEmail: 'it-support@unternehmen.de',
            senderName: 'IT Support', recipientEmail: 'kunde@beispiel.de', recipientName: 'Kunde',
            ccEmails: null, subject: '[INC-2026-00050] Rückfrage', bodyText: 'Rückfrage', bodyHtml: null,
            messageId: '<outbound-msg-50@unternehmen.de>', inReplyTo: null, referencesHeader: null,
            mailAccountId: 1, serviceCenterId: 1, createdByUserId: 2, createdAt: $this->fixedTime
        );
        $ticketEmailRepo->insert($outboundMail);

        $slaRepo = $this->createMockSlaRepository();
        $userRepo = $this->createMockUserRepository();
        $ticketService = $this->createMockTicketService($ticketRepo);

        $ingest = new ImapIngestService(
            ticketService: $ticketService,
            ticketRepository: $ticketRepo,
            slaRepository: $slaRepo,
            userRepository: $userRepo,
            clock: $this->clock,
            ticketEmailRepository: $ticketEmailRepo,
        );

        // 1. Treffer über In-Reply-To Header
        $inboundWithInReplyTo = new InboundEmailDto(
            messageId: '<reply-01@kunde.de>',
            inReplyTo: '<outbound-msg-50@unternehmen.de>',
            references: null,
            fromEmail: 'kunde@beispiel.de',
            fromName: 'Kunde',
            subject: 'Re: Frage', // Kein Ticket-Tag im Betreff!
            bodyText: 'Hier sind die erbetenen Details zum Fehler.',
        );

        $res1 = $ingest->processInboundEmail($inboundWithInReplyTo);
        $this->assertSame('comment_added', $res1['action'], 'Inbound matched via In-Reply-To');
        $this->assertSame(50, $res1['ticketId'], 'Matched correct ticket 50');

        // 2. Treffer über References Header-Kette
        $inboundWithRef = new InboundEmailDto(
            messageId: '<reply-02@kunde.de>',
            inReplyTo: '<irgendeine-andere-id@client>',
            references: '<random-01@client> <outbound-msg-50@unternehmen.de>',
            fromEmail: 'kunde@beispiel.de',
            fromName: 'Kunde',
            subject: 'Re: Neuer Betreff ohne Tag',
            bodyText: 'Weitere Antworten auf Rückfrage.',
        );

        $res2 = $ingest->processInboundEmail($inboundWithRef);
        $this->assertSame('comment_added', $res2['action'], 'Inbound matched via References chain');
        $this->assertSame(50, $res2['ticketId'], 'Matched ticket 50 via References');

        // 3. Treffer über Betreff-Tag
        $inboundWithTag = new InboundEmailDto(
            messageId: '<reply-03@kunde.de>',
            inReplyTo: null,
            references: null,
            fromEmail: 'kunde@beispiel.de',
            fromName: 'Kunde',
            subject: 'Re: [INC-2026-00050] Manuell getaggte E-Mail',
            bodyText: 'Antwort über Betreffzeilen-Tag.',
        );

        $res3 = $ingest->processInboundEmail($inboundWithTag);
        $this->assertSame('comment_added', $res3['action'], 'Inbound matched via Subject Tag');
        $this->assertSame(50, $res3['ticketId'], 'Matched ticket 50 via Tag');
    }

    public function testInboundReplyFromRequesterAutoResumesSla(): void
    {
        $pdo = $this->createMockPdo();
        $ticket = $this->createSampleTicket(60, ticketNumber: 'INC-2026-00060', status: TicketStatus::PENDING_CUSTOMER, requesterEmail: 'melder@firma.de');
        $ticketRepo = $this->createMockTicketRepository([$ticket]);
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $slaRepo = $this->createMockSlaRepository();
        $userRepo = $this->createMockUserRepository('melder@firma.de');

        $dispatchedEvents = [];
        $dispatcher = $this->createMockEventDispatcher($dispatchedEvents);

        // Realistischer TicketService mit StateMachine & OptimisticLocking
        $ticketService = $this->createMockTicketService(
            ticketRepo: $ticketRepo,
            userRepo: $userRepo,
            auditRepo: $auditRepo,
            slaRepo: $slaRepo,
            dispatcher: $dispatcher,
            pdo: $pdo
        );

        $ingest = new ImapIngestService(
            ticketService: $ticketService,
            ticketRepository: $ticketRepo,
            slaRepository: $slaRepo,
            userRepository: $userRepo,
            clock: $this->clock,
            ticketEmailRepository: $ticketEmailRepo,
            eventDispatcher: $dispatcher,
            auditLogRepository: $auditRepo,
        );

        $inbound = new InboundEmailDto(
            messageId: '<inbound-req-01@firma.de>',
            inReplyTo: null,
            references: null,
            fromEmail: 'melder@firma.de',
            fromName: 'Max Melder',
            subject: 'Re: [INC-2026-00060] Rückfrage',
            bodyText: 'Ich habe den Rechner neu gestartet, jetzt geht es wieder!',
        );

        $res = $ingest->processInboundEmail($inbound);
        $this->assertSame('comment_added', $res['action'], 'Inbound comment added');

        // Ticket wurde von PENDING_CUSTOMER reaktiviert auf IN_PROGRESS
        $resumedTicket = $ticketRepo->findById(60);
        $this->assertSame(TicketStatus::IN_PROGRESS, $resumedTicket->status, 'Auto-resumed to IN_PROGRESS');
        $this->assertFalse($resumedTicket->status->pausesSla(), 'Netto-SLA is running again');

        // Prüfe ticket_emails Eintrag
        $inboundEmail = $ticketEmailRepo->findByMessageId('<inbound-req-01@firma.de>');
        $this->assertSame(EmailDirection::INBOUND, $inboundEmail?->direction, 'Inbound direction stored');
        $this->assertSame(EmailRecipientType::REQUESTER, $inboundEmail?->recipientType, 'RecipientType is requester');

        // Prüfe Kommentar mit Formatierung
        $comments = $ticketRepo->findCommentsByTicketId(60, true);
        $this->assertSame(1, count($comments), 'Comment created');
        $this->assertTrue(str_contains($comments[0]->body, '[E-Mail-Antwort von Melder: melder@firma.de]'), 'Formatted comment header for requester');
        $this->assertTrue($comments[0]->isEmail, 'Comment flagged as isEmail');

        // Event-Nachweis
        $hasReceivedEvent = false;
        foreach ($dispatchedEvents as $ev) {
            if ($ev instanceof TicketEmailReceivedEvent) {
                $hasReceivedEvent = true;
                $this->assertSame(60, $ev->ticket->id, 'ReceivedEvent ticket id matches');
            }
        }
        $this->assertTrue($hasReceivedEvent, 'TicketEmailReceivedEvent was fired');
    }

    public function testInboundReplyFromThirdPartyAutoResumesSla(): void
    {
        $pdo = $this->createMockPdo();
        $ticket = $this->createSampleTicket(70, ticketNumber: 'INC-2026-00070', status: TicketStatus::PENDING_VENDOR, requesterEmail: 'melder@firma.de');
        $ticketRepo = $this->createMockTicketRepository([$ticket]);
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $slaRepo = $this->createMockSlaRepository();
        $userRepo = $this->createMockUserRepository('melder@firma.de');

        $dispatchedEvents = [];
        $dispatcher = $this->createMockEventDispatcher($dispatchedEvents);

        $ticketService = $this->createMockTicketService(
            ticketRepo: $ticketRepo,
            userRepo: $userRepo,
            auditRepo: $auditRepo,
            slaRepo: $slaRepo,
            dispatcher: $dispatcher,
            pdo: $pdo
        );

        $ingest = new ImapIngestService(
            ticketService: $ticketService,
            ticketRepository: $ticketRepo,
            slaRepository: $slaRepo,
            userRepository: $userRepo,
            clock: $this->clock,
            ticketEmailRepository: $ticketEmailRepo,
            eventDispatcher: $dispatcher,
            auditLogRepository: $auditRepo,
        );

        // Vorherige Ausgangsmail an techniker@dell.com macht ihn zum verifizierten Thread-Kontakt (known_contact, F-118)
        $ticketEmailRepo->insert(new TicketEmail(
            id: 0,
            ticketId: 70,
            commentId: null,
            direction: EmailDirection::OUTBOUND,
            recipientType: EmailRecipientType::THIRD_PARTY,
            senderEmail: 'support@firma.de',
            senderName: 'Support',
            recipientEmail: 'techniker@dell.com',
            recipientName: 'Dell Service Techniker',
            ccEmails: null,
            subject: 'Re: [INC-2026-00070] Rückfrage Hardware',
            bodyText: 'Wann kommt der Techniker?',
            bodyHtml: null,
            messageId: '<outbound-dell-00@firma.de>',
            inReplyTo: null,
            referencesHeader: null,
            mailAccountId: 1,
            serviceCenterId: 1,
            createdByUserId: 2,
            createdAt: $this->fixedTime,
        ));

        $inbound = new InboundEmailDto(
            messageId: '<inbound-dell-01@dell.com>',
            inReplyTo: '<outbound-dell-00@firma.de>',
            references: null,
            fromEmail: 'techniker@dell.com', // Verifizierter Thread-Kontakt
            fromName: 'Dell Service Techniker',
            subject: 'Re: [INC-2026-00070] Mainboard-Tausch Termin',
            bodyText: 'Der Techniker kommt am Montag zwischen 09:00 und 12:00 Uhr vorbei.',
        );

        $res = $ingest->processInboundEmail($inbound);
        $this->assertSame('comment_added', $res['action'], 'Inbound vendor comment added');

        // Auto-Resume von PENDING_VENDOR auf IN_PROGRESS für known_contact
        $resumedTicket = $ticketRepo->findById(70);
        $this->assertSame(TicketStatus::IN_PROGRESS, $resumedTicket->status, 'Auto-resumed from PENDING_VENDOR to IN_PROGRESS for known_contact');

        // Prüfe ticket_emails Eintrag
        $inboundEmail = $ticketEmailRepo->findByMessageId('<inbound-dell-01@dell.com>');
        $this->assertSame(EmailDirection::INBOUND, $inboundEmail?->direction, 'Inbound direction stored');
        $this->assertSame(EmailRecipientType::THIRD_PARTY, $inboundEmail?->recipientType, 'RecipientType is third_party');

        // Prüfe formatierte Thread-Kontakt-Kennzeichnung
        $comments = $ticketRepo->findCommentsByTicketId(70, true);
        $this->assertSame(1, count($comments), 'Comment created');
        $this->assertTrue(!$comments[0]->isInternal, 'Verified known_contact reply is visible (not internal)');
        $this->assertTrue(str_contains($comments[0]->body, '[E-Mail-Antwort von Thread-Kontakt: techniker@dell.com]'), 'Formatted comment header for known_contact');
        $this->assertTrue($comments[0]->isEmail, 'Comment flagged as isEmail');

        // F-118: Unbekannter Dritter ohne vorigen Ausgangskontakt darf PENDING_VENDOR NICHT fortsetzen und wird intern markiert
        $ticket71 = $this->createSampleTicket(71, ticketNumber: 'INC-2026-00071', status: TicketStatus::PENDING_VENDOR, requesterEmail: 'melder@firma.de');
        $ticketRepo->tickets[71] = $ticket71;
        $strangerInbound = new InboundEmailDto(
            messageId: '<inbound-stranger-71@unbekannt.test>',
            inReplyTo: null,
            references: null,
            fromEmail: 'fremder@unbekannt.test',
            fromName: 'Unbekannt',
            subject: 'Re: [INC-2026-00071] Info',
            bodyText: 'Unangeforderte Antwort eines unbeteiligten Dritten.',
        );
        $strangerRes = $ingest->processInboundEmail($strangerInbound);
        $this->assertSame('comment_added', $strangerRes['action'], 'Unknown third party on non-confidential center attaches as internal note');
        $this->assertSame(TicketStatus::PENDING_VENDOR, $ticketRepo->findById(71)->status, 'Unknown third party must NOT auto-resume PENDING_VENDOR');
        $strangerComments = $ticketRepo->findCommentsByTicketId(71, true);
        $this->assertTrue(count($strangerComments) === 1 && $strangerComments[0]->isInternal, 'Unknown third party reply stored strictly as internal');
        $this->assertTrue(str_contains($strangerComments[0]->body, '[E-Mail-Antwort von externem Dritten (intern): fremder@unbekannt.test]'), 'Internal third-party header formatted');
    }

    public function testTicketRequesterEmailHydrationAndModel(): void
    {
        // 1. Ticket model retains requesterEmail
        $sample = $this->createSampleTicket(80, requesterEmail: 'melder80@firma.de');
        $this->assertSame('melder80@firma.de', $sample->requesterEmail, 'Ticket exposes requesterEmail');

        // 2. TicketRepository baseTicketSelectSql queries requester_email
        $pdo = $this->createMockPdo();
        $repo = new TicketRepository($pdo);
        $refMethodSql = new \ReflectionMethod(TicketRepository::class, 'baseTicketSelectSql');
        $sql = (string) $refMethodSql->invoke($repo);
        $this->assertTrue(str_contains($sql, 'requester_email'), 'baseTicketSelectSql must select requester_email');

        // 3. TicketRepository hydrateTicket hydrates requester_email correctly
        $refMethodHydrate = new \ReflectionMethod(TicketRepository::class, 'hydrateTicket');
        $nowStr = '2026-10-17 12:00:00';
        $row = [
            'id'                     => 88,
            'ticket_number'          => 'INC-2026-00088',
            'type'                   => 'incident',
            'catalog_item_id'        => null,
            'catalog_item_name'      => null,
            'requester_id'           => 1,
            'requester_name'         => 'Erika Mustermann',
            'requester_department'   => 'Vertrieb',
            'requester_email'        => 'erika.mustermann@firma.de',
            'assigned_agent_id'      => null,
            'assigned_agent_name'    => null,
            'master_ticket_id'       => null,
            'title'                  => 'Drucker offline',
            'description'            => 'Drucker reagiert nicht',
            'category'               => 'Hardware',
            'status'                 => 'new',
            'impact'                 => 'low',
            'urgency'                => 'low',
            'priority'               => 'p4_low',
            'custom_fields'          => null,
            'resolution_summary'     => null,
            'version'                => 1,
            'resolved_at'            => null,
            'closed_at'              => null,
            'created_at'             => $nowStr,
            'updated_at'             => $nowStr,
            'sla_profile_id'         => null,
            'sla_profile_name'       => null,
            'first_response_due_at'  => null,
            'first_responded_at'     => null,
            'resolution_due_at'      => null,
            'sla_paused_seconds'     => 0,
            'sla_warning_sent_at'    => null,
            'sla_breached_at'        => null,
            'external_message_id'    => null,
            'service_center_id'      => 1,
            'service_center_name'    => 'IT Operations',
            'external_alarm_id'      => null,
        ];

        /** @var Ticket $hydrated */
        $hydrated = $refMethodHydrate->invoke($repo, $row);
        $this->assertSame('erika.mustermann@firma.de', $hydrated->requesterEmail, 'Hydrated Ticket must have requesterEmail');
    }

    public function testInboundThirdPartySenderNameAttribution(): void
    {
        // 1. Prüfe SQL in TicketRepository::findCommentsByTicketId auf Drittanbieter-Absendernamen-Logik
        $pdo = $this->createMockPdo();
        $repo = new TicketRepository($pdo);
        $refMethodComments = new ReflectionClass(TicketRepository::class);
        $findCommentsMethod = $refMethodComments->getMethod('findCommentsByTicketId');
        $this->assertTrue($findCommentsMethod->isPublic(), 'findCommentsByTicketId is public');

        // Teste die SELECT-Logik über Quellcode-Nachweis
        $fileContent = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Repositories/TicketRepository.php');
        $this->assertTrue(
            str_contains($fileContent, "te.`recipient_type` = 'third_party'")
            || str_contains($fileContent, "LOWER(TRIM(te.`sender_email`)) <> LOWER(TRIM(req.`email`))"),
            'findCommentsByTicketId must check for third party sender deviating from requester'
        );
        $this->assertTrue(
            str_contains($fileContent, "COALESCE(NULLIF(TRIM(te.`sender_name`), ''), te.`sender_email`)"),
            'findCommentsByTicketId must select sender_name if available or fallback to sender_email'
        );

        // 2. View-Logik-Nachweis für show.php
        $ticket = $this->createSampleTicket(99, requesterEmail: 'sabine@firma.de');
        $inboundThirdPartyEmail = new TicketEmail(
            id: 101,
            ticketId: 99,
            commentId: 201,
            direction: EmailDirection::INBOUND,
            recipientType: EmailRecipientType::THIRD_PARTY,
            senderEmail: 'alex@partner.example',
            senderName: 'Alex Schmidt',
            recipientEmail: 'support@serviceanker.local',
            recipientName: null,
            ccEmails: null,
            subject: 'Re: [SRQ-2026-00002] Rückfrage',
            bodyText: 'Hier ist die Seriennummer...',
            bodyHtml: null,
            messageId: '<inbound-alex-101@partner.example>',
            inReplyTo: null,
            referencesHeader: null,
            mailAccountId: 1,
            serviceCenterId: 1,
            createdByUserId: null,
            createdAt: $this->fixedTime,
        );

        $comment = new TicketComment(
            id: 201,
            ticketId: 99,
            authorId: 4,
            authorName: 'Sabine Musterfrau',
            authorRole: UserRole::REQUESTER,
            body: "[E-Mail-Antwort von externem Dritten: alex@partner.example]\n\nHier ist die Seriennummer...",
            isInternal: false,
            createdAt: $this->fixedTime,
            isEmail: true,
            emailId: 101,
        );

        // View-Berechnung simulieren (entspricht der Logik in views/tickets/show.php)
        $commentEmail = $inboundThirdPartyEmail;
        $reqEmail = strtolower(trim((string) ($ticket->requesterEmail ?? '')));
        $sndEmail = strtolower(trim($commentEmail->senderEmail));
        $isExternalSender = false;
        $authorDisplayName = $comment->authorName;
        $authorRoleBadge = $comment->authorRole->label();

        if ($comment->isEmail && $commentEmail !== null && $commentEmail->direction->isInbound()) {
            if ($commentEmail->recipientType->isThirdParty() || ($reqEmail !== '' && $sndEmail !== $reqEmail)) {
                $isExternalSender = true;
                $authorDisplayName = (!empty($commentEmail->senderName) && trim($commentEmail->senderName) !== '')
                    ? trim($commentEmail->senderName)
                    : $commentEmail->senderEmail;
                $authorRoleBadge = 'Extern';
            }
        }

        $this->assertTrue($isExternalSender, 'Email sender deviating from requester must be identified as external');
        $this->assertSame('Alex Schmidt', $authorDisplayName, 'Sender name must be used instead of requester name');
        $this->assertSame('Extern', $authorRoleBadge, 'Badge must be Extern instead of Melder');

        // Falls kein senderName gesetzt ist: Fallback auf senderEmail
        $inboundNoNameEmail = new TicketEmail(
            id: 102,
            ticketId: 99,
            commentId: 202,
            direction: EmailDirection::INBOUND,
            recipientType: EmailRecipientType::THIRD_PARTY,
            senderEmail: 'kontakt@hersteller.de',
            senderName: null,
            recipientEmail: 'support@serviceanker.local',
            recipientName: null,
            ccEmails: null,
            subject: 'Re: [SRQ-2026-00002] Rückfrage',
            bodyText: 'Auftrag erhalten.',
            bodyHtml: null,
            messageId: '<inbound-noname-102@hersteller.de>',
            inReplyTo: null,
            referencesHeader: null,
            mailAccountId: 1,
            serviceCenterId: 1,
            createdByUserId: null,
            createdAt: $this->fixedTime,
        );

        $authorDisplayNameFallback = (!empty($inboundNoNameEmail->senderName) && trim($inboundNoNameEmail->senderName) !== '')
            ? trim($inboundNoNameEmail->senderName)
            : $inboundNoNameEmail->senderEmail;
        $this->assertSame('kontakt@hersteller.de', $authorDisplayNameFallback, 'Fallback to senderEmail if senderName is empty');

        // Wenn Melder selbst antwortet: Name des Melders und Badge 'Melder' bleiben erhalten
        $inboundRequesterEmail = new TicketEmail(
            id: 103,
            ticketId: 99,
            commentId: 203,
            direction: EmailDirection::INBOUND,
            recipientType: EmailRecipientType::REQUESTER,
            senderEmail: 'sabine@firma.de',
            senderName: 'Sabine Musterfrau',
            recipientEmail: 'support@serviceanker.local',
            recipientName: null,
            ccEmails: null,
            subject: 'Re: [SRQ-2026-00002] Rückfrage',
            bodyText: 'Danke für die Information.',
            bodyHtml: null,
            messageId: '<inbound-req-103@firma.de>',
            inReplyTo: null,
            referencesHeader: null,
            mailAccountId: 1,
            serviceCenterId: 1,
            createdByUserId: null,
            createdAt: $this->fixedTime,
        );

        $commentRequester = new TicketComment(
            id: 203,
            ticketId: 99,
            authorId: 4,
            authorName: 'Sabine Musterfrau',
            authorRole: UserRole::REQUESTER,
            body: "[E-Mail-Antwort von Melder: sabine@firma.de]\n\nDanke für die Information.",
            isInternal: false,
            createdAt: $this->fixedTime,
            isEmail: true,
            emailId: 103,
        );

        $sndEmailReq = strtolower(trim($inboundRequesterEmail->senderEmail));
        $isExternalReq = false;
        $authorDisplayNameReq = $commentRequester->authorName;
        $authorRoleBadgeReq = $commentRequester->authorRole->label();
        if ($inboundRequesterEmail->recipientType->isThirdParty() || ($reqEmail !== '' && $sndEmailReq !== $reqEmail)) {
            $isExternalReq = true;
            $authorDisplayNameReq = (!empty($inboundRequesterEmail->senderName) && trim($inboundRequesterEmail->senderName) !== '')
                ? trim($inboundRequesterEmail->senderName)
                : $inboundRequesterEmail->senderEmail;
            $authorRoleBadgeReq = 'Extern';
        }

        $this->assertFalse($isExternalReq, 'Email from requester must not be flagged as external');
        $this->assertSame('Sabine Musterfrau', $authorDisplayNameReq, 'Requester name is retained');
        $this->assertSame('Melder', $authorRoleBadgeReq, 'Badge remains Melder');
    }

    public function testReplyToInboundEmailThreadingAndCommentPrefix(): void
    {
        $pdo = $this->createMockPdo();
        $ticket = $this->createSampleTicket(10, serviceCenterId: 1, status: TicketStatus::IN_PROGRESS);
        $ticketRepo = $this->createMockTicketRepository([$ticket]);
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $slaRepo = new TicketEmailMockSlaRepository($pdo);
        $smtpQueue = new SmtpQueueService($slaRepo, $this->clock);
        $stateMachine = new TicketStateMachine();
        $userRepo = $this->createMockUserRepository();
        $profileRepo = $this->createMockMailCenterProfileRepository();
        $accountRepo = $this->createMockMailAccountRepository();

        $inboundEmail = new TicketEmail(
            id: 55,
            ticketId: 10,
            commentId: 1,
            direction: EmailDirection::INBOUND,
            recipientType: EmailRecipientType::REQUESTER,
            senderEmail: 'melder@kunde.de',
            senderName: 'Max Melder',
            recipientEmail: 'support@serviceanker.local',
            recipientName: null,
            ccEmails: null,
            subject: '[INC-2026-00010] Drucker defekt',
            bodyText: 'Der Drucker im 2. OG reagiert nicht.',
            bodyHtml: null,
            messageId: '<cust-inbound-55@kunde.de>',
            inReplyTo: null,
            referencesHeader: null,
            mailAccountId: 1,
            serviceCenterId: 1,
            createdByUserId: null,
            createdAt: $this->fixedTime,
        );
        $ticketEmailRepo->insert($inboundEmail);

        $service = new TicketEmailService(
            pdo: $pdo,
            ticketRepository: $ticketRepo,
            ticketEmailRepository: $ticketEmailRepo,
            auditLogRepository: $auditRepo,
            smtpQueueService: $smtpQueue,
            ticketStateMachine: $stateMachine,
            clock: $this->clock,
            mailCenterProfileRepository: $profileRepo,
            mailAccountRepository: $accountRepo,
            userRepository: $userRepo,
        );

        $dto = new SendTicketEmailDto(
            ticketId:         10,
            authorId:         2,
            authorRole:       UserRole::AGENT,
            recipientType:    EmailRecipientType::REQUESTER,
            recipientEmail:   'melder@kunde.de',
            recipientName:    'Max Melder',
            ccEmails:         null,
            subject:          'Re: [INC-2026-00010] Drucker defekt',
            body:             'Wir haben den Druckerserver neu gestartet.',
            transitionStatus: TicketStatus::PENDING_CUSTOMER,
            attachment:       null,
            ipAddress:        '127.0.0.1',
            userAgent:        'CLI/Test',
            replyToEmailId:   55,
            actionType:       'reply',
        );

        $outbound = $service->sendEmail($dto);

        $this->assertSame('<cust-inbound-55@kunde.de>', $outbound->inReplyTo, 'In-Reply-To points to inbound email');
        $this->assertTrue(str_contains($outbound->referencesHeader ?? '', '<cust-inbound-55@kunde.de>'), 'References header includes inbound messageId');

        $comments = $ticketRepo->findCommentsByTicketId(10, true);
        $this->assertSame(1, count($comments), 'Ticket comment created');
        $this->assertTrue(str_starts_with($comments[0]->body, '[E-Mail-Antwort an '), 'Comment body has reply prefix');

        $this->assertSame(1, count($auditRepo->logs), 'Audit log entry created');
        $this->assertSame(55, $auditRepo->logs[0]->newValues['reply_to_email_id'], 'Audit log has reply_to_email_id');
        $this->assertSame('reply', $auditRepo->logs[0]->newValues['action_type'], 'Audit log has action_type reply');

        $this->assertSame(1, count($slaRepo->queued), 'Mail queued');
        $this->assertSame('<cust-inbound-55@kunde.de>', $slaRepo->queued[0]->inReplyToHeader, 'Queue has correct inReplyToHeader');
    }

    public function testForwardInboundEmailThreadingAndCommentPrefix(): void
    {
        $pdo = $this->createMockPdo();
        $ticket = $this->createSampleTicket(10, serviceCenterId: 1, status: TicketStatus::IN_PROGRESS);
        $ticketRepo = $this->createMockTicketRepository([$ticket]);
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $auditRepo = $this->createMockAuditLogRepository();
        $slaRepo = new TicketEmailMockSlaRepository($pdo);
        $smtpQueue = new SmtpQueueService($slaRepo, $this->clock);
        $stateMachine = new TicketStateMachine();
        $userRepo = $this->createMockUserRepository();
        $profileRepo = $this->createMockMailCenterProfileRepository();
        $accountRepo = $this->createMockMailAccountRepository();

        $inboundEmail = new TicketEmail(
            id: 60,
            ticketId: 10,
            commentId: 1,
            direction: EmailDirection::INBOUND,
            recipientType: EmailRecipientType::REQUESTER,
            senderEmail: 'melder@kunde.de',
            senderName: 'Max Melder',
            recipientEmail: 'support@serviceanker.local',
            recipientName: null,
            ccEmails: null,
            subject: '[INC-2026-00010] Drucker defekt',
            bodyText: 'Fehlercode 50.4 am HP Drucker.',
            bodyHtml: null,
            messageId: '<cust-inbound-60@kunde.de>',
            inReplyTo: null,
            referencesHeader: null,
            mailAccountId: 1,
            serviceCenterId: 1,
            createdByUserId: null,
            createdAt: $this->fixedTime,
        );
        $ticketEmailRepo->insert($inboundEmail);

        $service = new TicketEmailService(
            pdo: $pdo,
            ticketRepository: $ticketRepo,
            ticketEmailRepository: $ticketEmailRepo,
            auditLogRepository: $auditRepo,
            smtpQueueService: $smtpQueue,
            ticketStateMachine: $stateMachine,
            clock: $this->clock,
            mailCenterProfileRepository: $profileRepo,
            mailAccountRepository: $accountRepo,
            userRepository: $userRepo,
        );

        $dto = new SendTicketEmailDto(
            ticketId:         10,
            authorId:         2,
            authorRole:       UserRole::AGENT,
            recipientType:    EmailRecipientType::THIRD_PARTY,
            recipientEmail:   'support@hp-partner.de',
            recipientName:    'HP Service Center',
            ccEmails:         null,
            subject:          'WG: [INC-2026-00010] Drucker defekt',
            body:             'Bitte um Prüfung und Technikerentsendung.',
            transitionStatus: TicketStatus::PENDING_VENDOR,
            attachment:       null,
            ipAddress:        '127.0.0.1',
            userAgent:        'CLI/Test',
            replyToEmailId:   60,
            actionType:       'forward',
        );

        $outbound = $service->sendEmail($dto);

        $this->assertSame('<cust-inbound-60@kunde.de>', $outbound->inReplyTo, 'In-Reply-To references forwarded email');
        $comments = $ticketRepo->findCommentsByTicketId(10, true);
        $this->assertTrue(str_starts_with($comments[0]->body, '[E-Mail-Weiterleitung an '), 'Comment body has forward prefix');
        $this->assertSame('forward', $auditRepo->logs[0]->newValues['action_type'], 'Audit log has action_type forward');
    }

    public function testImapIngestCreatesInitialTicketEmail(): void
    {
        $pdo = $this->createMockPdo();
        $ticketRepo = $this->createMockTicketRepository();
        $ticketEmailRepo = $this->createMockTicketEmailRepository();
        $slaRepo = $this->createMockSlaRepository();
        $userRepo = $this->createMockUserRepository();
        $ticketService = $this->createMockTicketService($ticketRepo);

        $ingest = new ImapIngestService(
            ticketService: $ticketService,
            ticketRepository: $ticketRepo,
            slaRepository: $slaRepo,
            userRepository: $userRepo,
            clock: $this->clock,
            ticketEmailRepository: $ticketEmailRepo,
        );

        $newEmail = new InboundEmailDto(
            messageId: '<brand-new-999@kunde.de>',
            inReplyTo: null,
            references: null,
            fromEmail: 'neukunde@firma.de',
            fromName: 'Neu Kunde',
            subject: 'Neuer Incident: Netzwerk ausgefallen',
            bodyText: 'Im 3. Stock funktioniert kein LAN mehr.',
        );

        $res = $ingest->processInboundEmail($newEmail);
        $this->assertSame('ticket_created', $res['action'], 'Ticket created from inbound email');

        $initialEmail = $ticketEmailRepo->findInitialInboundByTicketId($res['ticketId']);
        $this->assertTrue($initialEmail !== null, 'Initial inbound email persisted in ticket_emails');
        $this->assertSame('<brand-new-999@kunde.de>', $initialEmail->messageId, 'Message-ID matches');
        $this->assertSame(null, $initialEmail->commentId, 'Initial email has commentId null');
        $this->assertSame(EmailDirection::INBOUND, $initialEmail->direction, 'Direction is inbound');
        $this->assertSame('neukunde@firma.de', $initialEmail->senderEmail, 'Sender email recorded');
    }

    // =========================================================================
    // Hilfsmethoden & Test-Doubles
    // =========================================================================

    private function createMockEventDispatcher(array &$dispatchedEvents): EventDispatcher
    {
        $dispatcher = new EventDispatcher();
        $record = function (object $event) use (&$dispatchedEvents): void {
            $dispatchedEvents[] = $event;
        };
        $dispatcher->listen(TicketEmailSentEvent::class, $record);
        $dispatcher->listen(TicketEmailReceivedEvent::class, $record);
        $dispatcher->listen(\App\Events\TicketStatusChangedEvent::class, $record);
        return $dispatcher;
    }

    private function createSampleTicket(
        int $id = 10,
        string $ticketNumber = 'INC-2026-00010',
        TicketStatus $status = TicketStatus::IN_PROGRESS,
        int $serviceCenterId = 1,
        string $requesterEmail = 'requester@firma.de'
    ): Ticket {
        return new Ticket(
            id:                  $id,
            ticketNumber:        $ticketNumber,
            type:                TicketType::INCIDENT,
            catalogItemId:       null,
            catalogItemName:     null,
            requesterId:         1,
            requesterName:       'Max Melder',
            requesterDepartment: 'IT',
            assignedAgentId:     2,
            assignedAgentName:   'Agent Smith',
            masterTicketId:      null,
            title:               'Problem mit Rechner',
            description:         'Rechner startet nicht mehr.',
            category:            'Hardware',
            status:              $status,
            impact:              Impact::MEDIUM,
            urgency:             Urgency::MEDIUM,
            priority:            Priority::P3_MEDIUM,
            customFields:        null,
            resolutionSummary:   null,
            version:             1,
            resolvedAt:          null,
            closedAt:            null,
            createdAt:           $this->fixedTime,
            updatedAt:           $this->fixedTime,
            slaProfileId:        1,
            slaProfileName:      'Standard 8x5',
            firstResponseDueAt:  null,
            firstRespondedAt:    null,
            resolutionDueAt:     null,
            slaPausedSeconds:    0,
            slaWarningSentAt:    null,
            slaBreachedAt:       null,
            externalMessageId:   null,
            serviceCenterId:     $serviceCenterId,
            serviceCenterName:   $serviceCenterId === 2 ? 'Personalwesen & HR' : 'IT Operations',
            externalAlarmId:     null,
            requesterEmail:      $requesterEmail,
        );
    }

    private function createMockPdo(): PDO
    {
        return new class extends PDO {
            public function __construct() {}
            public function beginTransaction(): bool { return true; }
            public function commit(): bool { return true; }
            public function rollBack(): bool { return true; }
            public function inTransaction(): bool { return false; }
            public function lastInsertId(?string $name = null): string|false { return '1'; }
            public function prepare(string $query, array $options = []): \PDOStatement|false {
                return new class extends \PDOStatement {
                    public function execute(?array $params = null): bool { return true; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                    public function fetchColumn(int $column = 0): mixed { return false; }
                };
            }
        };
    }

    private function createMockTicketRepository(array $initialTickets = []): TicketRepository
    {
        $pdo = $this->createMockPdo();
        return new class($pdo, $initialTickets) extends TicketRepository {
            /** @var array<int, Ticket> */
            public array $tickets = [];
            /** @var array<int, list<TicketComment>> */
            public array $comments = [];
            public int $commentSeq = 0;
            public int $ticketSeq = 0;

            public function insertTicket(
                string $ticketNumber, TicketType $type, ?int $catalogItemId, int $requesterId,
                ?int $assignedAgentId, string $title, string $description, string $category,
                TicketStatus $status, Impact $impact, Urgency $urgency, Priority $priority,
                ?array $customFields, DateTimeImmutable $nowUtc, ?int $serviceCenterId = null,
                ?int $catalogTemplateId = null, ?string $changeType = null, ?int $changeRiskLevel = null
            ): int {
                $this->ticketSeq++;
                $this->tickets[$this->ticketSeq] = new Ticket(
                    id: $this->ticketSeq, ticketNumber: $ticketNumber, type: $type,
                    catalogItemId: $catalogItemId, catalogItemName: null, requesterId: $requesterId,
                    requesterName: 'Max Melder', requesterDepartment: 'IT', assignedAgentId: $assignedAgentId,
                    assignedAgentName: null, masterTicketId: null, title: $title, description: $description,
                    category: $category, status: $status, impact: $impact, urgency: $urgency,
                    priority: $priority, customFields: $customFields, resolutionSummary: null,
                    version: 1, resolvedAt: null, closedAt: null, createdAt: $nowUtc, updatedAt: $nowUtc,
                    slaProfileId: 1, slaProfileName: 'Standard', firstResponseDueAt: null,
                    firstRespondedAt: null, resolutionDueAt: null, slaPausedSeconds: 0,
                    slaWarningSentAt: null, slaBreachedAt: null, externalMessageId: null,
                    serviceCenterId: $serviceCenterId ?? 1, serviceCenterName: 'IT Operations',
                    externalAlarmId: null, requesterEmail: 'neukunde@firma.de'
                );
                return $this->ticketSeq;
            }

            public function updateTicketNumber(int $ticketId, string $ticketNumber): void {
                if (isset($this->tickets[$ticketId])) {
                    $t = $this->tickets[$ticketId];
                    $this->tickets[$ticketId] = new Ticket(
                        id: $t->id, ticketNumber: $ticketNumber, type: $t->type,
                        catalogItemId: $t->catalogItemId, catalogItemName: $t->catalogItemName,
                        requesterId: $t->requesterId, requesterName: $t->requesterName,
                        requesterDepartment: $t->requesterDepartment, assignedAgentId: $t->assignedAgentId,
                        assignedAgentName: $t->assignedAgentName, masterTicketId: $t->masterTicketId,
                        title: $t->title, description: $t->description, category: $t->category,
                        status: $t->status, impact: $t->impact, urgency: $t->urgency,
                        priority: $t->priority, customFields: $t->customFields,
                        resolutionSummary: $t->resolutionSummary, version: $t->version,
                        resolvedAt: $t->resolvedAt, closedAt: $t->closedAt,
                        createdAt: $t->createdAt, updatedAt: $t->updatedAt,
                        slaProfileId: $t->slaProfileId, slaProfileName: $t->slaProfileName,
                        firstResponseDueAt: $t->firstResponseDueAt, firstRespondedAt: $t->firstRespondedAt,
                        resolutionDueAt: $t->resolutionDueAt, slaPausedSeconds: $t->slaPausedSeconds,
                        slaWarningSentAt: $t->slaWarningSentAt, slaBreachedAt: $t->slaBreachedAt,
                        externalMessageId: $t->externalMessageId, serviceCenterId: $t->serviceCenterId,
                        serviceCenterName: $t->serviceCenterName, externalAlarmId: $t->externalAlarmId,
                        requesterEmail: $t->requesterEmail
                    );
                }
            }

            public function updateExternalMessageId(int $ticketId, string $externalMessageId): void {
                if (isset($this->tickets[$ticketId])) {
                    $t = $this->tickets[$ticketId];
                    $this->tickets[$ticketId] = new Ticket(
                        id: $t->id, ticketNumber: $t->ticketNumber, type: $t->type,
                        catalogItemId: $t->catalogItemId, catalogItemName: $t->catalogItemName,
                        requesterId: $t->requesterId, requesterName: $t->requesterName,
                        requesterDepartment: $t->requesterDepartment, assignedAgentId: $t->assignedAgentId,
                        assignedAgentName: $t->assignedAgentName, masterTicketId: $t->masterTicketId,
                        title: $t->title, description: $t->description, category: $t->category,
                        status: $t->status, impact: $t->impact, urgency: $t->urgency,
                        priority: $t->priority, customFields: $t->customFields,
                        resolutionSummary: $t->resolutionSummary, version: $t->version,
                        resolvedAt: $t->resolvedAt, closedAt: $t->closedAt,
                        createdAt: $t->createdAt, updatedAt: $t->updatedAt,
                        slaProfileId: $t->slaProfileId, slaProfileName: $t->slaProfileName,
                        firstResponseDueAt: $t->firstResponseDueAt, firstRespondedAt: $t->firstRespondedAt,
                        resolutionDueAt: $t->resolutionDueAt, slaPausedSeconds: $t->slaPausedSeconds,
                        slaWarningSentAt: $t->slaWarningSentAt, slaBreachedAt: $t->slaBreachedAt,
                        externalMessageId: $externalMessageId, serviceCenterId: $t->serviceCenterId,
                        serviceCenterName: $t->serviceCenterName, externalAlarmId: $t->externalAlarmId,
                        requesterEmail: $t->requesterEmail
                    );
                }
            }

            public function __construct(PDO $pdo, array $tickets) {
                parent::__construct($pdo);
                foreach ($tickets as $t) {
                    $this->tickets[$t->id] = $t;
                }
            }

            public function findById(int $id): ?Ticket { return $this->tickets[$id] ?? null; }
            public function findByTicketNumber(string $num): ?Ticket {
                foreach ($this->tickets as $t) {
                    if ($t->ticketNumber === $num) return $t;
                }
                return null;
            }

            public function updateStatusWithOptimisticLock(
                int $ticketId,
                TicketStatus $newStatus,
                ?string $resolutionSummary,
                ?DateTimeImmutable $resolvedAtUtc,
                ?DateTimeImmutable $closedAtUtc,
                int $expectedVersion,
                DateTimeImmutable $nowUtc
            ): bool {
                if (!isset($this->tickets[$ticketId])) return false;
                $t = $this->tickets[$ticketId];
                $this->tickets[$ticketId] = new Ticket(
                    id:                  $t->id,
                    ticketNumber:        $t->ticketNumber,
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
                    status:              $newStatus,
                    impact:              $t->impact,
                    urgency:             $t->urgency,
                    priority:            $t->priority,
                    customFields:        $t->customFields,
                    resolutionSummary:   $resolutionSummary ?? $t->resolutionSummary,
                    version:             $t->version + 1,
                    resolvedAt:          $resolvedAtUtc ?? $t->resolvedAt,
                    closedAt:            $closedAtUtc ?? $t->closedAt,
                    createdAt:           $t->createdAt,
                    updatedAt:           $nowUtc,
                    slaProfileId:        $t->slaProfileId,
                    slaProfileName:      $t->slaProfileName,
                    firstResponseDueAt:  $t->firstResponseDueAt,
                    firstRespondedAt:    $t->firstRespondedAt,
                    resolutionDueAt:     $t->resolutionDueAt,
                    slaPausedSeconds:    $t->slaPausedSeconds,
                    slaWarningSentAt:    $t->slaWarningSentAt,
                    slaBreachedAt:       $t->slaBreachedAt,
                    externalMessageId:   $t->externalMessageId,
                    serviceCenterId:     $t->serviceCenterId,
                    serviceCenterName:   $t->serviceCenterName,
                    externalAlarmId:     $t->externalAlarmId,
                    requesterEmail:      $t->requesterEmail,
                );
                return true;
            }

            public function insertComment(int $ticketId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $nowUtc): int {
                $this->commentSeq++;
                $this->comments[$ticketId][] = new TicketComment(
                    id: $this->commentSeq, ticketId: $ticketId, authorId: $authorId,
                    authorName: 'Agent', authorRole: UserRole::AGENT, body: $body, isInternal: $isInternal,
                    createdAt: $nowUtc, isEmail: false, emailId: null
                );
                return $this->commentSeq;
            }

            public function updateCommentEmailId(int $commentId, int $emailId): void {
                foreach ($this->comments as $tId => &$list) {
                    foreach ($list as &$c) {
                        if ($c->id === $commentId) {
                            $c = new TicketComment(
                                id: $c->id, ticketId: $c->ticketId, authorId: $c->authorId,
                                authorName: $c->authorName, authorRole: $c->authorRole, body: $c->body,
                                isInternal: $c->isInternal, createdAt: $c->createdAt, isEmail: true, emailId: $emailId
                            );
                        }
                    }
                }
            }

            public function findCommentsByTicketId(int $ticketId, bool $includeInternal): array {
                return $this->comments[$ticketId] ?? [];
            }
        };
    }

    private function createMockTicketEmailRepository(): TicketEmailRepository
    {
        $pdo = $this->createMockPdo();
        return new class($pdo) extends TicketEmailRepository {
            public array $emails = [];
            public int $seq = 0;

            public function insert(TicketEmail $email): int {
                $this->seq++;
                $new = new TicketEmail(
                    id: $this->seq, ticketId: $email->ticketId, commentId: $email->commentId,
                    direction: $email->direction, recipientType: $email->recipientType,
                    senderEmail: $email->senderEmail, senderName: $email->senderName,
                    recipientEmail: $email->recipientEmail, recipientName: $email->recipientName,
                    ccEmails: $email->ccEmails, subject: $email->subject, bodyText: $email->bodyText,
                    bodyHtml: $email->bodyHtml, messageId: $email->messageId, inReplyTo: $email->inReplyTo,
                    referencesHeader: $email->referencesHeader, mailAccountId: $email->mailAccountId,
                    serviceCenterId: $email->serviceCenterId, createdByUserId: $email->createdByUserId,
                    createdAt: $email->createdAt
                );
                $this->emails[$this->seq] = $new;
                return $this->seq;
            }

            public function findById(int $id): ?TicketEmail { return $this->emails[$id] ?? null; }
            public function findByMessageId(string $messageId): ?TicketEmail {
                foreach ($this->emails as $e) {
                    if ($e->messageId === $messageId) return $e;
                }
                return null;
            }
            public function findLatestOutboundByTicketId(int $ticketId): ?TicketEmail {
                $latest = null;
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::OUTBOUND) {
                        $latest = $e;
                    }
                }
                return $latest;
            }
            public function findLatestInboundByTicketId(int $ticketId): ?TicketEmail {
                $latest = null;
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::INBOUND) {
                        $latest = $e;
                    }
                }
                return $latest;
            }
            public function findInitialInboundByTicketId(int $ticketId): ?TicketEmail {
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::INBOUND && $e->commentId === null) {
                        return $e;
                    }
                }
                return null;
            }
            public function updateCommentId(int $emailId, int $commentId): void {
                if (isset($this->emails[$emailId])) {
                    $old = $this->emails[$emailId];
                    $this->emails[$emailId] = new TicketEmail(
                        id: $old->id, ticketId: $old->ticketId, commentId: $commentId,
                        direction: $old->direction, recipientType: $old->recipientType,
                        senderEmail: $old->senderEmail, senderName: $old->senderName,
                        recipientEmail: $old->recipientEmail, recipientName: $old->recipientName,
                        ccEmails: $old->ccEmails, subject: $old->subject, bodyText: $old->bodyText,
                        bodyHtml: $old->bodyHtml, messageId: $old->messageId, inReplyTo: $old->inReplyTo,
                        referencesHeader: $old->referencesHeader, mailAccountId: $old->mailAccountId,
                        serviceCenterId: $old->serviceCenterId, createdByUserId: $old->createdByUserId,
                        createdAt: $old->createdAt
                    );
                }
            }
            public function findThreadByTicketId(int $ticketId): array {
                $res = [];
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId) $res[] = $e;
                }
                return $res;
            }
            public function findOutboundRecipientEmailsByTicketId(int $ticketId): array {
                $addrs = [];
                foreach ($this->emails as $e) {
                    if ($e->ticketId === $ticketId && $e->direction === EmailDirection::OUTBOUND) {
                        $primary = strtolower(trim($e->recipientEmail));
                        if ($primary !== '') {
                            $addrs[$primary] = true;
                        }
                        if ($e->ccEmails !== null && trim($e->ccEmails) !== '') {
                            foreach (preg_split('/[,;]+/', $e->ccEmails) ?: [] as $cc) {
                                $clean = strtolower(trim($cc));
                                if ($clean !== '') {
                                    $addrs[$clean] = true;
                                }
                            }
                        }
                    }
                }
                return array_keys($addrs);
            }
        };
    }

    private function createMockAuditLogRepository(): TicketEmailMockAuditLogRepository
    {
        $pdo = $this->createMockPdo();
        return new TicketEmailMockAuditLogRepository($pdo);
    }

    private function createMockSlaRepository(): TicketEmailMockSlaRepository
    {
        $pdo = $this->createMockPdo();
        return new TicketEmailMockSlaRepository($pdo);
    }

    private function createMockSmtpQueueService(?SlaRepository $slaRepo = null): SmtpQueueService
    {
        $slaRepo ??= $this->createMockSlaRepository();
        return new SmtpQueueService($slaRepo, $this->clock);
    }

    private function createMockUserRepository(string $email = 'requester@firma.de'): UserRepository
    {
        $pdo = $this->createMockPdo();
        return new class($pdo, $this->fixedTime, $email) extends UserRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $fixedTime, private string $email) { parent::__construct($pdo); }
            public function findByIdentifier(string $id): ?User {
                return $this->findById(1);
            }
            public function findById(int $id): ?User {
                return new User(
                    id:                  $id,
                    roleId:              1,
                    role:                UserRole::REQUESTER,
                    roleName:            'Melder',
                    username:            'melder',
                    email:               $this->email,
                    passwordHash:        '',
                    firstName:           'Max',
                    lastName:            'Melder',
                    department:          'IT',
                    phone:               null,
                    isActive:            true,
                    isAnonymized:        false,
                    anonymizedAt:        null,
                    failedLoginAttempts: 0,
                    lockedUntil:         null,
                    lastLoginAt:         null,
                    createdAt:           $this->fixedTime,
                    updatedAt:           $this->fixedTime,
                    authSource:          'local',
                    mustChangePassword:  false,
                );
            }
            public function findAll(): array { return []; }
        };
    }

    private function createMockMailCenterProfileRepository(): MailCenterProfileRepository
    {
        $pdo = $this->createMockPdo();
        return new class($pdo, $this->fixedTime) extends MailCenterProfileRepository {
            public function __construct(PDO $pdo, private DateTimeImmutable $fixedTime) { parent::__construct($pdo); }
            public function findByServiceCenterId(int $serviceCenterId): ?MailCenterProfile {
                return new MailCenterProfile(
                    id: 1, serviceCenterId: $serviceCenterId, inboundAccountId: 1, outboundAccountId: 1,
                    senderDisplayName: 'IT-Helpdesk Zentrum', emailSignatureHtml: null,
                    emailSignatureText: 'Mit freundlichen Grüßen', autoReplyEnabled: false,
                    autoReplySubjectTemplate: null, autoReplyBodyTemplate: null,
                    createdAt: $this->fixedTime, updatedAt: $this->fixedTime, serviceCenterName: 'IT Operations'
                );
            }
        };
    }

    public function createSampleMailAccount(
        int $id,
        string $name,
        string $email,
        int $serviceCenterId = 1,
        bool $outboundEnabled = true,
        bool $isDefaultOutbound = false,
    ): MailAccount {
        return new MailAccount(
            id:                     $id,
            name:                   $name,
            emailAddress:           $email,
            fromName:               $name,
            providerType:           \App\Enums\MailProviderType::IMAP_SMTP,
            targetServiceCenterId:  $serviceCenterId,
            defaultCategory:        'E-Mail & Kommunikation',
            tenantId:               null,
            clientId:               null,
            clientSecretEncrypted:  null,
            graphMailboxUpn:        null,
            graphFolder:            'Inbox',
            graphPostAction:        \App\Enums\MailPostProcessAction::MARK_READ,
            graphArchiveFolder:     null,
            cachedAccessTokenEncrypted: null,
            tokenExpiresAt:         null,
            imapHost:               '127.0.0.1',
            imapPort:               993,
            imapEncryption:         'ssl',
            imapUsername:           $email,
            imapPasswordEncrypted:  null,
            smtpHost:               '127.0.0.1',
            smtpPort:               587,
            smtpEncryption:         'tls',
            smtpUsername:           $email,
            smtpPasswordEncrypted:  null,
            isIngestEnabled:        true,
            isOutboundEnabled:      $outboundEnabled,
            isDefaultOutbound:      $isDefaultOutbound,
            importAttachments:      true,
            lastPolledAt:           null,
            lastPollStatus:         null,
            lastPollMessage:        null,
            createdAt:              $this->fixedTime,
            updatedAt:              $this->fixedTime,
        );
    }

    private function createMockMailAccountRepository(): MailAccountRepository
    {
        $pdo = $this->createMockPdo();
        $self = $this;
        return new class($pdo, $self) extends MailAccountRepository {
            public function __construct(PDO $pdo, private TicketEmailCommunicationTest $testInstance) { parent::__construct($pdo); }
            public function findById(int $id): ?MailAccount {
                return $this->testInstance->createSampleMailAccount(1, 'IT ServiceDesk', 'it-support@unternehmen.de', 1, true, true);
            }
            public function findOutboundAccountForServiceCenter(int $id): ?MailAccount { return $this->findById(1); }
            public function findDefaultOutboundAccount(): ?MailAccount { return $this->findById(1); }
            public function getAllConfiguredEmailAddresses(): array { return ['it-support@unternehmen.de']; }
        };
    }

    private function createMockTicketService(
        TicketRepository $ticketRepo,
        ?UserRepository $userRepo = null,
        ?AuditLogRepository $auditRepo = null,
        ?SlaRepository $slaRepo = null,
        ?EventDispatcher $dispatcher = null,
        ?PDO $pdo = null
    ): TicketService {
        $pdo ??= $this->createMockPdo();
        $userRepo ??= $this->createMockUserRepository();
        $slaRepo ??= $this->createMockSlaRepository();
        $auditRepo ??= $this->createMockAuditLogRepository();
        $dispatcher ??= new EventDispatcher();

        $stateMachine      = new TicketStateMachine();
        $slaCalculator     = (new ReflectionClass(\App\Services\SlaCalculatorService::class))->newInstanceWithoutConstructor();
        $catalogValidator  = new \App\Services\ServiceCatalogValidator();
        $priorityMatrix    = (new ReflectionClass(\App\Services\PriorityMatrixService::class))->newInstanceWithoutConstructor();
        $attachmentService = (new ReflectionClass(AttachmentService::class))->newInstanceWithoutConstructor();

        return new TicketService(
            pdo:                     $pdo,
            ticketRepository:        $ticketRepo,
            userRepository:          $userRepo,
            slaRepository:           $slaRepo,
            stateMachine:            $stateMachine,
            catalogValidator:        $catalogValidator,
            priorityMatrix:          $priorityMatrix,
            slaCalculator:           $slaCalculator,
            attachmentService:       $attachmentService,
            auditLogger:             new \App\Services\AuditLoggerService($auditRepo, $this->clock),
            eventDispatcher:         $dispatcher,
            clock:                   $this->clock,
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
            $expStr = is_scalar($expected) ? (string) $expected : json_encode($expected);
            $actStr = is_scalar($actual) ? (string) $actual : json_encode($actual);
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: {$expStr}, Erhalten: {$actStr})");
        }
    }
}

class TicketEmailMockAuditLogRepository extends AuditLogRepository
{
    /** @var list<AuditLog> */
    public array $logs = [];

    public function insert(RecordAuditLogDto $dto, DateTimeImmutable $now): int
    {
        $this->logs[] = new AuditLog(
            id: count($this->logs) + 1,
            actorUserId: $dto->actorUserId,
            actorUsername: null,
            actorFullName: null,
            entityType: $dto->entityType,
            entityId: $dto->entityId,
            action: $dto->action,
            oldValues: $dto->oldValues,
            newValues: $dto->newValues,
            ipAddress: $dto->ipAddress,
            userAgent: $dto->userAgent,
            createdAt: $now
        );
        return count($this->logs);
    }
}

class TicketEmailMockSlaRepository extends SlaRepository
{
    /** @var list<EnqueueMailDto> */
    public array $queued = [];

    public function hasIngestedMessageId(string $msgId): bool
    {
        return false;
    }

    public function countRecentIngestsBySender(string $s, DateTimeImmutable $w): int
    {
        return 0;
    }

    public function insertIngestLog(
        string $messageId,
        ?string $inReplyTo,
        string $senderEmail,
        string $subject,
        ?int $ticketId,
        string $actionTaken,
        ?string $suppressionReason,
        DateTimeImmutable $processedAtUtc,
        ?int $mailAccountId = null,
        ?int $serviceCenterId = null,
        ?string $rawHeaders = null,
    ): int {
        return 1;
    }

    public function findTicketIdByMessageReference(string $ref): ?int
    {
        return null;
    }

    public function findActiveRoutingRules(): array
    {
        return [];
    }

    public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $now): int
    {
        $this->queued[] = $dto;
        return count($this->queued);
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new TicketEmailCommunicationTest())->runAll();
}
