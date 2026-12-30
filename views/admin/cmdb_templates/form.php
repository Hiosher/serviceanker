<?php
declare(strict_types=1);

/**
 * @var string|null $pageTitle
 * @var \App\Enums\CiType|\App\Models\CustomCiType $ciType
 * @var \App\Models\CmdbTypeTemplate $template
 * @var list<\App\Enums\CustomFieldType> $customFieldTypes
 * @var list<array{key: string, label: string}>|null $iconChoices
 * @var list<\App\Enums\CmdbNumberResetPeriod>|null $numberResetPeriods
 * @var list<\App\Enums\CmdbNumberCounterScope>|null $numberCounterScopes
 * @var array<string, mixed>|null $numberingMeta
 * @var bool|null $isCreate
 * @var bool|null $isSystemType
 */
use App\Core\Session;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberResetPeriod;
use App\Models\CustomCiType;

$isCreate = (bool) ($isCreate ?? false);
$isSystemType = (bool) ($isSystemType ?? ($ciType instanceof CiType));
$iconChoices = $iconChoices ?? CustomCiType::iconChoices();
$numberResetPeriods = $numberResetPeriods ?? CmdbNumberResetPeriod::cases();
$numberCounterScopes = $numberCounterScopes ?? CmdbNumberCounterScope::cases();
$numberingMeta = $numberingMeta ?? [
    'ci_last_number'      => 0,
    'ci_next_number'      => 1,
    'ci_period_key'       => 'all',
    'asset_last_number'   => 0,
    'asset_next_number'   => 1,
    'asset_period_key'    => 'all',
    'shared_reset_period' => 'never',
    'shared_last_number'  => 0,
    'shared_next_number'  => 1,
    'shared_period_key'   => 'all',
    'shared_types'        => [],
];
$initialFields = $template->fields;
$initialSchemaJson = (string) json_encode($template->toSchemaArray(), JSON_UNESCAPED_UNICODE);
$numberingMetaJson = (string) json_encode([
    'ci_type'             => $ciType->value,
    'ci_last_number'      => (int) ($numberingMeta['ci_last_number'] ?? 0),
    'ci_next_number'      => (int) ($numberingMeta['ci_next_number'] ?? 1),
    'asset_reset_period'  => $template->assetTagResetPeriod->value,
    'asset_last_number'   => (int) ($numberingMeta['asset_last_number'] ?? 0),
    'asset_next_number'   => (int) ($numberingMeta['asset_next_number'] ?? 1),
    'shared_reset_period' => (string) ($numberingMeta['shared_reset_period'] ?? 'never'),
    'shared_last_number'  => (int) ($numberingMeta['shared_last_number'] ?? 0),
    'shared_next_number'  => (int) ($numberingMeta['shared_next_number'] ?? 1),
    'shared_types'        => $numberingMeta['shared_types'] ?? [],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

$isSharedAssetScope = $template->assetTagCounterScope === CmdbNumberCounterScope::SHARED;
$assetDisplayedLast = $isSharedAssetScope
    ? (int) ($numberingMeta['shared_last_number'] ?? 0)
    : (int) ($numberingMeta['asset_last_number'] ?? 0);
$assetDisplayedNext = $isSharedAssetScope
    ? (int) ($numberingMeta['shared_next_number'] ?? 1)
    : (int) ($numberingMeta['asset_next_number'] ?? 1);
$sharedTypeLabels = array_map(
    static fn(array $item): string => (string) ($item['label'] ?? ''),
    is_array($numberingMeta['shared_types'] ?? null) ? $numberingMeta['shared_types'] : [],
);
$currentLabelValue = $isCreate ? '' : $template->displayLabel();
$currentIconKey = $isCreate ? CustomCiType::DEFAULT_ICON : $template->iconKey();
?>
<div id="cmdb-type-template-root" data-admin-integrations="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <a href="/admin/cmdb/templates" class="btn btn-outline btn-sm">
                <?= svg_icon('arrow-left') ?> <?= _e('admin_templates.common.back_to_overview') ?>
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <div class="adm-int-heading-icon">
                <h3><?= $isCreate ? _e('admin_templates.cmdb_templates.form.heading_create') : _e('admin_templates.cmdb_templates.form.heading_configure') ?></h3>
                <?php if (!$isCreate): ?>
                    <code class="adm-int-code-chip text-mono"><?= e($ciType->value) ?></code>
                    <?php if ($isSystemType): ?>
                        <span class="badge badge-neutral"><?= _e('admin_templates.cmdb_templates.index.badge_system_type') ?></span>
                    <?php else: ?>
                        <span class="badge badge-info"><?= _e('admin_templates.cmdb_templates.index.badge_custom_type') ?></span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" data-add-field-item="true">
                <?= svg_icon('plus') ?> <?= _e('admin_templates.cmdb_templates.form.btn_add_field') ?>
            </button>
        </div>

        <div class="card-body">
            <form method="post"
                  action="<?= $isCreate ? '/admin/cmdb/templates' : '/admin/cmdb/templates/' . e($ciType->value) ?>"
                  id="cmdb-type-template-form"
                  data-cmdb-type-template-form="true"
                  data-cmdb-is-create="<?= $isCreate ? '1' : '0' ?>"
                  data-cmdb-is-system="<?= $isSystemType ? '1' : '0' ?>"
                  data-cmdb-numbering-editor="true"
                  data-numbering-meta="<?= e($numberingMetaJson) ?>"
                  class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">
                <input type="hidden" name="form_schema_json" id="form_schema_json" value="<?= e($initialSchemaJson) ?>">
                <input type="hidden" name="numbering_section_present" value="1">

                <div class="form-group mb-none">
                    <label class="radio-inline-label">
                        <input type="checkbox"
                               id="supports_personal_assignment"
                               name="supports_personal_assignment"
                               value="1"
                               <?= $template->supportsPersonalAssignment ? 'checked' : '' ?>>
                        <span><?= _e('admin_templates.cmdb_templates.form.field_supports_personal_assignment') ?></span>
                    </label>
                    <small class="form-hint text-muted"><?= _e('admin_templates.cmdb_templates.form.field_supports_personal_assignment_hint') ?></small>
                </div>

                <?php $tplServiceCenters = $serviceCenters ?? []; ?>
                <fieldset class="schema-fieldset mb-none">
                    <legend><?= _e('admin_templates.cmdb_templates.form.incident_routing_legend') ?></legend>
                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="default_first_level_service_center_id"><?= _e('admin_templates.cmdb_templates.form.field_default_1st_sc') ?></label>
                            <select id="default_first_level_service_center_id" name="default_first_level_service_center_id" class="form-control">
                                <option value=""><?= _e('admin_templates.cmdb_templates.form.field_default_sc_none') ?></option>
                                <?php foreach ($tplServiceCenters as $scOpt): ?>
                                    <option value="<?= (int) $scOpt->id ?>" <?= $template->defaultFirstLevelServiceCenterId === $scOpt->id ? 'selected' : '' ?>>
                                        <?= e($scOpt->name) ?> (<?= e($scOpt->supportLevel->shortLabel()) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-none">
                            <label for="default_second_level_service_center_id"><?= _e('admin_templates.cmdb_templates.form.field_default_2nd_sc') ?></label>
                            <select id="default_second_level_service_center_id" name="default_second_level_service_center_id" class="form-control">
                                <option value=""><?= _e('admin_templates.cmdb_templates.form.field_default_sc_none') ?></option>
                                <?php foreach ($tplServiceCenters as $scOpt): ?>
                                    <option value="<?= (int) $scOpt->id ?>" <?= $template->defaultSecondLevelServiceCenterId === $scOpt->id ? 'selected' : '' ?>>
                                        <?= e($scOpt->name) ?> (<?= e($scOpt->supportLevel->shortLabel()) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group mt-md mb-none">
                        <label class="radio-inline-label">
                            <input type="checkbox"
                                   id="incident_intake_visible"
                                   name="incident_intake_visible"
                                   value="1"
                                   <?= $template->incidentIntakeVisible ? 'checked' : '' ?>>
                            <span><?= _e('admin_templates.cmdb_templates.form.field_incident_intake_visible') ?></span>
                        </label>
                        <small class="form-hint text-muted"><?= _e('admin_templates.cmdb_templates.form.field_incident_intake_visible_hint') ?></small>
                    </div>
                </fieldset>

                <?php if ($isCreate || !$isSystemType): ?>
                    <div class="adm-cmdb-type-picker">
                        <div class="grid-two-col">
                            <div class="form-group mb-none">
                                <label for="ci_type_label"><?= _e('admin_templates.cmdb_templates.form.field_device_type_label') ?></label>
                                <input type="text"
                                       id="ci_type_label"
                                       name="label"
                                       class="form-control"
                                       required
                                       maxlength="100"
                                       placeholder="<?= _e('admin_templates.cmdb_templates.form.field_device_type_label_ph') ?>"
                                       value="<?= e($currentLabelValue) ?>">
                            </div>

                            <div class="form-group mb-none">
                                <label for="ci_type_key"><?= _e('admin_templates.cmdb_templates.form.field_device_type_key') ?></label>
                                <?php if ($isCreate): ?>
                                    <input type="text"
                                           id="ci_type_key"
                                           name="ci_type"
                                           class="form-control text-mono"
                                           required
                                           maxlength="40"
                                           pattern="^[a-z][a-z0-9_-]{1,39}$"
                                           title="<?= _e('admin_templates.cmdb_templates.form.field_device_type_key_title') ?>"
                                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_device_type_key_ph') ?>"
                                           value="">
                                    <small class="form-hint text-muted"><?= _e('admin_templates.cmdb_templates.form.field_device_type_key_hint') ?></small>
                                <?php else: ?>
                                    <input type="hidden" name="ci_type" value="<?= e($ciType->value) ?>">
                                    <input type="text"
                                           id="ci_type_key"
                                           class="form-control text-mono cmdb-input-locked"
                                           value="<?= e($ciType->value) ?>"
                                           readonly>
                                    <small class="form-hint text-muted"><?= _e('admin_templates.cmdb_templates.form.field_device_type_key_immutable') ?></small>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="form-group mb-none adm-cmdb-icon-field">
                            <label for="ci_type_icon"><?= _e('admin_templates.cmdb_templates.form.field_device_type_icon') ?></label>
                            <div class="adm-cmdb-icon-row">
                                <span class="adm-cmdb-icon-preview" data-cmdb-icon-preview="true">
                                    <?= svg_icon($currentIconKey) ?>
                                </span>
                                <select id="ci_type_icon" name="icon" class="form-control adm-cmdb-type-select" data-no-search="true">
                                    <?php foreach ($iconChoices as $choice): ?>
                                        <option value="<?= e($choice['key']) ?>" <?= $currentIconKey === $choice['key'] ? 'selected' : '' ?>>
                                            <?= e($choice['label']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="is-hidden" data-cmdb-icon-bank="true" aria-hidden="true">
                                <?php foreach ($iconChoices as $choice): ?>
                                    <span data-icon-key="<?= e($choice['key']) ?>"><?= svg_icon($choice['key']) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="ci_type" value="<?= e($ciType->value) ?>">
                <?php endif; ?>

                <div class="adm-cmdb-numbering-section">
                    <div class="adm-cmdb-numbering-head">
                        <h4><?= svg_icon('tag') ?> <?= _e('admin_templates.cmdb_templates.numbering.heading') ?></h4>
                        <div class="adm-cmdb-placeholder-legend">
                            <span class="text-muted"><?= _e('admin_templates.cmdb_templates.numbering.placeholders_label') ?></span>
                            <code class="adm-int-code-chip text-mono">{JJ}</code>
                            <code class="adm-int-code-chip text-mono">{JJJJ}</code>
                            <code class="adm-int-code-chip text-mono">{MM}</code>
                            <code class="adm-int-code-chip text-mono">{TT}</code>
                            <code class="adm-int-code-chip text-mono">####</code>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="adm-cmdb-numbering-panel">
                            <div class="adm-cmdb-field-head">
                                <strong><?= _e('admin_templates.cmdb_templates.numbering.ci_panel_title') ?></strong>
                                <span class="badge badge-info text-mono"><?= _e('admin_templates.cmdb_templates.numbering.max_chars_badge', ['max' => 32]) ?></span>
                            </div>

                            <div class="form-group mb-none">
                                <label for="ci_number_pattern"><?= _e('admin_templates.cmdb_templates.numbering.pattern_label') ?></label>
                                <input type="text"
                                       id="ci_number_pattern"
                                       name="ci_number_pattern"
                                       class="form-control form-control-sm text-mono"
                                       maxlength="80"
                                       placeholder="<?= _e('admin_templates.cmdb_templates.numbering.ci_pattern_ph') ?>"
                                       value="<?= e($template->ciNumberPattern ?? '') ?>">
                                <div class="adm-cmdb-preview-row">
                                    <span class="text-muted"><?= _e('admin_templates.cmdb_templates.numbering.preview_label') ?></span>
                                    <code class="adm-int-code-chip text-mono" data-preview-output="ci_number">–</code>
                                    <small class="text-danger is-hidden" data-preview-error="ci_number"></small>
                                </div>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-none">
                                    <label for="ci_number_reset_period"><?= _e('admin_templates.cmdb_templates.numbering.reset_period_label') ?></label>
                                    <select id="ci_number_reset_period" name="ci_number_reset_period" class="form-control form-control-sm" data-no-search="true">
                                        <?php foreach ($numberResetPeriods as $rp): ?>
                                            <option value="<?= e($rp->value) ?>" <?= $template->ciNumberResetPeriod === $rp ? 'selected' : '' ?>>
                                                <?= e($rp->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group mb-none">
                                    <label for="ci_number_next_counter"><?= _e('admin_templates.cmdb_templates.numbering.next_counter_label') ?></label>
                                    <input type="number"
                                           id="ci_number_next_counter"
                                           name="ci_number_next_counter"
                                           class="form-control form-control-sm text-mono"
                                           min="1"
                                           step="1"
                                           value="<?= (int) ($numberingMeta['ci_next_number'] ?? 1) ?>">
                                    <small class="form-hint text-muted" data-counter-status="ci_number">
                                        <?= _e('admin_templates.cmdb_templates.numbering.current_counter_hint', [
                                            'last' => (int) ($numberingMeta['ci_last_number'] ?? 0),
                                        ]) ?>
                                    </small>
                                </div>
                            </div>

                            <div>
                                <label class="radio-inline-label">
                                    <input type="checkbox"
                                           id="ci_number_allow_manual"
                                           name="ci_number_allow_manual"
                                           value="1"
                                           <?= $template->ciNumberAllowManual ? 'checked' : '' ?>>
                                    <span><?= _e('admin_templates.cmdb_templates.numbering.allow_manual_label') ?></span>
                                </label>
                            </div>
                        </div>

                        <div class="adm-cmdb-numbering-panel">
                            <div class="adm-cmdb-field-head">
                                <strong><?= _e('admin_templates.cmdb_templates.numbering.asset_panel_title') ?></strong>
                                <span class="badge badge-neutral text-mono"><?= _e('admin_templates.cmdb_templates.numbering.max_chars_badge', ['max' => 60]) ?></span>
                            </div>

                            <div class="form-group mb-none">
                                <label for="asset_tag_pattern"><?= _e('admin_templates.cmdb_templates.numbering.pattern_label') ?></label>
                                <input type="text"
                                       id="asset_tag_pattern"
                                       name="asset_tag_pattern"
                                       class="form-control form-control-sm text-mono"
                                       maxlength="80"
                                       placeholder="<?= _e('admin_templates.cmdb_templates.numbering.asset_pattern_ph') ?>"
                                       value="<?= e($template->assetTagPattern ?? '') ?>">
                                <div class="adm-cmdb-preview-row">
                                    <span class="text-muted"><?= _e('admin_templates.cmdb_templates.numbering.preview_label') ?></span>
                                    <code class="adm-int-code-chip text-mono" data-preview-output="asset_tag">–</code>
                                    <small class="text-danger is-hidden" data-preview-error="asset_tag"></small>
                                </div>
                            </div>

                            <div class="form-group mb-none">
                                <label for="asset_tag_counter_scope"><?= _e('admin_templates.cmdb_templates.numbering.counter_scope_label') ?></label>
                                <select id="asset_tag_counter_scope" name="asset_tag_counter_scope" class="form-control form-control-sm" data-no-search="true">
                                    <?php foreach ($numberCounterScopes as $scope): ?>
                                        <option value="<?= e($scope->value) ?>" <?= $template->assetTagCounterScope === $scope ? 'selected' : '' ?>>
                                            <?= e($scope->label()) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="adm-cmdb-shared-notice<?= $isSharedAssetScope ? '' : ' is-hidden' ?>" data-shared-scope-notice="true">
                                <small class="text-muted">
                                    <?= !empty($sharedTypeLabels)
                                        ? _e('admin_templates.cmdb_templates.numbering.shared_scope_hint_types', ['types' => implode(', ', $sharedTypeLabels)])
                                        : _e('admin_templates.cmdb_templates.numbering.shared_scope_hint_first') ?>
                                </small>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-none">
                                    <label for="asset_tag_reset_period"><?= _e('admin_templates.cmdb_templates.numbering.reset_period_label') ?></label>
                                    <select id="asset_tag_reset_period" name="asset_tag_reset_period" class="form-control form-control-sm" data-no-search="true">
                                        <?php foreach ($numberResetPeriods as $rp): ?>
                                            <option value="<?= e($rp->value) ?>" <?= $template->assetTagResetPeriod === $rp ? 'selected' : '' ?>>
                                                <?= e($rp->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group mb-none">
                                    <label for="asset_tag_next_counter"><?= _e('admin_templates.cmdb_templates.numbering.next_counter_label') ?></label>
                                    <input type="number"
                                           id="asset_tag_next_counter"
                                           name="asset_tag_next_counter"
                                           class="form-control form-control-sm text-mono"
                                           min="1"
                                           step="1"
                                           value="<?= $assetDisplayedNext ?>">
                                    <small class="form-hint text-muted" data-counter-status="asset_tag">
                                        <?= _e('admin_templates.cmdb_templates.numbering.current_counter_hint', [
                                            'last' => $assetDisplayedLast,
                                        ]) ?>
                                    </small>
                                </div>
                            </div>

                            <div class="adm-cmdb-numbering-checks">
                                <label class="radio-inline-label">
                                    <input type="checkbox"
                                           id="asset_tag_allow_manual"
                                           name="asset_tag_allow_manual"
                                           value="1"
                                           <?= $template->assetTagAllowManual ? 'checked' : '' ?>>
                                    <span><?= _e('admin_templates.cmdb_templates.numbering.allow_manual_label') ?></span>
                                </label>
                                <label class="radio-inline-label">
                                    <input type="checkbox"
                                           id="asset_tag_auto_channels"
                                           name="asset_tag_auto_channels"
                                           value="1"
                                           <?= $template->assetTagAutoChannels ? 'checked' : '' ?>>
                                    <span><?= _e('admin_templates.cmdb_templates.numbering.auto_channels_label') ?></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="fields-container" class="adm-cmdb-fields-stack">
                    <?php foreach ($initialFields as $idx => $field): ?>
                        <div class="adm-cmdb-field-item">
                            <div class="adm-cmdb-field-head">
                                <span class="badge badge-info text-mono field-index-badge"><?= _e('admin_templates.cmdb_templates.form.field_badge_numbered', ['number' => $idx + 1]) ?></span>
                                <div class="action-group">
                                    <button type="button" class="btn btn-ghost btn-sm btn-move-up" data-field-move="-1" title="<?= _e('admin_templates.cmdb_templates.form.move_up_title') ?>">
                                        <?= svg_icon('arrow-up') ?>
                                    </button>
                                    <button type="button" class="btn btn-ghost btn-sm btn-move-down" data-field-move="1" title="<?= _e('admin_templates.cmdb_templates.form.move_down_title') ?>">
                                        <?= svg_icon('arrow-down') ?>
                                    </button>
                                    <button type="button" class="btn btn-ghost btn-sm text-danger btn-remove-field" data-field-remove="true" title="<?= _e('admin_templates.cmdb_templates.form.remove_field_title') ?>">
                                        <?= svg_icon('trash') ?>
                                    </button>
                                </div>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-none">
                                    <label><?= _e('admin_templates.cmdb_templates.form.field_key_label') ?></label>
                                    <input type="text"
                                           class="form-control form-control-sm field-key text-mono"
                                           required
                                           pattern="^[a-zA-Z0-9_-]+$"
                                           title="<?= _e('admin_templates.cmdb_templates.form.field_key_title') ?>"
                                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_key_ph') ?>"
                                           value="<?= e($field->key) ?>">
                                    <small class="form-hint text-muted"><?= _e('admin_templates.cmdb_templates.form.field_key_hint') ?></small>
                                </div>
                                <div class="form-group mb-none">
                                    <label><?= _e('admin_templates.cmdb_templates.form.field_label_label') ?></label>
                                    <input type="text"
                                           class="form-control form-control-sm field-label"
                                           required
                                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_label_ph') ?>"
                                           value="<?= e($field->label) ?>">
                                </div>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-none">
                                    <label><?= _e('admin_templates.cmdb_templates.form.field_type_label') ?></label>
                                    <select class="form-control form-control-sm field-type" data-no-search="true">
                                        <?php foreach ($customFieldTypes as $cft): ?>
                                            <option value="<?= e($cft->value) ?>" <?= $field->type === $cft ? 'selected' : '' ?>>
                                                <?= e($cft->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group mb-none">
                                    <label><?= _e('admin_templates.cmdb_templates.form.field_placeholder_label') ?></label>
                                    <input type="text"
                                           class="form-control form-control-sm field-placeholder"
                                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_placeholder_ph') ?>"
                                           value="<?= e($field->placeholder ?? '') ?>">
                                </div>
                            </div>

                            <div class="form-group mb-none field-options-group adm-cmdb-options-box<?= $field->type->value === 'select' ? '' : ' is-hidden' ?>">
                                <label><?= _e('admin_templates.cmdb_templates.form.field_options_label') ?></label>
                                <input type="text"
                                       class="form-control form-control-sm field-options"
                                       placeholder="<?= _e('admin_templates.cmdb_templates.form.field_options_ph') ?>"
                                       value="<?= e(implode(', ', $field->options)) ?>">
                            </div>

                            <div>
                                <label class="radio-inline-label">
                                    <input type="checkbox" class="field-required" value="1" <?= $field->required ? 'checked' : '' ?>>
                                    <span><?= _e('admin_templates.common.required_field') ?></span>
                                </label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="no-fields-notice" class="adm-cmdb-empty-fields<?= count($initialFields) > 0 ? ' is-hidden' : '' ?>">
                    <p class="text-muted"><?= _e('admin_templates.cmdb_templates.form.empty_fields') ?></p>
                    <button type="button" class="btn btn-secondary btn-sm" data-add-field-item="true">
                        <?= svg_icon('plus') ?> <?= _e('admin_templates.cmdb_templates.form.btn_add_first_field') ?>
                    </button>
                </div>

                <div class="form-actions-end adm-int-form-footer">
                    <a href="/admin/cmdb/templates" class="btn btn-secondary"><?= _e('admin_templates.common.cancel') ?></a>
                    <button type="submit" class="btn btn-primary"><?= $isCreate ? _e('admin_templates.cmdb_templates.form.btn_create') : _e('admin_templates.cmdb_templates.form.btn_save') ?></button>
                </div>
            </form>
        </div>
    </div>

    <template id="field-item-template">
        <div class="adm-cmdb-field-item">
            <div class="adm-cmdb-field-head">
                <span class="badge badge-info text-mono field-index-badge"><?= _e('admin_templates.cmdb_templates.form.field_badge_prefix') ?></span>
                <div class="action-group">
                    <button type="button" class="btn btn-ghost btn-sm btn-move-up" data-field-move="-1" title="<?= _e('admin_templates.cmdb_templates.form.move_up_title') ?>">
                        <?= svg_icon('arrow-up') ?>
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm btn-move-down" data-field-move="1" title="<?= _e('admin_templates.cmdb_templates.form.move_down_title') ?>">
                        <?= svg_icon('arrow-down') ?>
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm text-danger btn-remove-field" data-field-remove="true" title="<?= _e('admin_templates.cmdb_templates.form.remove_field_title') ?>">
                        <?= svg_icon('trash') ?>
                    </button>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.cmdb_templates.form.field_key_label') ?></label>
                    <input type="text"
                           class="form-control form-control-sm field-key text-mono"
                           required
                           pattern="^[a-zA-Z0-9_-]+$"
                           title="<?= _e('admin_templates.cmdb_templates.form.field_key_title') ?>"
                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_key_ph') ?>">
                    <small class="form-hint text-muted"><?= _e('admin_templates.cmdb_templates.form.field_key_hint') ?></small>
                </div>
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.cmdb_templates.form.field_label_label') ?></label>
                    <input type="text"
                           class="form-control form-control-sm field-label"
                           required
                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_label_ph') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.cmdb_templates.form.field_type_label') ?></label>
                    <select class="form-control form-control-sm field-type" data-no-search="true">
                        <?php foreach ($customFieldTypes as $cft): ?>
                            <option value="<?= e($cft->value) ?>"><?= e($cft->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.cmdb_templates.form.field_placeholder_label') ?></label>
                    <input type="text"
                           class="form-control form-control-sm field-placeholder"
                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_placeholder_ph') ?>">
                </div>
            </div>

            <div class="form-group mb-none field-options-group adm-cmdb-options-box is-hidden">
                <label><?= _e('admin_templates.cmdb_templates.form.field_options_label') ?></label>
                <input type="text"
                       class="form-control form-control-sm field-options"
                       placeholder="<?= _e('admin_templates.cmdb_templates.form.field_options_ph') ?>">
            </div>

            <div>
                <label class="radio-inline-label">
                    <input type="checkbox" class="field-required" value="1">
                    <span><?= _e('admin_templates.common.required_field') ?></span>
                </label>
            </div>
        </div>
    </template>
</div>
