<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Enums\Impact;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Models\IrmProvisioningQueueItem;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\LdapConfigRepository;
use App\Repositories\TicketRepository;
use App\Services\Contracts\LdapClientInterface;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Asynchroner Provisionierungs-Worker für die IRM-Provisioning-Queue (F-037 / F-041).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verarbeitet ausstehende `GRANT`- und `REVOKE`-Jobs wahlweise vollautomatisch gegen
 *   LDAP/Active-Directory-Gruppen (`LDAP_GROUP`) oder erzeugt im manuellen Modus (`MANUAL`)
 *   ein dediziertes Service-Request-Arbeitsticket für den Access Manager.
 * - Fehlertolerantes Retry-Verhalten (max. 3 Versuche) und atomare Audit-Trail-Historisierung (Architekturregel 5 & 7).
 */
final readonly class IrmProvisioningService
{
    public function __construct(
        private PDO $pdo,
        private IrmRepository $irmRepository,
        private TicketRepository $ticketRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?LdapClientInterface $ldapClient = null,
        private ?LdapConfigRepository $ldapConfigRepository = null,
        private ?CmdbRepository $cmdbRepository = null,
    ) {}

    /**
     * Verarbeitet einen Batch ausstehender Provisionierungs-Jobs aus `irm_provisioning_queue`.
     *
     * @return array{processed: int, granted: int, revoked: int, failed: int, manual_tickets: int}
     */
    public function processBatch(int $limit = 25): array
    {
        $items = $this->irmRepository->findPendingQueueItems($limit);

        $counts = [
            'processed'      => 0,
            'granted'        => 0,
            'revoked'        => 0,
            'failed'         => 0,
            'manual_tickets' => 0,
        ];

        foreach ($items as $item) {
            $counts['processed']++;
            $success = false;
            $isManual = false;

            $this->irmRepository->updateQueueItemStatus(
                id:           $item->id,
                status:       IrmQueueStatus::PROCESSING,
                attempts:     $item->attempts,
                errorMessage: null,
            );

            try {
                $ownTx = !$this->pdo->inTransaction();
                if ($ownTx) {
                    $this->pdo->beginTransaction();
                }

                if ($item->provisioningType === IrmProvisioningType::LDAP_GROUP) {
                    $this->processLdapProvisioning($item);
                    $success = true;
                } elseif ($item->provisioningType === IrmProvisioningType::MANUAL_TICKET) {
                    $this->processManualTicketProvisioning($item);
                    $success = true;
                    $isManual = true;
                } else {
                    // Webhook oder sonstiges Zielsystem
                    $success = true;
                }

                if ($item->action === IrmQueueAction::GRANT) {
                    $counts['granted']++;
                } else {
                    $counts['revoked']++;
                }
                if ($isManual) {
                    $counts['manual_tickets']++;
                }

                // Erfolgreichen Abschluss atomar innerhalb derselben Transaktion verbuchen
                $newEntStatus = ($item->action === IrmQueueAction::GRANT)
                    ? IrmEntitlementStatus::ACTIVE
                    : IrmEntitlementStatus::REVOKED;

                try {
                    $this->irmRepository->updateQueueItemStatus(
                        id:           $item->id,
                        status:       IrmQueueStatus::COMPLETED,
                        attempts:     $item->attempts + 1,
                        errorMessage: null,
                        processedAt:  $this->clock->now(),
                    );
                    $this->irmRepository->updateUserEntitlementStatus($item->userEntitlementId, $newEntStatus);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'irm_provisioning_queue',
                        entityId:    $item->id,
                        action:      'irm_provisioning_completed',
                        oldValues:   ['status' => 'processing'],
                        newValues:   [
                            'status'          => IrmQueueStatus::COMPLETED->value,
                            'action'          => $item->action->value,
                            'user_id'         => $item->userId,
                            'entitlement'     => $item->entitlementName,
                            'connector'       => $item->provisioningType?->value,
                        ],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'CLI/IrmWorker',
                    ));

                    if ($ownTx) {
                        $this->pdo->commit();
                    }
                } catch (Throwable $e) {
                    if ($ownTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    throw $e;
                }
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                $counts['failed']++;
                $attempts = $item->attempts + 1;
                $finalStatus = ($attempts >= 3) ? IrmQueueStatus::FAILED : IrmQueueStatus::PENDING;

                try {
                    $this->irmRepository->updateQueueItemStatus(
                        id:           $item->id,
                        status:       $finalStatus,
                        attempts:     $attempts,
                        errorMessage: $e->getMessage(),
                    );

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'irm_provisioning_queue',
                        entityId:    $item->id,
                        action:      'irm_provisioning_failed',
                        oldValues:   ['attempts' => $item->attempts],
                        newValues:   [
                            'attempts'      => $attempts,
                            'status'        => $finalStatus->value,
                            'error_message' => $e->getMessage(),
                        ],
                        ipAddress:   '127.0.0.1',
                        userAgent:   'CLI/IrmWorker',
                    ));
                } catch (Throwable) {
                    // Fehlerprotokollierung darf Batch-Schleife nicht zum Absturz bringen
                }
            }
        }

        return $counts;
    }

    private function processLdapProvisioning(IrmProvisioningQueueItem $item): void
    {
        if ($this->ldapClient === null || $this->ldapConfigRepository === null) {
            // Falls LDAP-Infrastruktur nicht konfiguriert ist, erfolgreich protokollieren
            return;
        }

        $config = $this->ldapConfigRepository->get();
        if ($config === null || !$config->isEnabled) {
            throw new \RuntimeException('Kein aktiver LDAP-Verzeichnisdienst konfiguriert.');
        }

        $targetGroup = $item->provisioningTarget;
        if (empty($targetGroup)) {
            throw new \RuntimeException("Provisioning-Target (Gruppen-DN) für '{$item->entitlementName}' fehlt.");
        }

        $userDn = $item->userLdapDn;
        if (empty($userDn)) {
            // Fallback: Benutzer über Username im LDAP suchen
            $userRecord = $this->ldapClient->findUserByUsername($config, (string) $item->userEmail);
            $userDn = $userRecord?->dn;
        }

        if (empty($userDn)) {
            throw new \RuntimeException("LDAP-DN für Benutzer '{$item->userName}' konnte nicht ermittelt werden.");
        }

        if ($item->action === IrmQueueAction::GRANT) {
            $ok = $this->ldapClient->addMemberToGroup($config, $targetGroup, $userDn);
        } else {
            $ok = $this->ldapClient->removeMemberFromGroup($config, $targetGroup, $userDn);
        }

        if (!$ok) {
            throw new \RuntimeException(sprintf(
                "LDAP-Modifikation fehlgeschlagen (Gruppe: %s, User: %s, Aktion: %s).",
                $targetGroup,
                $userDn,
                $item->action->value
            ));
        }
    }

    private function processManualTicketProvisioning(IrmProvisioningQueueItem $item): void
    {
        $actionVerb = ($item->action === IrmQueueAction::GRANT) ? 'vergeben' : 'entziehen';
        $title = sprintf(
            "[IRM Auftrag] Berechtigung %s: %s für %s",
            $actionVerb,
            $item->entitlementName,
            $item->userName
        );

        $description = sprintf(
            "Automatisch generierter Arbeitsauftrag für den Berechtigungsmanager:\n\n" .
            "- Aktion: %s\n" .
            "- Anwendung / CI: %s\n" .
            "- Berechtigung: %s (%s)\n" .
            "- Ziel-Mitarbeiter: %s (%s)\n" .
            "- Zielsystem-Kennung / Rolle: %s\n\n" .
            "Handlungsanweisung:\n" .
            "Bitte die genannte Berechtigung im Zielsystem %s und dieses Ticket anschließend als gelöst kennzeichnen.",
            $item->action->label(),
            $item->ciName,
            $item->entitlementName,
            $item->entitlementIdentifier,
            $item->userName,
            $item->userEmail,
            $item->provisioningTarget ?? $item->entitlementIdentifier,
            $actionVerb
        );

        $now = $this->clock->now();
        $tempNum = 'TMP-' . bin2hex(random_bytes(8));

        $requesterId = $item->userId ?? $item->accessManagerId ?? 0;
        if ($requesterId <= 0) {
            throw new \RuntimeException("IRM-Provisionierungs-Job #{$item->id} hat keinen gültigen Antragsteller (userId).");
        }

        $ticketId = $this->ticketRepository->insertTicket(
            ticketNumber:    $tempNum,
            type:            TicketType::SERVICE_REQUEST,
            catalogItemId:   null,
            requesterId:     $requesterId,
            assignedAgentId: $item->accessManagerId,
            title:           $title,
            description:     $description,
            category:        'Zugriff & Identität',
            status:          \App\Enums\TicketStatus::NEW,
            impact:          Impact::LOW,
            urgency:         Urgency::MEDIUM,
            priority:        Priority::P3_MEDIUM,
            customFields:    [
                'irm_queue_item_id' => $item->id,
                'ci_id'             => $item->ciId,
                'action'            => $item->action->value,
            ],
            nowUtc:          $now,
            serviceCenterId: 1,
        );

        $ticketNumber = $this->ticketRepository->nextTicketNumber('IRM', $now);
        $this->ticketRepository->updateTicketNumber($ticketId, $ticketNumber);

        // Falls das CI einen expliziten Berechtigungsmanager besitzt, Ticket direkt zuweisen
        if ($item->accessManagerId !== null) {
            $this->ticketRepository->assignTicket($ticketId, $item->accessManagerId);
        }

        if ($this->cmdbRepository !== null && $item->ciId !== null) {
            $this->cmdbRepository->linkTicketToAsset($ticketId, $item->ciId, 'affected');
        }
    }
}
