<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\IrmEntitlement> $entitlements
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var int|null $selectedCiId
 * @var list<\App\Enums\IrmRiskLevel> $riskLevels
 * @var list<\App\Enums\IrmProvisioningType> $provTypes
 */
$canManage = !is_revisor() && (
    \App\Core\Session::hasPermission('irm.entitlements.manage')
    || \App\Core\Session::hasPermission('irm.admin')
);
$canViewPositions = \App\Core\Session::hasPermission('irm.positions.manage')
    || \App\Core\Session::hasPermission('irm.audit.view')
    || \App\Core\Session::hasPermission('system.settings');
$canViewQueue = \App\Core\Session::hasPermission('irm.fulfillment.process')
    || \App\Core\Session::hasPermission('irm.audit.view');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('irm.entitlements.count_badge', ['count' => count($entitlements)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canViewPositions): ?>
            <a href="/irm/positions" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_positions') ?></a>
        <?php endif; ?>
        <?php if ($canViewQueue): ?>
            <a href="/irm/queue" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_queue') ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="GET" action="/irm/entitlements" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="ci_filter"><?= _e('irm.common.col_ci') ?></label>
            <select id="ci_filter" name="ci_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('irm.entitlements.filter_all_cis') ?></option>
                <?php foreach ($cis as $ci): ?>
                    <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                        <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('irm.common.btn_filter') ?></button>
            <?php if ($selectedCiId !== null): ?>
                <a href="/irm/entitlements" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">

    <?php if ($canManage): ?>
    <div class="irm-card-section-surface">
        <h3 class="irm-section-title"><?= _e('irm.entitlements.create_heading') ?></h3>
        <form method="POST" action="/irm/entitlements" class="irm-inline-create-grid">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group mb-0">
                <label for="ci_id"><?= _e('irm.common.ci_required') ?></label>
                <select id="ci_id" name="ci_id" class="form-control" required>
                    <option value=""><?= _e('irm.entitlements.select_ci') ?></option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0">
                <label for="name"><?= _e('irm.entitlements.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" placeholder="<?= _e('irm.entitlements.field_name_ph') ?>" required>
            </div>
            <div class="form-group mb-0">
                <label for="identifier"><?= _e('irm.entitlements.field_identifier') ?></label>
                <input type="text" id="identifier" name="identifier" class="form-control" placeholder="<?= _e('irm.entitlements.field_identifier_ph') ?>" required>
            </div>
            <div class="form-group mb-0">
                <label for="risk_level"><?= _e('irm.common.col_risk_level') ?></label>
                <select id="risk_level" name="risk_level" class="form-control">
                    <?php foreach ($riskLevels as $rl): ?>
                        <option value="<?= e($rl->value) ?>"><?= e($rl->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0">
                <label for="provisioning_type"><?= _e('irm.common.col_provisioning_type') ?></label>
                <select id="provisioning_type" name="provisioning_type" class="form-control">
                    <?php foreach ($provTypes as $pt): ?>
                        <option value="<?= e($pt->value) ?>"><?= e($pt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0">
                <label for="provisioning_target"><?= _e('irm.entitlements.field_target') ?></label>
                <input type="text" id="provisioning_target" name="provisioning_target" class="form-control" placeholder="<?= _e('irm.entitlements.field_target_ph') ?>">
            </div>
            <div>
                <button type="submit" class="btn btn-primary irm-btn-block"><?= _e('irm.common.btn_create') ?></button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.common.col_ci') ?></th>
                    <th><?= _e('irm.common.col_entitlement') ?></th>
                    <th><?= _e('irm.common.col_technical_id') ?></th>
                    <th><?= _e('irm.common.col_risk') ?></th>
                    <th><?= _e('irm.common.col_provisioning') ?></th>
                    <th><?= _e('irm.entitlements.col_positions') ?></th>
                    <th><?= _e('irm.entitlements.col_active_holders') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entitlements)): ?>
                    <tr>
                        <td colspan="7" class="empty-cell"><?= _e('irm.entitlements.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($entitlements as $e): ?>
                        <tr>
                            <td><strong><?= e($e->ciName ?? '–') ?></strong></td>
                            <td>
                                <strong><?= e($e->name) ?></strong>
                                <?php if ($e->description): ?>
                                    <div class="text-muted irm-subtext"><?= e($e->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><code class="text-mono"><?= e($e->identifier) ?></code></td>
                            <td>
                                <span class="badge <?= e($e->riskLevel->badgeClass()) ?>">
                                    <?= e($e->riskLevel->label()) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $e->isAutoProvisionable ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= e($e->provisioningType->label()) ?>
                                </span>
                                <?php if ($e->provisioningTarget): ?>
                                    <div class="text-muted text-mono irm-subtext-xs"><?= e($e->provisioningTarget) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= _e('irm.positions_index.count_badge', ['count' => (int) ($e->assignedPositionsCount ?? 0)]) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= ($e->activeUsersCount ?? 0) > 0 ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= _e('irm.entitlements.users_badge', ['count' => (int) ($e->activeUsersCount ?? 0)]) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
