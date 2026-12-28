<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\Core\Translator;
use App\DTOs\EnqueueMailDto;
use App\Enums\NotificationEvent;
use App\Enums\SystemEmailTemplate;
use App\Enums\UserRole;
use App\Events\Contracts\EventListenerInterface;
use App\Events\ProcurementClarificationAnsweredEvent;
use App\Events\ProcurementClarificationRequestedEvent;
use App\Events\ProcurementCompletedEvent;
use App\Events\ProcurementEmailReceivedEvent;
use App\Events\ProcurementGateAssignedEvent;
use App\Events\ProcurementRejectedEvent;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\User;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use App\Services\EmailTemplateService;
use App\Services\LocaleService;
use App\Services\NotificationPreferenceService;
use PDO;
use Throwable;

/**
 * Observer-Listener für Beschaffungs-Benachrichtigungen (F-048):
 * Reiht ausgehende E-Mails bei Gate-Aktivierung, Rückfragen, Freigabe
 * und Ablehnung asynchron in die Mail-Queue (`mail_queue`) ein.
 */
final readonly class QueueProcurementNotificationMailListener implements EventListenerInterface
{
    public function __construct(
        private SlaRepository $slaRepository,
        private UserRepository $userRepository,
        private PDO $pdo,
        private ?NotificationPreferenceService $notificationPreferenceService = null,
        private ?EmailTemplateService $emailTemplateService = null,
        private ?LocaleService $localeService = null,
    ) {}

    public function handle(object $event): void
    {
        if ($event instanceof ProcurementGateAssignedEvent) {
            $this->queueGateAssignedMail($event);
            return;
        }

        if ($event instanceof ProcurementClarificationRequestedEvent) {
            $this->queueClarificationRequestedMail($event);
            return;
        }

        if ($event instanceof ProcurementClarificationAnsweredEvent) {
            $this->queueClarificationAnsweredMail($event);
            return;
        }

        if ($event instanceof ProcurementCompletedEvent) {
            $this->queueCompletedMail($event);
            return;
        }

        if ($event instanceof ProcurementRejectedEvent) {
            $this->queueRejectedMail($event);
            return;
        }

        if ($event instanceof ProcurementEmailReceivedEvent) {
            $this->queueEmailReceivedMail($event);
            return;
        }
    }

    private function getBaseUrl(): string
    {
        return rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost:8080'), '/');
    }

    private function queueGateAssignedMail(ProcurementGateAssignedEvent $event): void
    {
        $procurement = $event->procurement;
        $gate        = $event->gate;
        $recipients  = $this->resolveUsersForGate($gate, $procurement);

        $baseUrl = $this->getBaseUrl();
        $gateUrl = "{$baseUrl}/procurement/{$procurement->id}#gate-{$gate->id}";

        foreach ($recipients as $user) {
            if (!$user->isActive) {
                continue;
            }

            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($user->id, NotificationEvent::PROCUREMENT_GATE_ASSIGNED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($user->locale);
            $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($user, $procurement, $gate, $gateUrl, $targetLocale): array {
                $vars = [
                    'recipient_name'   => $user->fullName(),
                    'request_number'   => $procurement->requestNumber,
                    'application_name' => $procurement->applicationName,
                    'vendor_name'      => $procurement->vendorName,
                    'stage_title'      => $gate->stageTitle,
                    'gate_title'       => $gate->gateTitle,
                    'gate_status'      => $gate->status->label(),
                    'requester_name'   => $procurement->requesterName ?? '–',
                    'gate_url'         => $gateUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::PROCUREMENT_GATE_ASSIGNED, $vars, $procurement->serviceCenterId, $targetLocale);
            });
            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = sprintf('<proc-%d-gate-%d-%s-%d@serviceanker.local>', $procurement->id, $gate->id, $event->occurredAt->format('U'), $user->id);

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $user->email,
                recipientName:   $user->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'procurement.gate_assigned',
                messageIdHeader: $messageId,
                serviceCenterId: $procurement->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueClarificationRequestedMail(ProcurementClarificationRequestedEvent $event): void
    {
        $procurement   = $event->procurement;
        $gate          = $event->gate;
        $clarification = $event->clarification;

        $requester = $this->userRepository->findById($procurement->requesterUserId);
        if ($requester === null || !$requester->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED)) {
            return;
        }

        $baseUrl = $this->getBaseUrl();
        $gateUrl = "{$baseUrl}/procurement/{$procurement->id}#gate-{$gate->id}";

        $targetLocale = $this->resolveRecipientLocale($requester->locale);
        $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($requester, $procurement, $gate, $clarification, $gateUrl, $targetLocale): array {
            $vars = [
                'recipient_name'    => $requester->fullName(),
                'request_number'    => $procurement->requestNumber,
                'application_name'  => $procurement->applicationName,
                'stage_title'       => $gate->stageTitle,
                'gate_title'        => $gate->gateTitle,
                'requested_by_name' => $clarification->requestedByName ?? Translator::trans('emails.runtime.procurement_reviewer_fallback'),
                'question'          => $clarification->question,
                'gate_url'          => $gateUrl,
            ];

            return $this->renderTemplate(SystemEmailTemplate::PROCUREMENT_CLARIFICATION_REQUESTED, $vars, $procurement->serviceCenterId, $targetLocale);
        });
        if (!$rendered['shouldSend']) {
            return;
        }

        $messageId = sprintf('<proc-%d-clarification-%d-%s@serviceanker.local>', $procurement->id, $clarification->id, $event->occurredAt->format('U'));

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        null,
            recipientEmail:  $requester->email,
            recipientName:   $requester->fullName(),
            subject:         $rendered['subject'],
            bodyText:        $rendered['body'],
            eventName:       'procurement.clarification_requested',
            messageIdHeader: $messageId,
            serviceCenterId: $procurement->serviceCenterId,
        ), $event->occurredAt);
    }

    private function queueClarificationAnsweredMail(ProcurementClarificationAnsweredEvent $event): void
    {
        $procurement   = $event->procurement;
        $gate          = $event->gate;
        $clarification = $event->clarification;

        // Empfänger: Der Prüfer, der die Rückfrage gestellt hat
        $reviewer = $this->userRepository->findById($clarification->requestedByUserId);
        if ($reviewer === null || !$reviewer->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($reviewer->id, NotificationEvent::PROCUREMENT_CLARIFICATION_ANSWERED)) {
            return;
        }

        $baseUrl = $this->getBaseUrl();
        $gateUrl = "{$baseUrl}/procurement/{$procurement->id}#gate-{$gate->id}";

        $targetLocale = $this->resolveRecipientLocale($reviewer->locale);
        $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($reviewer, $procurement, $gate, $clarification, $gateUrl, $targetLocale): array {
            $vars = [
                'recipient_name'   => $reviewer->fullName(),
                'request_number'   => $procurement->requestNumber,
                'application_name' => $procurement->applicationName,
                'gate_title'       => $gate->gateTitle,
                'requester_name'   => $procurement->requesterName ?? '–',
                'question'         => $clarification->question,
                'answer'           => (string) ($clarification->answer ?? '–'),
                'gate_url'         => $gateUrl,
            ];

            return $this->renderTemplate(SystemEmailTemplate::PROCUREMENT_CLARIFICATION_ANSWERED, $vars, $procurement->serviceCenterId, $targetLocale);
        });
        if (!$rendered['shouldSend']) {
            return;
        }

        $messageId = sprintf('<proc-%d-clarification-ans-%d-%s@serviceanker.local>', $procurement->id, $clarification->id, $event->occurredAt->format('U'));

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        null,
            recipientEmail:  $reviewer->email,
            recipientName:   $reviewer->fullName(),
            subject:         $rendered['subject'],
            bodyText:        $rendered['body'],
            eventName:       'procurement.clarification_answered',
            messageIdHeader: $messageId,
            serviceCenterId: $procurement->serviceCenterId,
        ), $event->occurredAt);
    }

    private function queueCompletedMail(ProcurementCompletedEvent $event): void
    {
        $procurement = $event->procurement;
        $baseUrl     = $this->getBaseUrl();
        $procUrl     = "{$baseUrl}/procurement/{$procurement->id}";

        // 1. Antragsteller informieren
        $requester = $this->userRepository->findById($procurement->requesterUserId);
        if ($requester !== null && $requester->isActive) {
            $sendRequester = $this->notificationPreferenceService === null
                || $this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::PROCUREMENT_COMPLETED);

            if ($sendRequester) {
                $reqLocale = $this->resolveRecipientLocale($requester->locale);
                $rendered  = LocaleContext::runWithLocale($reqLocale, function () use ($requester, $procurement, $procUrl, $reqLocale): array {
                    $vars = [
                        'recipient_name'     => $requester->fullName(),
                        'request_number'     => $procurement->requestNumber,
                        'application_name'   => $procurement->applicationName,
                        'vendor_name'        => $procurement->vendorName,
                        'procurement_status' => $procurement->status->label(),
                        'conditions_text'    => $procurement->compiledConditionsText ?? Translator::trans('emails.runtime.procurement_no_conditions'),
                        'procurement_url'    => $procUrl,
                    ];

                    return $this->renderTemplate(SystemEmailTemplate::PROCUREMENT_COMPLETED, $vars, $procurement->serviceCenterId, $reqLocale);
                });
                if ($rendered['shouldSend']) {
                    $messageId = sprintf('<proc-%d-completed-req-%s@serviceanker.local>', $procurement->id, $event->occurredAt->format('U'));

                    $this->slaRepository->enqueueMail(new EnqueueMailDto(
                        ticketId:        null,
                        recipientEmail:  $requester->email,
                        recipientName:   $requester->fullName(),
                        subject:         $rendered['subject'],
                        bodyText:        $rendered['body'],
                        eventName:       'procurement.completed',
                        messageIdHeader: $messageId,
                        serviceCenterId: $procurement->serviceCenterId,
                    ), $event->occurredAt);
                }
            }
        }

        // 2. Definierte Abschluss-Verteiler (z. B. Einkauf, Controlling) einheitlich in Instanz-Standardsprache (F-074 §5.2)
        $distLocale   = $this->resolveInstanceDefaultLocale();
        $distRendered = LocaleContext::runWithLocale($distLocale, function () use ($procurement, $procUrl, $distLocale): array {
            $distVars = [
                'request_number'     => $procurement->requestNumber,
                'application_name'   => $procurement->applicationName,
                'vendor_name'        => $procurement->vendorName,
                'procurement_status' => $procurement->status->label(),
                'requester_name'     => $procurement->requesterName ?? '–',
                'conditions_text'    => $procurement->compiledConditionsText ?? Translator::trans('emails.runtime.procurement_no_conditions'),
                'procurement_url'    => $procUrl,
            ];

            return $this->renderTemplate(SystemEmailTemplate::PROCUREMENT_COMPLETED_DISTRIBUTION, $distVars, $procurement->serviceCenterId, $distLocale);
        });
        if (!$distRendered['shouldSend']) {
            return;
        }

        foreach ($procurement->completionRecipients as $email) {
            $email = trim((string) $email);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            // Falls bereits an Requester mit identischer Mailadresse gesendet, Duplikat vermeiden
            if ($requester !== null && strcasecmp($requester->email, $email) === 0) {
                continue;
            }

            $messageId = sprintf('<proc-%d-completed-dist-%s-%d@serviceanker.local>', $procurement->id, $event->occurredAt->format('U'), abs(crc32($email)));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $email,
                recipientName:   null,
                subject:         $distRendered['subject'],
                bodyText:        $distRendered['body'],
                eventName:       'procurement.completed',
                messageIdHeader: $messageId,
                serviceCenterId: $procurement->serviceCenterId,
            ), $event->occurredAt);
        }
    }

    private function queueRejectedMail(ProcurementRejectedEvent $event): void
    {
        $procurement = $event->procurement;
        $requester   = $this->userRepository->findById($procurement->requesterUserId);
        if ($requester === null || !$requester->isActive) {
            return;
        }

        if ($this->notificationPreferenceService !== null
            && !$this->notificationPreferenceService->shouldSendEmail($requester->id, NotificationEvent::PROCUREMENT_REJECTED)) {
            return;
        }

        $baseUrl = $this->getBaseUrl();
        $procUrl = "{$baseUrl}/procurement/{$procurement->id}";

        $targetLocale = $this->resolveRecipientLocale($requester->locale);
        $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($requester, $procurement, $event, $procUrl, $targetLocale): array {
            $vars = [
                'recipient_name'     => $requester->fullName(),
                'request_number'     => $procurement->requestNumber,
                'application_name'   => $procurement->applicationName,
                'vendor_name'        => $procurement->vendorName,
                'procurement_status' => $procurement->status->label(),
                'rejection_reason'   => (string) ($event->reason ?? Translator::trans('emails.runtime.procurement_no_rejection')),
                'procurement_url'    => $procUrl,
            ];

            return $this->renderTemplate(SystemEmailTemplate::PROCUREMENT_REJECTED, $vars, $procurement->serviceCenterId, $targetLocale);
        });
        if (!$rendered['shouldSend']) {
            return;
        }

        $messageId = sprintf('<proc-%d-rejected-%s@serviceanker.local>', $procurement->id, $event->occurredAt->format('U'));

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        null,
            recipientEmail:  $requester->email,
            recipientName:   $requester->fullName(),
            subject:         $rendered['subject'],
            bodyText:        $rendered['body'],
            eventName:       'procurement.rejected',
            messageIdHeader: $messageId,
            serviceCenterId: $procurement->serviceCenterId,
        ), $event->occurredAt);
    }

    private function queueEmailReceivedMail(ProcurementEmailReceivedEvent $event): void
    {
        $procurement = $event->procurement;
        $email       = $event->email;

        /** @var array<int, User> $recipientsById */
        $recipientsById = [];

        // 1. Thread-Antwort: ursprünglicher Absender + ggf. verknüpftes Gate
        if ($event->parentSentByUserId !== null && $event->parentSentByUserId > 0) {
            $sender = $this->userRepository->findById($event->parentSentByUserId);
            if ($sender !== null && $sender->isActive) {
                $recipientsById[$sender->id] = $sender;
            }
        }

        if ($event->gate !== null) {
            foreach ($this->resolveUsersForGate($event->gate, $procurement) as $u) {
                if ($u->isActive) {
                    $recipientsById[$u->id] = $u;
                }
            }
        }

        // 2. Kein Thread-Kontext: aktuell offene Gate-Prüfer (Fallback: Antragsteller)
        if ($recipientsById === []) {
            try {
                $gateRepo = new AppProcurementGateRepository($this->pdo);
                foreach ($gateRepo->findByProcurementId($procurement->id) as $gate) {
                    if (in_array($gate->status->value, ['pending', 'in_progress', 'clarification_requested'], true)) {
                        foreach ($this->resolveUsersForGate($gate, $procurement) as $u) {
                            if ($u->isActive) {
                                $recipientsById[$u->id] = $u;
                            }
                        }
                    }
                }
            } catch (Throwable) {
                // In Minimaltests ohne Gate-Tabelle Fallback nutzen
            }
        }

        if (!$event->isInternal && !$email->isInternal && $recipientsById === []) {
            $requester = $this->userRepository->findById($procurement->requesterUserId);
            if ($requester !== null && $requester->isActive) {
                $recipientsById[$requester->id] = $requester;
            }
        }

        if ($recipientsById === []) {
            return;
        }

        $baseUrl = $this->getBaseUrl();
        $procUrl = "{$baseUrl}/app-procurement/{$procurement->id}#procurement-emails";

        $bodyTrimmed = trim($email->bodyText);
        $excerpt = function_exists('mb_strlen') && mb_strlen($bodyTrimmed) > 500
            ? mb_substr($bodyTrimmed, 0, 500) . ' ...'
            : (strlen($bodyTrimmed) > 500 ? substr($bodyTrimmed, 0, 500) . ' ...' : $bodyTrimmed);

        $senderLower = strtolower(trim($email->fromEmail));

        foreach ($recipientsById as $user) {
            // Niemanden über seine eigene E-Mail benachrichtigen
            if (strtolower(trim($user->email)) === $senderLower) {
                continue;
            }
            // Interne Dritt-Mails (F-118) niemals an reine Antragsteller benachrichtigen
            if (($event->isInternal || $email->isInternal) && $user->id === $procurement->requesterUserId && $user->role === UserRole::REQUESTER) {
                continue;
            }

            if ($this->notificationPreferenceService !== null
                && !$this->notificationPreferenceService->shouldSendEmail($user->id, NotificationEvent::PROCUREMENT_EMAIL_RECEIVED)) {
                continue;
            }

            $targetLocale = $this->resolveRecipientLocale($user->locale);
            $rendered     = LocaleContext::runWithLocale($targetLocale, function () use ($user, $procurement, $email, $excerpt, $event, $procUrl, $targetLocale): array {
                $attachmentsInfo = $event->importedAttachmentNames !== []
                    ? Translator::trans('emails.runtime.procurement_attachments_info', [
                        'count' => count($event->importedAttachmentNames),
                        'names' => implode(', ', $event->importedAttachmentNames),
                    ])
                    : '';

                $vars = [
                    'recipient_name'   => $user->fullName(),
                    'request_number'   => $procurement->requestNumber,
                    'application_name' => $procurement->applicationName,
                    'vendor_name'      => $procurement->vendorName,
                    'sender_email'     => $email->fromEmail,
                    'sender_display'   => $email->formattedSender(),
                    'email_subject'    => $email->subject,
                    'email_excerpt'    => $excerpt,
                    'gate_title'       => $event->gate?->gateTitle ?? '',
                    'attachments_info' => $attachmentsInfo,
                    'procurement_url'  => $procUrl,
                ];

                return $this->renderTemplate(SystemEmailTemplate::PROCUREMENT_EMAIL_RECEIVED, $vars, $procurement->serviceCenterId, $targetLocale);
            });
            if (!$rendered['shouldSend']) {
                continue;
            }

            $messageId = sprintf('<proc-%d-email-rcvd-%d-%s-%d@serviceanker.local>', $procurement->id, $email->id, $event->occurredAt->format('U'), $user->id);

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $user->email,
                recipientName:   $user->fullName(),
                subject:         $rendered['subject'],
                bodyText:        $rendered['body'],
                eventName:       'procurement.email_received',
                messageIdHeader: $messageId,
                serviceCenterId: $procurement->serviceCenterId,
            ), $event->occurredAt);
        }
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

    /**
     * @return list<User>
     */
    private function resolveUsersForGate(AppProcurementGateInstance $gate, AppProcurementRequest $procurement): array
    {
        $type  = $gate->assigneeType;
        $value = trim($gate->assigneeValue);

        try {
            if ($type === 'user') {
                $uid = (int) $value;
                if ($uid > 0) {
                    $u = $this->userRepository->findById($uid);
                    return $u !== null && $u->isActive ? [$u] : [];
                }
            }

            if ($type === 'requester') {
                $u = $this->userRepository->findById($procurement->requesterUserId);
                return $u !== null && $u->isActive ? [$u] : [];
            }

            if ($type === 'role') {
                // Eindeutige benannte PDO-Parameter für ATTR_EMULATE_PREPARES=false (ARCH-02)
                $stmt = $this->pdo->prepare('
                    SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE u.is_active = 1 AND (r.slug = :role_slug OR r.base_role = :role_base)
                ');
                $stmt->execute([
                    ':role_slug' => $value,
                    ':role_base' => $value,
                ]);
                $users = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $users[] = UserRepository::hydrateUser($row);
                }
                return $users;
            }

            if ($type === 'group') {
                // Getrennte Integer-/String-Pfade verhindern PgSQL-/SQLSrv-Typfehler und doppelte PDO-Parameter (ARCH-02)
                if (ctype_digit($value) && (int) $value > 0) {
                    $stmt = $this->pdo->prepare('
                        SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                        FROM users u
                        JOIN roles r ON r.id = u.role_id
                        JOIN custom_group_members cgm ON cgm.user_id = u.id
                        JOIN custom_groups cg ON cg.id = cgm.group_id
                        WHERE u.is_active = 1 AND (cg.id = :grp_id OR cg.slug = :grp_slug OR cg.name = :grp_name)
                    ');
                    $stmt->execute([
                        ':grp_id'   => (int) $value,
                        ':grp_slug' => $value,
                        ':grp_name' => $value,
                    ]);
                } else {
                    $stmt = $this->pdo->prepare('
                        SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                        FROM users u
                        JOIN roles r ON r.id = u.role_id
                        JOIN custom_group_members cgm ON cgm.user_id = u.id
                        JOIN custom_groups cg ON cg.id = cgm.group_id
                        WHERE u.is_active = 1 AND (cg.slug = :grp_slug OR cg.name = :grp_name)
                    ');
                    $stmt->execute([
                        ':grp_slug' => $value,
                        ':grp_name' => $value,
                    ]);
                }
                $users = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $users[] = UserRepository::hydrateUser($row);
                }
                return $users;
            }

            if ($type === 'position') {
                // Reale IRM-Stellentabellen (`user_positions` / `org_positions`) + eindeutige PDO-Parameter (ARCH-02 / ARCH-03)
                $todayUtc = gmdate('Y-m-d');
                if (ctype_digit($value) && (int) $value > 0) {
                    $stmt = $this->pdo->prepare('
                        SELECT DISTINCT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                        FROM users u
                        JOIN roles r ON r.id = u.role_id
                        JOIN user_positions up ON up.user_id = u.id
                        JOIN org_positions p ON p.id = up.position_id
                        WHERE u.is_active = 1
                          AND p.is_active = 1
                          AND up.valid_from <= :today_from
                          AND (up.valid_until IS NULL OR up.valid_until >= :today_until)
                          AND (p.id = :pos_id OR p.code = :pos_code OR p.name = :pos_name)
                    ');
                    $stmt->execute([
                        ':today_from'  => $todayUtc,
                        ':today_until' => $todayUtc,
                        ':pos_id'      => (int) $value,
                        ':pos_code'    => $value,
                        ':pos_name'    => $value,
                    ]);
                } else {
                    $stmt = $this->pdo->prepare('
                        SELECT DISTINCT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                        FROM users u
                        JOIN roles r ON r.id = u.role_id
                        JOIN user_positions up ON up.user_id = u.id
                        JOIN org_positions p ON p.id = up.position_id
                        WHERE u.is_active = 1
                          AND p.is_active = 1
                          AND up.valid_from <= :today_from
                          AND (up.valid_until IS NULL OR up.valid_until >= :today_until)
                          AND (p.code = :pos_code OR p.name = :pos_name)
                    ');
                    $stmt->execute([
                        ':today_from'  => $todayUtc,
                        ':today_until' => $todayUtc,
                        ':pos_code'    => $value,
                        ':pos_name'    => $value,
                    ]);
                }
                $users = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $users[] = UserRepository::hydrateUser($row);
                }
                return $users;
            }

            if ($type === 'service_center') {
                $scId = is_numeric($value) && ((int) $value) > 0 ? (int) $value : $procurement->serviceCenterId;
                if ($scId !== null && $scId > 0) {
                    $stmt = $this->pdo->prepare('
                        SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                        FROM users u
                        JOIN roles r ON r.id = u.role_id
                        JOIN service_center_users scu ON scu.user_id = u.id
                        WHERE u.is_active = 1 AND scu.service_center_id = :sc_id
                    ');
                    $stmt->execute([':sc_id' => $scId]);
                    $users = [];
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $users[] = UserRepository::hydrateUser($row);
                    }
                    return $users;
                }
            }
        } catch (Throwable) {
            // Bei isolierten Unit-Tests oder fehlenden Tabellen tolerieren
        }

        return [];
    }
}
