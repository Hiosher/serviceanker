<?php
declare(strict_types=1);

/**
 * @var \App\DTOs\Csat\CsatMetricsDto $metrics
 * @var list<\App\Models\TicketFeedback> $feedbacks
 * @var int $totalFeedbacks
 * @var int $currentPage
 * @var int $totalPages
 * @var \App\DTOs\Csat\CsatReportFilterDto $filter
 * @var string $dateFromStr
 * @var string $dateToStr
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\ServiceCatalogItem> $catalogItems
 * @var list<\App\Models\User> $agents
 * @var \App\DTOs\Csat\CsatConfigurationDto $globalConfig
 * @var bool $canManage
 * @var bool|null $canManageSettings
 * @var string|null $activeTab
 */

$baseQuery = [
    'date_from'         => $dateFromStr,
    'date_to'           => $dateToStr,
    'service_center_id' => $filter->serviceCenterId !== null ? (string) $filter->serviceCenterId : '',
    'rating'            => $filter->rating !== null ? (string) $filter->rating : '',
    'catalog_item_id'   => $filter->catalogItemId !== null ? (string) $filter->catalogItemId : '',
    'agent_id'          => $filter->agentId !== null ? (string) $filter->agentId : '',
];
$canOpenCsatSettings = (!empty($canManageSettings) || !empty($canManage))
    && !is_revisor()
    && \App\Core\Session::hasPermission('system.settings');
$activeTab = (($activeTab ?? 'overview') === 'settings' && $canOpenCsatSettings) ? 'settings' : 'overview';
$canOpenReports = is_module_enabled(\App\Enums\SystemModule::REPORTING_CSAT)
    && (\App\Core\Session::hasPermission('report.view') || \App\Core\Session::hasPermission('audit.view'));
$csrfToken = e(\App\Core\Session::getCsrfToken());
?>
<div id="admin-csat-root">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= _e('reports.csat.toolbar.feedback_count', ['count' => (int) $totalFeedbacks]) ?></span>
        </div>
        <div class="page-toolbar-right action-group">
            <?php if ($canOpenReports): ?>
                <a href="/reports" class="btn btn-secondary btn-sm">
                    <?= svg_icon('download') ?> <?= _e('reports.csat.toolbar.report_export') ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canOpenCsatSettings): ?>
        <div class="orders-tabs-nav mb-lg">
            <a href="/admin/csat?tab=overview" class="orders-tab-link <?= $activeTab === 'overview' ? 'active' : '' ?>">
                <?= svg_icon('bar-chart') ?> <?= _e('reports.csat.tabs.overview') ?>
            </a>
            <a href="/admin/csat?tab=settings" class="orders-tab-link <?= $activeTab === 'settings' ? 'active' : '' ?>">
                <?= svg_icon('sliders') ?> <?= _e('reports.csat.tabs.settings') ?>
                <span class="badge <?= $globalConfig->enabled ? 'badge-success' : 'badge-neutral' ?>">
                    <?= $globalConfig->enabled ? _e('admin_settings.common.active') : _e('admin_settings.common.inactive') ?>
                </span>
            </a>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'settings' && $canOpenCsatSettings): ?>
        <div class="card mb-lg">
            <div class="card-body">
                <form method="post" action="/admin/csat/settings" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

                    <fieldset class="schema-fieldset mb-lg">
                        <legend><?= _e('admin_settings.csat.legend') ?></legend>

                        <div class="form-group">
                            <label class="adm-set-check-option">
                                <input type="checkbox" name="csat_enabled" value="1" <?= $globalConfig->enabled ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= _e('admin_settings.csat.enable_title') ?></strong><br>
                                    <span class="text-muted"><?= _e('admin_settings.csat.enable_desc') ?></span>
                                </span>
                            </label>
                        </div>

                        <div class="grid-two-col">
                            <div class="form-group">
                                <label for="token_validity_days"><?= _e('admin_settings.csat.token_validity_label') ?></label>
                                <input type="number" id="token_validity_days" name="token_validity_days" class="form-control"
                                       min="1" max="90" required value="<?= (int) $globalConfig->tokenValidityDays ?>">
                                <small class="form-hint"><?= _e('admin_settings.csat.token_validity_hint') ?></small>
                            </div>

                            <div class="form-group">
                                <label for="cooldown_days"><?= _e('admin_settings.csat.cooldown_label') ?></label>
                                <input type="number" id="cooldown_days" name="cooldown_days" class="form-control"
                                       min="0" max="365" required value="<?= (int) $globalConfig->cooldownDays ?>">
                                <small class="form-hint"><?= _e('admin_settings.csat.cooldown_hint') ?></small>
                            </div>
                        </div>

                        <div class="form-group adm-set-input-narrow">
                            <label for="default_sample_rate"><?= _e('admin_settings.csat.sample_rate_label') ?></label>
                            <input type="number" id="default_sample_rate" name="default_sample_rate" class="form-control"
                                   min="1" max="100" required value="<?= (int) $globalConfig->defaultSampleRate ?>">
                            <small class="form-hint"><?= _e('admin_settings.csat.sample_rate_hint') ?></small>
                        </div>

                        <div class="adm-set-note-box">
                            <strong><?= _e('admin_settings.csat.cascade_prefix') ?></strong>
                            <?= _e('admin_settings.csat.cascade_step1') ?> &bull;
                            <?= _e('admin_settings.csat.cascade_step2_prefix') ?> <a href="/admin/service-centers"><?= _e('admin_settings.csat.cascade_step2_link') ?></a> &bull;
                            <?= _e('admin_settings.csat.cascade_step3_prefix') ?> <a href="/admin/templates"><?= _e('admin_settings.csat.cascade_step3_link') ?></a>.
                        </div>
                    </fieldset>

                    <div class="flex-between">
                        <a href="/admin/csat?tab=overview" class="btn btn-outline"><?= _e('admin_settings.common.cancel') ?></a>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> <?= _e('admin_settings.csat.save_btn') ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php else: ?>
    <?php if (!$globalConfig->enabled): ?>
        <div class="adm-csat-disabled-banner mb-lg">
            <div class="adm-csat-disabled-content">
                <span class="adm-csat-disabled-icon"><?= svg_icon('warning', ['class' => 'adm-csat-icon-lg']) ?></span>
                <div class="adm-csat-disabled-text">
                    <strong><?= _e('reports.csat.disabled_banner.title') ?></strong>
                    <div class="adm-csat-disabled-sub">
                        <?= _e('reports.csat.disabled_banner.description') ?>
                    </div>
                </div>
                <?php if ($canOpenCsatSettings): ?>
                    <a href="/admin/csat?tab=settings" class="btn btn-sm btn-outline">
                        <?= _e('reports.csat.disabled_banner.activate') ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="grid-stats mb-lg">
        <div class="card stat-card">
            <div class="stat-label"><?= _e('reports.csat.stats.average_label') ?></div>
            <div class="stat-value adm-csat-avg-value">
                <?= e(format_number((float) $metrics->averageRating, 1)) ?>
                <span class="adm-csat-star-hero"><?= svg_icon('star-filled', ['class' => 'adm-csat-icon-md']) ?></span>
            </div>
            <div class="stat-meta"><?= _e('reports.csat.stats.average_meta') ?></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('reports.csat.stats.response_rate_label') ?></div>
            <div class="stat-value text-primary"><?= e(format_number((float) $metrics->responseRatePercent, 1)) ?>%</div>
            <div class="stat-meta"><?= _e('reports.csat.stats.response_rate_meta', [
                'responses' => format_number((int) $metrics->totalResponses),
                'invitations' => format_number((int) $metrics->totalInvitations),
            ]) ?></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('reports.csat.stats.positive_rate_label') ?></div>
            <div class="stat-value text-success"><?= e(format_number((float) $metrics->positiveRatePercent, 1)) ?>%</div>
            <div class="stat-meta"><?= _e('reports.csat.stats.positive_rate_meta') ?></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('reports.csat.stats.net_csat_label') ?></div>
            <div class="stat-value <?= $metrics->netCsatScore >= 0 ? 'text-success' : 'text-danger' ?>">
                <?= ($metrics->netCsatScore > 0 ? '+' : '') . e(format_number((float) $metrics->netCsatScore, 1)) ?>%
            </div>
            <div class="stat-meta"><?= _e('reports.csat.stats.net_csat_meta') ?></div>
        </div>
    </div>

    <div class="grid-two-col mb-lg">
        <div class="card">
            <div class="card-header">
                <h2><?= _e('reports.csat.breakdown.heading') ?></h2>
            </div>
            <div class="card-body">
                <div class="adm-csat-breakdown">
                    <?php for ($s = 5; $s >= 1; $s--): ?>
                        <?php
                        $count = (int) ($metrics->ratingBreakdown[$s] ?? 0);
                        $pct = $metrics->totalResponses > 0 ? round(($count / $metrics->totalResponses) * 100, 1) : 0.0;
                        ?>
                        <div class="adm-csat-breakdown-row">
                            <span class="adm-csat-star-label">
                                <?= (int) $s ?> <?= svg_icon('star-filled', ['class' => 'adm-csat-star-filled']) ?>
                            </span>
                            <div class="adm-csat-bar-track">
                                <div class="adm-csat-bar-fill" data-progress-width="<?= e((string) $pct) ?>"></div>
                            </div>
                            <span class="text-mono text-muted adm-csat-pct">
                                <?= e(format_number((float) $pct, 1)) ?>%
                            </span>
                            <span class="text-muted adm-csat-count">
                                (<?= e(format_number($count)) ?>)
                            </span>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><?= _e('reports.csat.filter.heading') ?></h2>
            </div>
            <div class="card-body">
                <form method="get" action="/admin/csat" class="form-stack">
                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="date_from"><?= _e('reports.csat.filter.date_from') ?></label>
                            <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e((string) $dateFromStr) ?>">
                        </div>
                        <div class="form-group mb-0">
                            <label for="date_to"><?= _e('reports.csat.filter.date_to') ?></label>
                            <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e((string) $dateToStr) ?>">
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="service_center_id"><?= _e('reports.csat.filter.service_center') ?></label>
                            <select id="service_center_id" name="service_center_id" class="form-control">
                                <option value=""><?= _e('reports.csat.filter.all_service_centers') ?></option>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= (int) $sc->id ?>" <?= $filter->serviceCenterId === $sc->id ? 'selected' : '' ?>>
                                        <?= e((string) $sc->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="rating"><?= _e('reports.csat.filter.rating') ?></label>
                            <select id="rating" name="rating" class="form-control">
                                <option value=""><?= _e('reports.csat.filter.all_stars') ?></option>
                                <option value="5" <?= $filter->rating === 5 ? 'selected' : '' ?>><?= _e('reports.csat.filter.stars_5') ?></option>
                                <option value="4" <?= $filter->rating === 4 ? 'selected' : '' ?>><?= _e('reports.csat.filter.stars_4') ?></option>
                                <option value="3" <?= $filter->rating === 3 ? 'selected' : '' ?>><?= _e('reports.csat.filter.stars_3') ?></option>
                                <option value="2" <?= $filter->rating === 2 ? 'selected' : '' ?>><?= _e('reports.csat.filter.stars_2') ?></option>
                                <option value="1" <?= $filter->rating === 1 ? 'selected' : '' ?>><?= _e('reports.csat.filter.stars_1') ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="catalog_item_id"><?= _e('reports.csat.filter.catalog_item') ?></label>
                            <select id="catalog_item_id" name="catalog_item_id" class="form-control">
                                <option value=""><?= _e('reports.csat.filter.all_catalog_items') ?></option>
                                <?php foreach ($catalogItems as $item): ?>
                                    <option value="<?= (int) $item->id ?>" <?= $filter->catalogItemId === $item->id ? 'selected' : '' ?>>
                                        <?= e((string) $item->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="agent_id"><?= _e('reports.csat.filter.agent') ?></label>
                            <select id="agent_id" name="agent_id" class="form-control">
                                <option value=""><?= _e('reports.csat.filter.all_agents') ?></option>
                                <?php foreach ($agents as $agent): ?>
                                    <option value="<?= (int) $agent->id ?>" <?= $filter->agentId === $agent->id ? 'selected' : '' ?>>
                                        <?= e((string) $agent->fullName()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="action-group">
                        <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search') ?> <?= _e('reports.csat.filter.submit') ?></button>
                        <a href="/admin/csat" class="btn btn-outline btn-sm"><?= _e('reports.csat.filter.reset') ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <h2><?= _e('reports.csat.table.heading', ['count' => format_number((int) $totalFeedbacks)]) ?></h2>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _e('reports.csat.table.col_date') ?></th>
                        <th><?= _e('reports.csat.table.col_ticket') ?></th>
                        <th><?= _e('reports.csat.table.col_service_center') ?></th>
                        <th><?= _e('reports.csat.table.col_service') ?></th>
                        <th><?= _e('reports.csat.table.col_agent') ?></th>
                        <th><?= _e('reports.csat.table.col_rating') ?></th>
                        <th><?= _e('reports.csat.table.col_comment') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($feedbacks === []): ?>
                        <tr>
                            <td colspan="7" class="empty-cell">
                                <?= _e('reports.csat.table.empty') ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($feedbacks as $fb): ?>
                            <tr>
                                <td class="text-mono adm-csat-date-cell">
                                    <?php if ($fb->submittedAt !== null): ?>
                                        <?= e(format_datetime($fb->submittedAt)) ?>
                                    <?php else: ?>
                                        <span class="text-muted" title="<?= _e('reports.csat.table.invited_on_title', ['date' => format_date($fb->createdAt)]) ?>"><?= _e('reports.csat.table.pending') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/tickets/<?= (int) $fb->ticketId ?>" class="text-mono fw-bold">
                                        <?= e((string) ($fb->ticketNumber ?? '#' . $fb->ticketId)) ?>
                                    </a>
                                    <?php if ($fb->ticketTitle !== null): ?>
                                        <div class="text-muted adm-csat-ticket-title">
                                            <?= e((string) $fb->ticketTitle) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral">
                                        <?= e((string) ($fb->serviceCenterName ?? '–')) ?>
                                    </span>
                                </td>
                                <td class="adm-csat-meta-cell">
                                    <?= e((string) ($fb->catalogItemName ?? __('reports.csat.table.direct_submission'))) ?>
                                </td>
                                <td class="adm-csat-meta-cell">
                                    <?= e((string) ($fb->agentName ?? __('reports.csat.table.unassigned'))) ?>
                                </td>
                                <td class="adm-csat-stars-cell">
                                    <?php if ($fb->rating !== null): ?>
                                        <span class="adm-csat-stars-inline" title="<?= _e('reports.csat.table.stars_title', ['rating' => (int) $fb->rating]) ?>">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <?= svg_icon($i <= $fb->rating ? 'star-filled' : 'star', [
                                                    'class' => $i <= $fb->rating ? 'adm-csat-star-filled' : 'adm-csat-star-empty',
                                                ]) ?>
                                            <?php endfor; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('reports.csat.table.open_badge') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="adm-csat-comment-cell">
                                    <?php if ($fb->comment !== null && $fb->comment !== ''): ?>
                                        <span title="<?= e((string) $fb->comment) ?>"><?= _e('reports.csat.table.comment_quoted', ['comment' => (string) $fb->comment]) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">–</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="adm-csat-pagination flex-between">
                <div class="text-muted adm-csat-page-info">
                    <?= _e('reports.csat.pagination.page_info', ['current' => (int) $currentPage, 'total' => (int) $totalPages]) ?>
                </div>
                <div class="action-group">
                    <?php if ($currentPage > 1): ?>
                        <?php $prevUrl = '?' . http_build_query(array_merge(['page' => $currentPage - 1], $baseQuery)); ?>
                        <a href="<?= e($prevUrl) ?>" class="btn btn-outline btn-sm">
                            <?= svg_icon('chevron-left') ?> <?= _e('reports.csat.pagination.previous') ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($currentPage < $totalPages): ?>
                        <?php $nextUrl = '?' . http_build_query(array_merge(['page' => $currentPage + 1], $baseQuery)); ?>
                        <a href="<?= e($nextUrl) ?>" class="btn btn-outline btn-sm">
                            <?= _e('reports.csat.pagination.next') ?> <?= svg_icon('chevron-right') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
