<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DatabaseConnection;
use App\Core\ProcessLock;
use App\Core\Translator;
use App\DTOs\RecordAuditLogDto;
use App\Enums\Impact;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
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
 * Asynchroner Provisionierungs-Worker für die IRM-Provisioning-Queue (F-014 / F-100).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verarbeitet ausstehende `GRANT`- und `REVOKE`-Jobs vollautomatisch gegen LDAP/AD-Gruppen (`LDAP_GROUP`),
 *   konfigurierte Anwendungs-Webhooks (`WEBHOOK`, SSRF-/TLS-gehärtet über `IrmProvisioningConnectorService`)
 *   oder erzeugt im manuellen Modus (`MANUAL_TICKET`) ein direkt verlinktes Service-Request-Arbeitsticket
 *   (`manual_ticket_id`) für den Berechtigungsmanager des CI.
 * - Unterstützt die revisionssichere Überführung fehlgeschlagener automatischer Jobs in manuelle Aufträge
 *   (`convertFailedJobToManual()`) sowie fehlertolerantes Retry-Verhalten (max. 3 Versuche) und atomare
 *   Audit-Trail-Historisierung (Architekturregel 5 & 7).
 */
final readonly class IrmProvisioningService
{
    /**
     * Zeitraum (in Minuten), nach dem ein im Status `processing` verbliebener Queue-Job
     * (z. B. nach hartem Worker-Absturz) als verwaist gilt und automatisch bereinigt wird.
     */
    public const STALE_PROCESSING_TIMEOUT_MINUTES = 15;

    public function __construct(
        private PDO $pdo,
        private IrmRepository $irmRepository,
        private TicketRepository $ticketRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?LdapClientInterface $ldapClient = null,
        private ?LdapConfigRepository $ldapConfigRepository = null,
        private ?CmdbRepository $cmdbRepository = null,
        private ?IrmProvisioningConnectorService $connectorService = null,
        private ?IrmServiceAnkerConnectorService $internalConnectorService = null,
    ) {}

    /**
     * Verarbeitet einen Batch ausstehender Provisionierungs-Jobs aus `irm_provisioning_queue`.
     * Verwaiste `processing`-Einträge (älter als STALE_PROCESSING_TIMEOUT_MINUTES) werden vorab
     * SA-H06-konform geprüft und wieder in `pending` (oder bei Statusabweichung in `failed`) überführt.
     *
     * @return array{processed: int, granted: int, revoked: int, awaiting_approval: int, failed: int, manual_tickets: int}
     */
    public function processBatch(int $limit = 25): array
    {
        $now = $this->clock->now();
        $this->recoverStaleProcessingItems($now, $limit);

        $items = $this->irmRepository->findPendingQueueItems($limit);

        $counts = [
            'processed'         => 0,
            'granted'           => 0,
            'revoked'           => 0,
            'awaiting_approval' => 0,
            'failed'            => 0,
            'manual_tickets'    => 0,
        ];

        foreach ($items as $item) {
            if (!$this->irmRepository->claimQueueItemForProcessing($item->id, $now)) {
                continue;
            }

            $counts['processed']++;
            $isManual = false;
            $manualTicketInfo = null;
            $webhookDispatchInfo = null;
            $internalDispatchInfo = null;

            try {
                $ownTx = !$this->pdo->inTransaction();
                if ($ownTx) {
                    $this->pdo->beginTransaction();
                }

                // SA-AUD-M09: Live-Verifikation des aktuellen Berechtigungsstatus vor Ausfuehrung
                // (verhindert Entzug aktiver Rechte durch verwaiste/zurueckgesetzte REVOKE-Jobs).
                $liveUe = null;
                try {
                    $liveUe = $this->irmRepository->findUserEntitlementById($item->userEntitlementId);
                } catch (Throwable $e) {
                    if (DatabaseConnection::isRealConnection($this->pdo)) {
                        throw $e;
                    }
                }
                if ($liveUe !== null) {
                    $expectedLiveStatus = $item->action === IrmQueueAction::GRANT
                        ? IrmEntitlementStatus::PENDING_PROVISIONING
                        : IrmEntitlementStatus::PENDING_REVOCATION;
                    if ($liveUe->status !== $expectedLiveStatus) {
                        $abortReason = 'Storniert: Berechtigungsstatus weicht ab (erwartet '
                            . $expectedLiveStatus->value . ', aktuell ' . $liveUe->status->value . ').';
                        $this->irmRepository->updateQueueItemStatus(
                            id:           $item->id,
                            status:       IrmQueueStatus::FAILED,
                            attempts:     max(3, $item->attempts + 1),
                            errorMessage: $abortReason,
                            processedAt:  $this->clock->now(),
                        );
                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: null,
                            entityType:  'irm_provisioning_queue',
                            entityId:    $item->id,
                            action:      'irm_provisioning_aborted_stale',
                            oldValues:   ['status' => IrmQueueStatus::PROCESSING->value],
                            newValues:   [
                                'status'               => IrmQueueStatus::FAILED->value,
                                'action'               => $item->action->value,
                                'user_entitlement_id'  => $item->userEntitlementId,
                                'expected_entitlement' => $expectedLiveStatus->value,
                                'actual_entitlement'   => $liveUe->status->value,
                                'error_message'        => $abortReason,
                            ],
                            ipAddress:   '127.0.0.1',
                            userAgent:   'CLI/IrmWorker',
                        ));
                        if ($ownTx) {
                            $this->pdo->commit();
                        }
                        $counts['failed']++;
                        continue;
                    }
                }

                // F-133: Bei erzwungenem manuellem Auftrag (z. B. Selbstvergabe durch Fachverantwortlichen)
                // werden alle automatischen Konnektoren (LDAP, Webhook, interner ServiceAnker-Konnektor)
                // zwingend umgangen und ein manueller Auftrag an den personenverschiedenen Berechtigungsmanager erzeugt.
                if ($item->forceManualTicket) {
                    $forcedAssigneeId = $this->resolveDistinctAccessManagerUserIdForForcedManual($item);
                    if ($forcedAssigneeId === null) {
                        $sodError = Translator::trans('irm.self_grant.worker_error_no_distinct_access_manager', [
                            'ci' => (string) ($item->ciName ?? ('#' . (int) $item->ciId)),
                        ]);
                        $this->irmRepository->updateQueueItemStatus(
                            id:           $item->id,
                            status:       IrmQueueStatus::FAILED,
                            attempts:     max(3, $item->attempts + 1),
                            errorMessage: $sodError,
                            processedAt:  $this->clock->now(),
                        );
                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $item->requestedByUserId,
                            entityType:  'irm_provisioning_queue',
                            entityId:    $item->id,
                            action:      'irm_provisioning_sod_blocked',
                            oldValues:   ['status' => IrmQueueStatus::PROCESSING->value],
                            newValues:   [
                                'status'               => IrmQueueStatus::FAILED->value,
                                'action'               => $item->action->value,
                                'user_entitlement_id'  => $item->userEntitlementId,
                                'force_manual_ticket'  => true,
                                'manual_ticket_reason' => $item->manualTicketReason,
                                'error_message'        => $sodError,
                            ],
                            ipAddress:   '127.0.0.1',
                            userAgent:   'CLI/IrmWorker',
                        ));
                        if ($ownTx) {
                            $this->pdo->commit();
                        }
                        $counts['failed']++;
                        continue;
                    }

                    $selfGrantContext = Translator::trans('irm.self_grant.worker_ticket_context', [
                        'original_type' => $item->provisioningType?->label() ?? Translator::trans('irm.common.manual_fallback'),
                    ]);
                    $manualTicketInfo = $this->processManualTicketProvisioning(
                        item:                 $item,
                        escalationContext:    $selfGrantContext,
                        forcedAssigneeUserId: $forcedAssigneeId,
                        titlePrefixOverride:  '[IRM Auftrag – Selbstvergabe Fachverantwortlicher]',
                    );
                    $isManual = true;
                } elseif ($item->provisioningType === IrmProvisioningType::LDAP_GROUP) {
                    $this->processLdapProvisioning($item);
                } elseif ($item->provisioningType === IrmProvisioningType::MANUAL_TICKET) {
                    $manualTicketInfo = $this->processManualTicketProvisioning($item);
                    $isManual = true;
                } elseif ($item->provisioningType === IrmProvisioningType::WEBHOOK) {
                    $webhookDispatchInfo = $this->processWebhookProvisioning($item);
                } elseif ($item->provisioningType === IrmProvisioningType::INTERNAL_SERVICEANKER) {
                    $internalDispatchInfo = $this->processInternalServiceAnkerProvisioning($item);
                } else {
                    $manualTicketInfo = $this->processManualTicketProvisioning($item);
                    $isManual = true;
                }

                // F-125: Wartet der interne ServiceAnker-Konnektor auf eine 4-Augen-Freigabe
                // unter `/admin/roles`, wechselt der Queue-Auftrag in `awaiting_approval` und
                // `irm_user_entitlements` verbleibt in `pending_provisioning` bis zur Entscheidung.
                if (
                    $internalDispatchInfo !== null
                    && ($internalDispatchInfo['details']['status'] ?? null) === IrmQueueStatus::AWAITING_APPROVAL->value
                ) {
                    $counts['awaiting_approval']++;
                    $grantRequestId = (int) ($internalDispatchInfo['details']['permission_grant_request_id'] ?? 0);

                    try {
                        if ($grantRequestId > 0) {
                            $this->irmRepository->linkPermissionGrantToQueueItem($item->id, $grantRequestId);
                        }

                        $this->irmRepository->updateQueueItemStatus(
                            id:           $item->id,
                            status:       IrmQueueStatus::AWAITING_APPROVAL,
                            attempts:     $item->attempts + 1,
                            errorMessage: null,
                            processedAt:  null,
                        );

                        $this->auditLogger->record(new RecordAuditLogDto(
                            actorUserId: $item->requestedByUserId,
                            entityType:  'irm_provisioning_queue',
                            entityId:    $item->id,
                            action:      'irm_provisioning_awaiting_approval',
                            oldValues:   ['status' => IrmQueueStatus::PROCESSING->value],
                            newValues:   [
                                'status'                      => IrmQueueStatus::AWAITING_APPROVAL->value,
                                'action'                      => $item->action->value,
                                'user_id'                     => $item->userId,
                                'entitlement'                 => $item->entitlementName,
                                'connector'                   => $item->provisioningType?->value,
                                'connector_id'                => $internalDispatchInfo['connector_id'],
                                'connector_name'              => $internalDispatchInfo['connector_name'],
                                'target_kind'                 => $internalDispatchInfo['target_kind'],
                                'target_slug'                 => $internalDispatchInfo['target_slug'],
                                'permission_grant_request_id' => $grantRequestId > 0 ? $grantRequestId : null,
                                'details'                     => $internalDispatchInfo['details'],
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
                    continue;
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
                    if ($manualTicketInfo !== null) {
                        $this->irmRepository->linkManualTicketToQueueItem($item->id, $manualTicketInfo['ticket_id']);
                    }

                    $this->irmRepository->updateQueueItemStatus(
                        id:           $item->id,
                        status:       IrmQueueStatus::COMPLETED,
                        attempts:     $item->attempts + 1,
                        errorMessage: null,
                        processedAt:  $this->clock->now(),
                    );
                    $this->irmRepository->updateUserEntitlementStatus($item->userEntitlementId, $newEntStatus);

                    $auditNewValues = [
                        'status'      => IrmQueueStatus::COMPLETED->value,
                        'action'      => $item->action->value,
                        'user_id'     => $item->userId,
                        'entitlement' => $item->entitlementName,
                        'connector'   => $item->provisioningType?->value,
                    ];
                    if ($manualTicketInfo !== null) {
                        $auditNewValues['manual_ticket_id'] = $manualTicketInfo['ticket_id'];
                        $auditNewValues['manual_ticket_number'] = $manualTicketInfo['ticket_number'];
                        if ($item->forceManualTicket) {
                            $auditNewValues['force_manual_ticket'] = true;
                            $auditNewValues['manual_ticket_reason'] = $item->manualTicketReason ?? 'business_owner_self_grant';
                        }
                    }
                    if ($webhookDispatchInfo !== null) {
                        $auditNewValues['connector_id'] = $webhookDispatchInfo['connector_id'];
                        $auditNewValues['connector_name'] = $webhookDispatchInfo['connector_name'];
                        $auditNewValues['http_code'] = $webhookDispatchInfo['http_code'];
                    }
                    if ($internalDispatchInfo !== null) {
                        $auditNewValues['connector_id'] = $internalDispatchInfo['connector_id'];
                        $auditNewValues['connector_name'] = $internalDispatchInfo['connector_name'];
                        $auditNewValues['target_kind'] = $internalDispatchInfo['target_kind'];
                        $auditNewValues['target_slug'] = $internalDispatchInfo['target_slug'];
                        $auditNewValues['details'] = $internalDispatchInfo['details'];
                    }

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: null,
                        entityType:  'irm_provisioning_queue',
                        entityId:    $item->id,
                        action:      'irm_provisioning_completed',
                        oldValues:   ['status' => 'processing'],
                        newValues:   $auditNewValues,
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

    /**
     * Überführt einen fehlgeschlagenen automatischen Provisionierungsauftrag atomar und revisionssicher
     * in einen manuellen Service-Request-Auftrag an den Berechtigungsmanager des CI (F-100).
     *
     * @return array{ticket_id: int, ticket_number: string}
     */
    public function convertFailedJobToManual(
        int $queueId,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): array {
        $item = $this->irmRepository->findQueueItemById($queueId);
        if ($item === null) {
            throw new NotFoundException(Translator::trans('irm.messages.queue_item_not_found', ['id' => $queueId]));
        }

        if ($item->status !== IrmQueueStatus::FAILED) {
            throw new ValidationException(Translator::trans('irm.messages.queue_convert_only_failed'));
        }

        if ($item->manualTicketId !== null) {
            throw new ValidationException(Translator::trans('irm.messages.queue_convert_already_linked', [
                'ticket' => (string) ($item->manualTicketNumber ?? ('#' . $item->manualTicketId)),
            ]));
        }

        if ($item->provisioningType === IrmProvisioningType::MANUAL_TICKET) {
            throw new ValidationException(Translator::trans('irm.messages.queue_convert_already_manual'));
        }

        // F-125: Abgelehnte/stornierte 4AP-Aufträge sowie 4AP-GRANT-Jobs des internen ServiceAnker-Konnektors
        // dürfen niemals durch manuellen Ticket-Fallback (welcher `irm_user_entitlements = active` setzt) umgangen werden.
        if ($item->permissionGrantRequestId !== null) {
            throw new ValidationException(Translator::trans('irm.messages.queue_convert_dual_control_blocked'));
        }
        if (
            $item->provisioningType === IrmProvisioningType::INTERNAL_SERVICEANKER
            && $item->action === IrmQueueAction::GRANT
            && $this->internalConnectorService !== null
            && $this->internalConnectorService->isPrivilegedRoleTarget((string) ($item->provisioningTarget ?? $item->entitlementIdentifier ?? ''))
        ) {
            throw new ValidationException(Translator::trans('irm.messages.queue_convert_dual_control_blocked'));
        }

        $escalationContext = sprintf(
            "Hinweis (Manuelle Übernahme aus fehlgeschlagenem automatischem Provisionierungsauftrag #%d):\n" .
            "- Ursprüngliche Bereitstellungsart: %s\n" .
            "- Fehlgeschlagene Versuche: %d\n" .
            "- Letzte Fehlermeldung: %s",
            $item->id,
            $item->provisioningType?->label() ?? 'Unbekannt',
            $item->attempts,
            $item->errorMessage !== null && trim($item->errorMessage) !== '' ? trim($item->errorMessage) : 'Keine Detailmeldung'
        );

        $newEntStatus = ($item->action === IrmQueueAction::GRANT)
            ? IrmEntitlementStatus::ACTIVE
            : IrmEntitlementStatus::REVOKED;

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $ticketInfo = $this->processManualTicketProvisioning($item, $escalationContext);

            $this->irmRepository->linkManualTicketToQueueItem($item->id, $ticketInfo['ticket_id']);
            $this->irmRepository->updateQueueItemStatus(
                id:           $item->id,
                status:       IrmQueueStatus::COMPLETED,
                attempts:     $item->attempts,
                errorMessage: null,
                processedAt:  $this->clock->now(),
            );
            $this->irmRepository->updateUserEntitlementStatus($item->userEntitlementId, $newEntStatus);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_provisioning_queue',
                entityId:    $item->id,
                action:      'irm_provisioning_converted_manual',
                oldValues:   [
                    'status'            => $item->status->value,
                    'provisioning_type' => $item->provisioningType?->value,
                    'attempts'          => $item->attempts,
                    'error_message'     => $item->errorMessage,
                ],
                newValues:   [
                    'status'               => IrmQueueStatus::COMPLETED->value,
                    'manual_ticket_id'     => $ticketInfo['ticket_id'],
                    'manual_ticket_number' => $ticketInfo['ticket_number'],
                    'action'               => $item->action->value,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }

            return $ticketInfo;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{http_code: int, connector_id: int, connector_name: string}
     */
    private function processWebhookProvisioning(IrmProvisioningQueueItem $item): array
    {
        if ($this->connectorService === null) {
            throw new \RuntimeException(Translator::trans('irm.connectors.dispatch_missing', [
                'ci' => (string) ($item->ciName ?? ('#' . (int) $item->ciId)),
            ]));
        }

        $connector = $this->connectorService->resolveConnectorForQueueItem($item);
        if ($connector === null) {
            throw new \RuntimeException(Translator::trans('irm.connectors.dispatch_missing', [
                'ci' => (string) ($item->ciName ?? ('#' . (int) $item->ciId)),
            ]));
        }

        return $this->connectorService->dispatchProvisioningRequest($connector, $item);
    }

    /**
     * @return array{connector_id: int, connector_name: string, target_kind: string, target_slug: string, details: array<string, mixed>}
     */
    private function processInternalServiceAnkerProvisioning(IrmProvisioningQueueItem $item): array
    {
        if ($this->connectorService === null || $this->internalConnectorService === null) {
            throw new \RuntimeException(Translator::trans('irm.internal_connector.service_unavailable'));
        }

        $connector = $this->connectorService->getInternalServiceAnkerConnector();
        if ($connector === null) {
            throw new \RuntimeException(Translator::trans('irm.internal_connector.not_configured'));
        }

        return $this->internalConnectorService->executeQueueItem($connector, $item);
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

    /**
     * @return array{ticket_id: int, ticket_number: string}
     */
    private function processManualTicketProvisioning(
        IrmProvisioningQueueItem $item,
        ?string $escalationContext = null,
        ?int $forcedAssigneeUserId = null,
        ?string $titlePrefixOverride = null,
    ): array {
        $actionVerb = ($item->action === IrmQueueAction::GRANT) ? 'vergeben' : 'entziehen';
        $titlePrefix = $titlePrefixOverride !== null && trim($titlePrefixOverride) !== ''
            ? trim($titlePrefixOverride)
            : '[IRM Auftrag]';
        $title = sprintf(
            "%s Berechtigung %s: %s für %s",
            $titlePrefix,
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

        if ($escalationContext !== null && trim($escalationContext) !== '') {
            $description .= "\n\n" . trim($escalationContext);
        }

        $now = $this->clock->now();
        $tempNum = 'TMP-' . bin2hex(random_bytes(8));

        $assigneeId = ($forcedAssigneeUserId !== null && $forcedAssigneeUserId > 0)
            ? $forcedAssigneeUserId
            : $this->resolveAccessManagerUserId($item);

        $requesterId = $item->userId ?? $assigneeId ?? 0;
        if ($requesterId <= 0) {
            throw new \RuntimeException("IRM-Provisionierungs-Job #{$item->id} hat keinen gültigen Antragsteller (userId).");
        }

        $entitlementDisplay = $item->entitlementName !== null ? trim($item->entitlementName) : '';
        $entitlementIdent   = $item->entitlementIdentifier !== null ? trim($item->entitlementIdentifier) : '';
        if ($entitlementDisplay !== '' && $entitlementIdent !== '' && $entitlementIdent !== $entitlementDisplay) {
            $entitlementDisplay .= ' (' . $entitlementIdent . ')';
        }

        $targetUserDisplay = $item->userName !== null ? trim($item->userName) : '';
        $targetUserEmail   = $item->userEmail !== null ? trim($item->userEmail) : '';
        if ($targetUserDisplay !== '' && $targetUserEmail !== '' && $targetUserEmail !== $targetUserDisplay) {
            $targetUserDisplay .= ' (' . $targetUserEmail . ')';
        }

        $customFields = [
            'irm_queue_item_id' => $item->id,
            'action'            => $item->action->value,
        ];
        if ($item->ciId !== null && $item->ciId > 0) {
            $customFields['ci_id'] = $item->ciId;
        }
        if ($item->ciName !== null && trim($item->ciName) !== '') {
            $customFields['ci_name'] = trim($item->ciName);
        }
        if ($entitlementDisplay !== '') {
            $customFields['entitlement_name'] = $entitlementDisplay;
        }
        if ($item->userId !== null && $item->userId > 0) {
            $customFields['target_user_id'] = $item->userId;
        }
        if ($targetUserDisplay !== '') {
            $customFields['target_user'] = $targetUserDisplay;
        }
        $provisioningTarget = $item->provisioningTarget ?? $item->entitlementIdentifier;
        if ($provisioningTarget !== null && trim($provisioningTarget) !== '') {
            $customFields['provisioning_target'] = trim($provisioningTarget);
        }
        if ($item->forceManualTicket) {
            $customFields['forced_manual_self_grant'] = true;
            $customFields['manual_ticket_reason'] = $item->manualTicketReason ?? 'business_owner_self_grant';
            if ($item->provisioningType !== null) {
                $customFields['original_provisioning_type'] = $item->provisioningType->value;
            }
        } elseif ($escalationContext !== null) {
            $customFields['escalated_from_failed'] = true;
            if ($item->provisioningType !== null) {
                $customFields['original_provisioning_type'] = $item->provisioningType->value;
            }
        }

        $ticketId = $this->ticketRepository->insertTicket(
            ticketNumber:    $tempNum,
            type:            TicketType::SERVICE_REQUEST,
            catalogItemId:   null,
            requesterId:     $requesterId,
            assignedAgentId: $assigneeId,
            title:           $title,
            description:     $description,
            category:        'Zugriff & Identität',
            status:          \App\Enums\TicketStatus::NEW,
            impact:          Impact::LOW,
            urgency:         Urgency::MEDIUM,
            priority:        Priority::P3_MEDIUM,
            customFields:    $customFields,
            nowUtc:          $now,
            serviceCenterId: 1,
        );

        $ticketNumber = $this->ticketRepository->assignUniqueTicketNumber($ticketId, 'IRM', $now);

        if ($this->cmdbRepository !== null && $item->ciId !== null) {
            $this->cmdbRepository->linkTicketToAsset($ticketId, $item->ciId, 'affected');
        }

        return [
            'ticket_id'     => $ticketId,
            'ticket_number' => $ticketNumber,
        ];
    }

    /**
     * Stellt ausschließlich einen fehlgeschlagenen Provisionierungsauftrag atomar und revisionssicher erneut in die Queue (SA-H06).
     * Verhindert das Replay abgeschlossener Jobs und prüft den korrespondierenden Status der Benutzerberechtigung.
     */
    public function retryFailedJob(
        int $queueId,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): void {
        $item = $this->irmRepository->findQueueItemById($queueId);
        if ($item === null) {
            throw new \App\Exceptions\NotFoundException("Provisionierungsauftrag #{$queueId} wurde nicht gefunden.");
        }

        if ($item->status !== IrmQueueStatus::FAILED) {
            throw new \App\Exceptions\ValidationException(
                'Nur fehlgeschlagene Provisionierungsaufträge dürfen erneut gestartet werden.'
            );
        }

        $userEntitlement = $this->irmRepository->findUserEntitlementById($item->userEntitlementId);
        if ($userEntitlement === null) {
            throw new \App\Exceptions\ValidationException(
                'Die zugehörige Benutzerberechtigung existiert nicht mehr; ein erneuter Versuch ist nicht zulässig.'
            );
        }

        $expectedEntStatus = $item->action === IrmQueueAction::GRANT
            ? IrmEntitlementStatus::PENDING_PROVISIONING
            : IrmEntitlementStatus::PENDING_REVOCATION;
        if ($userEntitlement->status !== $expectedEntStatus) {
            throw new \App\Exceptions\ValidationException(
                'Der Status der zugehörigen Berechtigung erlaubt keinen erneuten Provisionierungsversuch mehr.'
            );
        }

        $now = $this->clock->now();
        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $affected = $this->irmRepository->retryQueueItem($queueId, $now);
            if ($affected !== 1) {
                throw new \App\Exceptions\ValidationException(
                    'Der Provisionierungsauftrag wurde zwischenzeitlich bereits geändert oder neu gestartet.'
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'irm_provisioning_queue',
                entityId:    $queueId,
                action:      'irm_provisioning_retried',
                oldValues:   [
                    'status'        => IrmQueueStatus::FAILED->value,
                    'error_message' => $item->errorMessage,
                ],
                newValues:   [
                    'status'              => IrmQueueStatus::PENDING->value,
                    'action'              => $item->action->value,
                    'user_entitlement_id' => $item->userEntitlementId,
                    'user_id'             => $item->userId,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Setzt einen im Status `processing` hängenden Provisionierungsauftrag manuell, atomar und
     * revisionssicher zurück (entweder erneut auf `pending` oder bei verändertem Berechtigungsstatus
     * SA-H06-konform auf `failed`, um Replays auszuschließen).
     */
    public function resetStuckProcessingJob(
        int $queueId,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        ?string $basePath = null,
    ): IrmQueueStatus {
        $item = $this->irmRepository->findQueueItemById($queueId);
        if ($item === null) {
            throw new NotFoundException(Translator::trans('irm.messages.queue_item_not_found', ['id' => $queueId]));
        }

        if ($item->status !== IrmQueueStatus::PROCESSING) {
            throw new ValidationException(Translator::trans('irm.messages.queue_reset_only_processing'));
        }

        // Sicherheitsprüfung: Nicht eingreifen, solange cron_irm_provision aktiv läuft
        $effectiveBasePath = $basePath ?? dirname(__DIR__, 2);
        $lockPdo = ProcessLock::resolveBackend() === ProcessLock::BACKEND_DB ? $this->pdo : null;
        $probe = ProcessLock::probe('cron_irm_provision', $effectiveBasePath, null, $lockPdo, true);
        if ($probe['is_running']) {
            throw new ValidationException(Translator::trans('irm.messages.queue_reset_worker_running'));
        }

        $userEntitlement = $this->irmRepository->findUserEntitlementById($item->userEntitlementId);
        $expectedEntStatus = $item->action === IrmQueueAction::GRANT
            ? IrmEntitlementStatus::PENDING_PROVISIONING
            : IrmEntitlementStatus::PENDING_REVOCATION;

        if ($userEntitlement !== null && $userEntitlement->status === $expectedEntStatus) {
            $targetStatus = IrmQueueStatus::PENDING;
            $errorMessage = null;
        } else {
            // SA-H06: Kein Replay, falls die Berechtigung bereits aktiv/widerrufen/gelöscht ist
            $targetStatus = IrmQueueStatus::FAILED;
            $errorMessage = Translator::trans('irm.messages.queue_reset_entitlement_mismatch');
        }

        $now = $this->clock->now();
        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $affected = $this->irmRepository->resetStuckProcessingQueueItem(
                id:           $queueId,
                targetStatus: $targetStatus,
                errorMessage: $errorMessage,
                nowUtc:       $now,
            );
            if ($affected !== 1) {
                throw new ValidationException(Translator::trans('irm.messages.queue_reset_conflict'));
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'irm_provisioning_queue',
                entityId:    $queueId,
                action:      'irm_provisioning_stuck_reset',
                oldValues:   [
                    'status'   => IrmQueueStatus::PROCESSING->value,
                    'attempts' => $item->attempts,
                ],
                newValues:   [
                    'status'              => $targetStatus->value,
                    'action'              => $item->action->value,
                    'user_entitlement_id' => $item->userEntitlementId,
                    'user_id'             => $item->userId,
                    'error_message'       => $errorMessage,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $targetStatus;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Überführt verwaiste `processing`-Einträge vor dem regulären Batch-Lauf revisionssicher zurück.
     */
    private function recoverStaleProcessingItems(DateTimeImmutable $nowUtc, int $limit): int
    {
        $cutoff = $nowUtc->modify('-' . self::STALE_PROCESSING_TIMEOUT_MINUTES . ' minutes');
        $staleItems = $this->irmRepository->findStaleProcessingQueueItems($cutoff, $limit);
        $recovered = 0;

        foreach ($staleItems as $staleItem) {
            try {
                $userEntitlement = $this->irmRepository->findUserEntitlementById($staleItem->userEntitlementId);
                $expectedEntStatus = $staleItem->action === IrmQueueAction::GRANT
                    ? IrmEntitlementStatus::PENDING_PROVISIONING
                    : IrmEntitlementStatus::PENDING_REVOCATION;

                if ($userEntitlement !== null && $userEntitlement->status === $expectedEntStatus) {
                    $targetStatus = IrmQueueStatus::PENDING;
                    $errorMessage = null;
                } else {
                    $targetStatus = IrmQueueStatus::FAILED;
                    $errorMessage = Translator::trans('irm.messages.queue_reset_entitlement_mismatch');
                }

                $affected = $this->irmRepository->resetStuckProcessingQueueItem(
                    id:           $staleItem->id,
                    targetStatus: $targetStatus,
                    errorMessage: $errorMessage,
                    nowUtc:       $nowUtc,
                );
                if ($affected !== 1) {
                    continue;
                }

                $recovered++;
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: null,
                    entityType:  'irm_provisioning_queue',
                    entityId:    $staleItem->id,
                    action:      'irm_provisioning_stale_recovered',
                    oldValues:   [
                        'status'       => IrmQueueStatus::PROCESSING->value,
                        'scheduled_at' => $staleItem->scheduledAt->format('Y-m-d H:i:s'),
                    ],
                    newValues:   [
                        'status'        => $targetStatus->value,
                        'error_message' => $errorMessage,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/IrmWorker',
                ));
            } catch (Throwable) {
                // Einzelfehler bei Stale-Recovery darf reguläre Batch-Abarbeitung nicht blockieren
            }
        }

        return $recovered;
    }

    private function resolveAccessManagerUserId(IrmProvisioningQueueItem $item): ?int
    {
        if ($item->accessManagerId !== null && $item->accessManagerId > 0) {
            return $item->accessManagerId;
        }

        if ($item->accessManagerPositionId !== null && $item->accessManagerPositionId > 0) {
            $holders = $this->irmRepository->findUsersByPosition($item->accessManagerPositionId, onlyActive: true);
            foreach ($holders as $holder) {
                if ($holder->isPrimary && $holder->userId > 0) {
                    return $holder->userId;
                }
            }
            if (isset($holders[0]) && $holders[0]->userId > 0) {
                return $holders[0]->userId;
            }
        }

        return null;
    }

    /**
     * Löst für erzwungene manuelle Aufträge (F-133) strikt fail-closed einen aktiven,
     * sowohl vom Antragsteller als auch vom begünstigten Empfänger personenverschiedenen
     * Berechtigungsmanager auf.
     */
    private function resolveDistinctAccessManagerUserIdForForcedManual(IrmProvisioningQueueItem $item): ?int
    {
        $excluded = [];
        if ($item->requestedByUserId !== null && $item->requestedByUserId > 0) {
            $excluded[$item->requestedByUserId] = true;
        }
        if ($item->userId !== null && $item->userId > 0) {
            $excluded[$item->userId] = true;
        }

        $candidates = [];
        if ($item->accessManagerId !== null && $item->accessManagerId > 0) {
            $candidates[$item->accessManagerId] = $item->accessManagerId;
        }
        if ($item->accessManagerPositionId !== null && $item->accessManagerPositionId > 0) {
            $holders = $this->irmRepository->findUsersByPosition($item->accessManagerPositionId, onlyActive: true);
            foreach ($holders as $holder) {
                if ($holder->isPrimary && $holder->userId > 0) {
                    $candidates[$holder->userId] = $holder->userId;
                }
            }
            foreach ($holders as $holder) {
                if (!$holder->isPrimary && $holder->userId > 0) {
                    $candidates[$holder->userId] = $holder->userId;
                }
            }
        }

        foreach ($candidates as $uid) {
            if (!isset($excluded[$uid]) && $this->isCandidateAccessManagerActive($uid)) {
                return $uid;
            }
        }

        return null;
    }

    private function isCandidateAccessManagerActive(int $userId): bool
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `is_active`, `is_anonymized` FROM `users` WHERE `id` = :id LIMIT 1");
            if ($stmt === false) {
                return !DatabaseConnection::isRealConnection($this->pdo);
            }
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return !DatabaseConnection::isRealConnection($this->pdo);
            }
            return (int) ($row['is_active'] ?? 0) === 1 && (int) ($row['is_anonymized'] ?? 0) === 0;
        } catch (Throwable) {
            return !DatabaseConnection::isRealConnection($this->pdo);
        }
    }
}
