<?php
declare(strict_types=1);

/**
 * @var string $pageTitle
 * @var string $activeTab
 * @var bool $isTicketingEnabled
 * @var bool $isIrmEnabled
 * @var bool|null $isChangeEnabled
 * @var bool|null $isProcurementEnabled
 * @var bool|null $isVulnEnabled
 * @var bool|null $canReview
 * @var bool|null $canFulfill
 * @var list<\App\Models\IrmUserEntitlement> $userEntitlements
 * @var list<\App\Models\IrmProvisioningQueueItem> $pendingQueueItems
 * @var list<\App\Models\IrmCertificationCampaign> $campaigns
 * @var list<\App\Models\ChangeRequest>|null $myChanges
 * @var list<\App\Models\Ticket>|null $pendingTicketApprovals
 * @var list<array{approval: \App\Models\ChangeApproval, change_number: string, change_title: string, change_phase: string, planned_start_at: string}>|null $pendingChangeApprovals
 * @var list<\App\Models\AppProcurementRequest>|null $pendingProcurementRequests
 * @var list<\App\Models\VulnerabilityException>|null $pendingVulnExceptions
 * @var \App\DTOs\Approval\ApprovalHubSummaryDto|null $approvalSummary
 * @var int $userId
 */

$isChangeEnabled            = $isChangeEnabled ?? false;
$isProcurementEnabled       = $isProcurementEnabled ?? false;
$isVulnEnabled              = $isVulnEnabled ?? false;
$myChanges                  = $myChanges ?? [];
$pendingTicketApprovals     = $pendingTicketApprovals ?? [];
$pendingChangeApprovals     = $pendingChangeApprovals ?? [];
$pendingProcurementRequests = $pendingProcurementRequests ?? [];
$pendingVulnExceptions      = $pendingVulnExceptions ?? [];
$campaigns                  = $campaigns ?? [];

$canFulfill = $canFulfill ?? (!is_revisor() && (
    \App\Core\Session::get('role_slug') === 'admin'
    || \App\Core\Session::hasPermission('irm.fulfillment.process')
));

$totalApprovalsCount = $approvalSummary !== null
    ? $approvalSummary->totalCount()
    : (count($pendingTicketApprovals) + count($pendingChangeApprovals) + count($pendingProcurementRequests) + count($pendingVulnExceptions) + count($campaigns));

$canReview = $canReview ?? ($totalApprovalsCount > 0 || (!is_revisor() && (
    \App\Core\Session::hasPermission('approval.decide')
    || \App\Core\Session::hasPermission('change.approve')
    || \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('procurement.gate.decide')
    || \App\Core\Session::hasPermission('vulnerability.exception.approve')
)));

$canRequestIrm          = $isIrmEnabled && \App\Core\Session::hasPermission('irm.catalog.request');
$userEntitlementsTotal  = isset($userEntitlementsTotal) ? (int) $userEntitlementsTotal : count($userEntitlements);
$myChangesTotal         = isset($myChangesTotal) ? (int) $myChangesTotal : count($myChanges);
$pendingQueueTotal      = isset($pendingQueueTotal) ? (int) $pendingQueueTotal : count($pendingQueueItems);
$myOrdersCount          = $userEntitlementsTotal + $myChangesTotal;
$actionBtnLabel         = is_revisor() ? __('portal.orders.view_btn') : __('portal.orders.review_approve_btn');
?>

<div>
    <?php if ($canRequestIrm): ?>
        <div class="flex-between flex-end mb-lg">
            <div class="action-group">
                <a href="/irm/request" class="btn btn-primary">
                    <?= svg_icon('plus') ?> <?= _e('portal.orders.new_request_btn') ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isTicketingEnabled): ?>
        <div class="orders-info-banner">
            <span class="text-primary"><?= svg_icon('info') ?></span>
            <div class="text-sm text-muted">
                <strong><?= _e('portal.orders.lean_banner_prefix') ?></strong> <?= _e('portal.orders.lean_banner_text') ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Tab-Navigation -->
    <div class="orders-tabs-nav">
        <a href="/orders?tab=my-orders" class="orders-tab-link <?= $activeTab === 'my-orders' ? 'active' : '' ?>">
            <?= _e('portal.orders.tab_my_orders', ['count' => $myOrdersCount]) ?>
        </a>
        <?php if ($canReview): ?>
            <a href="/orders?tab=approvals" class="orders-tab-link <?= $activeTab === 'approvals' ? 'active' : '' ?>">
                <?= _e('portal.orders.tab_approvals', ['count' => $totalApprovalsCount]) ?>
            </a>
        <?php endif; ?>
        <?php if ($canFulfill): ?>
            <a href="/orders?tab=queue" class="orders-tab-link <?= $activeTab === 'queue' ? 'active' : '' ?>">
                <?= _e('portal.orders.tab_queue', ['count' => $pendingQueueTotal]) ?>
            </a>
        <?php endif; ?>
    </div>

    <!-- Tab Inhalt: Meine Aufträge & Rechte -->
    <?php if ($activeTab === 'my-orders'): ?>
        <?php $entViewportEnabled = $myChangesTotal === 0; ?>
        <div class="card<?= table_viewport_class($entitlementsPagination ?? null, $entViewportEnabled) ?>"<?= table_viewport_attrs($entitlementsPagination ?? null, $entViewportEnabled) ?><?= !$entViewportEnabled ? ' data-table-fullscreen-card="true" data-fs-key="orders_my_entitlements"' : '' ?>>
            <?php if (empty($userEntitlements)): ?>
                <div class="orders-empty-state">
                    <div class="text-muted mb-xs"><?= svg_icon('clipboard', ['class' => 'icon icon-lg']) ?></div>
                    <h3 class="mb-xs"><?= _e('portal.orders.empty_orders_title') ?></h3>
                    <p class="mb-none">
                        <?= _e('portal.orders.empty_orders_desc') ?>
                    </p>
                    <?php if ($canRequestIrm): ?>
                        <div class="mt-md">
                            <a href="/irm/request" class="btn btn-secondary btn-sm">
                                <?= _e('portal.orders.request_right_btn') ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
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
                                            <div class="text-sm text-muted text-mono">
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
                <?php
                $pagination = $entitlementsPagination ?? null;
                $paginationItemCount = count($userEntitlements);
                require __DIR__ . '/../partials/pagination.php';
                ?>
            <?php endif; ?>
        </div>

        <?php if ($isChangeEnabled && !empty($myChanges)): ?>
            <div id="orders-my-changes" class="card mt-lg" data-table-fullscreen-card="true" data-fs-key="orders-my-changes">
                <div class="card-header">
                    <h3><?= _e('portal.orders.my_changes_title', ['count' => $myChangesTotal]) ?></h3>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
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
                                    <td><a href="/changes/<?= (int) $chg->id ?>"><strong><?= e($chg->changeNumber) ?></strong></a></td>
                                    <td><a href="/changes/<?= (int) $chg->id ?>"><?= e($chg->title) ?></a></td>
                                    <td><span class="badge <?= e($chg->changePhase->badgeClass()) ?>"><?= e($chg->changePhase->label()) ?></span></td>
                                    <td><?= e(format_datetime($chg->plannedStartAt)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $pagination = $myChangesPagination ?? null;
                $paginationItemCount = count($myChanges);
                require __DIR__ . '/../partials/pagination.php';
                ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Tab Inhalt: Modulübergreifender Approval-Hub (5 Domänen) -->
    <?php if ($activeTab === 'approvals' && $canReview): ?>
        <?php if ($totalApprovalsCount === 0): ?>
            <div class="card">
                <div class="orders-empty-state">
                    <div class="text-success mb-xs"><?= svg_icon('check-circle', ['class' => 'icon icon-lg']) ?></div>
                    <h3 class="mb-xs"><?= _e('portal.orders.all_done_title') ?></h3>
                    <p class="mb-none"><?= _e('portal.orders.all_done_desc') ?></p>
                </div>
            </div>
        <?php else: ?>
            <?php if ($isTicketingEnabled && !empty($pendingTicketApprovals)): ?>
                <div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="orders_appr_tickets">
                    <div class="card-header">
                        <h3><?= svg_icon('ticket') ?> <?= _e('portal.orders.ticket_approvals_title', ['count' => count($pendingTicketApprovals)]) ?></h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('portal.orders.col_number') ?></th>
                                    <th><?= _e('portal.orders.col_title') ?></th>
                                    <th><?= _e('portal.orders.col_requester') ?></th>
                                    <th><?= _e('portal.orders.col_status') ?></th>
                                    <th class="text-right"><?= _e('portal.orders.col_action') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingTicketApprovals as $tItem): ?>
                                    <tr>
                                        <td class="text-mono"><strong><?= e($tItem->ticketNumber) ?></strong></td>
                                        <td><?= e($tItem->title) ?></td>
                                        <td><?= e($tItem->requesterName) ?></td>
                                        <td><span class="badge <?= e($tItem->status->badgeClass()) ?>"><?= e($tItem->status->label()) ?></span></td>
                                        <td class="text-right">
                                            <a href="/tickets/<?= (int) $tItem->id ?>#ticket-approvals-section" class="btn btn-secondary btn-sm"><?= e($actionBtnLabel) ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $tableFooterTotal = count($pendingTicketApprovals);
                    $tableFooterKey = 'orders_appr_tickets';
                    require __DIR__ . '/../partials/table_footer.php';
                    ?>
                </div>
            <?php endif; ?>

            <?php if ($isChangeEnabled && !empty($pendingChangeApprovals)): ?>
                <div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="orders_appr_changes">
                    <div class="card-header">
                        <h3><?= svg_icon('calendar') ?> <?= _e('portal.orders.cab_approvals_title', ['count' => count($pendingChangeApprovals)]) ?></h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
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
                                        <td class="text-mono"><strong><?= e($item['change_number']) ?></strong></td>
                                        <td><?= e($item['change_title']) ?></td>
                                        <td><?= e($appr->stepName) ?></td>
                                        <td class="text-right">
                                            <a href="/changes/<?= (int) $appr->changeId ?>" class="btn btn-secondary btn-sm"><?= e($actionBtnLabel) ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $tableFooterTotal = count($pendingChangeApprovals);
                    $tableFooterKey = 'orders_appr_changes';
                    require __DIR__ . '/../partials/table_footer.php';
                    ?>
                </div>
            <?php endif; ?>

            <?php if ($isProcurementEnabled && !empty($pendingProcurementRequests)): ?>
                <div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="orders_appr_procurement">
                    <div class="card-header">
                        <h3><?= svg_icon('layers') ?> <?= _e('portal.orders.procurement_approvals_title', ['count' => count($pendingProcurementRequests)]) ?></h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('portal.orders.col_number') ?></th>
                                    <th><?= _e('portal.orders.col_application') ?></th>
                                    <th><?= _e('portal.orders.col_requester') ?></th>
                                    <th><?= _e('portal.orders.col_status') ?></th>
                                    <th class="text-right"><?= _e('portal.orders.col_action') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingProcurementRequests as $procReq): ?>
                                    <tr>
                                        <td class="text-mono"><strong><?= e($procReq->requestNumber) ?></strong></td>
                                        <td>
                                            <strong><?= e($procReq->applicationName) ?></strong>
                                            <div class="text-muted text-sm"><?= e($procReq->vendorName) ?></div>
                                        </td>
                                        <td><?= e($procReq->requesterName ?? ('#' . $procReq->requesterUserId)) ?></td>
                                        <td><span class="badge <?= e($procReq->status->badgeClass()) ?>"><?= e($procReq->status->label()) ?></span></td>
                                        <td class="text-right">
                                            <a href="/app-procurement/<?= (int) $procReq->id ?>" class="btn btn-secondary btn-sm"><?= e($actionBtnLabel) ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $tableFooterTotal = count($pendingProcurementRequests);
                    $tableFooterKey = 'orders_appr_procurement';
                    require __DIR__ . '/../partials/table_footer.php';
                    ?>
                </div>
            <?php endif; ?>

            <?php if ($isVulnEnabled && !empty($pendingVulnExceptions)): ?>
                <div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="orders_appr_vulns">
                    <div class="card-header">
                        <h3><?= svg_icon('shield') ?> <?= _e('portal.orders.vuln_approvals_title', ['count' => count($pendingVulnExceptions)]) ?></h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('portal.orders.col_finding') ?></th>
                                    <th><?= _e('portal.orders.col_exception_type') ?></th>
                                    <th><?= _e('portal.orders.col_requester') ?></th>
                                    <th><?= _e('portal.orders.col_expires_at') ?></th>
                                    <th class="text-right"><?= _e('portal.orders.col_action') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingVulnExceptions as $vExc): ?>
                                    <tr>
                                        <td>
                                            <strong class="text-mono"><?= e($vExc->findingNumber ?? ('#' . $vExc->findingId)) ?></strong>
                                            <?php if ($vExc->findingTitle !== null): ?>
                                                <div class="text-muted text-sm"><?= e($vExc->findingTitle) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge badge-warning"><?= e($vExc->exceptionType->label()) ?></span></td>
                                        <td><?= e($vExc->requestedByName ?? ('#' . $vExc->requestedByUserId)) ?></td>
                                        <td><?= $vExc->expiresAt !== null ? e(format_date($vExc->expiresAt)) : _e('portal.orders.valid_unlimited') ?></td>
                                        <td class="text-right">
                                            <a href="/vulnerabilities/exceptions" class="btn btn-secondary btn-sm"><?= e($actionBtnLabel) ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $tableFooterTotal = count($pendingVulnExceptions);
                    $tableFooterKey = 'orders_appr_vulns';
                    require __DIR__ . '/../partials/table_footer.php';
                    ?>
                </div>
            <?php endif; ?>

            <?php if ($isIrmEnabled && !empty($campaigns)): ?>
                <div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="orders_appr_irm">
                    <div class="card-header">
                        <h3><?= svg_icon('shield') ?> <?= _e('portal.orders.irm_approvals_title', ['count' => count($campaigns)]) ?></h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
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
                                        <td><strong><?= e($camp->name) ?></strong></td>
                                        <td><?= e($camp->deadline) ?></td>
                                        <td class="text-center">
                                            <span class="badge <?= e($camp->status->badgeClass()) ?>"><?= e($camp->status->label()) ?></span>
                                        </td>
                                        <td class="text-right">
                                            <a href="/irm/certification/<?= (int) $camp->id ?>" class="btn btn-secondary btn-sm"><?= e($actionBtnLabel) ?></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $tableFooterTotal = count($campaigns);
                    $tableFooterKey = 'orders_appr_irm';
                    require __DIR__ . '/../partials/table_footer.php';
                    ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Tab Inhalt: Provisionierungs-Queue -->
    <?php if ($activeTab === 'queue' && $canFulfill): ?>
        <div class="card<?= table_viewport_class($queuePagination ?? null) ?>"<?= table_viewport_attrs($queuePagination ?? null) ?>>
            <div class="card-header flex-between">
                <h3><?= _e('portal.orders.open_queue_title', ['count' => $pendingQueueTotal]) ?></h3>
                <a href="/irm/queue" class="btn btn-secondary btn-sm"><?= _e('portal.orders.open_full_queue_btn') ?></a>
            </div>
            <?php if (empty($pendingQueueItems)): ?>
                <div class="orders-empty-state">
                    <div class="text-primary mb-xs"><?= svg_icon('zap', ['class' => 'icon icon-lg']) ?></div>
                    <h3 class="mb-xs"><?= _e('portal.orders.empty_queue_title') ?></h3>
                    <p class="mb-none"><?= _e('portal.orders.empty_queue_desc') ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('portal.orders.col_id') ?></th>
                                <th><?= _e('portal.orders.col_target_system') ?></th>
                                <th class="text-center"><?= _e('portal.orders.col_operation') ?></th>
                                <th><?= _e('portal.orders.col_created_at') ?></th>
                                <th class="text-right"><?= _e('portal.orders.col_action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingQueueItems as $item): ?>
                                <tr>
                                    <td class="text-mono">#<?= (int) $item->id ?></td>
                                    <td>
                                        <strong><?= e($item->ciName ?? __('portal.orders.system_fallback')) ?></strong>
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
                <?php
                $pagination = $queuePagination ?? null;
                $paginationItemCount = count($pendingQueueItems);
                require __DIR__ . '/../partials/pagination.php';
                ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
