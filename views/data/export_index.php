<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var list<array{domain: \App\Enums\ImportExportDomain, domain_label: string, entity_type: string, entity_label: string}> $allowedExportTargets
 * @var bool $canSaveExportTemplate
 * @var string $exportMode
 * @var string $activeTab
 */
$allowedExportTargets = $allowedExportTargets ?? [];
$canSaveExportTemplate = isset($canSaveExportTemplate) ? (bool) $canSaveExportTemplate : false;
$exportMode = ($exportMode ?? 'template') === 'quick' ? 'quick' : 'template';
$canManageExportTemplates = !is_revisor() && \App\Core\Session::hasPermission('data.templates.manage');
?>
<div data-data-mgmt-root="true" data-export-center-root="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <?php require __DIR__ . '/partials/tabs.php'; ?>
        </div>
        <?php if ($canManageExportTemplates): ?>
            <div class="page-toolbar-right action-group">
                <a href="/data/templates/export" class="btn btn-outline btn-sm"><?= _e('admin_templates.data.export_index.btn_manage_templates') ?></a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-body">

        <div class="data-mode-switch" role="tablist" aria-label="<?= _e('admin_templates.data.export_index.mode_switch_aria') ?>">
            <button type="button"
                    class="data-mode-btn <?= $exportMode === 'template' ? 'is-active' : '' ?>"
                    data-export-mode-btn="template"
                    aria-selected="<?= $exportMode === 'template' ? 'true' : 'false' ?>">
                <?= svg_icon('grid') ?> <?= _e('admin_templates.data.export_index.mode_template') ?>
            </button>
            <button type="button"
                    class="data-mode-btn <?= $exportMode === 'quick' ? 'is-active' : '' ?>"
                    data-export-mode-btn="quick"
                    aria-selected="<?= $exportMode === 'quick' ? 'true' : 'false' ?>">
                <?= svg_icon('download') ?> <?= _e('admin_templates.data.export_index.mode_quick') ?>
            </button>
        </div>

        <div data-export-panel="template" class="<?= $exportMode === 'template' ? '' : 'is-hidden' ?>">
            <?php if (empty($templates)): ?>
                <p class="text-muted mb-none">
                    <?= _e('admin_templates.data.export_index.empty_prefix') ?>
                    <?php if ($canManageExportTemplates): ?>
                        <a href="/data/templates/export"><?= _e('admin_templates.data.export_index.empty_link') ?></a>
                    <?php else: ?>
                        <span><?= _e('admin_templates.data.export_index.empty_link') ?></span>
                    <?php endif; ?>
                    <?= _e('admin_templates.data.export_index.empty_suffix') ?>
                </p>
            <?php else: ?>
                <form method="post" action="/data/export/download" class="form-stack">
                    <?= \App\Core\Csrf::fields() ?>

                    <div class="form-group">
                        <label for="template_id"><?= _e('admin_templates.data.export_index.field_template') ?></label>
                        <select id="template_id" name="template_id" class="form-control" data-export-template-select="true" required>
                            <option value=""><?= _e('admin_templates.data.common.select_template_ph') ?></option>
                            <?php foreach ($templates as $tpl): ?>
                                <option value="<?= (int) $tpl->id ?>">
                                    <?= _e('admin_templates.data.export_index.template_option', [
                                        'domain' => $tpl->domain->label(),
                                        'name'   => $tpl->name,
                                        'format' => strtoupper($tpl->format->value),
                                        'count'  => count($tpl->fieldMappings),
                                    ]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="template-export-filters-wrap" class="data-subpanel is-hidden">
                        <h4 class="mt-none mb-sm"><?= _e('admin_templates.data.export_index.runtime_filters_heading') ?></h4>
                        <div id="template-export-filters-grid" class="grid-two-col"></div>
                    </div>

                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('download') ?>
                            <?= _e('admin_templates.data.export_index.btn_generate_download') ?>
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>

        <div data-export-panel="quick" class="<?= $exportMode === 'quick' ? '' : 'is-hidden' ?>">
            <?php if (empty($allowedExportTargets)): ?>
                <p class="text-muted mb-none"><?= _e('admin_templates.data.messages.no_allowed_domains') ?></p>
            <?php else: ?>
                <form method="post" action="/data/export/quick-download" class="form-stack">
                    <?= \App\Core\Csrf::fields() ?>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="quick_export_target"><?= _e('admin_templates.data.quick.export_target_label') ?></label>
                            <select id="quick_export_target" name="target_key" class="form-control" data-quick-export-target="true" required>
                                <option value=""><?= _e('admin_templates.data.quick.select_target_ph') ?></option>
                                <?php foreach ($allowedExportTargets as $target): ?>
                                    <?php $val = $target['domain']->value . ':' . $target['entity_type']; ?>
                                    <option value="<?= e($val) ?>">
                                        [<?= e($target['domain_label']) ?>] <?= e($target['entity_label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-none">
                            <label for="quick_export_format"><?= _e('admin_templates.data.template_form.field_format') ?></label>
                            <select id="quick_export_format" name="format" class="form-control">
                                <option value="csv">CSV (UTF-8 / Excel)</option>
                                <option value="json">JSON</option>
                            </select>
                        </div>
                    </div>

                    <div id="quick-export-fields-wrap" class="data-subpanel is-hidden">
                        <div class="flex-between mb-sm">
                            <h4 class="mt-none mb-none"><?= _e('admin_templates.data.quick.export_columns_heading') ?></h4>
                            <div class="action-group">
                                <button type="button" class="btn btn-xs btn-outline" data-quick-fields-toggle="all"><?= _e('admin_templates.data.quick.btn_select_all') ?></button>
                                <button type="button" class="btn btn-xs btn-outline" data-quick-fields-toggle="none"><?= _e('admin_templates.data.quick.btn_select_none') ?></button>
                            </div>
                        </div>
                        <div id="quick-export-fields-list" class="data-field-checklist"></div>
                    </div>

                    <div id="quick-export-filters-wrap" class="data-subpanel is-hidden">
                        <h4 class="mt-none mb-sm"><?= _e('admin_templates.data.export_index.runtime_filters_heading') ?></h4>
                        <div id="quick-export-filters-grid" class="grid-two-col"></div>
                    </div>

                    <?php if ($canSaveExportTemplate): ?>
                        <div class="data-subpanel">
                            <label class="irm-checkbox-label">
                                <input type="checkbox" name="save_as_template" value="1" data-save-template-toggle="quick-export-save-fields">
                                <span><?= _e('admin_templates.data.quick.save_as_export_template') ?></span>
                            </label>
                            <div id="quick-export-save-fields" class="grid-two-col mt-md is-hidden">
                                <div class="form-group mb-none">
                                    <label for="quick_export_tpl_name"><?= _e('admin_templates.data.template_form.field_name') ?></label>
                                    <input type="text" id="quick_export_tpl_name" name="template_name" class="form-control form-control-sm" placeholder="<?= _e('admin_templates.data.quick.export_tpl_name_ph') ?>">
                                </div>
                                <div class="form-group mb-none">
                                    <label for="quick_export_tpl_desc"><?= _e('admin_templates.common.description') ?></label>
                                    <input type="text" id="quick_export_tpl_desc" name="template_description" class="form-control form-control-sm" placeholder="<?= _e('admin_templates.data.template_form.field_description_ph') ?>">
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('download') ?> <?= _e('admin_templates.data.export_index.btn_generate_download') ?>
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
        </div>
    </div>
</div>
