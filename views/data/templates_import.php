<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var \App\Enums\ImportExportDomain|null $selectedDomain
 * @var list<\App\Enums\ImportExportDomain> $domains
 * @var string $activeTab
 */
$canManage = \App\Core\Session::hasPermission('data.templates.manage')
    && !is_revisor();
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <?php require __DIR__ . '/partials/tabs.php'; ?>
    </div>
    <?php if ($canManage): ?>
        <div class="page-toolbar-right action-group">
            <a href="/data/templates/create?type=import" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('admin_templates.data.templates_import.btn_new') ?>
            </a>
        </div>
    <?php endif; ?>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/data/templates/import" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field">
            <label for="filter_domain"><?= _e('admin_templates.data.common.filter_domain') ?></label>
            <select id="filter_domain" name="domain" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('admin_templates.data.common.filter_domain_all') ?></option>
                <?php foreach ($domains as $d): ?>
                    <option value="<?= e($d->value) ?>" <?= ($selectedDomain === $d) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-secondary"><?= svg_icon('search') ?> <?= _e('admin_templates.common.filter') ?></button>
            <?php if ($selectedDomain !== null): ?>
                <a href="/data/templates/import" class="btn btn-sm btn-outline"><?= _e('admin_templates.common.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-body">

        <?php if (empty($templates)): ?>
            <p class="text-muted mb-none"><?= _e('admin_templates.data.templates_import.empty') ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?= _e('admin_templates.data.common.th_template') ?></th>
                            <th><?= _e('admin_templates.data.common.th_domain') ?></th>
                            <th><?= _e('admin_templates.data.templates_import.th_target_entity') ?></th>
                            <th><?= _e('admin_templates.data.common.th_format') ?></th>
                            <th><?= _e('admin_templates.data.templates_import.th_identifier') ?></th>
                            <th><?= _e('admin_templates.data.templates_import.th_columns') ?></th>
                            <th class="text-right"><?= _e('admin_templates.common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($templates as $tpl): ?>
                            <tr>
                                <td>
                                    <strong><?= e($tpl->name) ?></strong>
                                    <?php if ($tpl->description): ?>
                                        <div><small class="text-muted"><?= e($tpl->description) ?></small></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral"><?= e($tpl->domain->label()) ?></span>
                                </td>
                                <td>
                                    <code><?= e($tpl->entityType) ?></code>
                                </td>
                                <td>
                                    <span class="badge badge-info"><?= e(strtoupper($tpl->format->value)) ?></span>
                                </td>
                                <td>
                                    <?= $tpl->matchingKey ? '<code>' . e($tpl->matchingKey) . '</code>' : '<span class="text-muted">–</span>' ?>
                                </td>
                                <td>
                                    <?= _e('admin_templates.data.templates_import.mappings_count', ['count' => count($tpl->fieldMappings)]) ?>
                                </td>
                                <td class="text-right cell-nowrap">
                                    <a href="/data/sample?template_id=<?= (int) $tpl->id ?>" class="btn btn-sm btn-ghost" title="<?= _e('admin_templates.data.quick.btn_download_sample') ?>">
                                        <?= svg_icon('download') ?>
                                    </a>
                                    <a href="/data/import?template_id=<?= (int) $tpl->id ?>" class="btn btn-sm btn-outline" title="<?= _e('admin_templates.data.templates_import.btn_import_title') ?>">
                                        <?= svg_icon('upload') ?> <?= _e('admin_templates.data.templates_import.btn_import') ?>
                                    </a>
                                    <?php if ($canManage): ?>
                                        <a href="/data/templates/<?= (int) $tpl->id ?>/edit" class="btn btn-sm btn-ghost" title="<?= _e('admin_templates.common.edit') ?>">
                                            <?= svg_icon('edit') ?>
                                        </a>
                                        <form method="post" action="/data/templates/<?= (int) $tpl->id ?>/delete" class="inline-form" data-confirm="<?= _e('admin_templates.data.common.delete_confirm') ?>" data-confirm-title="<?= _e('admin_templates.data.common.delete_confirm_title') ?>">
                                            <?= \App\Core\Csrf::fields() ?>
                                            <button type="submit" class="btn btn-sm btn-ghost text-danger" title="<?= _e('admin_templates.common.delete') ?>">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php
    $paginationItemCount = count($templates);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>
