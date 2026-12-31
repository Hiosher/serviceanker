<?php
declare(strict_types=1);
/**
 * @var \App\Models\SoftwareLicense $license
 * @var list<\App\Models\LicenseAssignment> $assignments
 * @var array{
 *     totalQuantity: int,
 *     assignedQuantity: int,
 *     availableQuantity: int,
 *     quotient: float,
 *     status: string
 * } $compliance
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\ConfigurationItem> $cis
 */
$pct = (int) min(100, $license->getUtilizationPercentage());
$fillClass = $license->isOverbooked()
    ? 'utilization-fill-danger'
    : ($license->getUtilizationPercentage() >= 90 ? 'utilization-fill-warning' : '');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/licenses" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.licenses.show.btn_back_sam') ?></a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('license.manage')): ?>
            <form method="post" action="/licenses/<?= (int) $license->id ?>/delete" data-confirm="<?= _e('cmdb.licenses.show.confirm_delete_msg') ?>" data-confirm-title="<?= _e('cmdb.licenses.show.confirm_delete_title') ?>" class="inline-form">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-outline text-danger btn-sm">
                    <?= svg_icon('trash') ?> <?= _e('cmdb.common.btn_delete') ?>
                </button>
            </form>
            <a href="/licenses/<?= (int) $license->id ?>/edit" class="btn btn-primary btn-sm">
                <?= svg_icon('edit') ?> <?= _e('cmdb.common.btn_edit') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <div class="text-muted"><?= e($license->publisher) ?></div>
            </div>
            <span class="badge badge-neutral">
                <?= e($license->licenseModel->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt><?= _e('cmdb.licenses.show.meta_model') ?></dt>
                <dd><?= e($license->licenseModel->label()) ?></dd>

                <dt><?= _e('cmdb.licenses.show.meta_contract') ?></dt>
                <dd>
                    <?php if ($license->contractId): ?>
                        <a href="/contracts/<?= (int) $license->contractId ?>" class="text-bold">
                            <?= e($license->contractNumber ?? __('cmdb.common.contract_fallback_id', ['id' => (int) $license->contractId])) ?> – <?= e($license->contractTitle ?? '') ?>
                        </a>
                    <?php else: ?>
                        <span class="text-muted"><?= _e('cmdb.licenses.show.no_contract_linked') ?></span>
                    <?php endif; ?>
                </dd>

                <dt><?= _e('cmdb.licenses.show.meta_expiry') ?></dt>
                <dd>
                    <?= $license->expiryDate ? e(format_date($license->expiryDate)) : '<span class="text-muted">' . _e('cmdb.common.label_unlimited') . '</span>' ?>
                </dd>

                <dt><?= _e('cmdb.licenses.show.meta_created_at') ?></dt>
                <dd><?= e(format_datetime($license->createdAt)) ?></dd>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <h3><?= _e('cmdb.licenses.show.compliance_title') ?></h3>
            <?php if ($license->isExpired()): ?>
                <span class="badge badge-danger"><?= _e('cmdb.licenses.index.status_expired') ?></span>
            <?php elseif ($license->isOverbooked()): ?>
                <span class="badge badge-danger"><?= _e('cmdb.licenses.show.badge_underlicensed') ?></span>
            <?php elseif ($compliance['assignedQuantity'] === $compliance['totalQuantity']): ?>
                <span class="badge badge-warning"><?= _e('cmdb.licenses.show.badge_full') ?></span>
            <?php elseif ($license->isExpiringSoon(30) || $license->getUtilizationPercentage() >= 90.0): ?>
                <span class="badge badge-warning"><?= _e('cmdb.licenses.index.status_warning') ?></span>
            <?php else: ?>
                <span class="badge badge-success"><?= _e('cmdb.licenses.show.badge_compliant') ?></span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div>
                <div class="flex-between">
                    <span class="text-bold"><?= _e('cmdb.licenses.show.utilization_summary', [
                        'assigned' => (int) $compliance['assignedQuantity'],
                        'total'    => (int) $compliance['totalQuantity'],
                    ]) ?></span>
                    <span class="text-mono text-bold"><?= (int) $license->getUtilizationPercentage() ?>%</span>
                </div>
                <div class="utilization-bar utilization-bar-lg mt-lg">
                    <div class="utilization-fill <?= $fillClass ?>" style="width: <?= $pct ?>%;"></div>
                </div>
            </div>

            <div class="sam-compliance-grid">
                <div class="sam-compliance-stat">
                    <small class="text-muted"><?= _e('cmdb.licenses.show.stat_acquired') ?></small>
                    <div class="sam-stat-value"><?= (int) $compliance['totalQuantity'] ?></div>
                </div>
                <div class="sam-compliance-stat">
                    <small class="text-muted"><?= _e('cmdb.licenses.show.stat_assigned') ?></small>
                    <div class="sam-stat-value"><?= (int) $compliance['assignedQuantity'] ?></div>
                </div>
                <div class="sam-compliance-stat">
                    <small class="text-muted"><?= _e('cmdb.licenses.show.stat_available') ?></small>
                    <div class="sam-stat-value <?= $compliance['availableQuantity'] < 0 ? 'text-danger' : 'text-success' ?>">
                        <?= (int) $compliance['availableQuantity'] ?>
                    </div>
                </div>
            </div>

            <?php if ($license->isExpired()): ?>
                <div class="alert alert-error mt-lg mb-none">
                    <strong><?= _e('cmdb.licenses.show.expired_warn_prefix') ?></strong> <?= _e('cmdb.licenses.show.expired_warn_text', ['date' => format_date($license->expiryDate)]) ?>
                </div>
            <?php endif; ?>

            <?php if ($license->isOverbooked()): ?>
                <div class="alert alert-error mt-lg mb-none">
                    <strong><?= _e('cmdb.licenses.show.overbooked_warn_prefix') ?></strong> <?= _e('cmdb.licenses.show.overbooked_warn_text', ['count' => (int) abs($compliance['availableQuantity'])]) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="license_assignments">
    <div class="card-header flex-between">
        <h3><?= _e('cmdb.licenses.show.assignments_heading', ['count' => count($assignments)]) ?></h3>
        <?php $canAssignLicense = \App\Core\Session::hasPermission('license.assign') && !is_revisor(); ?>
        <?php if ($canAssignLicense): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-assign-license">
                <?= svg_icon('plus') ?> <?= _e('cmdb.licenses.show.btn_assign') ?>
            </button>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.licenses.show.assign_col_type') ?></th>
                    <th><?= _e('cmdb.licenses.show.assign_col_target') ?></th>
                    <th><?= _e('cmdb.licenses.show.assign_col_details') ?></th>
                    <th><?= _e('cmdb.licenses.show.assign_col_date') ?></th>
                    <?php if ($canAssignLicense): ?>
                        <th class="text-right"><?= _e('cmdb.common.label_action') ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr>
                        <td colspan="<?= $canAssignLicense ? 5 : 4 ?>" class="empty-cell"><?= _e('cmdb.licenses.show.assignments_empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($assignments as $a): ?>
                        <tr>
                            <td>
                                <span class="badge <?= $a->isUserAssignment() ? 'badge-primary' : 'badge-neutral' ?>">
                                    <?= $a->isUserAssignment() ? _e('cmdb.licenses.show.target_type_user') : _e('cmdb.licenses.show.target_type_ci') ?>
                                </span>
                            </td>
                            <td>
                                <strong><?= e($a->getTargetLabel()) ?></strong>
                            </td>
                            <td>
                                <?php if ($a->isUserAssignment()): ?>
                                    <small class="text-muted"><?= e($a->userEmail ?? '–') ?></small>
                                <?php else: ?>
                                    <a href="/cmdb/<?= (int) $a->ciItemId ?>" class="text-mono">
                                        <?= e($a->ciNumber ?? __('cmdb.common.ci_fallback_id', ['id' => (int) $a->ciItemId])) ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td><?= e(format_datetime($a->assignedAt)) ?></td>
                            <?php if ($canAssignLicense): ?>
                                <td class="text-right">
                                    <form method="post" action="/licenses/<?= (int) $license->id ?>/unassign" class="inline-form" data-confirm="<?= _e('cmdb.licenses.show.confirm_unassign_msg') ?>" data-confirm-title="<?= _e('cmdb.licenses.show.confirm_unassign_title') ?>">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="assignment_id" value="<?= (int) $a->id ?>">
                                        <button type="submit" class="btn btn-link text-danger btn-xs p-none"><?= _e('cmdb.licenses.show.btn_revoke') ?></button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($assignments);
    $tableFooterKey = 'license_assignments';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<?php if ($canAssignLicense): ?>
<div id="modal-assign-license" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('cmdb.licenses.show.modal_assign_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-assign-license" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/licenses/<?= (int) $license->id ?>/assign" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-none">
                <label><?= _e('cmdb.licenses.show.modal_target_type') ?></label>
                <div class="radio-inline-group">
                    <label class="radio-inline-label">
                        <input type="radio" name="target_type" value="user" checked>
                        <?= _e('cmdb.licenses.show.modal_target_user') ?>
                    </label>
                    <label class="radio-inline-label">
                        <input type="radio" name="target_type" value="ci">
                        <?= _e('cmdb.licenses.show.modal_target_ci') ?>
                    </label>
                </div>
            </div>

            <div class="form-group mb-none" id="group-user">
                <label for="assign_user_id"><?= _e('cmdb.licenses.show.modal_select_user') ?></label>
                <select id="assign_user_id" name="user_id" class="form-control" data-searchable="true">
                    <option value=""><?= _e('cmdb.licenses.show.modal_select_user_ph') ?></option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u->id ?>">
                            <?= e($u->fullName()) ?> (<?= e($u->email) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none" id="group-ci" style="display:none;">
                <label for="assign_ci_item_id"><?= _e('cmdb.licenses.show.modal_select_ci') ?></label>
                <select id="assign_ci_item_id" name="ci_item_id" class="form-control" data-searchable="true">
                    <option value=""><?= _e('cmdb.licenses.show.modal_select_ci_ph') ?></option>
                    <?php foreach ($cis as $c): ?>
                        <option value="<?= (int) $c->id ?>">
                            <?= e($c->ciNumber) ?> – <?= e($c->name) ?> (<?= e($c->type->label()) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-assign-license"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.licenses.show.btn_assign_submit') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
