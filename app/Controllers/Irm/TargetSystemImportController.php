<?php
declare(strict_types=1);

namespace App\Controllers\Irm;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateTargetImportTemplateDto;
use App\DTOs\PaginationDto;
use App\DTOs\UpdateTargetImportTemplateDto;
use App\Enums\IrmEntitlementMappingField;
use App\Enums\IrmUserMappingField;
use App\Repositories\CmdbRepository;
use App\Repositories\IrmRepository;
use App\Repositories\IrmTargetSystemRepository;
use App\Services\IrmTargetSystemService;
use Throwable;

final readonly class TargetSystemImportController
{
    public function __construct(
        private IrmTargetSystemService $targetSystemService,
        private IrmTargetSystemRepository $targetSystemRepo,
        private CmdbRepository $cmdbRepository,
        private IrmRepository $irmRepository,
    ) {}

    /**
     * Tab 1: Ist-Stand Snapshots
     */
    public function index(Request $request): void
    {
        $ciIdRaw = $request->input('ci_id');
        $ciId = ($ciIdRaw !== null && $ciIdRaw !== '') ? (int) $ciIdRaw : null;

        $allSnapshots = $this->targetSystemService->getSnapshots($ciId);
        $pagedSnapshots = PaginationDto::paginateArray(
            allItems:        $allSnapshots,
            request:         $request,
            basePath:        '/irm/actual-entitlements',
            queryParams:     ['ci_id' => $ciId !== null ? (string) $ciId : ''],
            autoModeEnabled: true,
            viewportKey:     'irm_actual_entitlements',
        );
        $templates = $this->targetSystemService->getTemplates($ciId);
        $cis = $this->cmdbRepository->findAll();

        View::render('irm/actual_entitlements_index', [
            'snapshots'  => $pagedSnapshots['items'],
            'pagination' => $pagedSnapshots['pagination'],
            'templates'  => $templates,
            'cis'       => $cis,
            'ciId'      => $ciId,
            'pageTitle' => Translator::trans('irm.page_titles.actual_entitlements_index'),
            'activeSubTab' => 'snapshots',
        ]);
    }

    /**
     * Tab 2: Import-Vorlagen für Zielsysteme / Anwendungen
     */
    public function templates(Request $request): void
    {
        $ciIdRaw = $request->input('ci_id');
        $ciId = ($ciIdRaw !== null && $ciIdRaw !== '') ? (int) $ciIdRaw : null;

        $templates = $this->targetSystemService->getTemplates($ciId);
        $cis = $this->cmdbRepository->findAll();

        View::render('irm/actual_entitlements_templates', [
            'templates' => $templates,
            'cis'       => $cis,
            'ciId'      => $ciId,
            'pageTitle' => Translator::trans('irm.page_titles.actual_entitlements_templates'),
            'activeSubTab' => 'templates',
        ]);
    }

    public function storeTemplate(Request $request): void
    {
        $ciIdRaw = $request->input('ci_id');
        $ciId = ($ciIdRaw !== null && $ciIdRaw !== '' && (int) $ciIdRaw > 0) ? (int) $ciIdRaw : null;

        $name = trim((string) $request->input('name', ''));
        $description = $request->input('description') ? trim((string) $request->input('description')) : null;
        $delimiter = (string) $request->input('delimiter', ';');
        if ($delimiter === '') {
            $delimiter = ';';
        }

        $userMappingRaw = (string) $request->input('user_mapping_field', 'email');
        $userMappingField = IrmUserMappingField::tryFrom($userMappingRaw) ?? IrmUserMappingField::EMAIL;
        $userCol = trim((string) $request->input('user_column_name', 'email'));

        $entMappingRaw = (string) $request->input('entitlement_mapping_field', 'identifier');
        $entMappingField = IrmEntitlementMappingField::tryFrom($entMappingRaw) ?? IrmEntitlementMappingField::IDENTIFIER;
        $entCol = trim((string) $request->input('entitlement_column_name', 'entitlement'));

        $nameCol = $request->input('account_name_column') ? trim((string) $request->input('account_name_column')) : null;
        $statusCol = $request->input('account_status_column') ? trim((string) $request->input('account_status_column')) : null;
        $validUntilCol = $request->input('valid_until_column') ? trim((string) $request->input('valid_until_column')) : null;

        $dto = new CreateTargetImportTemplateDto(
            ciId:                    $ciId,
            name:                    $name,
            description:             $description,
            delimiter:               $delimiter,
            userMappingField:        $userMappingField,
            userColumnName:          $userCol,
            entitlementMappingField: $entMappingField,
            entitlementColumnName:   $entCol,
            accountNameColumn:       $nameCol,
            accountStatusColumn:     $statusCol,
            validUntilColumn:        $validUntilCol,
        );

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $this->targetSystemService->createTemplate(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.template_created', ['name' => $name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/actual-entitlements/templates');
    }

    public function updateTemplate(Request $request, string $id): void
    {
        $templateId = (int) $id;
        $ciIdRaw = $request->input('ci_id');
        $ciId = ($ciIdRaw !== null && $ciIdRaw !== '' && (int) $ciIdRaw > 0) ? (int) $ciIdRaw : null;

        $name = trim((string) $request->input('name', ''));
        $description = $request->input('description') ? trim((string) $request->input('description')) : null;
        $delimiter = (string) $request->input('delimiter', ';');
        if ($delimiter === '') {
            $delimiter = ';';
        }

        $userMappingRaw = (string) $request->input('user_mapping_field', 'email');
        $userMappingField = IrmUserMappingField::tryFrom($userMappingRaw) ?? IrmUserMappingField::EMAIL;
        $userCol = trim((string) $request->input('user_column_name', 'email'));

        $entMappingRaw = (string) $request->input('entitlement_mapping_field', 'identifier');
        $entMappingField = IrmEntitlementMappingField::tryFrom($entMappingRaw) ?? IrmEntitlementMappingField::IDENTIFIER;
        $entCol = trim((string) $request->input('entitlement_column_name', 'entitlement'));

        $nameCol = $request->input('account_name_column') ? trim((string) $request->input('account_name_column')) : null;
        $statusCol = $request->input('account_status_column') ? trim((string) $request->input('account_status_column')) : null;
        $validUntilCol = $request->input('valid_until_column') ? trim((string) $request->input('valid_until_column')) : null;

        $dto = new UpdateTargetImportTemplateDto(
            ciId:                    $ciId,
            name:                    $name,
            description:             $description,
            delimiter:               $delimiter,
            userMappingField:        $userMappingField,
            userColumnName:          $userCol,
            entitlementMappingField: $entMappingField,
            entitlementColumnName:   $entCol,
            accountNameColumn:       $nameCol,
            accountStatusColumn:     $statusCol,
            validUntilColumn:        $validUntilCol,
        );

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $this->targetSystemService->updateTemplate(
                id:          $templateId,
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.template_updated', ['name' => $name]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/actual-entitlements/templates');
    }

    public function deleteTemplate(Request $request, string $id): void
    {
        $templateId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $this->targetSystemService->deleteTemplate(
                id:          $templateId,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.template_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/actual-entitlements/templates');
    }

    public function storeSnapshot(Request $request): void
    {
        $ciId = (int) $request->input('ci_id', 0);
        $templateIdRaw = $request->input('import_template_id');
        $templateId = ($templateIdRaw !== null && $templateIdRaw !== '' && (int) $templateIdRaw > 0) ? (int) $templateIdRaw : null;

        $name = trim((string) $request->input('name', ''));
        $snapshotDate = trim((string) $request->input('snapshot_date', date('Y-m-d')));
        $notes = $request->input('notes') ? trim((string) $request->input('notes')) : null;

        $fileDto = $request->file('csv_file');
        if ($fileDto === null || !$fileDto->isValidUpload()) {
            Session::flash('error', Translator::trans('irm.messages.snapshot_csv_required'));
            Response::redirect('/irm/actual-entitlements');
            return;
        }

        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('irm.messages.not_authenticated'));
            return;
        }

        try {
            $snapshot = $this->targetSystemService->importSnapshotFromCsv(
                ciId:              $ciId,
                templateId:        $templateId,
                name:              $name,
                snapshotDate:      $snapshotDate,
                filename:          $fileDto->originalName,
                filePath:          $fileDto->tmpPath,
                importedByUserId:  $actorUserId,
                notes:             $notes,
                ipAddress:         $request->ip(),
                userAgent:         $request->userAgent(),
            );

            Session::flash('success', Translator::trans('irm.messages.snapshot_imported', [
                'name'    => $snapshot->name,
                'total'   => $snapshot->totalRecords,
                'matched' => $snapshot->matchedUsersCount,
            ]));
            Response::redirect('/irm/actual-entitlements/' . $snapshot->id);
            return;
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/actual-entitlements');
    }

    public function showSnapshot(Request $request, string $id): void
    {
        $snapshotId = (int) $id;
        $snapshot = $this->targetSystemService->getSnapshot($snapshotId);
        if ($snapshot === null) {
            Session::flash('error', Translator::trans('irm.messages.snapshot_not_found', ['id' => $snapshotId]));
            Response::redirect('/irm/actual-entitlements');
            return;
        }

        $items = $this->targetSystemRepo->findSnapshotItems($snapshotId);

        View::render('irm/actual_entitlements_show', [
            'snapshot'  => $snapshot,
            'items'     => $items,
            'pageTitle' => Translator::trans('irm.page_titles.actual_entitlements_show', [
                'name' => $snapshot->name,
                'ci'   => (string) ($snapshot->ciName ?? ''),
            ]),
        ]);
    }

    public function deleteSnapshot(Request $request, string $id): void
    {
        $snapshotId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $this->targetSystemService->deleteSnapshot(
                snapshotId:  $snapshotId,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('irm.messages.snapshot_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/irm/actual-entitlements');
    }
}
