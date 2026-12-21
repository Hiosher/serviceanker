<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var string $activeTab
 */
?>
<?php $canManageExportTemplates = !is_revisor() && \App\Core\Session::hasPermission('data.templates.manage'); ?>
<div class="card">
    <?php if ($canManageExportTemplates): ?>
    <div class="card-header flex-between justify-content-end">
        <div class="action-group">
            <a href="/data/templates/export" class="btn btn-outline btn-sm"><?= _e('admin_templates.data.export_index.btn_manage_templates') ?></a>
        </div>
    </div>
    <?php endif; ?>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <?php if (empty($templates)): ?>
            <p class="text-muted mb-0">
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
                    <select id="template_id" name="template_id" class="form-control" required>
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

                <div class="form-actions-end">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('download') ?>
                        <?= _e('admin_templates.data.export_index.btn_generate_download') ?>
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
