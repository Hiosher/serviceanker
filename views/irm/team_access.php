<?php
declare(strict_types=1);

/**
 * @var array<int, array{user_position: \App\Models\UserPosition, entitlements: list<\App\Models\IrmUserEntitlement>}> $teamMembers
 */
?>
<div class="card">
    <?php if (empty($teamMembers)): ?>
        <div class="irm-empty-box">
            <?= _e('irm.team_access.empty_team') ?>
        </div>
    <?php else: ?>
        <div class="irm-team-list">
            <?php foreach ($teamMembers as $userId => $item): ?>
                <?php
                $up = $item['user_position'];
                $entitlements = $item['entitlements'];
                $memberFsKey = 'irm_team_member_' . (int) $userId;
                ?>
                <div class="irm-team-member-card" data-table-fullscreen-card="true" data-fs-key="<?= e($memberFsKey) ?>" data-fs-title="<?= e($up->userName . ' – ' . $up->positionName) ?>">
                    <div class="irm-team-member-header">
                        <div>
                            <strong><?= e($up->userName) ?></strong>
                            <span class="text-muted"><?= _e('irm.team_access.position_label', ['name' => $up->positionName, 'code' => $up->positionCode]) ?></span>
                        </div>
                        <div>
                            <span class="badge badge-info"><?= _e('irm.entitlements.count_badge', ['count' => count($entitlements)]) ?></span>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('irm.common.col_ci') ?></th>
                                    <th><?= _e('irm.common.col_entitlement') ?></th>
                                    <th><?= _e('irm.common.col_type') ?></th>
                                    <th><?= _e('irm.common.col_valid_until') ?></th>
                                    <th><?= _e('irm.common.col_status') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($entitlements)): ?>
                                    <tr>
                                        <td colspan="5" class="empty-cell"><?= _e('irm.team_access.empty_entitlements') ?></td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($entitlements as $ue): ?>
                                        <tr>
                                            <td><strong><?= e($ue->ciName ?? '–') ?></strong></td>
                                            <td>
                                                <?= e($ue->entitlementName) ?>
                                                <code class="text-mono irm-code-sm"><?= e($ue->entitlementIdentifier) ?></code>
                                            </td>
                                            <td>
                                                <span class="badge <?= e($ue->assignmentType->badgeClass()) ?>">
                                                    <?= e($ue->assignmentType->label()) ?>
                                                </span>
                                            </td>
                                            <td><?= e($ue->validUntil ?? __('irm.common.permanent')) ?></td>
                                            <td>
                                                <span class="badge <?= e($ue->status->badgeClass()) ?>">
                                                    <?= e($ue->status->label()) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $tableFooterTotal = count($entitlements);
                    $tableFooterKey = $memberFsKey;
                    require __DIR__ . '/../partials/table_footer.php';
                    ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
