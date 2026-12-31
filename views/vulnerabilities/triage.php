<?php
declare(strict_types=1);
/**
 * @var \App\DTOs\Vulnerability\AdvisoryTriageFilterDto $filter
 * @var list<\App\Models\VulnerabilityAdvisory> $advisories
 * @var array<int, list<\App\Models\VulnerabilityAdvisoryProduct>> $productsMap
 * @var int $totalAdvisories
 * @var int $totalPages
 * @var list<\App\DTOs\Vulnerability\AdvisoryVendorGroupDto> $vendorGroups
 * @var list<\App\Models\VulnerabilityExclusionRule> $exclusionRules
 * @var array{total: int, active: int, due_soon: int, expired: int, disabled: int} $exclusionSummary
 * @var \App\Models\VulnerabilityExclusionRule|null $editRule
 * @var list<string> $sourceTypes
 * @var array{reopened: int, unconfirmed_affected: int} $quickBadges
 * @var \App\Models\VulnerabilityCorrelationRun|null $latestCorrelationRun
 * @var string $triageStatus
 * @var bool $onlyMatches
 * @var bool $onlyKev
 * @var string $search
 * @var list<\App\Enums\VulnerabilitySeverity> $severities
 * @var list<\App\Enums\VulnerabilityAdvisoryTriageStatus> $triageStatuses
 * @var list<\App\Enums\VulnerabilityExclusionMatchScope> $exclusionScopes
 * @var bool $canTriage
 * @var \DateTimeImmutable $nowUtc
 */
$filter = $filter ?? new \App\DTOs\Vulnerability\AdvisoryTriageFilterDto(triageStatus: $triageStatus !== '' ? $triageStatus : null, matchFilter: $onlyMatches ? 'with_matches' : 'all', onlyKev: $onlyKev, search: $search !== '' ? $search : null, viewMode: 'list');
$productsMap = $productsMap ?? [];
$totalPages = $totalPages ?? 1;
$vendorGroups = $vendorGroups ?? [];
$exclusionRules = $exclusionRules ?? [];
$exclusionSummary = $exclusionSummary ?? ['total' => 0, 'active' => 0, 'due_soon' => 0, 'expired' => 0, 'disabled' => 0, 'conflicts' => 0];
$editRule = $editRule ?? null;
$sourceTypes = $sourceTypes ?? [];
$quickBadges = $quickBadges ?? ['reopened' => 0, 'unconfirmed_affected' => 0];
$latestCorrelationRun = $latestCorrelationRun ?? null;
$exclusionScopes = $exclusionScopes ?? \App\Enums\VulnerabilityExclusionMatchScope::cases();
$nowUtc = $nowUtc ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

$isTriageAutoPerPage = isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->isAutoActive;
$buildQuery = static function (array $overrides = []) use ($filter, $isTriageAutoPerPage): string {
    $params = [
        'view'          => $filter->viewMode,
        'triage_status' => $filter->triageStatus ?? '',
        'source_type'   => $filter->sourceType ?? '',
        'severity'      => $filter->severity ?? '',
        'match_filter'  => $filter->matchFilter,
        'only_kev'      => $filter->onlyKev ? '1' : '',
        'vendor'        => $filter->vendorNorm ?? '',
        'product'       => $filter->productNorm ?? '',
        'unmapped'      => $filter->unmappedOnly ? '1' : '',
        'q'             => $filter->search ?? '',
        'per_page'      => $isTriageAutoPerPage ? '' : (string) $filter->perPage,
        'page'          => (string) $filter->page,
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (string) $v;
    }
    $clean = [];
    foreach ($params as $k => $v) {
        if ($k === 'triage_status' || $v !== '') {
            if ($k === 'page' && $v === '1') {
                continue;
            }
            if ($k === 'per_page' && $v === 'auto') {
                continue;
            }
            if ($k === 'match_filter' && $v === 'all') {
                continue;
            }
            $clean[$k] = $v;
        }
    }
    return '/vulnerabilities/triage?' . http_build_query($clean);
};

$bulkStatuses = [
    \App\Enums\VulnerabilityAdvisoryTriageStatus::NOT_AFFECTED,
    \App\Enums\VulnerabilityAdvisoryTriageStatus::MONITORING,
    \App\Enums\VulnerabilityAdvisoryTriageStatus::PENDING,
];
?>
<div id="vulnerability-triage-root">
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
        <a href="<?= e($buildQuery(['view' => 'grouped', 'vendor' => '', 'product' => '', 'unmapped' => '', 'page' => '1'])) ?>" class="btn <?= $filter->viewMode === 'grouped' ? 'btn-secondary' : 'btn-outline' ?> btn-sm">
            <?= svg_icon('layers') ?> <?= _e('vulnerabilities.triage.tab_grouped') ?>
        </a>
        <a href="<?= e($buildQuery(['view' => 'list', 'page' => '1'])) ?>" class="btn <?= $filter->viewMode === 'list' ? 'btn-secondary' : 'btn-outline' ?> btn-sm">
            <?= svg_icon('list') ?> <?= _e('vulnerabilities.triage.tab_list') ?>
        </a>
        <a href="/vulnerabilities/triage?view=exclusions" class="btn <?= $filter->viewMode === 'exclusions' ? 'btn-secondary' : 'btn-outline' ?> btn-sm">
            <?= svg_icon('ban') ?> <?= _e('vulnerabilities.triage.tab_exclusions', ['count' => $exclusionSummary['total']]) ?>
            <?php if ($exclusionSummary['expired'] > 0): ?>
                <span class="badge badge-danger"><?= (int) $exclusionSummary['expired'] ?></span>
            <?php elseif ($exclusionSummary['due_soon'] > 0): ?>
                <span class="badge badge-warning"><?= (int) $exclusionSummary['due_soon'] ?></span>
            <?php endif; ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($quickBadges['reopened'] > 0): ?>
            <a href="/vulnerabilities/triage?view=list&amp;triage_status=pending&amp;match_filter=reopened" class="btn btn-outline btn-sm">
                <?= svg_icon('warning') ?> <?= _e('vulnerabilities.triage.quick_reopened', ['count' => $quickBadges['reopened']]) ?>
            </a>
        <?php endif; ?>
        <?php if ($quickBadges['unconfirmed_affected'] > 0): ?>
            <a href="/vulnerabilities/triage?view=list&amp;triage_status=affected&amp;match_filter=unconfirmed_affected" class="btn btn-outline btn-sm">
                <?= svg_icon('layers') ?> <?= _e('vulnerabilities.triage.quick_unconfirmed_affected', ['count' => $quickBadges['unconfirmed_affected']]) ?>
            </a>
        <?php endif; ?>
        <?php if ($canTriage): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-recorrelate-inventory">
                <?= svg_icon('refresh') ?> <?= _e('vulnerabilities.recorrelate.btn_open_modal') ?>
            </button>
        <?php endif; ?>
        <span class="badge badge-neutral"><?= _e('vulnerabilities.triage.count_badge', ['count' => $totalAdvisories]) ?></span>
    </div>
</div>

<?php if ($exclusionSummary['expired'] > 0 || $exclusionSummary['due_soon'] > 0 || ($exclusionSummary['conflicts'] ?? 0) > 0): ?>
<div class="alert alert-warning mb-lg flex-between" role="status">
    <div>
        <?= svg_icon('warning') ?>
        <?php if (($exclusionSummary['conflicts'] ?? 0) > 0): ?>
            <strong><?= _e('vulnerabilities.exclusions.banner_conflicts', ['count' => (int) $exclusionSummary['conflicts']]) ?></strong>
        <?php endif; ?>
        <?php if ($exclusionSummary['expired'] > 0): ?>
            <strong><?= _e('vulnerabilities.exclusions.banner_expired', ['count' => $exclusionSummary['expired']]) ?></strong>
        <?php endif; ?>
        <?php if ($exclusionSummary['due_soon'] > 0): ?>
            <span><?= _e('vulnerabilities.exclusions.banner_due_soon', ['count' => $exclusionSummary['due_soon']]) ?></span>
        <?php endif; ?>
    </div>
    <?php if ($filter->viewMode !== 'exclusions'): ?>
        <a href="/vulnerabilities/triage?view=exclusions" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.exclusions.btn_open_review') ?></a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($filter->viewMode !== 'exclusions'): ?>
<div class="card filter-card mb-lg">
    <form method="get" action="/vulnerabilities/triage" class="filter-bar">
        <input type="hidden" name="view" value="<?= e($filter->viewMode) ?>">
        <?php if ($filter->vendorNorm !== null): ?>
            <input type="hidden" name="vendor" value="<?= e($filter->vendorNorm) ?>">
        <?php endif; ?>
        <?php if ($filter->productNorm !== null): ?>
            <input type="hidden" name="product" value="<?= e($filter->productNorm) ?>">
        <?php endif; ?>
        <?php if ($filter->unmappedOnly): ?>
            <input type="hidden" name="unmapped" value="1">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="tr-q"><?= _e('vulnerabilities.filter.search') ?></label>
            <input type="text" id="tr-q" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="<?= _e('vulnerabilities.triage.search_ph') ?>">
        </div>
        <div class="form-group filter-field">
            <label for="tr-status"><?= _e('vulnerabilities.triage.col_triage_status') ?></label>
            <select id="tr-status" name="triage_status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('vulnerabilities.filter.all') ?></option>
                <?php foreach ($triageStatuses as $ts): ?>
                    <option value="<?= e($ts->value) ?>" <?= $triageStatus === $ts->value ? 'selected' : '' ?>><?= e($ts->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-field">
            <label for="tr-src"><?= _e('vulnerabilities.advisory.vendor_source') ?></label>
            <select id="tr-src" name="source_type" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('vulnerabilities.filter.all') ?></option>
                <?php foreach ($sourceTypes as $st): ?>
                    <option value="<?= e($st) ?>" <?= $filter->sourceType === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-field">
            <label for="tr-sev"><?= _e('vulnerabilities.triage.col_severity') ?></label>
            <select id="tr-sev" name="severity" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('vulnerabilities.filter.all') ?></option>
                <?php foreach ($severities as $sev): ?>
                    <option value="<?= e($sev->value) ?>" <?= $filter->severity === $sev->value ? 'selected' : '' ?>><?= e($sev->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-field">
            <label for="tr-match"><?= _e('vulnerabilities.triage.col_matches') ?></label>
            <select id="tr-match" name="match_filter" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="all" <?= $filter->matchFilter === 'all' ? 'selected' : '' ?>><?= _e('vulnerabilities.filter.all') ?></option>
                <option value="with_matches" <?= $filter->matchFilter === 'with_matches' ? 'selected' : '' ?>><?= _e('vulnerabilities.triage.match_with') ?></option>
                <option value="without_matches" <?= $filter->matchFilter === 'without_matches' ? 'selected' : '' ?>><?= _e('vulnerabilities.triage.match_without') ?></option>
                <option value="reopened" <?= $filter->matchFilter === 'reopened' ? 'selected' : '' ?>><?= _e('vulnerabilities.triage.match_reopened') ?></option>
                <option value="unconfirmed_affected" <?= $filter->matchFilter === 'unconfirmed_affected' ? 'selected' : '' ?>><?= _e('vulnerabilities.triage.match_unconfirmed_affected') ?></option>
            </select>
        </div>
        <?php if ($filter->viewMode === 'list'): ?>
        <div class="form-group filter-field">
            <label for="tr-pp"><?= _e('vulnerabilities.triage.per_page') ?></label>
            <select id="tr-pp" name="per_page" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="auto" <?= $isTriageAutoPerPage ? 'selected' : '' ?>>
                    <?= $isTriageAutoPerPage ? _e('common.pagination.auto_active', ['count' => $filter->perPage]) : _e('common.pagination.auto') ?>
                </option>
                <?php foreach ([25, 50, 100] as $pp): ?>
                    <option value="<?= $pp ?>" <?= !$isTriageAutoPerPage && $filter->perPage === $pp ? 'selected' : '' ?>><?= $pp ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="form-group filter-field">
            <label class="checkbox-label">
                <input type="checkbox" name="only_kev" value="1" <?= $onlyKev ? 'checked' : '' ?> data-submit-on-change="true">
                <?= _e('vulnerabilities.filter.only_kev') ?>
            </label>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('vulnerabilities.filter.btn_apply') ?></button>
            <a href="/vulnerabilities/triage?view=<?= e($filter->viewMode) ?>" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.filter.btn_reset') ?></a>
        </div>
    </form>
</div>

<?php if ($filter->vendorNorm !== null || $filter->productNorm !== null || $filter->unmappedOnly): ?>
<div class="action-group mb-sm">
    <span class="badge badge-info">
        <?php if ($filter->unmappedOnly): ?>
            <?= _e('vulnerabilities.triage.unmapped_bucket') ?>
        <?php elseif ($filter->vendorNorm !== null && $filter->productNorm !== null): ?>
            <?= e($filter->vendorNorm . ' / ' . $filter->productNorm) ?>
        <?php elseif ($filter->vendorNorm !== null): ?>
            <?= _e('vulnerabilities.triage.col_vendor') ?>: <?= e($filter->vendorNorm) ?>
        <?php else: ?>
            <?= _e('vulnerabilities.triage.col_product') ?>: <?= e((string) $filter->productNorm) ?>
        <?php endif; ?>
    </span>
    <a href="<?= e($buildQuery(['vendor' => '', 'product' => '', 'unmapped' => '', 'page' => '1'])) ?>" class="btn btn-outline btn-xs"><?= svg_icon('x') ?> <?= _e('vulnerabilities.triage.clear_group_filter') ?></a>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($filter->viewMode === 'grouped'): ?>
    <?php if (empty($vendorGroups)): ?>
        <div class="card">
            <div class="card-body empty-cell"><?= _e('vulnerabilities.triage.empty') ?></div>
        </div>
    <?php else: ?>
        <div class="form-stack">
            <?php foreach ($vendorGroups as $vg): ?>
                <?php
                $displayVendor = $vg->isUnmappedBucket
                    ? __('vulnerabilities.triage.unmapped_bucket')
                    : $vg->vendorDisplay;
                $drillUrl = $vg->isUnmappedBucket
                    ? $buildQuery(['view' => 'list', 'unmapped' => '1', 'vendor' => '', 'product' => '', 'page' => '1'])
                    : $buildQuery(['view' => 'list', 'vendor' => (string) ($vg->vendorNorm ?? ''), 'product' => '', 'unmapped' => '', 'page' => '1']);
                ?>
                <details class="card vuln-vendor-group">
                    <summary class="card-header flex-between vuln-vendor-summary">
                        <div class="action-group">
                            <?= svg_icon($vg->isUnmappedBucket ? 'package' : 'layers') ?>
                            <span class="text-bold"><?= e($displayVendor) ?></span>
                            <span class="badge badge-neutral"><?= _e('vulnerabilities.triage.count_badge', ['count' => $vg->advisoryCount]) ?></span>
                            <span class="badge <?= e($vg->maxSeverity->badgeClass()) ?>"><?= e($vg->maxSeverity->label()) ?></span>
                            <?php if ($vg->kevCount > 0): ?>
                                <span class="badge badge-danger">KEV: <?= (int) $vg->kevCount ?></span>
                            <?php endif; ?>
                            <?php if ($vg->matchedCount > 0): ?>
                                <span class="badge badge-warning"><?= _e('vulnerabilities.triage.matches_badge', ['count' => $vg->matchedCount]) ?></span>
                            <?php endif; ?>
                            <?php if ($vg->coveredByExclusionRuleId !== null): ?>
                                <span class="badge badge-success"><?= _e('vulnerabilities.exclusions.badge_covered') ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="action-group" data-stop-propagation="true">
                            <a href="<?= e($drillUrl) ?>" class="btn btn-outline btn-xs"><?= svg_icon('eye') ?> <?= _e('vulnerabilities.triage.btn_show_list') ?></a>
                            <?php if ($canTriage && $vg->unmatchedCount > 0): ?>
                                <button type="button"
                                        class="btn btn-secondary btn-xs"
                                        data-bulk-group-open="true"
                                        data-vendor-norm="<?= e($vg->vendorNorm ?? '') ?>"
                                        data-vendor-display="<?= e($displayVendor) ?>"
                                        data-product-norm=""
                                        data-product-display=""
                                        data-unmapped="<?= $vg->isUnmappedBucket ? '1' : '0' ?>"
                                        data-count="<?= (int) $vg->advisoryCount ?>"
                                        data-matched-count="<?= (int) $vg->matchedCount ?>">
                                    <?= svg_icon('ban') ?> <?= _e('vulnerabilities.triage.btn_bulk_vendor') ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </summary>
                    <?php if (!$vg->isUnmappedBucket && !empty($vg->products)): ?>
                        <?php $vgFsKey = 'vuln_triage_vendor_' . substr(md5((string) ($vg->vendorNorm ?? $vg->vendorDisplay)), 0, 12); ?>
                        <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="<?= e($vgFsKey) ?>" data-fs-title="<?= e($vg->vendorDisplay) ?>">
                        <div class="table-responsive">
                            <table class="table table-hover mb-none">
                                <thead>
                                    <tr>
                                        <th><?= _e('vulnerabilities.triage.col_product') ?></th>
                                        <th><?= _e('vulnerabilities.triage.col_count') ?></th>
                                        <th>CISA KEV</th>
                                        <th><?= _e('vulnerabilities.triage.col_matches') ?></th>
                                        <th><?= _e('vulnerabilities.triage.col_severity') ?></th>
                                        <th><?= _e('vulnerabilities.common.actions') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($vg->products as $pg): ?>
                                        <?php
                                        $prodDrillUrl = $buildQuery([
                                            'view'     => 'list',
                                            'vendor'   => (string) ($pg->vendorNorm ?? ''),
                                            'product'  => $pg->productNorm,
                                            'unmapped' => '',
                                            'page'     => '1',
                                        ]);
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="text-bold"><?= e($pg->productDisplay) ?></span>
                                                <?php if ($pg->coveredByExclusionRuleId !== null): ?>
                                                    <span class="badge badge-success"><?= _e('vulnerabilities.exclusions.badge_covered') ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge badge-neutral"><?= (int) $pg->advisoryCount ?></span></td>
                                            <td>
                                                <?php if ($pg->kevCount > 0): ?>
                                                    <span class="badge badge-danger"><?= (int) $pg->kevCount ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted text-sm">0</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= $pg->matchedCount > 0 ? 'badge-warning' : 'badge-neutral' ?>"><?= (int) $pg->matchedCount ?></span>
                                            </td>
                                            <td><span class="badge <?= e($pg->maxSeverity->badgeClass()) ?>"><?= e($pg->maxSeverity->label()) ?></span></td>
                                            <td>
                                                <div class="action-group">
                                                <a href="<?= e($prodDrillUrl) ?>" class="btn btn-outline btn-xs"><?= svg_icon('eye') ?> <?= _e('vulnerabilities.triage.btn_show_list') ?></a>
                                                <?php if ($canTriage && $pg->unmatchedCount > 0): ?>
                                                    <button type="button"
                                                            class="btn btn-secondary btn-xs"
                                                            data-bulk-group-open="true"
                                                            data-vendor-norm="<?= e($pg->vendorNorm ?? '') ?>"
                                                            data-vendor-display="<?= e($pg->vendorDisplay) ?>"
                                                            data-product-norm="<?= e($pg->productNorm) ?>"
                                                            data-product-display="<?= e($pg->productDisplay) ?>"
                                                            data-unmapped="0"
                                                            data-count="<?= (int) $pg->advisoryCount ?>"
                                                            data-matched-count="<?= (int) $pg->matchedCount ?>">
                                                        <?= svg_icon('ban') ?> <?= _e('vulnerabilities.triage.btn_bulk_product') ?>
                                                    </button>
                                                <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php
                        $tableFooterTotal = count($vg->products);
                        $tableFooterKey = $vgFsKey;
                        require __DIR__ . '/../partials/table_footer.php';
                        ?>
                        </div>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($canTriage): ?>
    <div id="modal-bulk-triage" class="app-modal-overlay" data-modal-overlay="true">
        <div class="app-modal-dialog">
            <div class="flex-between mb-lg">
                <h3 class="mt-none mb-none"><?= _e('vulnerabilities.triage.bulk_modal_title') ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-bulk-triage" aria-label="<?= _e('vulnerabilities.common.close') ?>"><?= svg_icon('x') ?></button>
            </div>
            <form method="post" action="/vulnerabilities/triage/bulk" class="form-stack" data-vuln-bulk-modal-form="true">
                <?= \App\Core\Csrf::tokenField() ?>
                <input type="hidden" name="return_view" value="grouped">
                <input type="hidden" name="vendor_norm" id="bulk_vendor_norm" value="">
                <input type="hidden" name="product_norm" id="bulk_product_norm" value="">
                <input type="hidden" name="vendor_display" id="bulk_vendor_display" value="">
                <input type="hidden" name="product_display" id="bulk_product_display" value="">
                <input type="hidden" name="unmapped_only" id="bulk_unmapped_only" value="0">
                <input type="hidden" name="filter_triage_status" value="<?= e($triageStatus) ?>">
                <input type="hidden" name="filter_source_type" value="<?= e($filter->sourceType ?? '') ?>">
                <input type="hidden" name="filter_severity" value="<?= e($filter->severity ?? '') ?>">
                <input type="hidden" name="filter_only_kev" value="<?= $onlyKev ? '1' : '0' ?>">

                <div class="text-bold" id="bulk-triage-target-summary"></div>
                <div class="alert alert-warning is-hidden" id="bulk-triage-match-warning" role="status"></div>

                <div class="form-group mb-none">
                    <label for="bulk_target_status"><?= _e('vulnerabilities.triage.col_triage_status') ?> *</label>
                    <select id="bulk_target_status" name="target_status" class="form-control" required data-bulk-status-select="true">
                        <?php foreach ($bulkStatuses as $bs): ?>
                            <option value="<?= e($bs->value) ?>"><?= e($bs->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none">
                    <label for="bulk_rationale"><?= _e('vulnerabilities.advisory.rationale_label') ?> *</label>
                    <textarea id="bulk_rationale" name="rationale" class="form-control" rows="3" required minlength="10" placeholder="<?= _e('vulnerabilities.triage.bulk_rationale_ph') ?>"></textarea>
                    <div class="text-muted text-sm"><?= _e('vulnerabilities.triage.bulk_rationale_hint') ?></div>
                </div>

                <div class="action-group" data-bulk-multi-wrap="true">
                    <label class="checkbox-label">
                        <input type="checkbox" name="include_multi_product" value="1">
                        <?= _e('vulnerabilities.triage.bulk_include_multi') ?>
                    </label>
                </div>

                <div class="form-stack" data-bulk-exclusion-section="true">
                    <label class="checkbox-label">
                        <input type="checkbox" name="create_exclusion_rule" value="1" data-bulk-create-rule-toggle="true">
                        <?= _e('vulnerabilities.triage.bulk_create_rule_label') ?>
                    </label>
                    <div class="form-stack is-hidden" data-bulk-rule-fields="true">
                        <div class="form-group mb-none">
                            <label for="bulk_rule_name"><?= _e('vulnerabilities.exclusions.col_name') ?></label>
                            <input type="text" id="bulk_rule_name" name="exclusion_rule_name" class="form-control">
                        </div>
                        <div class="grid-two-col">
                            <div class="form-group mb-none">
                                <label for="bulk_review_days"><?= _e('vulnerabilities.exclusions.review_interval') ?> *</label>
                                <select id="bulk_review_days" name="review_interval_days" class="form-control">
                                    <option value="90"><?= _e('vulnerabilities.exclusions.interval_90') ?></option>
                                    <option value="180"><?= _e('vulnerabilities.exclusions.interval_180') ?></option>
                                    <option value="365" selected><?= _e('vulnerabilities.exclusions.interval_365') ?></option>
                                    <option value="730"><?= _e('vulnerabilities.exclusions.interval_730') ?></option>
                                </select>
                            </div>
                            <div class="form-group mb-none">
                                <label for="bulk_review_due"><?= _e('vulnerabilities.exclusions.review_due_custom') ?></label>
                                <input type="date" id="bulk_review_due" name="review_due_at" class="form-control">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-actions-end">
                    <button type="button" class="btn btn-outline" data-modal-close="modal-bulk-triage"><?= _e('vulnerabilities.common.cancel') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _e('vulnerabilities.triage.btn_execute_bulk') ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

<?php elseif ($filter->viewMode === 'list'): ?>
<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null, true, 56) ?>>
    <div class="card-header flex-between">
        <h2><?= _e('vulnerabilities.triage.table_heading', ['count' => $totalAdvisories]) ?></h2>
        <span class="badge badge-neutral" data-vp-sync="page-indicator"><?= _e('vulnerabilities.triage.page_indicator', ['page' => $filter->page, 'total' => $totalPages]) ?></span>
    </div>
    <?php if ($canTriage): ?>
    <form method="post" action="/vulnerabilities/triage/bulk" data-vuln-list-bulk-form="true">
        <?= \App\Core\Csrf::tokenField() ?>
        <input type="hidden" name="return_view" value="list">
        <div class="card-body filter-bar">
            <span class="badge badge-info" id="bulk-selected-count">0</span>
            <div class="form-group filter-field mb-none">
                <select name="target_status" class="form-control form-control-sm" data-list-bulk-status="true">
                    <?php foreach ($bulkStatuses as $bs): ?>
                        <option value="<?= e($bs->value) ?>"><?= e($bs->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group filter-field-search mb-none">
                <input type="text" name="rationale" class="form-control form-control-sm" placeholder="<?= _e('vulnerabilities.triage.bulk_rationale_ph') ?>" data-list-bulk-rationale="true">
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-primary btn-sm" id="btn-list-bulk-submit" disabled><?= svg_icon('check') ?> <?= _e('vulnerabilities.triage.btn_execute_bulk') ?></button>
            </div>
        </div>
    <?php endif; ?>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <?php if ($canTriage): ?>
                        <th><input type="checkbox" aria-label="<?= _e('vulnerabilities.triage.select_all') ?>" data-bulk-select-all="true"></th>
                    <?php endif; ?>
                    <th><?= _e('vulnerabilities.triage.col_key') ?></th>
                    <th><?= _e('vulnerabilities.col.title') ?></th>
                    <th><?= _e('vulnerabilities.triage.col_vendor_product') ?></th>
                    <th><?= _e('vulnerabilities.triage.col_severity') ?></th>
                    <th><?= _e('vulnerabilities.triage.col_cvss_epss') ?></th>
                    <th><?= _e('vulnerabilities.triage.col_matches') ?></th>
                    <th><?= _e('vulnerabilities.triage.col_triage_status') ?></th>
                    <th><?= _e('vulnerabilities.triage.col_published') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($advisories)): ?>
                    <tr><td colspan="<?= $canTriage ? 9 : 8 ?>" class="empty-cell"><?= _e('vulnerabilities.triage.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($advisories as $adv): ?>
                        <?php $advProducts = $productsMap[$adv->id] ?? []; ?>
                        <tr>
                            <?php if ($canTriage): ?>
                                <td><input type="checkbox" name="advisory_ids[]" value="<?= (int) $adv->id ?>" data-bulk-row-checkbox="true"></td>
                            <?php endif; ?>
                            <td class="text-mono text-bold">
                                <a href="/vulnerabilities/advisories/<?= (int) $adv->id ?>"><?= e($adv->advisoryKey) ?></a>
                                <?php if ($adv->cveId !== null && $adv->cveId !== $adv->advisoryKey): ?>
                                    <div class="text-muted text-sm"><?= e($adv->cveId) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/vulnerabilities/advisories/<?= (int) $adv->id ?>"><?= e($adv->title) ?></a>
                                <?php if ($adv->isKev): ?>
                                    <span class="badge badge-danger">KEV</span>
                                <?php endif; ?>
                                <?php if ($adv->isReopened()): ?>
                                    <span class="badge badge-warning"><?= _e('vulnerabilities.triage.badge_reopened') ?></span>
                                    <?php if ($adv->reopenedReason !== null): ?>
                                        <div class="text-muted text-sm"><?= e($adv->reopenedReason) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-sm">
                                <?php if ($advProducts === []): ?>
                                    <span class="text-muted">–</span>
                                <?php else: ?>
                                    <?php
                                    $firstProd = $advProducts[0];
                                    $prodLabel = trim(($firstProd->vendor ?? $firstProd->ecosystem ?? '') !== ''
                                        ? ($firstProd->vendor ?? $firstProd->ecosystem) . ' · ' . $firstProd->product
                                        : $firstProd->product);
                                    ?>
                                    <span><?= e($prodLabel) ?></span>
                                    <?php if (count($advProducts) > 1): ?>
                                        <span class="badge badge-neutral">+<?= count($advProducts) - 1 ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= e($adv->baseSeverity->badgeClass()) ?>"><?= e($adv->baseSeverity->label()) ?></span></td>
                            <td class="text-mono text-sm">
                                CVSS: <?= $adv->effectiveCvssScore() !== null ? e(format_number($adv->effectiveCvssScore(), 1)) : '–' ?>
                                <?php if ($adv->epssScore !== null): ?>
                                    | EPSS: <?= e(format_number($adv->epssScore * 100, 1)) ?>%
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $adv->pendingMatchesCount > 0 ? 'badge-warning' : 'badge-neutral' ?>"><?= (int) $adv->pendingMatchesCount ?></span>
                            </td>
                            <td>
                                <span class="badge <?= e($adv->triageStatus->badgeClass()) ?>"><?= e($adv->triageStatus->label()) ?></span>
                                <?php if ($adv->exclusionRuleName !== null): ?>
                                    <div class="text-muted text-sm"><?= e($adv->exclusionRuleName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $adv->publishedAt !== null ? e(format_date($adv->publishedAt)) : '–' ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($canTriage): ?>
    </form>
    <?php endif; ?>

    <?php $paginationItemCount = count($advisories); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>

<?php else: ?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2><?= _e('vulnerabilities.exclusions.list_title') ?></h2>
        <div class="action-group">
            <span class="badge badge-success"><?= _e('vulnerabilities.exclusions.summary_active', ['count' => $exclusionSummary['active']]) ?></span>
            <?php if ($exclusionSummary['due_soon'] > 0): ?>
                <span class="badge badge-warning"><?= _e('vulnerabilities.exclusions.summary_due_soon', ['count' => $exclusionSummary['due_soon']]) ?></span>
            <?php endif; ?>
            <?php if ($exclusionSummary['expired'] > 0): ?>
                <span class="badge badge-danger"><?= _e('vulnerabilities.exclusions.summary_expired', ['count' => $exclusionSummary['expired']]) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="vuln_triage_exclusions" data-fs-title="<?= _e('vulnerabilities.exclusions.list_title') ?>">
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.exclusions.col_name') ?></th>
                    <th><?= _e('vulnerabilities.exclusions.col_target') ?></th>
                    <th><?= _e('vulnerabilities.advisory.rationale_label') ?></th>
                    <th><?= _e('vulnerabilities.exclusions.col_review') ?></th>
                    <th><?= _e('vulnerabilities.exclusions.col_applied') ?></th>
                    <th><?= _e('vulnerabilities.common.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exclusionRules)): ?>
                    <tr><td colspan="6" class="empty-cell"><?= _e('vulnerabilities.exclusions.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($exclusionRules as $rule): ?>
                        <?php
                        $isExpired = $rule->isExpired($nowUtc);
                        $isDueSoon = $rule->isReviewDueSoon($nowUtc);
                        if (!$rule->isActive) {
                            $rBadge = 'badge-neutral';
                            $rStatusLabel = __('vulnerabilities.admin.disabled');
                        } elseif ($isExpired) {
                            $rBadge = 'badge-danger';
                            $rStatusLabel = __('vulnerabilities.exclusions.status_expired');
                        } elseif ($isDueSoon) {
                            $rBadge = 'badge-warning';
                            $rStatusLabel = __('vulnerabilities.exclusions.status_due_soon');
                        } else {
                            $rBadge = 'badge-success';
                            $rStatusLabel = __('vulnerabilities.exclusions.status_active');
                        }
                        ?>
                        <tr>
                            <td class="text-bold"><?= e($rule->name) ?></td>
                            <td>
                                <div><span class="badge badge-info"><?= e($rule->matchScope->label()) ?></span></div>
                                <div class="text-mono text-sm"><?= e($rule->targetSummary()) ?></div>
                            </td>
                            <td class="text-sm"><?= e($rule->rationale) ?></td>
                            <td>
                                <div>
                                    <span class="badge <?= $rBadge ?>"><?= e($rStatusLabel) ?></span>
                                    <?php if ($rule->hasConflict()): ?>
                                        <span class="badge badge-danger"><?= _e('vulnerabilities.exclusions.status_conflict') ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted text-sm"><?= _e('vulnerabilities.exclusions.due_label') ?>: <?= e(format_date($rule->reviewDueAt)) ?></div>
                                <?php if ($rule->hasConflict() && $rule->conflictDetails !== null): ?>
                                    <div class="text-muted text-sm"><?= e($rule->conflictDetails) ?></div>
                                <?php endif; ?>
                                <?php if ($rule->lastReviewedByName !== null): ?>
                                    <div class="text-muted text-sm"><?= e($rule->lastReviewedByName) ?> · <?= e(format_date($rule->lastReviewedAt)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-neutral"><?= (int) $rule->appliedAdvisoriesCount ?></span></td>
                            <td>
                                <div class="action-group">
                                <?php if ($canTriage): ?>
                                    <form method="post" action="/vulnerabilities/triage/exclusions/<?= (int) $rule->id ?>/review" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-secondary btn-xs"><?= svg_icon('check-circle') ?> <?= _e('vulnerabilities.exclusions.btn_confirm_review') ?></button>
                                    </form>
                                    <?php if ($rule->isEffectivelyActive($nowUtc)): ?>
                                        <form method="post" action="/vulnerabilities/triage/exclusions/<?= (int) $rule->id ?>/apply" class="inline-form">
                                            <?= \App\Core\Csrf::tokenField() ?>
                                            <button type="submit" class="btn btn-outline btn-xs"><?= svg_icon('refresh') ?> <?= _e('vulnerabilities.exclusions.btn_apply_now') ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="/vulnerabilities/triage?view=exclusions&amp;edit_rule_id=<?= (int) $rule->id ?>#exclusion-rule-form" class="btn btn-outline btn-xs"><?= svg_icon('edit') ?> <?= _e('vulnerabilities.common.edit') ?></a>
                                    <form method="post" action="/vulnerabilities/triage/exclusions/<?= (int) $rule->id ?>/delete" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-outline btn-xs" data-confirm="<?= _e('vulnerabilities.admin.confirm_delete') ?>"><?= svg_icon('trash') ?></button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted text-sm">–</span>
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
    $tableFooterTotal = count($exclusionRules);
    $tableFooterKey = 'vuln_triage_exclusions';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
    </div>
</div>

<?php if ($canTriage): ?>
<div class="card" id="exclusion-rule-form">
    <div class="card-header flex-between">
        <h3><?= $editRule !== null ? _e('vulnerabilities.exclusions.edit_title', ['name' => $editRule->name]) : _e('vulnerabilities.exclusions.create_title') ?></h3>
        <?php if ($editRule !== null): ?>
            <a href="/vulnerabilities/triage?view=exclusions" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.common.cancel') ?></a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="/vulnerabilities/triage/exclusions" class="form-stack" data-vuln-exclusion-form="true">
            <?= \App\Core\Csrf::tokenField() ?>
            <?php if ($editRule !== null): ?>
                <input type="hidden" name="id" value="<?= (int) $editRule->id ?>">
            <?php endif; ?>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="ex_name"><?= _e('vulnerabilities.exclusions.col_name') ?> *</label>
                    <input type="text" id="ex_name" name="name" class="form-control" required value="<?= e($editRule?->name ?? '') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="ex_scope"><?= _e('vulnerabilities.exclusions.col_scope') ?> *</label>
                    <select id="ex_scope" name="match_scope" class="form-control" required data-exclusion-scope-select="true">
                        <?php foreach ($exclusionScopes as $sc): ?>
                            <option value="<?= e($sc->value) ?>" <?= ($editRule !== null && $editRule->matchScope === $sc) ? 'selected' : '' ?>><?= e($sc->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid-two-col">
                <div class="form-group mb-none" data-exclusion-field="vendor">
                    <label for="ex_vendor"><?= _e('vulnerabilities.triage.col_vendor') ?></label>
                    <input type="text" id="ex_vendor" name="vendor" class="form-control" placeholder="Apple / Microsoft / Cisco" value="<?= e($editRule?->vendorDisplay ?? $editRule?->vendorNorm ?? '') ?>">
                </div>
                <div class="form-group mb-none" data-exclusion-field="product">
                    <label for="ex_product"><?= _e('vulnerabilities.triage.col_product') ?></label>
                    <input type="text" id="ex_product" name="product" class="form-control" placeholder="SharePoint Server / iOS" value="<?= e($editRule?->productDisplay ?? $editRule?->productNorm ?? '') ?>">
                </div>
                <div class="form-group mb-none" data-exclusion-field="cpe_prefix">
                    <label for="ex_cpe"><?= _e('vulnerabilities.exclusions.cpe_prefix_label') ?></label>
                    <input type="text" id="ex_cpe" name="cpe_prefix" class="form-control text-mono" placeholder="cpe:2.3:o:apple:" value="<?= e($editRule?->cpePrefix ?? '') ?>">
                </div>
                <div class="form-group mb-none" data-exclusion-field="purl_prefix">
                    <label for="ex_purl"><?= _e('vulnerabilities.exclusions.purl_prefix_label') ?></label>
                    <input type="text" id="ex_purl" name="purl_prefix" class="form-control text-mono" placeholder="pkg:npm/" value="<?= e($editRule?->purlPrefix ?? '') ?>">
                </div>
                <div class="form-group mb-none" data-exclusion-field="ecosystem">
                    <label for="ex_eco"><?= _e('vulnerabilities.exclusions.ecosystem_label') ?></label>
                    <input type="text" id="ex_eco" name="ecosystem" class="form-control text-mono" placeholder="npm / pypi / maven / rubygems" value="<?= e($editRule?->ecosystem ?? '') ?>">
                </div>
            </div>
            <div class="form-group mb-none">
                <label for="ex_rat"><?= _e('vulnerabilities.advisory.rationale_label') ?> *</label>
                <textarea id="ex_rat" name="rationale" class="form-control" rows="2" required minlength="10" placeholder="<?= _e('vulnerabilities.triage.bulk_rationale_ph') ?>"><?= e($editRule?->rationale ?? '') ?></textarea>
            </div>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="ex_days"><?= _e('vulnerabilities.exclusions.review_interval') ?> *</label>
                    <select id="ex_days" name="review_interval_days" class="form-control">
                        <?php $curDays = $editRule?->reviewIntervalDays ?? 365; ?>
                        <option value="90" <?= $curDays === 90 ? 'selected' : '' ?>><?= _e('vulnerabilities.exclusions.interval_90') ?></option>
                        <option value="180" <?= $curDays === 180 ? 'selected' : '' ?>><?= _e('vulnerabilities.exclusions.interval_180') ?></option>
                        <option value="365" <?= $curDays === 365 ? 'selected' : '' ?>><?= _e('vulnerabilities.exclusions.interval_365') ?></option>
                        <option value="730" <?= $curDays === 730 ? 'selected' : '' ?>><?= _e('vulnerabilities.exclusions.interval_730') ?></option>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="ex_due"><?= _e('vulnerabilities.exclusions.review_due_custom') ?></label>
                    <input type="date" id="ex_due" name="review_due_at" class="form-control" value="<?= $editRule !== null ? e($editRule->reviewDueAt->format('Y-m-d')) : '' ?>">
                </div>
            </div>
            <div class="action-group">
                <input type="hidden" name="is_active" value="0">
                <label class="checkbox-label">
                    <input type="checkbox" name="is_active" value="1" <?= ($editRule === null || $editRule->isActive) ? 'checked' : '' ?>>
                    <?= _e('vulnerabilities.admin.enabled') ?>
                </label>
                <label class="checkbox-label">
                    <input type="checkbox" name="apply_immediately" value="1" <?= $editRule === null ? 'checked' : '' ?>>
                    <?= _e('vulnerabilities.exclusions.apply_immediately') ?>
                </label>
            </div>
            <div class="action-group">
                <button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.common.save') ?></button>
                <?php if ($editRule !== null): ?>
                    <a href="/vulnerabilities/triage?view=exclusions" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.common.cancel') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($canTriage): ?>
<div id="modal-recorrelate-inventory" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('vulnerabilities.recorrelate.modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-recorrelate-inventory" aria-label="<?= _e('vulnerabilities.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/vulnerabilities/triage/recorrelate" class="form-stack">
            <?= \App\Core\Csrf::tokenField() ?>
            <input type="hidden" name="return_view" value="<?= e($filter->viewMode) ?>">
            <p class="text-muted text-sm mb-none"><?= _e('vulnerabilities.recorrelate.modal_desc') ?></p>
            <div class="form-group mb-none">
                <label for="rec_window"><?= _e('vulnerabilities.recorrelate.window_label') ?></label>
                <select id="rec_window" name="window_days" class="form-control">
                    <option value="0"><?= _e('vulnerabilities.recorrelate.window_all') ?></option>
                    <option value="365"><?= _e('vulnerabilities.recorrelate.window_365') ?></option>
                    <option value="90"><?= _e('vulnerabilities.recorrelate.window_90') ?></option>
                </select>
            </div>
            <?php if ($latestCorrelationRun !== null): ?>
                <div class="text-muted text-sm">
                    <?= _e('vulnerabilities.recorrelate.last_run_summary', [
                        'date'     => format_datetime($latestCorrelationRun->finishedAt ?? $latestCorrelationRun->startedAt),
                        'scope'    => $latestCorrelationRun->scopeType->label(),
                        'scanned'  => $latestCorrelationRun->advisoriesScanned,
                        'matches'  => $latestCorrelationRun->matchesCreated,
                        'reopened' => $latestCorrelationRun->advisoriesReopened,
                    ]) ?>
                </div>
            <?php endif; ?>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-recorrelate-inventory"><?= _e('vulnerabilities.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= svg_icon('refresh') ?> <?= _e('vulnerabilities.recorrelate.btn_start') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
