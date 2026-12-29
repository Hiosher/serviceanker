<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\Ticket> $tickets
 * @var array{total: int, open_incidents: int, open_requests: int, pending: int} $stats
 * @var \App\DTOs\TicketFilterDto $filter
 * @var bool $canViewAll
 * @var int $currentUserId
 * @var list<\App\Models\ServiceCenter> $userCenters
 * @var int|null $selectedCenterId
 * @var list<\App\Models\User> $assignableStaff
 * @var string $selectedAssigneeFilter
 * @var array<string, array{key: string, label_key: string, required: bool, default_visible: bool}> $columnDefinitions
 * @var \App\DTOs\TablePreferencesDto|null $tablePreferences
 */
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;

$userCenters            = $userCenters ?? [];
$selectedCenterId       = $selectedCenterId ?? null;
$assignableStaff        = $assignableStaff ?? [];
$selectedAssigneeFilter = $selectedAssigneeFilter ?? '';
$currentUserId          = $currentUserId ?? 0;
$hasMultipleCenters     = count($userCenters) > 1;
$totalFilteredCount     = (int) ($totalFilteredCount ?? count($tickets));
$currentPage            = max(1, (int) ($currentPage ?? 1));
$perPage                = (int) ($perPage ?? 50);
$totalPages             = max(1, (int) ($totalPages ?? 1));
$canBulkEdit            = !empty($canBulkEdit) && !is_revisor();
$isFollowUpEnabled      = !empty($isFollowUpEnabled);
$followUpScope          = (string) ($followUpScope ?? 'mine');
$hideScheduledFollowUps = !empty($hideScheduledFollowUps);
$followUpCountsMine     = is_array($followUpCountsMine ?? null) ? $followUpCountsMine : ['due' => 0, 'scheduled' => 0, 'total' => 0];
$followUpCountsCenter   = is_array($followUpCountsCenter ?? null) ? $followUpCountsCenter : ['due' => 0, 'scheduled' => 0, 'total' => 0];
$activeFollowUpsByTicketId = is_array($activeFollowUpsByTicketId ?? null) ? $activeFollowUpsByTicketId : [];
$followUpPresets        = is_array($followUpPresets ?? null) ? $followUpPresets : [];
$followUpConfig         = ($followUpConfig ?? null) instanceof \App\DTOs\TicketFollowUpConfigDto
    ? $followUpConfig
    : new \App\DTOs\TicketFollowUpConfigDto(true, '09:00', true, true, false);
$involvementCounts      = $involvementCounts ?? [
    'collaborations'      => 0,
    'open_collaborations' => 0,
    'pending_approvals'   => 0,
    'co_requested'        => 0,
];
$involvementTicketIds   = $involvementTicketIds ?? [
    'collaborations'      => [],
    'open_collaborations' => [],
    'pending_approvals'   => [],
    'co_requested'        => [],
];
$collabTicketSet          = array_flip($involvementTicketIds['collaborations'] ?? []);
$openCollabTicketSet      = array_flip($involvementTicketIds['open_collaborations'] ?? []);
$pendingApprovalTicketSet = array_flip($involvementTicketIds['pending_approvals'] ?? []);
$coRequestedTicketSet     = array_flip($involvementTicketIds['co_requested'] ?? []);

$selectedCenterObj = null;
foreach ($userCenters as $uc) {
    if ($selectedCenterId !== null && $uc->id === $selectedCenterId) {
        $selectedCenterObj = $uc;
        break;
    }
}

$statusFilterValue = '';
if ($filter->status !== null) {
    $statusFilterValue = $filter->status->value;
} elseif ($filter->statusGroup !== null) {
    $statusFilterValue = $filter->statusGroup;
}

// Aktuelle Query-Parameter als gemeinsame Basis für Suche, Sortierung, Filter-Popovers und Chips
$currentParams = [];
if ($selectedCenterId !== null) {
    $currentParams['center_id'] = $selectedCenterId;
}
if ($filter->type !== null) {
    $currentParams['type'] = $filter->type->value;
}
if ($statusFilterValue !== '') {
    $currentParams['status'] = $statusFilterValue;
}
if ($filter->priority !== null) {
    $currentParams['priority'] = $filter->priority->value;
}
if ($selectedAssigneeFilter !== '') {
    $currentParams['assignee'] = $selectedAssigneeFilter;
}
if (!empty($filter->searchQuery)) {
    $currentParams['q'] = $filter->searchQuery;
}
if (!empty($filter->sortBy) && $filter->sortBy !== 'updated_at') {
    $currentParams['sort_by'] = $filter->sortBy;
}
if (!empty($filter->sortOrder) && strtolower($filter->sortOrder) !== 'desc') {
    $currentParams['sort_order'] = $filter->sortOrder;
} elseif (!empty($filter->sortBy) && $filter->sortBy !== 'updated_at') {
    $currentParams['sort_order'] = $filter->sortOrder;
}
if (!empty($filter->activityFilter)) {
    $currentParams['activity'] = $filter->activityFilter;
}
if (!empty($filter->involvementFilter)) {
    $currentParams['involvement'] = $filter->involvementFilter;
}
if ($filter->activityFilter === 'follow_ups' && $followUpScope === 'center') {
    $currentParams['follow_up_scope'] = 'center';
}
if ($hideScheduledFollowUps) {
    $currentParams['hide_scheduled'] = '1';
}
if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto) {
    if ($pagination->shouldPersistPerPageInForm()) {
        $currentParams['per_page'] = $pagination->perPage;
    }
} elseif ($perPage !== 50) {
    $currentParams['per_page'] = $perPage;
}

/**
 * Erzeugt eine Ziel-URL unter Beibehaltung aller übrigen Filter.
 * Leere Werte für 'q' oder 'activity' bleiben explizit in der Query, damit die Session-Persistenz geleert wird.
 *
 * @param array<string, mixed> $overrides
 */
$buildFilterUrl = static function (array $overrides) use ($currentParams): string {
    $params = $currentParams;
    if (!array_key_exists('page', $overrides)) {
        unset($params['page']);
    }
    foreach ($overrides as $key => $val) {
        if ($val === null || ($val === '' && !in_array($key, ['q', 'activity'], true))) {
            unset($params[$key]);
        } else {
            $params[$key] = $val;
        }
    }
    $query = http_build_query($params);
    return $query !== '' ? '/tickets?' . $query : '/tickets';
};

$returnQueryParams = $currentParams;
if ($currentPage > 1) {
    $returnQueryParams['page'] = $currentPage;
}
$returnQueryString = http_build_query($returnQueryParams);

$buildSortUrl = static function (string $column) use ($currentParams, $filter): string {
    $params       = $currentParams;
    $currentSort  = $filter->sortBy ?? 'updated_at';
    $currentOrder = strtolower($filter->sortOrder ?? 'desc');

    if ($currentSort === $column) {
        $params['sort_order'] = ($currentOrder === 'asc') ? 'desc' : 'asc';
    } else {
        $params['sort_order'] = in_array($column, ['updated_at', 'created_at', 'due_date'], true) ? 'desc' : 'asc';
    }
    $params['sort_by'] = $column;
    return '/tickets?' . http_build_query($params);
};

// Suchformular-Hidden-Felder (alle Filter außer 'q')
$searchHiddenParams = $currentParams;
unset($searchHiddenParams['q']);

// Stat-Bar 1-Klick-Drilldowns (exakt 1:1 zu den angezeigten Kachel-Zahlen, mit aktivem Center-Scope)
$baseCenterParams  = $selectedCenterId !== null ? ['center_id' => $selectedCenterId] : [];
$drillAllUrl       = '/tickets?' . http_build_query(array_merge(['reset' => 1], $baseCenterParams));
$drillIncidentsUrl = '/tickets?' . http_build_query(array_merge($baseCenterParams, [
    'type'     => TicketType::INCIDENT->value,
    'status'   => 'open',
    'activity' => '',
    'q'        => '',
]));
$drillRequestsUrl  = '/tickets?' . http_build_query(array_merge($baseCenterParams, [
    'type'     => TicketType::SERVICE_REQUEST->value,
    'status'   => 'open',
    'activity' => '',
    'q'        => '',
]));
$drillPendingUrl   = '/tickets?' . http_build_query(array_merge($baseCenterParams, [
    'status'   => 'pending',
    'activity' => '',
    'q'        => '',
]));

$isStatAllActive = $filter->type === null
    && $filter->status === null
    && $filter->statusGroup === null
    && $filter->priority === null
    && empty($filter->activityFilter)
    && empty($filter->involvementFilter)
    && empty($filter->searchQuery)
    && $selectedAssigneeFilter === '';
$isStatIncidentsActive = $filter->type === TicketType::INCIDENT
    && $filter->statusGroup === 'open'
    && empty($filter->activityFilter)
    && empty($filter->involvementFilter);
$isStatRequestsActive = $filter->type === TicketType::SERVICE_REQUEST
    && $filter->statusGroup === 'open'
    && empty($filter->activityFilter)
    && empty($filter->involvementFilter);
$isStatPendingActive = $filter->statusGroup === 'pending'
    && $filter->type === null
    && empty($filter->activityFilter)
    && empty($filter->involvementFilter);

// Aktive Filter-Chips zusammenstellen (bleiben auch sichtbar, falls die jeweilige Spalte ausgeblendet ist)
$activeFilterChips = [];
if (!empty($filter->searchQuery)) {
    $activeFilterChips[] = [
        'label'     => __('tickets.index.chip_search'),
        'value'     => $filter->searchQuery,
        'removeUrl' => $buildFilterUrl(['q' => '']),
        'isSearch'  => true,
    ];
}
if ($selectedCenterId !== null) {
    $centerLabel = $selectedCenterObj !== null
        ? $selectedCenterObj->name
        : ('#' . $selectedCenterId);
    $activeFilterChips[] = [
        'label'     => __('tickets.index.col_service_center'),
        'value'     => $centerLabel,
        'removeUrl' => $buildFilterUrl(['center_id' => null]),
        'isSearch'  => false,
    ];
}
if ($filter->type !== null) {
    $activeFilterChips[] = [
        'label'     => __('tickets.index.th_type'),
        'value'     => $filter->type->label(),
        'removeUrl' => $buildFilterUrl(['type' => null]),
        'isSearch'  => false,
    ];
}
if ($filter->priority !== null) {
    $activeFilterChips[] = [
        'label'     => __('tickets.index.th_priority'),
        'value'     => $filter->priority->label(),
        'removeUrl' => $buildFilterUrl(['priority' => null]),
        'isSearch'  => false,
    ];
}
if ($filter->status !== null) {
    $activeFilterChips[] = [
        'label'     => __('tickets.index.filter_status_label'),
        'value'     => $filter->status->label(),
        'removeUrl' => $buildFilterUrl(['status' => null]),
        'isSearch'  => false,
    ];
} elseif ($filter->statusGroup === 'open') {
    $activeFilterChips[] = [
        'label'     => __('tickets.index.filter_status_label'),
        'value'     => __('tickets.index.filter_status_open_group'),
        'removeUrl' => $buildFilterUrl(['status' => null]),
        'isSearch'  => false,
    ];
} elseif ($filter->statusGroup === 'pending') {
    $activeFilterChips[] = [
        'label'     => __('tickets.index.filter_status_label'),
        'value'     => __('tickets.index.filter_status_pending_group'),
        'removeUrl' => $buildFilterUrl(['status' => null]),
        'isSearch'  => false,
    ];
}
if (!empty($filter->involvementFilter)) {
    $invLabel = match ($filter->involvementFilter) {
        'pending_approvals' => __('tickets.index.view_pending_approvals'),
        'co_requested'      => __('tickets.index.view_co_requested'),
        default             => __('tickets.index.view_collaborations'),
    };
    $activeFilterChips[] = [
        'label'     => __('tickets.index.chip_involvement'),
        'value'     => $invLabel,
        'removeUrl' => $buildFilterUrl(['involvement' => null]),
        'isSearch'  => false,
    ];
}
if ($selectedAssigneeFilter !== '') {
    $assigneeChipValue = match ($selectedAssigneeFilter) {
        'me'         => __('tickets.index.filter_assignee_me'),
        'unassigned' => __('tickets.index.filter_assignee_unassigned'),
        default      => '#' . $selectedAssigneeFilter,
    };
    if (ctype_digit($selectedAssigneeFilter)) {
        foreach ($assignableStaff as $staff) {
            if ($staff->id === (int) $selectedAssigneeFilter) {
                $assigneeChipValue = $staff->fullName();
                break;
            }
        }
    }
    $activeFilterChips[] = [
        'label'     => __('tickets.index.th_assignee'),
        'value'     => $assigneeChipValue,
        'removeUrl' => $buildFilterUrl(['assignee' => null]),
        'isSearch'  => false,
    ];
}
if ($hideScheduledFollowUps && $canViewAll) {
    $activeFilterChips[] = [
        'label'     => __('tickets.index.th_follow_up'),
        'value'     => __('tickets.index.chip_hide_scheduled'),
        'removeUrl' => $buildFilterUrl(['hide_scheduled' => null]),
        'isSearch'  => false,
    ];
}

// Spalten-Definitionen & gespeicherte Benutzer-Konfiguration (Zero-FOUC Server-Side-Rendering)
// Der Betreff wird im zweizeiligen Layout (Variante B) immer über die volle Breite oberhalb der Metadaten-Spalten dargestellt.
$columnDefinitions = $columnDefinitions ?? array_filter([
    'number'         => ['key' => 'number', 'label_key' => 'tickets.index.col_number', 'required' => true, 'default_visible' => true],
    'service_center' => ['key' => 'service_center', 'label_key' => 'tickets.index.col_service_center', 'required' => false, 'default_visible' => $hasMultipleCenters],
    'type'           => ['key' => 'type', 'label_key' => 'tickets.index.th_type', 'required' => false, 'default_visible' => true],
    'priority'       => ['key' => 'priority', 'label_key' => 'tickets.index.th_priority', 'required' => false, 'default_visible' => true],
    'status'         => ['key' => 'status', 'label_key' => 'tickets.index.th_status_activity', 'required' => false, 'default_visible' => true],
    'due_date'       => ['key' => 'due_date', 'label_key' => 'tickets.index.th_due', 'required' => false, 'default_visible' => true],
    'follow_up'      => $canViewAll ? ['key' => 'follow_up', 'label_key' => 'tickets.index.th_follow_up', 'required' => false, 'default_visible' => true] : null,
    'requester'      => ['key' => 'requester', 'label_key' => 'tickets.index.th_requester', 'required' => false, 'default_visible' => true],
    'assignee'       => ['key' => 'assignee', 'label_key' => 'tickets.index.th_assignee', 'required' => false, 'default_visible' => true],
    'created_at'     => ['key' => 'created_at', 'label_key' => 'tickets.index.col_created_at', 'required' => false, 'default_visible' => false],
    'updated_at'     => ['key' => 'updated_at', 'label_key' => 'tickets.index.th_updated', 'required' => false, 'default_visible' => true],
]);

$columnOrder = $tablePreferences !== null
    ? $tablePreferences->order
    : array_keys($columnDefinitions);

$visibleColumns = $tablePreferences !== null
    ? $tablePreferences->visible
    : array_values(array_keys(array_filter(
        $columnDefinitions,
        static fn(array $def): bool => $def['required'] || $def['default_visible']
    )));

$visibleColumnSet    = array_flip($visibleColumns);
$visibleMetaColCount = max(1, count($visibleColumns));
$visibleColCount     = $visibleMetaColCount + ($canBulkEdit ? 1 : 0);
$totalMetaLabel    = $selectedCenterObj !== null
    ? $selectedCenterObj->name
    : ($canViewAll ? __('tickets.index.stat_total_meta_all') : __('tickets.index.stat_total_meta_mine'));
?>

<!-- 1. Einheitliche Seiten-Aktionsleiste mit zusammengeführter Suche links & Hauptaktionen rechts -->
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <form method="get" action="/tickets" class="ticket-toolbar-search" role="search" data-fs-filter-target="tickets">
            <?php foreach ($searchHiddenParams as $key => $val): ?>
                <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $val) ?>">
            <?php endforeach; ?>
            <div class="ticket-search-wrapper">
                <span class="ticket-search-icon" aria-hidden="true">
                    <?= svg_icon('search') ?>
                </span>
                <input type="text"
                       id="ticket-search-input"
                       name="q"
                       class="form-control form-control-sm ticket-search-input"
                       value="<?= e($filter->searchQuery ?? '') ?>"
                       placeholder="<?= _e('tickets.index.search_placeholder') ?>"
                       autocomplete="off"
                       aria-label="<?= _e('tickets.index.search_aria') ?>"
                       list="recent-ticket-searches">
                <datalist id="recent-ticket-searches"></datalist>
                <?php if (!empty($filter->searchQuery)): ?>
                    <a href="<?= e($buildFilterUrl(['q' => ''])) ?>"
                       class="ticket-search-clear"
                       title="<?= _e('tickets.index.quick_search_clear_title') ?>"
                       aria-label="<?= _e('tickets.index.quick_search_clear_title') ?>">
                        <?= svg_icon('x') ?>
                    </a>
                <?php else: ?>
                    <kbd class="ticket-search-kbd" aria-hidden="true">/</kbd>
                <?php endif; ?>
            </div>
            <button type="submit" class="btn btn-secondary btn-sm ticket-search-submit">
                <?= svg_icon('search') ?>
                <span><?= _e('tickets.index.btn_search') ?></span>
            </button>
        </form>
    </div>

    <?php if (\App\Core\Session::hasPermission('ticket.create')): ?>
        <div class="page-toolbar-right action-group">
            <a href="/tickets/create-request" class="btn btn-outline btn-sm"><?= _e('tickets.index.btn_create_request') ?></a>
            <a href="/tickets/create-incident" class="btn btn-primary btn-sm"><?= svg_icon('plus') ?> <?= _e('tickets.index.btn_create_incident') ?></a>
        </div>
    <?php endif; ?>
</div>

<!-- 2. Einzeilige Kennzahlen-Leiste (sichtbarkeits- & center-konform mit 1:1-Drilldown) -->
<div class="card stat-bar mb-md">
    <a href="<?= e($drillAllUrl) ?>" class="stat-bar-item<?= $isStatAllActive ? ' active' : '' ?>" title="<?= _e('tickets.index.stat_total_title') ?>">
        <span class="stat-bar-label"><?= _e('tickets.index.stat_total_label') ?></span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value"><?= e($stats['total']) ?></span>
            <span class="stat-bar-meta"><?= e($totalMetaLabel) ?></span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillIncidentsUrl) ?>" class="stat-bar-item<?= $isStatIncidentsActive ? ' active' : '' ?>" title="<?= _e('tickets.index.stat_incidents_title') ?>">
        <span class="stat-bar-label"><?= _e('tickets.index.stat_incidents_label') ?></span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-danger"><?= e($stats['open_incidents']) ?></span>
            <span class="stat-bar-meta"><?= _e('tickets.index.stat_incidents_meta') ?></span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillRequestsUrl) ?>" class="stat-bar-item<?= $isStatRequestsActive ? ' active' : '' ?>" title="<?= _e('tickets.index.stat_requests_title') ?>">
        <span class="stat-bar-label"><?= _e('tickets.index.stat_requests_label') ?></span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-primary"><?= e($stats['open_requests']) ?></span>
            <span class="stat-bar-meta"><?= _e('tickets.index.stat_requests_meta') ?></span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillPendingUrl) ?>" class="stat-bar-item<?= $isStatPendingActive ? ' active' : '' ?>" title="<?= _e('tickets.index.stat_pending_title') ?>">
        <span class="stat-bar-label"><?= _e('tickets.index.stat_pending_label') ?></span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-warning"><?= e($stats['pending']) ?></span>
            <span class="stat-bar-meta"><?= _e('tickets.index.stat_pending_meta') ?></span>
        </div>
    </a>
</div>

<!-- 3. Ticket-Tabelle mit integrierter Ansichts-/Spalten-Leiste, aktiven Filter-Chips & Spaltenkopf-Filtern -->
<section class="card ticket-list-card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null, true, 68) ?>>
    <div class="card-header ticket-table-toolbar">
        <nav class="ticket-view-tabs" aria-label="<?= _e('tickets.index.view_aria') ?>">
            <a href="<?= e($buildFilterUrl(['activity' => '', 'involvement' => null])) ?>"
               class="ticket-view-tab<?= empty($filter->activityFilter) && empty($filter->involvementFilter) ? ' is-active' : '' ?>"
               title="<?= _e('tickets.index.view_all_title') ?>">
                <?= _e('tickets.index.view_all') ?>
            </a>
            <a href="<?= e($buildFilterUrl(['activity' => 'needs_attention', 'involvement' => null])) ?>"
               class="ticket-view-tab<?= $filter->activityFilter === 'needs_attention' && empty($filter->involvementFilter) ? ' is-active' : '' ?>"
               title="<?= $canViewAll ? _e('tickets.index.view_needs_attention_title') : _e('tickets.index.view_requester_needs_attention_title') ?>">
                <?= svg_icon('zap') ?>
                <span><?= _e('tickets.index.view_needs_attention') ?></span>
            </a>
            <a href="<?= e($buildFilterUrl(['activity' => 'waiting_on_others', 'involvement' => null])) ?>"
               class="ticket-view-tab<?= $filter->activityFilter === 'waiting_on_others' && empty($filter->involvementFilter) ? ' is-active' : '' ?>"
               title="<?= $canViewAll ? _e('tickets.index.view_waiting_title') : _e('tickets.index.view_requester_waiting_title') ?>">
                <?= svg_icon('hourglass') ?>
                <span><?= $canViewAll ? _e('tickets.index.view_waiting') : _e('tickets.index.view_requester_waiting') ?></span>
            </a>
            <a href="<?= e($buildFilterUrl(['activity' => 'unread', 'involvement' => null])) ?>"
               class="ticket-view-tab<?= $filter->activityFilter === 'unread' && empty($filter->involvementFilter) ? ' is-active' : '' ?>"
               title="<?= _e('tickets.index.view_unread_title') ?>">
                <?= svg_icon('inbox') ?>
                <span><?= _e('tickets.index.view_unread') ?></span>
            </a>
            <?php if ($canViewAll && $isFollowUpEnabled): ?>
                <a href="<?= e($buildFilterUrl(['activity' => 'follow_ups', 'involvement' => null, 'hide_scheduled' => null])) ?>"
                   class="ticket-view-tab<?= $filter->activityFilter === 'follow_ups' && empty($filter->involvementFilter) ? ' is-active' : '' ?>"
                   title="<?= _e('tickets.index.view_follow_ups_title') ?>">
                    <?= svg_icon('calendar') ?>
                    <span><?= _e('tickets.index.view_follow_ups') ?></span>
                    <?php if (($followUpCountsMine['due'] ?? 0) > 0): ?>
                        <span class="badge badge-danger ticket-tab-count" title="<?= _e('tickets.index.view_follow_ups_due_badge_title', ['count' => (int) $followUpCountsMine['due']]) ?>"><?= e((int) $followUpCountsMine['due']) ?></span>
                    <?php elseif (($followUpCountsMine['total'] ?? 0) > 0): ?>
                        <span class="badge badge-info ticket-tab-count"><?= e((int) $followUpCountsMine['total']) ?></span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
            <a href="<?= e($buildFilterUrl(['involvement' => 'co_requested', 'activity' => ''])) ?>"
               class="ticket-view-tab<?= $filter->involvementFilter === 'co_requested' ? ' is-active' : '' ?>"
               title="<?= _e('tickets.index.view_co_requested_title') ?>">
                <?= svg_icon('user') ?>
                <span><?= _e('tickets.index.view_co_requested') ?></span>
                <?php if (($involvementCounts['co_requested'] ?? 0) > 0): ?>
                    <span class="badge badge-info ticket-tab-count"><?= e((int) $involvementCounts['co_requested']) ?></span>
                <?php endif; ?>
            </a>
            <a href="<?= e($buildFilterUrl(['involvement' => 'collaborations', 'activity' => ''])) ?>"
               class="ticket-view-tab<?= $filter->involvementFilter === 'collaborations' ? ' is-active' : '' ?>"
               title="<?= _e('tickets.index.view_collaborations_title') ?>">
                <?= svg_icon('users') ?>
                <span><?= _e('tickets.index.view_collaborations') ?></span>
                <?php if (($involvementCounts['open_collaborations'] ?? 0) > 0): ?>
                    <span class="badge badge-info ticket-tab-count"><?= e((int) $involvementCounts['open_collaborations']) ?></span>
                <?php elseif (($involvementCounts['collaborations'] ?? 0) > 0): ?>
                    <span class="badge badge-neutral ticket-tab-count"><?= e((int) $involvementCounts['collaborations']) ?></span>
                <?php endif; ?>
            </a>
            <a href="<?= e($buildFilterUrl(['involvement' => 'pending_approvals', 'activity' => ''])) ?>"
               class="ticket-view-tab<?= $filter->involvementFilter === 'pending_approvals' ? ' is-active' : '' ?>"
               title="<?= _e('tickets.index.view_pending_approvals_title') ?>">
                <?= svg_icon('shield') ?>
                <span><?= _e('tickets.index.view_pending_approvals') ?></span>
                <?php if (($involvementCounts['pending_approvals'] ?? 0) > 0): ?>
                    <span class="badge badge-warning ticket-tab-count"><?= e((int) $involvementCounts['pending_approvals']) ?></span>
                <?php endif; ?>
            </a>
        </nav>

        <div class="ticket-table-toolbar-right">
            <?php if ($canViewAll && $isFollowUpEnabled && $filter->activityFilter !== 'follow_ups'): ?>
                <a href="<?= e($buildFilterUrl(['hide_scheduled' => $hideScheduledFollowUps ? null : '1'])) ?>"
                   class="ticket-follow-up-snooze-toggle<?= $hideScheduledFollowUps ? ' is-active' : '' ?>"
                   title="<?= _e('tickets.index.toggle_hide_scheduled_title') ?>">
                    <?= svg_icon('pause') ?>
                    <span><?= _e('tickets.index.toggle_hide_scheduled') ?></span>
                </a>
            <?php endif; ?>
            <div class="ticket-columns-picker"
                 data-columns-picker
                 data-table-key="tickets"
                 data-save-url="/api/ui-preferences/tables/tickets"
                 data-reset-url="/api/ui-preferences/tables/tickets/reset">
                <button type="button"
                        class="btn btn-outline btn-sm ticket-columns-trigger"
                        data-columns-trigger
                        aria-haspopup="dialog"
                        aria-expanded="false">
                    <?= svg_icon('columns') ?>
                    <span><?= _e('tickets.index.btn_columns') ?></span>
                </button>
                <div class="ticket-popover ticket-columns-popover"
                     data-columns-popover
                     hidden
                     role="dialog"
                     aria-label="<?= _e('tickets.index.columns_popover_aria') ?>">
                    <div class="ticket-popover-header">
                        <span class="ticket-popover-title"><?= _e('tickets.index.columns_popover_title') ?></span>
                        <button type="button" class="btn btn-link btn-xs ticket-columns-reset" data-columns-reset>
                            <?= svg_icon('rotate-ccw') ?>
                            <span><?= _e('tickets.index.columns_reset') ?></span>
                        </button>
                    </div>
                    <p class="ticket-columns-hint"><?= _e('tickets.index.columns_reorder_hint') ?></p>
                    <ul class="ticket-columns-list" data-columns-list>
                        <?php foreach ($columnOrder as $colKey): ?>
                            <?php
                            if (!isset($columnDefinitions[$colKey])) {
                                continue;
                            }
                            $colDef = $columnDefinitions[$colKey];
                            $isVis  = isset($visibleColumnSet[$colKey]);
                            $isReq  = (bool) $colDef['required'];
                            ?>
                            <li class="ticket-column-item<?= $isReq ? ' is-required' : '' ?>"
                                draggable="true"
                                data-col-item="<?= e($colKey) ?>"
                                data-col-required="<?= $isReq ? '1' : '0' ?>">
                                <span class="ticket-column-drag" title="<?= _e('tickets.index.columns_drag_title') ?>" aria-hidden="true">
                                    <?= svg_icon('grip-vertical') ?>
                                </span>
                                <label class="ticket-column-toggle">
                                    <input type="checkbox"
                                           data-col-checkbox="<?= e($colKey) ?>"
                                           <?= $isVis ? 'checked' : '' ?>
                                           <?= $isReq ? 'disabled' : '' ?>>
                                    <span class="ticket-column-label"><?= _e($colDef['label_key']) ?></span>
                                    <?php if ($isReq): ?>
                                        <span class="ticket-column-req-tag"><?= _e('tickets.index.columns_required_tag') ?></span>
                                    <?php endif; ?>
                                </label>
                                <span class="ticket-column-move-btns">
                                    <button type="button"
                                            class="ticket-col-move-btn"
                                            data-col-move="up"
                                            title="<?= _e('tickets.index.columns_move_up') ?>"
                                            aria-label="<?= _e('tickets.index.columns_move_up_aria', ['column' => __($colDef['label_key'])]) ?>">
                                        <?= svg_icon('chevron-up') ?>
                                    </button>
                                    <button type="button"
                                            class="ticket-col-move-btn"
                                            data-col-move="down"
                                            title="<?= _e('tickets.index.columns_move_down') ?>"
                                            aria-label="<?= _e('tickets.index.columns_move_down_aria', ['column' => __($colDef['label_key'])]) ?>">
                                        <?= svg_icon('chevron-down') ?>
                                    </button>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <?php if ($canViewAll && $isFollowUpEnabled && $filter->activityFilter === 'follow_ups'): ?>
        <div class="ticket-follow-up-scope-bar">
            <div class="ticket-follow-up-scope-pills">
                <span class="text-muted text-bold"><?= _e('tickets.index.follow_up_scope_label') ?></span>
                <a href="<?= e($buildFilterUrl(['activity' => 'follow_ups', 'follow_up_scope' => null])) ?>"
                   class="btn btn-sm <?= $followUpScope !== 'center' ? 'btn-secondary' : 'btn-outline' ?>">
                    <span><?= _e('tickets.index.follow_up_scope_mine') ?></span>
                    <?php if (($followUpCountsMine['due'] ?? 0) > 0): ?>
                        <span class="badge badge-danger"><?= (int) $followUpCountsMine['due'] ?></span>
                    <?php endif; ?>
                    <span class="badge badge-neutral"><?= (int) ($followUpCountsMine['total'] ?? 0) ?></span>
                </a>
                <a href="<?= e($buildFilterUrl(['activity' => 'follow_ups', 'follow_up_scope' => 'center'])) ?>"
                   class="btn btn-sm <?= $followUpScope === 'center' ? 'btn-secondary' : 'btn-outline' ?>">
                    <span><?= _e('tickets.index.follow_up_scope_center') ?></span>
                    <?php if (($followUpCountsCenter['due'] ?? 0) > 0): ?>
                        <span class="badge badge-danger"><?= (int) $followUpCountsCenter['due'] ?></span>
                    <?php endif; ?>
                    <span class="badge badge-neutral"><?= (int) ($followUpCountsCenter['total'] ?? 0) ?></span>
                </a>
            </div>
            <span class="text-muted text-xs"><?= _e('tickets.index.follow_up_scope_hint') ?></span>
        </div>
    <?php endif; ?>

    <?php if ($activeFilterChips !== []): ?>
        <div class="ticket-active-filters" role="region" aria-label="<?= _e('tickets.index.active_filters_aria') ?>">
            <div class="ticket-filter-chips">
                <?php foreach ($activeFilterChips as $chip): ?>
                    <a href="<?= e($chip['removeUrl']) ?>"
                       class="ticket-filter-chip<?= $chip['isSearch'] ? ' ticket-filter-chip-search' : '' ?>"
                       title="<?= _e('tickets.index.chip_remove_title', ['label' => $chip['label']]) ?>">
                        <span class="ticket-filter-chip-label"><?= e($chip['label']) ?>:</span>
                        <span class="ticket-filter-chip-value"><?= e($chip['value']) ?></span>
                        <span class="ticket-filter-chip-x" aria-hidden="true"><?= svg_icon('x') ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <a href="/tickets?reset=1" class="btn btn-outline btn-xs ticket-filter-reset-all">
                <?= svg_icon('rotate-ccw') ?>
                <span><?= _e('tickets.index.btn_reset_all') ?></span>
            </a>
        </div>
    <?php endif; ?>

    <?php if ($canBulkEdit): ?>
        <form id="ticket-bulk-form" method="POST" action="/tickets/bulk" class="ticket-bulk-bar is-hidden" data-ticket-bulk-bar>
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="return_query" value="<?= e($returnQueryString) ?>">
            <div class="ticket-bulk-bar-info">
                <span class="badge badge-info" data-ticket-bulk-count>0</span>
                <span><?= _e('tickets.index.bulk_selected_label') ?></span>
            </div>
            <div class="ticket-bulk-bar-controls">
                <label class="sr-only" for="ticket-bulk-action"><?= _e('tickets.index.bulk_action_label') ?></label>
                <select id="ticket-bulk-action" name="bulk_action" class="form-control form-control-sm">
                    <option value="assign"><?= _e('tickets.index.bulk_action_assign') ?></option>
                    <option value="status"><?= _e('tickets.index.bulk_action_status') ?></option>
                    <?php if ($isFollowUpEnabled): ?>
                        <option value="follow_up_set"><?= _e('tickets.index.bulk_action_follow_up_set') ?></option>
                        <option value="follow_up_clear"><?= _e('tickets.index.bulk_action_follow_up_clear') ?></option>
                    <?php endif; ?>
                </select>

                <div id="ticket-bulk-agent-wrap">
                    <label class="sr-only" for="ticket-bulk-agent"><?= _e('tickets.index.bulk_agent_label') ?></label>
                    <select id="ticket-bulk-agent" name="assigned_agent_id" class="form-control form-control-sm">
                        <option value=""><?= _e('tickets.index.bulk_agent_unassign') ?></option>
                        <?php foreach ($assignableStaff as $staff): ?>
                            <option value="<?= (int) $staff->id ?>"><?= e($staff->fullName()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="ticket-bulk-status-wrap" class="is-hidden">
                    <label class="sr-only" for="ticket-bulk-status"><?= _e('tickets.index.bulk_status_label') ?></label>
                    <select id="ticket-bulk-status" name="target_status" class="form-control form-control-sm"
                            data-mandatory-follow-up="<?= $followUpConfig->mandatoryOnPending ? '1' : '0' ?>">
                        <?php foreach ([TicketStatus::ASSIGNED, TicketStatus::IN_PROGRESS, TicketStatus::PENDING_CUSTOMER, TicketStatus::PENDING_VENDOR] as $bulkSt): ?>
                            <option value="<?= e($bulkSt->value) ?>" data-pauses-sla="<?= $bulkSt->pausesSla() ? '1' : '0' ?>"><?= e($bulkSt->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($isFollowUpEnabled): ?>
                    <div id="ticket-bulk-follow-up-wrap" class="ticket-bulk-follow-up-fields is-hidden">
                        <label class="sr-only" for="ticket-bulk-follow-up-due"><?= _e('tickets.follow_up.due_at_label') ?></label>
                        <input type="datetime-local"
                               id="ticket-bulk-follow-up-due"
                               name="bulk_follow_up_due_at"
                               class="form-control form-control-sm"
                               value="<?= isset($followUpPresets[2]['due_at_local_input']) ? e((string) $followUpPresets[2]['due_at_local_input']) : '' ?>">
                        <label class="sr-only" for="ticket-bulk-follow-up-note"><?= _e('tickets.follow_up.note_label') ?></label>
                        <input type="text"
                               id="ticket-bulk-follow-up-note"
                               name="bulk_follow_up_note"
                               class="form-control form-control-sm"
                               maxlength="500"
                               placeholder="<?= _e('tickets.follow_up.note_placeholder_short') ?>">
                    </div>
                <?php endif; ?>

                <button type="submit"
                        class="btn btn-secondary btn-sm"
                        data-confirm="<?= _e('tickets.index.bulk_confirm') ?>"
                        data-confirm-title="<?= _e('tickets.index.bulk_confirm_title') ?>"
                        data-confirm-type="warning"
                        data-confirm-btn="<?= _e('tickets.index.bulk_btn_apply') ?>">
                    <?= svg_icon('check') ?> <?= _e('tickets.index.bulk_btn_apply') ?>
                </button>
                <button type="button" id="ticket-bulk-clear" class="btn btn-outline btn-sm">
                    <?= svg_icon('x') ?> <?= _e('tickets.index.bulk_btn_clear') ?>
                </button>
            </div>
        </form>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover ticket-table-main" data-ticket-table>
            <thead>
                <tr>
                    <?php if ($canBulkEdit): ?>
                        <th class="ticket-col-select">
                            <input type="checkbox"
                                   id="ticket-bulk-select-all"
                                   aria-label="<?= _e('tickets.index.bulk_select_all_aria') ?>"
                                   title="<?= _e('tickets.index.bulk_select_all_aria') ?>">
                        </th>
                    <?php endif; ?>
                    <?php foreach ($columnOrder as $colKey): ?>
                        <?php
                        if (!isset($columnDefinitions[$colKey])) {
                            continue;
                        }
                        $hiddenClass = isset($visibleColumnSet[$colKey]) ? '' : ' ticket-col-hidden';
                        $sortBy      = $filter->sortBy ?? 'updated_at';
                        $sortOrder   = strtolower($filter->sortOrder ?? 'desc');
                        ?>

                        <?php if ($colKey === 'number'): ?>
                            <th class="th-sortable<?= $hiddenClass ?>" data-col="number">
                                <a href="<?= e($buildSortUrl('number')) ?>"
                                   class="th-sort-link<?= $sortBy === 'number' ? ' active' : '' ?>"
                                   title="<?= _e('tickets.index.th_number_sort_title') ?>">
                                    <span><?= _e('tickets.index.col_number') ?></span>
                                    <span class="sort-indicator"><?= $sortBy === 'number' ? ($sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                                </a>
                            </th>

                        <?php elseif ($colKey === 'service_center'): ?>
                            <th class="th-filterable<?= $hiddenClass ?>" data-col="service_center">
                                <?php if ($hasMultipleCenters): ?>
                                    <div class="th-header-inner">
                                        <button type="button"
                                                class="th-filter-btn th-filter-btn-labeled<?= $selectedCenterId !== null ? ' is-active' : '' ?>"
                                                data-th-filter-trigger="service_center"
                                                aria-haspopup="menu"
                                                aria-expanded="false"
                                                title="<?= _e('tickets.index.filter_center_trigger_title') ?>">
                                            <span><?= _e('tickets.index.col_service_center') ?></span>
                                            <span class="th-filter-icon"><?= svg_icon('filter') ?></span>
                                        </button>
                                    </div>
                                    <div class="ticket-popover th-filter-popover" data-th-filter-popover="service_center" hidden role="menu">
                                        <a href="<?= e($buildFilterUrl(['center_id' => null])) ?>"
                                           class="th-filter-option<?= $selectedCenterId === null ? ' is-selected' : '' ?>"
                                           role="menuitemradio"
                                           aria-checked="<?= $selectedCenterId === null ? 'true' : 'false' ?>">
                                            <span class="th-filter-check"><?= $selectedCenterId === null ? svg_icon('check') : '' ?></span>
                                            <span><?= _e('tickets.index.filter_center_all') ?></span>
                                        </a>
                                        <div class="th-filter-divider"></div>
                                        <?php foreach ($userCenters as $uc): ?>
                                            <?php $isSel = ($selectedCenterId === $uc->id); ?>
                                            <a href="<?= e($buildFilterUrl(['center_id' => $uc->id])) ?>"
                                               class="th-filter-option<?= $isSel ? ' is-selected' : '' ?>"
                                               role="menuitemradio"
                                               aria-checked="<?= $isSel ? 'true' : 'false' ?>">
                                                <span class="th-filter-check"><?= $isSel ? svg_icon('check') : '' ?></span>
                                                <span><?= e($uc->name) ?> (<?= e($uc->codePrefix) ?>)<?= $uc->isConfidential ? _e('tickets.common.confidential_suffix') : '' ?></span>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span><?= _e('tickets.index.col_service_center') ?></span>
                                <?php endif; ?>
                            </th>

                        <?php elseif ($colKey === 'type'): ?>
                            <th class="th-filterable<?= $hiddenClass ?>" data-col="type">
                                <div class="th-header-inner">
                                    <button type="button"
                                            class="th-filter-btn th-filter-btn-labeled<?= $filter->type !== null ? ' is-active' : '' ?>"
                                            data-th-filter-trigger="type"
                                            aria-haspopup="menu"
                                            aria-expanded="false"
                                            title="<?= _e('tickets.index.filter_type_trigger_title') ?>">
                                        <span><?= _e('tickets.index.th_type') ?></span>
                                        <span class="th-filter-icon"><?= svg_icon('filter') ?></span>
                                    </button>
                                </div>
                                <div class="ticket-popover th-filter-popover" data-th-filter-popover="type" hidden role="menu">
                                    <a href="<?= e($buildFilterUrl(['type' => null])) ?>"
                                       class="th-filter-option<?= $filter->type === null ? ' is-selected' : '' ?>"
                                       role="menuitemradio"
                                       aria-checked="<?= $filter->type === null ? 'true' : 'false' ?>">
                                        <span class="th-filter-check"><?= $filter->type === null ? svg_icon('check') : '' ?></span>
                                        <span><?= _e('tickets.index.filter_type_all') ?></span>
                                    </a>
                                    <div class="th-filter-divider"></div>
                                    <?php foreach ([TicketType::INCIDENT, TicketType::SERVICE_REQUEST] as $t): ?>
                                        <?php $isSel = ($filter->type === $t); ?>
                                        <a href="<?= e($buildFilterUrl(['type' => $t->value])) ?>"
                                           class="th-filter-option<?= $isSel ? ' is-selected' : '' ?>"
                                           role="menuitemradio"
                                           aria-checked="<?= $isSel ? 'true' : 'false' ?>">
                                            <span class="th-filter-check"><?= $isSel ? svg_icon('check') : '' ?></span>
                                            <span><?= e($t->label()) ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </th>

                        <?php elseif ($colKey === 'priority'): ?>
                            <th class="th-sortable th-filterable<?= $hiddenClass ?>" data-col="priority">
                                <div class="th-header-inner">
                                    <a href="<?= e($buildSortUrl('priority')) ?>"
                                       class="th-sort-link<?= $sortBy === 'priority' ? ' active' : '' ?>"
                                       title="<?= _e('tickets.index.th_priority_sort_title') ?>">
                                        <span><?= _e('tickets.index.th_priority') ?></span>
                                        <span class="sort-indicator"><?= $sortBy === 'priority' ? ($sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                                    </a>
                                    <button type="button"
                                            class="th-filter-btn<?= $filter->priority !== null ? ' is-active' : '' ?>"
                                            data-th-filter-trigger="priority"
                                            aria-haspopup="menu"
                                            aria-expanded="false"
                                            title="<?= _e('tickets.index.filter_priority_trigger_title') ?>"
                                            aria-label="<?= _e('tickets.index.filter_priority_trigger_title') ?>">
                                        <span class="th-filter-icon"><?= svg_icon('filter') ?></span>
                                    </button>
                                </div>
                                <div class="ticket-popover th-filter-popover" data-th-filter-popover="priority" hidden role="menu">
                                    <a href="<?= e($buildFilterUrl(['priority' => null])) ?>"
                                       class="th-filter-option<?= $filter->priority === null ? ' is-selected' : '' ?>"
                                       role="menuitemradio"
                                       aria-checked="<?= $filter->priority === null ? 'true' : 'false' ?>">
                                        <span class="th-filter-check"><?= $filter->priority === null ? svg_icon('check') : '' ?></span>
                                        <span><?= _e('tickets.index.filter_priority_all') ?></span>
                                    </a>
                                    <div class="th-filter-divider"></div>
                                    <?php foreach (Priority::cases() as $p): ?>
                                        <?php $isSel = ($filter->priority === $p); ?>
                                        <a href="<?= e($buildFilterUrl(['priority' => $p->value])) ?>"
                                           class="th-filter-option<?= $isSel ? ' is-selected' : '' ?>"
                                           role="menuitemradio"
                                           aria-checked="<?= $isSel ? 'true' : 'false' ?>">
                                            <span class="th-filter-check"><?= $isSel ? svg_icon('check') : '' ?></span>
                                            <span><?= e($p->label()) ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </th>

                        <?php elseif ($colKey === 'status'): ?>
                            <th class="th-sortable th-filterable<?= $hiddenClass ?>" data-col="status">
                                <div class="th-header-inner">
                                    <a href="<?= e($buildSortUrl('status')) ?>"
                                       class="th-sort-link<?= $sortBy === 'status' ? ' active' : '' ?>"
                                       title="<?= _e('tickets.index.th_status_sort_title') ?>">
                                        <span><?= _e('tickets.index.th_status_activity') ?></span>
                                        <span class="sort-indicator"><?= $sortBy === 'status' ? ($sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                                    </a>
                                    <button type="button"
                                            class="th-filter-btn<?= $statusFilterValue !== '' ? ' is-active' : '' ?>"
                                            data-th-filter-trigger="status"
                                            aria-haspopup="menu"
                                            aria-expanded="false"
                                            title="<?= _e('tickets.index.filter_status_trigger_title') ?>"
                                            aria-label="<?= _e('tickets.index.filter_status_trigger_title') ?>">
                                        <span class="th-filter-icon"><?= svg_icon('filter') ?></span>
                                    </button>
                                </div>
                                <div class="ticket-popover th-filter-popover" data-th-filter-popover="status" hidden role="menu">
                                    <a href="<?= e($buildFilterUrl(['status' => null])) ?>"
                                       class="th-filter-option<?= $statusFilterValue === '' ? ' is-selected' : '' ?>"
                                       role="menuitemradio"
                                       aria-checked="<?= $statusFilterValue === '' ? 'true' : 'false' ?>">
                                        <span class="th-filter-check"><?= $statusFilterValue === '' ? svg_icon('check') : '' ?></span>
                                        <span><?= _e('tickets.index.filter_status_all') ?></span>
                                    </a>
                                    <a href="<?= e($buildFilterUrl(['status' => 'open'])) ?>"
                                       class="th-filter-option<?= $statusFilterValue === 'open' ? ' is-selected' : '' ?>"
                                       role="menuitemradio"
                                       aria-checked="<?= $statusFilterValue === 'open' ? 'true' : 'false' ?>">
                                        <span class="th-filter-check"><?= $statusFilterValue === 'open' ? svg_icon('check') : '' ?></span>
                                        <span><?= _e('tickets.index.filter_status_open_group') ?></span>
                                    </a>
                                    <a href="<?= e($buildFilterUrl(['status' => 'pending'])) ?>"
                                       class="th-filter-option<?= $statusFilterValue === 'pending' ? ' is-selected' : '' ?>"
                                       role="menuitemradio"
                                       aria-checked="<?= $statusFilterValue === 'pending' ? 'true' : 'false' ?>">
                                        <span class="th-filter-check"><?= $statusFilterValue === 'pending' ? svg_icon('check') : '' ?></span>
                                        <span><?= _e('tickets.index.filter_status_pending_group') ?></span>
                                    </a>
                                    <div class="th-filter-divider"></div>
                                    <?php foreach (TicketStatus::cases() as $s): ?>
                                        <?php $isSel = ($filter->status === $s); ?>
                                        <a href="<?= e($buildFilterUrl(['status' => $s->value])) ?>"
                                           class="th-filter-option<?= $isSel ? ' is-selected' : '' ?>"
                                           role="menuitemradio"
                                           aria-checked="<?= $isSel ? 'true' : 'false' ?>">
                                            <span class="th-filter-check"><?= $isSel ? svg_icon('check') : '' ?></span>
                                            <span><?= e($s->label()) ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </th>

                        <?php elseif ($colKey === 'due_date'): ?>
                            <th class="th-sortable<?= $hiddenClass ?>" data-col="due_date">
                                <a href="<?= e($buildSortUrl('due_date')) ?>"
                                   class="th-sort-link<?= $sortBy === 'due_date' ? ' active' : '' ?>"
                                   title="<?= _e('tickets.index.th_due_sort_title') ?>">
                                    <span><?= _e('tickets.index.th_due') ?></span>
                                    <span class="sort-indicator"><?= $sortBy === 'due_date' ? ($sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                                </a>
                            </th>

                        <?php elseif ($colKey === 'follow_up'): ?>
                            <?php if ($canViewAll): ?>
                                <th class="th-sortable<?= $hiddenClass ?>" data-col="follow_up">
                                    <a href="<?= e($buildSortUrl('follow_up')) ?>"
                                       class="th-sort-link<?= ($sortBy === 'follow_up' || $sortBy === 'follow_up_at') ? ' active' : '' ?>"
                                       title="<?= _e('tickets.index.th_follow_up_sort_title') ?>">
                                        <span><?= _e('tickets.index.th_follow_up') ?></span>
                                        <span class="sort-indicator"><?= ($sortBy === 'follow_up' || $sortBy === 'follow_up_at') ? ($sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                                    </a>
                                </th>
                            <?php endif; ?>

                        <?php elseif ($colKey === 'requester'): ?>
                            <th class="<?= trim($hiddenClass) ?>" data-col="requester">
                                <?= _e('tickets.index.th_requester') ?>
                            </th>

                        <?php elseif ($colKey === 'assignee'): ?>
                            <th class="th-filterable<?= $hiddenClass ?>" data-col="assignee">
                                <?php if ($canViewAll): ?>
                                    <div class="th-header-inner">
                                        <button type="button"
                                                class="th-filter-btn th-filter-btn-labeled<?= $selectedAssigneeFilter !== '' ? ' is-active' : '' ?>"
                                                data-th-filter-trigger="assignee"
                                                aria-haspopup="menu"
                                                aria-expanded="false"
                                                title="<?= _e('tickets.index.filter_assignee_trigger_title') ?>">
                                            <span><?= _e('tickets.index.th_assignee') ?></span>
                                            <span class="th-filter-icon"><?= svg_icon('filter') ?></span>
                                        </button>
                                    </div>
                                    <div class="ticket-popover th-filter-popover th-filter-popover-scrollable" data-th-filter-popover="assignee" hidden role="menu">
                                        <a href="<?= e($buildFilterUrl(['assignee' => null])) ?>"
                                           class="th-filter-option<?= $selectedAssigneeFilter === '' ? ' is-selected' : '' ?>"
                                           role="menuitemradio"
                                           aria-checked="<?= $selectedAssigneeFilter === '' ? 'true' : 'false' ?>">
                                            <span class="th-filter-check"><?= $selectedAssigneeFilter === '' ? svg_icon('check') : '' ?></span>
                                            <span><?= _e('tickets.index.filter_assignee_all') ?></span>
                                        </a>
                                        <a href="<?= e($buildFilterUrl(['assignee' => 'me'])) ?>"
                                           class="th-filter-option<?= $selectedAssigneeFilter === 'me' ? ' is-selected' : '' ?>"
                                           role="menuitemradio"
                                           aria-checked="<?= $selectedAssigneeFilter === 'me' ? 'true' : 'false' ?>">
                                            <span class="th-filter-check"><?= $selectedAssigneeFilter === 'me' ? svg_icon('check') : '' ?></span>
                                            <span><?= _e('tickets.index.filter_assignee_me') ?></span>
                                        </a>
                                        <a href="<?= e($buildFilterUrl(['assignee' => 'unassigned'])) ?>"
                                           class="th-filter-option<?= $selectedAssigneeFilter === 'unassigned' ? ' is-selected' : '' ?>"
                                           role="menuitemradio"
                                           aria-checked="<?= $selectedAssigneeFilter === 'unassigned' ? 'true' : 'false' ?>">
                                            <span class="th-filter-check"><?= $selectedAssigneeFilter === 'unassigned' ? svg_icon('check') : '' ?></span>
                                            <span><?= _e('tickets.index.filter_assignee_unassigned') ?></span>
                                        </a>
                                        <?php if ($assignableStaff !== []): ?>
                                            <div class="th-filter-divider"></div>
                                            <?php foreach ($assignableStaff as $staff): ?>
                                                <?php $isSel = ($selectedAssigneeFilter === (string) $staff->id); ?>
                                                <a href="<?= e($buildFilterUrl(['assignee' => $staff->id])) ?>"
                                                   class="th-filter-option<?= $isSel ? ' is-selected' : '' ?>"
                                                   role="menuitemradio"
                                                   aria-checked="<?= $isSel ? 'true' : 'false' ?>">
                                                    <span class="th-filter-check"><?= $isSel ? svg_icon('check') : '' ?></span>
                                                    <span><?= e($staff->fullName()) ?></span>
                                                </a>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span><?= _e('tickets.index.th_assignee') ?></span>
                                <?php endif; ?>
                            </th>

                        <?php elseif ($colKey === 'created_at'): ?>
                            <th class="th-sortable<?= $hiddenClass ?>" data-col="created_at">
                                <a href="<?= e($buildSortUrl('created_at')) ?>"
                                   class="th-sort-link<?= $sortBy === 'created_at' ? ' active' : '' ?>"
                                   title="<?= _e('tickets.index.th_created_sort_title') ?>">
                                    <span><?= _e('tickets.index.col_created_at') ?></span>
                                    <span class="sort-indicator"><?= $sortBy === 'created_at' ? ($sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                                </a>
                            </th>

                        <?php elseif ($colKey === 'updated_at'): ?>
                            <th class="th-sortable<?= $hiddenClass ?>" data-col="updated_at">
                                <a href="<?= e($buildSortUrl('updated_at')) ?>"
                                   class="th-sort-link<?= ($sortBy === 'updated_at' || $sortBy === '') ? ' active' : '' ?>"
                                   title="<?= _e('tickets.index.th_updated_sort_title') ?>">
                                    <span><?= _e('tickets.index.th_updated') ?></span>
                                    <span class="sort-indicator"><?= ($sortBy === 'updated_at' || $sortBy === '') ? ($sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                                </a>
                            </th>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($tickets === []): ?>
                    <tr data-empty-row>
                        <td colspan="<?= e((string) $visibleColCount) ?>" class="text-center text-muted ticket-empty-cell" data-empty-colspan>
                            <div class="ticket-empty-title"><?= _e('tickets.index.empty_title') ?></div>
                            <div class="ticket-empty-hint"><?= _e('tickets.index.empty_hint') ?></div>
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
                        <tr class="ticket-table-row ticket-row-subject ticket-clickable-row <?= e($urgencyClass) ?><?= $ticket->hasUnreadUpdate ? ' ticket-row-unread' : '' ?>"
                            data-vp-item-group="<?= (int) $ticket->id ?>"
                            data-href="/tickets/<?= e($ticket->id) ?>"
                            tabindex="0"
                            role="link"
                            aria-label="<?= _e('tickets.index.row_aria', ['number' => $ticket->ticketNumber, 'title' => $ticket->title]) ?>">
                            <?php if ($canBulkEdit): ?>
                                <td class="ticket-col-select" rowspan="2">
                                    <input type="checkbox"
                                           class="ticket-bulk-checkbox"
                                           name="ticket_ids[]"
                                           value="<?= (int) $ticket->id ?>"
                                           form="ticket-bulk-form"
                                           aria-label="<?= _e('tickets.index.bulk_select_row_aria', ['number' => $ticket->ticketNumber]) ?>">
                                </td>
                            <?php endif; ?>
                            <td colspan="<?= e((string) $visibleMetaColCount) ?>" class="ticket-subject-span-cell" data-subject-colspan>
                                <div class="ticket-subject-line">
                                    <?php if ($ticket->hasUnreadUpdate): ?>
                                        <span class="unread-dot" title="<?= _e('tickets.index.unread_dot_title') ?>"></span>
                                    <?php endif; ?>
                                    <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-title-link<?= $ticket->hasUnreadUpdate ? ' is-unread' : '' ?>">
                                        <?= e($ticket->title) ?>
                                    </a>
                                    <span class="ticket-subject-meta text-muted">
                                        <span class="ticket-subject-sep" aria-hidden="true">&middot;</span>
                                        <span><?= e($ticket->category) ?></span>
                                        <?php if ($ticket->catalogItemName !== null): ?>
                                            <span class="ticket-subject-sep" aria-hidden="true">&bull;</span>
                                            <span><?= _e('tickets.index.catalog_prefix') ?> <strong><?= e($ticket->catalogItemName) ?></strong></span>
                                        <?php endif; ?>
                                    </span>
                                    <?php
                                    $isTicketCoRequested = isset($coRequestedTicketSet[$ticket->id]);
                                    $isTicketOnBehalfForViewer = $ticket->isCreatedOnBehalf() && ($ticket->createdByUserId === ($currentUserId ?? 0) || $ticket->requesterId === ($currentUserId ?? 0));
                                    ?>
                                    <?php if ($canViewAll && $isFollowUpEnabled && $ticket->isFollowUpDue() && $ticket->status->isOpen()): ?>
                                        <span class="ticket-involvement-badges ticket-involvement-badges-inline">
                                            <span class="badge badge-danger ticket-activity-badge" title="<?= _e('tickets.follow_up.badge_due_title', ['datetime' => format_datetime($ticket->followUpAt)]) ?>">
                                                <?= svg_icon('clock') ?>
                                                <span><?= _e('tickets.follow_up.badge_due') ?></span>
                                            </span>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (isset($pendingApprovalTicketSet[$ticket->id]) || isset($openCollabTicketSet[$ticket->id]) || isset($collabTicketSet[$ticket->id]) || $isTicketCoRequested || $isTicketOnBehalfForViewer): ?>
                                        <span class="ticket-involvement-badges ticket-involvement-badges-inline">
                                            <?php if ($isTicketCoRequested): ?>
                                                <span class="badge badge-info ticket-activity-badge">
                                                    <?= svg_icon('user') ?>
                                                    <span><?= _e('tickets.index.badge_co_requester') ?></span>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($isTicketOnBehalfForViewer): ?>
                                                <span class="badge badge-neutral ticket-activity-badge">
                                                    <?= svg_icon('users') ?>
                                                    <span><?= _e('tickets.index.badge_on_behalf') ?></span>
                                                </span>
                                            <?php endif; ?>
                                            <?php if (isset($pendingApprovalTicketSet[$ticket->id])): ?>
                                                <span class="badge badge-warning ticket-activity-badge">
                                                    <?= svg_icon('shield') ?>
                                                    <span><?= _e('tickets.index.badge_pending_approval') ?></span>
                                                </span>
                                            <?php endif; ?>
                                            <?php if (isset($openCollabTicketSet[$ticket->id])): ?>
                                                <span class="badge badge-info ticket-activity-badge">
                                                    <?= svg_icon('users') ?>
                                                    <span><?= _e('tickets.index.badge_open_collaboration') ?></span>
                                                </span>
                                            <?php elseif (isset($collabTicketSet[$ticket->id])): ?>
                                                <span class="badge badge-neutral ticket-activity-badge">
                                                    <?= svg_icon('users') ?>
                                                    <span><?= _e('tickets.index.badge_collaboration') ?></span>
                                                </span>
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <tr class="ticket-table-row ticket-row-meta ticket-clickable-row <?= e($urgencyClass) ?><?= $ticket->hasUnreadUpdate ? ' ticket-row-unread' : '' ?>"
                            data-vp-item-group="<?= (int) $ticket->id ?>"
                            data-href="/tickets/<?= e($ticket->id) ?>">
                            <?php foreach ($columnOrder as $colKey): ?>
                                <?php
                                if (!isset($columnDefinitions[$colKey])) {
                                    continue;
                                }
                                $hiddenClass = isset($visibleColumnSet[$colKey]) ? '' : ' ticket-col-hidden';
                                ?>

                                <?php if ($colKey === 'number'): ?>
                                    <td class="text-mono ticket-cell-number<?= $hiddenClass ?>" data-col="number">
                                        <div class="ticket-number-inline">
                                            <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-link">
                                                <strong><?= e($ticket->ticketNumber) ?></strong>
                                            </a>
                                        </div>
                                    </td>

                                <?php elseif ($colKey === 'service_center'): ?>
                                    <td class="ticket-cell-center<?= $hiddenClass ?>" data-col="service_center">
                                        <span class="badge-center" title="<?= _e('tickets.index.center_title', ['name' => $ticket->serviceCenterName ?? __('tickets.common.default_center')]) ?>">
                                            <?= e($ticket->serviceCenterName ?? __('tickets.common.default_center')) ?>
                                        </span>
                                    </td>

                                <?php elseif ($colKey === 'type'): ?>
                                    <td class="ticket-cell-compact<?= $hiddenClass ?>" data-col="type">
                                        <span class="badge <?= e($ticket->type->badgeClass()) ?>">
                                            <?= e($ticket->type->shortLabel()) ?>
                                        </span>
                                    </td>

                                <?php elseif ($colKey === 'priority'): ?>
                                    <td class="ticket-cell-compact<?= $hiddenClass ?>" data-col="priority">
                                        <span class="badge <?= e($ticket->priority->badgeClass()) ?>">
                                            <?= e($ticket->priority->label()) ?>
                                        </span>
                                    </td>

                                <?php elseif ($colKey === 'status'): ?>
                                    <td class="<?= trim($hiddenClass) ?>" data-col="status">
                                        <?php $status = $ticket->status; require dirname(__DIR__) . '/partials/status_badge.php'; ?>
                                        <?php if ($canViewAll): ?>
                                            <?php if ($ticket->hasCustomerResponse()): ?>
                                                <div class="ticket-activity-badge-wrap">
                                                    <span class="badge badge-success ticket-activity-badge" title="<?= _e('tickets.index.badge_customer_response_title') ?>">
                                                        <?= svg_icon('check') ?>
                                                        <span><?= _e('tickets.index.badge_customer_response') ?></span>
                                                    </span>
                                                </div>
                                            <?php elseif ($ticket->isWaitingForResponse()): ?>
                                                <div class="ticket-activity-badge-wrap">
                                                    <span class="badge badge-warning ticket-activity-badge" title="<?= _e('tickets.index.badge_waiting_response_title') ?>">
                                                        <?= svg_icon('hourglass') ?>
                                                        <span><?= _e('tickets.index.badge_waiting_response') ?></span>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        <?php elseif ($ticket->status === \App\Enums\TicketStatus::PENDING_CUSTOMER): ?>
                                            <div class="ticket-activity-badge-wrap">
                                                <span class="badge badge-warning ticket-activity-badge" title="<?= _e('tickets.index.badge_requester_action_title') ?>">
                                                    <?= svg_icon('zap') ?>
                                                    <span><?= _e('tickets.index.badge_requester_action') ?></span>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                <?php elseif ($colKey === 'due_date'): ?>
                                    <td class="text-mono ticket-cell-datetime<?= $hiddenClass ?>" data-col="due_date">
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

                                <?php elseif ($colKey === 'follow_up'): ?>
                                    <?php if ($canViewAll): ?>
                                        <?php $rowFu = $activeFollowUpsByTicketId[$ticket->id] ?? null; ?>
                                        <td class="text-mono ticket-cell-datetime<?= $hiddenClass ?>" data-col="follow_up">
                                            <?php if ($isFollowUpEnabled && $ticket->hasActiveFollowUp() && $ticket->status->isOpen()): ?>
                                                <div>
                                                    <span class="badge <?= $ticket->isFollowUpDue() ? 'badge-danger' : 'badge-info' ?>"
                                                          title="<?= $rowFu !== null && $rowFu->note !== null ? e($rowFu->note) : '' ?>">
                                                        <?= svg_icon($ticket->isFollowUpDue() ? 'clock' : 'calendar') ?>
                                                        <span><?= e(format_datetime($ticket->followUpAt)) ?></span>
                                                    </span>
                                                </div>
                                                <?php if ($rowFu !== null && $rowFu->note !== null): ?>
                                                    <div class="text-muted ticket-cell-meta-xs ticket-follow-up-note-preview" title="<?= e($rowFu->note) ?>">
                                                        <?= e($rowFu->note) ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">–</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>

                                <?php elseif ($colKey === 'requester'): ?>
                                    <td class="<?= trim($hiddenClass) ?>" data-col="requester">
                                        <div>
                                            <?= e($ticket->requesterName) ?>
                                            <?php if ($ticket->coRequesterCount > 0): ?>
                                                <span class="badge badge-neutral" title="<?= _e('tickets.index.co_requester_more_label', ['count' => $ticket->coRequesterCount]) ?>">+<?= e($ticket->coRequesterCount) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($ticket->requesterDepartment !== null): ?>
                                            <div class="text-muted ticket-cell-meta-xs"><?= e($ticket->requesterDepartment) ?></div>
                                        <?php endif; ?>
                                    </td>

                                <?php elseif ($colKey === 'assignee'): ?>
                                    <td class="<?= trim($hiddenClass) ?>" data-col="assignee">
                                        <?= e($ticket->assignedAgentName ?? __('tickets.common.open_unassigned')) ?>
                                    </td>

                                <?php elseif ($colKey === 'created_at'): ?>
                                    <td class="text-mono ticket-cell-datetime<?= $hiddenClass ?>" data-col="created_at">
                                        <?= e(format_datetime($ticket->createdAt)) ?>
                                    </td>

                                <?php elseif ($colKey === 'updated_at'): ?>
                                    <td class="text-mono ticket-cell-datetime<?= $hiddenClass ?>" data-col="updated_at">
                                        <div><?= e(format_datetime($ticket->effectiveLastActivityAt())) ?></div>
                                        <?php if ($ticket->hasRecordedFollowUpActivity()): ?>
                                            <div class="text-muted ticket-cell-meta-xs">
                                                <?= $ticket->lastActivityIsRequester ? _e('tickets.index.author_requester') : _e('tickets.index.author_support') ?>: <?= e((string) $ticket->lastActivityAuthorName) ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-muted ticket-cell-meta-xs">
                                                <?= _e('tickets.index.created_prefix', ['date' => format_date($ticket->createdAt)]) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- .table-pagination-bar (views/partials/pagination.php) -->
    <?php
    if (!isset($pagination) || !$pagination instanceof \App\DTOs\PaginationDto) {
        $pagination = \App\DTOs\PaginationDto::create(
            requestedPage:  $currentPage,
            perPage:        $perPage,
            totalItems:     $totalFilteredCount,
            basePath:       '/tickets',
            queryParams:    $currentParams,
            defaultPerPage: 50,
        );
    }
    $paginationItemCount = count($tickets);
    require dirname(__DIR__) . '/partials/pagination.php';
    ?>
</section>
