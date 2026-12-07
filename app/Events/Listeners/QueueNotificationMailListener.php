<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\DTOs\EnqueueMailDto;
use App\Enums\NotificationEvent;
use App\Enums\SystemEmailTemplate;
use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketAssignedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Events\TicketTransferredEvent;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\EmailTemplateService;
use App\Services\LocaleService;
use App\Services\NotificationPreferenceService;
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

        $messageId = sprintf('<ticket-%d-assigned-%s@serviceanker.local>', $ticket->id, $event->occurredAt->format('U'));
        $inReplyTo = $ticket->externalMessageId ?? sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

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
        if ($requester === null || !$requester->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::TICKET_CREATED)) {
            return;
        }

        $targetLocale = $this->resolveRecipientLocale($requester->locale);
        $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($ticket, $requester, $targetLocale): array {
            $vars = [
                'recipient_name'  => $requester->fullName(),
                'ticket_number'   => $ticket->ticketNumber,
                'ticket_title'    => $ticket->title,
                'ticket_type'     => $ticket->type->label(),
                'ticket_category' => $ticket->category,
                'ticket_priority' => $ticket->priority->label(),
                'ticket_status'   => $ticket->status->label(),
            ];

            return $this->renderTemplate(SystemEmailTemplate::TICKET_CREATED, $vars, $ticket->serviceCenterId, $targetLocale);
        });

        if (!$rendered['shouldSend']) {
            return;
        }

        $messageId = sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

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

    private function queueStatusChangedMail(TicketStatusChangedEvent $event): void
    {
        $ticket    = $event->ticket;
        $requester = $this->userRepository->findById($ticket->requesterId);
        if ($requester === null || !$requester->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::TICKET_STATUS_CHANGED)) {
            return;
        }

        $commentText    = ($event->comment !== null && trim($event->comment) !== '') ? trim($event->comment) : '';
        $resolutionText = ($ticket->resolutionSummary !== null && trim($ticket->resolutionSummary) !== '' && !$event->newStatus->isOpen())
            ? trim($ticket->resolutionSummary)
            : '';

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
            return;
        }

        $messageId = sprintf(
            '<ticket-%d-status-%s-%d@serviceanker.local>',
            $ticket->id,
            $event->newStatus->value,
            $ticket->version
        );
        $inReplyTo = $ticket->externalMessageId ?? sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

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

    private function queueTicketTransferredMail(TicketTransferredEvent $event): void
    {
        $ticket       = $event->ticket;
        $targetCenter = $event->targetServiceCenter;
        $sourceCenter = $event->sourceServiceCenter;

        $recipientEmail = $targetCenter->contactEmail;
        if ($recipientEmail === null || trim($recipientEmail) === '') {
            return;
        }

        // Verteiler-/Service-Center-Kontaktadresse ohne Benutzerkonto → Instanz-Standardsprache (F-074 §5.2)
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

        $messageId = sprintf('<ticket-%d-transferred-%s@serviceanker.local>', $ticket->id, $event->occurredAt->format('U'));
        $inReplyTo = $ticket->externalMessageId ?? sprintf('<ticket-%d-created@serviceanker.local>', $ticket->id);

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
