<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CmdbNumberingRuleDto;
use App\DTOs\SaveCmdbTypeTemplateDto;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberResetPeriod;
use App\Enums\CustomFieldType;
use App\Exceptions\ValidationException;
use App\Models\CmdbTypeTemplate;
use App\Services\CmdbService;

final readonly class CmdbTemplateController
{
    public function __construct(
        private CmdbService $cmdbService,
    ) {}

    public function index(Request $request): void
    {
        $templates = $this->cmdbService->getAllTypeTemplates();
        $numberPreviews = $this->cmdbService->getAllNumberPreviews();

        View::render('admin/cmdb_templates/index', [
            'pageTitle'      => Translator::trans('admin_templates.page_titles.cmdb_templates_index'),
            'templates'      => $templates,
            'numberPreviews' => $numberPreviews,
            'ciTypes'        => CiType::cases(),
        ]);
    }

    public function create(Request $request): void
    {
        $typeParam = (string) $request->input('type', '');
        $ciType = $typeParam !== '' ? CiType::tryFrom($typeParam) : null;
        $allTemplates = $this->cmdbService->getAllTypeTemplates();

        if ($ciType === null) {
            foreach (CiType::cases() as $case) {
                if (!isset($allTemplates[$case->value])) {
                    $ciType = $case;
                    break;
                }
            }
            $ciType = $ciType ?? CiType::SERVER;
        }

        $template = $this->cmdbService->getTypeTemplate($ciType) ?? new CmdbTypeTemplate(
            id: 0,
            ciType: $ciType,
            fields: [],
        );

        View::render('admin/cmdb_templates/form', [
            'pageTitle'           => Translator::trans('admin_templates.page_titles.cmdb_templates_create'),
            'isCreate'            => true,
            'ciType'              => $ciType,
            'availableTypes'      => CiType::cases(),
            'existingTemplates'   => $allTemplates,
            'template'            => $template,
            'numberResetPeriods'  => CmdbNumberResetPeriod::cases(),
            'numberCounterScopes' => CmdbNumberCounterScope::cases(),
            'numberingMeta'       => $this->cmdbService->getNumberingAdminMetadata($ciType, $template),
            'customFieldTypes'    => [
                CustomFieldType::TEXT,
                CustomFieldType::TEXTAREA,
                CustomFieldType::NUMBER,
                CustomFieldType::SELECT,
                CustomFieldType::DATE,
                CustomFieldType::CHECKBOX,
            ],
        ]);
    }

    public function store(Request $request): void
    {
        $typeStr = (string) $request->input('ci_type', '');
        $ciType = CiType::tryFrom($typeStr);
        if ($ciType === null) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.invalid_ci_type_select'));
            Response::redirect('/admin/cmdb/templates/create');
            return;
        }

        $userId = (int) Session::get('user_id', 0);
        $rawFieldsJson = (string) $request->input('form_schema_json', '[]');

        try {
            $fieldsArray = json_decode($rawFieldsJson, true);
            if (!is_array($fieldsArray)) {
                $fieldsArray = [];
            }

            if ((string) $request->input('numbering_section_present', '') === '1') {
                $this->cmdbService->saveTypeTemplateWithNumbering(
                    $this->buildSaveDto($request, $ciType, $fieldsArray),
                    $userId,
                );
            } else {
                $this->cmdbService->saveTypeTemplate($ciType, $fieldsArray, $userId);
            }
            Session::flash('success', Translator::trans('admin_templates.cmdb_templates.messages.created', ['type' => $ciType->label()]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/cmdb/templates/create?type=' . $ciType->value);
            return;
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.create_error', ['message' => $e->getMessage()]));
            Response::redirect('/admin/cmdb/templates/create?type=' . $ciType->value);
            return;
        }

        Response::redirect('/admin/cmdb/templates');
    }

    public function edit(Request $request, string $type): void
    {
        $ciType = CiType::tryFrom($type);
        if ($ciType === null) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.invalid_ci_type', ['type' => $type]));
            Response::redirect('/admin/cmdb/templates');
            return;
        }

        $template = $this->cmdbService->getTypeTemplate($ciType) ?? new CmdbTypeTemplate(
            id: 0,
            ciType: $ciType,
            fields: [],
        );

        View::render('admin/cmdb_templates/form', [
            'pageTitle'           => Translator::trans('admin_templates.page_titles.cmdb_templates_edit', ['type' => $ciType->label()]),
            'isCreate'            => false,
            'ciType'              => $ciType,
            'availableTypes'      => CiType::cases(),
            'existingTemplates'   => $this->cmdbService->getAllTypeTemplates(),
            'template'            => $template,
            'numberResetPeriods'  => CmdbNumberResetPeriod::cases(),
            'numberCounterScopes' => CmdbNumberCounterScope::cases(),
            'numberingMeta'       => $this->cmdbService->getNumberingAdminMetadata($ciType, $template),
            'customFieldTypes'    => [
                CustomFieldType::TEXT,
                CustomFieldType::TEXTAREA,
                CustomFieldType::NUMBER,
                CustomFieldType::SELECT,
                CustomFieldType::DATE,
                CustomFieldType::CHECKBOX,
            ],
        ]);
    }

    public function update(Request $request, string $type): void
    {
        $ciType = CiType::tryFrom($type);
        if ($ciType === null) {
            Session::flash('error', Translator::trans('admin_templates.cmdb_templates.messages.invalid_ci_type', ['type' => $type]));
            Response::redirect('/admin/cmdb/templates');
            return;
        }

        $userId = (int) Session::get('user_id', 0);
        $rawFieldsJson = (string) $request->input('form_schema_json', '[]');

        try {
            $fieldsArray = json_decode($rawFieldsJson, true);
            if (!is_array($fieldsArray)) {
                $fieldsArray = [];
            }

            if ((string) $request->input('numbering_section_present', '') === '1') {
                $this->cmdbService->saveTypeTemplateWithNumbering(
                    $this->buildSaveDto($request, $ciType, $fieldsArray),
                    $userId,
                );
            } else {
                $this->cmdbService->saveTypeTemplate($ciType, $fieldsArray, $userId);
            }
            Session::flash('success', Translator::trans('admin_templates.cmdb_templates.messages.saved', ['type' => $ciType->label()]));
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

    /**
     * @param list<array<string, mixed>> $fieldsArray
     */
    private function buildSaveDto(Request $request, CiType $ciType, array $fieldsArray): SaveCmdbTypeTemplateDto
    {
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

        return new SaveCmdbTypeTemplateDto(
            ciType:       $ciType,
            fields:       $fieldsArray,
            ciNumberRule: new CmdbNumberingRuleDto(
                pattern:                 $ciPattern !== '' ? $ciPattern : null,
                resetPeriod:             $ciReset,
                allowManual:             $ciAllowManual,
                counterScope:            CmdbNumberCounterScope::PER_TYPE,
                autoOnAutomatedChannels: true,
                nextCounter:             $ciNextCounter,
            ),
            assetTagRule: new CmdbNumberingRuleDto(
                pattern:                 $assetPattern !== '' ? $assetPattern : null,
                resetPeriod:             $assetReset,
                allowManual:             $assetAllowManual,
                counterScope:            $assetScope,
                autoOnAutomatedChannels: $assetAutoChannels,
                nextCounter:             $assetNextCounter,
            ),
        );
    }
}
