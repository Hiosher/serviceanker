<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\DTOs\EnqueueMailDto;
use App\Enums\NotificationEvent;
use App\Events\Contracts\EventListenerInterface;
use App\Events\ProcurementClarificationAnsweredEvent;
use App\Events\ProcurementClarificationRequestedEvent;
use App\Events\ProcurementCompletedEvent;
use App\Events\ProcurementGateAssignedEvent;
use App\Events\ProcurementRejectedEvent;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use App\Models\User;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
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

            $subject = sprintf('[%s] Prüf-Gate zugewiesen: %s (%s)', $procurement->requestNumber, $gate->gateTitle, $procurement->applicationName);
            $body = implode("\n", [
                "Hallo {$user->fullName()},",
                "",
                "im Anwendungsbeschaffungsverfahren {$procurement->requestNumber} ({$procurement->applicationName} - {$procurement->vendorName}) wurde dir oder deiner Organisationseinheit ein Prüf-Gate zur Bearbeitung zugewiesen:",
                "",
                "Vorgangsnummer: {$procurement->requestNumber}",
                "Anwendung:      {$procurement->applicationName}",
                "Hersteller:     {$procurement->vendorName}",
                "Prüfphase:      {$gate->stageTitle}",
                "Prüf-Gate:      {$gate->gateTitle}",
                "Status:         {$gate->status->label()}",
                "Antragsteller:  " . ($procurement->requesterName ?? '–'),
                "",
                "Bitte öffne den folgenden Link, um das Prüfformular auszufüllen und dein Votum abzugeben:",
                $gateUrl,
                "",
                "-- ",
                "ServiceAnker IT-Governance & Anwendungsbeschaffung",
            ]);

            $messageId = sprintf('<proc-%d-gate-%d-%s-%d@serviceanker.local>', $procurement->id, $gate->id, $event->occurredAt->format('U'), $user->id);

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $user->email,
                recipientName:   $user->fullName(),
                subject:         $subject,
                bodyText:        $body,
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

        $subject = sprintf('[%s] Rückfrage zu deinem Beschaffungsantrag: %s', $procurement->requestNumber, $gate->gateTitle);
        $body = implode("\n", [
            "Hallo {$requester->fullName()},",
            "",
            "zu deinem Anwendungsbeschaffungsantrag {$procurement->requestNumber} ({$procurement->applicationName}) liegt eine Rückfrage aus der Fachprüfung vor:",
            "",
            "Vorgangsnummer: {$procurement->requestNumber}",
            "Anwendung:      {$procurement->applicationName}",
            "Prüfphase:      {$gate->stageTitle}",
            "Prüf-Gate:      {$gate->gateTitle}",
            "Gestellt von:   " . ($clarification->requestedByName ?? 'Fachprüfer'),
            "",
            "Rückfrage:",
            $clarification->question,
            "",
            "Bitte beantworte die Rückfrage über folgenden Link, damit das Prüfverfahren fortgesetzt werden kann:",
            $gateUrl,
            "",
            "-- ",
            "ServiceAnker IT-Governance & Anwendungsbeschaffung",
        ]);

        $messageId = sprintf('<proc-%d-clarification-%d-%s@serviceanker.local>', $procurement->id, $clarification->id, $event->occurredAt->format('U'));

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        null,
            recipientEmail:  $requester->email,
            recipientName:   $requester->fullName(),
            subject:         $subject,
            bodyText:        $body,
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

        $subject = sprintf('[%s] Rückfrage beantwortet: %s (%s)', $procurement->requestNumber, $gate->gateTitle, $procurement->applicationName);
        $body = implode("\n", [
            "Hallo {$reviewer->fullName()},",
            "",
            "der Antragsteller hat die offene Rückfrage im Prüf-Gate „{$gate->gateTitle}“ für den Beschaffungsantrag {$procurement->requestNumber} ({$procurement->applicationName}) beantwortet:",
            "",
            "Vorgangsnummer: {$procurement->requestNumber}",
            "Anwendung:      {$procurement->applicationName}",
            "Antragsteller:  " . ($procurement->requesterName ?? '–'),
            "",
            "Ursprüngliche Rückfrage:",
            $clarification->question,
            "",
            "Antwort des Antragstellers:",
            (string) ($clarification->answer ?? '–'),
            "",
            "Du kannst das Prüf-Gate nun über folgenden Link weiter bearbeiten:",
            $gateUrl,
            "",
            "-- ",
            "ServiceAnker IT-Governance & Anwendungsbeschaffung",
        ]);

        $messageId = sprintf('<proc-%d-clarification-ans-%d-%s@serviceanker.local>', $procurement->id, $clarification->id, $event->occurredAt->format('U'));

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        null,
            recipientEmail:  $reviewer->email,
            recipientName:   $reviewer->fullName(),
            subject:         $subject,
            bodyText:        $body,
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
                $subject = sprintf('[%s] Beschaffungsantrag freigegeben: %s', $procurement->requestNumber, $procurement->applicationName);
                $body = implode("\n", [
                    "Hallo {$requester->fullName()},",
                    "",
                    "dein Anwendungsbeschaffungsantrag {$procurement->requestNumber} ({$procurement->applicationName} - {$procurement->vendorName}) wurde erfolgreich durch alle Prüfinstanzen freigegeben und abgeschlossen.",
                    "",
                    "Status:                " . $procurement->status->label(),
                    "Verbindliche Auflagen: " . ($procurement->compiledConditionsText ?? 'Keine besonderen Auflagen'),
                    "",
                    "Das vollständige Freigabedossier sowie die Dokumentation stehen im ServiceAnker-Portal zum Abruf bereit:",
                    $procUrl,
                    "",
                    "-- ",
                    "ServiceAnker IT-Governance & Anwendungsbeschaffung",
                ]);

                $messageId = sprintf('<proc-%d-completed-req-%s@serviceanker.local>', $procurement->id, $event->occurredAt->format('U'));

                $this->slaRepository->enqueueMail(new EnqueueMailDto(
                    ticketId:        null,
                    recipientEmail:  $requester->email,
                    recipientName:   $requester->fullName(),
                    subject:         $subject,
                    bodyText:        $body,
                    eventName:       'procurement.completed',
                    messageIdHeader: $messageId,
                    serviceCenterId: $procurement->serviceCenterId,
                ), $event->occurredAt);
            }
        }

        // 2. Definierte Abschluss-Verteiler (z. B. Einkauf, Controlling) informieren
        foreach ($procurement->completionRecipients as $email) {
            $email = trim((string) $email);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            // Falls bereits an Requester mit identischer Mailadresse gesendet, Duplikat vermeiden
            if ($requester !== null && strcasecmp($requester->email, $email) === 0) {
                continue;
            }

            $subject = sprintf('[%s] Freigabedossier Anwendungsbeschaffung: %s (%s)', $procurement->requestNumber, $procurement->applicationName, $procurement->vendorName);
            $body = implode("\n", [
                "Sehr geehrte Damen und Herren,",
                "",
                "das Anwendungsbeschaffungsverfahren {$procurement->requestNumber} ({$procurement->applicationName} - {$procurement->vendorName}) wurde erfolgreich durch alle Prüfinstanzen freigegeben und abgeschlossen.",
                "",
                "Vorgangsnummer:        {$procurement->requestNumber}",
                "Anwendung:             {$procurement->applicationName}",
                "Hersteller:            {$procurement->vendorName}",
                "Status:                " . $procurement->status->label(),
                "Antragsteller:         " . ($procurement->requesterName ?? '–'),
                "Verbindliche Auflagen: " . ($procurement->compiledConditionsText ?? 'Keine besonderen Auflagen'),
                "",
                "Das vollständige Freigabedossier steht im ServiceAnker-Portal zum Abruf bereit:",
                $procUrl,
                "",
                "-- ",
                "ServiceAnker IT-Governance & Anwendungsbeschaffung",
            ]);

            $messageId = sprintf('<proc-%d-completed-dist-%s-%d@serviceanker.local>', $procurement->id, $event->occurredAt->format('U'), abs(crc32($email)));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $email,
                recipientName:   null,
                subject:         $subject,
                bodyText:        $body,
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

        $subject = sprintf('[%s] Beschaffungsantrag abgelehnt: %s', $procurement->requestNumber, $procurement->applicationName);
        $body = implode("\n", [
            "Hallo {$requester->fullName()},",
            "",
            "dein Anwendungsbeschaffungsantrag {$procurement->requestNumber} ({$procurement->applicationName} - {$procurement->vendorName}) wurde leider abgelehnt.",
            "",
            "Vorgangsnummer: {$procurement->requestNumber}",
            "Anwendung:      {$procurement->applicationName}",
            "Hersteller:     {$procurement->vendorName}",
            "Status:         " . $procurement->status->label(),
            "",
            "Begründung / Kommentar:",
            (string) ($event->reason ?? '– Keine Begründung angegeben –'),
            "",
            "Details zum Prüfverlauf findest du im ServiceAnker-Portal:",
            $procUrl,
            "",
            "-- ",
            "ServiceAnker IT-Governance & Anwendungsbeschaffung",
        ]);

        $messageId = sprintf('<proc-%d-rejected-%s@serviceanker.local>', $procurement->id, $event->occurredAt->format('U'));

        $this->slaRepository->enqueueMail(new EnqueueMailDto(
            ticketId:        null,
            recipientEmail:  $requester->email,
            recipientName:   $requester->fullName(),
            subject:         $subject,
            bodyText:        $body,
            eventName:       'procurement.rejected',
            messageIdHeader: $messageId,
            serviceCenterId: $procurement->serviceCenterId,
        ), $event->occurredAt);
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
                $stmt = $this->pdo->prepare('
                    SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE u.is_active = 1 AND (r.slug = :role OR r.base_role = :role)
                ');
                $stmt->execute([':role' => $value]);
                $users = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $users[] = UserRepository::hydrateUser($row);
                }
                return $users;
            }

            if ($type === 'group') {
                $stmt = $this->pdo->prepare('
                    SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    JOIN custom_group_members cgm ON cgm.user_id = u.id
                    JOIN custom_groups cg ON cg.id = cgm.group_id
                    WHERE u.is_active = 1 AND (cg.id = :grp OR cg.slug = :grp OR cg.name = :grp)
                ');
                $stmt->execute([':grp' => $value]);
                $users = [];
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $users[] = UserRepository::hydrateUser($row);
                }
                return $users;
            }

            if ($type === 'position') {
                $stmt = $this->pdo->prepare('
                    SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.base_role, r.is_system
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    JOIN irm_position_assignments pa ON pa.user_id = u.id
                    JOIN irm_positions p ON p.id = pa.position_id
                    WHERE u.is_active = 1 AND (p.id = :pos OR p.code = :pos OR p.name = :pos)
                ');
                $stmt->execute([':pos' => $value]);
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
