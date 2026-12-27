<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\AppProcurementRequest> $requests
 * @var string $selectedStatus
 * @var string $searchQuery
 * @var string $activeTab
 * @var int $pendingCount
 * @var list<\App\Enums\ProcurementStatus> $statuses
 * @var bool $canViewAll
 * @var bool $canManageBlueprints
 */
?>

<!-- 1. Einheitliche Seiten-Aktionsleiste mit Schnellansichts-Tabs links & Aktionen rechts -->
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <nav class="proc-tabs" aria-label="<?= _e('procurement.index.tabs_aria') ?>">
            <a href="/app-procurement?tab=all<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
               class="proc-tab-link <?= ($activeTab === 'all' || $activeTab === '') ? 'is-active' : '' ?>">
                <?= _e('procurement.index.tab_all') ?>
            </a>

            <a href="/app-procurement?tab=pending<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
               class="proc-tab-link <?= $activeTab === 'pending' ? 'is-active' : '' ?>">
                <?= svg_icon('zap') ?> <?= _e('procurement.index.tab_pending') ?>
                <?php if (!empty($pendingCount)): ?>
                    <span class="badge badge-warning"><?= e((string) $pendingCount) ?></span>
                <?php endif; ?>
            </a>

            <a href="/app-procurement?tab=mine<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
               class="proc-tab-link <?= $activeTab === 'mine' ? 'is-active' : '' ?>">
                <?= _e('procurement.index.tab_mine') ?>
            </a>
        </nav>
    </div>

    <div class="page-toolbar-right action-group">
        <?php if (\App\Core\Session::hasPermission('procurement.reporting') || \App\Core\Session::hasPermission('procurement.manage') || \App\Core\Session::hasPermission('system.settings')): ?>
            <a href="/app-procurement/reporting" class="btn btn-outline btn-sm" title="<?= _e('procurement.index.btn_reporting_title') ?>">
                <?= svg_icon('pie-chart') ?> <?= _e('procurement.index.btn_reporting') ?>
            </a>
        <?php endif; ?>
        <?php if ($canManageBlueprints && !is_revisor()): ?>
            <a href="/admin/app-procurement/blueprints" class="btn btn-outline btn-sm" title="<?= _e('procurement.index.btn_blueprints_title') ?>" aria-label="<?= _e('procurement.index.btn_blueprints_title') ?>">
                <?= svg_icon('sliders') ?> <?= _e('procurement.index.btn_blueprints') ?>
            </a>
        <?php endif; ?>
        <?php if (!is_revisor() && \App\Core\Session::hasPermission('procurement.create')): ?>
            <a href="/app-procurement/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('procurement.index.btn_new') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 2. Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/app-procurement" class="filter-bar">
        <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>

        <div class="form-group filter-field-search">
            <label for="f_q"><?= _e('procurement.index.filter_search_label') ?></label>
            <input type="text" id="f_q" name="q" class="form-control form-control-sm"
                   placeholder="<?= _e('procurement.index.filter_search_placeholder') ?>"
                   value="<?= e($searchQuery) ?>">
        </div>

        <div class="form-group filter-field">
            <label for="f_status"><?= _e('procurement.index.filter_status_label') ?></label>
            <select id="f_status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('procurement.common.all_statuses') ?></option>
                <?php foreach ($statuses as $st): ?>
                    <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>>
                        <?= e($st->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm">
                <?= svg_icon('search') ?> <?= _e('procurement.common.filter') ?>
            </button>
            <?php if ($selectedStatus !== '' || $searchQuery !== '' || ($activeTab !== 'all' && $activeTab !== '')): ?>
                <a href="/app-procurement" class="btn btn-outline btn-sm"><?= _e('procurement.common.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Verfahrenstabelle -->
<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('procurement.index.col_request_number') ?></th>
                    <th><?= _e('procurement.index.col_application') ?></th>
                    <th><?= _e('procurement.index.col_requester') ?></th>
                    <th><?= _e('procurement.index.col_sla') ?></th>
                    <th><?= _e('procurement.index.col_status') ?></th>
                    <th class="text-right"><?= _e('procurement.index.col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($requests === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted">
                            <?= _e('procurement.index.empty') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($requests as $req): ?>
                        <tr>
                            <td>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>">
                                    <code><?= e($req->requestNumber) ?></code>
                                </a>
                            </td>
                            <td>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>" class="ticket-title-link">
                                    <strong><?= e($req->applicationName) ?></strong>
                                    <?php if ($req->targetVersion): ?>
                                        <span class="text-muted text-sm">(<?= e($req->targetVersion) ?>)</span>
                                    <?php endif; ?>
                                </a>
                            </td>
                            <td>
                                <?= e($req->requesterName ?? __('procurement.common.user_fallback', ['id' => $req->requesterUserId])) ?>
                                <?php if ($req->serviceCenterName): ?>
                                    <div class="text-muted text-sm"><?= e($req->serviceCenterName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($req->status === \App\Enums\ProcurementStatus::DRAFT): ?>
                                    <span class="badge badge-neutral"><?= _e('procurement.index.sla_none') ?></span>
                                    <div class="text-muted text-sm"><?= _e('procurement.index.sla_draft') ?></div>
                                <?php elseif ($req->isSlaPaused() || $req->status === \App\Enums\ProcurementStatus::CLARIFICATION_NEEDED): ?>
                                    <span class="badge badge-warning"><?= _e('procurement.index.sla_paused') ?></span>
                                    <div class="text-muted text-sm"><?= _e('procurement.index.sla_clarification_open') ?></div>
                                <?php elseif ($req->status === \App\Enums\ProcurementStatus::COMPLETED): ?>
                                    <?php
                                    $isBreached = $req->getSlaStatus() === \App\Enums\ProcurementSlaStatus::BREACHED;
                                    $netDays = (int) ceil($req->calculateNetBusinessMinutes() / 1440);
                                    $pct = (int) round($req->getSlaConsumedPercentage());
                                    ?>
                                    <span class="badge <?= $isBreached ? 'badge-danger' : 'badge-success' ?>">
                                        <?= $isBreached ? _e('procurement.index.sla_breached') : _e('procurement.index.sla_met') ?>
                                    </span>
                                    <div class="text-muted text-sm"><?= _e('procurement.index.sla_consumed_days', ['pct' => $pct, 'days' => $netDays]) ?></div>
                                <?php elseif ($req->status === \App\Enums\ProcurementStatus::REJECTED || $req->status === \App\Enums\ProcurementStatus::CANCELLED): ?>
                                    <span class="badge badge-neutral"><?= _e('procurement.index.sla_ended') ?></span>
                                <?php else: ?>
                                    <?php
                                    $slaStat = $req->getSlaStatus();
                                    $netDays = (int) ceil($req->calculateNetBusinessMinutes() / 1440);
                                    $targetDays = (int) ceil($req->getSlaTargetMinutes() / 1440);
                                    $pct = min(100, max(0, (int) round($req->getSlaConsumedPercentage())));
                                    $barMod = $slaStat === \App\Enums\ProcurementSlaStatus::BREACHED
                                        ? 'proc-progress-fill-danger'
                                        : ($slaStat === \App\Enums\ProcurementSlaStatus::WARNING ? 'proc-progress-fill-warning' : 'proc-progress-fill-success');
                                    ?>
                                    <span class="badge <?= e($slaStat->badgeClass()) ?>">
                                        <?= e($slaStat->label()) ?>
                                    </span>
                                    <div class="proc-progress-track mt-xs" aria-hidden="true">
                                        <div class="proc-progress-fill <?= e($barMod) ?>" style="width: <?= e((string) $pct) ?>%;"></div>
                                    </div>
                                    <?php if ($slaStat === \App\Enums\ProcurementSlaStatus::BREACHED): ?>
                                        <div class="text-sm text-danger"><?= _e('procurement.index.sla_overdue_days', ['days' => max(1, $netDays - $targetDays)]) ?></div>
                                    <?php else: ?>
                                        <div class="text-muted text-sm"><?= _e('procurement.index.sla_day_progress', ['current' => max(1, $netDays), 'target' => $targetDays]) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($req->status->badgeClass()) ?>">
                                    <?= e($req->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right" style="white-space: nowrap;">
                                <?php
                                $canEditDraftRow = !is_revisor()
                                    && $req->status === \App\Enums\ProcurementStatus::DRAFT
                                    && \App\Core\Session::hasPermission('procurement.create')
                                    && ($req->requesterUserId === (int) \App\Core\Session::get('user_id', 0) || \App\Core\Session::hasPermission('procurement.manage'));
                                ?>
                                <?php if ($canEditDraftRow): ?>
                                    <a href="/app-procurement/<?= e((string) $req->id) ?>/edit" class="btn btn-outline btn-sm" title="<?= _e('procurement.index.btn_edit_title') ?>">
                                        <?= svg_icon('edit') ?> <?= _e('procurement.common.edit') ?>
                                    </a>
                                <?php endif; ?>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>" class="btn btn-outline btn-sm">
                                    <?= _e('procurement.common.open') ?>
                                </a>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>/pdf" class="btn btn-outline btn-sm" title="<?= _e('procurement.index.btn_pdf_title') ?>">
                                    <?= svg_icon('file-text') ?> <?= _e('procurement.index.btn_pdf') ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($requests); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
