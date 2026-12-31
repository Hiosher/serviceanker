<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Translator;
use App\Core\UrlSafetyValidator;
use App\DTOs\CreateIrmProvisioningConnectorDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateInternalServiceAnkerConnectorDto;
use App\DTOs\UpdateIrmProvisioningConnectorDto;
use App\Enums\IrmConnectorAuthType;
use App\Enums\IrmConnectorType;
use App\Enums\IrmProvisioningType;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\IrmProvisioningConnector;
use App\Models\IrmProvisioningQueueItem;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmProvisioningConnectorRepository;
use Closure;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für anwendungsbezogene IRM-Provisionierungs-Konnektoren (Webhooks, F-100).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Verwaltet REST-/Webhook-Endpunkte je Anwendung (CI) oder als globale Middleware-Schnittstelle
 *   mit verschlüsselten Zugangsdaten (`Crypto::encrypt()`, striktes Fail-Closed-Entschlüsseln).
 * - Anti-Credential-Rebinding (`.agents/rules/security_guidelines.md`): Ändert sich `target_url`,
 *   wird ein bereits gespeichertes Secret niemals stillschweigend auf das neue Ziel übernommen.
 * - SSRF- & TLS-Schutz: Alle ausgehenden Requests und Verbindungstests nutzen zwingend
 *   `UrlSafetyValidator` (`assertSafeOutgoingUrl()`, `applyCurlOptions()`, `execCurlBounded()`).
 * - Atomare Transaktionshoheit & Append-Only Audit-Trail ohne Klartext-Secrets (Architekturregel 5 & 7).
 */
final readonly class IrmProvisioningConnectorService
{
    /** @var list<string> */
    private const ALLOWED_HTTP_METHODS = ['POST', 'PUT', 'PATCH'];

    /**
     * @param null|Closure(string, string, list<string>, string, int, array{url: string, scheme: string, host: string, port: int, resolved_ips: list<string>}): array{success: bool, http_code: int, error: ?string, response_body: ?string} $httpTransport
     */
    public function __construct(
        private PDO $pdo,
        private IrmProvisioningConnectorRepository $connectorRepository,
        private CmdbRepository $cmdbRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?Closure $httpTransport = null,
        private ?IrmServiceAnkerConnectorService $internalConnectorService = null,
    ) {}

    // =========================================================================
    // 1. Konnektor-Verwaltung (CRUD & Toggle)
    // =========================================================================

    /**
     * @return list<IrmProvisioningConnector>
     */
    public function listConnectors(?int $ciId = null, bool $onlyActive = false): array
    {
        return $this->connectorRepository->findAll($ciId, $onlyActive);
    }

    /**
     * @return list<IrmProvisioningConnector>
     */
    public function listConnectorsForCi(int $ciId): array
    {
        return $this->connectorRepository->findDirectlyBoundToCi($ciId);
    }

    public function getConnectorById(int $id): ?IrmProvisioningConnector
    {
        return $this->connectorRepository->findById($id);
    }

    public function getInternalServiceAnkerConnector(): ?IrmProvisioningConnector
    {
        return $this->connectorRepository->findInternalServiceAnker();
    }

    public function resolveConnectorForQueueItem(IrmProvisioningQueueItem $item): ?IrmProvisioningConnector
    {
        if ($item->provisioningType === IrmProvisioningType::INTERNAL_SERVICEANKER) {
            return $this->connectorRepository->findInternalServiceAnker();
        }

        if ($item->provisioningConnectorId !== null && $item->provisioningConnectorId > 0) {
            $explicit = $this->connectorRepository->findById($item->provisioningConnectorId);
            if ($explicit !== null && !$explicit->isInternalServiceAnker()) {
                return $explicit;
            }
            return null;
        }

        if ($item->ciId !== null && $item->ciId > 0) {
            return $this->connectorRepository->findActiveForCi($item->ciId, IrmConnectorType::WEBHOOK);
        }

        return null;
    }

    public function createConnector(
        CreateIrmProvisioningConnectorDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmProvisioningConnector {
        $name = trim($dto->name);
        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException(Translator::trans('irm.connectors.validation_name_required'));
        }

        $targetUrl = trim($dto->targetUrl);
        UrlSafetyValidator::assertSafeOutgoingUrl(
            url:                  $targetUrl,
            allowPrivate:         false,
            resolveDns:           true,
            contextLabel:         Translator::trans('irm.connectors.url_context_label'),
            requireDnsResolution: false,
        );

        $httpMethod = $this->normalizeHttpMethod($dto->httpMethod);
        $headerName = $this->validateHeaderName($dto->authType, $dto->authHeaderName);

        if ($dto->ciId !== null) {
            if ($this->cmdbRepository->findById($dto->ciId) === null) {
                throw new NotFoundException(Translator::trans('irm.connectors.validation_ci_not_found', ['id' => $dto->ciId]));
            }
        }

        $rawSecret = $dto->authSecret !== null ? trim($dto->authSecret) : '';
        if ($dto->authType->requiresSecret() && $rawSecret === '') {
            throw new ValidationException(Translator::trans('irm.connectors.validation_secret_required'));
        }
        if ($rawSecret !== '' && strpbrk($rawSecret, "\r\n\0") !== false) {
            throw new ValidationException(Translator::trans('irm.connectors.secret_invalid_chars', ['name' => $name]));
        }

        $encryptedSecret = ($dto->authType->requiresSecret() && $rawSecret !== '')
            ? Crypto::encrypt($rawSecret)
            : null;

        $normalizedDto = new CreateIrmProvisioningConnectorDto(
            name:           $name,
            ciId:           $dto->ciId,
            targetUrl:      $targetUrl,
            httpMethod:     $httpMethod,
            authType:       $dto->authType,
            authHeaderName: $headerName,
            authSecret:     null,
            timeoutSeconds: max(2, min(30, $dto->timeoutSeconds)),
            isActive:       $dto->isActive,
        );

        $this->pdo->beginTransaction();
        try {
            $id = $this->connectorRepository->insert($normalizedDto, $encryptedSecret);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_provisioning_connector',
                entityId:    $id,
                action:      'irm_provisioning_connector_created',
                oldValues:   null,
                newValues:   [
                    'name'             => $name,
                    'ci_id'            => $dto->ciId,
                    'target_url'       => $targetUrl,
                    'http_method'      => $httpMethod,
                    'auth_type'        => $dto->authType->value,
                    'auth_header_name' => $headerName,
                    'has_secret'       => $encryptedSecret !== null,
                    'timeout_seconds'  => $normalizedDto->timeoutSeconds,
                    'is_active'        => $dto->isActive,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->connectorRepository->findById($id)
                ?? throw new NotFoundException(Translator::trans('irm.connectors.not_found', ['id' => $id]));
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateConnector(
        UpdateIrmProvisioningConnectorDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmProvisioningConnector {
        $existing = $this->connectorRepository->findById($dto->id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('irm.connectors.not_found', ['id' => $dto->id]));
        }
        if ($existing->isInternalServiceAnker() || $existing->isSystem) {
            throw new ValidationException(Translator::trans('irm.internal_connector.use_internal_update'));
        }

        $name = trim($dto->name);
        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException(Translator::trans('irm.connectors.validation_name_required'));
        }

        $targetUrl = trim($dto->targetUrl);
        UrlSafetyValidator::assertSafeOutgoingUrl(
            url:                  $targetUrl,
            allowPrivate:         false,
            resolveDns:           true,
            contextLabel:         Translator::trans('irm.connectors.url_context_label'),
            requireDnsResolution: false,
        );

        $httpMethod = $this->normalizeHttpMethod($dto->httpMethod);
        $headerName = $this->validateHeaderName($dto->authType, $dto->authHeaderName);

        if ($dto->ciId !== null) {
            if ($this->cmdbRepository->findById($dto->ciId) === null) {
                throw new NotFoundException(Translator::trans('irm.connectors.validation_ci_not_found', ['id' => $dto->ciId]));
            }
        }

        // Anti-Credential-Rebinding (SA-M06): Bei geänderter Ziel-URL, Auth-Typ-Wechsel (z. B. hmac_sha256 -> bearer)
        // oder geänderten Auth-Header-Namen darf ein gespeichertes Secret niemals stillschweigend weiterverwendet werden.
        $targetChanged = $this->normalizeUrlForComparison($existing->targetUrl) !== $this->normalizeUrlForComparison($targetUrl);
        $authTypeChanged = $existing->authType !== $dto->authType;
        $headerNameChanged = $dto->authType === IrmConnectorAuthType::API_KEY_HEADER
            && strcasecmp((string) ($existing->authHeaderName ?? ''), (string) ($headerName ?? '')) !== 0;
        $rebindBlocked = $targetChanged || $authTypeChanged || $headerNameChanged;
        $submittedSecret = $dto->authSecret !== null ? trim($dto->authSecret) : '';

        if ($submittedSecret !== '' && strpbrk($submittedSecret, "\r\n\0") !== false) {
            throw new ValidationException(Translator::trans('irm.connectors.secret_invalid_chars', ['name' => $name]));
        }

        if (!$dto->authType->requiresSecret()) {
            $encryptedSecret = null;
        } elseif ($submittedSecret !== '') {
            $encryptedSecret = Crypto::encrypt($submittedSecret);
        } elseif ($dto->clearSecret || $rebindBlocked) {
            throw new ValidationException(
                $rebindBlocked
                    ? Translator::trans('irm.connectors.validation_secret_reenter_url_changed')
                    : Translator::trans('irm.connectors.validation_secret_required')
            );
        } elseif ($existing->hasSecret()) {
            $encryptedSecret = $existing->authSecretEncrypted;
        } else {
            throw new ValidationException(Translator::trans('irm.connectors.validation_secret_required'));
        }

        $normalizedDto = new UpdateIrmProvisioningConnectorDto(
            id:             $dto->id,
            name:           $name,
            ciId:           $dto->ciId,
            targetUrl:      $targetUrl,
            httpMethod:     $httpMethod,
            authType:       $dto->authType,
            authHeaderName: $headerName,
            authSecret:     null,
            clearSecret:    false,
            timeoutSeconds: max(2, min(30, $dto->timeoutSeconds)),
            isActive:       $dto->isActive,
        );

        $this->pdo->beginTransaction();
        try {
            $this->connectorRepository->update($normalizedDto, $encryptedSecret);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_provisioning_connector',
                entityId:    $dto->id,
                action:      'irm_provisioning_connector_updated',
                oldValues:   [
                    'name'             => $existing->name,
                    'ci_id'            => $existing->ciId,
                    'target_url'       => $existing->targetUrl,
                    'http_method'      => $existing->httpMethod,
                    'auth_type'        => $existing->authType->value,
                    'auth_header_name' => $existing->authHeaderName,
                    'has_secret'       => $existing->hasSecret(),
                    'timeout_seconds'  => $existing->timeoutSeconds,
                    'is_active'        => $existing->isActive,
                ],
                newValues:   [
                    'name'             => $name,
                    'ci_id'            => $dto->ciId,
                    'target_url'       => $targetUrl,
                    'http_method'      => $httpMethod,
                    'auth_type'        => $dto->authType->value,
                    'auth_header_name' => $headerName,
                    'has_secret'       => $encryptedSecret !== null,
                    'timeout_seconds'  => $normalizedDto->timeoutSeconds,
                    'is_active'        => $dto->isActive,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->connectorRepository->findById($dto->id) ?? $existing;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Aktualisiert den fest eingebauten ServiceAnker-System-Konnektor (Name, CI-Bindung, Aktivstatus).
     * Exklusiv für echte Systemadministratoren (`role_slug === 'admin'`); Aktivierung erfordert ein gebundenes CI (F-124).
     */
    public function updateInternalConnector(
        UpdateInternalServiceAnkerConnectorDto $dto,
        int $actorUserId,
        bool $actorIsSystemAdmin,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): IrmProvisioningConnector {
        if ($actorUserId <= 0 || !$actorIsSystemAdmin) {
            throw new AuthorizationException(Translator::trans('irm.internal_connector.admin_only'), 403);
        }

        $existing = $this->connectorRepository->findById($dto->id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('irm.connectors.not_found', ['id' => $dto->id]));
        }
        if (!$existing->isInternalServiceAnker()) {
            throw new ValidationException(Translator::trans('irm.internal_connector.test_not_internal'));
        }

        $name = trim($dto->name);
        if ($name === '' || strlen($name) > 150) {
            throw new ValidationException(Translator::trans('irm.connectors.validation_name_required'));
        }

        $ciId = ($dto->ciId !== null && $dto->ciId > 0) ? $dto->ciId : null;
        if ($ciId !== null && $this->cmdbRepository->findById($ciId) === null) {
            throw new NotFoundException(Translator::trans('irm.connectors.validation_ci_not_found', ['id' => $ciId]));
        }

        if ($dto->isActive && $ciId === null) {
            throw new ValidationException(Translator::trans('irm.internal_connector.validation_ci_required_to_activate'));
        }

        $normalizedDto = new UpdateInternalServiceAnkerConnectorDto(
            id:       $dto->id,
            name:     $name,
            ciId:     $ciId,
            isActive: $dto->isActive,
        );

        $this->pdo->beginTransaction();
        try {
            $this->connectorRepository->updateInternalSystemConnector($normalizedDto);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_provisioning_connector',
                entityId:    $dto->id,
                action:      'irm_provisioning_connector_updated',
                oldValues:   [
                    'name'           => $existing->name,
                    'connector_type' => $existing->connectorType->value,
                    'ci_id'          => $existing->ciId,
                    'is_active'      => $existing->isActive,
                ],
                newValues:   [
                    'name'           => $name,
                    'connector_type' => $existing->connectorType->value,
                    'ci_id'          => $ciId,
                    'is_active'      => $dto->isActive,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->connectorRepository->findById($dto->id) ?? $existing;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleConnector(
        int $id,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        bool $actorIsSystemAdmin = false,
    ): IrmProvisioningConnector {
        $existing = $this->connectorRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('irm.connectors.not_found', ['id' => $id]));
        }

        $nextState = !$existing->isActive;
        if ($existing->isInternalServiceAnker() || $existing->isSystem) {
            if ($actorUserId <= 0 || !$actorIsSystemAdmin) {
                throw new AuthorizationException(Translator::trans('irm.internal_connector.admin_only'), 403);
            }
            if ($nextState && ($existing->ciId === null || $existing->ciId <= 0)) {
                throw new ValidationException(Translator::trans('irm.internal_connector.validation_ci_required_to_activate'));
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->connectorRepository->toggleActive($id, $nextState);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_provisioning_connector',
                entityId:    $id,
                action:      'irm_provisioning_connector_toggled',
                oldValues:   ['is_active' => $existing->isActive],
                newValues:   ['is_active' => $nextState],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();

            return $this->connectorRepository->findById($id) ?? $existing;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteConnector(
        int $id,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
    ): void {
        $existing = $this->connectorRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('irm.connectors.not_found', ['id' => $id]));
        }

        if ($existing->isSystem || $existing->isInternalServiceAnker()) {
            throw new ValidationException(Translator::trans('irm.internal_connector.delete_protected'));
        }

        $this->pdo->beginTransaction();
        try {
            $this->connectorRepository->delete($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_provisioning_connector',
                entityId:    $id,
                action:      'irm_provisioning_connector_deleted',
                oldValues:   [
                    'name'       => $existing->name,
                    'ci_id'      => $existing->ciId,
                    'target_url' => $existing->targetUrl,
                ],
                newValues:   null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 2. Webhook-Ausführung & Live-Verbindungstest (SSRF- & TLS-gehärtet)
    // =========================================================================

    /**
     * Sendet einen Test-Ping an einen konfigurierten Provisionierungs-Konnektor (bzw. führt beim
     * internen ServiceAnker-Konnektor den In-Process-Selbsttest aus) und speichert das Ergebnis.
     *
     * @return array{success: bool, http_code: int, error: ?string, summary?: string}
     */
    public function testConnector(
        int $id,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        bool $actorIsSystemAdmin = false,
    ): array {
        $connector = $this->connectorRepository->findById($id);
        if ($connector === null) {
            throw new NotFoundException(Translator::trans('irm.connectors.not_found', ['id' => $id]));
        }

        $now = $this->clock->now();

        if ($connector->isInternalServiceAnker()) {
            if ($actorUserId <= 0 || !$actorIsSystemAdmin) {
                throw new AuthorizationException(Translator::trans('irm.internal_connector.admin_only'), 403);
            }
            if ($this->internalConnectorService === null) {
                throw new RuntimeException(Translator::trans('irm.internal_connector.service_unavailable'));
            }

            $selfTest = $this->internalConnectorService->runSelfTest($connector);
            $status = $selfTest['success'] ? 'ok' : 'error';
            $message = $selfTest['summary'];

            $this->connectorRepository->recordTestResult($connector->id, $status, $message, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'irm_provisioning_connector',
                entityId:    $connector->id,
                action:      'irm_provisioning_connector_tested',
                oldValues:   null,
                newValues:   [
                    'connector_type' => $connector->connectorType->value,
                    'status'         => $status,
                    'summary'        => $message,
                    'error'          => $selfTest['error'],
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            return $selfTest;
        }

        $payload = [
            'event'        => 'irm.provisioning.ping',
            'connector_id' => $connector->id,
            'connector'    => $connector->name,
            'ci'           => $connector->ciId !== null ? [
                'id'        => $connector->ciId,
                'name'      => $connector->ciName,
                'ci_number' => $connector->ciNumber,
            ] : null,
            'timestamp'    => $now->format('c'),
        ];

        try {
            $result = $this->sendWebhookRequest($connector, 'irm.provisioning.ping', $payload);
        } catch (Throwable $e) {
            $result = [
                'success'       => false,
                'http_code'     => 0,
                'error'         => $e->getMessage(),
                'response_body' => null,
            ];
        }

        $status = $result['success'] ? 'ok' : 'error';
        $message = $result['success']
            ? 'HTTP ' . $result['http_code']
            : ($result['error'] ?? ('HTTP ' . $result['http_code']));

        $this->connectorRepository->recordTestResult($connector->id, $status, $message, $now);

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'irm_provisioning_connector',
            entityId:    $connector->id,
            action:      'irm_provisioning_connector_tested',
            oldValues:   null,
            newValues:   [
                'status'    => $status,
                'http_code' => $result['http_code'],
                'error'     => $result['error'],
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return [
            'success'   => $result['success'],
            'http_code' => $result['http_code'],
            'error'     => $result['error'],
        ];
    }

    /**
     * Führt einen konkreten IRM-Provisionierungsauftrag (`grant`/`revoke`) gegen einen Konnektor aus.
     *
     * @return array{http_code: int, connector_id: int, connector_name: string}
     */
    public function dispatchProvisioningRequest(
        IrmProvisioningConnector $connector,
        IrmProvisioningQueueItem $item,
    ): array {
        if ($connector->isInternalServiceAnker()) {
            throw new RuntimeException(Translator::trans('irm.internal_connector.dispatch_via_webhook_forbidden'));
        }

        if (!$connector->isActive) {
            throw new RuntimeException(Translator::trans('irm.connectors.dispatch_inactive', [
                'name' => $connector->name,
            ]));
        }

        $eventName = 'irm.provisioning.' . $item->action->value;
        $payload = [
            'event'         => $eventName,
            'queue_item_id' => $item->id,
            'action'        => $item->action->value,
            'ci'            => [
                'id'   => $item->ciId,
                'name' => $item->ciName,
            ],
            'user'          => [
                'id'      => $item->userId,
                'name'    => $item->userName,
                'email'   => $item->userEmail,
                'ldap_dn' => $item->userLdapDn,
            ],
            'entitlement'   => [
                'name'                => $item->entitlementName,
                'identifier'          => $item->entitlementIdentifier,
                'provisioning_target' => $item->provisioningTarget ?? $item->entitlementIdentifier,
            ],
            'timestamp'     => $this->clock->now()->format('c'),
        ];

        $res = $this->sendWebhookRequest($connector, $eventName, $payload);
        if (!$res['success']) {
            $detail = $res['error'] ?? ('HTTP ' . $res['http_code']);
            throw new RuntimeException(Translator::trans('irm.connectors.dispatch_failed', [
                'name'   => $connector->name,
                'detail' => $detail,
            ]));
        }

        return [
            'http_code'      => $res['http_code'],
            'connector_id'   => $connector->id,
            'connector_name' => $connector->name,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{success: bool, http_code: int, error: ?string, response_body: ?string}
     */
    private function sendWebhookRequest(
        IrmProvisioningConnector $connector,
        string $eventName,
        array $payload,
    ): array {
        $safe = UrlSafetyValidator::assertSafeOutgoingUrl(
            url:                  $connector->targetUrl,
            allowPrivate:         false,
            resolveDns:           true,
            contextLabel:         Translator::trans('irm.connectors.url_context_label'),
            requireDnsResolution: $this->httpTransport === null,
        );

        $jsonBody = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
            'User-Agent: ServiceAnker-IRM-Provisioning/1.0',
            'X-ServiceAnker-Event: ' . $eventName,
            'X-ServiceAnker-Timestamp: ' . $this->clock->now()->format('c'),
        ];

        if ($connector->authType->requiresSecret()) {
            $decryptedSecret = $this->decryptSecretFailClosed($connector);
            if ($connector->authType === IrmConnectorAuthType::BEARER) {
                $headers[] = 'Authorization: Bearer ' . $decryptedSecret;
            } elseif ($connector->authType === IrmConnectorAuthType::API_KEY_HEADER) {
                $hdr = $this->validateHeaderName($connector->authType, $connector->authHeaderName);
                $headers[] = $hdr . ': ' . $decryptedSecret;
            } elseif ($connector->authType === IrmConnectorAuthType::HMAC_SHA256) {
                $sig = hash_hmac('sha256', $jsonBody, $decryptedSecret);
                $headers[] = 'X-ServiceAnker-Signature: sha256=' . $sig;
            }
        }

        $headers = UrlSafetyValidator::assertSafeHttpHeaders($headers);

        if ($this->httpTransport !== null) {
            return ($this->httpTransport)(
                $connector->targetUrl,
                $connector->httpMethod,
                $headers,
                $jsonBody,
                $connector->timeoutSeconds,
                $safe
            );
        }

        $ch = curl_init($connector->targetUrl);
        if ($ch === false) {
            throw new RuntimeException('cURL konnte nicht initialisiert werden.');
        }

        try {
            UrlSafetyValidator::applyCurlOptions($ch, $safe['host'], $safe['port'], $safe['resolved_ips']);
            UrlSafetyValidator::applyOptionalCorporateProxy($ch, $safe['host'], true);

            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $connector->httpMethod);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(5, $connector->timeoutSeconds));
            curl_setopt($ch, CURLOPT_TIMEOUT, $connector->timeoutSeconds);

            $res = UrlSafetyValidator::execCurlBounded($ch, 262144);
            $httpCode = (int) $res['http_code'];
            $body = is_string($res['body']) ? $res['body'] : null;

            if ($res['errno'] !== 0) {
                return [
                    'success'       => false,
                    'http_code'     => $httpCode,
                    'error'         => $res['error'] !== '' ? $res['error'] : 'Netzwerkfehler (cURL #' . $res['errno'] . ')',
                    'response_body' => $body,
                ];
            }

            $ok = $httpCode >= 200 && $httpCode < 300;
            return [
                'success'       => $ok,
                'http_code'     => $httpCode,
                'error'         => $ok ? null : ('HTTP ' . $httpCode),
                'response_body' => $body,
            ];
        } finally {
            curl_close($ch);
        }
    }

    private function decryptSecretFailClosed(IrmProvisioningConnector $connector): string
    {
        if (!$connector->hasSecret()) {
            throw new RuntimeException(Translator::trans('irm.connectors.secret_missing', ['name' => $connector->name]));
        }

        $plain = Crypto::decrypt($connector->authSecretEncrypted);
        if ($plain === null || $plain === '') {
            error_log(sprintf('[IRM] Fail-closed decrypt error for provisioning connector #%d (%s).', $connector->id, $connector->name));
            throw new RuntimeException(Translator::trans('irm.connectors.secret_decrypt_failed', ['name' => $connector->name]));
        }

        if (strpbrk($plain, "\r\n\0") !== false) {
            throw new RuntimeException(Translator::trans('irm.connectors.secret_invalid_chars', ['name' => $connector->name]));
        }

        return $plain;
    }

    private function normalizeHttpMethod(string $method): string
    {
        $upper = strtoupper(trim($method));
        if (!in_array($upper, self::ALLOWED_HTTP_METHODS, true)) {
            throw new ValidationException(Translator::trans('irm.connectors.validation_invalid_method'));
        }
        return $upper;
    }

    private function validateHeaderName(IrmConnectorAuthType $authType, ?string $headerName): ?string
    {
        if ($authType !== IrmConnectorAuthType::API_KEY_HEADER) {
            return null;
        }

        $clean = trim((string) $headerName);
        if ($clean === '' || preg_match('/^[A-Za-z0-9\-]{1,100}$/', $clean) !== 1) {
            throw new ValidationException(Translator::trans('irm.connectors.validation_invalid_header'));
        }

        // SA-M06: Hop-by-Hop-, HTTP-Framing- und interne System-Header blockieren
        $lower = strtolower($clean);
        $denied = [
            'host',
            'cookie',
            'set-cookie',
            'content-length',
            'content-type',
            'transfer-encoding',
            'connection',
            'keep-alive',
            'proxy-authorization',
            'proxy-authenticate',
            'proxy-connection',
            'te',
            'trailer',
            'upgrade',
            'origin',
            'referer',
            'accept',
            'user-agent',
            'forwarded',
            'x-forwarded-for',
            'x-forwarded-host',
            'x-forwarded-proto',
        ];
        if (in_array($lower, $denied, true) || str_starts_with($lower, 'x-serviceanker-')) {
            throw new ValidationException(Translator::trans('irm.connectors.validation_invalid_header'));
        }

        return $clean;
    }

    private function normalizeUrlForComparison(string $url): string
    {
        return rtrim(strtolower(trim($url)), '/');
    }
}
