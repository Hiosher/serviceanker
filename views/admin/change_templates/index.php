<?php
declare(strict_types=1);

/**
 * @var string $activeTab
 * @var list<\App\Models\ChangeTemplate> $templates
 * @var list<\App\Models\ChangeDeploymentType> $deploymentTypes
 * @var \App\Models\ChangeDeploymentType|null $editDeploymentType
 * @var list<\App\Enums\ChangeRiskLevel> $riskLevels
 * @var array<string, string> $availableIcons
 */

$activeTab = $activeTab ?? 'templates';
$deploymentTypes = $deploymentTypes ?? [];
$editDeploymentType = $editDeploymentType ?? null;
$riskLevels = $riskLevels ?? [];
$availableIcons = $availableIcons ?? [];
$canManageChangeTemplates = !is_revisor() && (\App\Core\Session::hasPermission('change.manage') || \App\Core\Session::hasPermission('system.settings'));
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/changes" class="btn btn-outline btn-sm"><?= svg_icon('chevron-left') ?> <?= _e('admin_templates.change_templates.index.back_to_changes') ?></a>
        <span class="badge badge-neutral"><?= _e('admin_templates.change_templates.index.templates_count_badge', ['count' => count($templates)]) ?></span>
        <span class="badge badge-neutral"><?= _e('admin_templates.deployment_types.index.count_badge', ['count' => count($deploymentTypes)]) ?></span>
    </div>
    <?php if ($canManageChangeTemplates): ?>
    <div class="page-toolbar-right action-group">
        <?php if ($activeTab === 'deployment-types'): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-deployment-type">
                <?= svg_icon('plus') ?> <?= _e('admin_templates.deployment_types.index.btn_new') ?>
            </button>
        <?php else: ?>
            <a href="/admin/change-templates/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('admin_templates.change_templates.index.btn_new_change_template') ?>
            </a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Reiter-Navigation -->
<div class="orders-tabs-nav mb-lg">
    <a href="/admin/change-templates?tab=templates" class="orders-tab-link <?= $activeTab === 'templates' ? 'active' : '' ?>">
        <?= svg_icon('file-text') ?> <?= _e('admin_templates.change_templates.index.tab_templates', ['count' => count($templates)]) ?>
    </a>
    <a href="/admin/change-templates?tab=deployment-types" class="orders-tab-link <?= $activeTab === 'deployment-types' ? 'active' : '' ?>">
        <?= svg_icon('layers') ?> <?= _e('admin_templates.change_templates.index.tab_deployment_types', ['count' => count($deploymentTypes)]) ?>
    </a>
</div>

<?php if ($activeTab === 'deployment-types'): ?>
    <!-- Reiter 2: Ausbringungstypen -->
    <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_change_tpl_deployment_types">
        <div class="card-body">
            <?php if (empty($deploymentTypes)): ?>
                <div class="empty-state">
                    <p><?= _e('admin_templates.deployment_types.index.empty_tab') ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><?= _e('admin_templates.common.sort_short') ?></th>
                                <th><?= _e('admin_templates.deployment_types.index.th_deployment_type') ?></th>
                                <th><?= _e('admin_templates.deployment_types.index.th_fallback_risk') ?></th>
                                <th><?= _e('admin_templates.deployment_types.index.th_fallback_cab') ?></th>
                                <th><?= _e('admin_templates.common.status') ?></th>
                                <th><?= _e('admin_templates.common.actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($deploymentTypes as $dt): ?>
                                <tr>
                                    <td class="text-mono text-muted"><?= (int) $dt->sortOrder ?></td>
                                    <td>
                                        <div>
                                            <?= svg_icon((string) $dt->icon) ?>
                                            <strong><?= e((string) $dt->name) ?></strong>
                                        </div>
                                        <div class="text-muted text-sm"><code><?= e((string) $dt->slug) ?></code></div>
                                        <?php if ($dt->description): ?>
                                            <div class="text-muted text-sm"><?= e((string) $dt->description) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= e((string) $dt->defaultRiskLevel->badgeClass()) ?>">
                                            <?= e((string) $dt->defaultRiskLevel->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($dt->requiresCabByDefault): ?>
                                            <span class="badge badge-warning"><?= _e('admin_templates.deployment_types.index.cab_yes') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral"><?= _e('admin_templates.common.optional') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $dt->isActive ? 'badge-success' : 'badge-neutral' ?>">
                                            <?= $dt->isActive ? _e('admin_templates.common.active') : _e('admin_templates.common.inactive') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($canManageChangeTemplates): ?>
                                            <div class="action-group">
                                                <a href="/admin/change-templates?tab=deployment-types&amp;edit=<?= (int) $dt->id ?>" class="btn btn-outline btn-sm">
                                                    <?= _e('admin_templates.common.edit') ?>
                                                </a>
                                                <form method="post" action="/admin/change-deployment-types/<?= (int) $dt->id ?>/toggle" class="inline-form">
                                                    <?= \App\Core\Csrf::tokenField() ?>
                                                    <button type="submit" class="btn btn-ghost btn-sm">
                                                        <?= $dt->isActive ? _e('admin_templates.common.deactivate') : _e('admin_templates.common.activate') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted"><?= _e('admin.common.read_only') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($deploymentTypes);
                $tableFooterKey = 'admin_change_tpl_deployment_types';
                require __DIR__ . '/../../partials/table_footer.php';
                ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canManageChangeTemplates): ?>
    <!-- Modal: Ausbringungstyp anlegen / bearbeiten -->
    <div id="modal-deployment-type"
         class="app-modal-overlay"
         data-modal-overlay="true"<?= $editDeploymentType !== null ? ' data-modal-auto-open="true" data-modal-close-url="/admin/change-templates?tab=deployment-types"' : '' ?>
         role="dialog"
         aria-modal="true"
         aria-labelledby="deploymentTypeModalTitle">
        <div class="app-modal-dialog app-modal-dialog-lg">
            <div class="flex-between mb-lg">
                <h3 id="deploymentTypeModalTitle" class="mt-none mb-none">
                    <?= $editDeploymentType !== null ? _e('admin_templates.deployment_types.modal.title_edit') : _e('admin_templates.deployment_types.modal.title_create') ?>
                </h3>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-deployment-type" aria-label="<?= _e('admin_templates.common.close') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>

            <form method="post"
                  action="<?= $editDeploymentType !== null ? '/admin/change-deployment-types/' . (int) $editDeploymentType->id : '/admin/change-deployment-types' ?>"
                  class="form-stack">
                <?= \App\Core\Csrf::tokenField() ?>

                <div class="form-group">
                    <label for="dt_name"><?= _e('admin_templates.deployment_types.modal.field_name') ?></label>
                    <input type="text" id="dt_name" name="name" class="form-control" required minlength="2" maxlength="120"
                           value="<?= e((string) ($editDeploymentType?->name ?? '')) ?>"
                           placeholder="<?= _e('admin_templates.deployment_types.modal.field_name_ph') ?>">
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="dt_slug"><?= _e('admin_templates.deployment_types.modal.field_slug') ?></label>
                        <input type="text" id="dt_slug" name="slug" class="form-control text-mono" maxlength="60"
                               value="<?= e((string) ($editDeploymentType?->slug ?? '')) ?>"
                               placeholder="<?= _e('admin_templates.deployment_types.modal.field_slug_ph') ?>">
                    </div>

                    <div class="form-group">
                        <label for="dt_sort"><?= _e('admin_templates.common.sort_order') ?></label>
                        <input type="number" id="dt_sort" name="sort_order" class="form-control" min="0" max="9999"
                               value="<?= (int) ($editDeploymentType?->sortOrder ?? 100) ?>">
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label for="dt_icon"><?= _e('admin_templates.deployment_types.modal.field_icon') ?></label>
                        <select id="dt_icon" name="icon" class="form-control">
                            <?php foreach ($availableIcons as $iconKey => $iconLabel): ?>
                                <option value="<?= e((string) $iconKey) ?>" <?= ($editDeploymentType?->icon ?? 'layers') === $iconKey ? 'selected' : '' ?>>
                                    <?= e((string) $iconLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="dt_risk"><?= _e('admin_templates.deployment_types.modal.field_fallback_risk') ?></label>
                        <select id="dt_risk" name="default_risk_level" class="form-control">
                            <?php foreach ($riskLevels as $rl): ?>
                                <option value="<?= e((string) $rl->value) ?>" <?= ($editDeploymentType?->defaultRiskLevel ?? null) === $rl ? 'selected' : '' ?>>
                                    <?= e((string) $rl->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="dt_desc"><?= _e('admin_templates.common.description') ?></label>
                    <textarea id="dt_desc" name="description" class="form-control" rows="2"><?= e((string) ($editDeploymentType?->description ?? '')) ?></textarea>
                </div>

                <div class="action-group">
                    <label>
                        <input type="checkbox" name="requires_cab_by_default" value="1" <?= ($editDeploymentType !== null && $editDeploymentType->requiresCabByDefault) ? 'checked' : '' ?>>
                        <?= _e('admin_templates.deployment_types.modal.opt_cab_default_fallback') ?>
                    </label>
                    <label>
                        <input type="checkbox" name="is_active" value="1" <?= ($editDeploymentType === null || $editDeploymentType->isActive) ? 'checked' : '' ?>>
                        <?= _e('admin_templates.common.active') ?>
                    </label>
                </div>

                <div class="action-group mt-md">
                    <button type="submit" class="btn btn-secondary">
                        <?= $editDeploymentType !== null ? _e('admin_templates.common.save_changes') : _e('admin_templates.deployment_types.modal.btn_create') ?>
                    </button>
                    <button type="button" class="btn btn-outline" data-modal-close="modal-deployment-type"><?= _e('admin_templates.common.cancel') ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
<?php else: ?>
    <!-- Reiter 1: Change-Vorlagen -->
    <div class="card" data-table-fullscreen-card="true" data-fs-key="admin_change_templates">
        <div class="card-body">
            <?php if (empty($templates)): ?>
                <div class="empty-state">
                    <p><?= _e('admin_templates.change_templates.index.empty') ?></p>
                    <?php if ($canManageChangeTemplates): ?>
                        <a href="/admin/change-templates/create" class="btn btn-outline btn-sm"><?= _e('admin_templates.change_templates.index.btn_create_first') ?></a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><?= _e('admin_templates.change_templates.index.th_name_slug') ?></th>
                                <th><?= _e('admin_templates.common.category') ?></th>
                                <th><?= _e('admin_templates.change_templates.index.th_default_cat_risk') ?></th>
                                <th><?= _e('admin_templates.change_templates.index.th_deployment_type') ?></th>
                                <th><?= _e('admin_templates.change_templates.index.th_approval_visibility') ?></th>
                                <th><?= _e('admin_templates.common.status') ?></th>
                                <th><?= _e('admin_templates.common.actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($templates as $tpl): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($tpl->name) ?></strong>
                                        <div class="text-muted text-sm"><code><?= e($tpl->slug) ?></code></div>
                                    </td>
                                    <td><?= e($tpl->category) ?></td>
                                    <td>
                                        <span class="badge <?= e($tpl->defaultChangeCategory->badgeClass()) ?>"><?= e($tpl->defaultChangeCategory->label()) ?></span>
                                        <span class="badge <?= e($tpl->defaultRiskLevel->badgeClass()) ?>"><?= e($tpl->defaultRiskLevel->label()) ?></span>
                                    </td>
                                    <td>
                                        <?= $tpl->defaultDeploymentTypeName !== null ? e($tpl->defaultDeploymentTypeName) : _e('admin_templates.change_templates.index.deployment_fallback') ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $tpl->requiresApproval ? 'badge-warning' : 'badge-success' ?>">
                                            <?= $tpl->requiresApproval ? _e('admin_templates.change_templates.index.badge_approval_cab') : _e('admin_templates.change_templates.index.badge_preauthorized') ?>
                                        </span>
                                        <?php if ($tpl->isPublic): ?>
                                            <span class="badge badge-info"><?= _e('admin_templates.change_templates.index.badge_end_users') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral"><?= _e('admin_templates.change_templates.index.badge_it_only') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $tpl->isActive ? 'badge-success' : 'badge-neutral' ?>">
                                            <?= $tpl->isActive ? _e('admin_templates.common.active') : _e('admin_templates.common.inactive') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($canManageChangeTemplates): ?>
                                            <div class="action-group">
                                                <a href="/admin/change-templates/<?= e($tpl->id) ?>/edit" class="btn btn-outline btn-sm"><?= _e('admin_templates.common.edit') ?></a>
                                                <form method="post" action="/admin/change-templates/<?= e($tpl->id) ?>/toggle" class="inline-form">
                                                    <?= \App\Core\Csrf::tokenField() ?>
                                                    <button type="submit" class="btn btn-ghost btn-sm"><?= $tpl->isActive ? _e('admin_templates.common.deactivate') : _e('admin_templates.common.activate') ?></button>
                                                </form>
                                                <form method="post" action="/admin/change-templates/<?= e($tpl->id) ?>/delete" class="inline-form" data-confirm="<?= _e('admin_templates.change_templates.index.delete_confirm') ?>">
                                                    <?= \App\Core\Csrf::tokenField() ?>
                                                    <button type="submit" class="btn btn-danger btn-sm"><?= _e('admin_templates.common.delete') ?></button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted"><?= _e('admin.common.read_only') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($templates);
                $tableFooterKey = 'admin_change_templates';
                require __DIR__ . '/../../partials/table_footer.php';
                ?>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
