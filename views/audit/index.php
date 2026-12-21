<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\AuditLog> $logs
 * @var list<string> $entityTypes
 * @var list<string> $actions
 * @var list<\App\Models\User>|null $actors
 * @var int $totalCount
 * @var int|null $filteredCount
 * @var \App\DTOs\AuditLogFilterDto $filter
 * @var int|null $currentPage
 * @var int|null $totalPages
 * @var array<int, string>|null $entityLinks
 */
$canViewIp = \App\Core\Session::hasPermission('audit.view_ip');
$actors = $actors ?? [];
$filteredCount = $filteredCount ?? count($logs);
$currentPage = $currentPage ?? 1;
$totalPages = $totalPages ?? 1;
$entityLinks = $entityLinks ?? [];

$hasActiveFilters = !empty($filter->entityType)
    || !empty($filter->action)
    || $filter->actorUserId !== null
    || $filter->entityId !== null
    || !empty($filter->dateFrom)
    || !empty($filter->dateTo)
    || !empty($filter->searchQuery)
    || ($filter->limit !== 100);

$buildQuery = static function (array $overrides = []) use ($filter): string {
    $params = [
        'entity_type'   => $filter->entityType,
        'action'        => $filter->action,
        'actor_user_id' => $filter->actorUserId,
        'entity_id'     => $filter->entityId,
        'date_from'     => $filter->dateFrom,
        'date_to'       => $filter->dateTo,
        'q'             => $filter->searchQuery,
        'limit'         => $filter->limit !== 100 ? $filter->limit : null,
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = $v;
    }
    $clean = array_filter($params, static fn($v): bool => $v !== null && $v !== '' && $v !== 0);
    return $clean !== [] ? ('?' . http_build_query($clean)) : '';
};

$exportQuery = $buildQuery(['limit' => null, 'page' => null]);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <span class="badge badge-neutral"><?= _e('reports.audit.toolbar.entries_count', ['count' => (int) $filteredCount]) ?></span>
        <?php if ($filteredCount !== $totalCount): ?>
            <span class="text-muted text-sm"><?= _e('reports.audit.toolbar.of_total', ['total' => format_number((int) $totalCount)]) ?></span>
        <?php endif; ?>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/audit/export<?= e($exportQuery) ?>" class="btn btn-primary btn-sm">
            <?= svg_icon('download') ?> <?= _e('reports.audit.toolbar.export_csv_filtered') ?>
        </a>
    </div>
</div>

<section class="card filter-card mb-lg">
    <form method="get" action="/audit" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="audit_q"><?= _e('reports.audit.filter.search') ?></label>
            <input type="text" id="audit_q" name="q" class="form-control form-control-sm"
                   value="<?= e((string) ($filter->searchQuery ?? '')) ?>"
                   placeholder="<?= _e('reports.audit.filter.search_ph') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="entity_type"><?= _e('reports.audit.filter.entity_type') ?></label>
            <select name="entity_type" id="entity_type" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('reports.audit.filter.all_entities') ?></option>
                <?php foreach ($entityTypes as $type): ?>
                    <option value="<?= e($type) ?>" <?= $filter->entityType === $type ? 'selected' : '' ?>>
                        <?= e($type) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="entity_id"><?= _e('reports.audit.filter.entity_id') ?></label>
            <input type="number" min="1" id="entity_id" name="entity_id" class="form-control form-control-sm"
                   value="<?= $filter->entityId !== null ? e($filter->entityId) : '' ?>"
                   placeholder="#ID">
        </div>

        <div class="form-group filter-field">
            <label for="action"><?= _e('reports.audit.filter.action') ?></label>
            <select name="action" id="action" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('reports.audit.filter.all_actions') ?></option>
                <?php foreach ($actions as $act): ?>
                    <option value="<?= e($act) ?>" <?= $filter->action === $act ? 'selected' : '' ?>>
                        <?= e($act) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if (!empty($actors)): ?>
            <div class="form-group filter-field">
                <label for="actor_user_id"><?= _e('reports.audit.filter.actor') ?></label>
                <select name="actor_user_id" id="actor_user_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('reports.audit.filter.all_actors') ?></option>
                    <?php foreach ($actors as $actor): ?>
                        <option value="<?= e($actor->id) ?>" <?= $filter->actorUserId === $actor->id ? 'selected' : '' ?>>
                            <?= e($actor->fullName()) ?> (@<?= e($actor->username) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="form-group filter-field">
            <label for="date_from"><?= _e('reports.audit.filter.date_from') ?></label>
            <input type="date" id="date_from" name="date_from" class="form-control form-control-sm"
                   value="<?= e((string) ($filter->dateFrom ?? '')) ?>">
        </div>

        <div class="form-group filter-field">
            <label for="date_to"><?= _e('reports.audit.filter.date_to') ?></label>
            <input type="date" id="date_to" name="date_to" class="form-control form-control-sm"
                   value="<?= e((string) ($filter->dateTo ?? '')) ?>">
        </div>

        <div class="form-group filter-field">
            <label for="limit"><?= _e('reports.audit.filter.limit') ?></label>
            <select name="limit" id="limit" class="form-control form-control-sm" data-submit-on-change="true">
                <?php foreach ([50, 100, 250, 500] as $lim): ?>
                    <option value="<?= e($lim) ?>" <?= $filter->limit === $lim ? 'selected' : '' ?>>
                        <?= e($lim) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('reports.audit.filter.submit') ?></button>
            <?php if ($hasActiveFilters): ?>
                <a href="/audit" class="btn btn-outline btn-sm"><?= _e('reports.audit.filter.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="card">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('reports.audit.table.col_id') ?></th>
                    <th><?= _e('reports.audit.table.col_timestamp') ?></th>
                    <th><?= _e('reports.audit.table.col_actor') ?></th>
                    <th><?= _e('reports.audit.table.col_entity') ?></th>
                    <th><?= _e('reports.audit.table.col_action') ?></th>
                    <th><?= _e('reports.audit.table.col_old_value') ?></th>
                    <th><?= _e('reports.audit.table.col_new_value') ?></th>
                    <th><?= _e('reports.audit.table.col_ip_client') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($logs === []): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-lg"><?= _e('reports.audit.table.empty') ?></td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($logs as $log): ?>
                    <?php $drillUrl = $entityLinks[$log->id] ?? null; ?>
                    <tr>
                        <td class="text-mono">#<?= e($log->id) ?></td>
                        <td class="text-mono">
                            <div><?= e(format_datetime($log->createdAt, true)) ?></div>
                        </td>
                        <td>
                            <?php if ($log->actorUsername !== null): ?>
                                <strong><?= e($log->actorFullName ?? $log->actorUsername) ?></strong>
                                <div class="text-muted">@<?= e($log->actorUsername) ?> (<?= _e('reports.audit.table.actor_id', ['id' => (string) $log->actorUserId]) ?>)</div>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= _e('reports.audit.table.system_cli') ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-neutral"><?= e($log->entityType) ?></span>
                            <?php if ($drillUrl !== null): ?>
                                <a href="<?= safe_href($drillUrl) ?>" class="text-mono fw-bold">#<?= e($log->entityId) ?></a>
                            <?php else: ?>
                                <span class="text-mono">#<?= e($log->entityId) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><code><?= e($log->action) ?></code></td>
                        <td>
                            <?php if ($log->oldValues !== null): ?>
                                <pre class="json-preview"><?= e((string) json_encode($log->oldValues, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            <?php else: ?>
                                <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($log->newValues !== null): ?>
                                <pre class="json-preview"><?= e((string) json_encode($log->newValues, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            <?php else: ?>
                                <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($canViewIp): ?>
                                <div class="text-mono"><?= e($log->ipAddress ?? '–') ?></div>
                            <?php else: ?>
                                <div class="text-muted small"><em><?= _e('reports.audit.table.ip_hidden') ?></em></div>
                            <?php endif; ?>
                            <small class="text-muted"><?= e($log->userAgent ?? '') ?></small>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="card-body flex-between">
            <span class="text-muted text-sm">
                <?= _e('reports.audit.pagination.page_of', ['page' => $currentPage, 'pages' => $totalPages]) ?>
            </span>
            <div class="action-group">
                <?php if ($currentPage > 1): ?>
                    <a href="/audit<?= e($buildQuery(['page' => $currentPage - 1])) ?>" class="btn btn-outline btn-sm">
                        <?= svg_icon('chevron-left') ?> <?= _e('reports.audit.pagination.prev') ?>
                    </a>
                <?php endif; ?>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="/audit<?= e($buildQuery(['page' => $currentPage + 1])) ?>" class="btn btn-outline btn-sm">
                        <?= _e('reports.audit.pagination.next') ?> <?= svg_icon('chevron-right') ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
