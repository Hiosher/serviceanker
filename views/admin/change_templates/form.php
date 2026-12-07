<?php
declare(strict_types=1);

/**
 * @var \App\Models\ChangeTemplate|null $template
 * @var list<\App\Models\ChangeDeploymentType> $deploymentTypes
 * @var list<\App\Enums\ChangeCategory> $categories
 * @var list<\App\Enums\ChangeTargetType> $targetTypes
 * @var list<\App\Enums\ChangeRiskLevel> $riskLevels
 * @var list<\App\Enums\Impact> $impacts
 * @var list<\App\Enums\Urgency> $urgencies
 */

$isEdit = $template !== null;
$action = $isEdit ? ('/admin/change-templates/' . $template->id) : '/admin/change-templates';
$formSchemaJson = $isEdit ? json_encode($template->formSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '[]';
$workflowJson   = $isEdit ? json_encode($template->workflowDefinition, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '[]';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/admin/change-templates" class="btn btn-outline btn-sm"><?= svg_icon('chevron-left') ?> <?= _e('admin_templates.change_templates.form.back_to_list') ?></a>
    </div>
</div>

<form method="post" action="<?= e($action) ?>">
    <?= \App\Core\Csrf::tokenField() ?>

    <div class="card mb-lg">
        <div class="card-header">
            <h3><?= $isEdit ? _e('admin_templates.change_templates.form.heading_edit') : _e('admin_templates.change_templates.form.heading_create') ?></h3>
        </div>
        <div class="card-body">
            <div class="grid-2">
                <div class="form-group">
                    <label for="ct_name"><?= _e('admin_templates.change_templates.form.field_name') ?></label>
                    <input type="text" id="ct_name" name="name" class="form-control" required value="<?= e($template?->name ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="ct_slug"><?= _e('admin_templates.change_templates.form.field_slug') ?></label>
                    <input type="text" id="ct_slug" name="slug" class="form-control" value="<?= e($template?->slug ?? '') ?>" placeholder="<?= _e('admin_templates.change_templates.form.field_slug_ph') ?>">
                </div>
                <div class="form-group">
                    <label for="ct_cat"><?= _e('admin_templates.common.category') ?></label>
                    <input type="text" id="ct_cat" name="category" class="form-control" value="<?= e($template?->category ?? __('admin_templates.common.default_category')) ?>">
                </div>
                <div class="form-group">
                    <label for="ct_dep"><?= _e('admin_templates.change_templates.form.field_deployment_type') ?></label>
                    <select id="ct_dep" name="default_deployment_type_id" class="form-control">
                        <option value=""><?= _e('admin_templates.change_templates.form.option_no_default') ?></option>
                        <?php foreach ($deploymentTypes as $dt): ?>
                            <option value="<?= e($dt->id) ?>" <?= $template?->defaultDeploymentTypeId === $dt->id ? 'selected' : '' ?>>
                                <?= e($dt->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="ct_desc"><?= _e('admin_templates.common.description') ?></label>
                <textarea id="ct_desc" name="description" class="form-control" rows="2"><?= e($template?->description ?? '') ?></textarea>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label for="ct_def_cat"><?= _e('admin_templates.change_templates.form.field_change_category') ?></label>
                    <select id="ct_def_cat" name="default_change_category" class="form-control">
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= e($c->value) ?>" <?= ($template?->defaultChangeCategory ?? null) === $c ? 'selected' : '' ?>>
                                <?= e($c->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="ct_def_target"><?= _e('admin_templates.change_templates.form.field_target_type') ?></label>
                    <select id="ct_def_target" name="default_target_type" class="form-control">
                        <?php foreach ($targetTypes as $tt): ?>
                            <option value="<?= e($tt->value) ?>" <?= ($template?->defaultTargetType ?? null) === $tt ? 'selected' : '' ?>>
                                <?= e($tt->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="ct_def_risk"><?= _e('admin_templates.change_templates.form.field_risk_level') ?></label>
                    <select id="ct_def_risk" name="default_risk_level" class="form-control">
                        <?php foreach ($riskLevels as $rl): ?>
                            <option value="<?= e($rl->value) ?>" <?= ($template?->defaultRiskLevel ?? null) === $rl ? 'selected' : '' ?>>
                                <?= e($rl->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="ct_def_imp"><?= _e('admin_templates.change_templates.form.field_impact') ?></label>
                    <select id="ct_def_imp" name="default_impact" class="form-control">
                        <?php foreach ($impacts as $imp): ?>
                            <option value="<?= e($imp->value) ?>" <?= ($template?->defaultImpact ?? null) === $imp ? 'selected' : '' ?>>
                                <?= e($imp->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="ct_def_urg"><?= _e('admin_templates.change_templates.form.field_urgency') ?></label>
                    <select id="ct_def_urg" name="default_urgency" class="form-control">
                        <?php foreach ($urgencies as $urg): ?>
                            <option value="<?= e($urg->value) ?>" <?= ($template?->defaultUrgency ?? null) === $urg ? 'selected' : '' ?>>
                                <?= e($urg->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label for="ct_rollback"><?= _e('admin_templates.change_templates.form.field_rollback') ?></label>
                    <textarea id="ct_rollback" name="default_rollback_template" class="form-control" rows="3"><?= e($template?->defaultRollbackTemplate ?? '') ?></textarea>
                </div>
                <div class="form-group">
                    <label for="ct_test"><?= _e('admin_templates.change_templates.form.field_test_plan') ?></label>
                    <textarea id="ct_test" name="default_test_plan_template" class="form-control" rows="3"><?= e($template?->defaultTestPlanTemplate ?? '') ?></textarea>
                </div>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label for="ct_schema"><?= _e('admin_templates.change_templates.form.field_schema_json') ?></label>
                    <textarea id="ct_schema" name="form_schema_json" class="form-control" rows="5"><?= e($formSchemaJson ?: '[]') ?></textarea>
                </div>
                <div class="form-group">
                    <label for="ct_wf"><?= _e('admin_templates.change_templates.form.field_workflow_json') ?></label>
                    <textarea id="ct_wf" name="workflow_definition_json" class="form-control" rows="5"><?= e($workflowJson ?: '[]') ?></textarea>
                </div>
            </div>

            <div class="action-group mb-md">
                <label>
                    <input type="checkbox" name="requires_approval" value="1" <?= ($template === null || $template->requiresApproval) ? 'checked' : '' ?>>
                    <?= _e('admin_templates.change_templates.form.opt_requires_approval') ?>
                </label>
                <label>
                    <input type="checkbox" name="is_public" value="1" <?= ($template !== null && $template->isPublic) ? 'checked' : '' ?>>
                    <?= _e('admin_templates.change_templates.form.opt_is_public') ?>
                </label>
                <label>
                    <input type="checkbox" name="is_active" value="1" <?= ($template === null || $template->isActive) ? 'checked' : '' ?>>
                    <?= _e('admin_templates.common.active') ?>
                </label>
            </div>

            <div class="action-group">
                <button type="submit" class="btn btn-primary"><?= $isEdit ? _e('admin_templates.change_templates.form.btn_save_template') : _e('admin_templates.change_templates.form.btn_create_template') ?></button>
                <a href="/admin/change-templates" class="btn btn-outline"><?= _e('admin_templates.common.cancel') ?></a>
            </div>
        </div>
    </div>
</form>
