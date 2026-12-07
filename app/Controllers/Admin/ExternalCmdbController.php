<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\ResolveConflictDto;
use App\DTOs\SaveExternalConnectorDto;
use App\Enums\CmdbConflictStatus;
use App\Enums\CmdbProviderType;
use App\Enums\CmdbSyncMode;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Repositories\CmdbSyncConflictRepository;
use App\Repositories\CmdbSyncQueueRepository;
use App\Services\Cmdb\ExternalCmdbAdapterFactory;
use App\Services\ExternalCmdbConflictService;
use App\Services\ExternalCmdbSyncService;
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
    ) {}

    public function index(Request $request): void
    {
        try {
            $connectors = $this->connectorRepository->findAll();
            $pendingQueueCount = $this->queueRepository->countPending();
            $openConflictCount = $this->conflictRepository->countOpen();
        } catch (Throwable $e) {
            $connectors = [];
            $pendingQueueCount = 0;
            $openConflictCount = 0;
            Session::setFlash('error', Translator::trans('cmdb.messages.external_tables_missing'));
        }

        View::render('admin/cmdb_external/index', [
            'pageTitle'         => Translator::trans('cmdb.page_titles.external_index'),
            'connectors'        => $connectors,
            'pendingQueueCount' => $pendingQueueCount,
            'openConflictCount' => $openConflictCount,
            'flashSuccess'      => Session::getFlash('success'),
            'flashError'        => Session::getFlash('error'),
        ]);
    }

    public function create(Request $request): void
    {
        View::render('admin/cmdb_external/form', [
            'pageTitle'     => Translator::trans('cmdb.page_titles.external_create'),
            'connector'     => null,
            'providers'     => CmdbProviderType::cases(),
            'syncModes'     => CmdbSyncMode::cases(),
            'flashError'    => Session::getFlash('error'),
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

            $id = $this->connectorRepository->insert($dto);

            Session::setFlash('success', Translator::trans('cmdb.messages.external_created', ['name' => $name]));
            Response::redirect('/admin/cmdb/external');
        } catch (Throwable $e) {
            Session::setFlash('error', $e->getMessage());
            Response::redirect('/admin/cmdb/external/create');
        }
    }

    public function edit(Request $request): void
    {
        $id = (int) $request->param('id');
        $connector = $this->connectorRepository->findById($id);

        if (!$connector) {
            Session::setFlash('error', Translator::trans('cmdb.messages.external_not_found', ['id' => $id]));
            Response::redirect('/admin/cmdb/external');
            return;
        }

        View::render('admin/cmdb_external/form', [
            'pageTitle'  => Translator::trans('cmdb.page_titles.external_edit', ['name' => $connector->name]),
            'connector'  => $connector,
            'providers'  => CmdbProviderType::cases(),
            'syncModes'  => CmdbSyncMode::cases(),
            'flashError' => Session::getFlash('error'),
        ]);
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $connector = $this->connectorRepository->findById($id);

        if (!$connector) {
            Session::setFlash('error', Translator::trans('cmdb.messages.external_not_found_short', ['id' => $id]));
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
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($apiUrl, allowPrivate: false, resolveDns: true, contextLabel: 'External-CMDB API-URL');

            $oldParts = parse_url($existingConnector->apiUrl);
            $newParts = parse_url($apiUrl);
            $endpointChanged = strtolower((string) ($oldParts['host'] ?? '')) !== strtolower((string) ($newParts['host'] ?? ''))
                || (int) ($oldParts['port'] ?? 0) !== (int) ($newParts['port'] ?? 0)
                || (strtolower((string) ($oldParts['scheme'] ?? '')) === 'https' && strtolower((string) ($newParts['scheme'] ?? '')) !== 'https');

            if ($endpointChanged && $apiKey === '') {
                throw new ValidationException(Translator::trans('cmdb.messages.external_api_key_reenter'));
            }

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

            $this->connectorRepository->update($id, $dto);

            Session::setFlash('success', Translator::trans('cmdb.messages.external_updated', ['name' => $name]));
            Response::redirect('/admin/cmdb/external');
        } catch (Throwable $e) {
            Session::setFlash('error', $e->getMessage());
            Response::redirect("/admin/cmdb/external/{$id}/edit");
        }
    }

    public function toggle(Request $request): void
    {
        $id = (int) $request->param('id');
        $this->connectorRepository->toggleActive($id);

        Session::setFlash('success', Translator::trans('cmdb.messages.external_toggled'));
        Response::redirect('/admin/cmdb/external');
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        $this->connectorRepository->delete($id);

        Session::setFlash('success', Translator::trans('cmdb.messages.external_deleted'));
        Response::redirect('/admin/cmdb/external');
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
            Session::setFlash('success', Translator::trans('cmdb.messages.external_sync_completed', [
                'total'     => $stats['total'],
                'created'   => $stats['created'],
                'updated'   => $stats['updated'],
                'conflicts' => $stats['conflicts'],
            ]));
        } catch (Throwable $e) {
            Session::setFlash('error', Translator::trans('cmdb.messages.external_sync_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/cmdb/external');
    }

    public function conflicts(Request $request): void
    {
        try {
            $conflicts = $this->conflictService->listOpenConflicts();
        } catch (Throwable $e) {
            $conflicts = [];
            Session::setFlash('error', Translator::trans('cmdb.messages.external_conflicts_table_missing'));
        }

        View::render('admin/cmdb_external/conflicts', [
            'pageTitle'    => Translator::trans('cmdb.page_titles.external_conflicts'),
            'conflicts'    => $conflicts,
            'flashSuccess' => Session::getFlash('success'),
            'flashError'   => Session::getFlash('error'),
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

            Session::setFlash('success', Translator::trans('cmdb.messages.external_conflict_resolved'));
        } catch (Throwable $e) {
            Session::setFlash('error', Translator::trans('cmdb.messages.external_conflict_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/cmdb/external/conflicts');
    }
}

