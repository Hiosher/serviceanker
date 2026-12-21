<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\IrmProvisioningQueueItem> $items
 * @var string|null $selectedStatus
 * @var list<\App\Enums\IrmQueueStatus> $statuses
 */
$canManage = !is_revisor() && (
    \App\Core\Session::hasPermission('irm.admin')
    || \App\Core\Session::hasPermission('irm.fulfillment.process')
);
$canViewEntitlements = \App\Core\Session::hasPermission('irm.ci.manage_entitlements')
    || \App\Core\Session::hasPermission('irm.audit.view');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('irm.queue.count_badge', ['count' => count($items)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canViewEntitlements): ?>
            <a href="/irm/entitlements" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_entitlements') ?></a>
        <?php endif; ?>
        <?php if ($canManage): ?>
            <form method="POST" action="/irm/queue/run-batch" class="inline-form">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-sm btn-primary"><?= _e('irm.queue.btn_run_batch') ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="GET" action="/irm/queue" class="filter-bar">
        <div class="form-group filter-field">
            <label for="filter-status"><?= _e('irm.common.col_status') ?></label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('irm.queue.filter_all_status') ?></option>
                <?php foreach ($statuses as $st): ?>
                    <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>>
                        <?= e($st->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('irm.common.btn_filter') ?></button>
            <?php if (!empty($selectedStatus)): ?>
                <a href="/irm/queue" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.queue.col_id') ?></th>
                    <th><?= _e('irm.common.col_action') ?></th>
                    <th><?= _e('irm.queue.col_user') ?></th>
                    <th><?= _e('irm.common.col_ci') ?></th>
                    <th><?= _e('irm.queue.col_entitlement') ?></th>
                    <th><?= _e('irm.common.col_provisioning_type') ?></th>
                    <th><?= _e('irm.queue.col_attempts') ?></th>
                    <th><?= _e('irm.common.col_status') ?></th>
                    <th class="text-right"><?= _e('irm.common.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="9" class="empty-cell"><?= _e('irm.queue.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><span class="text-mono fw-bold">#<?= (int) $item->id ?></span></td>
                            <td>
                                <span class="badge <?= $item->action === \App\Enums\IrmQueueAction::GRANT ? 'badge-success' : 'badge-danger' ?>">
                                    <?= e($item->action->label()) ?>
                                </span>
                            </td>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td><?= e($item->ciName ?? '–') ?></td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <?php if ($item->provisioningTarget): ?>
                                    <div class="text-muted text-mono irm-subtext-xs"><?= e($item->provisioningTarget) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $item->provisioningType === \App\Enums\IrmProvisioningType::LDAP_GROUP ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= e($item->provisioningType?->label() ?? __('irm.common.manual_fallback')) ?>
                                </span>
                            </td>
                            <td><?= (int) $item->attempts ?></td>
                            <td>
                                <span class="badge <?= e($item->status->badgeClass()) ?>">
                                    <?= e($item->status->label()) ?>
                                </span>
                                <?php if ($item->errorMessage): ?>
                                    <div class="text-danger irm-subtext-xs"><?= e($item->errorMessage) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canManage && ($item->status === \App\Enums\IrmQueueStatus::FAILED || $item->status === \App\Enums\IrmQueueStatus::PENDING)): ?>
                                    <form method="POST" action="/irm/queue/<?= (int) $item->id ?>/retry" class="inline-form">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-xs btn-outline"><?= _e('irm.queue.btn_retry') ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
