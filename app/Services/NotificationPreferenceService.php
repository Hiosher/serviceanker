<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\NotificationPreferenceItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveNotificationPreferencesDto;
use App\DTOs\UserNotificationPreferencesDto;
use App\Enums\NotificationEvent;
use App\Enums\NotificationPreset;
use App\Repositories\AuditLogRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Service für das modulare Benachrichtigungs- und E-Mail-Präferenzmanagement (F-038 / F-065).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Sicherheitsrelevante Pflichtbenachrichtigungen (`isMandatory()`) sind niemals abwählbar.
 * - Ereignisse deaktivierter Module werden in den Benutzer-Präferenzen ausgeblendet; beim Speichern
 *   bleiben bereits persistierte DB-Einstellungen für vorübergehend deaktivierte Module erhalten.
 */
final readonly class NotificationPreferenceService
{
    public function __construct(
        private NotificationPreferenceRepository $preferenceRepository,
        private UserRepository $userRepository,
        private AuditLogRepository $auditLogRepository,
        private PDO $pdo,
        private ?ModuleManagementService $moduleService = null,
    ) {}

    /**
     * Prüft, ob für einen bestimmten Benutzer und ein Ereignis eine E-Mail versendet werden soll.
     */
    public function shouldSendEmail(int $userId, NotificationEvent|string $event): bool
    {
        $eventEnum = is_string($event) ? NotificationEvent::tryFrom($event) : $event;

        // Sicherheitsrelevante Systemmails dürfen niemals abgewählt werden
        if ($eventEnum !== null && $eventEnum->isMandatory()) {
            return true;
        }

        $eventKey = $eventEnum?->value ?? (string) $event;

        // 1. Individuell gespeicherte Präferenz des Benutzers prüfen
        $custom = $this->preferenceRepository->isEmailEnabled($userId, $eventKey);
        if ($custom !== null) {
            return $custom;
        }

        // 2. Falls keine Einstellung hinterlegt ist: Rollenbasierten Default ermitteln
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            return false;
        }

        return $this->getDefaultPreferenceForRole($user->role->value, $eventKey);
    }

    /**
     * Lädt die vollständige Konfiguration für das Benutzerprofil (gefiltert nach aktiven Modulen & Rolle/Berechtigungen, F-065 / F-093).
     *
     * @param list<string> $userPermissions
     */
    public function getPreferencesForUser(int $userId, array $userPermissions = []): UserNotificationPreferencesDto
    {
        $user = $this->userRepository->findById($userId);
        $roleSlug = $user?->role->value ?? 'requester';

        $storedPreferences = $this->preferenceRepository->findByUserId($userId);

        $items = [];
        $categories = [];

        foreach (NotificationEvent::cases() as $event) {
            if (!$this->isEventModuleActive($event)) {
                continue;
            }
            if (!$this->isEventRelevantForUser($event, $roleSlug, $userPermissions)) {
                continue;
            }

            $key = $event->value;
            $catKey = $event->categoryKey();

            if (!isset($categories[$catKey])) {
                $categories[$catKey] = [
                    'label' => $event->categoryLabel(),
                    'items' => [],
                ];
            }

            $emailEnabled = $event->isMandatory()
                ? true
                : ($storedPreferences[$key] ?? $this->getDefaultPreferenceForRole($roleSlug, $key));

            $dto = new NotificationPreferenceItemDto(
                eventKey:      $key,
                emailEnabled:  $emailEnabled,
                label:         $event->label(),
                categoryKey:   $catKey,
                categoryLabel: $event->categoryLabel(),
                description:   $event->description(),
                isMandatory:   $event->isMandatory(),
            );

            $items[$key] = $dto;
            $categories[$catKey]['items'][] = $dto;
        }

        $preset = $this->detectActivePreset($items);

        return new UserNotificationPreferencesDto(
            userId:            $userId,
            preset:            $preset,
            items:             $items,
            groupedByCategory: $categories,
        );
    }

    /**
     * Speichert aktualisierte Benachrichtigungs-Präferenzen revisionssicher ab.
     */
    public function savePreferences(SaveNotificationPreferencesDto $dto): void
    {
        $oldStored = $this->preferenceRepository->findByUserId($dto->userId);
        $user = $this->userRepository->findById($dto->userId);
        $roleSlug = $user?->role->value ?? 'requester';

        $toSave = [];
        foreach (NotificationEvent::cases() as $event) {
            if ($event->isMandatory()) {
                $toSave[$event->value] = true;
                continue;
            }

            // F-065 / F-093: Für deaktivierte Module oder rollenfremde ausgeblendete Ereignisse bleiben bestehende DB-Präferenzen erhalten.
            if (!$this->isEventModuleActive($event) || !$this->isEventRelevantForUser($event, $roleSlug, $dto->userPermissions)) {
                if (array_key_exists($event->value, $oldStored)) {
                    $toSave[$event->value] = (bool) $oldStored[$event->value];
                }
                continue;
            }

            if (array_key_exists($event->value, $dto->preferences)) {
                $toSave[$event->value] = (bool) $dto->preferences[$event->value];
            } else {
                $toSave[$event->value] = false;
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->preferenceRepository->savePreferences($dto->userId, $toSave);

            $this->auditLogRepository->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'user',
                entityId:    $dto->userId,
                action:      'user_notification_preferences_updated',
                oldValues:   $oldStored,
                newValues:   [
                    'preferences' => $toSave,
                    'preset'      => $dto->preset?->value ?? 'custom',
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Liefert die Map von Event-Schlüsseln für ein Preset.
     *
     * @return array<string, bool>
     */
    public function getPresetMap(NotificationPreset $preset): array
    {
        $map = [];
        foreach (NotificationEvent::cases() as $event) {
            if ($event->isMandatory()) {
                $map[$event->value] = true;
                continue;
            }

            $map[$event->value] = match ($preset) {
                NotificationPreset::ALL => true,
                NotificationPreset::NONE => false,
                NotificationPreset::URGENT_ONLY => match ($event) {
                    NotificationEvent::TICKET_ASSIGNED,
                    NotificationEvent::TICKET_FOLLOW_UP_DUE,
                    NotificationEvent::TICKET_COLLABORATOR_ADDED,
                    NotificationEvent::TICKET_CO_REQUESTER_ADDED,
                    NotificationEvent::SLA_WARNING,
                    NotificationEvent::SLA_BREACHED,
                    NotificationEvent::APPROVAL_REQUESTED,
                    NotificationEvent::MAJOR_INCIDENT_BROADCAST,
                    NotificationEvent::PROCUREMENT_GATE_ASSIGNED,
                    NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED,
                    NotificationEvent::VULNERABILITY_CRITICAL_DETECTED,
                    NotificationEvent::VULNERABILITY_SLA_BREACHED,
                    NotificationEvent::VULNERABILITY_EXCEPTION_REQUESTED => true,
                    default => false,
                },
                NotificationPreset::MY_WORK => match ($event) {
                    NotificationEvent::TICKET_ASSIGNED,
                    NotificationEvent::TICKET_COMMENTED,
                    NotificationEvent::TICKET_CREATED,
                    NotificationEvent::TICKET_STATUS_CHANGED,
                    NotificationEvent::TICKET_AUTO_CLOSE_WARNING,
                    NotificationEvent::TICKET_AUTO_CLOSED,
                    NotificationEvent::TICKET_FOLLOW_UP_DUE,
                    NotificationEvent::TICKET_RECLASSIFIED,
                    NotificationEvent::TICKET_COLLABORATOR_ADDED,
                    NotificationEvent::TICKET_COLLABORATOR_COMPLETED,
                    NotificationEvent::TICKET_CO_REQUESTER_ADDED,
                    NotificationEvent::SLA_WARNING,
                    NotificationEvent::SLA_BREACHED,
                    NotificationEvent::APPROVAL_REQUESTED,
                    NotificationEvent::APPROVAL_DECIDED,
                    NotificationEvent::MAJOR_INCIDENT_BROADCAST,
                    NotificationEvent::PROCUREMENT_GATE_ASSIGNED,
                    NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED,
                    NotificationEvent::PROCUREMENT_CLARIFICATION_ANSWERED,
                    NotificationEvent::PROCUREMENT_COMPLETED,
                    NotificationEvent::PROCUREMENT_REJECTED,
                    NotificationEvent::PROCUREMENT_EMAIL_RECEIVED,
                    NotificationEvent::VULNERABILITY_CRITICAL_DETECTED,
                    NotificationEvent::VULNERABILITY_SLA_WARNING,
                    NotificationEvent::VULNERABILITY_SLA_BREACHED,
                    NotificationEvent::VULNERABILITY_EXCEPTION_REQUESTED,
                    NotificationEvent::VULNERABILITY_EXCEPTION_DECIDED,
                    NotificationEvent::VULNERABILITY_EXCEPTION_EXPIRING,
                    NotificationEvent::VULNERABILITY_REGRESSION_REOPENED => true,
                    default => false,
                },
                NotificationPreset::CUSTOM => false,
            };
        }

        return $map;
    }

    /**
     * Ermittelt den System-Standardwert für ein Ereignis basierend auf der ITIL-Rolle.
     */
    public function getDefaultPreferenceForRole(string $roleSlug, string $eventKey): bool
    {
        $event = NotificationEvent::tryFrom($eventKey);
        if ($event === null) {
            return false;
        }

        if ($event->isMandatory()) {
            return true;
        }

        return match ($roleSlug) {
            'agent' => match ($event) {
                NotificationEvent::TICKET_ASSIGNED,
                NotificationEvent::TICKET_FOLLOW_UP_DUE,
                NotificationEvent::TICKET_COMMENTED,
                NotificationEvent::TICKET_TRANSFERRED,
                NotificationEvent::TICKET_RECLASSIFIED,
                NotificationEvent::TICKET_COLLABORATOR_ADDED,
                NotificationEvent::TICKET_COLLABORATOR_COMPLETED,
                NotificationEvent::TICKET_CO_REQUESTER_ADDED,
                NotificationEvent::SLA_WARNING,
                NotificationEvent::SLA_BREACHED,
                NotificationEvent::APPROVAL_REQUESTED,
                NotificationEvent::APPROVAL_DECIDED,
                NotificationEvent::MAJOR_INCIDENT_BROADCAST,
                NotificationEvent::PROCUREMENT_GATE_ASSIGNED,
                NotificationEvent::PROCUREMENT_CLARIFICATION_ANSWERED,
                NotificationEvent::PROCUREMENT_EMAIL_RECEIVED,
                NotificationEvent::VULNERABILITY_CRITICAL_DETECTED,
                NotificationEvent::VULNERABILITY_SLA_WARNING,
                NotificationEvent::VULNERABILITY_SLA_BREACHED,
                NotificationEvent::VULNERABILITY_REGRESSION_REOPENED => true,
                default => false,
            },
            'teamlead', 'admin' => match ($event) {
                NotificationEvent::TICKET_ASSIGNED,
                NotificationEvent::TICKET_FOLLOW_UP_DUE,
                NotificationEvent::TICKET_COMMENTED,
                NotificationEvent::TICKET_TRANSFERRED,
                NotificationEvent::TICKET_RECLASSIFIED,
                NotificationEvent::TICKET_COLLABORATOR_ADDED,
                NotificationEvent::TICKET_COLLABORATOR_COMPLETED,
                NotificationEvent::TICKET_CO_REQUESTER_ADDED,
                NotificationEvent::SLA_WARNING,
                NotificationEvent::SLA_BREACHED,
                NotificationEvent::APPROVAL_REQUESTED,
                NotificationEvent::APPROVAL_DECIDED,
                NotificationEvent::CHANGE_CAB_REVIEW,
                NotificationEvent::CHANGE_DECIDED,
                NotificationEvent::MAJOR_INCIDENT_BROADCAST,
                NotificationEvent::CONTRACT_CANCELLATION_WARNING,
                NotificationEvent::PROCUREMENT_GATE_ASSIGNED,
                NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED,
                NotificationEvent::PROCUREMENT_CLARIFICATION_ANSWERED,
                NotificationEvent::PROCUREMENT_COMPLETED,
                NotificationEvent::PROCUREMENT_REJECTED,
                NotificationEvent::PROCUREMENT_EMAIL_RECEIVED,
                NotificationEvent::VULNERABILITY_CRITICAL_DETECTED,
                NotificationEvent::VULNERABILITY_SLA_WARNING,
                NotificationEvent::VULNERABILITY_SLA_BREACHED,
                NotificationEvent::VULNERABILITY_EXCEPTION_REQUESTED,
                NotificationEvent::VULNERABILITY_EXCEPTION_DECIDED,
                NotificationEvent::VULNERABILITY_EXCEPTION_EXPIRING,
                NotificationEvent::VULNERABILITY_REGRESSION_REOPENED => true,
                default => false,
            },
            'approver' => match ($event) {
                NotificationEvent::TICKET_COMMENTED,
                NotificationEvent::TICKET_RECLASSIFIED,
                NotificationEvent::TICKET_COLLABORATOR_ADDED,
                NotificationEvent::TICKET_CO_REQUESTER_ADDED,
                NotificationEvent::APPROVAL_REQUESTED,
                NotificationEvent::APPROVAL_DECIDED,
                NotificationEvent::MAJOR_INCIDENT_BROADCAST,
                NotificationEvent::PROCUREMENT_GATE_ASSIGNED,
                NotificationEvent::PROCUREMENT_EMAIL_RECEIVED,
                NotificationEvent::VULNERABILITY_EXCEPTION_REQUESTED,
                NotificationEvent::VULNERABILITY_EXCEPTION_EXPIRING => true,
                default => false,
            },
            'revisor' => match ($event) {
                NotificationEvent::TICKET_RECLASSIFIED,
                NotificationEvent::TICKET_COLLABORATOR_ADDED,
                NotificationEvent::TICKET_CO_REQUESTER_ADDED,
                NotificationEvent::APPROVAL_REQUESTED,
                NotificationEvent::MAJOR_INCIDENT_BROADCAST,
                NotificationEvent::PROCUREMENT_GATE_ASSIGNED,
                NotificationEvent::PROCUREMENT_CLARIFICATION_ANSWERED,
                NotificationEvent::PROCUREMENT_EMAIL_RECEIVED,
                NotificationEvent::VULNERABILITY_CRITICAL_DETECTED,
                NotificationEvent::VULNERABILITY_SLA_WARNING,
                NotificationEvent::VULNERABILITY_SLA_BREACHED,
                NotificationEvent::VULNERABILITY_REGRESSION_REOPENED => true,
                default => false,
            },
            default /* requester */ => match ($event) {
                NotificationEvent::TICKET_CREATED,
                NotificationEvent::TICKET_COMMENTED,
                NotificationEvent::TICKET_STATUS_CHANGED,
                NotificationEvent::TICKET_AUTO_CLOSE_WARNING,
                NotificationEvent::TICKET_AUTO_CLOSED,
                NotificationEvent::TICKET_RECLASSIFIED,
                NotificationEvent::TICKET_COLLABORATOR_ADDED,
                NotificationEvent::TICKET_CO_REQUESTER_ADDED,
                NotificationEvent::APPROVAL_REQUESTED,
                NotificationEvent::APPROVAL_DECIDED,
                NotificationEvent::MAJOR_INCIDENT_BROADCAST,
                NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED,
                NotificationEvent::PROCUREMENT_COMPLETED,
                NotificationEvent::PROCUREMENT_REJECTED,
                NotificationEvent::PROCUREMENT_EMAIL_RECEIVED => true,
                default => false,
            },
        };
    }

    /**
     * Prüft, ob ein Benachrichtigungs-Ereignis für die ITIL-Rolle/Berechtigungen des Benutzers relevant ist (F-093).
     * Verhindert, dass reine Melder (Requester) mit internen Betriebs-, CAB-, Vertrags- oder Schwachstellen-Events überladen werden.
     *
     * @param list<string> $permissions
     */
    public function isEventRelevantForUser(NotificationEvent $event, string $roleSlug, array $permissions = []): bool
    {
        if ($event->isMandatory()) {
            return true;
        }

        if (in_array($roleSlug, ['admin', 'teamlead', 'revisor'], true)) {
            return true;
        }

        $hasAnyPerm = static function (array $required) use ($permissions): bool {
            foreach ($required as $perm) {
                if (in_array($perm, $permissions, true)) {
                    return true;
                }
            }
            return false;
        };

        $isStaffTicketRole = in_array($roleSlug, ['agent', 'asset_manager'], true)
            || $hasAnyPerm(['ticket.work', 'ticket.view.all']);

        return match ($event) {
            NotificationEvent::TICKET_CREATED,
            NotificationEvent::TICKET_COMMENTED,
            NotificationEvent::TICKET_STATUS_CHANGED,
            NotificationEvent::TICKET_AUTO_CLOSE_WARNING,
            NotificationEvent::TICKET_AUTO_CLOSED,
            NotificationEvent::TICKET_RECLASSIFIED,
            NotificationEvent::TICKET_COLLABORATOR_ADDED,
            NotificationEvent::TICKET_COLLABORATOR_COMPLETED,
            NotificationEvent::TICKET_CO_REQUESTER_ADDED,
            NotificationEvent::APPROVAL_REQUESTED,
            NotificationEvent::APPROVAL_DECIDED,
            NotificationEvent::MAJOR_INCIDENT_BROADCAST,
            NotificationEvent::PROCUREMENT_CLARIFICATION_REQUESTED,
            NotificationEvent::PROCUREMENT_COMPLETED,
            NotificationEvent::PROCUREMENT_REJECTED,
            NotificationEvent::PROCUREMENT_EMAIL_RECEIVED => true,

            NotificationEvent::TICKET_ASSIGNED,
            NotificationEvent::TICKET_FOLLOW_UP_DUE,
            NotificationEvent::TICKET_TRANSFERRED,
            NotificationEvent::SLA_WARNING,
            NotificationEvent::SLA_BREACHED => $isStaffTicketRole,

            NotificationEvent::CHANGE_CAB_REVIEW => $roleSlug === 'approver'
                || $hasAnyPerm(['change.approve', 'change.approve_emergency', 'change.manage']),

            NotificationEvent::CHANGE_DECIDED => in_array($roleSlug, ['agent', 'approver', 'asset_manager'], true)
                || $hasAnyPerm(['change.create', 'change.view', 'change.edit', 'change.approve', 'change.manage']),

            NotificationEvent::CONTRACT_CANCELLATION_WARNING => $roleSlug === 'asset_manager'
                || $hasAnyPerm(['contract.view', 'contract.manage', 'license.view', 'license.manage']),

            NotificationEvent::PROCUREMENT_GATE_ASSIGNED,
            NotificationEvent::PROCUREMENT_CLARIFICATION_ANSWERED => in_array($roleSlug, ['agent', 'approver'], true)
                || $hasAnyPerm(['procurement.gate.decide', 'procurement.manage', 'procurement.view_all', 'procurement.review']),

            NotificationEvent::VULNERABILITY_CRITICAL_DETECTED,
            NotificationEvent::VULNERABILITY_SLA_WARNING,
            NotificationEvent::VULNERABILITY_SLA_BREACHED,
            NotificationEvent::VULNERABILITY_EXCEPTION_REQUESTED,
            NotificationEvent::VULNERABILITY_EXCEPTION_DECIDED,
            NotificationEvent::VULNERABILITY_EXCEPTION_EXPIRING,
            NotificationEvent::VULNERABILITY_REGRESSION_REOPENED => in_array($roleSlug, ['agent', 'asset_manager', 'approver'], true)
                || $hasAnyPerm([
                    'vulnerability.view',
                    'vulnerability.view_all',
                    'vulnerability.view_own_assets',
                    'vulnerability.manage',
                    'vulnerability.triage',
                    'vulnerability.approve_exception',
                ]),

            default => true,
        };
    }

    /**
     * Prüft, ob das zugeordnete Fachmodul eines Benachrichtigungs-Ereignisses aktiv ist (F-065).
     */
    private function isEventModuleActive(NotificationEvent $event): bool
    {
        $requiredModule = $event->requiredModule();
        if ($requiredModule === null) {
            return true;
        }

        $moduleService = $this->moduleService ?? new ModuleManagementService($this->pdo);
        return $moduleService->isEnabled($requiredModule);
    }

    /**
     * Prüft, ob die aktuellen Einstellungen exakt einem der Schnell-Presets entsprechen.
     *
     * @param array<string, NotificationPreferenceItemDto> $items
     */
    private function detectActivePreset(array $items): NotificationPreset
    {
        $currentValues = [];
        foreach ($items as $k => $item) {
            if (!$item->isMandatory) {
                $currentValues[$k] = $item->emailEnabled;
            }
        }

        foreach ([NotificationPreset::URGENT_ONLY, NotificationPreset::MY_WORK, NotificationPreset::ALL, NotificationPreset::NONE] as $preset) {
            $presetMap = $this->getPresetMap($preset);
            $matches = true;
            foreach ($currentValues as $key => $enabled) {
                if (($presetMap[$key] ?? false) !== $enabled) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return $preset;
            }
        }

        return NotificationPreset::CUSTOM;
    }
}
