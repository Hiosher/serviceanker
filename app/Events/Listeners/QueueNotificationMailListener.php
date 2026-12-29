<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\Core\Crypto;
use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Translator;
use App\DTOs\EnqueueMailDto;
use App\Enums\NotificationEvent;
use App\Enums\SystemEmailTemplate;
use App\Enums\TransferNotificationMode;
use App\Events\ApprovalDecidedEvent;
use App\Events\ApprovalRequestedEvent;
use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketAssignedEvent;
use App\Events\TicketCollaborationAddedEvent;
use App\Events\TicketCollaborationCompletedEvent;
use App\Events\TicketCommentedEvent;
use App\Events\TicketCoRequesterAddedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketReclassifiedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Events\TicketTransferredEvent;
use App\Models\Ticket;
use App\Models\User;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\UserRepository;
use App\Services\ApprovalWorkflowService;
use App\Services\EmailTemplateService;
use App\Services\LocaleService;
use App\Services\NotificationPreferenceService;
use App\Services\TicketCollaborationService;
use Throwable;

/**
 * Observer-Listener (Meilenstein 3 / Architekturregel 7 / F-074):
 * Reiht ausgehende E-Mail-Benachrichtigungen bei Ticket-Erstellung, Statuswechseln
 * und Zuweisungen in der persönlichen Empfängersprache asynchron in `mail_queue` ein.
 *
 * WICHTIG: Baut niemals synchrone SMTP-Verbindungen während eines HTTP-Requests auf
 * und mutiert dank `LocaleContext::runWithLocale()` niemals die Session-Sprache des Bearbeiters.
 */
final readonly class QueueNotificationMailListener implements EventListenerInterface
{
    public function __construct(
        private SlaRepository $slaRepository,
        private UserRepository $userRepository,
        private ?NotificationPreferenceService $notificationPreferenceService = null,
        private ?EmailTemplateService $emailTemplateService = null,
        private ?LocaleService $localeService = null,
        private ?TicketCollaborationService $collaborationService = null,
        private ?ApprovalWorkflowService $approvalWorkflowService = null,
        private ?MailCenterProfileRepository $mailCenterProfileRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?TicketCoRequesterRepository $coRequesterRepository = null,
    ) {}

    public function handle(object $event): void
    {
        if ($event instanceof TicketAssignedEvent) {
            $this->queueTicketAssignedMail($event);
            return;
        }

        if ($event instanceof TicketCreatedEvent) {
            $this->queueTicketCreatedMail($event);
            return;
        }

        if ($event instanceof TicketStatusChangedEvent) {
            $this->queueStatusChangedMail($event);
            return;
        }

        if ($event instanceof TicketTransferredEvent) {
            $this->queueTicketTransferredMail($event);
            return;
        }

        if ($event instanceof TicketReclassifiedEvent) {
            $this->queueTicketReclassifiedMail($event);
            return;
        }

        if ($event instanceof TicketCollaborationAddedEvent) {
            $this->queueCollaborationAddedMail($event);
            return;
        }

        if ($event instanceof TicketCollaborationCompletedEvent) {
            $this->queueCollaborationCompletedMail($event);
            return;
        }

        if ($event instanceof ApprovalRequestedEvent) {
            $this->queueApprovalRequestedMail($event);
            return;
        }

        if ($event instanceof ApprovalDecidedEvent) {
            $this->queueApprovalDecidedMail($event);
            return;
        }

        if ($event instanceof TicketCoRequesterAddedEvent) {
            $this->queueCoRequesterAddedMail($event);
            return;
        }

        if ($event instanceof TicketCommentedEvent) {
            $this->queueTicketCommentedMail($event);
            return;
        }
    }

    private function queueTicketAssignedMail(TicketAssignedEvent $event): void
    {
        $ticket = $event->ticket;
        $agent  = $event->assignedAgent;
        if (!$agent->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($agent->id, NotificationEvent::TICKET_ASSIGNED)) {
            return;
        }

        $targetLocale = $this->resolveRecipientLocale($agent->locale);
        $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $agent, $targetLocale): array {
            $vars = [
                'recipient_name'  => $agent->fullName(),
                'ticket_number'   => $ticket->ticketNumber,
                'ticket_title'    => $ticket->title,
                'ticket_type'     => $ticket->type->label(),
                'ticket_priority' => $ticket->priority->label(),
                'ticket_status'   => $ticket->status->label(),
                'ticket_category' => $ticket->category,
            ];

            return $this->renderTemplate(SystemEmailTemplate::TICKET_ASSIGNED, $vars, $ticket->serviceCenterId, $targetLocale);
        });

        if (!$rendered['shouldSend']) {
            return;
        }

        $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-assigned-%s', $ticket->id, $event->occurredAt->format('U')));
        $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        $ticket->id,
            recipientEmail:  $agent->email,
            recipientName:   $agent->fullName(),
            subject:         $rendered['subject'],
            bodyText:        $rendered['body'],
            eventName:       'ticket.assigned',
            messageIdHeader: $messageId,
            inReplyToHeader: $inReplyTo,
            serviceCenterId: $ticket->serviceCenterId,
        ), $event->occurredAt);
    }

    private function queueTicketCreatedMail(TicketCreatedEvent $event): void
    {
        $ticket    = $event->ticket;
        $requester = $this->userRepository->findById($ticket->requesterId);
        $actorUser = ($event->actorUserId !== null && $event->actorUserId > 0)
            ? $this->userRepository->findById($event->actorUserId)
            : null;
        $createdByName = $ticket->isCreatedOnBehalf()
            ? ($ticket->createdByName ?? $actorUser?->fullName() ?? '')
            : '';

        if ($requester !== null && $requester->isActive && trim($requester->email) !== '') {
            $shouldSend = $this->notificationPreferenceService === null
                || $this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::TICKET_CREATED);

            if ($shouldSend) {
                $targetLocale = $this->resolveRecipientLocale($requester->locale);
                $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $requester, $createdByName, $targetLocale): array {
                    $vars = [
                        'recipient_name'  => $requester->fullName(),
                        'ticket_number'   => $ticket->ticketNumber,
                        'ticket_title'    => $ticket->title,
                        'ticket_type'     => $ticket->type->label(),
                        'ticket_category' => $ticket->category,
                        'ticket_priority' => $ticket->priority->label(),
                        'ticket_status'   => $ticket->status->label(),
                        'created_by_name' => $createdByName,
                        'on_behalf_block' => $createdByName !== '',
                    ];

                    return $this->renderTemplate(SystemEmailTemplate::TICKET_CREATED, $vars, $ticket->serviceCenterId, $targetLocale);
                });

                if ($rendered['shouldSend']) {
                    $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

                    $this->slaRepository->enqueueMail(new EnqueueMailDto(
                        ticketId:        $ticket->id,
                        recipientEmail:  $requester->email,
                        recipientName:   $requester->fullName(),
                        subject:         $rendered['subject'],
                        bodyText:        $rendered['body'],
                        eventName:       'ticket.created',
                        messageIdHeader: $messageId,
                        inReplyToHeader: $ticket->externalMessageId,
                        serviceCenterId: $ticket->serviceCenterId,
                    ), $event->occurredAt);
                }
            }
        }

        // Initiale Mitmelder (inkl. Ersteller bei Im-Auftrag) jeweils genau einmal in eigener Sprache informieren (F-114)
        $coRequesters = $this->resolveActiveCoRequesterUsers($ticket);
        if ($coRequesters === []) {
            return;
        }

        $ticketUrl = $this->buildTicketDeepLink($ticket->id);
        $addedByName = $actorUser?->fullName() ?? $ticket->requesterName;

        foreach ($coRequesters as $coUser) {
            if ($coUser->id === $ticket->requesterId) {
                continue;
            }

            if ($event->actorUserId !== null && $coUser->id === $event->actorUserId) {
                // Ersteller im Auftrag erhält reguläre Eingangsbestätigung (ticket.created)
                if ($this->notificationPreferenceService !== null
                    && !$this->notificationPreferenceService->shouldSendEmail($coUser->id, NotificationEvent::TICKET_CREATED)) {
                    continue;
                }

                $targetLocale = $this->resolveRecipientLocale($coUser->locale);
                $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $coUser, $createdByName, $targetLocale): array {
                    $vars = [
                        'recipient_name'  => $coUser->fullName(),
                        'ticket_number'   => $ticket->ticketNumber,
                        'ticket_title'    => $ticket->title,
                        'ticket_type'     => $ticket->type->label(),
                        'ticket_category' => $ticket->category,
                        'ticket_priority' => $ticket->priority->label(),
                        'ticket_status'   => $ticket->status->label(),
                        'created_by_name' => $createdByName,
                        'on_behalf_block' => $createdByName !== '',
                    ];

                    return $this->renderTemplate(SystemEmailTemplate::TICKET_CREATED, $vars, $ticket->serviceCenterId, $targetLocale);
                });

                if (!$rendered['shouldSend']) {
                    continue;
                }

                $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-created-u%d', $ticket->id, $coUser->id));
                $this->slaRepository->enqueueMail(new EnqueueMailDto(
                    ticketId:        $ticket->id,
                    recipientEmail:  $coUser->email,
                    recipientName:   $coUser->fullName(),
                    subject:         $rendered['subject'],
                    bodyText:        $rendered['body'],
                    eventName:       'ticket.created',
                    messageIdHeader: $messageId,
                    inReplyToHeader: $ticket->externalMessageId,
                    serviceCenterId: $ticket->serviceCenterId,
                ), $event->occurredAt);
                continue;
            }

            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($coUser->id, NotificationEvent::TICKET_CO_REQUESTER_ADDED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($coUser->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $coUser, $addedByName, $ticketUrl, $targetLocale): array {
                $vars = [
                    'recipient_name'         => $coUser->fullName(),
                    'ticket_number'          => $ticket->ticketNumber,
                    'ticket_title'           => $ticket->title,
                    'primary_requester_name' => $ticket->requesterName,
                    'added_by_name'          => $addedByName,
                    'ticket_status'          => $ticket->status->label(),
                    'ticket_url'             => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_CO_REQUESTER_ADDED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-coreq-init-u%d-%s', $ticket->id, $coUser->id, $event->occurredAt->format('U')));
            $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $coUser->email,
                recipientName:   $coUser->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'ticket.co_requester_added',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueStatusChangedMail(TicketStatusChangedEvent $event): void
    {
        // Auto-Close nutzt dedizierte E-Mail-Vorlage (ticket.auto_closed) gesteuert über TicketAutoCloseService (F-112);
        // stille interne Rückwechsel durch fällige Wiedervorlagen senden ebenfalls keine Melder-Statusmail (F-122).
        if ($event->isAutoClose || $event->suppressRequesterNotification) {
            return;
        }

        $ticket = $event->ticket;
        $recipients = $this->resolveAllActiveRequesterUsers($ticket);
        if ($recipients === []) {
            return;
        }

        $commentText    = ($event->comment !== null && trim($event->comment) !== '') ? trim($event->comment) : '';
        $resolutionText = ($ticket->resolutionSummary !== null && trim($ticket->resolutionSummary) !== '' && !$event->newStatus->isOpen())
            ? trim($ticket->resolutionSummary)
            : '';
        $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

        foreach ($recipients as $requester) {
            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::TICKET_STATUS_CHANGED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($requester->locale);
            $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $requester, $event, $commentText, $resolutionText, $targetLocale): array {
                $vars = [
                    'recipient_name'     => $requester->fullName(),
                    'ticket_number'      => $ticket->ticketNumber,
                    'ticket_title'       => $ticket->title,
                    'previous_status'    => $event->previousStatus->label(),
                    'new_status'         => $event->newStatus->label(),
                    'sla_paused'         => $event->newStatus->pausesSla(),
                    'comment'            => $commentText,
                    'resolution_summary' => $resolutionText,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_STATUS_CHANGED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId($requester->id === $ticket->requesterId
                ? sprintf('ticket-%d-status-%s-%d', $ticket->id, $event->newStatus->value, $ticket->version)
                : sprintf('ticket-%d-status-%s-%d-u%d', $ticket->id, $event->newStatus->value, $ticket->version, $requester->id));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $requester->email,
                recipientName:   $requester->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'ticket.status_changed',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueTicketTransferredMail(TicketTransferredEvent $event): void
    {
        $ticket       = $event->ticket;
        $targetCenter = $event->targetServiceCenter;
        $sourceCenter = $event->sourceServiceCenter;

        $profile = $this->mailCenterProfileRepository?->findByServiceCenterId($targetCenter->id);

        if ($profile !== null) {
            $mode              = $profile->transferNotificationMode;
            $distributionEmail = $profile->transferNotificationEmail;
        } elseif ($this->mailCenterProfileRepository === null && $this->serviceCenterRepository === null) {
            // Abwärtskompatibler Fallback für isolierte Legacy-Tests ohne injizierte Center-Repositories
            $legacyEmail = $targetCenter->contactEmail !== null ? trim($targetCenter->contactEmail) : '';
            if ($legacyEmail === '') {
                return;
            }
            $mode              = TransferNotificationMode::DISTRIBUTION_EMAIL;
            $distributionEmail = $legacyEmail;
        } else {
            // Standard ohne konfiguriertes Center-Profil: alle aktiven Bearbeiter des Ziel-Centers (F-080)
            $mode              = TransferNotificationMode::AGENTS;
            $distributionEmail = null;
        }

        if ($mode === TransferNotificationMode::DISABLED) {
            return;
        }

        $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

        if ($mode === TransferNotificationMode::DISTRIBUTION_EMAIL) {
            $recipientEmail = $distributionEmail !== null ? trim($distributionEmail) : '';
            if ($recipientEmail === '') {
                return;
            }

            // Verteileradresse ohne Benutzerkonto → Instanz-Standardsprache (F-074 §5.2)
            $targetLocale = $this->resolveInstanceDefaultLocale();
            $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $targetCenter, $sourceCenter, $event, $targetLocale): array {
                $vars = [
                    'target_center_name' => $targetCenter->name,
                    'source_center_name' => $sourceCenter->name,
                    'ticket_number'      => $ticket->ticketNumber,
                    'ticket_title'       => $ticket->title,
                    'ticket_priority'    => $ticket->priority->label(),
                    'ticket_status'      => $ticket->status->label(),
                    'transfer_reason'    => $event->transferReason,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_TRANSFERRED, $vars, $targetCenter->id, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                return;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-transferred-%s', $ticket->id, $event->occurredAt->format('U')));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipientEmail,
                recipientName:   $targetCenter->name,
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'ticket.transferred',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $targetCenter->id,
            ), $event->occurredAt);
            return;
        }

        // Modus AGENTS: alle aktiven Bearbeiter des Ziel-Service-Centers (direkt + Custom-Gruppen)
        if ($this->serviceCenterRepository === null) {
            return;
        }

        $recipientIds = array_values(array_unique(array_filter(
            array_map('intval', $this->serviceCenterRepository->findAssignedUserIds($targetCenter->id)),
            static fn(int $id): bool => $id > 0
        )));

        foreach ($recipientIds as $uid) {
            $recipient = $this->userRepository->findById($uid);
            if ($recipient === null || !$recipient->isActive || trim($recipient->email) === '') {
                continue;
            }

            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::TICKET_TRANSFERRED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($recipient->locale);
            $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $targetCenter, $sourceCenter, $event, $targetLocale): array {
                $vars = [
                    'target_center_name' => $targetCenter->name,
                    'source_center_name' => $sourceCenter->name,
                    'ticket_number'      => $ticket->ticketNumber,
                    'ticket_title'       => $ticket->title,
                    'ticket_priority'    => $ticket->priority->label(),
                    'ticket_status'      => $ticket->status->label(),
                    'transfer_reason'    => $event->transferReason,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_TRANSFERRED, $vars, $targetCenter->id, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-transferred-u%d-%s', $ticket->id, $recipient->id, $event->occurredAt->format('U')));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipient->email,
                recipientName:   $recipient->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'ticket.transferred',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $targetCenter->id,
            ), $event->occurredAt);
        }
    }

    private function queueCollaborationAddedMail(TicketCollaborationAddedEvent $event): void
    {
        if ($this->collaborationService === null) {
            return;
        }

        $ticket = $event->ticket;
        $collab = $event->collaboration;
        $actor = $this->userRepository->findById($event->actorUserId);
        $actorName = $actor?->fullName() ?? ($collab->requestedByUserName ?? 'Support');
        $ticketUrl = $this->buildTicketDeepLink($ticket->id);

        foreach ($this->collaborationService->resolveRecipientUsers($collab, $event->actorUserId) as $recipient) {
            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::TICKET_COLLABORATOR_ADDED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($recipient->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $collab, $recipient, $actorName, $ticketUrl, $targetLocale): array {
                $vars = [
                    'recipient_name'    => $recipient->fullName(),
                    'ticket_number'     => $ticket->ticketNumber,
                    'ticket_title'      => $ticket->title,
                    'requested_by_name' => $actorName,
                    'target_label'      => $collab->targetDisplayName($targetLocale),
                    'request_note'      => $collab->requestNote,
                    'ticket_url'        => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_COLLABORATOR_ADDED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-collab-%d-u%d-%s', $ticket->id, $collab->id, $recipient->id, $event->occurredAt->format('U')));
            $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipient->email,
                recipientName:   $recipient->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'ticket.collaborator_added',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueCollaborationCompletedMail(TicketCollaborationCompletedEvent $event): void
    {
        $ticket = $event->ticket;
        $collab = $event->collaboration;
        $actor = $this->userRepository->findById($event->actorUserId);
        $actorName = $actor?->fullName() ?? ($collab->completedByUserName ?? 'Support');
        $ticketUrl = $this->buildTicketDeepLink($ticket->id);

        $recipientIds = array_values(array_unique(array_filter([
            $collab->requestedByUserId,
            $ticket->assignedAgentId,
        ], static fn(?int $id): bool => $id !== null && $id > 0 && $id !== $event->actorUserId)));

        foreach ($recipientIds as $uid) {
            $recipient = $this->userRepository->findById($uid);
            if ($recipient === null || !$recipient->isActive || trim($recipient->email) === '') {
                continue;
            }

            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::TICKET_COLLABORATOR_COMPLETED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($recipient->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $collab, $recipient, $actorName, $ticketUrl, $targetLocale): array {
                $vars = [
                    'recipient_name'    => $recipient->fullName(),
                    'ticket_number'     => $ticket->ticketNumber,
                    'ticket_title'      => $ticket->title,
                    'completed_by_name' => $actorName,
                    'target_label'      => $collab->targetDisplayName($targetLocale),
                    'completion_note'   => $collab->completionNote ?? '–',
                    'ticket_url'        => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_COLLABORATOR_COMPLETED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-collab-done-%d-u%d-%s', $ticket->id, $collab->id, $recipient->id, $event->occurredAt->format('U')));
            $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipient->email,
                recipientName:   $recipient->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'ticket.collaborator_completed',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueApprovalRequestedMail(ApprovalRequestedEvent $event): void
    {
        if ($this->approvalWorkflowService === null) {
            return;
        }

        $ticket = $event->ticket;
        $approval = $event->approval;
        $requestedBy = $approval->requestedByUserId !== null
            ? $this->userRepository->findById($approval->requestedByUserId)
            : null;
        $requestedByName = $requestedBy?->fullName() ?? ($approval->requestedByName ?? $ticket->requesterName);
        $ticketUrl = $this->buildTicketDeepLink($ticket->id);

        foreach ($this->approvalWorkflowService->resolveApprovalRecipientUsers($approval) as $recipient) {
            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::APPROVAL_REQUESTED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($recipient->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $approval, $recipient, $requestedByName, $ticketUrl, $targetLocale): array {
                $approvalTitle = $approval->title !== null && trim($approval->title) !== ''
                    ? $approval->title
                    : Translator::trans('tickets.show.approval_fallback_title', ['step' => $approval->stepNumber], $targetLocale);
                $quorumInfo = Translator::trans('tickets.adhoc_approval.quorum_progress', [
                    'approved' => $approval->approvedVotesCount,
                    'required' => max(1, $approval->requiredApprovalsCount),
                ], $targetLocale);

                $vars = [
                    'recipient_name'    => $recipient->fullName(),
                    'ticket_number'     => $ticket->ticketNumber,
                    'ticket_title'      => $ticket->title,
                    'approval_title'    => $approvalTitle,
                    'requested_by_name' => $requestedByName,
                    'request_reason'    => $approval->requestReason ?? '–',
                    'quorum_info'       => $quorumInfo,
                    'ticket_url'        => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::APPROVAL_REQUESTED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-appr-%d-u%d-%s', $ticket->id, $approval->id, $recipient->id, $event->occurredAt->format('U')));
            $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipient->email,
                recipientName:   $recipient->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'approval.requested',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueApprovalDecidedMail(ApprovalDecidedEvent $event): void
    {
        $ticket = $event->ticket;
        $approval = $event->approval;
        $decider = $this->userRepository->findById($event->decidedByUserId);
        $deciderName = $decider?->fullName() ?? ($approval->decidedByName ?? 'System');
        $ticketUrl = $this->buildTicketDeepLink($ticket->id);

        $recipientIds = array_values(array_unique(array_filter([
            $approval->requestedByUserId,
            $ticket->assignedAgentId,
        ], static fn(?int $id): bool => $id !== null && $id > 0 && $id !== $event->decidedByUserId)));

        foreach ($recipientIds as $uid) {
            $recipient = $this->userRepository->findById($uid);
            if ($recipient === null || !$recipient->isActive || trim($recipient->email) === '') {
                continue;
            }

            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::APPROVAL_DECIDED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($recipient->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $approval, $event, $recipient, $deciderName, $ticketUrl, $targetLocale): array {
                $approvalTitle = $approval->title !== null && trim($approval->title) !== ''
                    ? $approval->title
                    : Translator::trans('tickets.show.approval_fallback_title', ['step' => $approval->stepNumber], $targetLocale);
                $quorumInfo = Translator::trans('tickets.adhoc_approval.quorum_progress', [
                    'approved' => $approval->approvedVotesCount,
                    'required' => max(1, $approval->requiredApprovalsCount),
                ], $targetLocale);

                $vars = [
                    'recipient_name'   => $recipient->fullName(),
                    'ticket_number'    => $ticket->ticketNumber,
                    'ticket_title'     => $ticket->title,
                    'approval_title'   => $approvalTitle,
                    'decision_label'   => $event->decision->label($targetLocale),
                    'decided_by_name'  => $deciderName,
                    'decision_comment' => $event->comment !== null && trim($event->comment) !== '' ? $event->comment : '–',
                    'quorum_info'      => $quorumInfo,
                    'ticket_url'       => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::APPROVAL_DECIDED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-appr-decided-%d-u%d-%s', $ticket->id, $approval->id, $recipient->id, $event->occurredAt->format('U')));
            $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipient->email,
                recipientName:   $recipient->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'approval.decided',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueCoRequesterAddedMail(TicketCoRequesterAddedEvent $event): void
    {
        $ticket = $event->ticket;
        $recipient = $event->coRequester;
        if (!$recipient->isActive || $recipient->isAnonymized || trim($recipient->email) === '') {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::TICKET_CO_REQUESTER_ADDED)) {
            return;
        }

        $ticketUrl = $this->buildTicketDeepLink($ticket->id);
        $targetLocale = $this->resolveRecipientLocale($recipient->locale);
        $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $recipient, $event, $ticketUrl, $targetLocale): array {
            $vars = [
                'recipient_name'         => $recipient->fullName(),
                'ticket_number'          => $ticket->ticketNumber,
                'ticket_title'           => $ticket->title,
                'primary_requester_name' => $ticket->requesterName,
                'added_by_name'          => $event->actorName,
                'ticket_status'          => $ticket->status->label(),
                'ticket_url'             => $ticketUrl,
            ];

            return $this->renderTemplate(SystemEmailTemplate::TICKET_CO_REQUESTER_ADDED, $vars, $ticket->serviceCenterId, $targetLocale);
        });

        if (!$rendered['shouldSend']) {
            return;
        }

        $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-coreq-u%d-%s', $ticket->id, $recipient->id, $event->occurredAt->format('U')));
        $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        $ticket->id,
            recipientEmail:  $recipient->email,
            recipientName:   $recipient->fullName(),
            subject:         $rendered['subject'],
            bodyText:        $rendered['body'],
            eventName:       'ticket.co_requester_added',
            messageIdHeader: $messageId,
            inReplyToHeader: $inReplyTo,
            serviceCenterId: $ticket->serviceCenterId,
        ), $event->occurredAt);
    }

    private function queueTicketCommentedMail(TicketCommentedEvent $event): void
    {
        if ($event->comment->isInternal || $event->isEmail) {
            return;
        }

        $ticket = $event->ticket;
        $recipients = $this->resolveAllActiveRequesterUsers($ticket);
        if ($recipients === []) {
            return;
        }

        $ticketUrl = $this->buildTicketDeepLink($ticket->id);
        $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

        foreach ($recipients as $recipient) {
            if ($event->authorUserId !== null && $recipient->id === $event->authorUserId) {
                continue;
            }

            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::TICKET_COMMENTED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($recipient->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $recipient, $event, $ticketUrl, $targetLocale): array {
                $vars = [
                    'recipient_name' => $recipient->fullName(),
                    'ticket_number'  => $ticket->ticketNumber,
                    'ticket_title'   => $ticket->title,
                    'author_name'    => $event->authorName,
                    'comment'        => trim($event->comment->body),
                    'ticket_status'  => $ticket->status->label(),
                    'ticket_url'     => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_COMMENTED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf('ticket-%d-comment-%d-u%d', $ticket->id, $event->comment->id, $recipient->id));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipient->email,
                recipientName:   $recipient->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'ticket.commented',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueTicketReclassifiedMail(TicketReclassifiedEvent $event): void
    {
        if (!$event->notifyRequester) {
            return;
        }

        $ticket = $event->ticket;
        $recipients = $this->resolveAllActiveRequesterUsers($ticket);
        if ($recipients === []) {
            return;
        }

        $ticketUrl = $this->buildTicketDeepLink($ticket->id);
        $inReplyTo = $ticket->externalMessageId ?? $this->buildOpaqueMessageId(sprintf('ticket-%d-created', $ticket->id));

        foreach ($recipients as $recipient) {
            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($recipient->id, NotificationEvent::TICKET_RECLASSIFIED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($recipient->locale);
            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $recipient, $event, $ticketUrl, $targetLocale): array {
                $vars = [
                    'recipient_name'    => $recipient->fullName(),
                    'old_ticket_number' => $event->oldTicketNumber,
                    'ticket_number'     => $event->newTicketNumber,
                    'old_type_label'    => $event->oldType->label($targetLocale),
                    'new_type_label'    => $event->newType->label($targetLocale),
                    'ticket_title'      => $ticket->title,
                    'reason'            => $event->reason,
                    'actor_name'        => $event->actorName,
                    'ticket_url'        => $ticketUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::TICKET_RECLASSIFIED, $vars, $ticket->serviceCenterId, $targetLocale);
            });

            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = $this->buildOpaqueMessageId(sprintf(
                'ticket-%d-reclassified-u%d-%s',
                $ticket->id,
                $recipient->id,
                $event->occurredAt->format('U')
            ));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        $ticket->id,
                recipientEmail:  $recipient->email,
                recipientName:   $recipient->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'ticket.reclassified',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                serviceCenterId: $ticket->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    /**
     * Erzeugt deterministische, aber ohne APP_KEY nicht erratbare Message-IDs (SA-H11).
     */
    private function buildOpaqueMessageId(string $semanticKey): string
    {
        try {
            $tag = substr(Crypto::signHmac($semanticKey, 'mail-message-id'), 0, 16);
        } catch (Throwable) {
            $tag = bin2hex(random_bytes(8));
        }

        return sprintf('<%s-%s@serviceanker.local>', $semanticKey, $tag);
    }

    /**
     * @return list<User>
     */
    private function resolveActiveCoRequesterUsers(Ticket $ticket): array
    {
        if ($this->coRequesterRepository === null) {
            return [];
        }

        $users = [];
        try {
            foreach ($this->coRequesterRepository->findUserIdsByTicketId($ticket->id) as $uid) {
                if ($uid <= 0 || $uid === $ticket->requesterId) {
                    continue;
                }
                $u = $this->userRepository->findById($uid);
                if ($u !== null && $u->isActive && !$u->isAnonymized && trim($u->email) !== '') {
                    $users[] = $u;
                }
            }
        } catch (Throwable) {
        }

        return $users;
    }

    /**
     * @return list<User>
     */
    private function resolveAllActiveRequesterUsers(Ticket $ticket): array
    {
        $users = [];
        $seen = [];

        $primary = $this->userRepository->findById($ticket->requesterId);
        if ($primary !== null && $primary->isActive && !$primary->isAnonymized && trim($primary->email) !== '') {
            $users[] = $primary;
            $seen[$primary->id] = true;
        }

        foreach ($this->resolveActiveCoRequesterUsers($ticket) as $coUser) {
            if (!isset($seen[$coUser->id])) {
                $users[] = $coUser;
                $seen[$coUser->id] = true;
            }
        }

        return $users;
    }

    private function buildTicketDeepLink(int $ticketId): string
    {
        $baseUrl = rtrim((string) Env::get('APP_URL', 'http://localhost:8080'), '/');
        return $baseUrl . '/tickets/' . $ticketId;
    }

    /**
     * @param array<string, string|int|float|bool|null> $variables
     * @return array{shouldSend: bool, subject: string, body: string}
     */
    private function renderTemplate(
        SystemEmailTemplate $template,
        array $variables,
        ?int $serviceCenterId,
        ?string $locale = null,
    ): array {
        if ($this->emailTemplateService !== null) {
            $rendered = $this->emailTemplateService->renderTemplate($template, $variables, $serviceCenterId, $locale);
            return [
                'shouldSend' => $rendered->shouldSend,
                'subject'    => $rendered->subject,
                'body'       => $rendered->bodyText,
            ];
        }

        $variables['signature'] = $template->defaultSignatureFallback($locale);
        return [
            'shouldSend' => true,
            'subject'    => trim(EmailTemplateService::interpolate($template->defaultSubject($locale), $variables)),
            'body'       => trim(EmailTemplateService::interpolate($template->defaultBody($locale), $variables)),
        ];
    }

    private function resolveRecipientLocale(?string $userLocale): string
    {
        if ($userLocale !== null) {
            $clean = trim($userLocale);
            if (LocaleRegistry::isValidCode($clean) && LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        return $this->resolveInstanceDefaultLocale();
    }

    private function resolveInstanceDefaultLocale(): string
    {
        if ($this->localeService !== null) {
            try {
                return $this->localeService->getSettings()->defaultLocale;
            } catch (Throwable) {
                // Fallback auf APP_LOCALE / de bei isolierten Unit-Tests
            }
        }

        $envLocale = trim((string) Env::get('APP_LOCALE', LocaleRegistry::DEFAULT_FALLBACK_LOCALE));
        if (LocaleRegistry::isValidCode($envLocale) && LocaleRegistry::has($envLocale)) {
            return $envLocale;
        }

        return LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }
}
