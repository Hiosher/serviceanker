<?php
/**
 * @var string $pageTitle
 * @var string $activeTab
 * @var bool $isTicketingEnabled
 * @var bool $isIrmEnabled
 * @var list<\App\Models\IrmUserEntitlement> $userEntitlements
 * @var list<\App\Models\IrmProvisioningQueueItem> $pendingQueueItems
 * @var list<\App\Models\IrmCertificationCampaign> $campaigns
 * @var int $userId
 */

$isChangeEnabled = $isChangeEnabled ?? false;
$myChanges = $myChanges ?? [];
$pendingChangeApprovals = $pendingChangeApprovals ?? [];

$canFulfill = \App\Core\Session::get('role_slug') === 'admin'
    || \App\Core\Session::hasPermission('irm.fulfillment.process');
$canReview = !empty($pendingChangeApprovals)
    || !empty($campaigns)
    || \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('change.approve');
?>

<div>
    <div class="flex-between justify-content-end mb-lg">
        <div class="action-group">
            <?php if ($isIrmEnabled && (\App\Core\Session::hasPermission('irm.catalog.request') || \App\Core\Session::get('role_slug') === 'admin')): ?>
                <a href="/irm/request" class="btn btn-primary">
                    <?= svg_icon('plus') ?> <?= _e('portal.orders.new_request_btn') ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$isTicketingEnabled): ?>
        <div class="orders-info-banner">
            <span class="text-primary"><?= svg_icon('info') ?></span>
            <div class="small text-muted">
                <strong><?= _e('portal.orders.lean_banner_prefix') ?></strong> <?= _e('portal.orders.lean_banner_text') ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Tab-Navigation -->
    <div class="orders-tabs-nav">
        <a href="/orders?tab=my-orders" class="orders-tab-link <?= $activeTab === 'my-orders' ? 'active' : '' ?>">
            <?= _e('portal.orders.tab_my_orders', ['count' => count($userEntitlements)]) ?>
        </a>
        <?php if ($canReview): ?>
            <a href="/orders?tab=approvals" class="orders-tab-link <?= $activeTab === 'approvals' ? 'active' : '' ?>">
                <?= _e('portal.orders.tab_approvals', ['count' => count($campaigns) + count($pendingChangeApprovals)]) ?>
            </a>
        <?php endif; ?>
        <?php if ($canFulfill): ?>
            <a href="/orders?tab=queue" class="orders-tab-link <?= $activeTab === 'queue' ? 'active' : '' ?>">
                <?= _e('portal.orders.tab_queue', ['count' => count($pendingQueueItems)]) ?>
            </a>
        <?php endif; ?>
    </div>

    <!-- Tab Inhalt: Meine Aufträge & Rechte -->
    <?php if ($activeTab === 'my-orders'): ?>
        <div class="card">
            <?php if (empty($userEntitlements)): ?>
                <div class="orders-empty-state">
                    <div class="text-muted mb-xs"><?= svg_icon('clipboard', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <h3 class="mb-xs"><?= _e('portal.orders.empty_orders_title') ?></h3>
                    <p class="mb-0">
                        <?= _e('portal.orders.empty_orders_desc') ?>
                    </p>
                    <?php if ($isIrmEnabled): ?>
                        <div class="mt-md">
                            <a href="/irm/request" class="btn btn-secondary btn-sm">
                                <?= _e('portal.orders.request_right_btn') ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><?= _e('portal.orders.col_app_system') ?></th>
                                <th><?= _e('portal.orders.col_entitlement') ?></th>
                                <th><?= _e('portal.orders.col_origin') ?></th>
                                <th class="text-center"><?= _e('portal.orders.col_status') ?></th>
                                <th><?= _e('portal.orders.col_valid_until') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userEntitlements as $ue): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($ue->ciName ?? __('portal.orders.fallback_system')) ?></strong>
                                    </td>
                                    <td>
                                        <?= e($ue->entitlementName ?? __('portal.orders.fallback_right')) ?>
                                        <?php if (!empty($ue->entitlementIdentifier)): ?>
                                            <div class="small text-muted text-mono">
                                                <?= e($ue->entitlementIdentifier) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ue->assignmentType->value === 'position'): ?>
                                            <span class="badge badge-neutral"><?= _e('portal.orders.origin_position', ['name' => (string) ($ue->sourcePositionName ?? __('portal.orders.origin_blueprint'))]) ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-primary"><?= _e('portal.orders.origin_direct') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= e($ue->status->badgeClass()) ?>">
                                            <?= e($ue->status->label()) ?>
                                        </span>
                                    </td>
                                    <td class="text-muted">
                                        <?= $ue->validUntil ? e(format_date($ue->validUntil)) : _e('portal.orders.valid_unlimited') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($isChangeEnabled && !empty($myChanges)): ?>
            <div class="card mt-lg">
                <div class="card-header">
                    <h3><?= _e('portal.orders.my_changes_title', ['count' => count($myChanges)]) ?></h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?= _e('portal.orders.col_number') ?></th>
                                    <th><?= _e('portal.orders.col_title') ?></th>
                                    <th><?= _e('portal.orders.col_phase') ?></th>
                                    <th><?= _e('portal.orders.col_planned_start') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myChanges as $chg): ?>
                                    <tr>
                                        <td><a href="/changes/<?= e($chg->id) ?>"><strong><?= e($chg->changeNumber) ?></strong></a></td>
                                        <td><a href="/changes/<?= e($chg->id) ?>"><?= e($chg->title) ?></a></td>
                                        <td><span class="badge <?= e($chg->changePhase->badgeClass()) ?>"><?= e($chg->changePhase->label()) ?></span></td>
                                        <td><?= e(format_datetime($chg->plannedStartAt)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Tab Inhalt: Genehmigungen & Prüfungen -->
    <?php if ($activeTab === 'approvals' && $canReview): ?>
        <?php if ($isChangeEnabled && !empty($pendingChangeApprovals)): ?>
            <div class="card mb-lg">
                <div class="card-header">
                    <h3><?= _e('portal.orders.cab_approvals_title', ['count' => count($pendingChangeApprovals)]) ?></h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?= _e('portal.orders.col_number') ?></th>
                                    <th><?= _e('portal.orders.col_title') ?></th>
                                    <th><?= _e('portal.orders.col_approval_stage') ?></th>
                                    <th class="text-right"><?= _e('portal.orders.col_action') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingChangeApprovals as $item): ?>
                                    <?php $appr = $item['approval']; ?>
                                    <tr>
                                        <td><strong><?= e($item['change_number']) ?></strong></td>
                                        <td><?= e($item['change_title']) ?></td>
                                        <td><?= e($appr->stepName) ?></td>
                                        <td class="text-right">
                                            <a href="/changes/<?= e($appr->changeId) ?>" class="btn btn-secondary btn-sm"><?= _e('portal.orders.review_approve_btn') ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <div class="card">
            <?php if (empty($campaigns)): ?>
                <div class="orders-empty-state">
                    <div class="text-success mb-xs"><?= svg_icon('check-circle', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <h3 class="mb-xs"><?= _e('portal.orders.all_done_title') ?></h3>
                    <p class="mb-0"><?= _e('portal.orders.all_done_desc') ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><?= _e('portal.orders.col_campaign') ?></th>
                                <th><?= _e('portal.orders.col_deadline') ?></th>
                                <th class="text-center"><?= _e('portal.orders.col_status') ?></th>
                                <th class="text-right"><?= _e('portal.orders.col_action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($campaigns as $camp): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($camp->name) ?></strong>
                                    </td>
                                    <td>
                                        <?= e(format_date($camp->deadlineDate)) ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-warning"><?= e($camp->status->label()) ?></span>
                                    </td>
                                    <td class="text-right">
                                        <a href="/irm/certification/<?= e((int) $camp->id) ?>" class="btn btn-secondary btn-sm">
                                            <?= _e('portal.orders.review_approve_btn') ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Tab Inhalt: Provisionierungs-Queue -->
    <?php if ($activeTab === 'queue' && $canFulfill): ?>
        <div class="card">
            <div class="card-header flex-between">
                <h3><?= _e('portal.orders.open_queue_title', ['count' => count($pendingQueueItems)]) ?></h3>
                <a href="/irm/queue" class="btn btn-secondary btn-sm"><?= _e('portal.orders.open_full_queue_btn') ?></a>
            </div>
            <?php if (empty($pendingQueueItems)): ?>
                <div class="orders-empty-state">
                    <div class="text-primary mb-xs"><?= svg_icon('zap', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
                    <h3 class="mb-xs"><?= _e('portal.orders.empty_queue_title') ?></h3>
                    <p class="mb-0"><?= _e('portal.orders.empty_queue_desc') ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><?= _e('portal.orders.col_id') ?></th>
                                <th><?= _e('portal.orders.col_target_system') ?></th>
                                <th class="text-center"><?= _e('portal.orders.col_action') ?></th>
                                <th><?= _e('portal.orders.col_created_at') ?></th>
                                <th class="text-right"><?= _e('portal.orders.col_action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingQueueItems as $item): ?>
                                <tr>
                                    <td class="text-mono">#<?= e((int) $item->id) ?></td>
                                    <td>
                                        <strong><?= e($item->targetSystemName ?? __('portal.orders.system_fallback')) ?></strong>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-warning"><?= e($item->action->label()) ?></span>
                                    </td>
                                    <td class="text-muted text-mono">
                                        <?= e(format_datetime($item->createdAt)) ?>
                                    </td>
                                    <td class="text-right">
                                        <a href="/irm/queue" class="btn btn-secondary btn-sm"><?= _e('portal.orders.edit_btn') ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
