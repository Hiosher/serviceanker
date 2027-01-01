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
$canViewRoles = \App\Core\Session::hasPermission('role.manage')
    || \App\Core\Session::hasPermission('user.view');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('irm.queue.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($items)]) ?></span>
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
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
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

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>

    <div class="table-responsive">
        <table class="table table-hover irm-queue-table">
            <thead>
                <tr>
                    <th class="irm-queue-col-job"><?= _e('irm.queue.col_job') ?></th>
                    <th class="irm-queue-col-user"><?= _e('irm.queue.col_user') ?></th>
                    <th class="irm-queue-col-entitlement"><?= _e('irm.queue.col_system_entitlement') ?></th>
                    <th class="irm-queue-col-provisioning"><?= _e('irm.queue.col_provisioning_ticket') ?></th>
                    <th class="irm-queue-col-status"><?= _e('irm.common.col_status') ?></th>
                    <th class="text-right irm-queue-col-actions"><?= _e('irm.common.col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell"><?= _e('irm.queue.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $ticketStatusEnum = $item->manualTicketStatus !== null
                            ? \App\Enums\TicketStatus::tryFrom($item->manualTicketStatus)
                            : null;
                        $canConvertManual = $canManage
                            && $item->status === \App\Enums\IrmQueueStatus::FAILED
                            && $item->manualTicketId === null
                            && $item->permissionGrantRequestId === null
                            && $item->provisioningType !== \App\Enums\IrmProvisioningType::MANUAL_TICKET;
                        $canRetryFailed = $canManage
                            && $item->status === \App\Enums\IrmQueueStatus::FAILED
                            && $item->permissionGrantRequestId === null;
                        ?>
                        <tr>
                            <td class="irm-queue-col-job">
                                <div class="text-mono text-bold">#<?= (int) $item->id ?></div>
                                <div class="irm-queue-meta-row">
                                    <span class="badge irm-queue-badge <?= $item->action === \App\Enums\IrmQueueAction::GRANT ? 'badge-success' : 'badge-danger' ?>">
                                        <?= e($item->action->label()) ?>
                                    </span>
                                </div>
                            </td>
                            <td class="irm-queue-col-user">
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext irm-queue-wrap"><?= e($item->userEmail) ?></div>
                            </td>
                            <td class="irm-queue-col-entitlement">
                                <div class="text-muted irm-subtext-xs"><?= e($item->ciName ?? '–') ?></div>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <?php if ($item->provisioningTarget): ?>
                                    <div class="text-muted text-mono irm-subtext-xs irm-queue-wrap"><?= e($item->provisioningTarget) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="irm-queue-col-provisioning">
                                <span class="badge irm-queue-badge <?= $item->provisioningType !== \App\Enums\IrmProvisioningType::MANUAL_TICKET ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= e($item->provisioningType?->label() ?? __('irm.common.manual_fallback')) ?>
                                </span>
                                <?php if ($item->forceManualTicket): ?>
                                    <div class="mt-xs">
                                        <span class="badge badge-warning" title="<?= _e('irm.self_grant.queue_forced_manual_title') ?>">
                                            <?= svg_icon('shield') ?> <?= _e('irm.self_grant.queue_forced_manual_badge') ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($item->manualTicketId !== null): ?>
                                    <div class="irm-queue-ticket-link">
                                        <a href="<?= safe_href('/tickets/' . (int) $item->manualTicketId) ?>" class="text-mono text-bold">
                                            <?= svg_icon('ticket') ?> <?= e($item->manualTicketNumber ?? ('#' . $item->manualTicketId)) ?>
                                        </a>
                                        <?php if ($ticketStatusEnum !== null): ?>
                                            <span class="badge <?= e($ticketStatusEnum->badgeClass()) ?>">
                                                <?= e($ticketStatusEnum->label()) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($item->permissionGrantRequestId !== null): ?>
                                    <?php
                                    $pgrStatus = $item->permissionGrantStatus ?? 'pending';
                                    $pgrBadgeClass = match ($pgrStatus) {
                                        'approved' => 'badge-success',
                                        'rejected', 'revoked' => 'badge-danger',
                                        default => 'badge-revisor',
                                    };
                                    $pgrStatusKey = match ($pgrStatus) {
                                        'approved' => 'irm.queue.dual_control_status_approved',
                                        'rejected' => 'irm.queue.dual_control_status_rejected',
                                        'revoked'  => 'irm.queue.dual_control_status_revoked',
                                        default    => 'irm.queue.dual_control_status_pending',
                                    };
                                    ?>
                                    <div class="irm-queue-ticket-link">
                                        <?php if ($canViewRoles): ?>
                                            <a href="/admin/roles" class="text-mono text-bold">
                                                <?= svg_icon('shield') ?> <?= _e('irm.queue.dual_control_link', ['id' => (int) $item->permissionGrantRequestId]) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-mono text-bold">
                                                <?= svg_icon('shield') ?> <?= _e('irm.queue.dual_control_link', ['id' => (int) $item->permissionGrantRequestId]) ?>
                                            </span>
                                        <?php endif; ?>
                                        <span class="badge <?= e($pgrBadgeClass) ?>"><?= _e($pgrStatusKey) ?></span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="irm-queue-col-status">
                                <div class="irm-queue-status-head">
                                    <span class="badge <?= e($item->status->badgeClass()) ?>">
                                        <?= e($item->status->label()) ?>
                                    </span>
                                    <span class="text-muted irm-subtext-xs">
                                        <?= _e('irm.queue.attempts_badge', ['count' => (int) $item->attempts]) ?>
                                    </span>
                                </div>
                                <?php if ($item->errorMessage): ?>
                                    <div class="text-danger irm-subtext-xs irm-queue-wrap"><?= e($item->errorMessage) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right irm-queue-col-actions">
                                <?php if ($item->status === \App\Enums\IrmQueueStatus::AWAITING_APPROVAL): ?>
                                    <?php if ($canViewRoles): ?>
                                        <div class="irm-queue-actions">
                                            <a href="/admin/roles" class="btn btn-xs btn-outline">
                                                <?= svg_icon('shield') ?> <?= _e('irm.queue.btn_open_dual_control') ?>
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('irm.connectors.internal_admin_only_hint') ?></span>
                                    <?php endif; ?>
                                <?php elseif ($canRetryFailed || $canConvertManual): ?>
                                    <div class="irm-queue-actions">
                                        <?php if ($canRetryFailed): ?>
                                            <form method="POST" action="/irm/queue/<?= (int) $item->id ?>/retry" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-xs btn-outline"><?= _e('irm.queue.btn_retry') ?></button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($canConvertManual): ?>
                                            <form method="POST"
                                                  action="/irm/queue/<?= (int) $item->id ?>/convert-manual"
                                                  class="inline-form"
                                                  data-confirm="<?= _e('irm.queue.convert_manual_confirm', ['id' => (int) $item->id]) ?>"
                                                  data-confirm-title="<?= _e('irm.queue.convert_manual_title') ?>"
                                                  data-confirm-type="warning"
                                                  data-confirm-btn="<?= _e('irm.queue.btn_convert_manual') ?>">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-xs btn-secondary">
                                                    <?= svg_icon('ticket') ?> <?= _e('irm.queue.btn_convert_manual') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($canManage && $item->status === \App\Enums\IrmQueueStatus::PROCESSING): ?>
                                    <div class="irm-queue-actions">
                                        <form method="POST"
                                              action="/irm/queue/<?= (int) $item->id ?>/reset-stuck"
                                              class="inline-form"
                                              data-confirm="<?= _e('irm.queue.reset_stuck_confirm', ['id' => (int) $item->id]) ?>"
                                              data-confirm-title="<?= _e('irm.queue.reset_stuck_title') ?>"
                                              data-confirm-type="warning"
                                              data-confirm-btn="<?= _e('irm.queue.btn_reset_stuck') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-xs btn-outline">
                                                <?= svg_icon('refresh') ?> <?= _e('irm.queue.btn_reset_stuck') ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($items); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
