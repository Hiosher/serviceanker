<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CmdbNumberingRuleDto;
use App\DTOs\PaginationDto;
use App\DTOs\SaveCmdbTypeTemplateDto;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberResetPeriod;
use App\Enums\CustomFieldType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CmdbTypeTemplate;
use App\Models\CustomCiType;
use App\Repositories\ServiceCenterRepository;
use App\Services\CmdbService;

final readonly class CmdbTemplateController
{
    public function __construct(
        private CmdbService $cmdbService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $templates = $this->cmdbService->getAllTypeTemplates();
        $numberPreviews = $this->cmdbService->getAllNumberPreviews();
        $allCiTypes = $this->cmdbService->getAvailableCiTypes();
        $pagedCiTypes = PaginationDto::paginateArray(
            allItems:        $allCiTypes,
            request:         $request,
            basePath:        '/admin/cmdb/templates',
            autoModeEnabled: true,
            viewportKey:     'admin_cmdb_templates',
        );
        $ciCountsByType = $this->cmdbService->getCiCountsByType();

        View::render('admin/cmdb_templates/index', [
            'pageTitle'      => Translator::trans('admin_templates.page_titles.cmdb_templates_index'),
            'templates'      => $templates,
            'numberPreviews' => $numberPreviews,
            'ciTypes'        => $pagedCiTypes['items'],
            'pagination'     => $pagedCiTypes['pagination'],
            'ciCountsByType' => $ciCountsByType,
        ]);
    }

    public function create(Request $request): void
    {
        // Rückwärtskompatible Weiterleitung, falls ein bestehender Typ über ?type= angefragt wird
        $typeParam = trim((string) $request->input('type', ''));
        if ($typeParam !== '') {
            $existingType = $this->cmdbService->resolveCiType($typeParam);
            if ($existingType !== null) {
                Response::redirect('/admin/cmdb/templates/' . $existingType->value);
                return;
            }
        }

        $draftType = new CustomCiType(
            value:       '',
            displayName: '',
            iconName:    CustomCiType::DEFAULT_ICON,
        );
        $template = new CmdbTypeTemplate(
            id:       0,
            ciType:   $draftType,
            fields:   [],
            label:    '',
            icon:     CustomCiType::DEFAULT_ICON,
            isSystem: false,
        );

        View::render('admin/cmdb_templates/form', [
            'pageTitle'           => Translator::trans('admin_templates.page_titles.cmdb_templates_create'),
            'isCreate'            => true,
            'isSystemType'        => false,
            'ciType'              => $draftType,
            'template'            => $template,
            'iconChoices'         => CustomCiType::iconChoices(),
            'numberResetPeriods'  => CmdbNumberResetPeriod::cases(),
            'numberCounterScopes' => CmdbNumberCounterScope::cases(),
            'numberingMeta'       => $this->cmdbService->getNumberingAdminMetadata(null, $template),
            'customFieldTypes'    => $this->customFieldTypes(),
            'serviceCenters'      => $this->loadActiveServiceCenters(),
        ]);
    }

    public function store(Request $request): void
    {
        $label = trim((string) $request->input('label', ''));
        $rawKey = trim((string) $request->input('ci_type', ''));
        $typeKey = $rawKey !== '' ? strtolower($rawKey) : CustomCiType::normalizeSlug($label);
        $icon = trim((string) $request->input('icon', CustomCiType::DEFAULT_ICON));
        if ($icon === '') {
            $icon = CustomCiType::DEFAULT_ICON;
        }

        $userId = (int) Session::get('user_id', 0);
        $rawFieldsJson = (string) $request->input('form_schema_json', '[]');

        try {
            $fieldsArray = json_decode($rawFieldsJson, true);
            if (!is_array($fieldsArray)) {
                $fieldsArray = [];
            }

            $customType = new CustomCiType($typeKey, $label, $icon);
            $saved = $this->cmdbService->saveTypeTemplateWithNumbering(
                $this->buildSaveDto(
                    request:     $request,
                    ciType:      $customType,
                    fieldsArray: $fieldsArray,
                    label:       $label,
                    icon:        $icon,
                    isNewType:   true,
                ),
                $userId,
            );
            Session::flash('success', Translator::trans('admin_templates.cmdb_templates.messages.created', [
                'type' => $saved->displayLabel(),
            ]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/cmdb/templates/create');
            return;
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.create_error', [
                'message' => $e->getMessage(),
            ]));
            Response::redirect('/admin/cmdb/templates/create');
            return;
        }

        Response::redirect('/admin/cmdb/templates');
    }

    public function edit(Request $request, string $type): void
    {
        $ciType = $this->cmdbService->resolveCiType($type);
        if ($ciType === null) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.invalid_ci_type', ['type' => $type]));
            Response::redirect('/admin/cmdb/templates');
            return;
        }

        $isSystemType = $ciType instanceof CiType;
        $template = $this->cmdbService->getTypeTemplate($ciType) ?? new CmdbTypeTemplate(
            id:       0,
            ciType:   $ciType,
            fields:   [],
            label:    $isSystemType ? null : $ciType->label(),
            icon:     $isSystemType ? null : $ciType->iconKey(),
            isSystem: $isSystemType,
        );

        View::render('admin/cmdb_templates/form', [
            'pageTitle'           => Translator::trans('admin_templates.page_titles.cmdb_templates_edit', ['type' => $template->displayLabel()]),
            'isCreate'            => false,
            'isSystemType'        => $template->isSystemType(),
            'ciType'              => $ciType,
            'template'            => $template,
            'iconChoices'         => CustomCiType::iconChoices(),
            'numberResetPeriods'  => CmdbNumberResetPeriod::cases(),
            'numberCounterScopes' => CmdbNumberCounterScope::cases(),
            'numberingMeta'       => $this->cmdbService->getNumberingAdminMetadata($ciType, $template),
            'customFieldTypes'    => $this->customFieldTypes(),
            'serviceCenters'      => $this->loadActiveServiceCenters(),
        ]);
    }

    public function update(Request $request, string $type): void
    {
        $ciType = $this->cmdbService->resolveCiType($type);
        if ($ciType === null) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.invalid_ci_type', ['type' => $type]));
            Response::redirect('/admin/cmdb/templates');
            return;
        }

        $userId = (int) Session::get('user_id', 0);
        $rawFieldsJson = (string) $request->input('form_schema_json', '[]');
        $isSystemType = $ciType instanceof CiType;
        $label = $isSystemType ? null : trim((string) $request->input('label', $ciType->label()));
        $icon = $isSystemType ? null : trim((string) $request->input('icon', $ciType->iconKey()));

        try {
            $fieldsArray = json_decode($rawFieldsJson, true);
            if (!is_array($fieldsArray)) {
                $fieldsArray = [];
            }

            if ((string) $request->input('numbering_section_present', '') === '1' || !$isSystemType) {
                $saved = $this->cmdbService->saveTypeTemplateWithNumbering(
                    $this->buildSaveDto(
                        request:     $request,
                        ciType:      $ciType,
                        fieldsArray: $fieldsArray,
                        label:       $label,
                        icon:        $icon,
                        isNewType:   false,
                    ),
                    $userId,
                );
                $savedLabel = $saved->displayLabel();
            } else {
                $saved = $this->cmdbService->saveTypeTemplate($ciType, $fieldsArray, $userId);
                $savedLabel = $saved->displayLabel();
            }
            Session::flash('success', Translator::trans('admin_templates.cmdb_templates.messages.saved', ['type' => $savedLabel]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/cmdb/templates/{$ciType->value}");
            return;
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.save_error', ['message' => $e->getMessage()]));
            Response::redirect("/admin/cmdb/templates/{$ciType->value}");
            return;
        }

        Response::redirect('/admin/cmdb/templates');
    }

    public function delete(Request $request, string $type): void
    {
        $userId = (int) Session::get('user_id', 0);
        $existing = $this->cmdbService->getTypeTemplate($type);
        $displayName = $existing !== null ? $existing->displayLabel() : $type;

        try {
            $this->cmdbService->deleteCustomTypeTemplate($type, $userId);
            Session::flash('success', Translator::trans('admin_templates.cmdb_templates.messages.deleted', [
                'type' => $displayName,
            ]));
        } catch (NotFoundException|ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.delete_error', [
                'message' => $e->getMessage(),
            ]));
        }

        Response::redirect('/admin/cmdb/templates');
    }

    /**
     * @return list<CustomFieldType>
     */
    private function customFieldTypes(): array
    {
        return [
            CustomFieldType::TEXT,
            CustomFieldType::TEXTAREA,
            CustomFieldType::NUMBER,
            CustomFieldType::SELECT,
            CustomFieldType::DATE,
            CustomFieldType::CHECKBOX,
        ];
    }

    /**
     * @param list<array<string, mixed>> $fieldsArray
     */
    private function buildSaveDto(
        Request $request,
        CiType|CustomCiType $ciType,
        array $fieldsArray,
        ?string $label = null,
        ?string $icon = null,
        bool $isNewType = false,
    ): SaveCmdbTypeTemplateDto {
        $ciPattern = trim((string) $request->input('ci_number_pattern', ''));
        $ciReset = CmdbNumberResetPeriod::tryFrom(trim((string) $request->input('ci_number_reset_period', 'yearly')))
            ?? CmdbNumberResetPeriod::YEARLY;
        $ciAllowManual = (string) $request->input('ci_number_allow_manual', '0') === '1';
        $ciNextRaw = trim((string) $request->input('ci_number_next_counter', ''));
        $ciNextCounter = $ciNextRaw !== '' && is_numeric($ciNextRaw) ? (int) $ciNextRaw : null;

        $assetPattern = trim((string) $request->input('asset_tag_pattern', ''));
        $assetReset = CmdbNumberResetPeriod::tryFrom(trim((string) $request->input('asset_tag_reset_period', 'never')))
            ?? CmdbNumberResetPeriod::NEVER;
        $assetScope = CmdbNumberCounterScope::tryFrom(trim((string) $request->input('asset_tag_counter_scope', 'per_type')))
            ?? CmdbNumberCounterScope::PER_TYPE;
        $assetAllowManual = (string) $request->input('asset_tag_allow_manual', '0') === '1';
        $assetAutoChannels = (string) $request->input('asset_tag_auto_channels', '0') === '1';
        $assetNextRaw = trim((string) $request->input('asset_tag_next_counter', ''));
        $assetNextCounter = $assetNextRaw !== '' && is_numeric($assetNextRaw) ? (int) $assetNextRaw : null;

        $supportsPersonalAssignment = (string) $request->input('supports_personal_assignment', '0') === '1';
        $firstScRaw = $request->input('default_first_level_service_center_id');
        $defaultFirstScId = ($firstScRaw !== null && $firstScRaw !== '' && is_numeric($firstScRaw) && (int) $firstScRaw > 0)
            ? (int) $firstScRaw
            : null;
        $secondScRaw = $request->input('default_second_level_service_center_id');
        $defaultSecondScId = ($secondScRaw !== null && $secondScRaw !== '' && is_numeric($secondScRaw) && (int) $secondScRaw > 0)
            ? (int) $secondScRaw
            : null;
        $incidentIntakeVisible = (string) $request->input('incident_intake_visible', '0') === '1';

        return new SaveCmdbTypeTemplateDto(
            ciType:                            $ciType,
            fields:                            $fieldsArray,
            ciNumberRule:                      new CmdbNumberingRuleDto(
                pattern:                 $ciPattern !== '' ? $ciPattern : null,
                resetPeriod:             $ciReset,
                allowManual:             $ciAllowManual,
                counterScope:            CmdbNumberCounterScope::PER_TYPE,
                autoOnAutomatedChannels: true,
                nextCounter:             $ciNextCounter,
            ),
            assetTagRule:                      new CmdbNumberingRuleDto(
                pattern:                 $assetPattern !== '' ? $assetPattern : null,
                resetPeriod:             $assetReset,
                allowManual:             $assetAllowManual,
                counterScope:            $assetScope,
                autoOnAutomatedChannels: $assetAutoChannels,
                nextCounter:             $assetNextCounter,
            ),
            label:                             $label,
            icon:                              $icon,
            isNewType:                         $isNewType,
            supportsPersonalAssignment:        $supportsPersonalAssignment,
            defaultFirstLevelServiceCenterId:  $defaultFirstScId,
            defaultSecondLevelServiceCenterId: $defaultSecondScId,
            incidentIntakeVisible:             $incidentIntakeVisible,
        );
    }

    /**
     * @return list<\App\Models\ServiceCenter>
     */
    private function loadActiveServiceCenters(): array
    {
        try {
            $repo = $this->serviceCenterRepository
                ?? new ServiceCenterRepository(\App\Core\Database::getConnection());
            return $repo->findAllActive();
        } catch (\Throwable) {
            return [];
        }
    }
}
