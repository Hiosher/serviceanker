<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\ExportExecutionRequestDto;
use App\DTOs\FieldMappingItemDto;
use App\DTOs\ImportExecutionRequestDto;
use App\DTOs\ImportPreviewRequestDto;
use App\DTOs\PaginationDto;
use App\DTOs\SaveImportExportTemplateDto;
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use App\Repositories\ImportJobRepository;
use App\Services\ExportService;
use App\Services\ImportExportTemplateService;
use App\Services\ImportService;
use Throwable;

final readonly class DataManagementController
{
    public function __construct(
        private ImportExportTemplateService $templateService,
        private ImportService $importService,
        private ExportService $exportService,
        private ImportJobRepository $jobRepository
    ) {}

    public function index(Request $request): void
    {
        if (Session::hasPermission('data.templates.manage')) {
            Response::redirect('/data/templates/import');
        }
        if (Session::hasPermission('data.cmdb.import') || Session::hasPermission('data.irm.import')) {
            Response::redirect('/data/import');
        }
        if (Session::hasPermission('data.cmdb.export') || Session::hasPermission('data.irm.export')) {
            Response::redirect('/data/export');
        }
        if (Session::hasPermission('data.history.view')) {
            Response::redirect('/data/history');
        }
        Response::abort($request, 403, Translator::trans('common.errors.forbidden_default'));
    }

    /**
     * Tab 1: Import-Vorlagen
     */
    public function importTemplates(Request $request): void
    {
        $domainStr = trim((string) $request->input('domain', ''));
        $domain = $domainStr !== '' ? ImportExportDomain::tryFrom($domainStr) : null;

        $allTemplates = $this->templateService->listTemplates($domain, ImportExportType::IMPORT);
        $pagedTemplates = PaginationDto::paginateArray(
            allItems:        $allTemplates,
            request:         $request,
            basePath:        '/data/templates/import',
            queryParams:     ['domain' => $domain?->value ?? ''],
            autoModeEnabled: true,
            viewportKey:     'data_import_templates',
        );

        View::render('data/templates_import', [
            'pageTitle'       => Translator::trans('admin_templates.page_titles.data_import_templates'),
            'templates'       => $pagedTemplates['items'],
            'pagination'      => $pagedTemplates['pagination'],
            'selectedDomain'  => $domain,
            'domains'         => ImportExportDomain::cases(),
            'activeTab'       => 'import_templates',
        ]);
    }

    /**
     * Tab 3: Export-Vorlagen
     */
    public function exportTemplates(Request $request): void
    {
        $domainStr = trim((string) $request->input('domain', ''));
        $domain = $domainStr !== '' ? ImportExportDomain::tryFrom($domainStr) : null;

        $allTemplates = $this->templateService->listTemplates($domain, ImportExportType::EXPORT);
        $pagedTemplates = PaginationDto::paginateArray(
            allItems:        $allTemplates,
            request:         $request,
            basePath:        '/data/templates/export',
            queryParams:     ['domain' => $domain?->value ?? ''],
            autoModeEnabled: true,
            viewportKey:     'data_export_templates',
        );

        View::render('data/templates_export', [
            'pageTitle'       => Translator::trans('admin_templates.page_titles.data_export_templates'),
            'templates'       => $pagedTemplates['items'],
            'pagination'      => $pagedTemplates['pagination'],
            'selectedDomain'  => $domain,
            'domains'         => ImportExportDomain::cases(),
            'activeTab'       => 'export_templates',
        ]);
    }

    /**
     * Vorlage erstellen (Formular)
     */
    public function createTemplate(Request $request): void
    {
        $typeStr = trim((string) $request->input('type', 'import'));
        $type = ImportExportType::tryFrom($typeStr) ?? ImportExportType::IMPORT;

        $domainStr = trim((string) $request->input('domain', 'cmdb'));
        $domain = ImportExportDomain::tryFrom($domainStr) ?? ImportExportDomain::CMDB;

        $entities = $this->templateService->getSupportedEntities($domain);
        $requestedEntity = trim((string) $request->input('entity_type', ''));
        $firstEntity = ($requestedEntity !== '' && array_key_exists($requestedEntity, $entities))
            ? $requestedEntity
            : (array_key_first($entities) ?: 'configuration_item');
        $fields = $this->templateService->getAvailableFields($domain, $firstEntity);

        View::render('data/template_form', [
            'pageTitle'      => Translator::trans(
                $type === ImportExportType::IMPORT
                    ? 'admin_templates.page_titles.data_create_import_template'
                    : 'admin_templates.page_titles.data_create_export_template'
            ),
            'template'       => null,
            'type'           => $type,
            'domain'         => $domain,
            'domains'        => ImportExportDomain::cases(),
            'entities'       => $entities,
            'selectedEntity' => $firstEntity,
            'fields'         => $fields,
            'formats'        => [ExportFormat::CSV, ExportFormat::JSON],
            'activeTab'      => $type === ImportExportType::IMPORT ? 'import_templates' : 'export_templates',
        ]);
    }

    /**
     * Vorlage bearbeiten (Formular)
     */
    public function editTemplate(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $template = $this->templateService->getTemplate($id);
        if ($template === null) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.template_not_found', ['id' => $id]));
        }

        $entities = $this->templateService->getSupportedEntities($template->domain);
        $fields = $this->templateService->getAvailableFields($template->domain, $template->entityType);

        View::render('data/template_form', [
            'pageTitle'      => Translator::trans('admin_templates.page_titles.data_edit_template', ['name' => $template->name]),
            'template'       => $template,
            'type'           => $template->type,
            'domain'         => $template->domain,
            'domains'        => ImportExportDomain::cases(),
            'entities'       => $entities,
            'selectedEntity' => $template->entityType,
            'fields'         => $fields,
            'formats'        => [ExportFormat::CSV, ExportFormat::JSON],
            'activeTab'      => $template->type === ImportExportType::IMPORT ? 'import_templates' : 'export_templates',
        ]);
    }

    /**
     * Vorlage speichern (POST)
     */
    public function saveTemplate(Request $request): void
    {
        $id = $request->has('id') && trim((string) $request->input('id')) !== '' ? (int) $request->input('id') : null;
        $name = trim((string) $request->input('name', ''));
        $typeStr = (string) $request->input('type', 'import');
        $domainStr = (string) $request->input('domain', 'cmdb');
        $entityType = trim((string) $request->input('entity_type', ''));
        $formatStr = (string) $request->input('format', 'csv');
        $matchingKey = trim((string) $request->input('matching_key', '')) ?: null;
        $description = trim((string) $request->input('description', '')) ?: null;

        $type = ImportExportType::tryFrom($typeStr) ?? ImportExportType::IMPORT;
        $domain = ImportExportDomain::tryFrom($domainStr) ?? ImportExportDomain::CMDB;
        $format = ExportFormat::tryFrom($formatStr) ?? ExportFormat::CSV;

        // Mappings verarbeiten
        $rawMappings = $request->input('mappings', []);
        $mappings = [];
        if (is_array($rawMappings)) {
            foreach ($rawMappings as $item) {
                if (is_array($item) && !empty($item['source_column']) && !empty($item['target_field'])) {
                    $mappings[] = FieldMappingItemDto::fromArray($item);
                }
            }
        }

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.unauthenticated'));
            return;
        }

        $dto = new SaveImportExportTemplateDto(
            id: $id,
            name: $name,
            type: $type,
            domain: $domain,
            entityType: $entityType,
            format: $format,
            matchingKey: $matchingKey,
            fieldMappings: $mappings,
            filterCriteria: null,
            description: $description,
            createdBy: $actorUserId
        );

        try {
            $this->assertDomainModuleEnabled($request, $domain);
            $this->templateService->saveTemplate($dto);
            Session::flash('success', Translator::trans('admin_templates.data.messages.template_saved', ['name' => $name]));
            Response::redirect($type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.template_save_error', ['message' => $e->getMessage()]));
            Response::redirect($id !== null ? "/data/templates/{$id}/edit" : "/data/templates/create?type={$type->value}&domain={$domain->value}");
        }
    }

    /**
     * Vorlage löschen (POST)
     */
    public function deleteTemplate(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $template = $this->templateService->getTemplate($id);
        if ($template !== null) {
            $this->assertDomainModuleEnabled($request, $template->domain);
            $this->templateService->deleteTemplate($id, (int) Session::get('user_id', 0));
            Session::flash('success', Translator::trans('admin_templates.data.messages.template_deleted', ['name' => $template->name]));
            Response::redirect($template->type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export');
        }

        Response::redirect('/data/templates/import');
    }

    /**
     * Tab 2: Import-Assistent
     */
    public function importWizard(Request $request): void
    {
        $templates = $this->filterTemplatesByDomainPermission(
            $this->templateService->listTemplates(null, ImportExportType::IMPORT),
            'import'
        );

        View::render('data/import_wizard', [
            'pageTitle'          => Translator::trans('admin_templates.page_titles.data_import_wizard'),
            'templates'          => $templates,
            'activeTab'          => 'import_wizard',
            'preview'            => null,
            'selectedTemplateId' => (int) $request->query('template_id', 0),
        ]);
    }

    /**
     * Import: Dry-Run Vorschau
     */
    public function previewImport(Request $request): void
    {
        $templateId = (int) $request->input('template_id', 0);
        $modeStr = (string) $request->input('mode', ImportMode::UPSERT->value);
        $txModeStr = (string) $request->input('transaction_mode', ImportTransactionMode::ROLLBACK_ON_ERROR->value);

        $mode = ImportMode::tryFrom($modeStr) ?? ImportMode::UPSERT;
        $txMode = ImportTransactionMode::tryFrom($txModeStr) ?? ImportTransactionMode::ROLLBACK_ON_ERROR;

        $uploadedFile = $request->file('import_file');
        if ($uploadedFile === null || !$uploadedFile->isValidUpload() || !is_uploaded_file($uploadedFile->tmpPath)) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.select_import_file'));
            Response::redirect('/data/import');
        }

        $tmpPath = $uploadedFile->tmpPath;
        $originalFilename = $uploadedFile->originalName;

        $dto = new ImportPreviewRequestDto(
            templateId: $templateId,
            uploadedTmpPath: $tmpPath,
            originalFilename: $originalFilename,
            mode: $mode,
            transactionMode: $txMode,
            userId: (int) Session::get('user_id', 0)
        );

        try {
            $template = $this->templateService->getTemplate($templateId);
            if ($template !== null) {
                $this->assertDomainPermission($request, $template->domain, 'import');
            }
            $previewResult = $this->importService->preview($dto);
            $templates = $this->filterTemplatesByDomainPermission(
                $this->templateService->listTemplates(null, ImportExportType::IMPORT),
                'import'
            );

            View::render('data/import_wizard', [
                'pageTitle'          => Translator::trans('admin_templates.page_titles.data_import_wizard'),
                'templates'          => $templates,
                'activeTab'          => 'import_wizard',
                'preview'            => $previewResult,
                'selectedTemplateId' => $previewResult->templateId,
            ]);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.preview_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/import');
        }
    }

    /**
     * Import: Ausführen
     */
    public function executeImport(Request $request): void
    {
        $stagingToken = trim((string) $request->input('staging_token', ''));
        $templateId = (int) $request->input('template_id', 0);
        $modeStr = (string) $request->input('mode', ImportMode::UPSERT->value);
        $txModeStr = (string) $request->input('transaction_mode', ImportTransactionMode::ROLLBACK_ON_ERROR->value);

        $mode = ImportMode::tryFrom($modeStr) ?? ImportMode::UPSERT;
        $txMode = ImportTransactionMode::tryFrom($txModeStr) ?? ImportTransactionMode::ROLLBACK_ON_ERROR;

        $dto = new ImportExecutionRequestDto(
            stagingToken: $stagingToken,
            templateId: $templateId,
            mode: $mode,
            transactionMode: $txMode,
            userId: (int) Session::get('user_id', 0)
        );

        try {
            $template = $this->templateService->getTemplate($templateId);
            if ($template !== null) {
                $this->assertDomainPermission($request, $template->domain, 'import');
            }
            $result = $this->importService->execute($dto);
            Session::flash('info', $result->message ?? Translator::trans('admin_templates.data.messages.import_processed'));
            Response::redirect(Session::hasPermission('data.history.view') ? '/data/history' : '/data/import');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.import_execute_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/import');
        }
    }

    /**
     * Tab 4: Export
     */
    public function exportIndex(Request $request): void
    {
        $templates = $this->filterTemplatesByDomainPermission(
            $this->templateService->listTemplates(null, ImportExportType::EXPORT),
            'export'
        );

        View::render('data/export_index', [
            'pageTitle' => Translator::trans('admin_templates.page_titles.data_export'),
            'templates' => $templates,
            'activeTab' => 'export',
        ]);
    }

    /**
     * Export: Datei erzeugen & herunterladen
     */
    public function downloadExport(Request $request): void
    {
        $templateId = (int) $request->input('template_id', 0);
        $userId = (int) Session::get('user_id', 0);

        $dto = new ExportExecutionRequestDto(
            templateId: $templateId,
            filters: null,
            userId: $userId
        );

        try {
            $template = $this->templateService->getTemplate($templateId);
            if ($template !== null) {
                $this->assertDomainPermission($request, $template->domain, 'export');
            }
            $doc = $this->exportService->generateExport($dto);

            $safeFilename = str_replace(["\r", "\n", '"', '/', '\\'], '', basename($doc->filename)) ?: 'export.csv';
            header('Content-Type: ' . $doc->mimeType);
            header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
            header('Content-Length: ' . $doc->sizeBytes);
            header('X-Content-Type-Options: nosniff');
            header('Content-Security-Policy: sandbox');
            header('Cache-Control: no-cache, no-store, must-revalidate, private');
            header('Pragma: no-cache');
            header('Expires: 0');

            echo $doc->content;
            exit;
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.export_failed', ['message' => $e->getMessage()]));
            Response::redirect('/data/export');
        }
    }

    /**
     * Tab 5: Verlauf / Historie
     */
    public function history(Request $request): void
    {
        $allowedDomains = $this->resolveAllowedDomainsForCurrentUser();
        $domainStr = trim((string) $request->input('domain', ''));
        $domainFilter = $domainStr !== '' ? $domainStr : null;
        if ($domainFilter !== null && !in_array($domainFilter, $allowedDomains, true)) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_domain_permission', [
                'permission' => $domainFilter === ImportExportDomain::IRM->value ? 'data.irm.*' : 'data.cmdb.*',
            ]));
        }

        $totalJobs = $this->jobRepository->countAll($domainFilter, $allowedDomains);
        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalJobs,
            basePath:        '/data/history',
            queryParams:     ['domain' => $domainStr],
            autoModeEnabled: true,
            viewportKey:     'data_history',
        );
        $jobs = $this->jobRepository->findAll($domainFilter, $pagination->limit(), $pagination->offset(), $allowedDomains);
        $visibleDomains = array_values(array_filter(
            ImportExportDomain::cases(),
            static fn(ImportExportDomain $d): bool => in_array($d->value, $allowedDomains, true)
        ));

        View::render('data/history', [
            'pageTitle'      => Translator::trans('admin_templates.page_titles.data_history'),
            'jobs'           => $jobs,
            'totalJobs'      => $totalJobs,
            'pagination'     => $pagination,
            'selectedDomain' => $domainStr,
            'domains'        => $visibleDomains,
            'activeTab'      => 'history',
        ]);
    }

    /**
     * Originale archivierte Import-Datei herunterladen
     */
    public function downloadSourceFile(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $job = $this->jobRepository->findById($id);
        if ($job === null) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.job_not_found', ['id' => $id]));
        }
        $this->assertCanAccessHistoryDomain($request, $job->domain);

        $basePath = dirname(__DIR__, 2) . '/storage/imports';
        $baseReal = realpath($basePath);
        $fullPath = realpath($basePath . DIRECTORY_SEPARATOR . ltrim((string) $job->storedFilepath, '/\\'));

        if ($baseReal === false || $fullPath === false || !str_starts_with($fullPath, $baseReal . DIRECTORY_SEPARATOR) || !is_file($fullPath) || !is_readable($fullPath)) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.source_file_missing'));
        }

        Response::download($fullPath, $job->sourceFilename, 'application/octet-stream', filesize($fullPath));
    }

    /**
     * Generierte Fehler-CSV herunterladen
     */
    public function downloadErrorFile(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $job = $this->jobRepository->findById($id);
        if ($job === null || $job->errorFilepath === null) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.error_file_not_found', ['id' => $id]));
        }
        $this->assertCanAccessHistoryDomain($request, $job->domain);

        $basePath = dirname(__DIR__, 2) . '/storage/imports';
        $baseReal = realpath($basePath);
        $fullPath = realpath($basePath . DIRECTORY_SEPARATOR . ltrim((string) $job->errorFilepath, '/\\'));

        if ($baseReal === false || $fullPath === false || !str_starts_with($fullPath, $baseReal . DIRECTORY_SEPARATOR) || !is_file($fullPath) || !is_readable($fullPath)) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.error_file_missing'));
        }

        Response::download($fullPath, "errors_job_{$id}.csv", 'text/csv; charset=UTF-8', filesize($fullPath));
    }

    /**
     * @param list<\App\Models\ImportExportTemplate> $templates
     * @return list<\App\Models\ImportExportTemplate>
     */
    private function filterTemplatesByDomainPermission(array $templates, string $action): array
    {
        if ((string) Session::get('role_slug', 'requester') === 'admin') {
            return $templates;
        }

        return array_values(array_filter(
            $templates,
            static function (\App\Models\ImportExportTemplate $tpl) use ($action): bool {
                $requiredPerm = match ($tpl->domain) {
                    ImportExportDomain::IRM => "data.irm.{$action}",
                    default => "data.cmdb.{$action}",
                };
                return Session::hasPermission($requiredPerm);
            }
        ));
    }

    /**
     * Ermittelt die erlaubten Datenverwaltungs-Domänen des aktuellen Benutzers (SA-H07, Fail-Closed).
     *
     * @return list<string>
     */
    private function resolveAllowedDomainsForCurrentUser(): array
    {
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin' || Session::isReadOnlyRevisor() || Session::hasPermission('data.templates.manage')) {
            return array_map(static fn(ImportExportDomain $d): string => $d->value, ImportExportDomain::cases());
        }

        $allowed = [];
        if (
            Session::hasPermission('data.cmdb.import')
            || Session::hasPermission('data.cmdb.export')
            || Session::hasPermission('cmdb.view')
        ) {
            $allowed[] = ImportExportDomain::CMDB->value;
        }
        if (
            Session::hasPermission('data.irm.import')
            || Session::hasPermission('data.irm.export')
            || Session::hasPermission('irm.audit.view')
            || Session::hasPermission('irm.admin')
        ) {
            $allowed[] = ImportExportDomain::IRM->value;
        }

        return $allowed;
    }

    private function assertCanAccessHistoryDomain(Request $request, ImportExportDomain $domain): void
    {
        $allowedDomains = $this->resolveAllowedDomainsForCurrentUser();
        if (!in_array($domain->value, $allowedDomains, true)) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_domain_permission', [
                'permission' => $domain === ImportExportDomain::IRM ? 'data.irm.*' : 'data.cmdb.*',
            ]));
        }
    }

    private function assertDomainModuleEnabled(Request $request, ImportExportDomain $domain): void
    {
        // SA-L03: Datenverwaltungs-Operationen für deaktivierte Fachmodule (CMDB/IRM) blockieren
        $requiredModule = match ($domain) {
            ImportExportDomain::IRM => \App\Enums\SystemModule::IRM,
            default                 => \App\Enums\SystemModule::CMDB,
        };
        try {
            $modService = new \App\Services\ModuleManagementService();
            if (!$modService->isEnabled($requiredModule)) {
                Response::abort($request, 403, 'Das zugehörige Fachmodul ist derzeit deaktiviert.');
            }
        } catch (Throwable) {
        }
    }

    private function assertDomainPermission(Request $request, ImportExportDomain $domain, string $action): void
    {
        $this->assertDomainModuleEnabled($request, $domain);
        $roleSlug = (string) Session::get('role_slug', 'requester');
        if ($roleSlug === 'admin') {
            return;
        }
        $requiredPerm = match ($domain) {
            ImportExportDomain::IRM => "data.irm.{$action}",
            default => "data.cmdb.{$action}",
        };
        if (!Session::hasPermission($requiredPerm)) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_domain_permission', ['permission' => $requiredPerm]));
        }
    }
}
