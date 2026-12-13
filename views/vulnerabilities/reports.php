<?php
declare(strict_types=1);
/**
 * @var \App\DTOs\Vulnerability\VulnerabilityDashboardKpiDto $kpis
 * @var int $trendDays
 * @var list<\App\DTOs\Vulnerability\VulnerabilityTrendPointDto> $trendPoints
 * @var string $trendSvg
 * @var list<\App\Models\VulnerabilityAdvisory> $notAffected
 * @var list<\App\Models\VulnerabilityException> $exceptions
 * @var list<\App\Models\VulnerabilityExclusionRule> $exclusionRules
 * @var array{total: int, active: int, due_soon: int, expired: int, disabled: int} $exclusionSummary
 * @var \DateTimeImmutable $nowUtc
 */
$trendDays = $trendDays ?? 90;
$trendPoints = $trendPoints ?? [];
$trendSvg = $trendSvg ?? '';
$exclusionRules = $exclusionRules ?? [];
$exclusionSummary = $exclusionSummary ?? ['total' => 0, 'active' => 0, 'due_soon' => 0, 'expired' => 0, 'disabled' => 0];
$nowUtc = $nowUtc ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/vulnerabilities/reports/export.csv" class="btn btn-outline btn-sm"><?= svg_icon('download') ?> <?= _e('vulnerabilities.reports.btn_export_csv') ?></a>
        <a href="/vulnerabilities/reports/export.openvex.json" class="btn btn-outline btn-sm"><?= svg_icon('code') ?> <?= _e('vulnerabilities.reports.btn_export_openvex') ?></a>
        <a href="/vulnerabilities/reports/export.csaf-vex.json" class="btn btn-outline btn-sm"><?= svg_icon('code') ?> <?= _e('vulnerabilities.reports.btn_export_csaf_vex') ?></a>
        <a href="/vulnerabilities/reports/export.pdf" class="btn btn-primary btn-sm"><?= svg_icon('file-text') ?> <?= _e('vulnerabilities.reports.btn_export_pdf') ?></a>
    </div>
</div>

<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label"><?= _e('vulnerabilities.kpi.open_total') ?></div>
        <div class="stat-value"><?= (int) $kpis->openTotal ?></div>
        <div class="stat-meta"><?= _e('vulnerabilities.reports.critical_high_meta', ['critical' => $kpis->criticalOpen, 'high' => $kpis->highOpen]) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('vulnerabilities.kpi.sla_compliance') ?></div>
        <div class="stat-value"><?= e(number_format($kpis->slaCompliancePercent, 1)) ?>%</div>
        <div class="stat-meta"><?= _e('vulnerabilities.kpi.sla_breached') ?>: <?= (int) $kpis->slaBreached ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('vulnerabilities.reports.mttr_label') ?></div>
        <div class="stat-value"><?= $kpis->mttrHours > 0.0 ? e(number_format($kpis->mttrHours, 1) . ' h') : '–' ?></div>
        <div class="stat-meta"><?= _e('vulnerabilities.reports.kev_open_label') ?>: <?= (int) $kpis->kevOpen ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('vulnerabilities.kpi.active_exceptions_title') ?></div>
        <div class="stat-value"><?= (int) $kpis->pendingExceptions ?></div>
        <div class="stat-meta"><?= _e('vulnerabilities.reports.expiring_soon', ['count' => $kpis->expiringExceptions]) ?></div>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3><?= svg_icon('chart') ?> <?= _e('vulnerabilities.reports.trend_title', ['days' => $trendDays]) ?></h3>
        <div class="action-group">
            <?php foreach ([30, 90, 365] as $win): ?>
                <a href="/vulnerabilities/reports?trend_days=<?= (int) $win ?>" class="btn <?= $trendDays === $win ? 'btn-secondary' : 'btn-outline' ?> btn-xs">
                    <?= _e('vulnerabilities.reports.trend_days_btn', ['days' => $win]) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($trendPoints)): ?>
            <div class="text-muted small"><?= _e('vulnerabilities.reports.trend_empty') ?></div>
        <?php else: ?>
            <div class="action-group mb-sm">
                <span class="badge badge-info"><?= _e('vulnerabilities.reports.trend_legend_open') ?></span>
                <span class="badge badge-danger"><?= _e('vulnerabilities.reports.trend_legend_critical') ?></span>
                <span class="badge badge-warning"><?= _e('vulnerabilities.reports.trend_legend_sla_breached') ?></span>
            </div>
            <div><?= $trendSvg ?></div>
            <div class="table-responsive mt-md">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th><?= _e('vulnerabilities.reports.col_date') ?></th>
                            <th><?= _e('vulnerabilities.kpi.open_total') ?></th>
                            <th><?= _e('vulnerabilities.kpi.critical_open') ?></th>
                            <th><?= _e('vulnerabilities.kpi.sla_breached') ?></th>
                            <th><?= _e('vulnerabilities.kpi.sla_compliance') ?></th>
                            <th><?= _e('vulnerabilities.reports.mttr_label') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice(array_reverse($trendPoints), 0, 10) as $pt): ?>
                            <tr>
                                <td class="text-mono"><?= e($pt->snapshotDate) ?></td>
                                <td class="text-mono fw-bold"><?= (int) $pt->openTotal ?></td>
                                <td class="text-mono"><?= (int) $pt->criticalOpen ?></td>
                                <td class="text-mono"><?= (int) $pt->slaBreached ?></td>
                                <td class="text-mono"><?= e(number_format($pt->slaCompliancePct, 1)) ?>%</td>
                                <td class="text-mono"><?= $pt->mttrHours !== null ? e(number_format($pt->mttrHours, 1) . ' h') : '–' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3><?= svg_icon('code') ?> <?= _e('vulnerabilities.reports.vex_card_title') ?></h3>
        <span class="badge badge-success"><?= _e('vulnerabilities.reports.vex_privacy_badge') ?></span>
    </div>
    <div class="card-body">
        <div class="grid-two-col">
            <form method="get" action="/vulnerabilities/reports/export.openvex.json" class="filter-bar">
                <div class="form-group filter-field mb-0">
                    <label for="ovex_from"><?= _e('vulnerabilities.reports.vex_from_label') ?></label>
                    <input type="date" id="ovex_from" name="from" class="form-control form-control-sm">
                </div>
                <div class="form-group filter-field mb-0">
                    <label class="checkbox-label">
                        <input type="checkbox" name="anonymize" value="1">
                        <?= _e('vulnerabilities.reports.vex_anonymize_label') ?>
                    </label>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('download') ?> <?= _e('vulnerabilities.reports.btn_export_openvex') ?></button>
                </div>
            </form>
            <form method="get" action="/vulnerabilities/reports/export.csaf-vex.json" class="filter-bar">
                <div class="form-group filter-field mb-0">
                    <label for="cvex_from"><?= _e('vulnerabilities.reports.vex_from_label') ?></label>
                    <input type="date" id="cvex_from" name="from" class="form-control form-control-sm">
                </div>
                <div class="form-group filter-field mb-0">
                    <label class="checkbox-label">
                        <input type="checkbox" name="anonymize" value="1">
                        <?= _e('vulnerabilities.reports.vex_anonymize_label') ?>
                    </label>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('download') ?> <?= _e('vulnerabilities.reports.btn_export_csaf_vex') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.reports.aging_title') ?></h3>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <?php foreach ($kpis->agingBuckets as $bucket => $cnt): ?>
                    <dt><?= e($bucket) ?></dt>
                    <dd class="fw-bold text-mono"><?= (int) $cnt ?></dd>
                <?php endforeach; ?>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.reports.top_cves_title') ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.triage.col_key') ?></th>
                        <th><?= _e('vulnerabilities.col.title') ?></th>
                        <th><?= _e('vulnerabilities.reports.col_count') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($kpis->topAdvisories)): ?>
                        <tr><td colspan="3" class="empty-cell"><?= _e('vulnerabilities.index.empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($kpis->topAdvisories as $row): ?>
                            <tr>
                                <td class="text-mono fw-bold"><?= e((string) ($row['advisory_key'] ?? '')) ?></td>
                                <td><?= e((string) ($row['title'] ?? '')) ?></td>
                                <td><span class="badge badge-danger"><?= (int) ($row['open_count'] ?? 0) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3><?= svg_icon('chart') ?> <?= _e('vulnerabilities.reports.trend_title', ['days' => $trendDays]) ?></h3>
        <div class="action-group">
            <?php foreach ([30, 90, 365] as $win): ?>
                <a href="/vulnerabilities/reports?trend_days=<?= (int) $win ?>" class="btn <?= $trendDays === $win ? 'btn-secondary' : 'btn-outline' ?> btn-xs">
                    <?= _e('vulnerabilities.reports.trend_days_btn', ['days' => $win]) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($trendPoints)): ?>
            <div class="text-muted small"><?= _e('vulnerabilities.reports.trend_empty') ?></div>
        <?php else: ?>
            <div class="action-group mb-sm">
                <span class="badge badge-info"><?= _e('vulnerabilities.reports.trend_legend_open') ?></span>
                <span class="badge badge-danger"><?= _e('vulnerabilities.reports.trend_legend_critical') ?></span>
                <span class="badge badge-warning"><?= _e('vulnerabilities.reports.trend_legend_sla_breached') ?></span>
            </div>
            <div><?= $trendSvg ?></div>
            <div class="table-responsive mt-md">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th><?= _e('vulnerabilities.reports.col_date') ?></th>
                            <th><?= _e('vulnerabilities.kpi.open_total') ?></th>
                            <th><?= _e('vulnerabilities.kpi.critical_open') ?></th>
                            <th><?= _e('vulnerabilities.kpi.sla_breached') ?></th>
                            <th><?= _e('vulnerabilities.kpi.sla_compliance') ?></th>
                            <th><?= _e('vulnerabilities.reports.mttr_label') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice(array_reverse($trendPoints), 0, 10) as $pt): ?>
                            <tr>
                                <td class="text-mono"><?= e($pt->snapshotDate) ?></td>
                                <td class="text-mono fw-bold"><?= (int) $pt->openTotal ?></td>
                                <td class="text-mono"><?= (int) $pt->criticalOpen ?></td>
                                <td class="text-mono"><?= (int) $pt->slaBreached ?></td>
                                <td class="text-mono"><?= e(number_format($pt->slaCompliancePct, 1)) ?>%</td>
                                <td class="text-mono"><?= $pt->mttrHours !== null ? e(number_format($pt->mttrHours, 1) . ' h') : '–' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3><?= svg_icon('code') ?> <?= _e('vulnerabilities.reports.vex_card_title') ?></h3>
        <span class="badge badge-success"><?= _e('vulnerabilities.reports.vex_privacy_badge') ?></span>
    </div>
    <div class="card-body">
        <div class="grid-two-col">
            <form method="get" action="/vulnerabilities/reports/export.openvex.json" class="filter-bar">
                <div class="form-group filter-field mb-0">
                    <label for="ovex_from"><?= _e('vulnerabilities.reports.vex_from_label') ?></label>
                    <input type="date" id="ovex_from" name="from" class="form-control form-control-sm">
                </div>
                <div class="form-group filter-field mb-0">
                    <label class="checkbox-label">
                        <input type="checkbox" name="anonymize" value="1">
                        <?= _e('vulnerabilities.reports.vex_anonymize_label') ?>
                    </label>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('download') ?> <?= _e('vulnerabilities.reports.btn_export_openvex') ?></button>
                </div>
            </form>
            <form method="get" action="/vulnerabilities/reports/export.csaf-vex.json" class="filter-bar">
                <div class="form-group filter-field mb-0">
                    <label for="cvex_from"><?= _e('vulnerabilities.reports.vex_from_label') ?></label>
                    <input type="date" id="cvex_from" name="from" class="form-control form-control-sm">
                </div>
                <div class="form-group filter-field mb-0">
                    <label class="checkbox-label">
                        <input type="checkbox" name="anonymize" value="1">
                        <?= _e('vulnerabilities.reports.vex_anonymize_label') ?>
                    </label>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('download') ?> <?= _e('vulnerabilities.reports.btn_export_csaf_vex') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.reports.not_affected_title') ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.triage.col_key') ?></th>
                        <th><?= _e('vulnerabilities.advisory.rationale_label') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($notAffected)): ?>
                        <tr><td colspan="2" class="empty-cell"><?= _e('vulnerabilities.triage.empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($notAffected as $adv): ?>
                            <tr>
                                <td class="text-mono fw-bold"><a href="/vulnerabilities/advisories/<?= (int) $adv->id ?>"><?= e($adv->advisoryKey) ?></a></td>
                                <td><?= e($adv->triageRationale ?? '–') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.reports.exceptions_title') ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.col.number') ?></th>
                        <th><?= _e('vulnerabilities.exceptions.col_type') ?></th>
                        <th><?= _e('vulnerabilities.exceptions.col_expires') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($exceptions)): ?>
                        <tr><td colspan="3" class="empty-cell"><?= _e('vulnerabilities.exceptions.empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($exceptions as $exc): ?>
                            <tr>
                                <td class="text-mono fw-bold"><a href="/vulnerabilities/findings/<?= (int) $exc->findingId ?>"><?= e($exc->findingNumber ?? ('VUL#' . $exc->findingId)) ?></a></td>
                                <td><span class="badge badge-neutral"><?= e($exc->exceptionType->label()) ?></span></td>
                                <td><?= $exc->expiresAt !== null ? e(format_date($exc->expiresAt)) : '–' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header flex-between">
        <h3><?= _e('vulnerabilities.exclusions.list_title') ?></h3>
        <div class="action-group">
            <span class="badge badge-success"><?= _e('vulnerabilities.exclusions.summary_active', ['count' => $exclusionSummary['active']]) ?></span>
            <?php if ($exclusionSummary['expired'] > 0): ?>
                <span class="badge badge-danger"><?= _e('vulnerabilities.exclusions.summary_expired', ['count' => $exclusionSummary['expired']]) ?></span>
            <?php endif; ?>
            <a href="/vulnerabilities/triage?view=exclusions" class="btn btn-outline btn-xs"><?= _e('vulnerabilities.exclusions.btn_open_review') ?></a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.exclusions.col_name') ?></th>
                    <th><?= _e('vulnerabilities.exclusions.col_target') ?></th>
                    <th><?= _e('vulnerabilities.exclusions.col_review') ?></th>
                    <th><?= _e('vulnerabilities.exclusions.col_applied') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exclusionRules)): ?>
                    <tr><td colspan="4" class="empty-cell"><?= _e('vulnerabilities.exclusions.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($exclusionRules as $rule): ?>
                        <?php
                        $rBadge = !$rule->isActive ? 'badge-neutral' : ($rule->isExpired($nowUtc) ? 'badge-danger' : ($rule->isReviewDueSoon($nowUtc) ? 'badge-warning' : 'badge-success'));
                        $rLabel = !$rule->isActive ? __('vulnerabilities.admin.disabled') : ($rule->isExpired($nowUtc) ? __('vulnerabilities.exclusions.status_expired') : ($rule->isReviewDueSoon($nowUtc) ? __('vulnerabilities.exclusions.status_due_soon') : __('vulnerabilities.exclusions.status_active')));
                        ?>
                        <tr>
                            <td class="fw-bold"><?= e($rule->name) ?></td>
                            <td class="text-mono small"><?= e($rule->targetSummary()) ?></td>
                            <td>
                                <span class="badge <?= $rBadge ?>"><?= e($rLabel) ?></span>
                                <span class="text-muted small"><?= e(format_date($rule->reviewDueAt)) ?></span>
                            </td>
                            <td><span class="badge badge-neutral"><?= (int) $rule->appliedAdvisoriesCount ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
