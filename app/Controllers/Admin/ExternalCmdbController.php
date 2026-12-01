<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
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
            Session::setFlash('error', 'Hinweis: Die Datenbanktabellen für externe CMDB-Connectors sind noch nicht initialisiert. Bitte führen Sie die Migration 052 aus (z. B. via php cli/migrate.php).');
        }

        View::render('admin/cmdb_external/index', [
            'pageTitle'         => 'Externe CMDB-Quellen – ServiceAnker',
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
            'pageTitle'     => 'Neuen Inventar-Connector (CMDB) anlegen – ServiceAnker',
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
                throw new ValidationException('Name und API-URL sind Pflichtfelder.');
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

            Session::setFlash('success', "Externer CMDB-Connector '{$name}' wurde erfolgreich angelegt.");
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
            Session::setFlash('error', "Connector #{$id} wurde nicht gefunden.");
            Response::redirect('/admin/cmdb/external');
            return;
        }

        View::render('admin/cmdb_external/form', [
            'pageTitle'  => "Connector bearbeiten: {$connector->name} – ServiceAnker",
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
            Session::setFlash('error', "Connector #{$id} nicht gefunden.");
            Response::redirect('/admin/cmdb/external');
            return;
        }

        try {
            $existingConnector = $this->connectorRepository->findById($id);
            if ($existingConnector === null) {
                throw new ValidationException("Connector #{$id} nicht gefunden.");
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
                throw new ValidationException('Name und API-URL sind Pflichtfelder.');
            }
            \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($apiUrl, allowPrivate: false, resolveDns: true, contextLabel: 'External-CMDB API-URL');

            $oldParts = parse_url($existingConnector->apiUrl);
            $newParts = parse_url($apiUrl);
            $endpointChanged = strtolower((string) ($oldParts['host'] ?? '')) !== strtolower((string) ($newParts['host'] ?? ''))
                || (int) ($oldParts['port'] ?? 0) !== (int) ($newParts['port'] ?? 0)
                || (strtolower((string) ($oldParts['scheme'] ?? '')) === 'https' && strtolower((string) ($newParts['scheme'] ?? '')) !== 'https');

            if ($endpointChanged && $apiKey === '') {
                throw new ValidationException('Bei Änderung der API-URL (Host/Port) oder Herabstufung von HTTPS muss der API-Schlüssel aus Sicherheitsgründen neu eingegeben werden.');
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

            Session::setFlash('success', "Connector '{$name}' wurde aktualisiert.");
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

        Session::setFlash('success', 'Connector-Status erfolgreich umgeschaltet.');
        Response::redirect('/admin/cmdb/external');
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->param('id');
        $this->connectorRepository->delete($id);

        Session::setFlash('success', 'Connector wurde gelöscht.');
        Response::redirect('/admin/cmdb/external');
    }

    public function testConnection(Request $request): void
    {
        $id = (int) $request->param('id');
        $connector = $this->connectorRepository->findById($id);

        if (!$connector) {
            Response::jsonError("Connector #{$id} nicht gefunden.", 404);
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
            Response::jsonError('Verbindungstest fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    public function syncNow(Request $request): void
    {
        $id = (int) $request->param('id');
        $user = Session::getUser();
        $userId = $user ? (int) $user['id'] : null;

        try {
            $stats = $this->syncService->syncConnector($id, $userId);
            Session::setFlash('success', sprintf(
                "Synchronisation abgeschlossen: %d Assets abgefragt (%d neu angelegt, %d aktualisiert, %d Konflikte).",
                $stats['total'],
                $stats['created'],
                $stats['updated'],
                $stats['conflicts']
            ));
        } catch (Throwable $e) {
            Session::setFlash('error', 'Synchronisationsfehler: ' . $e->getMessage());
        }

        Response::redirect('/admin/cmdb/external');
    }

    public function conflicts(Request $request): void
    {
        try {
            $conflicts = $this->conflictService->listOpenConflicts();
        } catch (Throwable $e) {
            $conflicts = [];
            Session::setFlash('error', 'Hinweis: Die Konflikttabelle ist noch nicht initialisiert. Bitte führen Sie Migration 052 aus.');
        }

        View::render('admin/cmdb_external/conflicts', [
            'pageTitle'    => 'Synchronisationskonflikte – Inventar (CMDB) – ServiceAnker',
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

            Session::setFlash('success', 'Konflikt wurde erfolgreich aufgelöst.');
        } catch (Throwable $e) {
            Session::setFlash('error', 'Fehler bei der Konfliktauflösung: ' . $e->getMessage());
        }

        Response::redirect('/admin/cmdb/external/conflicts');
    }
}

