<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\IrmTargetImportTemplate> $templates
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var int|null $ciId
 */
$canManage = !is_revisor() && (
    \App\Core\Session::hasPermission('irm.target_systems.import')
    || \App\Core\Session::hasPermission('irm.admin')
);
$csrfToken = \App\Core\Session::getCsrfToken();
?>
<div data-irm-templates-root="true">
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <nav class="data-tabs-nav mb-none" aria-label="<?= _e('irm.actual_index.tabs_aria') ?>">
            <a href="/irm/actual-entitlements" class="data-tab-link">
                <?= svg_icon('database') ?> <?= _e('irm.actual_templates.tab_snapshots') ?>
            </a>
            <a href="/irm/actual-entitlements/templates" class="data-tab-link active">
                <?= svg_icon('file-text') ?> <?= _e('irm.actual_index.tab_templates', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($templates)]) ?>
            </a>
        </nav>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> <?= _e('irm.actual_templates.btn_back_snapshots') ?>
        </a>
    </div>
</div>

<?php if ($canManage): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h2 class="irm-heading-icon">
            <?= svg_icon('plus') ?> <?= _e('irm.actual_templates.create_heading') ?>
        </h2>
    </div>
    <div class="card-body">
        <form method="POST" action="/irm/actual-entitlements/templates">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="irm-template-grid-3">
                <div class="form-group mb-none">
                    <label for="name"><?= _e('irm.actual_templates.field_name') ?></label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="<?= _e('irm.actual_templates.field_name_ph') ?>" required>
                </div>

                <div class="form-group mb-none">
                    <label for="ci_id"><?= _e('irm.actual_templates.field_ci') ?></label>
                    <select id="ci_id" name="ci_id" class="form-control">
                        <option value=""><?= _e('irm.actual_templates.field_ci_global') ?></option>
                        <?php foreach ($cis as $ci): ?>
                            <option value="<?= (int) $ci->id ?>"><?= e($ci->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none">
                    <label for="delimiter"><?= _e('irm.actual_templates.field_delimiter') ?></label>
                    <select id="delimiter" name="delimiter" class="form-control">
                        <option value=";"><?= _e('irm.actual_templates.delimiter_semicolon') ?></option>
                        <option value=","><?= _e('irm.actual_templates.delimiter_comma') ?></option>
                        <option value="&#9;"><?= _e('irm.actual_templates.delimiter_tab') ?></option>
                    </select>
                </div>
            </div>

            <div class="irm-mapping-panel">
                <div>
                    <h3 class="irm-mapping-col-title"><?= _e('irm.actual_templates.section_user_mapping') ?></h3>
                    <div class="form-group">
                        <label for="user_mapping_field"><?= _e('irm.actual_templates.field_user_id') ?></label>
                        <select id="user_mapping_field" name="user_mapping_field" class="form-control">
                            <?php foreach (\App\Enums\IrmUserMappingField::cases() as $f): ?>
                                <option value="<?= e($f->value) ?>"><?= e($f->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="user_column_name"><?= _e('irm.actual_templates.field_column_name') ?></label>
                        <input type="text" id="user_column_name" name="user_column_name" class="form-control" value="email" placeholder="<?= _e('irm.actual_templates.field_user_col_ph') ?>" required>
                    </div>
                </div>

                <div>
                    <h3 class="irm-mapping-col-title"><?= _e('irm.actual_templates.section_entitlement_mapping') ?></h3>
                    <div class="form-group">
                        <label for="entitlement_mapping_field"><?= _e('irm.actual_templates.field_entitlement_id') ?></label>
                        <select id="entitlement_mapping_field" name="entitlement_mapping_field" class="form-control">
                            <?php foreach (\App\Enums\IrmEntitlementMappingField::cases() as $f): ?>
                                <option value="<?= e($f->value) ?>"><?= e($f->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="entitlement_column_name"><?= _e('irm.actual_templates.field_column_name') ?></label>
                        <input type="text" id="entitlement_column_name" name="entitlement_column_name" class="form-control" value="entitlement" placeholder="<?= _e('irm.actual_templates.field_entitlement_col_ph') ?>" required>
                    </div>
                </div>
            </div>

            <div class="irm-template-grid-3">
                <div class="form-group mb-none">
                    <label for="account_name_column"><?= _e('irm.actual_templates.field_account_name_col') ?></label>
                    <input type="text" id="account_name_column" name="account_name_column" class="form-control" placeholder="<?= _e('irm.actual_templates.field_account_name_col_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="account_status_column"><?= _e('irm.actual_templates.field_account_status_col') ?></label>
                    <input type="text" id="account_status_column" name="account_status_column" class="form-control" placeholder="<?= _e('irm.actual_templates.field_account_status_col_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="valid_until_column"><?= _e('irm.actual_templates.field_valid_until_col') ?></label>
                    <input type="text" id="valid_until_column" name="valid_until_column" class="form-control" placeholder="<?= _e('irm.actual_templates.field_valid_until_col_ph') ?>">
                </div>
            </div>

            <div class="form-group irm-template-desc-group mb-none">
                <label for="description"><?= _e('irm.actual_templates.field_description') ?></label>
                <input type="text" id="description" name="description" class="form-control" placeholder="<?= _e('irm.actual_templates.field_description_ph') ?>">
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('save') ?> <?= _e('irm.actual_templates.btn_save') ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php $tplViewportEnabled = !$canManage; ?>
<div class="card<?= table_viewport_class($pagination ?? null, $tplViewportEnabled) ?>"<?= table_viewport_attrs($pagination ?? null, $tplViewportEnabled) ?><?= !$tplViewportEnabled ? ' data-table-fullscreen-card="true" data-fs-key="irm_actual_templates"' : '' ?>>
    <div class="card-header">
        <h2><?= _e('irm.actual_templates.list_heading', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($templates)]) ?></h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.actual_templates.col_name') ?></th>
                    <th><?= _e('irm.actual_templates.col_ci') ?></th>
                    <th><?= _e('irm.actual_templates.col_delimiter') ?></th>
                    <th><?= _e('irm.actual_templates.section_user_mapping') ?></th>
                    <th><?= _e('irm.actual_templates.section_entitlement_mapping') ?></th>
                    <th class="text-right"><?= _e('irm.common.col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($templates)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell">
                            <?= _e('irm.actual_templates.empty') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($templates as $tmpl): ?>
                        <tr>
                            <td>
                                <strong><?= e($tmpl->name) ?></strong>
                                <?php if ($tmpl->description): ?>
                                    <div class="text-muted irm-subtext"><?= e($tmpl->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($tmpl->ciName ?? __('irm.actual_templates.global_all_apps')) ?></td>
                            <td><code class="text-mono"><?= e($tmpl->delimiter === "\t" ? __('irm.actual_templates.delimiter_tab_short') : $tmpl->delimiter) ?></code></td>
                            <td>
                                <span class="badge badge-neutral"><?= e($tmpl->userMappingField->label()) ?></span>
                                <div class="text-muted irm-subtext"><?= _e('irm.actual_templates.column_label') ?> <code class="text-mono"><?= e($tmpl->userColumnName) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= e($tmpl->entitlementMappingField->label()) ?></span>
                                <div class="text-muted irm-subtext"><?= _e('irm.actual_templates.column_label') ?> <code class="text-mono"><?= e($tmpl->entitlementColumnName) ?></code></div>
                            </td>
                            <td class="text-right">
                                <?php if ($canManage): ?>
                                    <?php
                                    $tmplPayload = json_encode([
                                        'id'                        => (int) $tmpl->id,
                                        'name'                      => $tmpl->name,
                                        'description'               => $tmpl->description ?? '',
                                        'ci_id'                     => $tmpl->ciId !== null ? (string) $tmpl->ciId : '',
                                        'delimiter'                 => $tmpl->delimiter,
                                        'user_mapping_field'        => $tmpl->userMappingField->value,
                                        'user_column_name'          => $tmpl->userColumnName,
                                        'entitlement_mapping_field' => $tmpl->entitlementMappingField->value,
                                        'entitlement_column_name'   => $tmpl->entitlementColumnName,
                                        'account_name_column'       => $tmpl->accountNameColumn ?? '',
                                        'account_status_column'     => $tmpl->accountStatusColumn ?? '',
                                        'valid_until_column'        => $tmpl->validUntilColumn ?? '',
                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                    ?>
                                    <div class="action-group">
                                        <button type="button"
                                                class="btn btn-xs btn-outline"
                                                data-irm-template-edit="true"
                                                data-template-payload="<?= e((string) $tmplPayload) ?>">
                                            <?= svg_icon('edit') ?> <?= _e('irm.common.btn_edit') ?>
                                        </button>
                                        <form method="POST" action="/irm/actual-entitlements/templates/<?= (int) $tmpl->id ?>/delete" data-confirm="<?= _e('irm.actual_templates.delete_confirm') ?>" data-confirm-title="<?= _e('irm.actual_templates.delete_confirm_title') ?>" data-confirm-type="danger" data-confirm-btn="<?= _e('irm.common.btn_delete') ?>" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <button type="submit" class="btn btn-xs btn-outline text-danger" title="<?= _e('irm.actual_templates.delete_confirm_title') ?>">
                                                <?= svg_icon('trash') ?> <?= _e('irm.common.btn_delete') ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($templates);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<?php if ($canManage): ?>
<div id="modal-edit-target-template" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="editTargetTemplateModalTitle">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 id="editTargetTemplateModalTitle" class="mt-none mb-none"><?= _e('irm.actual_templates.modal_edit_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-edit-target-template" aria-label="<?= _e('irm.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <form id="irm-template-edit-form" method="POST" action="/irm/actual-entitlements/templates/0" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="irm-template-grid-3">
                <div class="form-group mb-none">
                    <label for="edit_tmpl_name"><?= _e('irm.actual_templates.field_name') ?></label>
                    <input type="text" id="edit_tmpl_name" name="name" class="form-control" required>
                </div>

                <div class="form-group mb-none">
                    <label for="edit_tmpl_ci_id"><?= _e('irm.actual_templates.field_ci') ?></label>
                    <select id="edit_tmpl_ci_id" name="ci_id" class="form-control">
                        <option value=""><?= _e('irm.actual_templates.field_ci_global') ?></option>
                        <?php foreach ($cis as $ci): ?>
                            <option value="<?= (int) $ci->id ?>"><?= e($ci->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none">
                    <label for="edit_tmpl_delimiter"><?= _e('irm.actual_templates.field_delimiter') ?></label>
                    <select id="edit_tmpl_delimiter" name="delimiter" class="form-control">
                        <option value=";"><?= _e('irm.actual_templates.delimiter_semicolon') ?></option>
                        <option value=","><?= _e('irm.actual_templates.delimiter_comma') ?></option>
                        <option value="&#9;"><?= _e('irm.actual_templates.delimiter_tab') ?></option>
                    </select>
                </div>
            </div>

            <div class="irm-mapping-panel">
                <div>
                    <h4 class="irm-mapping-col-title"><?= _e('irm.actual_templates.section_user_mapping') ?></h4>
                    <div class="form-group">
                        <label for="edit_tmpl_user_mapping_field"><?= _e('irm.actual_templates.field_user_id') ?></label>
                        <select id="edit_tmpl_user_mapping_field" name="user_mapping_field" class="form-control">
                            <?php foreach (\App\Enums\IrmUserMappingField::cases() as $f): ?>
                                <option value="<?= e($f->value) ?>"><?= e($f->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="edit_tmpl_user_column_name"><?= _e('irm.actual_templates.field_column_name') ?></label>
                        <input type="text" id="edit_tmpl_user_column_name" name="user_column_name" class="form-control" required>
                    </div>
                </div>

                <div>
                    <h4 class="irm-mapping-col-title"><?= _e('irm.actual_templates.section_entitlement_mapping') ?></h4>
                    <div class="form-group">
                        <label for="edit_tmpl_entitlement_mapping_field"><?= _e('irm.actual_templates.field_entitlement_id') ?></label>
                        <select id="edit_tmpl_entitlement_mapping_field" name="entitlement_mapping_field" class="form-control">
                            <?php foreach (\App\Enums\IrmEntitlementMappingField::cases() as $f): ?>
                                <option value="<?= e($f->value) ?>"><?= e($f->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="edit_tmpl_entitlement_column_name"><?= _e('irm.actual_templates.field_column_name') ?></label>
                        <input type="text" id="edit_tmpl_entitlement_column_name" name="entitlement_column_name" class="form-control" required>
                    </div>
                </div>
            </div>

            <div class="irm-template-grid-3">
                <div class="form-group mb-none">
                    <label for="edit_tmpl_account_name_column"><?= _e('irm.actual_templates.field_account_name_col') ?></label>
                    <input type="text" id="edit_tmpl_account_name_column" name="account_name_column" class="form-control">
                </div>
                <div class="form-group mb-none">
                    <label for="edit_tmpl_account_status_column"><?= _e('irm.actual_templates.field_account_status_col') ?></label>
                    <input type="text" id="edit_tmpl_account_status_column" name="account_status_column" class="form-control">
                </div>
                <div class="form-group mb-none">
                    <label for="edit_tmpl_valid_until_column"><?= _e('irm.actual_templates.field_valid_until_col') ?></label>
                    <input type="text" id="edit_tmpl_valid_until_column" name="valid_until_column" class="form-control">
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="edit_tmpl_description"><?= _e('irm.actual_templates.field_description') ?></label>
                <input type="text" id="edit_tmpl_description" name="description" class="form-control" placeholder="<?= _e('irm.actual_templates.field_description_ph') ?>">
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-edit-target-template"><?= _e('irm.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-secondary"><?= svg_icon('save') ?> <?= _e('irm.actual_templates.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
