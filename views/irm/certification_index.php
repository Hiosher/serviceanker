<?php
declare(strict_types=1);

/**
 * @var string|null $activeTab
 * @var list<\App\Models\IrmCertificationCampaign> $campaigns
 * @var int|null $campaignsTotalCount
 * @var list<\App\DTOs\CertificationScheduleOverviewRowDto>|null $scheduleRows
 * @var array{total: int, scheduled: int, due_soon: int, overdue_blocked: int, active: int}|null $scheduleSummary
 * @var array{q: string, status: string, interval: string, type: string}|null $scheduleFilters
 * @var \App\DTOs\CertificationScheduleSettingsDto|null $scheduleSettings
 * @var list<\App\Enums\IrmCertificationInterval>|null $scheduleIntervals
 * @var list<\App\Enums\IrmScheduleComplianceStatus>|null $scheduleStatuses
 * @var list<\App\Enums\IrmCampaignType>|null $scheduleCampaignTypes
 * @var bool|null $canViewSchedules
 * @var bool|null $canEditGlobalSettings
 * @var bool|null $canExportSchedules
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\User>|null $activeUsers
 * @var list<\App\Models\IrmTargetSystemSnapshot> $snapshots
 */
$activeTab = ($activeTab ?? 'campaigns') === 'schedules' ? 'schedules' : 'campaigns';
$snapshots = $snapshots ?? [];
$scheduleRows = $scheduleRows ?? [];
$scheduleSummary = $scheduleSummary ?? ['total' => 0, 'scheduled' => 0, 'due_soon' => 0, 'overdue_blocked' => 0, 'active' => 0];
$scheduleFilters = $scheduleFilters ?? ['q' => '', 'status' => '', 'interval' => '', 'type' => '', 'access_control' => 'relevant'];
$scheduleFilters['access_control'] = $scheduleFilters['access_control'] ?? 'relevant';
$scheduleSettings = $scheduleSettings ?? new \App\DTOs\CertificationScheduleSettingsDto();
$scheduleIntervals = $scheduleIntervals ?? \App\Enums\IrmCertificationInterval::cases();
$scheduleStatuses = $scheduleStatuses ?? \App\Enums\IrmScheduleComplianceStatus::cases();
$scheduleCampaignTypes = $scheduleCampaignTypes ?? \App\Enums\IrmCampaignType::cases();
$accessControlStatuses = $accessControlStatuses ?? \App\Enums\CiAccessControlStatus::cases();
$canEditAccessControlGlobal = isset($canEditAccessControlGlobal) ? (bool) $canEditAccessControlGlobal : false;
$activeUsers = $activeUsers ?? $users;
$campaignsTotalCount = $campaignsTotalCount ?? (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($campaigns));

$canReview = isset($canReview)
    ? (bool) $canReview
    : (!is_revisor() && (
        \App\Core\Session::hasPermission('irm.certification.review')
        || \App\Core\Session::hasPermission('irm.admin')
    ));
$canViewSchedules = isset($canViewSchedules) ? (bool) $canViewSchedules : false;
$canEditGlobalSettings = isset($canEditGlobalSettings) ? (bool) $canEditGlobalSettings : false;
$canExportSchedules = isset($canExportSchedules) ? (bool) $canExportSchedules : false;
$canViewActualImports = isset($canViewActualImports)
    ? (bool) $canViewActualImports
    : (\App\Core\Session::hasPermission('irm.target_systems.import')
        || \App\Core\Session::hasPermission('irm.audit.view'));
$canViewEntitlements = isset($canViewEntitlements)
    ? (bool) $canViewEntitlements
    : (\App\Core\Session::hasPermission('irm.ci.manage_entitlements')
        || \App\Core\Session::hasPermission('irm.audit.view'));
$canViewPositions = isset($canViewPositions)
    ? (bool) $canViewPositions
    : (\App\Core\Session::hasPermission('irm.positions.manage')
        || \App\Core\Session::hasPermission('irm.audit.view')
        || \App\Core\Session::hasPermission('system.settings'));

$preSelectedCiId = isset($preSelectedCiId) ? (int) $preSelectedCiId : 0;
$preSelectedSnapshotId = isset($preSelectedSnapshotId) ? (int) $preSelectedSnapshotId : 0;
$preSelectedType = isset($preSelectedType) ? (string) $preSelectedType : 'soll_soll';

$hasScheduleFilters = $scheduleFilters['q'] !== ''
    || $scheduleFilters['status'] !== ''
    || $scheduleFilters['interval'] !== ''
    || $scheduleFilters['type'] !== ''
    || $scheduleFilters['access_control'] !== 'relevant';

$scheduleExportParams = array_filter([
    'q'              => $scheduleFilters['q'] !== '' ? $scheduleFilters['q'] : null,
    'status'         => $scheduleFilters['status'] !== '' ? $scheduleFilters['status'] : null,
    'interval'       => $scheduleFilters['interval'] !== '' ? $scheduleFilters['interval'] : null,
    'type'           => $scheduleFilters['type'] !== '' ? $scheduleFilters['type'] : null,
    'access_control' => $scheduleFilters['access_control'] !== 'relevant' ? $scheduleFilters['access_control'] : null,
], static fn($v): bool => $v !== null);
$scheduleExportUrl = '/irm/certification/schedules/export'
    . ($scheduleExportParams !== [] ? ('?' . http_build_query($scheduleExportParams)) : '');
$csrfToken = \App\Core\Session::getCsrfToken();
?>
<div data-irm-certification-root="true">
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <?php if ($canViewSchedules): ?>
            <nav class="data-tabs-nav mb-none" aria-label="<?= _e('irm.certification_index.tabs_aria') ?>">
                <a href="/irm/certification" class="data-tab-link <?= $activeTab === 'campaigns' ? 'active' : '' ?>">
                    <?= svg_icon('shield') ?> <?= _e('irm.certification_index.tab_campaigns', ['count' => (int) $campaignsTotalCount]) ?>
                </a>
                <a href="/irm/certification?tab=schedules" class="data-tab-link <?= $activeTab === 'schedules' ? 'active' : '' ?>">
                    <?= svg_icon('calendar') ?> <?= _e('irm.certification_index.tab_schedules', ['count' => (int) $scheduleSummary['scheduled']]) ?>
                </a>
            </nav>
        <?php else: ?>
            <span class="badge badge-neutral"><?= _e('irm.certification_index.count_badge', ['count' => (int) $campaignsTotalCount]) ?></span>
        <?php endif; ?>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canEditGlobalSettings): ?>
            <button type="button" class="btn btn-sm btn-outline" data-modal-open="modal-irm-schedule-settings">
                <?= svg_icon('settings') ?> <?= _e('irm.schedules.btn_global_settings') ?>
            </button>
        <?php endif; ?>
        <?php if ($activeTab === 'schedules' && $canExportSchedules): ?>
            <a href="<?= safe_href($scheduleExportUrl) ?>" class="btn btn-sm btn-outline">
                <?= svg_icon('download') ?> <?= _e('irm.schedules.btn_export_csv') ?>
            </a>
        <?php endif; ?>
        <?php if ($canViewActualImports): ?>
            <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline"><?= svg_icon('database') ?> <?= _e('irm.certification_index.btn_actual_imports') ?></a>
        <?php endif; ?>
        <?php if ($canViewEntitlements): ?>
            <a href="/irm/entitlements" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_blueprints') ?></a>
        <?php endif; ?>
        <?php if ($canViewPositions): ?>
            <a href="/irm/positions" class="btn btn-sm btn-outline"><?= _e('irm.common.btn_positions_short') ?></a>
        <?php endif; ?>
    </div>
</div>

<?php if ($activeTab === 'schedules' && $canViewSchedules): ?>
    <div class="grid-stats mb-lg">
        <div class="card stat-card">
            <div class="stat-label"><?= _e('irm.schedules.kpi_scheduled') ?></div>
            <div class="stat-value"><?= e(format_number((int) $scheduleSummary['scheduled'])) ?></div>
            <div class="stat-meta"><?= _e('irm.schedules.count_badge', ['count' => (int) $scheduleSummary['total']]) ?></div>
        </div>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('irm.schedules.kpi_due_soon') ?></div>
            <div class="stat-value"><?= e(format_number((int) $scheduleSummary['due_soon'])) ?></div>
            <div class="stat-meta"><?= _e('irm.schedules.deadline_days_meta', ['days' => (int) $scheduleSettings->defaultDeadlineDays]) ?></div>
        </div>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('irm.schedules.kpi_overdue_blocked') ?></div>
            <div class="stat-value"><?= e(format_number((int) $scheduleSummary['overdue_blocked'])) ?></div>
            <div class="stat-meta"><?= _e('enums.irm_schedule_compliance_status.label.awaiting_snapshot') ?></div>
        </div>
        <div class="card stat-card">
            <div class="stat-label"><?= _e('irm.schedules.kpi_active_campaigns') ?></div>
            <div class="stat-value"><?= e(format_number((int) $scheduleSummary['active'])) ?></div>
            <div class="stat-meta"><?= _e('irm.certification_index.count_badge', ['count' => (int) $campaignsTotalCount]) ?></div>
        </div>
    </div>

    <section class="card filter-card mb-lg">
        <form method="GET" action="/irm/certification" class="filter-bar">
            <input type="hidden" name="tab" value="schedules">
            <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
                <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
            <?php endif; ?>

            <div class="form-group filter-field-search">
                <label for="sched_q"><?= _e('irm.schedules.filter_search_label') ?></label>
                <input type="text" id="sched_q" name="q" class="form-control form-control-sm"
                       value="<?= e($scheduleFilters['q']) ?>"
                       placeholder="<?= _e('irm.schedules.filter_search_ph') ?>">
            </div>

            <div class="form-group filter-field">
                <label for="sched_status"><?= _e('irm.schedules.filter_status_label') ?></label>
                <select id="sched_status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('irm.schedules.filter_status_all') ?></option>
                    <?php foreach ($scheduleStatuses as $st): ?>
                        <option value="<?= e($st->value) ?>" <?= $scheduleFilters['status'] === $st->value ? 'selected' : '' ?>>
                            <?= e($st->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="sched_interval"><?= _e('irm.schedules.filter_interval_label') ?></label>
                <select id="sched_interval" name="interval" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('irm.schedules.filter_interval_all') ?></option>
                    <?php foreach ($scheduleIntervals as $iv): ?>
                        <option value="<?= e($iv->value) ?>" <?= $scheduleFilters['interval'] === $iv->value ? 'selected' : '' ?>>
                            <?= e($iv->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="sched_type"><?= _e('irm.schedules.filter_type_label') ?></label>
                <select id="sched_type" name="type" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('irm.schedules.filter_type_all') ?></option>
                    <?php foreach ($scheduleCampaignTypes as $ct): ?>
                        <option value="<?= e($ct->value) ?>" <?= $scheduleFilters['type'] === $ct->value ? 'selected' : '' ?>>
                            <?= e($ct->shortLabel()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="sched_ac"><?= _e('irm.schedules.filter_access_control_label') ?></label>
                <select id="sched_ac" name="access_control" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="relevant" <?= $scheduleFilters['access_control'] === 'relevant' ? 'selected' : '' ?>>
                        <?= _e('irm.schedules.filter_access_control_relevant') ?>
                    </option>
                    <?php foreach ($accessControlStatuses as $acs): ?>
                        <option value="<?= e($acs->value) ?>" <?= $scheduleFilters['access_control'] === $acs->value ? 'selected' : '' ?>>
                            <?= e($acs->label()) ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="all" <?= $scheduleFilters['access_control'] === 'all' ? 'selected' : '' ?>>
                        <?= _e('irm.schedules.filter_access_control_all') ?>
                    </option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-outline btn-sm"><?= svg_icon('search') ?> <?= _e('irm.schedules.filter_search_label') ?></button>
                <?php if ($hasScheduleFilters): ?>
                    <a href="/irm/certification?tab=schedules" class="btn btn-ghost btn-sm"><?= _e('irm.schedules.filter_reset') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th><?= _e('irm.schedules.col_ci') ?></th>
                        <th><?= _e('irm.schedules.col_interval') ?></th>
                        <th><?= _e('irm.schedules.col_next_due') ?></th>
                        <th><?= _e('irm.schedules.col_reviewer') ?></th>
                        <th><?= _e('irm.schedules.col_last_completed') ?></th>
                        <th><?= _e('irm.schedules.col_compliance') ?></th>
                        <th class="text-right"><?= _e('irm.schedules.col_actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($scheduleRows)): ?>
                        <tr>
                            <td colspan="7" class="empty-cell"><?= _e('irm.schedules.empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($scheduleRows as $row): ?>
                            <?php
                            $sched = $row->schedule;
                            $interval = $sched?->intervalType ?? \App\Enums\IrmCertificationInterval::NONE;
                            $campType = $sched?->campaignType ?? \App\Enums\IrmCampaignType::SOLL_SOLL;
                            $isOverdueRow = $interval->isScheduled()
                                && $sched?->nextDueDate !== null
                                && $sched->nextDueDate <= gmdate('Y-m-d')
                                && $row->activeCampaign === null;
                            $editPayload = json_encode([
                                'ci_id'                        => $row->ci->id,
                                'ci_name'                      => $row->ci->name,
                                'ci_number'                    => $row->ci->ciNumber,
                                'interval_type'                => $interval->value,
                                'campaign_type'                => $campType->value,
                                'next_due_date'                => $sched?->nextDueDate ?? '',
                                'default_reviewer_id'          => $sched?->defaultReviewerId ?? '',
                                'deadline_days_override'       => $sched?->deadlineDaysOverride ?? '',
                                'auto_start_on_fresh_snapshot' => $sched !== null ? $sched->autoStartOnFreshSnapshot : true,
                                'suggested_by_interval'        => $row->suggestedDatesByInterval,
                            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                            $acStatus = $row->ci->accessControlStatus;
                            $acPayload = json_encode([
                                'ci_id'                 => $row->ci->id,
                                'ci_name'               => $row->ci->name,
                                'ci_number'             => $row->ci->ciNumber,
                                'access_control_status' => $acStatus->value,
                            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= safe_href('/cmdb/' . (int) $row->ci->id) ?>" class="irm-link-strong">
                                        <?= e($row->ci->name) ?>
                                    </a>
                                    <div class="text-muted irm-subtext-xs">
                                        <span class="text-mono"><?= e($row->ci->ciNumber) ?></span>
                                        &bull;
                                        <?= _e('irm.schedules.active_entitlements_meta', ['count' => (int) $row->activeEntitlementCount]) ?>
                                        &bull;
                                        <span class="badge <?= e($acStatus->badgeClass()) ?>" title="<?= e($acStatus->label()) ?>">
                                            <?= e($acStatus->shortLabel()) ?>
                                        </span>
                                    </div>
                                    <?php if ($acStatus === \App\Enums\CiAccessControlStatus::UNKNOWN): ?>
                                        <div class="text-muted irm-subtext-xs"><?= _e('irm.schedules.access_control_unknown_hint') ?></div>
                                    <?php elseif ($acStatus === \App\Enums\CiAccessControlStatus::NO): ?>
                                        <div class="text-muted irm-subtext-xs"><?= _e('irm.schedules.access_control_no_hint') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="irm-badge-group">
                                        <span class="badge <?= e($interval->badgeClass()) ?>"><?= e($interval->label()) ?></span>
                                        <?php if ($interval->isScheduled()): ?>
                                            <span class="badge <?= e($campType->badgeClass()) ?>"><?= e($campType->shortLabel()) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($interval->isScheduled()): ?>
                                        <div class="text-muted irm-subtext-xs"><?= _e('irm.schedules.deadline_days_meta', ['days' => (int) $row->effectiveDeadlineDays]) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($interval->isScheduled() && $sched?->nextDueDate !== null): ?>
                                        <span class="<?= $isOverdueRow ? 'text-danger text-bold' : '' ?>">
                                            <?= e($sched->nextDueDate) ?>
                                        </span>
                                        <?php if ($campType->requiresSnapshot()): ?>
                                            <div class="text-muted irm-subtext-xs">
                                                <?php if ($row->latestSnapshot !== null && $row->hasFreshSnapshot): ?>
                                                    <?= _e('irm.schedules.snapshot_fresh_meta', ['date' => $row->latestSnapshot->snapshotDate]) ?>
                                                <?php elseif ($row->latestSnapshot !== null): ?>
                                                    <?= _e('irm.schedules.snapshot_stale_meta', ['date' => $row->latestSnapshot->snapshotDate]) ?>
                                                <?php else: ?>
                                                    <?= _e('irm.schedules.snapshot_missing_meta') ?>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row->effectiveReviewerName !== null): ?>
                                        <strong><?= e($row->effectiveReviewerName) ?></strong>
                                        <div class="text-muted irm-subtext-xs">
                                            <?php if ($row->effectiveReviewerSource === 'default_reviewer'): ?>
                                                <?= _e('irm.schedules.reviewer_source_default') ?>
                                            <?php elseif ($row->effectiveReviewerSource === 'business_owner_position'): ?>
                                                <?= _e('irm.schedules.reviewer_source_position') ?>
                                            <?php else: ?>
                                                <?= _e('irm.schedules.reviewer_source_legacy') ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-danger irm-subtext-xs"><?= _e('irm.schedules.reviewer_missing') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row->latestCompletedCampaign !== null): ?>
                                        <a href="<?= safe_href('/irm/certification/' . (int) $row->latestCompletedCampaign->id) ?>" class="irm-subtext-xs">
                                            <?= e(format_date($row->latestCompletedCampaign->completedAt ?? $row->latestCompletedCampaign->createdAt)) ?>
                                        </a>
                                    <?php elseif ($sched?->lastCompletedAt !== null): ?>
                                        <span class="irm-subtext-xs"><?= e(format_date($sched->lastCompletedAt)) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted irm-subtext-xs"><?= _e('irm.schedules.no_completed_yet') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= e($row->complianceStatus->badgeClass()) ?>">
                                        <?= e($row->complianceStatus->label()) ?>
                                    </span>
                                    <?php if ($row->blockerMessage !== null && $row->blockerMessage !== ''): ?>
                                        <div class="text-muted irm-subtext-xs"><?= e($row->blockerMessage) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right">
                                    <div class="table-actions">
                                        <?php if ($row->activeCampaign !== null): ?>
                                            <a href="<?= safe_href('/irm/certification/' . (int) $row->activeCampaign->id) ?>" class="btn btn-xs btn-outline">
                                                <?= _e('irm.schedules.btn_open_active') ?>
                                            </a>
                                        <?php elseif ($row->canQuickStart): ?>
                                            <form method="POST" action="<?= safe_href('/irm/certification/schedules/' . (int) $row->ci->id . '/start') ?>" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="return_to" value="schedules">
                                                <button type="submit"
                                                        class="btn btn-xs btn-outline"
                                                        data-confirm="<?= _e('irm.schedules.quick_start_confirm', ['ci' => $row->ci->name]) ?>"
                                                        data-confirm-title="<?= _e('irm.schedules.quick_start_confirm_title') ?>">
                                                    <?= svg_icon('play') ?> <?= _e('irm.schedules.btn_quick_start') ?>
                                                </button>
                                            </form>
                                        <?php elseif ($row->complianceStatus === \App\Enums\IrmScheduleComplianceStatus::AWAITING_SNAPSHOT && $canViewActualImports): ?>
                                            <a href="<?= safe_href('/irm/actual-entitlements?ci_id=' . (int) $row->ci->id) ?>" class="btn btn-xs btn-outline">
                                                <?= svg_icon('upload') ?> <?= _e('irm.schedules.btn_upload_snapshot') ?>
                                            </a>
                                        <?php endif; ?>

                                        <?php if ($row->canEdit && $acStatus->allowsRecertification()): ?>
                                            <button type="button"
                                                    class="btn btn-xs btn-outline"
                                                    data-irm-schedule-edit="true"
                                                    data-payload="<?= e((string) $editPayload) ?>">
                                                <?= svg_icon('edit') ?> <?= _e('irm.schedules.btn_configure') ?>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($canEditAccessControlGlobal || $row->canEdit): ?>
                                            <button type="button"
                                                    class="btn btn-xs btn-outline"
                                                    data-irm-ac-classify="true"
                                                    data-payload="<?= e((string) $acPayload) ?>">
                                                <?= svg_icon('shield') ?> <?= _e('irm.schedules.btn_classify_access_control') ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php $paginationItemCount = count($scheduleRows); require dirname(__DIR__) . '/partials/pagination.php'; ?>
    </div>

    <div id="modal-irm-schedule-edit" class="app-modal-overlay" data-modal-overlay="true">
        <div class="app-modal-dialog">
            <div class="flex-between mb-lg">
                <h3 class="mt-none mb-none" id="irm-schedule-modal-title"><?= _e('irm.schedules.modal_edit_title') ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-schedule-edit" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
            </div>
            <form method="POST" action="/irm/certification/schedules/0" class="form-stack" data-irm-schedule-form="true">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="return_to" value="schedules">

                <div class="text-muted irm-subtext-xs" id="irm-schedule-modal-ci-label"></div>

                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="sched_edit_interval"><?= _e('irm.schedules.field_interval') ?></label>
                        <select id="sched_edit_interval" name="interval_type" class="form-control" data-schedule-interval="true" required>
                            <?php foreach ($scheduleIntervals as $iv): ?>
                                <option value="<?= e($iv->value) ?>"><?= e($iv->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none" data-schedule-active-field="true">
                        <label for="sched_edit_type"><?= _e('irm.schedules.field_campaign_type') ?></label>
                        <select id="sched_edit_type" name="campaign_type" class="form-control" data-schedule-type="true">
                            <?php foreach ($scheduleCampaignTypes as $ct): ?>
                                <option value="<?= e($ct->value) ?>"><?= e($ct->shortLabel()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid-two-col" data-schedule-active-field="true">
                    <div class="form-group mb-none">
                        <label for="sched_edit_next_due"><?= _e('irm.schedules.field_next_due_date') ?></label>
                        <input type="date" id="sched_edit_next_due" name="next_due_date" class="form-control" data-schedule-due="true">
                        <small class="text-muted"><?= _e('irm.schedules.field_next_due_hint') ?></small>
                    </div>
                    <div class="form-group mb-none">
                        <label for="sched_edit_deadline_days"><?= _e('irm.schedules.field_deadline_override') ?></label>
                        <input type="number" id="sched_edit_deadline_days" name="deadline_days_override" class="form-control" min="1" max="365"
                               placeholder="<?= _e('irm.schedules.field_deadline_override_ph', ['days' => (int) $scheduleSettings->defaultDeadlineDays]) ?>">
                    </div>
                </div>

                <div class="form-group mb-none" data-schedule-active-field="true">
                    <label for="sched_edit_reviewer"><?= _e('irm.schedules.field_default_reviewer') ?></label>
                    <select id="sched_edit_reviewer" name="default_reviewer_id" class="form-control">
                        <option value=""><?= _e('irm.schedules.field_default_reviewer_auto') ?></option>
                        <?php foreach ($activeUsers as $u): ?>
                            <option value="<?= (int) $u->id ?>"><?= e($u->fullName()) ?> (<?= e($u->username) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none is-hidden" data-schedule-soll-ist-only="true">
                    <label class="checkbox-label">
                        <input type="checkbox" id="sched_edit_auto_snapshot" name="auto_start_on_fresh_snapshot" value="1" checked>
                        <span><?= _e('irm.schedules.field_auto_start_snapshot') ?></span>
                    </label>
                </div>

                <div class="form-group mb-none">
                    <label for="sched_edit_reason" data-schedule-reason-label="true"><?= _e('irm.schedules.field_change_reason') ?></label>
                    <textarea id="sched_edit_reason" name="change_reason" class="form-control" rows="2"
                              data-schedule-reason-input="true"
                              placeholder="<?= _e('irm.schedules.field_change_reason_ph') ?>"></textarea>
                </div>

                <div class="form-actions-end">
                    <button type="button" class="btn btn-outline" data-modal-close="modal-irm-schedule-edit"><?= _e('cmdb.common.btn_cancel') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _e('irm.schedules.btn_save_schedule') ?></button>
                </div>
            </form>
        </div>
    </div>

    <div id="modal-irm-access-control" class="app-modal-overlay" data-modal-overlay="true">
        <div class="app-modal-dialog">
            <div class="flex-between mb-lg">
                <h3 class="mt-none mb-none"><?= _e('irm.schedules.modal_access_control_title') ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-access-control" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
            </div>
            <form method="POST" action="/cmdb/0/access-control" class="form-stack" data-access-control-form="true" data-original-ac-status="unknown">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="return_to" value="schedules">

                <div class="text-muted irm-subtext-xs" id="irm-ac-modal-ci-label"></div>

                <div class="form-group mb-none">
                    <label for="irm_ac_status_select"><?= _e('cmdb.form.access_control_status') ?></label>
                    <select id="irm_ac_status_select" name="access_control_status" class="form-control" data-ac-status-select="true" required>
                        <?php foreach ($accessControlStatuses as $acs): ?>
                            <option value="<?= e($acs->value) ?>"><?= e($acs->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none is-hidden" data-ac-reason-group="true">
                    <label for="irm_ac_reason_input" data-ac-reason-label="true"><?= _e('cmdb.form.access_control_change_reason') ?></label>
                    <textarea id="irm_ac_reason_input" name="reason" class="form-control" rows="2"
                              data-ac-reason-input="true"
                              placeholder="<?= _e('cmdb.form.access_control_change_reason_ph') ?>"></textarea>
                </div>

                <div class="form-actions-end">
                    <button type="button" class="btn btn-outline" data-modal-close="modal-irm-access-control"><?= _e('cmdb.common.btn_cancel') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _e('cmdb.common.btn_save') ?></button>
                </div>
            </form>
        </div>
    </div>

<?php else: ?>
<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>

    <?php if ($canReview): ?>
    <div class="irm-card-section">
        <h3 class="irm-section-title"><?= _e('irm.certification_index.create_heading') ?></h3>
        <form method="POST" action="/irm/certification" class="irm-inline-create-grid" data-irm-campaign-form="true">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group mb-none">
                <label for="campaign_type"><?= _e('irm.certification_index.field_type') ?></label>
                <select id="campaign_type" name="campaign_type" class="form-control" required>
                    <option value="soll_soll" <?= $preSelectedType === 'soll_soll' ? 'selected' : '' ?>>
                        <?= _e('irm.certification_index.type_soll_soll') ?>
                    </option>
                    <option value="soll_ist" <?= $preSelectedType === 'soll_ist' ? 'selected' : '' ?>>
                        <?= _e('irm.certification_index.type_soll_ist') ?>
                    </option>
                    <option value="combined" <?= $preSelectedType === 'combined' ? 'selected' : '' ?>>
                        <?= _e('irm.certification_index.type_combined') ?>
                    </option>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="name"><?= _e('irm.certification_index.field_name') ?></label>
                <input type="text" id="name" name="name" class="form-control" placeholder="<?= _e('irm.certification_index.field_name_ph') ?>" required>
            </div>

            <div class="form-group mb-none">
                <label for="ci_id"><?= _e('irm.common.ci_required') ?></label>
                <select id="ci_id" name="ci_id" class="form-control" data-searchable="true" required>
                    <option value=""><?= _e('irm.common.select_ci') ?></option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $preSelectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php $preNeedsSnapshot = in_array($preSelectedType, ['soll_ist', 'combined'], true); ?>
            <div class="form-group mb-none <?= $preNeedsSnapshot ? '' : 'is-hidden' ?>" id="snapshot_field_group">
                <label for="target_snapshot_id"><?= _e('irm.certification_index.field_snapshot') ?></label>
                <select id="target_snapshot_id" name="target_snapshot_id" class="form-control" data-searchable="true" <?= $preNeedsSnapshot ? 'required' : '' ?>>
                    <option value=""><?= _e('irm.certification_index.select_snapshot') ?></option>
                    <?php foreach ($snapshots as $snap): ?>
                        <option value="<?= (int) $snap->id ?>" data-ci="<?= (int) $snap->ciId ?>" <?= $preSelectedSnapshotId === $snap->id ? 'selected' : '' ?>>
                            <?= e($snap->name) ?> (<?= e($snap->ciName) ?> &bull; <?= e($snap->snapshotDate) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="reviewer_id"><?= _e('irm.certification_index.field_reviewer') ?></label>
                <select id="reviewer_id" name="reviewer_id" class="form-control" data-searchable="true" required>
                    <option value=""><?= _e('irm.certification_index.select_reviewer') ?></option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u->id ?>" <?= $u->id === (int) \App\Core\Session::get('user_id') ? 'selected' : '' ?>>
                            <?= e($u->fullName()) ?> (<?= e($u->username) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="deadline"><?= _e('irm.certification_index.field_deadline') ?></label>
                <input type="date" id="deadline" name="deadline" class="form-control" value="<?= e(date('Y-m-d', strtotime('+' . (int) $scheduleSettings->defaultDeadlineDays . ' days'))) ?>" required>
            </div>

            <div>
                <button type="submit" class="btn btn-primary irm-btn-block"><?= _e('irm.certification_index.btn_start') ?></button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('irm.certification_index.col_campaign') ?></th>
                    <th><?= _e('irm.common.col_type') ?></th>
                    <th><?= _e('irm.certification_index.col_origin') ?></th>
                    <th><?= _e('irm.common.col_ci') ?></th>
                    <th><?= _e('irm.certification_index.col_reviewer') ?></th>
                    <th><?= _e('irm.certification_index.col_deadline') ?></th>
                    <th><?= _e('irm.certification_index.col_deviations') ?></th>
                    <th><?= _e('irm.certification_index.col_progress') ?></th>
                    <th><?= _e('irm.common.col_status') ?></th>
                    <th class="text-right"><?= _e('irm.common.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($campaigns)): ?>
                    <tr>
                        <td colspan="10" class="empty-cell"><?= _e('irm.certification_index.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($campaigns as $camp): ?>
                        <tr>
                            <td>
                                <a href="<?= safe_href('/irm/certification/' . (int) $camp->id) ?>" class="irm-link-strong">
                                    <?= e($camp->name) ?>
                                </a>
                                <?php if ($camp->targetSnapshotName): ?>
                                    <div class="text-muted irm-subtext-xs"><?= _e('irm.certification_index.snapshot_label', ['name' => $camp->targetSnapshotName]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($camp->campaignType->badgeClass()) ?>">
                                    <?= e($camp->campaignType->shortLabel()) ?>
                                </span>
                                <?php if ($camp->campaignType === \App\Enums\IrmCampaignType::COMBINED): ?>
                                    <div class="text-muted irm-subtext-xs">
                                        <?= $camp->currentPhase === \App\Enums\IrmCampaignPhase::SOLL_IST
                                            ? _e('irm.certification_index.focus_combined_phase2')
                                            : _e('irm.certification_index.focus_combined_phase1') ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($camp->triggerSource->badgeClass()) ?>">
                                    <?= e($camp->triggerSource->label()) ?>
                                </span>
                                <?php if ($camp->scheduledDueDate !== null): ?>
                                    <div class="text-muted irm-subtext-xs"><?= _e('irm.certification_index.scheduled_due_label', ['date' => $camp->scheduledDueDate]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= e($camp->ciName) ?></strong></td>
                            <td><?= e($camp->reviewerName) ?></td>
                            <td>
                                <?php $isOverdue = ($camp->status === \App\Enums\IrmCampaignStatus::ACTIVE && $camp->deadline < date('Y-m-d')); ?>
                                <span class="<?= $isOverdue ? 'text-danger text-bold' : '' ?>">
                                    <?= e($camp->deadline) ?> <?= $isOverdue ? _e('irm.certification_index.overdue_suffix') : '' ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                $showDeltaBadges = $camp->campaignType === \App\Enums\IrmCampaignType::SOLL_IST
                                    || ($camp->campaignType === \App\Enums\IrmCampaignType::COMBINED
                                        && $camp->currentPhase === \App\Enums\IrmCampaignPhase::SOLL_IST);
                                ?>
                                <?php if ($showDeltaBadges): ?>
                                    <div class="irm-badge-group">
                                        <?php if ($camp->unauthorizedCount > 0): ?>
                                            <span class="badge badge-danger" title="<?= _e('irm.certification_index.badge_unauthorized_title') ?>"><?= _e('irm.certification_index.badge_unauthorized', ['count' => $camp->unauthorizedCount]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($camp->orphanCount > 0): ?>
                                            <span class="badge badge-danger" title="<?= _e('irm.certification_index.badge_orphan_title') ?>"><?= _e('irm.certification_index.badge_orphan', ['count' => $camp->orphanCount]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($camp->missingCount > 0): ?>
                                            <span class="badge badge-warning" title="<?= _e('irm.certification_index.badge_missing_title') ?>"><?= _e('irm.certification_index.badge_missing', ['count' => $camp->missingCount]) ?></span>
                                        <?php endif; ?>
                                        <?php if ($camp->conformCount > 0): ?>
                                            <span class="badge badge-success" title="<?= _e('irm.certification_index.badge_conform_title') ?>"><?= _e('irm.certification_index.badge_conform', ['count' => $camp->conformCount]) ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($camp->campaignType === \App\Enums\IrmCampaignType::COMBINED): ?>
                                    <span class="text-muted irm-subtext"><?= _e('irm.certification_index.focus_combined_phase1') ?></span>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext"><?= _e('irm.certification_index.focus_soll_soll') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="irm-badge-group">
                                    <span class="badge badge-success"><?= _e('irm.certification_index.progress_confirmed', ['count' => $camp->confirmedItems]) ?></span>
                                    <span class="badge badge-danger"><?= _e('irm.certification_index.progress_revoked', ['count' => $camp->revokedItems]) ?></span>
                                    <span class="badge badge-warning"><?= _e('irm.certification_index.progress_pending', ['count' => $camp->pendingItems]) ?></span>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($camp->status->badgeClass()) ?>">
                                    <?= e($camp->status->label()) ?>
                                </span>
                                <?php if ($camp->completedAt !== null): ?>
                                    <div class="text-muted irm-subtext-xs"><?= _e('irm.certification_index.completed_at_label', ['date' => format_date($camp->completedAt)]) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="<?= safe_href('/irm/certification/' . (int) $camp->id) ?>" class="btn btn-xs btn-outline"><?= _e('irm.certification_index.btn_open_review') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($campaigns); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
<?php endif; ?>

<?php if ($canEditGlobalSettings): ?>
<div id="modal-irm-schedule-settings" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('irm.schedules.modal_settings_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-irm-schedule-settings" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="POST" action="/irm/certification/schedules/settings" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="global_deadline_days"><?= _e('irm.schedules.field_global_deadline_days') ?></label>
                    <input type="number" id="global_deadline_days" name="default_deadline_days" class="form-control" min="1" max="365" required value="<?= (int) $scheduleSettings->defaultDeadlineDays ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="global_reminder_days"><?= _e('irm.schedules.field_global_reminder_days') ?></label>
                    <input type="number" id="global_reminder_days" name="soll_ist_reminder_days" class="form-control" min="0" max="90" required value="<?= (int) $scheduleSettings->sollIstReminderDays ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="global_freshness_days"><?= _e('irm.schedules.field_global_freshness_days') ?></label>
                    <input type="number" id="global_freshness_days" name="snapshot_freshness_days" class="form-control" min="1" max="90" required value="<?= (int) $scheduleSettings->snapshotFreshnessDays ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="global_warning_days"><?= _e('irm.schedules.field_global_warning_days') ?></label>
                    <input type="number" id="global_warning_days" name="deadline_warning_days" class="form-control" min="1" max="60" required value="<?= (int) $scheduleSettings->deadlineWarningDays ?>">
                </div>
            </div>

            <div class="form-group mb-none">
                <label class="irm-checkbox-label">
                    <input type="checkbox" id="global_allow_bo_self_grant" name="allow_business_owner_self_grant" value="1"<?= $scheduleSettings->allowBusinessOwnerSelfGrant ? ' checked' : '' ?>>
                    <span><?= _e('irm.self_grant.setting_allow_label') ?></span>
                </label>
                <small class="form-hint"><?= _e('irm.self_grant.setting_allow_hint') ?></small>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-irm-schedule-settings"><?= _e('cmdb.common.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('irm.schedules.btn_save_settings') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
