<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SendTicketEmailDto;
use App\DTOs\SetTicketFollowUpDto;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\TicketEmailSentEvent;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\Ticket;
use App\Models\TicketEmail;
use App\Repositories\AuditLogRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketEmailRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für das Versenden ausgehender E-Mails direkt aus einem Ticket heraus (F-005 / F-013 / F-035).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Ermittelt mandantenbezogen die autorisierte Absenderadresse und Signatur des zuständigen Service-Centers.
 * - Verknüpft jede ausgehende E-Mail atomar mit einem Ticket-Kommentar, reiht den Versandauftrag in die
 *   asynchrone `mail_queue` ein und führt optional einen validierten Statuswechsel (z. B. `PENDING_CUSTOMER`) durch.
 */
final readonly class TicketEmailService
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
        private TicketRepository $ticketRepository,
        private TicketEmailRepository $ticketEmailRepository,
        private AuditLogRepository $auditLogRepository,
        private SmtpQueueService $smtpQueueService,
        private TicketStateMachine $ticketStateMachine,
        private ClockInterface $clock,
        private MailCenterProfileRepository $mailCenterProfileRepository,
        private MailAccountRepository $mailAccountRepository,
        private UserRepository $userRepository,
        private ?AttachmentService $attachmentService = null,
        private ?EventDispatcher $eventDispatcher = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?TicketFollowUpService $followUpService = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * Ermittelt die autorisierte Absenderadresse, den Anzeigenamen und die Signatur
     * für das Service-Center des angegebenen Tickets (F-002 / F-005 / F-013).
     *
     * @return array{email: string, name: ?string, accountId: ?int, signatureText: ?string, signatureHtml: ?string, serviceCenterName: string}
     */
    public function resolveSenderContext(Ticket $ticket): array
    {
        $centerId = $ticket->serviceCenterId;
        $centerName = $ticket->serviceCenterName ?? 'Service-Center';

        if ($centerId !== null) {
            // 1. Spezifisches Mail-Center-Profil prüfen (mail_center_profiles)
            $profile = $this->mailCenterProfileRepository->findByServiceCenterId($centerId);
            if ($profile !== null) {
                if ($profile->outboundAccountId !== null) {
                    $outAccount = $this->mailAccountRepository->findById($profile->outboundAccountId);
                    if ($outAccount !== null && $outAccount->isOutboundEnabled) {
                        return [
                            'email'              => $outAccount->emailAddress,
                            'name'               => $profile->senderDisplayName ?? $outAccount->fromName,
                            'accountId'          => $outAccount->id,
                            'signatureText'      => $profile->emailSignatureText,
                            'signatureHtml'      => $profile->emailSignatureHtml,
                            'serviceCenterName'  => $profile->serviceCenterName ?? $centerName,
                        ];
                    }
                }
            }

            // 2. Outbound-Konto für Service-Center (mail_accounts)
            $scAccount = $this->mailAccountRepository->findOutboundAccountForServiceCenter($centerId);
            if ($scAccount !== null && $scAccount->isOutboundEnabled) {
                return [
                    'email'              => $scAccount->emailAddress,
                    'name'               => $profile?->senderDisplayName ?? $scAccount->fromName,
                    'accountId'          => $scAccount->id,
                    'signatureText'      => $profile?->emailSignatureText,
                    'signatureHtml'      => $profile?->emailSignatureHtml,
                    'serviceCenterName'  => $scAccount->serviceCenterName ?? $centerName,
                ];
            }
        }

        // 3. Globaler Standard-Outbound-Account
        $defaultAccount = $this->mailAccountRepository->findDefaultOutboundAccount();
        if ($defaultAccount !== null && $defaultAccount->isOutboundEnabled) {
            return [
                'email'              => $defaultAccount->emailAddress,
                'name'               => $defaultAccount->fromName,
                'accountId'          => $defaultAccount->id,
                'signatureText'      => null,
                'signatureHtml'      => null,
                'serviceCenterName'  => $defaultAccount->serviceCenterName ?? $centerName,
            ];
        }

        // 4. Fallback auf .env-Konfiguration
        $envFrom = (string) Env::get('SMTP_FROM_ADDRESS', 'servicedesk@serviceanker.local');
        $envName = (string) Env::get('SMTP_FROM_NAME', 'ServiceAnker Support');

        return [
            'email'              => $envFrom,
            'name'               => $envName,
            'accountId'          => null,
            'signatureText'      => null,
            'signatureHtml'      => null,
            'serviceCenterName'  => $centerName,
        ];
    }

    /**
     * Versendet eine E-Mail aus einem Ticket an den Melder oder einen externen Dritten.
     * Führt Validierungen, die DB-Transaktion, Statuswechsel, Audit-Log und Enqueueing durch.
     */
    public function sendEmail(SendTicketEmailDto $dto): TicketEmail
    {
        // 1. RBAC-Prüfung
        if (!$dto->authorRole->isStaff()) {
            throw new AuthorizationException('Du besitzt keine Berechtigung zum Versenden von E-Mails aus Tickets.');
        }

        // 2. Eingabe-Validierungen
        $recipientEmail = trim($dto->recipientEmail);
        if ($recipientEmail === '' || filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Ungültige Empfänger-E-Mail-Adresse.');
        }

        $cleanSubject = trim($dto->subject);
        if ($cleanSubject === '') {
            throw new ValidationException('Der Betreff der E-Mail darf nicht leer sein.');
        }

        $cleanBody = trim($dto->body);
        if ($cleanBody === '') {
            throw new ValidationException('Der Nachrichtentext der E-Mail darf nicht leer sein.');
        }

        $cleanCc = null;
        if ($dto->ccEmails !== null && trim($dto->ccEmails) !== '') {
            $parts = array_map('trim', preg_split('/[,;]+/', $dto->ccEmails) ?: []);
            $validParts = [];
            foreach ($parts as $p) {
                if ($p === '') {
                    continue;
                }
                if (filter_var($p, FILTER_VALIDATE_EMAIL) === false) {
                    throw new ValidationException("Ungültige CC-E-Mail-Adresse: {$p}");
                }
                $validParts[] = $p;
            }
            if (!empty($validParts)) {
                $cleanCc = implode(', ', $validParts);
            }
        }

        // 3. Ticket laden & Vertraulichkeitssperre prüfen
        $ticket = $this->ticketRepository->findById($dto->ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket mit ID {$dto->ticketId} nicht gefunden.");
        }

        if ($this->serviceCenterRepository !== null && $ticket->serviceCenterId > 0) {
            $center = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
            if ($center !== null) {
                $authorUser = $this->userRepository->findById($dto->authorId);
                $hasGlobalView = $authorUser !== null
                    ? ($authorUser->isSystemAdmin()
                        || in_array('service_center.view_all', $this->userRepository->findPermissionSlugsByRoleId($authorUser->roleId), true))
                    : ($dto->authorRole === UserRole::ADMIN);
                if (!$hasGlobalView && !$this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $dto->authorId)) {
                    throw new AuthorizationException(
                        $center->isConfidential
                            ? 'Du besitzt keine Berechtigung zum Versenden von E-Mails für vertrauliche Service-Center-Tickets.'
                            : 'Du besitzt keine Bearbeiter-Zuweisung für das Service-Center dieses Tickets.'
                    );
                }
            }
        }

        // 4. Absenderadresse des Service-Centers ermitteln
        $senderContext = $this->resolveSenderContext($ticket);
        $senderEmail   = $senderContext['email'];
        $senderName    = $senderContext['name'];
        $mailAccountId = $senderContext['accountId'];

        // 5. Betreff mit Ticket-Tag versehen falls noch nicht vorhanden
        $tag = "[{$ticket->ticketNumber}]";
        $subjectWithTag = str_contains($cleanSubject, $tag) ? $cleanSubject : "{$tag} {$cleanSubject}";

        // 6. RFC-5322 Message-ID generieren: <ticket-{id}-{uuid}@{center-domain}>
        $senderDomain = substr(strrchr($senderEmail, '@') ?: '@serviceanker.local', 1);
        $messageId    = sprintf('<ticket-%d-%s@%s>', $ticket->id, bin2hex(random_bytes(8)), $senderDomain);

        // 7. Threading-Metadaten ermitteln (F-013 & F-022)
        $inReplyTo  = null;
        $references = null;

        if ($dto->replyToEmailId !== null) {
            $repliedEmail = $this->ticketEmailRepository->findById($dto->replyToEmailId);
            if ($repliedEmail !== null && $repliedEmail->ticketId === $ticket->id) {
                $inReplyTo  = $repliedEmail->messageId;
                $references = ($repliedEmail->referencesHeader !== null && trim($repliedEmail->referencesHeader) !== '')
                    ? trim($repliedEmail->referencesHeader) . ' ' . $repliedEmail->messageId
                    : $repliedEmail->messageId;
            }
        }

        if ($inReplyTo === null) {
            $latestInbound = $this->ticketEmailRepository->findLatestInboundByTicketId($ticket->id);
            if ($latestInbound !== null) {
                $inReplyTo  = $latestInbound->messageId;
                $references = ($latestInbound->referencesHeader !== null && trim($latestInbound->referencesHeader) !== '')
                    ? trim($latestInbound->referencesHeader) . ' ' . $latestInbound->messageId
                    : $latestInbound->messageId;
            } else {
                $latestOutbound = $this->ticketEmailRepository->findLatestOutboundByTicketId($ticket->id);
                $inReplyTo      = $latestOutbound?->messageId ?? $ticket->externalMessageId;
                $references     = $latestOutbound !== null
                    ? ($latestOutbound->referencesHeader ? $latestOutbound->referencesHeader . ' ' . $latestOutbound->messageId : $latestOutbound->messageId)
                    : $ticket->externalMessageId;
            }
        }

        $nowUtc = $this->clock->now()->setTimezone($this->utc);

        // Pflicht-Wiedervorlage bei E-Mail-Übergang in Warten-Status prüfen (F-122)
        $followUpSvc = $this->followUpService ?? new TicketFollowUpService(
            pdo:                     $this->pdo,
            ticketRepository:        $this->ticketRepository,
            userRepository:          $this->userRepository,
            auditLogger:             new AuditLoggerService($this->auditLogRepository, $this->clock),
            eventDispatcher:         $this->eventDispatcher,
            clock:                   $this->clock,
            serviceCenterRepository: $this->serviceCenterRepository,
        );
        if ($dto->transitionStatus !== null && $dto->transitionStatus->pausesSla()) {
            $followUpSvc->assertPendingFollowUpRequirement(
                ticket:         $ticket,
                targetStatus:   $dto->transitionStatus,
                inlineDueAtUtc: $dto->followUpDueAtUtc,
            );
        }

        // 8. Atomare Datenbank-Transaktion
        $this->pdo->beginTransaction();
        try {
            // a) Ticket-Kommentar erfassen (is_email = 1, is_internal = 0)
            $actionLabel = match ($dto->actionType) {
                'reply'   => 'E-Mail-Antwort an',
                'forward' => 'E-Mail-Weiterleitung an',
                default   => 'Ausgehende E-Mail an',
            };

            $commentBody = sprintf(
                "[%s %s%s]\n\n%s",
                $actionLabel,
                $dto->recipientName ? "{$dto->recipientName} <{$recipientEmail}>" : $recipientEmail,
                $cleanCc !== null ? " (CC: {$cleanCc})" : '',
                $cleanBody
            );

            $commentId = $this->ticketRepository->insertComment(
                ticketId:   $ticket->id,
                authorId:   $dto->authorId,
                body:       $commentBody,
                isInternal: false,
                nowUtc:     $nowUtc,
            );

            // b) ticket_emails-Datensatz einfügen
            $emailModel = new TicketEmail(
                id:                 0,
                ticketId:           $ticket->id,
                commentId:          $commentId,
                direction:          EmailDirection::OUTBOUND,
                recipientType:      $dto->recipientType,
                senderEmail:        $senderEmail,
                senderName:         $senderName,
                recipientEmail:     $recipientEmail,
                recipientName:      $dto->recipientName !== null ? trim($dto->recipientName) : null,
                ccEmails:           $cleanCc,
                subject:            $subjectWithTag,
                bodyText:           $cleanBody,
                bodyHtml:           $senderContext['signatureHtml'] !== null ? nl2br(htmlspecialchars($cleanBody, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '<br><br>' . $senderContext['signatureHtml'] : null,
                messageId:          $messageId,
                inReplyTo:          $inReplyTo,
                referencesHeader:   $references,
                mailAccountId:      $mailAccountId,
                serviceCenterId:    $ticket->serviceCenterId ?? 1,
                createdByUserId:    $dto->authorId,
                createdAt:          $nowUtc,
            );

            $emailId = $this->ticketEmailRepository->insert($emailModel);

            // c) Kommentar mit email_id verknüpfen
            $this->ticketRepository->updateCommentEmailId($commentId, $emailId);

            // d) Optionalen Dateianhang speichern
            if ($dto->attachment !== null && $this->attachmentService !== null) {
                $this->attachmentService->storeUploadedAttachment(
                    ticketId:         $ticket->id,
                    commentId:        $commentId,
                    uploadedByUserId: $dto->authorId,
                    file:             $dto->attachment,
                    isInternal:       false,
                );
            }

            // e) Optionaler Statuswechsel (z. B. pending_customer oder pending_vendor) — inkl. 4AP-Genehmigungssperre (SA-H19)
            $didTransitionStatus = false;
            $previousStatus = $ticket->status;
            if ($dto->transitionStatus !== null && $dto->transitionStatus !== $ticket->status) {
                if (
                    in_array($dto->transitionStatus, [\App\Enums\TicketStatus::RESOLVED, \App\Enums\TicketStatus::CLOSED], true)
                    && $this->hasPendingTicketApprovals($ticket->id)
                ) {
                    throw new ValidationException(\App\Core\Translator::trans('tickets.adhoc_approval.errors.closure_blocked_pending'));
                }

                $this->ticketStateMachine->assertTransitionAllowed(
                    from:                      $ticket->status,
                    to:                        $dto->transitionStatus,
                    role:                      $dto->authorRole,
                    resolutionSummary:         null,
                    comment:                   "Statuswechsel durch E-Mail-Versand an {$recipientEmail}",
                    existingResolutionSummary: $ticket->resolutionSummary,
                );

                $resolvedAt = $ticket->resolvedAt;
                $closedAt   = $ticket->closedAt;
                if ($dto->transitionStatus === \App\Enums\TicketStatus::RESOLVED) {
                    $resolvedAt = $nowUtc;
                } elseif ($dto->transitionStatus === \App\Enums\TicketStatus::CLOSED) {
                    $resolvedAt ??= $nowUtc;
                    $closedAt = $nowUtc;
                }

                $updated = $this->ticketRepository->updateStatusWithOptimisticLock(
                    ticketId:          $ticket->id,
                    newStatus:         $dto->transitionStatus,
                    resolutionSummary: $ticket->resolutionSummary,
                    resolvedAtUtc:     $resolvedAt,
                    closedAtUtc:       $closedAt,
                    expectedVersion:   $ticket->version,
                    nowUtc:            $nowUtc,
                );

                if (!$updated) {
                    throw new ValidationException(
                        'Optimistic Locking Konflikt: Das Ticket wurde zwischenzeitlich aktualisiert. Bitte Seite neu laden.'
                    );
                }
                $didTransitionStatus = true;
            }

            // e2) Optionale Wiedervorlage atomar mit dem E-Mail-Versand setzen bzw. bei Abschluss aufheben (F-122)
            $effectiveStatusAfterSend = $dto->transitionStatus ?? $ticket->status;
            if (!$effectiveStatusAfterSend->isOpen()) {
                $followUpSvc->autoResolveOnTicketClosure(
                    ticketId:     $ticket->id,
                    targetStatus: $effectiveStatusAfterSend,
                    actorUserId:  $dto->authorId,
                    ipAddress:    $dto->ipAddress,
                    userAgent:    $dto->userAgent,
                    nowUtc:       $nowUtc,
                );
            } elseif ($dto->followUpDueAtUtc !== null) {
                $fuCfg = $followUpSvc->getConfiguration();
                $followUpSvc->setOrUpdateFollowUp(new SetTicketFollowUpDto(
                    ticketId:        $ticket->id,
                    dueAtUtc:        $dto->followUpDueAtUtc,
                    note:            $dto->followUpNote,
                    autoResumeOnDue: $dto->followUpAutoResume ?? $fuCfg->defaultAutoResume,
                    cancelOnReply:   $dto->followUpCancelOnReply ?? $fuCfg->defaultCancelOnReply,
                    actorUserId:     $dto->authorId,
                    actorRole:       $dto->authorRole,
                    ipAddress:       $dto->ipAddress,
                    userAgent:       $dto->userAgent,
                ), skipAccessCheck: true);
            }

            // f) Revisionssicheres Audit-Log (ticket_email_sent)
            $this->auditLogRepository->insert(new RecordAuditLogDto(
                actorUserId: $dto->authorId,
                entityType:  'ticket',
                entityId:    $ticket->id,
                action:      'ticket_email_sent',
                oldValues:   [
                    'status' => $ticket->status->value,
                ],
                newValues:   [
                    'email_id'           => $emailId,
                    'direction'          => EmailDirection::OUTBOUND->value,
                    'recipient_type'     => $dto->recipientType->value,
                    'recipient_email'    => $recipientEmail,
                    'recipient_name'     => $dto->recipientName,
                    'sender_email'       => $senderEmail,
                    'subject'            => $subjectWithTag,
                    'message_id'         => $messageId,
                    'in_reply_to'        => $inReplyTo,
                    'service_center_id'  => $ticket->serviceCenterId,
                    'transition_status'  => $dto->transitionStatus?->value,
                    'mail_account_id'    => $mailAccountId,
                    'reply_to_email_id'  => $dto->replyToEmailId,
                    'action_type'        => $dto->actionType,
                    'ai_assisted'        => $dto->aiAssisted,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ), $nowUtc);

            // g) In mail_queue einreihen
            $mailQueueBody = $cleanBody;
            if (!empty($senderContext['signatureText'])) {
                $mailQueueBody .= "\n\n-- \n" . $senderContext['signatureText'];
            }

            $this->smtpQueueService->enqueue(new EnqueueMailDto(
                ticketId:         $ticket->id,
                recipientEmail:   $recipientEmail,
                recipientName:    $dto->recipientName,
                subject:          $subjectWithTag,
                bodyText:         $mailQueueBody,
                eventName:        'ticket.email_sent',
                messageIdHeader:  $messageId,
                inReplyToHeader:  $inReplyTo,
                mailAccountId:    $mailAccountId,
                serviceCenterId:  $ticket->serviceCenterId,
                ccEmails:         $cleanCc,
            ));

            if ($cleanCc !== null) {
                $seenRecipients = [strtolower($recipientEmail) => true];
                $ccIdx = 0;
                foreach (array_map('trim', explode(',', $cleanCc)) as $ccAddress) {
                    if ($ccAddress === '' || filter_var($ccAddress, FILTER_VALIDATE_EMAIL) === false) {
                        continue;
                    }
                    $ccLower = strtolower($ccAddress);
                    if (isset($seenRecipients[$ccLower])) {
                        continue;
                    }
                    $seenRecipients[$ccLower] = true;
                    $ccIdx++;
                    $ccMessageId = sprintf('<ticket-%d-cc-%d-%s@%s>', $ticket->id, $ccIdx, bin2hex(random_bytes(6)), $senderDomain);
                    $this->smtpQueueService->enqueue(new EnqueueMailDto(
                        ticketId:         $ticket->id,
                        recipientEmail:   $ccAddress,
                        recipientName:    null,
                        subject:          $subjectWithTag,
                        bodyText:         $mailQueueBody,
                        eventName:        'ticket.email_sent.cc',
                        messageIdHeader:  $ccMessageId,
                        inReplyToHeader:  $inReplyTo,
                        mailAccountId:    $mailAccountId,
                        serviceCenterId:  $ticket->serviceCenterId,
                        ccEmails:         $cleanCc,
                    ));
                }
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $persistedEmail = $this->ticketEmailRepository->findById($emailId);
        if ($persistedEmail === null) {
            throw new \RuntimeException('TicketEmail konnte nach Speichern nicht geladen werden.');
        }

        // Domain-Events feuern
        if ($this->eventDispatcher !== null) {
            $comments = $this->ticketRepository->findCommentsByTicketId($ticket->id, true);
            $lastComment = !empty($comments) ? end($comments) : null;
            $freshTicket = $didTransitionStatus ? ($this->ticketRepository->findById($ticket->id) ?? $ticket) : $ticket;

            $this->eventDispatcher->dispatch(new TicketEmailSentEvent(
                ticket:      $freshTicket,
                email:       $persistedEmail,
                comment:     $lastComment,
                actorUserId: $dto->authorId,
                occurredAt:  $nowUtc,
            ));

            if ($didTransitionStatus && $dto->transitionStatus !== null) {
                $this->eventDispatcher->dispatch(new \App\Events\TicketStatusChangedEvent(
                    ticket:         $freshTicket,
                    previousStatus: $previousStatus,
                    newStatus:      $dto->transitionStatus,
                    actorUserId:    $dto->authorId,
                    comment:        "Statuswechsel durch E-Mail-Versand an {$recipientEmail}",
                    occurredAt:     $nowUtc,
                    ipAddress:      $dto->ipAddress,
                    userAgent:      $dto->userAgent,
                ));
            }
        }

        return $persistedEmail;
    }

    private function hasPendingTicketApprovals(int $ticketId): bool
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM `ticket_approvals`
                WHERE `ticket_id` = :ticket_id
                  AND `status` = 'pending'
            ");
            if ($stmt === false) {
                return false;
            }
            $stmt->execute([':ticket_id' => $ticketId]);
            return ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<TicketEmail>
     */
    public function getThreadForTicket(int $ticketId): array
    {
        return $this->ticketEmailRepository->findThreadByTicketId($ticketId);
    }

    public function getInitialInboundEmail(int $ticketId): ?TicketEmail
    {
        return $this->ticketEmailRepository->findInitialInboundByTicketId($ticketId);
    }

    public function getLatestInboundEmail(int $ticketId): ?TicketEmail
    {
        return $this->ticketEmailRepository->findLatestInboundByTicketId($ticketId);
    }
}
