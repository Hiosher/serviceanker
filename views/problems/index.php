<?php
declare(strict_types=1);

$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$hasActiveFilters = ($statusFilter !== 'open' && $statusFilter !== '') || $prioFilter !== '' || $scFilter > 0 || $searchQuery !== '';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('problems.index.count_badge', ['count' => $totalCount]) ?></span>
    </div>
    <?php if (\App\Core\Session::hasPermission('problem.create') && $roleSlug !== 'revisor'): ?>
        <div class="page-toolbar-right action-group">
            <a href="/problems/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('problems.index.btn_create') ?>
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- KPI Status-Karten -->
<div class="grid-stats mb-lg">
    <a href="/problems?status=open" class="card card-kpi kpi-card-link kpi-accent-primary">
        <div class="stat-label"><?= _e('problems.index.kpi_open_label') ?></div>
        <div class="kpi-stat-value"><?= e($statusCounts['open_total']) ?></div>
        <div class="stat-meta"><?= _e('problems.index.kpi_open_meta') ?></div>
    </a>
    <a href="/problems?status=workaround_found" class="card card-kpi kpi-card-link kpi-accent-warning">
        <div class="stat-label"><?= _e('problems.index.kpi_workaround_label') ?></div>
        <div class="kpi-stat-value text-warning"><?= e($statusCounts['workaround_found']) ?></div>
        <div class="stat-meta"><?= _e('problems.index.kpi_workaround_meta') ?></div>
    </a>
    <a href="/problems?status=known_error" class="card card-kpi kpi-card-link kpi-accent-primary">
        <div class="stat-label"><?= _e('problems.index.kpi_known_error_label') ?></div>
        <div class="kpi-stat-value text-primary"><?= e($statusCounts['known_error']) ?></div>
        <div class="stat-meta"><?= _e('problems.index.kpi_known_error_meta') ?></div>
    </a>
    <a href="/problems?status=resolved" class="card card-kpi kpi-card-link kpi-accent-success">
        <div class="stat-label"><?= _e('problems.index.kpi_resolved_label') ?></div>
        <div class="kpi-stat-value text-success"><?= e($statusCounts['resolved'] + $statusCounts['closed']) ?></div>
        <div class="stat-meta"><?= _e('problems.index.kpi_resolved_meta') ?></div>
    </a>
</div>

<!-- Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/problems" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="filter-search"><?= _e('problems.index.filter_search_label') ?></label>
            <input type="text" id="filter-search" name="q" class="form-control form-control-sm" placeholder="<?= _e('problems.index.filter_search_placeholder') ?>" value="<?= e($searchQuery) ?>">
        </div>

        <div class="form-group filter-field">
            <label for="filter-status"><?= _e('problems.index.filter_status_label') ?></label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="open" <?= $statusFilter === 'open' ? 'selected' : '' ?>><?= _e('problems.index.filter_status_open') ?></option>
                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>><?= _e('problems.index.filter_status_all') ?></option>
                <?php foreach (\App\Enums\ProblemStatus::cases() as $st): ?>
                    <option value="<?= e($st->value) ?>" <?= $statusFilter === $st->value ? 'selected' : '' ?>>
                        <?= e($st->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-priority"><?= _e('problems.index.filter_priority_label') ?></label>
            <select id="filter-priority" name="priority" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('problems.index.filter_priority_all') ?></option>
                <?php foreach ($priorities as $prio): ?>
                    <option value="<?= e($prio->value) ?>" <?= $prioFilter === $prio->value ? 'selected' : '' ?>>
                        <?= e($prio->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-sc"><?= _e('problems.index.filter_center_label') ?></label>
            <select id="filter-sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="0"><?= _e('problems.index.filter_center_all') ?></option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= e($sc->id) ?>" <?= $scFilter === $sc->id ? 'selected' : '' ?>>
                        <?= e($sc->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('problems.index.btn_filter') ?></button>
            <?php if ($hasActiveFilters): ?>
                <a href="/problems" class="btn btn-outline btn-sm"><?= _e('problems.index.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Tabellenübersicht -->
<div class="card">
    <div class="card-header flex-between">
        <h2 style="font-size:0.95rem;margin:0;">
            <?= _e('problems.index.table_heading', ['count' => $totalCount]) ?>
        </h2>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($problems)): ?>
            <div style="padding:2.5rem;text-align:center;" class="text-muted">
                <?= svg_icon('alert-octagon', ['style' => 'width:36px;height:36px;margin-bottom:0.5rem;']) ?>
                <p style="margin:0;"><?= _e('problems.index.empty') ?></p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover" style="width:100%;">
                    <thead>
                        <tr>
                            <th style="width:130px;"><?= _e('problems.index.th_number') ?></th>
                            <th><?= _e('problems.index.th_title') ?></th>
                            <th><?= _e('problems.index.th_service_center') ?></th>
                            <th style="width:110px;"><?= _e('problems.index.th_priority') ?></th>
                            <th style="width:140px;"><?= _e('problems.index.th_status') ?></th>
                            <th style="width:90px;text-align:center;"><?= _e('problems.index.th_incidents') ?></th>
                            <th style="width:90px;text-align:center;"><?= _e('problems.index.th_assets') ?></th>
                            <th><?= _e('problems.index.th_assigned') ?></th>
                            <th style="width:130px;"><?= _e('problems.index.th_created') ?></th>
                            <th style="width:80px;text-align:right;"><?= _e('problems.index.th_action') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($problems as $p): ?>
                            <tr>
                                <td>
                                    <a href="/problems/<?= e($p->id) ?>" class="text-mono" style="font-weight:600;text-decoration:none;">
                                        <?= e($p->problemNumber) ?>
                                    </a>
                                </td>
                                <td>
                                    <a href="/problems/<?= e($p->id) ?>" style="text-decoration:none;color:inherit;font-weight:500;">
                                        <?= e($p->title) ?>
                                    </a>
                                    <?php if (!empty($p->workaround)): ?>
                                        <span title="<?= _e('problems.index.title_workaround_documented') ?>"><?= svg_icon('tool', ['class' => 'icon', 'style' => 'color:var(--warning);margin-left:0.3rem;vertical-align:-2px;']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($p->kedbArticleId !== null): ?>
                                        <span title="<?= _e('problems.index.title_kedb_linked') ?>"><?= svg_icon('book-open', ['class' => 'icon', 'style' => 'color:var(--primary);margin-left:0.3rem;vertical-align:-2px;']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($p->changeTicketId !== null): ?>
                                        <span title="<?= _e('problems.index.title_change_linked') ?>"><?= svg_icon('git-pull-request', ['class' => 'icon', 'style' => 'color:var(--primary);margin-left:0.3rem;vertical-align:-2px;']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:0.85rem;">
                                    <?= e($p->serviceCenterName ?? '–') ?>
                                </td>
                                <td>
                                    <span class="badge <?= e($p->priority->badgeClass()) ?>">
                                        <?= e($p->priority->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= e($p->status->badgeClass()) ?>">
                                        <?= e($p->status->label()) ?>
                                    </span>
                                </td>
                                <td style="text-align:center;">
                                    <?php if ($p->linkedIncidentsCount > 0): ?>
                                        <span class="badge badge-info" title="<?= _e('problems.index.title_linked_incidents', ['count' => $p->linkedIncidentsCount]) ?>"><?= e($p->linkedIncidentsCount) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center;">
                                    <?php if ($p->linkedAssetsCount > 0): ?>
                                        <span class="badge badge-neutral" title="<?= _e('problems.index.title_linked_assets', ['count' => $p->linkedAssetsCount]) ?>"><?= e($p->linkedAssetsCount) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:0.85rem;">
                                    <?= e($p->assignedUserName ?? __('problems.common.unassigned')) ?>
                                </td>
                                <td class="text-muted" style="font-size:0.8rem;">
                                    <?= e(format_datetime($p->createdAt)) ?>
                                </td>
                                <td style="text-align:right;">
                                    <a href="/problems/<?= e($p->id) ?>" class="btn btn-outline btn-xs" title="<?= _e('problems.index.btn_view_title') ?>">
                                        <?= svg_icon('eye') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="card-footer flex-between" style="padding:0.75rem 1rem;">
                    <span class="text-muted" style="font-size:0.82rem;"><?= _e('problems.common.pagination_page', ['current' => $currentPage, 'total' => $totalPages]) ?></span>
                    <div style="display:flex;gap:0.3rem;">
                        <?php if ($currentPage > 1): ?>
                            <a href="/problems?page=<?= e($currentPage - 1) ?>&status=<?= e($statusFilter) ?>&service_center_id=<?= e($scFilter) ?>&priority=<?= e($prioFilter) ?>&q=<?= urlencode((string) $searchQuery) ?>" class="btn btn-outline btn-xs">&laquo; <?= _e('problems.common.pagination_prev') ?></a>
                        <?php endif; ?>
                        <?php if ($currentPage < $totalPages): ?>
                            <a href="/problems?page=<?= e($currentPage + 1) ?>&status=<?= e($statusFilter) ?>&service_center_id=<?= e($scFilter) ?>&priority=<?= e($prioFilter) ?>&q=<?= urlencode((string) $searchQuery) ?>" class="btn btn-outline btn-xs"><?= _e('problems.common.pagination_next') ?> &raquo;</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
