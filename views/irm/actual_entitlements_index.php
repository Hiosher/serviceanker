<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\IrmTargetSystemSnapshot> $snapshots
 * @var list<\App\Models\IrmTargetImportTemplate> $templates
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var int|null $ciId
 * @var bool|null $isSystemAdmin
 * @var \App\Models\IrmProvisioningConnector|null $internalConnector
 */
$isSystemAdmin = (bool) ($isSystemAdmin ?? false);
$internalConnector = $internalConnector ?? null;
$canManage = !is_revisor() && (
    \App\Core\Session::hasPermission('irm.target_systems.import')
    || \App\Core\Session::hasPermission('irm.admin')
);
$canStartRecert = !is_revisor() && (
    \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('irm.admin')
);
$canViewCertifications = \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('irm.audit.view')
    || is_revisor();
$canViewEntitlements = \App\Core\Session::hasPermission('irm.ci.manage_entitlements')
    || \App\Core\Session::hasPermission('irm.audit.view');
$snapshotTotalCount = isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($snapshots);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <nav class="data-tabs-nav mb-none" aria-label="<?= _e('irm.actual_index.tabs_aria') ?>">
            <a href="/irm/actual-entitlements" class="data-tab-link active">
                <?= svg_icon('database') ?> <?= _e('irm.actual_index.tab_snapshots', ['count' => $snapshotTotalCount]) ?>
            </a>
            <a href="/irm/actual-entitlements/templates" class="data-tab-link">
                <?= svg_icon('file-text') ?> <?= _e('irm.actual_index.tab_templates', ['count' => count($templates)]) ?>
            </a>
        </nav>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canViewCertifications): ?>
            <a href="/irm/certification" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_certifications') ?></a>
        <?php endif; ?>
        <?php if ($canViewEntitlements): ?>
            <a href="/irm/entitlements" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_blueprints') ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if ($canManage): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h2 class="irm-heading-icon">
            <?= svg_icon('upload') ?> <?= _e('irm.actual_index.upload_heading') ?>
        </h2>
    </div>
    <div class="card-body">
        <form method="POST" action="/irm/actual-entitlements/upload" enctype="multipart/form-data" class="irm-upload-grid">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-none">
                <label for="ci_id"><?= _e('irm.common.ci_required') ?></label>
                <select id="ci_id" name="ci_id" class="form-control" required>
                    <option value=""><?= _e('irm.common.select_ci') ?></option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $ciId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="import_template_id"><?= _e('irm.actual_index.field_template') ?></label>
                <select id="import_template_id" name="import_template_id" class="form-control">
                    <option value=""><?= _e('irm.actual_index.template_auto') ?></option>
                    <?php foreach ($templates as $tmpl): ?>
                        <option value="<?= (int) $tmpl->id ?>">
                            <?= e($tmpl->name) ?> <?= $tmpl->ciName ? '(' . e($tmpl->ciName) . ')' : _e('irm.actual_index.template_global_suffix') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="name"><?= _e('irm.actual_index.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" placeholder="<?= _e('irm.actual_index.field_name_ph') ?>" required>
            </div>

            <div class="form-group mb-none">
                <label for="snapshot_date"><?= _e('irm.actual_index.field_snapshot_date') ?></label>
                <input type="date" id="snapshot_date" name="snapshot_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
            </div>

            <div class="form-group mb-none">
                <label for="csv_file"><?= _e('irm.actual_index.field_csv_file') ?></label>
                <input type="file" id="csv_file" name="csv_file" class="form-control" accept=".csv,text/csv,text/plain" required>
            </div>

            <div>
                <button type="submit" class="btn btn-primary irm-btn-block">
                    <?= svg_icon('upload') ?> <?= _e('irm.actual_index.btn_import') ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($isSystemAdmin): ?>
<div class="card mb-lg" id="live-serviceanker-snapshot">
    <div class="card-header flex-between">
        <h2 class="irm-heading-icon">
            <?= svg_icon('anchor') ?> <?= _e('irm.actual_index.live_heading') ?>
        </h2>
        <?php if ($internalConnector !== null && $internalConnector->ciId !== null): ?>
            <span class="badge badge-info">
                <?= _e('irm.actual_index.live_ci_badge', ['ci' => (string) ($internalConnector->ciName ?? ('#' . $internalConnector->ciId))]) ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($internalConnector !== null && $internalConnector->ciId !== null): ?>
            <form method="POST" action="/irm/actual-entitlements/live-serviceanker" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="live_snap_name"><?= _e('irm.actual_index.field_name') ?></label>
                        <input type="text"
                               id="live_snap_name"
                               name="name"
                               class="form-control"
                               placeholder="<?= _e('irm.actual_index.live_name_ph') ?>"
                               required>
                    </div>
                    <div class="form-group mb-none">
                        <label for="live_snap_date"><?= _e('irm.actual_index.field_snapshot_date') ?></label>
                        <input type="date"
                               id="live_snap_date"
                               name="snapshot_date"
                               class="form-control"
                               value="<?= e(date('Y-m-d')) ?>"
                               required>
                    </div>
                </div>

                <div class="form-group mb-none">
                    <label><?= _e('irm.actual_index.live_scope_label') ?></label>
                    <div class="inline-cluster gap-md">
                        <label class="irm-checkbox-label">
                            <input type="checkbox" name="include_roles" value="1" checked>
                            <span><?= _e('irm.actual_index.live_scope_roles') ?></span>
                        </label>
                        <label class="irm-checkbox-label">
                            <input type="checkbox" name="include_service_centers" value="1" checked>
                            <span><?= _e('irm.actual_index.live_scope_centers') ?></span>
                        </label>
                        <label class="irm-checkbox-label">
                            <input type="checkbox" name="include_custom_groups" value="1" checked>
                            <span><?= _e('irm.actual_index.live_scope_groups') ?></span>
                        </label>
                        <label class="irm-checkbox-label">
                            <input type="checkbox" name="include_inactive_users" value="1">
                            <span><?= _e('irm.actual_index.live_include_inactive') ?></span>
                        </label>
                    </div>
                </div>

                <div class="form-actions-end">
                    <button type="submit" class="btn btn-secondary">
                        <?= svg_icon('database') ?> <?= _e('irm.actual_index.live_btn_capture') ?>
                    </button>
                </div>
            </form>
        <?php else: ?>
            <div class="flex-between gap-md">
                <span class="text-muted"><?= _e('irm.actual_index.live_unbound_hint') ?></span>
                <a href="/irm/entitlements/connectors" class="btn btn-sm btn-outline">
                    <?= svg_icon('plug') ?> <?= _e('irm.actual_index.live_btn_configure') ?>
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-header flex-between">
        <h2><?= _e('irm.actual_index.list_heading', ['count' => $snapshotTotalCount]) ?></h2>
        <?php if (!empty($cis)): ?>
            <form method="GET" action="/irm/actual-entitlements" class="irm-filter-inline">
                <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
                    <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
                <?php endif; ?>
                <select name="ci_id" class="form-control irm-select-compact" data-submit-on-change="true">
                    <option value=""><?= _e('irm.actual_index.filter_all_cis') ?></option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $ciId === $ci->id ? 'selected' : '' ?>><?= e($ci->name) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($ciId !== null): ?>
                    <a href="/irm/actual-entitlements" class="btn btn-xs btn-outline"><?= _e('irm.common.btn_reset') ?></a>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.common.col_ci') ?></th>
                    <th><?= _e('irm.actual_index.col_name') ?></th>
                    <th><?= _e('irm.actual_index.col_snapshot_date') ?></th>
                    <th><?= _e('irm.actual_index.col_filename') ?></th>
                    <th class="text-right"><?= _e('irm.actual_index.col_records') ?></th>
                    <th class="text-right"><?= _e('irm.actual_index.col_matched_users') ?></th>
                    <th class="text-right"><?= _e('irm.actual_index.col_orphans') ?></th>
                    <th><?= _e('irm.actual_index.col_imported_by') ?></th>
                    <th class="irm-col-actions"><?= _e('irm.common.col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($snapshots)): ?>
                    <tr>
                        <td colspan="9" class="empty-cell">
                            <?= _e('irm.actual_index.empty') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($snapshots as $snap): ?>
                        <tr>
                            <td>
                                <strong><?= e($snap->ciName) ?></strong>
                            </td>
                            <td>
                                <a href="/irm/actual-entitlements/<?= (int) $snap->id ?>" class="irm-link-strong">
                                    <?= e($snap->name) ?>
                                </a>
                                <?php if ($snap->templateName): ?>
                                    <div class="text-muted irm-subtext"><?= _e('irm.actual_index.template_prefix', ['name' => $snap->templateName]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($snap->snapshotDate) ?></td>
                            <td><code class="text-mono irm-code-sm"><?= e($snap->filename) ?></code></td>
                            <td class="text-right"><strong><?= e(format_number($snap->totalRecords)) ?></strong></td>
                            <td class="text-right">
                                <span class="badge badge-success"><?= (int) $snap->matchedUsersCount ?></span>
                            </td>
                            <td class="text-right">
                                <?php if ($snap->unmatchedUsersCount > 0): ?>
                                    <span class="badge badge-danger"><?= _e('irm.actual_index.badge_orphan', ['count' => $snap->unmatchedUsersCount]) ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">0</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($snap->importedByName ?? __('irm.common.system_fallback')) ?>
                                <div class="text-muted irm-subtext-xs"><?= e(format_datetime($snap->createdAt)) ?></div>
                            </td>
                            <td class="text-right">
                                <div class="action-group">
                                    <a href="/irm/actual-entitlements/<?= (int) $snap->id ?>" class="btn btn-xs btn-outline" title="<?= _e('irm.actual_index.btn_view_title') ?>">
                                        <?= svg_icon('eye') ?> <?= _e('irm.actual_index.btn_view') ?>
                                    </a>
                                    <?php if ($canStartRecert): ?>
                                        <a href="/irm/certification?ci_id=<?= (int) $snap->ciId ?>&amp;snapshot_id=<?= (int) $snap->id ?>&amp;type=soll_ist" class="btn btn-xs btn-secondary" title="<?= _e('irm.actual_index.btn_recertify_title') ?>">
                                            <?= svg_icon('check-circle') ?> <?= _e('irm.actual_index.btn_recertify') ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($canManage): ?>
                                        <form method="POST" action="/irm/actual-entitlements/<?= (int) $snap->id ?>/delete" data-confirm="<?= _e('irm.actual_index.delete_confirm') ?>" data-confirm-title="<?= _e('irm.actual_index.delete_confirm_title') ?>" data-confirm-type="danger" data-confirm-btn="<?= _e('irm.common.btn_delete') ?>" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-xs btn-outline text-danger" title="<?= _e('irm.actual_index.delete_confirm_title') ?>">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($snapshots); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
