<?php
declare(strict_types=1);

use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;

/**
 * @var list<\App\Models\ChangeRequest> $changes
 * @var array{total: int, open: int, cab_review: int, scheduled: int, implementing: int, emergency: int, completed_30d: int} $kpis
 * @var list<array{approval: \App\Models\ChangeApproval, change_number: string, change_title: string, change_phase: string, planned_start_at: string}> $pendingApprovals
 * @var bool $isRequesterOnly
 * @var ChangeCategory|null $selectedCategory
 * @var ChangePhase|null $selectedPhase
 * @var ChangeRiskLevel|null $selectedRisk
 * @var ChangeTargetType|null $selectedTargetType
 * @var string $searchQuery
 */

$canCreateChange = \App\Core\Session::hasPermission('change.create')
    && !is_revisor();

$canManageChange = \App\Core\Session::hasPermission('change.manage')
    && !is_revisor();
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('changes.index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($changes)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/changes/calendar" class="btn btn-outline btn-sm">
            <?= svg_icon('calendar') ?> <?= _e('changes.index.btn_calendar') ?>
        </a>
        <?php if ($canManageChange): ?>
            <a href="/admin/change-templates" class="btn btn-outline btn-sm">
                <?= svg_icon('settings') ?> <?= _e('changes.index.btn_config') ?>
            </a>
        <?php endif; ?>
        <?php if ($canCreateChange): ?>
            <a href="/changes/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('changes.index.btn_plan') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- KPI-Karten -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label"><?= _e('changes.index.kpi_scheduled') ?></div>
        <div class="stat-value"><?= e($kpis['scheduled'] ?? 0) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('changes.index.kpi_cab_review') ?></div>
        <div class="stat-value"><?= e($kpis['cab_review'] ?? 0) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('changes.index.kpi_implementing') ?></div>
        <div class="stat-value"><?= e($kpis['implementing'] ?? 0) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('changes.index.kpi_completed_30d') ?></div>
        <div class="stat-value"><?= e($kpis['completed_30d'] ?? 0) ?></div>
    </div>
</div>

<?php if (!empty($pendingApprovals)): ?>
<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="changes_pending_approvals">
    <div class="card-header">
        <h3><?= svg_icon('check-circle') ?> <?= _e('changes.index.pending_approvals_title', ['count' => count($pendingApprovals)]) ?></h3>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th><?= _e('changes.index.th_number') ?></th>
                        <th><?= _e('changes.index.th_title') ?></th>
                        <th><?= _e('changes.index.th_approval_stage') ?></th>
                        <th><?= _e('changes.index.th_planned_start') ?></th>
                        <th><?= _e('changes.index.th_action') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingApprovals as $item): ?>
                        <?php
                        $appr = $item['approval'];
                        $plannedStartRaw = (string) $item['planned_start_at'];
                        $plannedStartFormatted = null;
                        if ($plannedStartRaw !== '') {
                            try {
                                $plannedStartFormatted = format_datetime(new \DateTimeImmutable($plannedStartRaw, new \DateTimeZone('UTC')));
                            } catch (\Throwable) {
                                $plannedStartFormatted = null;
                            }
                        }
                        ?>
                        <tr>
                            <td><strong><?= e($item['change_number']) ?></strong></td>
                            <td><?= e($item['change_title']) ?></td>
                            <td><?= e($appr->stepName) ?></td>
                            <td>
                                <?php if ($plannedStartFormatted !== null): ?>
                                    <?= _e('changes.common.datetime_display', ['datetime' => $plannedStartFormatted]) ?>
                                <?php else: ?>
                                    <?= e($plannedStartRaw) ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/changes/<?= e($appr->changeId) ?>" class="btn btn-outline btn-sm"><?= _e('changes.index.btn_review_decide') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    $tableFooterTotal = count($pendingApprovals);
    $tableFooterKey = 'changes_pending_approvals';
    require dirname(__DIR__) . '/partials/table_footer.php';
    ?>
</div>
<?php endif; ?>

<!-- Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/changes" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="f_q"><?= _e('changes.index.filter_search_label') ?></label>
            <input type="text" id="f_q" name="q" class="form-control form-control-sm"
                   value="<?= e($searchQuery) ?>" placeholder="<?= _e('changes.index.filter_search_placeholder') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="f_category"><?= _e('changes.index.filter_category_label') ?></label>
            <select id="f_category" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('changes.index.filter_category_all') ?></option>
                <?php foreach (ChangeCategory::cases() as $cc): ?>
                    <option value="<?= e($cc->value) ?>" <?= $selectedCategory === $cc ? 'selected' : '' ?>>
                        <?= e($cc->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="f_phase"><?= _e('changes.index.filter_phase_label') ?></label>
            <select id="f_phase" name="phase" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('changes.index.filter_phase_all') ?></option>
                <?php foreach (ChangePhase::cases() as $cp): ?>
                    <option value="<?= e($cp->value) ?>" <?= $selectedPhase === $cp ? 'selected' : '' ?>>
                        <?= e($cp->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="f_risk"><?= _e('changes.index.filter_risk_label') ?></label>
            <select id="f_risk" name="risk" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('changes.index.filter_risk_all') ?></option>
                <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                    <option value="<?= e($rl->value) ?>" <?= $selectedRisk === $rl ? 'selected' : '' ?>>
                        <?= e($rl->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="f_target"><?= _e('changes.index.filter_target_label') ?></label>
            <select id="f_target" name="target" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('changes.index.filter_target_all') ?></option>
                <?php foreach (ChangeTargetType::cases() as $tt): ?>
                    <option value="<?= e($tt->value) ?>" <?= $selectedTargetType === $tt ? 'selected' : '' ?>>
                        <?= e($tt->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('changes.index.btn_filter') ?></button>
            <?php if ($searchQuery !== '' || $selectedCategory !== null || $selectedPhase !== null || $selectedRisk !== null || $selectedTargetType !== null): ?>
                <a href="/changes" class="btn btn-outline btn-sm"><?= _e('changes.index.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Change-Liste -->
<div class="card<?= table_viewport_class($pagination ?? null, empty($pendingApprovals)) ?>"<?= table_viewport_attrs($pagination ?? null, empty($pendingApprovals), 56) ?> data-table-fullscreen-card="true" data-fs-key="changes">
    <div class="card-body">
        <?php if (empty($changes)): ?>
            <div class="empty-state">
                <p><?= _e('changes.index.empty_message') ?></p>
                <?php if ($canCreateChange): ?>
                    <a href="/changes/create" class="btn btn-outline btn-sm"><?= _e('changes.index.btn_plan_first') ?></a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th><?= _e('changes.index.th_number') ?></th>
                            <th><?= _e('changes.index.th_title_target') ?></th>
                            <th><?= _e('changes.index.th_category') ?></th>
                            <th><?= _e('changes.index.th_risk') ?></th>
                            <th><?= _e('changes.index.th_phase') ?></th>
                            <th><?= _e('changes.index.th_window') ?></th>
                            <th><?= _e('changes.index.th_assignee') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($changes as $chg): ?>
                            <tr>
                                <td>
                                    <a href="/changes/<?= e($chg->id) ?>"><strong><?= e($chg->changeNumber) ?></strong></a>
                                    <?php if ($chg->isEmergencyFastTrack): ?>
                                        <div><span class="badge badge-danger"><?= _e('changes.index.badge_emergency_fast_track') ?></span></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/changes/<?= e($chg->id) ?>"><?= e($chg->title) ?></a>
                                    <div class="text-muted text-sm">
                                        <?php if ($chg->targetsDeploymentType()): ?>
                                            <?= svg_icon($chg->deploymentTypeIcon ?? 'layers') ?>
                                            <?= e($chg->deploymentTypeName ?? __('changes.common.deployment_type_fallback')) ?>
                                        <?php else: ?>
                                            <?= svg_icon('database') ?>
                                            <?= _e('changes.common.cmdb_assets_count', ['count' => (int) $chg->affectedCiCount]) ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?= e($chg->changeCategory->badgeClass()) ?>">
                                        <?= e($chg->changeCategory->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= e($chg->riskLevel->badgeClass()) ?>">
                                        <?= e($chg->riskLevel->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= e($chg->changePhase->badgeClass()) ?>">
                                        <?= e($chg->changePhase->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <div><?= _e('changes.common.datetime_display', ['datetime' => format_datetime($chg->plannedStartAt)]) ?></div>
                                    <div class="text-muted text-sm"><?= _e('changes.index.window_until', ['datetime' => format_datetime($chg->plannedEndAt)]) ?></div>
                                </td>
                                <td>
                                    <?= e($chg->assignedUserName ?? __('changes.common.unassigned')) ?>
                                    <?php if ($chg->serviceCenterName !== null): ?>
                                        <div class="text-muted text-sm"><?= e($chg->serviceCenterName) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php $paginationItemCount = count($changes); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
