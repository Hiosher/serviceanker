<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\UserPosition> $userPositions
 * @var list<\App\Models\IrmUserEntitlement> $userEntitlements
 * @var array{
 *     business_owner: list<array{ci: \App\Models\ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
 *     technical_owner: list<array{ci: \App\Models\ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
 *     access_manager: list<array{ci: \App\Models\ConfigurationItem, assignment: string, is_direct: bool, is_position: bool}>,
 *     total_count: int,
 *     unique_ci_count: int
 * }|null $responsibleCis
 */
$responsibleCis = $responsibleCis ?? [
    'business_owner'  => [],
    'technical_owner' => [],
    'access_manager'  => [],
    'total_count'     => 0,
    'unique_ci_count' => 0,
];

$boList = $responsibleCis['business_owner'] ?? [];
$toList = $responsibleCis['technical_owner'] ?? [];
$amList = $responsibleCis['access_manager'] ?? [];
$uniqueCount = (int) ($responsibleCis['unique_ci_count'] ?? 0);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('irm.positions_index.count_badge', ['count' => count($userPositions)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('irm.catalog.request')): ?>
            <a href="/irm/request" class="btn btn-primary btn-sm"><?= svg_icon('plus') ?> <?= _e('irm.my_access.btn_request_new') ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="irm-my-access-grid">
    <div class="card" data-table-fullscreen-card="true" data-fs-key="irm_my_positions">
        <div class="card-header">
            <h2><?= _e('irm.my_access.positions_heading', ['count' => count($userPositions)]) ?></h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('irm.my_access.col_position') ?></th>
                        <th><?= _e('irm.common.col_department') ?></th>
                        <th><?= _e('irm.common.col_status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($userPositions)): ?>
                        <tr>
                            <td colspan="3" class="empty-cell"><?= _e('irm.my_access.positions_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userPositions as $up): ?>
                            <tr>
                                <td>
                                    <strong><?= e($up->positionName) ?></strong>
                                    <div><code class="text-mono irm-code-sm"><?= e($up->positionCode) ?></code></div>
                                </td>
                                <td><?= e($up->department ?? '–') ?></td>
                                <td>
                                    <?php $isActive = ($up->validUntil === null || $up->validUntil >= date('Y-m-d')); ?>
                                    <span class="badge <?= $isActive ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $isActive ? _e('irm.common.status_active') : _e('irm.common.status_ended') ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($userPositions);
        $tableFooterKey = 'irm_my_positions';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <div id="my-access-entitlements" class="card" data-table-fullscreen-card="true" data-fs-key="my-access-entitlements">
        <div class="card-header">
            <h2><?= _e('irm.my_access.entitlements_heading', ['count' => isset($entitlementsPagination) && $entitlementsPagination instanceof \App\DTOs\PaginationDto ? $entitlementsPagination->totalItems : count($userEntitlements)]) ?></h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('irm.common.col_ci') ?></th>
                        <th><?= _e('irm.common.col_entitlement') ?></th>
                        <th><?= _e('irm.my_access.col_assignment_type') ?></th>
                        <th><?= _e('irm.common.col_valid_until') ?></th>
                        <th><?= _e('irm.common.col_status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($userEntitlements)): ?>
                        <tr>
                            <td colspan="5" class="empty-cell"><?= _e('irm.my_access.entitlements_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userEntitlements as $ue): ?>
                            <tr>
                                <td><strong><?= e($ue->ciName ?? '–') ?></strong></td>
                                <td>
                                    <strong><?= e($ue->entitlementName) ?></strong>
                                    <div><code class="text-mono irm-code-sm"><?= e($ue->entitlementIdentifier) ?></code></div>
                                </td>
                                <td>
                                    <span class="badge <?= e($ue->assignmentType->badgeClass()) ?>">
                                        <?= e($ue->assignmentType->label()) ?>
                                    </span>
                                    <?php if ($ue->sourcePositionName): ?>
                                        <div class="text-muted irm-subtext"><?= _e('irm.my_access.from_position', ['position' => $ue->sourcePositionName]) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($ue->validUntil ?? __('irm.common.permanent')) ?></td>
                                <td>
                                    <span class="badge <?= e($ue->status->badgeClass()) ?>">
                                        <?= e($ue->status->label()) ?>
                                    </span>
                                    <?php if ($ue->lastCertifiedAt): ?>
                                        <div class="text-muted irm-subtext-xs"><?= _e('irm.my_access.recertified_at', ['date' => format_date($ue->lastCertifiedAt)]) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $pagination = $entitlementsPagination ?? null;
        $paginationItemCount = count($userEntitlements);
        require __DIR__ . '/../partials/pagination.php';
        ?>
    </div>
</div>

<div class="card">
    <div class="card-header flex-between">
        <h2><?= _e('irm.my_access.ci_responsibilities_heading', ['count' => $uniqueCount]) ?></h2>
        <div class="action-group">
            <?php if (\App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
                <a href="/cmdb" class="btn btn-outline btn-sm"><?= _e('irm.my_access.btn_cmdb') ?></a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('irm.certification.review') || \App\Core\Session::hasPermission('irm.audit.view')): ?>
                <a href="/irm/certification" class="btn btn-outline btn-sm"><?= _e('irm.common.btn_certifications') ?></a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($uniqueCount === 0): ?>
        <div class="irm-empty-box">
            <div class="irm-empty-title"><?= _e('irm.my_access.ci_empty_title') ?></div>
            <p class="irm-empty-desc">
                <?= _e('irm.my_access.ci_empty_desc') ?>
            </p>
        </div>
    <?php else: ?>
        <?php
        $activeTab = 'business_owner';
        if (empty($boList) && !empty($toList)) {
            $activeTab = 'technical_owner';
        } elseif (empty($boList) && empty($toList) && !empty($amList)) {
            $activeTab = 'access_manager';
        }
        ?>
        <div class="ci-tab-bar">
            <button type="button" class="ci-tab-btn <?= $activeTab === 'business_owner' ? 'active' : '' ?>" data-ci-tab="tab-business-owner">
                <?= _e('irm.my_access.tab_business_owner') ?>
                <span class="badge badge-neutral"><?= (int) count($boList) ?></span>
            </button>
            <button type="button" class="ci-tab-btn <?= $activeTab === 'technical_owner' ? 'active' : '' ?>" data-ci-tab="tab-technical-owner">
                <?= _e('irm.my_access.tab_technical_owner') ?>
                <span class="badge badge-neutral"><?= (int) count($toList) ?></span>
            </button>
            <button type="button" class="ci-tab-btn <?= $activeTab === 'access_manager' ? 'active' : '' ?>" data-ci-tab="tab-access-manager">
                <?= _e('irm.my_access.tab_access_manager') ?>
                <span class="badge badge-neutral"><?= (int) count($amList) ?></span>
            </button>
        </div>

        <?php
        $canViewCmdb = \App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage');
        $canViewCert = \App\Core\Session::hasPermission('irm.certification.review') || \App\Core\Session::hasPermission('irm.audit.view') || is_revisor();
        $canViewActualImports = \App\Core\Session::hasPermission('irm.target_systems.import') || \App\Core\Session::hasPermission('irm.audit.view');
        $canViewQueue = \App\Core\Session::hasPermission('irm.fulfillment.process') || \App\Core\Session::hasPermission('irm.audit.view');

        $renderCiTable = static function (array $items, string $roleKey, string $emptyMessage, string $tabTitle) use ($canViewCmdb, $canViewCert, $canViewActualImports, $canViewQueue): void {
            $subFsKey = 'irm_my_ci_' . $roleKey;
        ?>
            <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="<?= e($subFsKey) ?>" data-fs-title="<?= e($tabTitle) ?>">
            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('irm.my_access.ci_col_id_name') ?></th>
                            <th><?= _e('irm.common.col_type') ?></th>
                            <th><?= _e('irm.common.col_status') ?></th>
                            <th><?= _e('irm.my_access.ci_col_assignment_origin') ?></th>
                            <th class="irm-col-actions"><?= _e('irm.common.col_actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr>
                                <td colspan="5" class="empty-cell">
                                    <?= e($emptyMessage) ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($items as $entry): ?>
                                <?php
                                /** @var \App\Models\ConfigurationItem $ci */
                                $ci = $entry['ci'];
                                $assignment = $entry['assignment'];
                                $isDirect = $entry['is_direct'];
                                $isPos = $entry['is_position'];
                                ?>
                                <tr>
                                    <td>
                                        <div><code class="text-mono irm-code-sm"><?= e($ci->ciNumber) ?></code></div>
                                        <?php if ($canViewCmdb): ?>
                                            <a href="/cmdb/<?= (int) $ci->id ?>" class="irm-link-strong">
                                                <?= e($ci->name) ?>
                                            </a>
                                        <?php else: ?>
                                            <strong><?= e($ci->name) ?></strong>
                                        <?php endif; ?>
                                        <?php if (!empty($ci->location)): ?>
                                            <div class="text-muted irm-subtext"><?= _e('irm.my_access.ci_location', ['location' => $ci->location]) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral">
                                            <?= e($ci->type->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($ci->status->badgeClass()) ?>">
                                            <?= e($ci->status->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($isDirect && $isPos): ?>
                                            <span class="badge badge-primary"><?= _e('irm.my_access.badge_direct_and_position') ?></span>
                                        <?php elseif ($isDirect): ?>
                                            <span class="badge badge-info"><?= _e('irm.my_access.badge_direct') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral"><?= _e('irm.my_access.badge_via_position') ?></span>
                                        <?php endif; ?>
                                        <div class="text-muted irm-subtext">
                                            <?= e($assignment) ?>
                                        </div>
                                    </td>
                                    <td class="text-right">
                                        <div class="action-group">
                                            <?php if ($canViewCmdb): ?>
                                                <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm"><?= _e('irm.my_access.btn_details') ?></a>
                                            <?php endif; ?>
                                            <?php if ($roleKey === 'business_owner'): ?>
                                                <?php if ($canViewCert): ?>
                                                    <a href="/irm/certification" class="btn btn-outline btn-sm" title="<?= _e('irm.my_access.btn_recert_title') ?>"><?= _e('irm.common.btn_certification_short') ?></a>
                                                <?php endif; ?>
                                                <?php if ($canViewActualImports && in_array($ci->type->value, ['software', 'cloud_service'], true)): ?>
                                                    <a href="/irm/actual-entitlements?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-sm" title="<?= _e('irm.my_access.btn_actual_imports_title') ?>"><?= _e('irm.my_access.btn_actual_imports') ?></a>
                                                <?php endif; ?>
                                            <?php elseif ($roleKey === 'access_manager' && $canViewQueue): ?>
                                                <a href="/irm/queue" class="btn btn-outline btn-sm" title="<?= _e('irm.my_access.btn_provisioning_title') ?>"><?= _e('irm.my_access.btn_provisioning') ?></a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $tableFooterTotal = count($items);
            $tableFooterKey = $subFsKey;
            require __DIR__ . '/../partials/table_footer.php';
            ?>
            </div>
        <?php }; ?>

        <div id="tab-business-owner" class="ci-tab-content <?= $activeTab === 'business_owner' ? 'active' : '' ?>">
            <?php $renderCiTable($boList, 'business_owner', __('irm.my_access.ci_empty_business_owner'), __('irm.my_access.tab_business_owner')); ?>
        </div>

        <div id="tab-technical-owner" class="ci-tab-content <?= $activeTab === 'technical_owner' ? 'active' : '' ?>">
            <?php $renderCiTable($toList, 'technical_owner', __('irm.my_access.ci_empty_technical_owner'), __('irm.my_access.tab_technical_owner')); ?>
        </div>

        <div id="tab-access-manager" class="ci-tab-content <?= $activeTab === 'access_manager' ? 'active' : '' ?>">
            <?php $renderCiTable($amList, 'access_manager', __('irm.my_access.ci_empty_access_manager'), __('irm.my_access.tab_access_manager')); ?>
        </div>
    <?php endif; ?>
</div>
