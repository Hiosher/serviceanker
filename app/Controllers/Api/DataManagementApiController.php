<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Translator;
use App\Enums\ImportExportDomain;
use App\Services\ImportExportTemplateService;

final readonly class DataManagementApiController
{
    public function __construct(
        private ImportExportTemplateService $templateService
    ) {}

    public function fields(Request $request): void
    {
        $domainStr = trim((string) $request->input('domain', ''));
        $entityType = trim((string) $request->input('entity_type', ''));

        $domain = ImportExportDomain::tryFrom($domainStr);
        if ($domain === null) {
            Response::jsonError(Translator::trans('admin_templates.api.data.invalid_domain', ['domain' => $domainStr]), 422);
        }

        try {
            $fields = $this->templateService->getAvailableFields($domain, $entityType);
            Response::jsonSuccess([
                'domain'      => $domain->value,
                'entity_type' => $entityType,
                'fields'      => $fields,
            ]);
        } catch (\Throwable $e) {
            Response::jsonError($e->getMessage(), 400);
        }
    }

    public function entities(Request $request): void
    {
        $domainStr = trim((string) $request->input('domain', ''));
        $domain = ImportExportDomain::tryFrom($domainStr);
        if ($domain === null) {
            Response::jsonError(Translator::trans('admin_templates.api.data.invalid_domain', ['domain' => $domainStr]), 422);
        }

        try {
            $entities = $this->templateService->getSupportedEntities($domain);
            Response::jsonSuccess([
                'domain'   => $domain->value,
                'entities' => $entities,
            ]);
        } catch (\Throwable $e) {
            Response::jsonError($e->getMessage(), 400);
        }
    }
}
