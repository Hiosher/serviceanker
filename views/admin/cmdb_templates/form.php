<?php
declare(strict_types=1);

/**
 * @var string|null $pageTitle
 * @var \App\Enums\CiType $ciType
 * @var \App\Models\CmdbTypeTemplate $template
 * @var list<\App\Enums\CustomFieldType> $customFieldTypes
 * @var list<\App\Enums\CiType>|null $availableTypes
 * @var array<string, \App\Models\CmdbTypeTemplate>|null $existingTemplates
 * @var bool|null $isCreate
 */
use App\Core\Session;

$isCreate = (bool) ($isCreate ?? false);
$availableTypes = $availableTypes ?? \App\Enums\CiType::cases();
$existingTemplates = $existingTemplates ?? [];
$initialFields = $template->fields;
$initialSchemaJson = (string) json_encode($template->toSchemaArray(), JSON_UNESCAPED_UNICODE);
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
                <h3><?= _e('admin_templates.cmdb_templates.form.heading_configure') ?></h3>
                <?php if (!$isCreate): ?>
                    <code class="adm-int-code-chip text-mono"><?= e($ciType->value) ?></code>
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
                  class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">
                <input type="hidden" name="form_schema_json" id="form_schema_json" value="<?= e($initialSchemaJson) ?>">

                <?php if ($isCreate): ?>
                    <div class="form-group mb-0 adm-cmdb-type-picker">
                        <label for="ci_type_select"><?= _e('admin_templates.cmdb_templates.form.field_ci_type') ?></label>
                        <select name="ci_type"
                                id="ci_type_select"
                                class="form-control adm-cmdb-type-select"
                                data-template-type-redirect="/admin/cmdb/templates/create?type=">
                            <?php foreach ($availableTypes as $t): ?>
                                <?php
                                $hasFields = isset($existingTemplates[$t->value]) && count($existingTemplates[$t->value]->fields) > 0;
                                ?>
                                <option value="<?= e($t->value) ?>" <?= $t === $ciType ? 'selected' : '' ?>>
                                    <?= $hasFields
                                        ? _e('admin_templates.cmdb_templates.form.ci_type_option_existing', ['label' => $t->label(), 'value' => $t->value])
                                        : _e('admin_templates.cmdb_templates.form.ci_type_option', ['label' => $t->label(), 'value' => $t->value]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="ci_type" value="<?= e($ciType->value) ?>">
                <?php endif; ?>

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
                                <div class="form-group mb-0">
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
                                <div class="form-group mb-0">
                                    <label><?= _e('admin_templates.cmdb_templates.form.field_label_label') ?></label>
                                    <input type="text"
                                           class="form-control form-control-sm field-label"
                                           required
                                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_label_ph') ?>"
                                           value="<?= e($field->label) ?>">
                                </div>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-0">
                                    <label><?= _e('admin_templates.cmdb_templates.form.field_type_label') ?></label>
                                    <select class="form-control form-control-sm field-type" data-no-search="true">
                                        <?php foreach ($customFieldTypes as $cft): ?>
                                            <option value="<?= e($cft->value) ?>" <?= $field->type === $cft ? 'selected' : '' ?>>
                                                <?= e($cft->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group mb-0">
                                    <label><?= _e('admin_templates.cmdb_templates.form.field_placeholder_label') ?></label>
                                    <input type="text"
                                           class="form-control form-control-sm field-placeholder"
                                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_placeholder_ph') ?>"
                                           value="<?= e($field->placeholder ?? '') ?>">
                                </div>
                            </div>

                            <div class="form-group mb-0 field-options-group adm-cmdb-options-box<?= $field->type->value === 'select' ? '' : ' d-none' ?>">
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

                <div id="no-fields-notice" class="adm-cmdb-empty-fields<?= count($initialFields) > 0 ? ' d-none' : '' ?>">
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
                <div class="form-group mb-0">
                    <label><?= _e('admin_templates.cmdb_templates.form.field_key_label') ?></label>
                    <input type="text"
                           class="form-control form-control-sm field-key text-mono"
                           required
                           pattern="^[a-zA-Z0-9_-]+$"
                           title="<?= _e('admin_templates.cmdb_templates.form.field_key_title') ?>"
                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_key_ph') ?>">
                    <small class="form-hint text-muted"><?= _e('admin_templates.cmdb_templates.form.field_key_hint') ?></small>
                </div>
                <div class="form-group mb-0">
                    <label><?= _e('admin_templates.cmdb_templates.form.field_label_label') ?></label>
                    <input type="text"
                           class="form-control form-control-sm field-label"
                           required
                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_label_ph') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label><?= _e('admin_templates.cmdb_templates.form.field_type_label') ?></label>
                    <select class="form-control form-control-sm field-type" data-no-search="true">
                        <?php foreach ($customFieldTypes as $cft): ?>
                            <option value="<?= e($cft->value) ?>"><?= e($cft->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label><?= _e('admin_templates.cmdb_templates.form.field_placeholder_label') ?></label>
                    <input type="text"
                           class="form-control form-control-sm field-placeholder"
                           placeholder="<?= _e('admin_templates.cmdb_templates.form.field_placeholder_ph') ?>">
                </div>
            </div>

            <div class="form-group mb-0 field-options-group adm-cmdb-options-box d-none">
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
