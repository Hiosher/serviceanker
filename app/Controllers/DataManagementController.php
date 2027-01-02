<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AdHocExportRequestDto;
use App\DTOs\AdHocImportPreviewRequestDto;
use App\DTOs\DataAccessPolicyEntryDto;
use App\DTOs\DataPackageExecutionRequestDto;
use App\DTOs\DataPackageExportRequestDto;
use App\DTOs\ExportDocumentDto;
use App\DTOs\ExportExecutionRequestDto;
use App\DTOs\FieldMappingItemDto;
use App\DTOs\ImportExecutionRequestDto;
use App\DTOs\ImportPreviewRequestDto;
use App\DTOs\PaginationDto;
use App\DTOs\SaveImportExportTemplateDto;
use App\DTOs\SaveRoleDataAccessPoliciesDto;
use App\Enums\DataAccessAction;
use App\Enums\DataPackageFormat;
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Enums\ImportJobStatus;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use App\Exceptions\AuthorizationException;
use App\Repositories\ImportJobRepository;
use App\Repositories\RoleRepository;
use App\Services\DataAccessPolicyService;
use App\Services\DataPackageService;
use App\Services\DataSampleGeneratorService;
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
        private ImportJobRepository $jobRepository,
        private DataAccessPolicyService $policyService,
        private DataSampleGeneratorService $sampleGenerator,
        private RoleRepository $roleRepository,
        private DataPackageService $packageService,
    ) {}

    public function index(Request $request): void
    {
        if ($this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES) !== []) {
            Response::redirect('/data/templates/import');
        }
        if ($this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::IMPORT) !== []) {
            Response::redirect('/data/import');
        }
        if ($this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::EXPORT) !== []) {
            Response::redirect('/data/export');
        }
        if (Session::hasPermission('data.history.view')) {
            Response::redirect('/data/history');
        }
        if ($this->policyService->canCurrentUserViewPolicies()) {
            Response::redirect('/data/permissions');
        }
        Response::abort($request, 403, Translator::trans('common.errors.forbidden_default'));
    }

    // =========================================================================
    // 1. VORLAGEN-VERWALTUNG (IMPORT & EXPORT)
    // =========================================================================

    public function importTemplates(Request $request): void
    {
        $allowedDomains = $this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES);
        $domainStr = trim((string) $request->input('domain', ''));
        $domain = $domainStr !== '' ? ImportExportDomain::tryFrom($domainStr) : null;
        if ($domain !== null && !in_array($domain, $allowedDomains, true)) {
            $domain = null;
        }

        $allTemplates = $this->policyService->filterTemplatesForCurrentUser(
            $this->templateService->listTemplates($domain, ImportExportType::IMPORT),
            DataAccessAction::MANAGE_TEMPLATES
        );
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
            'domains'         => $allowedDomains,
            'activeTab'       => 'import_templates',
        ]);
    }

    public function exportTemplates(Request $request): void
    {
        $allowedDomains = $this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES);
        $domainStr = trim((string) $request->input('domain', ''));
        $domain = $domainStr !== '' ? ImportExportDomain::tryFrom($domainStr) : null;
        if ($domain !== null && !in_array($domain, $allowedDomains, true)) {
            $domain = null;
        }

        $allTemplates = $this->policyService->filterTemplatesForCurrentUser(
            $this->templateService->listTemplates($domain, ImportExportType::EXPORT),
            DataAccessAction::MANAGE_TEMPLATES
        );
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
            'domains'         => $allowedDomains,
            'activeTab'       => 'export_templates',
        ]);
    }

    public function createTemplate(Request $request): void
    {
        $typeStr = trim((string) $request->input('type', 'import'));
        $type = ImportExportType::tryFrom($typeStr) ?? ImportExportType::IMPORT;

        $allowedDomains = $this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES);
        if ($allowedDomains === []) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.no_allowed_domains'));
            return;
        }

        $domainStr = trim((string) $request->input('domain', ''));
        $requestedDomain = $domainStr !== '' ? ImportExportDomain::tryFrom($domainStr) : null;
        $domain = ($requestedDomain !== null && in_array($requestedDomain, $allowedDomains, true))
            ? $requestedDomain
            : $allowedDomains[0];

        $entities = $this->policyService->getAllowedEntitiesForCurrentUser($domain, DataAccessAction::MANAGE_TEMPLATES);
        if ($entities === []) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.no_allowed_domains'));
            return;
        }

        $requestedEntity = trim((string) $request->input('entity_type', ''));
        $firstEntity = ($requestedEntity !== '' && array_key_exists($requestedEntity, $entities))
            ? $requestedEntity
            : (string) array_key_first($entities);
        $fields = $this->templateService->getAvailableFields($domain, $firstEntity);
        $exportFilters = $type === ImportExportType::EXPORT
            ? $this->templateService->getExportFilterDefinitions($domain, $firstEntity)
            : [];

        View::render('data/template_form', [
            'pageTitle'      => Translator::trans(
                $type === ImportExportType::IMPORT
                    ? 'admin_templates.page_titles.data_create_import_template'
                    : 'admin_templates.page_titles.data_create_export_template'
            ),
            'template'       => null,
            'type'           => $type,
            'domain'         => $domain,
            'domains'        => $allowedDomains,
            'entities'       => $entities,
            'selectedEntity' => $firstEntity,
            'fields'         => $fields,
            'exportFilters'  => $exportFilters,
            'formats'        => [ExportFormat::CSV, ExportFormat::JSON],
            'activeTab'      => $type === ImportExportType::IMPORT ? 'import_templates' : 'export_templates',
        ]);
    }

    public function editTemplate(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $template = $this->templateService->getTemplate($id);
        if ($template === null) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.template_not_found', ['id' => $id]));
            return;
        }

        $this->assertEntityPermission($request, $template->domain, $template->entityType, DataAccessAction::MANAGE_TEMPLATES);

        $entities = $this->policyService->getAllowedEntitiesForCurrentUser($template->domain, DataAccessAction::MANAGE_TEMPLATES);
        $fields = $this->templateService->getAvailableFields($template->domain, $template->entityType);
        $exportFilters = $template->type === ImportExportType::EXPORT
            ? $this->templateService->getExportFilterDefinitions($template->domain, $template->entityType)
            : [];

        View::render('data/template_form', [
            'pageTitle'      => Translator::trans('admin_templates.page_titles.data_edit_template', ['name' => $template->name]),
            'template'       => $template,
            'type'           => $template->type,
            'domain'         => $template->domain,
            'domains'        => $this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES),
            'entities'       => $entities,
            'selectedEntity' => $template->entityType,
            'fields'         => $fields,
            'exportFilters'  => $exportFilters,
            'formats'        => [ExportFormat::CSV, ExportFormat::JSON],
            'activeTab'      => $template->type === ImportExportType::IMPORT ? 'import_templates' : 'export_templates',
        ]);
    }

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
        $domain = ImportExportDomain::tryFrom($domainStr);
        $format = ExportFormat::tryFrom($formatStr) ?? ExportFormat::CSV;

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.unauthenticated'));
            return;
        }
        if ($domain === null) {
            Session::flash('error', Translator::trans('admin_templates.api.data.invalid_domain', ['domain' => $domainStr]));
            Response::redirect('/data/templates/import');
            return;
        }

        if ($id !== null) {
            $existing = $this->templateService->getTemplate($id);
            if ($existing === null) {
                Response::abort($request, 404, Translator::trans('admin_templates.data.messages.template_not_found', ['id' => $id]));
                return;
            }
            $this->assertEntityPermission($request, $existing->domain, $existing->entityType, DataAccessAction::MANAGE_TEMPLATES);
        }
        $this->assertEntityPermission($request, $domain, $entityType, DataAccessAction::MANAGE_TEMPLATES);

        $rawMappings = $request->input('mappings', []);
        $mappings = [];
        if (is_array($rawMappings)) {
            foreach ($rawMappings as $item) {
                if (is_array($item) && !empty($item['source_column']) && !empty($item['target_field'])) {
                    $mappings[] = FieldMappingItemDto::fromArray($item);
                }
            }
        }

        $filterCriteria = null;
        if ($type === ImportExportType::EXPORT) {
            $rawFilters = $request->input('filters', []);
            if (is_array($rawFilters)) {
                $cleanFilters = $this->extractCleanFilterInput($rawFilters);
                if ($cleanFilters !== []) {
                    $filterCriteria = $cleanFilters;
                }
            }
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
            filterCriteria: $filterCriteria,
            description: $description,
            createdBy: $actorUserId
        );

        try {
            $this->templateService->saveTemplate($dto);
            Session::flash('success', Translator::trans('admin_templates.data.messages.template_saved', ['name' => $name]));
            Response::redirect($type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.template_save_error', ['message' => $e->getMessage()]));
            Response::redirect($id !== null ? "/data/templates/{$id}/edit" : "/data/templates/create?type={$type->value}&domain={$domain->value}");
        }
    }

    public function deleteTemplate(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $template = $this->templateService->getTemplate($id);
        if ($template !== null) {
            $this->assertEntityPermission($request, $template->domain, $template->entityType, DataAccessAction::MANAGE_TEMPLATES);
            $this->templateService->deleteTemplate($id, (int) Session::get('user_id', 0));
            Session::flash('success', Translator::trans('admin_templates.data.messages.template_deleted', ['name' => $template->name]));
            Response::redirect($template->type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export');
            return;
        }

        Response::redirect('/data/templates/import');
    }

    // =========================================================================
    // 2. MUSTERDATEI-DOWNLOAD (CSV / JSON, F-134)
    // =========================================================================

    public function downloadSample(Request $request): void
    {
        $templateId = (int) $request->query('template_id', 0);

        try {
            if ($templateId > 0) {
                $template = $this->templateService->getTemplate($templateId);
                if ($template === null) {
                    Response::abort($request, 404, Translator::trans('admin_templates.data.messages.template_not_found', ['id' => $templateId]));
                    return;
                }
                if (
                    !$this->policyService->canCurrentUserAccessEntity($template->domain, $template->entityType, DataAccessAction::IMPORT)
                    && !$this->policyService->canCurrentUserAccessEntity($template->domain, $template->entityType, DataAccessAction::MANAGE_TEMPLATES)
                ) {
                    Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_entity_permission', [
                        'domain' => $template->domain->label(),
                        'entity' => $template->entityType,
                    ]));
                    return;
                }
                $doc = $this->sampleGenerator->generateForTemplate($template);
            } else {
                $domainStr = trim((string) $request->query('domain', ''));
                $entityType = trim((string) $request->query('entity_type', ''));
                $formatStr = trim((string) $request->query('format', 'csv'));
                $domain = ImportExportDomain::tryFrom($domainStr);
                if ($domain === null || $entityType === '') {
                    Response::abort($request, 422, Translator::trans('admin_templates.api.data.invalid_domain', ['domain' => $domainStr]));
                    return;
                }
                if (
                    !$this->policyService->canCurrentUserAccessEntity($domain, $entityType, DataAccessAction::IMPORT)
                    && !$this->policyService->canCurrentUserAccessEntity($domain, $entityType, DataAccessAction::MANAGE_TEMPLATES)
                ) {
                    Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_entity_permission', [
                        'domain' => $domain->label(),
                        'entity' => $entityType,
                    ]));
                    return;
                }
                $format = ExportFormat::tryFrom($formatStr) ?? ExportFormat::CSV;
                $doc = $this->sampleGenerator->generateForEntity($domain, $entityType, $format);
            }

            $this->streamDownloadDocument($doc);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.sample_failed', ['message' => $e->getMessage()]));
            Response::redirect('/data/import');
        }
    }

    // =========================================================================
    // 3. IMPORT-ASSISTENT (VORLAGE + SCHNELL-IMPORT MIT AUTO-MAPPING, F-134)
    // =========================================================================

    public function importWizard(Request $request): void
    {
        $templates = $this->policyService->filterTemplatesForCurrentUser(
            $this->templateService->listTemplates(null, ImportExportType::IMPORT),
            DataAccessAction::IMPORT
        );
        $allowedImportTargets = $this->policyService->getAllowedTargetsForCurrentUser(DataAccessAction::IMPORT);
        $selectedTplId = (int) $request->query('template_id', 0);
        $requestedMode = trim((string) $request->query('wizard_mode', ''));
        $wizardMode = ($requestedMode === 'quick' || ($selectedTplId <= 0 && $templates === [])) ? 'quick' : 'template';

        View::render('data/import_wizard', [
            'pageTitle'             => Translator::trans('admin_templates.page_titles.data_import_wizard'),
            'templates'             => $templates,
            'allowedImportTargets'  => $allowedImportTargets,
            'canSaveImportTemplate' => $this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES) !== [],
            'wizardMode'            => $wizardMode,
            'activeTab'             => 'import_wizard',
            'quickInspect'          => null,
            'preview'               => null,
            'selectedTemplateId'    => $selectedTplId,
        ]);
    }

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
            return;
        }

        $dto = new ImportPreviewRequestDto(
            templateId: $templateId,
            uploadedTmpPath: $uploadedFile->tmpPath,
            originalFilename: $uploadedFile->originalName,
            mode: $mode,
            transactionMode: $txMode,
            userId: (int) Session::get('user_id', 0)
        );

        try {
            $template = $this->templateService->getTemplate($templateId);
            if ($template !== null) {
                $this->assertEntityPermission($request, $template->domain, $template->entityType, DataAccessAction::IMPORT);
            }
            $previewResult = $this->importService->preview($dto);
            $templates = $this->policyService->filterTemplatesForCurrentUser(
                $this->templateService->listTemplates(null, ImportExportType::IMPORT),
                DataAccessAction::IMPORT
            );

            View::render('data/import_wizard', [
                'pageTitle'             => Translator::trans('admin_templates.page_titles.data_import_wizard'),
                'templates'             => $templates,
                'allowedImportTargets'  => $this->policyService->getAllowedTargetsForCurrentUser(DataAccessAction::IMPORT),
                'canSaveImportTemplate' => $this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES) !== [],
                'wizardMode'            => 'template',
                'activeTab'             => 'import_wizard',
                'quickInspect'          => null,
                'preview'               => $previewResult,
                'selectedTemplateId'    => $previewResult->templateId,
            ]);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.preview_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/import');
        }
    }

    /**
     * Schnell-Import Schritt 1: Datei hochladen, Header auslesen & Auto-Mapping vorschlagen (F-134).
     */
    public function quickInspectImport(Request $request): void
    {
        $targetKey = trim((string) $request->input('target_key', ''));
        [$domainStr, $entityType] = array_pad(explode(':', $targetKey, 2), 2, '');
        if ($domainStr === '') {
            $domainStr = trim((string) $request->input('domain', ''));
            $entityType = trim((string) $request->input('entity_type', ''));
        }

        $domain = ImportExportDomain::tryFrom($domainStr);
        if ($domain === null || $entityType === '') {
            Session::flash('error', Translator::trans('admin_templates.data.messages.select_target_entity'));
            Response::redirect('/data/import?wizard_mode=quick');
            return;
        }

        $this->assertEntityPermission($request, $domain, $entityType, DataAccessAction::IMPORT);

        $uploadedFile = $request->file('import_file');
        if ($uploadedFile === null || !$uploadedFile->isValidUpload() || !is_uploaded_file($uploadedFile->tmpPath)) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.select_import_file'));
            Response::redirect('/data/import?wizard_mode=quick');
            return;
        }

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.unauthenticated'));
            return;
        }

        try {
            $quickInspect = $this->importService->inspectForQuickImport(
                domain:           $domain,
                entityType:       $entityType,
                uploadedTmpPath:  $uploadedFile->tmpPath,
                originalFilename: $uploadedFile->originalName,
                userId:           $actorUserId,
            );

            $templates = $this->policyService->filterTemplatesForCurrentUser(
                $this->templateService->listTemplates(null, ImportExportType::IMPORT),
                DataAccessAction::IMPORT
            );
            $canSaveForTarget = $this->policyService->canCurrentUserAccessEntity($domain, $entityType, DataAccessAction::MANAGE_TEMPLATES);

            View::render('data/import_wizard', [
                'pageTitle'             => Translator::trans('admin_templates.page_titles.data_import_wizard'),
                'templates'             => $templates,
                'allowedImportTargets'  => $this->policyService->getAllowedTargetsForCurrentUser(DataAccessAction::IMPORT),
                'canSaveImportTemplate' => $canSaveForTarget,
                'wizardMode'            => 'quick',
                'activeTab'             => 'import_wizard',
                'quickInspect'          => $quickInspect,
                'preview'               => null,
                'selectedTemplateId'    => 0,
            ]);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.preview_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/import?wizard_mode=quick');
        }
    }

    /**
     * Schnell-Import Schritt 2: Gewählte Zuordnung im Dry-Run prüfen (+ optional als Vorlage speichern, F-134).
     */
    public function quickPreviewImport(Request $request): void
    {
        $stagingToken = trim((string) $request->input('staging_token', ''));
        $domainStr = trim((string) $request->input('domain', ''));
        $entityType = trim((string) $request->input('entity_type', ''));
        $matchingKey = trim((string) $request->input('matching_key', '')) ?: null;
        $mode = ImportMode::tryFrom((string) $request->input('mode', ImportMode::UPSERT->value)) ?? ImportMode::UPSERT;
        $txMode = ImportTransactionMode::tryFrom((string) $request->input('transaction_mode', ImportTransactionMode::ROLLBACK_ON_ERROR->value)) ?? ImportTransactionMode::ROLLBACK_ON_ERROR;
        $saveAsTemplate = filter_var($request->input('save_as_template', '0'), FILTER_VALIDATE_BOOL);
        $templateName = trim((string) $request->input('template_name', '')) ?: null;
        $templateDesc = trim((string) $request->input('template_description', '')) ?: null;

        $domain = ImportExportDomain::tryFrom($domainStr);
        if ($domain === null || $entityType === '') {
            Session::flash('error', Translator::trans('admin_templates.data.messages.select_target_entity'));
            Response::redirect('/data/import?wizard_mode=quick');
            return;
        }

        $this->assertEntityPermission($request, $domain, $entityType, DataAccessAction::IMPORT);
        if ($saveAsTemplate) {
            $this->assertEntityPermission($request, $domain, $entityType, DataAccessAction::MANAGE_TEMPLATES);
        }

        $rawMappings = $request->input('mappings', []);
        $mappings = [];
        if (is_array($rawMappings)) {
            foreach ($rawMappings as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $src = trim((string) ($item['source_column'] ?? ''));
                $tgt = trim((string) ($item['target_field'] ?? ''));
                if ($src !== '' && $tgt !== '') {
                    $mappings[] = FieldMappingItemDto::fromArray([
                        'source_column' => $src,
                        'target_field'  => $tgt,
                        'default_value' => $item['default_value'] ?? null,
                        'is_required'   => !empty($item['is_required']),
                        'is_identifier' => ($matchingKey !== null && $tgt === $matchingKey),
                    ]);
                }
            }
        }

        $actorUserId = (int) Session::get('user_id', 0);
        $dto = new AdHocImportPreviewRequestDto(
            stagingToken:        $stagingToken,
            domain:              $domain,
            entityType:          $entityType,
            matchingKey:         $matchingKey,
            fieldMappings:       $mappings,
            mode:                $mode,
            transactionMode:     $txMode,
            userId:              $actorUserId,
            saveAsTemplate:      $saveAsTemplate,
            templateName:        $templateName,
            templateDescription: $templateDesc,
        );

        try {
            $previewResult = $this->importService->previewAdHoc(
                $dto,
                $saveAsTemplate ? $this->templateService : null
            );
            if ($saveAsTemplate && $previewResult->templateId > 0) {
                Session::flash('success', Translator::trans('admin_templates.data.messages.template_saved', ['name' => $previewResult->templateName]));
            }

            $templates = $this->policyService->filterTemplatesForCurrentUser(
                $this->templateService->listTemplates(null, ImportExportType::IMPORT),
                DataAccessAction::IMPORT
            );

            View::render('data/import_wizard', [
                'pageTitle'             => Translator::trans('admin_templates.page_titles.data_import_wizard'),
                'templates'             => $templates,
                'allowedImportTargets'  => $this->policyService->getAllowedTargetsForCurrentUser(DataAccessAction::IMPORT),
                'canSaveImportTemplate' => $this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES) !== [],
                'wizardMode'            => 'quick',
                'activeTab'             => 'import_wizard',
                'quickInspect'          => null,
                'preview'               => $previewResult,
                'selectedTemplateId'    => $previewResult->templateId,
            ]);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.preview_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/import?wizard_mode=quick');
        }
    }

    public function executeImport(Request $request): void
    {
        $stagingToken = trim((string) $request->input('staging_token', ''));
        $templateId = (int) $request->input('template_id', 0);
        $modeStr = (string) $request->input('mode', ImportMode::UPSERT->value);
        $txModeStr = (string) $request->input('transaction_mode', ImportTransactionMode::ROLLBACK_ON_ERROR->value);

        $mode = ImportMode::tryFrom($modeStr) ?? ImportMode::UPSERT;
        $txMode = ImportTransactionMode::tryFrom($txModeStr) ?? ImportTransactionMode::ROLLBACK_ON_ERROR;
        $actorUserId = (int) Session::get('user_id', 0);

        $dto = new ImportExecutionRequestDto(
            stagingToken: $stagingToken,
            templateId: $templateId,
            mode: $mode,
            transactionMode: $txMode,
            userId: $actorUserId
        );

        try {
            if ($templateId > 0) {
                $template = $this->templateService->getTemplate($templateId);
                if ($template !== null) {
                    $this->assertEntityPermission($request, $template->domain, $template->entityType, DataAccessAction::IMPORT);
                }
            } else {
                $meta = $this->importService->readStagingMeta($stagingToken, $actorUserId);
                if ($meta === null || empty($meta['is_ad_hoc'])) {
                    Response::abort($request, 403, Translator::trans('admin_templates.data.messages.import_execute_error', [
                        'message' => 'Ungültiger oder abgelaufener Import-Token.',
                    ]));
                    return;
                }
                $adHocDomain = ImportExportDomain::tryFrom((string) ($meta['domain'] ?? ''));
                $adHocEntity = trim((string) ($meta['entity_type'] ?? ''));
                if ($adHocDomain === null || $adHocEntity === '') {
                    Response::abort($request, 403, Translator::trans('admin_templates.data.messages.select_target_entity'));
                    return;
                }
                $this->assertEntityPermission($request, $adHocDomain, $adHocEntity, DataAccessAction::IMPORT);
            }

            $result = $this->importService->execute($dto);
            Session::flash('info', $result->message ?? Translator::trans('admin_templates.data.messages.import_processed'));
            Response::redirect(Session::hasPermission('data.history.view') ? '/data/history' : '/data/import');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.import_execute_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/import');
        }
    }

    // =========================================================================
    // 4. EXPORT-CENTER (VORLAGEN + SCHNELL-EXPORT & FILTER, F-134)
    // =========================================================================

    public function exportIndex(Request $request): void
    {
        $templates = $this->policyService->filterTemplatesForCurrentUser(
            $this->templateService->listTemplates(null, ImportExportType::EXPORT),
            DataAccessAction::EXPORT
        );
        $allowedExportTargets = $this->policyService->getAllowedTargetsForCurrentUser(DataAccessAction::EXPORT);
        $canSaveExportTemplate = $this->policyService->getAllowedDomainsForCurrentUser(DataAccessAction::MANAGE_TEMPLATES) !== [];
        $requestedMode = trim((string) $request->query('export_mode', ''));
        $exportMode = ($requestedMode === 'quick' || $templates === []) ? 'quick' : 'template';

        View::render('data/export_index', [
            'pageTitle'             => Translator::trans('admin_templates.page_titles.data_export'),
            'templates'             => $templates,
            'allowedExportTargets'  => $allowedExportTargets,
            'canSaveExportTemplate' => $canSaveExportTemplate,
            'exportMode'            => $exportMode,
            'activeTab'             => 'export',
        ]);
    }

    public function downloadExport(Request $request): void
    {
        $templateId = (int) $request->input('template_id', 0);
        $userId = (int) Session::get('user_id', 0);
        $rawFilters = $request->input('filters', []);
        $runtimeFilters = is_array($rawFilters) ? $this->extractCleanFilterInput($rawFilters) : [];

        $dto = new ExportExecutionRequestDto(
            templateId: $templateId,
            filters: $runtimeFilters !== [] ? $runtimeFilters : null,
            userId: $userId
        );

        try {
            $template = $this->templateService->getTemplate($templateId);
            if ($template !== null) {
                $this->assertEntityPermission($request, $template->domain, $template->entityType, DataAccessAction::EXPORT);
            }
            $doc = $this->exportService->generateExport($dto);
            $this->streamDownloadDocument($doc);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.export_failed', ['message' => $e->getMessage()]));
            Response::redirect('/data/export');
        }
    }

    public function quickDownloadExport(Request $request): void
    {
        $targetKey = trim((string) $request->input('target_key', ''));
        [$domainStr, $entityType] = array_pad(explode(':', $targetKey, 2), 2, '');
        if ($domainStr === '') {
            $domainStr = trim((string) $request->input('domain', ''));
            $entityType = trim((string) $request->input('entity_type', ''));
        }

        $domain = ImportExportDomain::tryFrom($domainStr);
        if ($domain === null || $entityType === '') {
            Session::flash('error', Translator::trans('admin_templates.data.messages.select_target_entity'));
            Response::redirect('/data/export?export_mode=quick');
            return;
        }

        $this->assertEntityPermission($request, $domain, $entityType, DataAccessAction::EXPORT);

        $saveAsTemplate = filter_var($request->input('save_as_template', '0'), FILTER_VALIDATE_BOOL);
        if ($saveAsTemplate) {
            $this->assertEntityPermission($request, $domain, $entityType, DataAccessAction::MANAGE_TEMPLATES);
        }

        $format = ExportFormat::tryFrom((string) $request->input('format', 'csv')) ?? ExportFormat::CSV;
        $rawFields = $request->input('fields', []);
        $selectedFields = [];
        if (is_array($rawFields)) {
            foreach ($rawFields as $f) {
                if (is_string($f) && trim($f) !== '') {
                    $selectedFields[] = trim($f);
                }
            }
        }

        $rawFilters = $request->input('filters', []);
        $filters = is_array($rawFilters) ? $this->extractCleanFilterInput($rawFilters) : [];
        $actorUserId = (int) Session::get('user_id', 0);

        $dto = new AdHocExportRequestDto(
            domain:              $domain,
            entityType:          $entityType,
            format:              $format,
            selectedFields:      $selectedFields,
            filters:             $filters !== [] ? $filters : null,
            userId:              $actorUserId,
            saveAsTemplate:      $saveAsTemplate,
            templateName:        trim((string) $request->input('template_name', '')) ?: null,
            templateDescription: trim((string) $request->input('template_description', '')) ?: null,
        );

        try {
            $doc = $this->exportService->generateAdHocExport(
                $dto,
                $saveAsTemplate ? $this->templateService : null
            );
            $this->streamDownloadDocument($doc);
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.export_failed', ['message' => $e->getMessage()]));
            Response::redirect('/data/export?export_mode=quick');
        }
    }

    // =========================================================================
    // 4b. FACHBEREICHSÜBERGREIFENDE DATENPAKETE (BUNDLES: ZIP & JSON, F-136)
    // =========================================================================

    public function packagesIndex(Request $request): void
    {
        $exportCatalog = $this->packageService->getOrderedCatalogForCurrentUser(DataAccessAction::EXPORT);
        $importCatalog = $this->packageService->getOrderedCatalogForCurrentUser(DataAccessAction::IMPORT);
        $exportPresets = $this->packageService->getPresetsForCurrentUser(DataAccessAction::EXPORT);

        $canExportAny = false;
        foreach ($exportCatalog as $item) {
            if ($item['allowed']) {
                $canExportAny = true;
                break;
            }
        }
        $canImportAny = !Session::isReadOnlyRevisor();
        if ($canImportAny) {
            $canImportAny = false;
            foreach ($importCatalog as $item) {
                if ($item['allowed']) {
                    $canImportAny = true;
                    break;
                }
            }
        }

        if (!$canExportAny && !$canImportAny) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.no_allowed_domains'));
            return;
        }

        $requestedMode = trim((string) $request->query('package_mode', ''));
        $packageMode = match (true) {
            $requestedMode === 'import' && $canImportAny => 'import',
            $requestedMode === 'export' && $canExportAny => 'export',
            $canExportAny                                => 'export',
            default                                      => 'import',
        };

        View::render('data/packages', [
            'pageTitle'      => Translator::trans('admin_templates.page_titles.data_packages'),
            'exportCatalog'  => $exportCatalog,
            'importCatalog'  => $importCatalog,
            'exportPresets'  => $exportPresets,
            'canExportAny'   => $canExportAny,
            'canImportAny'   => $canImportAny,
            'packageMode'    => $packageMode,
            'packagePreview' => null,
            'activeTab'      => 'packages',
        ]);
    }

    public function exportPackage(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.unauthenticated'));
            return;
        }

        $format = DataPackageFormat::tryFrom(trim((string) $request->input('format', 'zip'))) ?? DataPackageFormat::ZIP;
        $presetKey = trim((string) $request->input('preset_key', '')) ?: null;
        $rawTargets = $request->input('target_keys', []);
        $targetKeys = [];
        if (is_array($rawTargets)) {
            foreach ($rawTargets as $k) {
                if (is_string($k) && trim($k) !== '') {
                    $targetKeys[] = trim($k);
                }
            }
        }

        try {
            $doc = $this->packageService->exportPackage(new DataPackageExportRequestDto(
                format:     $format,
                targetKeys: $targetKeys,
                presetKey:  $presetKey,
                userId:     $actorUserId,
                ipAddress:  $request->ip(),
                userAgent:  $request->userAgent(),
            ));
            $this->streamDownloadDocument($doc);
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.packages.msg_export_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/packages?package_mode=export');
        }
    }

    public function downloadSamplePackage(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.unauthenticated'));
            return;
        }

        $format = DataPackageFormat::tryFrom(trim((string) $request->query('format', 'zip'))) ?? DataPackageFormat::ZIP;
        $presetKey = trim((string) $request->query('preset', '')) ?: null;
        $rawTargets = trim((string) $request->query('targets', ''));
        $targetKeys = $rawTargets !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $rawTargets))))
            : [];

        try {
            $doc = $this->packageService->generateSamplePackage(
                format:      $format,
                targetKeys:  $targetKeys,
                presetKey:   $presetKey,
                actorUserId: $actorUserId,
            );
            $this->streamDownloadDocument($doc);
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.messages.sample_failed', ['message' => $e->getMessage()]));
            Response::redirect('/data/packages?package_mode=export');
        }
    }

    public function previewPackage(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.unauthenticated'));
            return;
        }
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('common.errors.forbidden_default'));
            return;
        }

        $uploadedFile = $request->file('package_file');
        if ($uploadedFile === null || !$uploadedFile->isValidUpload() || !is_uploaded_file($uploadedFile->tmpPath)) {
            Session::flash('error', Translator::trans('admin_templates.data.packages.msg_select_file'));
            Response::redirect('/data/packages?package_mode=import');
            return;
        }

        $mode = ImportMode::tryFrom((string) $request->input('mode', ImportMode::UPSERT->value)) ?? ImportMode::UPSERT;
        $txMode = ImportTransactionMode::tryFrom((string) $request->input('transaction_mode', ImportTransactionMode::ROLLBACK_ON_ERROR->value))
            ?? ImportTransactionMode::ROLLBACK_ON_ERROR;

        try {
            $packagePreview = $this->packageService->previewPackage(
                uploadedTmpPath:  $uploadedFile->tmpPath,
                originalFilename: $uploadedFile->originalName,
                mode:             $mode,
                transactionMode:  $txMode,
                actorUserId:      $actorUserId,
            );

            $exportCatalog = $this->packageService->getOrderedCatalogForCurrentUser(DataAccessAction::EXPORT);
            $importCatalog = $this->packageService->getOrderedCatalogForCurrentUser(DataAccessAction::IMPORT);
            $exportPresets = $this->packageService->getPresetsForCurrentUser(DataAccessAction::EXPORT);

            View::render('data/packages', [
                'pageTitle'      => Translator::trans('admin_templates.page_titles.data_packages'),
                'exportCatalog'  => $exportCatalog,
                'importCatalog'  => $importCatalog,
                'exportPresets'  => $exportPresets,
                'canExportAny'   => count(array_filter($exportCatalog, static fn(array $i): bool => $i['allowed'])) > 0,
                'canImportAny'   => true,
                'packageMode'    => 'import',
                'packagePreview' => $packagePreview,
                'activeTab'      => 'packages',
            ]);
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.packages.msg_preview_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/packages?package_mode=import');
        }
    }

    public function executePackage(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.unauthenticated'));
            return;
        }
        if (Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('common.errors.forbidden_default'));
            return;
        }

        $stagingToken = trim((string) $request->input('staging_token', ''));
        $mode = ImportMode::tryFrom((string) $request->input('mode', ImportMode::UPSERT->value)) ?? ImportMode::UPSERT;
        $txMode = ImportTransactionMode::tryFrom((string) $request->input('transaction_mode', ImportTransactionMode::ROLLBACK_ON_ERROR->value))
            ?? ImportTransactionMode::ROLLBACK_ON_ERROR;

        try {
            $result = $this->packageService->executePackage(new DataPackageExecutionRequestDto(
                stagingToken:    $stagingToken,
                mode:            $mode,
                transactionMode: $txMode,
                userId:          $actorUserId,
                ipAddress:       $request->ip(),
                userAgent:       $request->userAgent(),
            ));

            $flashType = match ($result->status) {
                ImportJobStatus::COMPLETED   => $result->failedCount > 0 ? 'warning' : 'success',
                ImportJobStatus::ROLLED_BACK,
                ImportJobStatus::FAILED      => 'error',
                default                      => 'info',
            };
            Session::flash($flashType, $result->message);
            Response::redirect(Session::hasPermission('data.history.view') ? '/data/history' : '/data/packages?package_mode=import');
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.data.packages.msg_execute_error', ['message' => $e->getMessage()]));
            Response::redirect('/data/packages?package_mode=import');
        }
    }

    // =========================================================================
    // 5. IMPORT-VERLAUF & ARCHIV
    // =========================================================================

    public function history(Request $request): void
    {
        $scope = $this->policyService->resolveHistoryScopeForCurrentUser();
        $allowedDomains = $scope['domains'];
        $allowedEntityKeys = $scope['unrestricted'] ? null : $scope['entity_keys'];

        $domainStr = trim((string) $request->input('domain', ''));
        $domainFilter = $domainStr !== '' ? $domainStr : null;
        if ($domainFilter !== null && !$scope['unrestricted'] && !in_array($domainFilter, $allowedDomains, true)) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_domain_permission', [
                'permission' => "data.{$domainFilter}.*",
            ]));
            return;
        }

        $totalJobs = $this->jobRepository->countAll($domainFilter, $allowedDomains, $allowedEntityKeys);
        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalJobs,
            basePath:        '/data/history',
            queryParams:     ['domain' => $domainStr],
            autoModeEnabled: true,
            viewportKey:     'data_history',
        );
        $jobs = $this->jobRepository->findAll($domainFilter, $pagination->limit(), $pagination->offset(), $allowedDomains, $allowedEntityKeys);
        $visibleDomains = array_values(array_filter(
            $this->templateService->getRegisteredDomains(),
            static fn(ImportExportDomain $d): bool => $scope['unrestricted'] || in_array($d->value, $allowedDomains, true)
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

    public function downloadSourceFile(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $job = $this->jobRepository->findById($id);
        if ($job === null) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.job_not_found', ['id' => $id]));
            return;
        }
        $this->assertCanAccessHistoryDomain($request, $job->domain, $job->entityType);

        $basePath = dirname(__DIR__, 2) . '/storage/imports';
        $baseReal = realpath($basePath);
        $fullPath = realpath($basePath . DIRECTORY_SEPARATOR . ltrim((string) $job->storedFilepath, '/\\'));

        if ($baseReal === false || $fullPath === false || !str_starts_with($fullPath, $baseReal . DIRECTORY_SEPARATOR) || !is_file($fullPath) || !is_readable($fullPath)) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.source_file_missing'));
            return;
        }

        Response::download($fullPath, $job->sourceFilename, 'application/octet-stream', filesize($fullPath));
    }

    public function downloadErrorFile(Request $request, string|int|array $params): void
    {
        $id = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        $job = $this->jobRepository->findById($id);
        if ($job === null || $job->errorFilepath === null) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.error_file_not_found', ['id' => $id]));
            return;
        }
        $this->assertCanAccessHistoryDomain($request, $job->domain, $job->entityType);

        $basePath = dirname(__DIR__, 2) . '/storage/imports';
        $baseReal = realpath($basePath);
        $fullPath = realpath($basePath . DIRECTORY_SEPARATOR . ltrim((string) $job->errorFilepath, '/\\'));

        if ($baseReal === false || $fullPath === false || !str_starts_with($fullPath, $baseReal . DIRECTORY_SEPARATOR) || !is_file($fullPath) || !is_readable($fullPath)) {
            Response::abort($request, 404, Translator::trans('admin_templates.data.messages.error_file_missing'));
            return;
        }

        Response::download($fullPath, "errors_job_{$id}.csv", 'text/csv; charset=UTF-8', filesize($fullPath));
    }

    // =========================================================================
    // 6. GRANULARE ZIELOBJEKT-BERECHTIGUNGSMATRIX (/data/permissions, F-134)
    // =========================================================================

    public function permissions(Request $request): void
    {
        if (!$this->policyService->canCurrentUserViewPolicies()) {
            Response::abort($request, 403, Translator::trans('common.errors.forbidden_default'));
            return;
        }

        $roles = $this->roleRepository->findAll();
        $requestedRoleId = (int) $request->query('role_id', 0);
        $selectedRole = null;

        foreach ($roles as $role) {
            if ($role->id === $requestedRoleId) {
                $selectedRole = $role;
                break;
            }
        }
        if ($selectedRole === null) {
            foreach ($roles as $role) {
                if ($role->slug !== 'admin') {
                    $selectedRole = $role;
                    break;
                }
            }
        }
        if ($selectedRole === null && $roles !== []) {
            $selectedRole = $roles[0];
        }

        $matrix = $selectedRole !== null
            ? $this->policyService->buildMatrixForRole($selectedRole)
            : [];

        View::render('data/permissions', [
            'pageTitle'       => Translator::trans('admin_templates.page_titles.data_permissions'),
            'roles'           => $roles,
            'selectedRole'    => $selectedRole,
            'matrix'          => $matrix,
            'canEditPolicies' => $this->policyService->canCurrentUserManagePolicies(),
            'activeTab'       => 'permissions',
        ]);
    }

    public function savePermissions(Request $request): void
    {
        if (!$this->policyService->canCurrentUserManagePolicies()) {
            Response::abort($request, 403, Translator::trans('common.errors.forbidden_default'));
            return;
        }

        $roleId = (int) $request->input('role_id', 0);
        $actorUserId = (int) Session::get('user_id', 0);
        $rawDomains = $request->input('configured_domains', []);
        $rawPolicies = $request->input('policies', []);

        $configuredDomains = [];
        if (is_array($rawDomains)) {
            foreach ($rawDomains as $dStr) {
                $d = ImportExportDomain::tryFrom(trim((string) $dStr));
                if ($d !== null) {
                    $configuredDomains[$d->value] = $d;
                }
            }
        }

        $entries = [];
        if (is_array($rawPolicies)) {
            foreach ($rawPolicies as $domainKey => $entityMap) {
                $domain = ImportExportDomain::tryFrom((string) $domainKey);
                if ($domain === null || !isset($configuredDomains[$domain->value]) || !is_array($entityMap)) {
                    continue;
                }
                foreach ($entityMap as $entityType => $flags) {
                    if (!is_array($flags)) {
                        continue;
                    }
                    $entries[] = new DataAccessPolicyEntryDto(
                        domain:             $domain,
                        entityType:         (string) $entityType,
                        canImport:          !empty($flags['import']),
                        canExport:          !empty($flags['export']),
                        canManageTemplates: !empty($flags['templates']),
                    );
                }
            }
        }

        try {
            $previouslyGranular = $roleId > 0
                ? $this->policyService->getGranularDomainsForRole($roleId)
                : [];
            $resetDomains = array_values(array_filter(
                $previouslyGranular,
                static fn(ImportExportDomain $d): bool => !isset($configuredDomains[$d->value])
            ));

            if ($configuredDomains === [] && $resetDomains === []) {
                Session::flash('info', Translator::trans('admin_templates.data.policies.msg_none_selected'));
                Response::redirect('/data/permissions?role_id=' . $roleId);
                return;
            }

            $this->policyService->saveRolePolicies(
                new SaveRoleDataAccessPoliciesDto(
                    roleId:      $roleId,
                    entries:     $entries,
                    actorUserId: $actorUserId,
                    ipAddress:   $request->ip(),
                    userAgent:   $request->userAgent(),
                ),
                array_values($configuredDomains),
                $resetDomains,
            );
            Session::flash('success', Translator::trans('admin_templates.data.policies.msg_saved'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/data/permissions?role_id=' . $roleId);
    }

    public function resetPermissions(Request $request): void
    {
        if (!$this->policyService->canCurrentUserManagePolicies()) {
            Response::abort($request, 403, Translator::trans('common.errors.forbidden_default'));
            return;
        }

        $roleId = (int) $request->input('role_id', 0);
        $domainStr = trim((string) $request->input('domain', ''));
        $domain = ImportExportDomain::tryFrom($domainStr);
        $actorUserId = (int) Session::get('user_id', 0);

        if ($roleId <= 0 || $domain === null) {
            Session::flash('error', Translator::trans('admin_templates.api.data.invalid_domain', ['domain' => $domainStr]));
            Response::redirect('/data/permissions?role_id=' . $roleId);
            return;
        }

        try {
            $this->policyService->resetRoleDomainPolicies(
                roleId:      $roleId,
                domain:      $domain,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('admin_templates.data.policies.msg_reset', ['domain' => $domain->label()]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/data/permissions?role_id=' . $roleId);
    }

    // =========================================================================
    // 7. HELFER
    // =========================================================================

    private function assertDomainModuleEnabled(Request $request, ImportExportDomain $domain): void
    {
        if (!$this->policyService->isDomainModuleEnabled($domain)) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.module_disabled'));
        }
    }

    private function assertCanAccessHistoryDomain(Request $request, string $domainValue, string $entityType = ''): void
    {
        $jobDomain = ImportExportDomain::tryFrom($domainValue);
        if ($jobDomain === null) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_entity_permission', [
                'domain' => $domainValue,
                'entity' => $entityType,
            ]));
            return;
        }
        $this->assertDomainModuleEnabled($request, $jobDomain);
        if (!$this->policyService->canCurrentUserAccessHistoryItem($jobDomain, $entityType)) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_entity_permission', [
                'domain' => $jobDomain->label(),
                'entity' => $entityType,
            ]));
        }
    }

    private function assertEntityPermission(
        Request $request,
        ImportExportDomain $domain,
        string $entityType,
        DataAccessAction $action,
    ): void {
        $this->assertDomainModuleEnabled($request, $domain);
        if (!$this->policyService->canCurrentUserAccessEntity($domain, $entityType, $action)) {
            Response::abort($request, 403, Translator::trans('admin_templates.data.messages.missing_entity_permission', [
                'domain' => $domain->label(),
                'entity' => $entityType,
            ]));
        }
    }

    /**
     * @param array<mixed, mixed> $raw
     * @return array<string, string>
     */
    private function extractCleanFilterInput(array $raw): array
    {
        $clean = [];
        foreach ($raw as $k => $v) {
            if (!is_string($k) || !is_scalar($v)) {
                continue;
            }
            $val = trim((string) $v);
            if ($val !== '') {
                $clean[$k] = $val;
            }
        }
        return $clean;
    }

    private function streamDownloadDocument(ExportDocumentDto $doc): never
    {
        $safeFilename = str_replace(["\r", "\n", '"', '/', '\\'], '', basename($doc->filename)) ?: 'export.csv';
        header('Content-Type: ' . $doc->mimeType);
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('Content-Length: ' . $doc->sizeBytes);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'; frame-ancestors 'none'");
        header('Cache-Control: no-cache, no-store, must-revalidate, private');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo $doc->content;
        exit;
    }
}
