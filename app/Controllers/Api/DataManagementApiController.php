<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Enums\DataAccessAction;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Services\DataAccessPolicyService;
use App\Services\ImportExportTemplateService;

final readonly class DataManagementApiController
{
    public function __construct(
        private ImportExportTemplateService $templateService,
        private DataAccessPolicyService $policyService,
    ) {}

    public function fields(Request $request): void
    {
        $domainStr = trim((string) $request->input('domain', ''));
        $entityType = trim((string) $request->input('entity_type', ''));
        $action = DataAccessAction::tryFrom(trim((string) $request->input('action', '')));

        $domain = ImportExportDomain::tryFrom($domainStr);
        if ($domain === null) {
            Response::jsonError(Translator::trans('admin_templates.api.data.invalid_domain', ['domain' => $domainStr]), 422);
            return;
        }

        if (!$this->canAccessEntity($domain, $entityType, $action)) {
            Response::jsonError(Translator::trans('admin_templates.data.messages.missing_entity_permission', [
                'domain' => $domain->label(),
                'entity' => $entityType,
            ]), 403);
            return;
        }

        try {
            $fields = $this->templateService->getAvailableFields($domain, $entityType);
            $filters = $this->templateService->getExportFilterDefinitions($domain, $entityType);
            $defaultMatchingKey = $this->templateService->getDefaultMatchingKey($domain, $entityType);
            Response::jsonSuccess([
                'domain'               => $domain->value,
                'entity_type'          => $entityType,
                'fields'               => $fields,
                'filters'              => $filters,
                'default_matching_key' => $defaultMatchingKey,
            ]);
        } catch (\Throwable $e) {
            Response::jsonError($e->getMessage(), 400);
        }
    }

    public function entities(Request $request): void
    {
        $domainStr = trim((string) $request->input('domain', ''));
        $action = DataAccessAction::tryFrom(trim((string) $request->input('action', '')));

        $domain = ImportExportDomain::tryFrom($domainStr);
        if ($domain === null) {
            Response::jsonError(Translator::trans('admin_templates.api.data.invalid_domain', ['domain' => $domainStr]), 422);
            return;
        }

        try {
            $entities = $action !== null
                ? $this->policyService->getAllowedEntitiesForCurrentUser($domain, $action)
                : $this->getAllAccessibleEntitiesInDomain($domain);

            if ($entities === []) {
                Response::jsonError(Translator::trans('admin_templates.data.messages.missing_domain_permission', [
                    'permission' => $domain->importPermission() . ' / ' . $domain->exportPermission(),
                ]), 403);
                return;
            }

            Response::jsonSuccess([
                'domain'   => $domain->value,
                'entities' => $entities,
            ]);
        } catch (\Throwable $e) {
            Response::jsonError($e->getMessage(), 400);
        }
    }

    /**
     * Liefert die Filterdefinitionen und gespeicherten Standardfilter einer Export-Vorlage (F-134).
     */
    public function templateMeta(Request $request): void
    {
        $templateId = (int) $request->input('template_id', 0);
        if ($templateId <= 0) {
            Response::jsonError(Translator::trans('admin_templates.data.messages.template_not_found', ['id' => $templateId]), 404);
            return;
        }

        $template = $this->templateService->getTemplate($templateId);
        if ($template === null || $template->type !== ImportExportType::EXPORT) {
            Response::jsonError(Translator::trans('admin_templates.data.messages.template_not_found', ['id' => $templateId]), 404);
            return;
        }

        if (
            !$this->policyService->canCurrentUserAccessEntity($template->domain, $template->entityType, DataAccessAction::EXPORT)
            && !$this->policyService->canCurrentUserAccessEntity($template->domain, $template->entityType, DataAccessAction::MANAGE_TEMPLATES)
        ) {
            Response::jsonError(Translator::trans('admin_templates.data.messages.missing_entity_permission', [
                'domain' => $template->domain->label(),
                'entity' => $template->entityType,
            ]), 403);
            return;
        }

        $filters = $this->templateService->getExportFilterDefinitions($template->domain, $template->entityType);
        Response::jsonSuccess([
            'template_id'     => $template->id,
            'domain'          => $template->domain->value,
            'entity_type'     => $template->entityType,
            'format'          => $template->format->value,
            'filters'         => $filters,
            'saved_filters'   => $template->filterCriteria ?? (object) [],
        ]);
    }

    private function canAccessEntity(ImportExportDomain $domain, string $entityType, ?DataAccessAction $action): bool
    {
        if ($entityType === '') {
            return false;
        }
        if ($action !== null) {
            return $this->policyService->canCurrentUserAccessEntity($domain, $entityType, $action);
        }

        return $this->policyService->canCurrentUserAccessEntity($domain, $entityType, DataAccessAction::IMPORT)
            || $this->policyService->canCurrentUserAccessEntity($domain, $entityType, DataAccessAction::EXPORT)
            || $this->policyService->canCurrentUserAccessEntity($domain, $entityType, DataAccessAction::MANAGE_TEMPLATES)
            || (Session::isReadOnlyRevisor() && $this->policyService->isDomainModuleEnabled($domain));
    }

    /**
     * @return array<string, string>
     */
    private function getAllAccessibleEntitiesInDomain(ImportExportDomain $domain): array
    {
        $merged = [];
        foreach (DataAccessAction::cases() as $act) {
            foreach ($this->policyService->getAllowedEntitiesForCurrentUser($domain, $act) as $key => $label) {
                $merged[$key] = $label;
            }
        }
        if ($merged === [] && Session::isReadOnlyRevisor() && $this->policyService->isDomainModuleEnabled($domain)) {
            return $this->templateService->getSupportedEntities($domain);
        }
        return $merged;
    }
}
