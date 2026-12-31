<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\SystemClock;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\PaginationDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ResolveConflictDto;
use App\DTOs\SaveExternalConnectorDto;
use App\Enums\CmdbConflictStatus;
use App\Enums\CmdbProviderType;
use App\Enums\CmdbSyncMode;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Repositories\CmdbSyncConflictRepository;
use App\Repositories\CmdbSyncQueueRepository;
use App\Services\AuditLoggerService;
use App\Services\Cmdb\ExternalCmdbAdapterFactory;
use App\Services\ExternalCmdbConflictService;
use App\Services\ExternalCmdbSyncService;
use PDO;
use Throwable;

final readonly class ExternalCmdbController
{
    public function __construct(
        private CmdbExternalConnectorRepository $connectorRepository,
        private CmdbSyncQueueRepository $queueRepository,
        private CmdbSyncConflictRepository $conflictRepository,
        private ExternalCmdbSyncService $syncService,
        private ExternalCmdbConflictService $conflictService,
        private ExternalCmdbAdapterFactory $adapterFactory,
        private ?AuditLoggerService $auditLogger = null,
        private ?PDO $pdo = null,
    ) {}

    public function index(Request $request): void
    {
        try {
            $allConnectors = $this->connectorRepository->findAll();
            $pendingQueueCount = $this->queueRepository->countPending();
            $openConflictCount = $this->conflictRepository->countOpen();
        } catch (Throwable $e) {
            $allConnectors = [];
            $pendingQueueCount = 0;
            $openConflictCount = 0;
            Session::flash('error', Translator::trans('cmdb.messages.external_tables_missing'));
        }

        $activeCount = count(array_filter($allConnectors, static fn($c): bool => $c->isActive));
        $pagedConnectors = PaginationDto::paginateArray(
            allItems:        $allConnectors,
            request:         $request,
            basePath:        '/admin/cmdb/external',
            autoModeEnabled: true,
            viewportKey:     'admin_cmdb_external',
        );

        View::render('admin/cmdb_external/index', [
            'pageTitle'         => Translator::trans('cmdb.page_titles.external_index'),
            'connectors'        => $pagedConnectors['items'],
            'pagination'        => $pagedConnectors['pagination'],
            'activeCount'       => $activeCount,
            'totalConnectors'   => count($allConnectors),
            'pendingQueueCount' => $pendingQueueCount,
            'openConflictCount' => $openConflictCount,
        ]);
    }

    public function create(Request $request): void
    {
        View::render('admin/cmdb_external/form', [
            'pageTitle'     => Translator::trans('cmdb.page_titles.external_create'),
            'connector'     => null,
            'providers'     => CmdbProviderType::cases(),
            'syncModes'     => CmdbSyncMode::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        try {
            $name = trim((string) $request->input('name', ''));
            $providerVal = trim((string) $request->input('provider', 'idoit'));
            $apiUrl = trim((string) $request->input('api_url', ''));
            $apiKey = trim((string) $request->input('api_key', ''));
            $webhookSecret = trim((string) $request->input('webhook_secret', ''));
            $tenantId = trim((string) $request->input('tenant_id', ''));
            $syncModeVal = trim((string) $request->input('sync_mode', 'bidirectional'));
            $interval = (int) $request->input('sync_interval_minutes', 30);
            $isActive = filter_var($request->input('is_active', '0'), FILTER_VALIDATE_BOOL);

            if ($name === '' || $apiUrl === '') {
                throw new ValidationException(Translator::trans('cmdb.messages.external_required_fields'));
            }
            if ($apiKey !== '' && strpbrk($apiKey, "\r\n\0") !== false) {
                throw new ValidationException('Der API-Key darf keine Zeilenumbrüche oder NUL-Bytes enthalten.');
            }
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($apiUrl, allowPrivate: false, resolveDns: true, contextLabel: 'External-CMDB API-URL');

            $provider = CmdbProviderType::tryFrom($providerVal) ?? CmdbProviderType::IDOIT;
            $syncMode = CmdbSyncMode::tryFrom($syncModeVal) ?? CmdbSyncMode::BIDIRECTIONAL;

            $dto = new SaveExternalConnectorDto(
                name: $name,
                provider: $provider,
                apiUrl: $apiUrl,
                apiKey: $apiKey !== '' ? $apiKey : null,
                tenantId: $tenantId !== '' ? $tenantId : null,
                isActive: $isActive,
                syncMode: $syncMode,
                syncIntervalMinutes: max(5, $interval),
                webhookSecret: $webhookSecret !== '' ? $webhookSecret : null,
            );

            $actorId = (int) Session::get('user_id', 0) ?: null;
            $this->runTransactionalAudit(function () use ($dto, $name, $provider, $apiUrl, $syncMode, $isActive, $actorId, $request): void {
                $id = $this->connectorRepository->insert($dto);
                $this->recordConnectorAudit($actorId, $id, 'external_cmdb_connector_created', null, [
                    'name'      => $name,
                    'provider'  => $provider->value,
                    'api_url'   => $apiUrl,
                    'sync_mode' => $syncMode->value,
                    'is_active' => $isActive,
                ], $request);
            });

            Session::flash('success', Translator::trans('cmdb.messages.external_created', ['name' => $name]));
            Response::redirect('/admin/cmdb/external');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/cmdb/external/create');
        }
    }

    public function edit(Request $request): void
    {
        $id = (int) $request->param('id');
        $connector = $this->connectorRepository->findById($id);

        if (!$connector) {
            Session::flash('error', Translator::trans('cmdb.messages.external_not_found', ['id' => $id]));
            Response::redirect('/admin/cmdb/external');
            return;
        }

        View::render('admin/cmdb_external/form', [
            'pageTitle'  => Translator::trans('cmdb.page_titles.external_edit', ['name' => $connector->name]),
            'connector'  => $connector,
            'providers'  => CmdbProviderType::cases(),
            'syncModes'  => CmdbSyncMode::cases(),
        ]);
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $connector = $this->connectorRepository->findById($id);

        if (!$connector) {
            Session::flash('error', Translator::trans('cmdb.messages.external_not_found_short', ['id' => $id]));
            Response::redirect('/admin/cmdb/external');
            return;
        }

        try {
            $existingConnector = $this->connectorRepository->findById($id);
            if ($existingConnector === null) {
                throw new ValidationException(Translator::trans('cmdb.messages.external_not_found_short', ['id' => $id]));
            }

            $name = trim((string) $request->input('name', ''));
            $providerVal = trim((string) $request->input('provider', 'idoit'));
            $apiUrl = trim((string) $request->input('api_url', ''));
            $apiKey = trim((string) $request->input('api_key', ''));
            $webhookSecret = trim((string) $request->input('webhook_secret', ''));
            $tenantId = trim((string) $request->input('tenant_id', ''));
            $syncModeVal = trim((string) $request->input('sync_mode', 'bidirectional'));
            $interval = (int) $request->input('sync_interval_minutes', 30);
            $isActive = filter_var($request->input('is_active', '0'), FILTER_VALIDATE_BOOL);

            if ($name === '' || $apiUrl === '') {
                throw new ValidationException(Translator::trans('cmdb.messages.external_required_fields'));
            }
            if ($apiKey !== '' && strpbrk($apiKey, "\r\n\0") !== false) {
                throw new ValidationException('Der API-Key darf keine Zeilenumbrüche oder NUL-Bytes enthalten.');
            }
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($apiUrl, allowPrivate: false, resolveDns: true, contextLabel: 'External-CMDB API-URL');

            $provider = CmdbProviderType::tryFrom($providerVal) ?? CmdbProviderType::IDOIT;
            $syncMode = CmdbSyncMode::tryFrom($syncModeVal) ?? CmdbSyncMode::BIDIRECTIONAL;

            // SA-AUD-M02: Anti-Credential-Rebinding inkl. URL-Pfad, Query, Provider & Tenant-ID
            $existingTenant = trim((string) ($existingConnector->tenantId ?? ''));
            $endpointChanged = !\App\Core\UrlSafetyValidator::isSameCredentialTarget($existingConnector->apiUrl, $apiUrl)
                || $existingConnector->provider !== $provider
                || $existingTenant !== $tenantId;

            if ($endpointChanged && $apiKey === '') {
                throw new ValidationException(Translator::trans('cmdb.messages.external_api_key_reenter'));
            }

            $dto = new SaveExternalConnectorDto(
                name: $name,
                provider: $provider,
                apiUrl: $apiUrl,
                apiKey: $apiKey !== '' ? $apiKey : null,
                tenantId: $tenantId !== '' ? $tenantId : null,
                isActive: $isActive,
                syncMode: $syncMode,
                syncIntervalMinutes: max(5, $interval),
                webhookSecret: $webhookSecret !== '' ? $webhookSecret : null,
            );

            $actorId = (int) Session::get('user_id', 0) ?: null;
            $this->runTransactionalAudit(function () use ($id, $dto, $existingConnector, $name, $provider, $apiUrl, $syncMode, $isActive, $actorId, $request): void {
                $this->connectorRepository->update($id, $dto);
                $this->recordConnectorAudit($actorId, $id, 'external_cmdb_connector_updated', [
                    'name'      => $existingConnector->name,
                    'provider'  => $existingConnector->provider->value,
                    'api_url'   => $existingConnector->apiUrl,
                    'sync_mode' => $existingConnector->syncMode->value,
                    'is_active' => $existingConnector->isActive,
                ], [
                    'name'      => $name,
                    'provider'  => $provider->value,
                    'api_url'   => $apiUrl,
                    'sync_mode' => $syncMode->value,
                    'is_active' => $isActive,
                ], $request);
            });

            Session::flash('success', Translator::trans('cmdb.messages.external_updated', ['name' => $name]));
            Response::redirect('/admin/cmdb/external');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/cmdb/external/{$id}/edit");
        }
    }

    public function toggle(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = $this->connectorRepository->findById($id);
        $actorId = (int) Session::get('user_id', 0) ?: null;
        $this->runTransactionalAudit(function () use ($id, $existing, $actorId, $request): void {
            $this->connectorRepository->toggleActive($id);
            $this->recordConnectorAudit(
                $actorId,
                $id,
                'external_cmdb_connector_toggled',
                $existing !== null ? ['is_active' => $existing->isActive] : null,
                $existing !== null ? ['is_active' => !$existing->isActive] : null,
                $request
            );
        });

        Session::flash('success', Translator::trans('cmdb.messages.external_toggled'));
        Response::redirect('/admin/cmdb/external');
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        $existing = $this->connectorRepository->findById($id);
        $actorId = (int) Session::get('user_id', 0) ?: null;
        $this->runTransactionalAudit(function () use ($id, $existing, $actorId, $request): void {
            $this->connectorRepository->delete($id);
            $this->recordConnectorAudit(
                $actorId,
                $id,
                'external_cmdb_connector_deleted',
                $existing !== null ? ['name' => $existing->name, 'provider' => $existing->provider->value, 'api_url' => $existing->apiUrl] : null,
                null,
                $request
            );
        });

        Session::flash('success', Translator::trans('cmdb.messages.external_deleted'));
        Response::redirect('/admin/cmdb/external');
    }

    private function runTransactionalAudit(callable $fn): void
    {
        $pdo = $this->resolvePdo();
        $startedTx = ($pdo !== null && !$pdo->inTransaction());
        if ($startedTx) {
            $pdo->beginTransaction();
        }
        try {
            $fn();
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    private function recordConnectorAudit(
        ?int $actorUserId,
        int $entityId,
        string $action,
        ?array $oldValues,
        ?array $newValues,
        Request $request
    ): void {
        $logger = $this->auditLogger;
        if ($logger === null) {
            $pdo = $this->resolvePdo();
            if ($pdo !== null) {
                $logger = new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock());
            }
        }
        $logger?->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'external_cmdb_connector',
            entityId:    $entityId,
            action:      $action,
            oldValues:   $oldValues,
            newValues:   $newValues,
            ipAddress:   $request->ip(),
            userAgent:   $request->userAgent(),
        ));
    }

    private function resolvePdo(): ?PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        try {
            return Database::getConnection();
        } catch (Throwable) {
            return null;
        }
    }

    public function testConnection(Request $request): void
    {
        $id = (int) $request->param('id');
        $connector = $this->connectorRepository->findById($id);

        if (!$connector) {
            Response::jsonError(Translator::trans('cmdb.messages.external_not_found_short', ['id' => $id]), 404);
            return;
        }

        try {
            $adapter = $this->adapterFactory->create($connector);
            $result = $adapter->testConnection();

            Response::jsonSuccess([
                'success'        => $result->success,
                'message'        => $result->message,
                'responseTimeMs' => $result->responseTimeMs,
                'version'        => $result->version,
            ]);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('cmdb.messages.external_connection_test_failed', ['message' => $e->getMessage()]), 500);
        }
    }

    public function syncNow(Request $request): void
    {
        $id = (int) $request->param('id');
        $user = Session::getUser();
        $userId = $user ? (int) $user['id'] : null;

        try {
            $stats = $this->syncService->syncConnector($id, $userId);
            Session::flash('success', Translator::trans('cmdb.messages.external_sync_completed', [
                'total'     => $stats['total'],
                'created'   => $stats['created'],
                'updated'   => $stats['updated'],
                'conflicts' => $stats['conflicts'],
            ]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.external_sync_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/cmdb/external');
    }

    public function conflicts(Request $request): void
    {
        try {
            $conflicts = $this->conflictService->listOpenConflicts();
        } catch (Throwable $e) {
            $conflicts = [];
            Session::flash('error', Translator::trans('cmdb.messages.external_conflicts_table_missing'));
        }

        View::render('admin/cmdb_external/conflicts', [
            'pageTitle'    => Translator::trans('cmdb.page_titles.external_conflicts'),
            'conflicts'    => $conflicts,
        ]);
    }

    public function resolveConflict(Request $request): void
    {
        $id = (int) $request->param('id');
        $user = Session::getUser();
        $userId = $user ? (int) $user['id'] : 0;

        $strategy = trim((string) $request->input('strategy', 'local_wins'));
        $notes = trim((string) $request->input('notes', ''));

        $resolution = match ($strategy) {
            'remote_wins' => CmdbConflictStatus::RESOLVED_REMOTE,
            'ignore'      => CmdbConflictStatus::IGNORED,
            default       => CmdbConflictStatus::RESOLVED_LOCAL,
        };

        try {
            $this->conflictService->resolveConflict(new ResolveConflictDto(
                conflictId: $id,
                resolution: $resolution,
                notes: $notes !== '' ? $notes : null
            ), $userId);

            Session::flash('success', Translator::trans('cmdb.messages.external_conflict_resolved'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('cmdb.messages.external_conflict_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/cmdb/external/conflicts');
    }
}

