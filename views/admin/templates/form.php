<?php
declare(strict_types=1);

use App\Core\Session;
use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CustomFieldType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Models\ChangeDeploymentType;
use App\Models\ServiceCatalogItem;
use App\Models\ServiceCenter;

/**
 * @var bool $isEdit
 * @var ServiceCatalogItem|null $item
 * @var TicketType $defaultType
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var list<string> $categories
 * @var list<\App\Models\TicketCategory>|null $structuredCategories
 * @var list<CustomFieldType> $customFieldTypes
 * @var list<ChangeDeploymentType> $deploymentTypes
 * @var list<ServiceCenter> $serviceCenters
 * @var list<ServiceCatalogItem>|null $allTemplates
 * @var list<\App\Models\OrgPosition>|null $allPositions
 * @var list<\App\Models\CustomGroup>|null $allCustomGroups
 * @var list<\App\Models\LdapGroupMapping>|null $allLdapGroups
 * @var list<\App\Models\User>|null $allUsers
 */
$deploymentTypes = $deploymentTypes ?? [];
$serviceCenters = $serviceCenters ?? [];
$allTemplates = $allTemplates ?? [];
$allPositions = $allPositions ?? [];
$allCustomGroups = $allCustomGroups ?? [];
$allLdapGroups = $allLdapGroups ?? [];
$allUsers = $allUsers ?? [];
$structuredCategories = $structuredCategories ?? [];

$csrfToken = Session::getCsrfToken();
$currentType = $item?->templateType ?? $defaultType;
$currentImpact = $item?->defaultImpact ?? Impact::LOW;
$currentUrgency = $item?->defaultUrgency ?? Urgency::MEDIUM;
$initialPriority = Priority::fromImpactAndUrgency($currentImpact, $currentUrgency);
$initialPriorityClass = match ($initialPriority) {
    Priority::P1_CRITICAL => 'badge-priority-p1',
    Priority::P2_HIGH     => 'badge-priority-p2',
    Priority::P3_MEDIUM   => 'badge-priority-p3',
    Priority::P4_LOW      => 'badge-priority-p4',
};

$actionUrl = ($isEdit && $item !== null) ? '/admin/templates/' . (int) $item->id : '/admin/templates';
$initialSchemaJson = (string) json_encode($item?->formSchema ?? [], JSON_UNESCAPED_UNICODE);
$initialWorkflowJson = (string) json_encode($item?->workflowDefinition ?? null, JSON_UNESCAPED_UNICODE);
$initialSubtasksJson = (string) json_encode($item?->subtaskTemplates ?? [], JSON_UNESCAPED_UNICODE);
?>
<div class="card">
    <div class="card-header flex-between flex-end">
        <a href="/admin/templates" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('admin_templates.common.back') ?>
        </a>
    </div>

    <div class="card-body">
        <form method="post"
              action="<?= e($actionUrl) ?>"
              id="template-form"
              data-admin-template-form
              data-is-edit="<?= $isEdit ? '1' : '0' ?>"
              data-initial-schema="<?= e($initialSchemaJson) ?>"
              data-initial-workflow="<?= e($initialWorkflowJson) ?>"
              data-initial-subtasks="<?= e($initialSubtasksJson) ?>"
              class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="form_schema_json" id="form_schema_json" value="<?= e($initialSchemaJson) ?>">
            <input type="hidden" name="workflow_definition_json" id="workflow_definition_json" value="<?= e($initialWorkflowJson) ?>">
            <input type="hidden" name="subtask_templates_json" id="subtask_templates_json" value="<?= e($initialSubtasksJson) ?>">

            <fieldset class="schema-fieldset">
                <legend><?= _e('admin_templates.templates.form.legend_type') ?></legend>
                <div class="adm-tpl-radio-group">
                    <label class="radio-inline-label text-bold">
                        <input type="radio" name="template_type" value="service_request" id="type_request"
                               <?= $currentType === TicketType::SERVICE_REQUEST ? 'checked' : '' ?>>
                        <span><?= _e('admin_templates.templates.index.type_request') ?></span>
                    </label>
                    <label class="radio-inline-label text-bold">
                        <input type="radio" name="template_type" value="incident" id="type_incident"
                               <?= $currentType === TicketType::INCIDENT ? 'checked' : '' ?>>
                        <span><?= _e('admin_templates.templates.index.type_incident') ?></span>
                    </label>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset">
                <legend><?= _e('admin_templates.templates.form.legend_master_data') ?></legend>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="name"><?= _e('admin_templates.templates.form.field_name') ?></label>
                        <input type="text" id="name" name="name" class="form-control" required minlength="3" maxlength="150"
                               value="<?= e((string) ($item?->name ?? '')) ?>"
                               placeholder="<?= _e('admin_templates.templates.form.field_name_ph') ?>">
                    </div>

                    <div class="form-group">
                        <label for="slug"><?= _e('admin_templates.templates.form.field_slug') ?></label>
                        <input type="text" id="slug" name="slug" class="form-control text-mono" required maxlength="100"
                               value="<?= e((string) ($item?->slug ?? '')) ?>"
                               placeholder="<?= _e('admin_templates.templates.form.field_slug_ph') ?>"
                               pattern="^[a-z0-9]+(?:-[a-z0-9]+)*$"
                               title="<?= _e('admin_templates.templates.form.field_slug_title') ?>">
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group" id="section-template-category">
                        <label for="category"><?= _e('admin_templates.templates.form.field_category') ?></label>
                        <?php if ($structuredCategories !== []): ?>
                            <select id="category" name="category" class="form-control" data-no-search="true" <?= $currentType === TicketType::INCIDENT ? '' : 'required' ?>>
                                <option value=""><?= _e('admin_templates.templates.form.field_category_select') ?></option>
                                <?php
                                $foundCurrent = false;
                                foreach ($structuredCategories as $scat):
                                    $isSelected = ($item?->category === $scat->name);
                                    if ($isSelected) {
                                        $foundCurrent = true;
                                    }
                                ?>
                                    <option value="<?= e((string) $scat->name) ?>"
                                            data-global="<?= $scat->isGlobal ? '1' : '0' ?>"
                                            data-centers="<?= e(implode(',', array_map('strval', $scat->serviceCenterIds))) ?>"
                                            <?= $isSelected ? 'selected' : '' ?>>
                                        <?= $scat->isGlobal
                                            ? _e('admin_templates.templates.form.category_global_suffix', ['name' => (string) $scat->name])
                                            : e((string) $scat->name) ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php if ($item !== null && $item->category !== '' && !$foundCurrent): ?>
                                    <option value="<?= e((string) $item->category) ?>" selected data-global="1">
                                        <?= _e('admin_templates.templates.form.category_legacy_suffix', ['name' => (string) $item->category]) ?>
                                    </option>
                                <?php endif; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" id="category" name="category" class="form-control" <?= $currentType === TicketType::INCIDENT ? '' : 'required' ?> maxlength="100"
                                   value="<?= e((string) ($item?->category ?? '')) ?>"
                                   list="category-suggestions"
                                   placeholder="<?= _e('admin_templates.templates.form.field_category_ph') ?>">
                            <datalist id="category-suggestions">
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e((string) $cat) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="sort_order"><?= _e('admin_templates.common.sort_order') ?></label>
                        <input type="number" id="sort_order" name="sort_order" class="form-control" min="0" max="99999"
                               value="<?= (int) ($item?->sortOrder ?? 100) ?>">
                    </div>
                </div>

                <?php $intakeAreasList = $intakeAreas ?? []; ?>
                <div id="section-incident-intake-area" class="form-group<?= $currentType === TicketType::INCIDENT ? '' : ' is-hidden' ?>">
                    <label for="intake_area_id"><?= _e('admin_templates.templates.form.field_intake_area') ?></label>
                    <select id="intake_area_id" name="intake_area_id" class="form-control">
                        <option value=""><?= _e('admin_templates.templates.form.field_intake_area_none') ?></option>
                        <?php foreach ($intakeAreasList as $iaOpt): ?>
                            <option value="<?= (int) $iaOpt->id ?>" <?= $item?->intakeAreaId === $iaOpt->id ? 'selected' : '' ?>>
                                <?= e($iaOpt->name) ?><?= !$iaOpt->isActive ? ' (' . _e('admin.common.inactive') . ')' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="form-hint text-muted"><?= _e('admin_templates.templates.form.field_intake_area_hint') ?></small>
                </div>

                <div class="form-group">
                    <label for="description"><?= _e('admin_templates.templates.form.field_description') ?></label>
                    <textarea id="description" name="description" rows="2" class="form-control" required
                              placeholder="<?= _e('admin_templates.templates.form.field_description_ph') ?>"><?= e((string) ($item?->description ?? '')) ?></textarea>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="default_service_center_id"><?= _e('admin_templates.templates.form.field_service_center') ?></label>
                        <select id="default_service_center_id" name="default_service_center_id" class="form-control">
                            <option value=""><?= _e('admin_templates.templates.form.field_service_center_none') ?></option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($item?->defaultServiceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e((string) $sc->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="keywords"><?= _e('admin_templates.templates.form.field_keywords') ?></label>
                        <input type="text" id="keywords" name="keywords" class="form-control" maxlength="500"
                               value="<?= e((string) ($item?->keywords ?? '')) ?>"
                               placeholder="<?= _e('admin_templates.templates.form.field_keywords_ph') ?>">
                    </div>
                </div>

                <div class="adm-tpl-options-stack">
                    <label class="adm-tpl-check-card">
                        <input type="checkbox" name="is_public" value="1" <?= ($item?->isPublic ?? true) ? 'checked' : '' ?>>
                        <span class="adm-tpl-check-body">
                            <strong><?= _e('admin_templates.templates.form.opt_public_title') ?></strong>
                            <span class="adm-tpl-check-hint"><?= _e('admin_templates.templates.form.opt_public_hint') ?></span>
                        </span>
                    </label>

                    <div id="section-approval" class="<?= $currentType === TicketType::INCIDENT ? 'is-hidden' : '' ?>">
                        <label class="adm-tpl-check-card">
                            <input type="checkbox" name="requires_approval" id="requires_approval" value="1" <?= ($item?->requiresApproval ?? false) ? 'checked' : '' ?>>
                            <span class="adm-tpl-check-body">
                                <strong><?= _e('admin_templates.templates.form.opt_approval_title') ?></strong>
                                <span class="adm-tpl-check-hint"><?= _e('admin_templates.templates.form.opt_approval_hint') ?></span>
                            </span>
                        </label>
                    </div>

                    <label class="adm-tpl-check-card">
                        <input type="checkbox" name="is_csat_enabled" value="1" <?= ($item?->isCsatEnabled ?? false) ? 'checked' : '' ?>>
                        <span class="adm-tpl-check-body">
                            <strong><?= _e('admin_templates.templates.form.opt_csat_title') ?></strong>
                            <span class="adm-tpl-check-hint"><?= _e('admin_templates.templates.form.opt_csat_hint') ?></span>
                        </span>
                    </label>

                    <label class="adm-tpl-check-card">
                        <input type="hidden" name="is_sla_enabled_present" value="1">
                        <input type="checkbox" name="is_sla_enabled" value="1" <?= ($item?->isSlaEnabled ?? true) ? 'checked' : '' ?>>
                        <span class="adm-tpl-check-body">
                            <strong><?= _e('admin_templates.templates.form.opt_sla_title') ?></strong>
                            <span class="adm-tpl-check-hint"><?= _e('admin_templates.templates.form.opt_sla_hint') ?></span>
                        </span>
                    </label>

                    <label class="adm-tpl-check-card">
                        <input type="hidden" name="allow_co_requesters_present" value="1">
                        <input type="checkbox" name="allow_co_requesters" value="1" <?= ($item?->allowCoRequesters ?? true) ? 'checked' : '' ?>>
                        <span class="adm-tpl-check-body">
                            <strong><?= _e('admin_templates.templates.form.opt_allow_co_requesters_title') ?></strong>
                            <span class="adm-tpl-check-hint"><?= _e('admin_templates.templates.form.opt_allow_co_requesters_hint') ?></span>
                        </span>
                    </label>

                    <label class="adm-tpl-check-card">
                        <input type="hidden" name="allow_on_behalf_of_present" value="1">
                        <input type="checkbox" name="allow_on_behalf_of" value="1" <?= ($item?->allowOnBehalfOf ?? true) ? 'checked' : '' ?>>
                        <span class="adm-tpl-check-body">
                            <strong><?= _e('admin_templates.templates.form.opt_allow_on_behalf_title') ?></strong>
                            <span class="adm-tpl-check-hint"><?= _e('admin_templates.templates.form.opt_allow_on_behalf_hint') ?></span>
                        </span>
                    </label>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset" id="section-incident-texts">
                <legend><?= _e('admin_templates.templates.form.legend_default_texts') ?></legend>
                <div class="form-group">
                    <label for="default_title_prefix"><?= _e('admin_templates.templates.form.field_title_prefix') ?></label>
                    <input type="text" id="default_title_prefix" name="default_title_prefix" class="form-control" maxlength="150"
                           value="<?= e((string) ($item?->defaultTitlePrefix ?? '')) ?>"
                           placeholder="<?= _e('admin_templates.templates.form.field_title_prefix_ph') ?>">
                </div>

                <div class="form-group">
                    <label for="default_description_template"><?= _e('admin_templates.templates.form.field_description_template') ?></label>
                    <textarea id="default_description_template" name="default_description_template" rows="5" class="form-control"
                              placeholder="<?= _e('admin_templates.templates.form.field_description_template_ph') ?>"><?= e((string) ($item?->defaultDescriptionTemplate ?? '')) ?></textarea>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset is-hidden" id="section-change-defaults">
                <legend><?= _e('admin_templates.templates.form.legend_change_defaults') ?></legend>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="default_change_category"><?= _e('admin_templates.templates.form.field_change_category') ?></label>
                        <select id="default_change_category" name="default_change_category" class="form-control">
                            <option value=""><?= _e('admin_templates.templates.form.option_freely_selectable') ?></option>
                            <?php foreach (ChangeCategory::cases() as $cc): ?>
                                <option value="<?= e($cc->value) ?>" <?= ($item?->defaultChangeCategory === $cc) ? 'selected' : '' ?>>
                                    <?= e($cc->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="default_risk_level"><?= _e('admin_templates.templates.form.field_risk_level') ?></label>
                        <select id="default_risk_level" name="default_risk_level" class="form-control">
                            <option value=""><?= _e('admin_templates.templates.form.option_freely_selectable') ?></option>
                            <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                                <option value="<?= e($rl->value) ?>" <?= ($item?->defaultRiskLevel === $rl) ? 'selected' : '' ?>>
                                    <?= e($rl->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="default_target_type"><?= _e('admin_templates.templates.form.field_target_type') ?></label>
                        <select id="default_target_type" name="default_target_type" class="form-control">
                            <option value=""><?= _e('admin_templates.templates.form.option_default_assets') ?></option>
                            <?php foreach (ChangeTargetType::cases() as $tt): ?>
                                <option value="<?= e($tt->value) ?>" <?= ($item?->defaultTargetType === $tt) ? 'selected' : '' ?>>
                                    <?= e($tt->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="default_deployment_type_id"><?= _e('admin_templates.templates.form.field_deployment_type') ?></label>
                        <select id="default_deployment_type_id" name="default_deployment_type_id" class="form-control">
                            <option value=""><?= _e('admin_templates.templates.form.option_none_preselected') ?></option>
                            <?php foreach ($deploymentTypes as $dt): ?>
                                <option value="<?= (int) $dt->id ?>" <?= ($item?->defaultDeploymentTypeId === $dt->id) ? 'selected' : '' ?>>
                                    <?= e((string) $dt->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="default_rollback_template"><?= _e('admin_templates.templates.form.field_rollback_template') ?></label>
                    <textarea id="default_rollback_template" name="default_rollback_template" rows="3" class="form-control"
                              placeholder="<?= _e('admin_templates.templates.form.field_rollback_template_ph') ?>"><?= e((string) ($item?->defaultRollbackTemplate ?? '')) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="default_test_plan_template"><?= _e('admin_templates.templates.form.field_test_plan_template') ?></label>
                    <textarea id="default_test_plan_template" name="default_test_plan_template" rows="3" class="form-control"
                              placeholder="<?= _e('admin_templates.templates.form.field_test_plan_template_ph') ?>"><?= e((string) ($item?->defaultTestPlanTemplate ?? '')) ?></textarea>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset">
                <legend><?= _e('admin_templates.templates.form.legend_priority') ?></legend>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="default_impact"><?= _e('admin_templates.templates.form.field_impact') ?></label>
                        <select id="default_impact" name="default_impact" class="form-control" required>
                            <?php foreach ($impacts as $impact): ?>
                                <option value="<?= e($impact->value) ?>" <?= $impact === $currentImpact ? 'selected' : '' ?>>
                                    <?= e($impact->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="default_urgency"><?= _e('admin_templates.templates.form.field_urgency') ?></label>
                        <select id="default_urgency" name="default_urgency" class="form-control" required>
                            <?php foreach ($urgencies as $urgency): ?>
                                <option value="<?= e($urgency->value) ?>" <?= $urgency === $currentUrgency ? 'selected' : '' ?>>
                                    <?= e($urgency->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="adm-tpl-priority-preview">
                    <span class="text-bold"><?= _e('admin_templates.templates.form.calculated_priority_label') ?></span>
                    <span id="priority-preview-badge" class="badge <?= e($initialPriorityClass) ?>"><?= e($initialPriority->label()) ?></span>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset" id="section-form-builder">
                <legend><?= _e('admin_templates.templates.form.legend_custom_fields') ?></legend>
                <div class="adm-tpl-builder-toolbar-end">
                    <button type="button" class="btn btn-sm btn-secondary" id="btn-add-field">
                        <?= svg_icon('plus') ?> <?= _e('admin_templates.templates.form.btn_add_field') ?>
                    </button>
                </div>

                <div id="fields-container" class="adm-tpl-item-list"></div>

                <div id="no-fields-notice" class="adm-tpl-empty-box is-hidden">
                    <?= _e('admin_templates.templates.form.empty_fields') ?>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset <?= ($currentType === TicketType::INCIDENT || !($item?->requiresApproval ?? false)) ? 'is-hidden' : '' ?>" id="section-workflow-builder">
                <legend><?= _e('admin_templates.templates.form.legend_workflow') ?></legend>
                <div class="adm-tpl-builder-toolbar">
                    <span class="form-hint text-muted"><?= _e('admin_templates.templates.form.workflow_hint') ?></span>
                    <button type="button" class="btn btn-sm btn-secondary" id="btn-add-workflow-step">
                        <?= svg_icon('plus') ?> <?= _e('admin_templates.templates.form.btn_add_step') ?>
                    </button>
                </div>

                <div id="workflow-steps-container" class="adm-tpl-item-list"></div>

                <div id="no-steps-notice" class="adm-tpl-empty-box is-hidden">
                    <?= _e('admin_templates.templates.form.empty_workflow') ?>
                </div>
            </fieldset>

            <fieldset class="schema-fieldset" id="section-subtasks-builder">
                <legend><?= _e('admin_templates.templates.form.legend_subtasks') ?></legend>
                <div class="adm-tpl-builder-toolbar">
                    <span class="form-hint text-muted"><?= _e('admin_templates.templates.form.subtasks_hint') ?></span>
                    <button type="button" class="btn btn-sm btn-secondary" id="btn-add-subtask">
                        <?= svg_icon('plus') ?> <?= _e('admin_templates.templates.form.btn_add_subtask') ?>
                    </button>
                </div>

                <div id="subtasks-container" class="adm-tpl-item-list"></div>

                <div id="no-subtasks-notice" class="adm-tpl-empty-box is-hidden">
                    <?= _e('admin_templates.templates.form.empty_subtasks') ?>
                </div>
            </fieldset>

            <div class="form-actions-end">
                <a href="/admin/templates" class="btn btn-secondary"><?= _e('admin_templates.common.cancel') ?></a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('save') ?> <?= $isEdit ? _e('admin_templates.common.save') : _e('admin_templates.templates.form.btn_create_template') ?>
                </button>
            </div>
        </form>
    </div>
</div>

<datalist id="ldap-groups-datalist">
    <?php foreach ($allLdapGroups as $lg): ?>
        <option value="<?= e((string) $lg->groupName) ?>"><?= e((string) $lg->groupDn) ?></option>
    <?php endforeach; ?>
</datalist>

<template id="subtask-row-template">
    <div class="adm-tpl-subtask-item adm-tpl-item-card">
        <div class="adm-tpl-subtask-grid">
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.subtask_title_label') ?></label>
                <input type="text" class="form-control form-control-sm subtask-title" placeholder="<?= _e('admin_templates.templates.form.subtask_title_ph') ?>" required>
            </div>
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.subtask_group_label') ?></label>
                <input type="text" class="form-control form-control-sm subtask-group" placeholder="<?= _e('admin_templates.templates.form.subtask_group_ph') ?>">
            </div>
            <button type="button" class="btn btn-sm btn-outline text-danger delete-subtask-btn" title="<?= _e('admin_templates.templates.form.subtask_remove_title') ?>">
                <?= svg_icon('trash') ?> <?= _e('admin_templates.common.remove') ?>
            </button>
        </div>
    </div>
</template>

<template id="field-row-template">
    <div class="adm-tpl-field-item adm-tpl-item-card">
        <div class="flex-between adm-tpl-item-header">
            <span class="badge badge-neutral text-mono field-index-badge"><?= _e('admin_templates.templates.form.field_index_default') ?></span>
            <button type="button" class="btn btn-sm btn-outline text-danger delete-field-btn" title="<?= _e('admin_templates.templates.form.field_remove_title') ?>">
                <?= svg_icon('trash') ?> <?= _e('admin_templates.common.remove') ?>
            </button>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_label_label') ?></label>
                <input type="text" class="form-control form-control-sm field-label" required
                       placeholder="<?= _e('admin_templates.templates.form.field_label_ph') ?>">
            </div>

            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_key_label') ?></label>
                <input type="text" class="form-control form-control-sm text-mono field-key" required
                       placeholder="<?= _e('admin_templates.templates.form.field_key_ph') ?>"
                       pattern="^[a-z0-9_]{2,50}$">
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_type_label') ?></label>
                <select class="form-control form-control-sm field-type">
                    <?php foreach ($customFieldTypes as $cft): ?>
                        <option value="<?= e($cft->value) ?>"><?= e($cft->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_placeholder_label') ?></label>
                <input type="text" class="form-control form-control-sm field-placeholder"
                       placeholder="<?= _e('admin_templates.templates.form.field_placeholder_ph') ?>">
            </div>
        </div>

        <div class="form-group mb-none adm-tpl-subbox field-options-group is-hidden">
            <label><?= _e('admin_templates.templates.form.field_options_label') ?></label>
            <textarea class="form-control form-control-sm field-options" rows="2"
                      placeholder="<?= _e('admin_templates.templates.form.field_options_ph') ?>"></textarea>
            <small class="text-muted"><?= _e('admin_templates.templates.form.field_options_hint') ?></small>
        </div>

        <div class="adm-tpl-subbox adm-tpl-subbox-accent field-cmdb-ci-group is-hidden">
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_ci_type_label') ?></label>
                <select class="form-control form-control-sm field-ci-type">
                    <option value=""><?= _e('admin_templates.templates.form.ci_type_all') ?></option>
                    <?php foreach (($ciTypes ?? \App\Enums\CiType::cases()) as $ct): ?>
                        <option value="<?= e($ct->value) ?>"><?= e($ct->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="adm-tpl-subbox adm-tpl-subbox-accent grid-two-col field-cmdb-attr-group is-hidden">
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_source_ci_label') ?></label>
                <input type="text" class="form-control form-control-sm text-mono field-source-ci" placeholder="<?= _e('admin_templates.templates.form.field_source_ci_ph') ?>">
            </div>
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_ci_attr_label') ?></label>
                <input type="text" class="form-control form-control-sm text-mono field-ci-attribute" placeholder="<?= _e('admin_templates.templates.form.field_ci_attr_ph') ?>">
            </div>
            <div class="form-group mb-none adm-tpl-span-full">
                <label class="radio-inline-label">
                    <input type="checkbox" class="field-read-only" value="1">
                    <span><?= _e('admin_templates.templates.form.field_read_only') ?></span>
                </label>
            </div>
        </div>

        <div class="adm-tpl-divider-block">
            <label class="radio-inline-label">
                <input type="checkbox" class="field-depends-enabled" value="1">
                <span><?= _e('admin_templates.templates.form.field_depends_toggle') ?></span>
            </label>
            <div class="adm-tpl-subbox grid-two-col field-depends-group is-hidden">
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.cond_field_label') ?></label>
                    <select class="form-control form-control-sm field-depends-field" data-no-search="true">
                        <option value=""><?= _e('admin_templates.templates.form.cond_field_select') ?></option>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.cond_operator_label') ?></label>
                    <select class="form-control form-control-sm field-depends-operator" data-no-search="true">
                        <option value="equals"><?= _e('admin_templates.templates.form.cond_op_equals') ?></option>
                        <option value="not_equals"><?= _e('admin_templates.templates.form.cond_op_not_equals') ?></option>
                        <option value="is_not_empty"><?= _e('admin_templates.templates.form.cond_op_is_not_empty') ?></option>
                        <option value="in"><?= _e('admin_templates.templates.form.cond_op_in') ?></option>
                    </select>
                </div>
                <div class="form-group mb-none adm-tpl-span-full">
                    <label><?= _e('admin_templates.templates.form.cond_value_label') ?></label>
                    <input type="text" class="form-control form-control-sm field-depends-value" placeholder="<?= _e('admin_templates.templates.form.cond_value_ph_field') ?>">
                </div>
            </div>
        </div>

        <div class="adm-tpl-footer-flag">
            <label class="radio-inline-label">
                <input type="checkbox" class="field-required" value="1">
                <span><?= _e('admin_templates.common.required_field') ?></span>
            </label>
        </div>
    </div>
</template>

<template id="workflow-step-template">
    <div class="adm-tpl-step-item adm-tpl-item-card">
        <div class="flex-between adm-tpl-item-header">
            <div class="action-group">
                <span class="badge badge-info text-mono step-index-badge"><?= _e('admin_templates.templates.form.step_index_default') ?></span>
                <span class="badge badge-neutral step-type-badge"><?= _e('admin_templates.templates.form.step_type_default') ?></span>
            </div>
            <button type="button" class="btn btn-sm btn-outline text-danger delete-step-btn" title="<?= _e('admin_templates.templates.form.step_remove_title') ?>">
                <?= svg_icon('trash') ?> <?= _e('admin_templates.common.remove') ?>
            </button>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_label_label') ?></label>
                <input type="text" class="form-control form-control-sm step-name" required placeholder="<?= _e('admin_templates.templates.form.step_name_ph') ?>">
            </div>
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_key_label') ?></label>
                <input type="text" class="form-control form-control-sm text-mono step-key" required placeholder="<?= _e('admin_templates.templates.form.step_key_ph') ?>" pattern="^[a-z0-9_]{2,50}$">
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-none">
                <label><?= _e('admin_templates.templates.form.field_type_label') ?></label>
                <select class="form-control form-control-sm step-type" data-no-search="true">
                    <option value="approval"><?= _e('admin_templates.templates.form.step_type_approval') ?></option>
                    <option value="sub_request"><?= _e('admin_templates.templates.form.step_type_sub_request') ?></option>
                    <option value="subtask"><?= _e('admin_templates.templates.form.step_type_subtask') ?></option>
                    <option value="webhook"><?= _e('admin_templates.templates.form.step_type_webhook') ?></option>
                </select>
            </div>
            <div class="form-group mb-none adm-tpl-align-bottom">
                <label class="radio-inline-label">
                    <input type="checkbox" class="step-visible-requester" value="1" checked>
                    <span><?= _e('admin_templates.templates.form.step_visible_requester') ?></span>
                </label>
            </div>
        </div>

        <div class="step-type-config-approval">
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.step_approver_source') ?></label>
                    <select class="form-control form-control-sm step-approver-source" data-no-search="true">
                        <option value="role"><?= _e('admin_templates.templates.form.approver_source_role') ?></option>
                        <option value="ci_owner"><?= _e('admin_templates.templates.form.approver_source_ci_owner') ?></option>
                        <option value="user"><?= _e('admin_templates.templates.form.approver_source_user') ?></option>
                        <option value="irm_position"><?= _e('admin_templates.templates.form.approver_source_irm_position') ?></option>
                        <option value="custom_group"><?= _e('admin_templates.templates.form.approver_source_custom_group') ?></option>
                        <option value="ldap_group"><?= _e('admin_templates.templates.form.approver_source_ldap_group') ?></option>
                        <option value="service_center_lead"><?= _e('admin_templates.templates.form.approver_source_service_center_lead') ?></option>
                    </select>
                </div>
                <div class="step-role-config form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.step_role_slug_label') ?></label>
                    <input type="text" class="form-control form-control-sm text-mono step-role-slug" placeholder="<?= _e('admin_templates.templates.form.step_role_slug_ph') ?>" value="approver">
                </div>
                <div class="step-ci-config form-group mb-none is-hidden">
                    <label><?= _e('admin_templates.templates.form.step_source_ci_field_label') ?></label>
                    <input type="text" class="form-control form-control-sm text-mono step-source-ci-field" placeholder="<?= _e('admin_templates.templates.form.field_source_ci_ph') ?>">
                </div>
                <div class="step-user-config form-group mb-none is-hidden">
                    <label><?= _e('admin_templates.templates.form.step_user_label') ?></label>
                    <select class="form-control form-control-sm step-user-id">
                        <option value=""><?= _e('admin_templates.templates.form.step_user_select') ?></option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= (int) $u->id ?>"><?= e((string) $u->fullName()) ?> (<?= e((string) $u->username) ?>, <?= e((string) $u->roleName) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-deputy-config form-group mb-none is-hidden">
                    <label><?= _e('admin_templates.templates.form.step_deputy_label') ?></label>
                    <select class="form-control form-control-sm step-deputy-user-id">
                        <option value=""><?= _e('admin_templates.templates.form.step_deputy_none') ?></option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= (int) $u->id ?>"><?= e((string) $u->fullName()) ?> (<?= e((string) $u->username) ?>, <?= e((string) $u->roleName) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-position-config form-group mb-none is-hidden">
                    <label><?= _e('admin_templates.templates.form.step_position_label') ?></label>
                    <select class="form-control form-control-sm step-position-id">
                        <option value=""><?= _e('admin_templates.templates.form.step_position_select') ?></option>
                        <?php foreach ($allPositions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>"><?= e((string) $pos->name) ?> (<?= e((string) $pos->code) ?><?= $pos->department !== null && $pos->department !== '' ? ', ' . e((string) $pos->department) : '' ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-custom-group-config form-group mb-none is-hidden">
                    <label><?= _e('admin_templates.templates.form.step_custom_group_label') ?></label>
                    <select class="form-control form-control-sm step-custom-group-id">
                        <option value=""><?= _e('admin_templates.templates.form.step_custom_group_select') ?></option>
                        <?php foreach ($allCustomGroups as $cg): ?>
                            <option value="<?= (int) $cg->id ?>"><?= _e('admin_templates.templates.form.step_custom_group_option', ['name' => (string) $cg->name, 'count' => (int) $cg->memberCount]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="step-ldap-group-config form-group mb-none is-hidden">
                    <label><?= _e('admin_templates.templates.form.step_ldap_group_label') ?></label>
                    <input type="text" list="ldap-groups-datalist" class="form-control form-control-sm step-ldap-group-name" placeholder="<?= _e('admin_templates.templates.form.step_ldap_group_ph') ?>">
                </div>
            </div>

            <div class="adm-tpl-footer-flag">
                <label class="radio-inline-label">
                    <input type="checkbox" class="step-auto-approve" value="1">
                    <span><?= _e('admin_templates.templates.form.step_auto_approve') ?></span>
                </label>
            </div>
        </div>

        <div class="step-type-config-subrequest is-hidden">
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.step_subrequest_template_label') ?></label>
                    <select class="form-control form-control-sm step-subrequest-template">
                        <option value=""><?= _e('admin_templates.templates.form.step_subrequest_template_select') ?></option>
                        <?php foreach ($allTemplates as $tpl): ?>
                            <option value="<?= (int) $tpl->id ?>"><?= e((string) $tpl->name) ?> (<?= e($tpl->templateType->label()) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.step_subrequest_title_label') ?></label>
                    <input type="text" class="form-control form-control-sm step-subrequest-title" placeholder="<?= _e('admin_templates.templates.form.step_subrequest_title_ph') ?>">
                </div>
            </div>
        </div>

        <div class="step-type-config-subtask is-hidden">
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.subtask_title_label') ?></label>
                    <input type="text" class="form-control form-control-sm step-subtask-title" placeholder="<?= _e('admin_templates.templates.form.step_subtask_title_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.step_subtask_group_label') ?></label>
                    <input type="text" class="form-control form-control-sm step-subtask-group" placeholder="<?= _e('admin_templates.templates.form.step_subtask_group_ph') ?>">
                </div>
            </div>
        </div>

        <div class="step-type-config-webhook is-hidden">
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.step_webhook_event_label') ?></label>
                    <input type="text" class="form-control form-control-sm text-mono step-webhook-event" placeholder="<?= _e('admin_templates.templates.form.step_webhook_event_ph') ?>">
                </div>
            </div>
        </div>

        <div class="step-depends-box adm-tpl-subbox">
            <div class="adm-tpl-subbox-title">
                <?= _e('admin_templates.templates.form.step_depends_title') ?>
            </div>
            <div class="step-depends-list adm-tpl-depends-list"></div>
            <div class="step-depends-empty text-muted adm-tpl-depends-empty">
                <?= _e('admin_templates.templates.form.step_depends_empty') ?>
            </div>
        </div>

        <div class="adm-tpl-divider-block">
            <label class="radio-inline-label">
                <input type="checkbox" class="step-cond-enabled" value="1">
                <span><?= _e('admin_templates.templates.form.step_cond_toggle') ?></span>
            </label>
            <div class="step-cond-group adm-tpl-subbox grid-two-col is-hidden">
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.cond_field_label') ?></label>
                    <select class="form-control form-control-sm step-cond-field" data-no-search="true">
                        <option value=""><?= _e('admin_templates.templates.form.cond_field_select') ?></option>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label><?= _e('admin_templates.templates.form.cond_operator_label') ?></label>
                    <select class="form-control form-control-sm step-cond-operator" data-no-search="true">
                        <option value="equals"><?= _e('admin_templates.templates.form.cond_op_equals') ?></option>
                        <option value="not_equals"><?= _e('admin_templates.templates.form.cond_op_not_equals') ?></option>
                        <option value="is_not_empty"><?= _e('admin_templates.templates.form.cond_op_is_not_empty') ?></option>
                        <option value="in"><?= _e('admin_templates.templates.form.cond_op_in') ?></option>
                    </select>
                </div>
                <div class="form-group mb-none adm-tpl-span-full">
                    <label><?= _e('admin_templates.templates.form.cond_value_label') ?></label>
                    <input type="text" class="form-control form-control-sm step-cond-value" placeholder="<?= _e('admin_templates.templates.form.step_cond_value_ph') ?>">
                </div>
            </div>
        </div>
    </div>
</template>
