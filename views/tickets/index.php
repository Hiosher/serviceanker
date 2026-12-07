<?php
/**
 * @var list<\App\Models\Ticket> $tickets
 * @var array{total: int, open_incidents: int, open_requests: int, pending: int} $stats
 * @var \App\DTOs\TicketFilterDto $filter
 * @var bool $canViewAll
 * @var list<\App\Models\ServiceCenter> $userCenters
 * @var int|null $selectedCenterId
 */
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;

$userCenters = $userCenters ?? [];
$selectedCenterId = $selectedCenterId ?? null;

$hasActiveFilters = !empty($filter->searchQuery)
    || !empty($filter->type)
    || !empty($filter->status)
    || !empty($filter->priority)
    || !empty($selectedCenterId)
    || (!empty($filter->sortBy) && $filter->sortBy !== 'updated_at');

$activeFiltersCount = 0;
if (!empty($filter->searchQuery)) $activeFiltersCount++;
if (!empty($filter->type)) $activeFiltersCount++;
if (!empty($filter->status)) $activeFiltersCount++;
if (!empty($filter->priority)) $activeFiltersCount++;
if (!empty($selectedCenterId)) $activeFiltersCount++;
if (!empty($filter->sortBy) && $filter->sortBy !== 'updated_at') $activeFiltersCount++;

$baseCenterParams = !empty($selectedCenterId) ? ['center_id' => $selectedCenterId] : [];
$drillAllUrl = '/tickets?' . http_build_query(array_merge(['reset' => 1], $baseCenterParams));
$drillIncidentsUrl = '/tickets?' . http_build_query(array_merge($baseCenterParams, ['type' => TicketType::INCIDENT->value]));
$drillRequestsUrl = '/tickets?' . http_build_query(array_merge($baseCenterParams, ['type' => TicketType::SERVICE_REQUEST->value]));
$drillPendingUrl = '/tickets?' . http_build_query(array_merge($baseCenterParams, ['activity' => 'waiting_on_others']));
?>

<!-- 1. Einheitliche Seiten-Aktionsleiste -->
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('tickets.index.count_badge', ['count' => $stats['total']]) ?></span>
    </div>
    <?php if (\App\Core\Session::hasPermission('ticket.create')): ?>
        <div class="page-toolbar-right action-group">
            <a href="/tickets/create-request" class="btn btn-outline btn-sm"><?= _e('tickets.index.btn_create_request') ?></a>
            <a href="/tickets/create-incident" class="btn btn-primary btn-sm"><?= svg_icon('plus') ?> <?= _e('tickets.index.btn_create_incident') ?></a>
        </div>
    <?php endif; ?>
</div>

<!-- 2. Einzeilige Kennzahlen-Leiste mit direktem 1-Klick-Drilldown -->
<div class="card stat-bar mb-md">
    <a href="<?= e($drillAllUrl) ?>" class="stat-bar-item <?= (empty($filter->type) && empty($filter->activityFilter) && empty($filter->status)) ? 'active' : '' ?>" title="<?= _e('tickets.index.stat_total_title') ?>">
        <span class="stat-bar-label"><?= _e('tickets.index.stat_total_label') ?></span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value"><?= e($stats['total']) ?></span>
            <span class="stat-bar-meta"><?= $canViewAll ? _e('tickets.index.stat_total_meta_all') : _e('tickets.index.stat_total_meta_mine') ?></span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillIncidentsUrl) ?>" class="stat-bar-item <?= ($filter->type === TicketType::INCIDENT) ? 'active' : '' ?>" title="<?= _e('tickets.index.stat_incidents_title') ?>">
        <span class="stat-bar-label"><?= _e('tickets.index.stat_incidents_label') ?></span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-danger"><?= e($stats['open_incidents']) ?></span>
            <span class="stat-bar-meta"><?= _e('tickets.index.stat_incidents_meta') ?></span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillRequestsUrl) ?>" class="stat-bar-item <?= ($filter->type === TicketType::SERVICE_REQUEST) ? 'active' : '' ?>" title="<?= _e('tickets.index.stat_requests_title') ?>">
        <span class="stat-bar-label"><?= _e('tickets.index.stat_requests_label') ?></span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-primary"><?= e($stats['open_requests']) ?></span>
            <span class="stat-bar-meta"><?= _e('tickets.index.stat_requests_meta') ?></span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillPendingUrl) ?>" class="stat-bar-item <?= ($filter->activityFilter === 'waiting_on_others') ? 'active' : '' ?>" title="<?= _e('tickets.index.stat_pending_title') ?>">
        <span class="stat-bar-label"><?= _e('tickets.index.stat_pending_label') ?></span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-warning"><?= e($stats['pending']) ?></span>
            <span class="stat-bar-meta"><?= _e('tickets.index.stat_pending_meta') ?></span>
        </div>
    </a>
</div>

<!-- 3. Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-md">
    <form method="get" action="/tickets" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="filter-q"><?= _e('tickets.index.filter_search_label') ?></label>
            <input type="text" id="filter-q" name="q" class="form-control form-control-sm"
                   value="<?= e($filter->searchQuery ?? '') ?>"
                   placeholder="<?= _e('tickets.index.filter_search_placeholder') ?>">
        </div>

        <?php if (!empty($userCenters) && count($userCenters) > 1): ?>
            <div class="form-group filter-field">
                <label for="filter-center"><?= _e('tickets.index.filter_center_label') ?></label>
                <select id="filter-center" name="center_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('tickets.index.filter_center_all') ?></option>
                    <?php foreach ($userCenters as $uc): ?>
                        <option value="<?= e($uc->id) ?>" <?= ($selectedCenterId === $uc->id) ? 'selected' : '' ?>>
                            <?= e($uc->name) ?> (<?= e($uc->codePrefix) ?>)<?= $uc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="form-group filter-field">
            <label for="filter-type"><?= _e('tickets.index.filter_type_label') ?></label>
            <select id="filter-type" name="type" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('tickets.index.filter_type_all') ?></option>
                <?php foreach ([TicketType::INCIDENT, TicketType::SERVICE_REQUEST] as $t): ?>
                    <option value="<?= e($t->value) ?>" <?= $filter->type === $t ? 'selected' : '' ?>>
                        <?= e($t->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-status"><?= _e('tickets.index.filter_status_label') ?></label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('tickets.index.filter_status_all') ?></option>
                <?php foreach (TicketStatus::cases() as $s): ?>
                    <option value="<?= e($s->value) ?>" <?= $filter->status === $s ? 'selected' : '' ?>>
                        <?= e($s->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-priority"><?= _e('tickets.index.filter_priority_label') ?></label>
            <select id="filter-priority" name="priority" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('tickets.index.filter_priority_all') ?></option>
                <?php foreach (Priority::cases() as $p): ?>
                    <option value="<?= e($p->value) ?>" <?= $filter->priority === $p ? 'selected' : '' ?>>
                        <?= e($p->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-sort"><?= _e('tickets.index.filter_sort_label') ?></label>
            <select id="filter-sort" name="sort_by" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="updated_at" <?= ($filter->sortBy ?? 'updated_at') === 'updated_at' ? 'selected' : '' ?>><?= _e('tickets.index.sort_updated_at') ?></option>
                <option value="created_at" <?= ($filter->sortBy ?? '') === 'created_at' ? 'selected' : '' ?>><?= _e('tickets.index.sort_created_at') ?></option>
                <option value="priority" <?= ($filter->sortBy ?? '') === 'priority' ? 'selected' : '' ?>><?= _e('tickets.index.sort_priority') ?></option>
                <option value="due_date" <?= ($filter->sortBy ?? '') === 'due_date' ? 'selected' : '' ?>><?= _e('tickets.index.sort_due_date') ?></option>
                <option value="number" <?= ($filter->sortBy ?? '') === 'number' ? 'selected' : '' ?>><?= _e('tickets.index.sort_number') ?></option>
            </select>
        </div>

        <?php if (!empty($filter->activityFilter)): ?>
            <input type="hidden" name="activity" value="<?= e($filter->activityFilter) ?>">
        <?php endif; ?>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('tickets.index.btn_filter') ?></button>
            <?php if ($hasActiveFilters): ?>
                <a href="/tickets?reset=1" class="btn btn-outline btn-sm"><?= _e('tickets.index.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php
$currentParams = [];
if (!empty($selectedCenterId)) $currentParams['center_id'] = $selectedCenterId;
if (!empty($filter->type)) $currentParams['type'] = $filter->type->value;
if (!empty($filter->status)) $currentParams['status'] = $filter->status->value;
if (!empty($filter->priority)) $currentParams['priority'] = $filter->priority->value;
if (!empty($filter->searchQuery)) $currentParams['q'] = $filter->searchQuery;
if (!empty($filter->sortBy)) $currentParams['sort_by'] = $filter->sortBy;
if (!empty($filter->sortOrder)) $currentParams['sort_order'] = $filter->sortOrder;

$currentParamsWithoutActivity = $currentParams;
if (!empty($filter->activityFilter)) $currentParams['activity'] = $filter->activityFilter;

$searchBaseParams = $currentParams;
unset($searchBaseParams['q']);

// Helper für klickbare Tabellen-Sortierung
$buildSortUrl = function(string $column) use ($currentParams, $filter): string {
    $params = $currentParams;
    $currentSort = $filter->sortBy ?? 'updated_at';
    $currentOrder = strtolower($filter->sortOrder ?? 'desc');

    if ($currentSort === $column) {
        $params['sort_order'] = ($currentOrder === 'asc') ? 'desc' : 'asc';
    } else {
        $params['sort_order'] = in_array($column, ['updated_at', 'created_at', 'due_date'], true) ? 'desc' : 'asc';
    }
    $params['sort_by'] = $column;
    return '/tickets?' . http_build_query($params);
};
?>

<!-- Quick-Filter & Direkte Inline-Schnellsuche -->
<div class="activity-quick-filters mb-md" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:center;justify-content:space-between;">
    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
        <span class="text-muted" style="font-size:0.85rem;font-weight:600;margin-right:0.25rem;"><?= _e('tickets.index.view_label') ?></span>
        <a href="/tickets?<?= http_build_query(array_merge($currentParamsWithoutActivity, ['activity' => ''])) ?>" 
           class="btn btn-sm <?= empty($filter->activityFilter) ? 'btn-primary' : 'btn-outline' ?>"
           title="<?= _e('tickets.index.view_all_title') ?>">
            <?= _e('tickets.index.view_all') ?>
        </a>
        <a href="/tickets?<?= http_build_query(array_merge($currentParamsWithoutActivity, ['activity' => 'needs_attention'])) ?>" 
           class="btn btn-sm <?= $filter->activityFilter === 'needs_attention' ? 'btn-primary' : 'btn-outline' ?>"
           title="<?= _e('tickets.index.view_needs_attention_title') ?>">
            <?= \App\Core\IconHelper::render('zap', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?><?= _e('tickets.index.view_needs_attention') ?>
        </a>
        <a href="/tickets?<?= http_build_query(array_merge($currentParamsWithoutActivity, ['activity' => 'waiting_on_others'])) ?>" 
           class="btn btn-sm <?= $filter->activityFilter === 'waiting_on_others' ? 'btn-primary' : 'btn-outline' ?>"
           title="<?= _e('tickets.index.view_waiting_title') ?>">
            <?= \App\Core\IconHelper::render('hourglass', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?><?= _e('tickets.index.view_waiting') ?>
        </a>
        <a href="/tickets?<?= http_build_query(array_merge($currentParamsWithoutActivity, ['activity' => 'unread'])) ?>" 
           class="btn btn-sm <?= $filter->activityFilter === 'unread' ? 'btn-primary' : 'btn-outline' ?>"
           title="<?= _e('tickets.index.view_unread_title') ?>">
            <?= \App\Core\IconHelper::render('inbox', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?><?= _e('tickets.index.view_unread') ?>
        </a>
    </div>

    <!-- Inline-Schnellsuche direkt über der Tabelle -->
    <form method="get" action="/tickets" class="table-inline-search" style="margin-left:auto;">
        <?php foreach ($searchBaseParams as $key => $val): ?>
            <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $val) ?>">
        <?php endforeach; ?>
        <div class="inline-search-input-wrapper">
            <span class="inline-search-icon">
                <?= \App\Core\IconHelper::render('search', ['style' => 'width:13px;height:13px;color:var(--text-muted);']) ?>
            </span>
            <input type="text" name="q" id="table-quick-search-input" class="inline-search-input"
                   placeholder="<?= _e('tickets.index.quick_search_placeholder') ?>" value="<?= e($filter->searchQuery ?? '') ?>"
                   autocomplete="off" aria-label="<?= _e('tickets.index.quick_search_aria') ?>"
                   list="recent-ticket-searches">
            <datalist id="recent-ticket-searches"></datalist>
            <?php if (!empty($filter->searchQuery)): ?>
                <a href="/tickets?<?= http_build_query(array_merge($searchBaseParams, ['q' => ''])) ?>"
                   class="inline-search-clear" title="<?= _e('tickets.index.quick_search_reset_title') ?>">&times;</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- 3. Haupt-Tabelle mit Click-to-Sort, Zeilen-Navigation & Dringlichkeitsindikator -->
<section class="card">
    <div class="card-header flex-between">
        <div style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
            <span class="badge badge-neutral"><?= _e('tickets.index.count_badge', ['count' => count($tickets)]) ?></span>
            <?php if (!empty($filter->searchQuery)): ?>
                <span class="text-muted" style="font-size:0.85rem;display:inline-flex;align-items:center;gap:0.4rem;">
                    <?= _e('tickets.index.active_search_label') ?> <strong>&ldquo;<?= e($filter->searchQuery) ?>&rdquo;</strong>
                    <a href="/tickets?<?= http_build_query(array_merge($searchBaseParams, ['q' => ''])) ?>"
                       class="inline-search-clear" style="position:static;font-size:1.05rem;" title="<?= _e('tickets.index.quick_search_clear_title') ?>">&times;</a>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover ticket-table-main">
            <thead>
                <tr>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('number')) ?>" class="th-sort-link <?= ($filter->sortBy === 'number') ? 'active' : '' ?>" title="<?= _e('tickets.index.th_number_sort_title') ?>">
                            <?= _e('tickets.index.th_number_center') ?>
                            <span class="sort-indicator"><?= ($filter->sortBy === 'number') ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th><?= _e('tickets.index.th_type') ?></th>
                    <th><?= _e('tickets.index.th_subject_category') ?></th>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('priority')) ?>" class="th-sort-link <?= ($filter->sortBy === 'priority') ? 'active' : '' ?>" title="<?= _e('tickets.index.th_priority_sort_title') ?>">
                            <?= _e('tickets.index.th_priority') ?>
                            <span class="sort-indicator"><?= ($filter->sortBy === 'priority') ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('status')) ?>" class="th-sort-link <?= ($filter->sortBy === 'status') ? 'active' : '' ?>" title="<?= _e('tickets.index.th_status_sort_title') ?>">
                            <?= _e('tickets.index.th_status_activity') ?>
                            <span class="sort-indicator"><?= ($filter->sortBy === 'status') ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('due_date')) ?>" class="th-sort-link <?= ($filter->sortBy === 'due_date') ? 'active' : '' ?>" title="<?= _e('tickets.index.th_due_sort_title') ?>">
                            <?= _e('tickets.index.th_due') ?>
                            <span class="sort-indicator"><?= ($filter->sortBy === 'due_date') ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th><?= _e('tickets.index.th_requester') ?></th>
                    <th><?= _e('tickets.index.th_assignee') ?></th>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('updated_at')) ?>" class="th-sort-link <?= ($filter->sortBy === 'updated_at' || empty($filter->sortBy)) ? 'active' : '' ?>" title="<?= _e('tickets.index.th_updated_sort_title') ?>">
                            <?= _e('tickets.index.th_updated') ?>
                            <span class="sort-indicator"><?= ($filter->sortBy === 'updated_at' || empty($filter->sortBy)) ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th><?= _e('tickets.index.th_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($tickets === []): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted" style="padding:2.5rem 1rem;">
                            <div style="font-size:1.05rem;margin-bottom:0.35rem;"><?= _e('tickets.index.empty_title') ?></div>
                            <div style="font-size:0.85rem;"><?= _e('tickets.index.empty_hint') ?></div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tickets as $ticket): ?>
                        <?php
                        $urgencyClass = '';
                        if ($ticket->slaBreachedAt !== null) {
                            $urgencyClass = 'urgency-breached';
                        } elseif ($ticket->priority === Priority::P1_CRITICAL) {
                            $urgencyClass = 'urgency-critical';
                        } elseif ($ticket->slaWarningSentAt !== null) {
                            $urgencyClass = 'urgency-warning';
                        } elseif ($ticket->isSlaPaused()) {
                            $urgencyClass = 'urgency-paused';
                        }
                        ?>
                        <tr class="ticket-table-row ticket-clickable-row <?= $urgencyClass ?> <?= $ticket->hasUnreadUpdate ? 'ticket-row-unread' : '' ?>"
                            data-href="/tickets/<?= e($ticket->id) ?>"
                            tabindex="0"
                            role="link"
                            aria-label="<?= _e('tickets.index.row_aria', ['number' => $ticket->ticketNumber, 'title' => $ticket->title]) ?>">
                            <td class="text-mono">
                                <div style="display:flex;flex-direction:column;gap:3px;">
                                    <div style="display:flex;align-items:center;gap:6px;">
                                        <?php if ($ticket->hasUnreadUpdate): ?>
                                            <span class="unread-dot" title="<?= _e('tickets.index.unread_dot_title') ?>"></span>
                                        <?php endif; ?>
                                        <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-link">
                                            <strong><?= e($ticket->ticketNumber) ?></strong>
                                        </a>
                                    </div>
                                    <div>
                                        <span class="badge-center" title="<?= _e('tickets.index.center_title', ['name' => $ticket->serviceCenterName ?? __('tickets.common.default_center')]) ?>">
                                            <?= e($ticket->serviceCenterName ?? __('tickets.common.default_center')) ?>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($ticket->type->badgeClass()) ?>">
                                    <?= e($ticket->type->shortLabel()) ?>
                                </span>
                            </td>
                            <td>
                                <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-title-link" style="<?= $ticket->hasUnreadUpdate ? 'font-weight:600;' : '' ?>">
                                    <?= e($ticket->title) ?>
                                </a>
                                <div class="text-muted" style="font-size:0.78rem;">
                                    <?= e($ticket->category) ?>
                                    <?php if ($ticket->catalogItemName !== null): ?>
                                        &bull; <?= _e('tickets.index.catalog_prefix') ?> <strong><?= e($ticket->catalogItemName) ?></strong>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($ticket->priority->badgeClass()) ?>">
                                    <?= e($ticket->priority->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?php $status = $ticket->status; require dirname(__DIR__) . '/partials/status_badge.php'; ?>
                                <?php if ($ticket->hasCustomerResponse()): ?>
                                    <div style="margin-top:4px;">
                                        <span class="badge badge-success" style="font-size:0.70rem;letter-spacing:0.02em;" title="<?= _e('tickets.index.badge_customer_response_title') ?>">
                                            <?= \App\Core\IconHelper::render('check', ['style' => 'width:11px;height:11px;vertical-align:-1px;margin-right:2px;']) ?><?= _e('tickets.index.badge_customer_response') ?>
                                        </span>
                                    </div>
                                <?php elseif ($ticket->isWaitingForResponse()): ?>
                                    <div style="margin-top:4px;">
                                        <span class="badge badge-warning" style="font-size:0.70rem;letter-spacing:0.02em;" title="<?= _e('tickets.index.badge_waiting_response_title') ?>">
                                            <?= \App\Core\IconHelper::render('hourglass', ['style' => 'width:11px;height:11px;vertical-align:-1px;margin-right:2px;']) ?><?= _e('tickets.index.badge_waiting_response') ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-mono" style="font-size:0.78rem;">
                                <?php if ($ticket->isSlaExempt): ?>
                                    <span class="text-muted" title="<?= _e('tickets.index.sla_exempt_title') ?>">–</span>
                                <?php elseif ($ticket->slaBreachedAt !== null): ?>
                                    <span class="badge badge-danger"><?= _e('tickets.index.sla_breached') ?></span>
                                <?php elseif ($ticket->isSlaPaused()): ?>
                                    <span class="badge badge-warning"><?= _e('tickets.index.sla_paused') ?></span>
                                <?php elseif ($ticket->slaWarningSentAt !== null): ?>
                                    <span class="badge badge-warning"><?= _e('tickets.index.sla_warning') ?></span>
                                <?php elseif ($ticket->resolutionDueAt !== null): ?>
                                    <?= e(format_datetime($ticket->resolutionDueAt)) ?>
                                <?php else: ?>
                                    –
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($ticket->requesterName) ?></div>
                                <?php if ($ticket->requesterDepartment !== null): ?>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= e($ticket->requesterDepartment) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ticket->assignedAgentName ?? __('tickets.common.open_unassigned')) ?></td>
                            <td class="text-mono" style="font-size:0.78rem;">
                                <div><?= e(format_datetime($ticket->effectiveLastActivityAt())) ?></div>
                                <?php if ($ticket->lastActivityAuthorName !== null): ?>
                                    <div class="text-muted" style="font-size:0.72rem;">
                                        <?= $ticket->lastActivityIsRequester ? _e('tickets.index.author_requester') : _e('tickets.index.author_support') ?>: <?= e($ticket->lastActivityAuthorName) ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-muted" style="font-size:0.72rem;">
                                        <?= _e('tickets.index.created_prefix', ['date' => format_date($ticket->createdAt)]) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/tickets/<?= e($ticket->id) ?>" class="btn btn-outline btn-sm"><?= _e('tickets.index.btn_open') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

