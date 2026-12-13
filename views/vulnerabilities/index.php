<?php
declare(strict_types=1);
/**
 * @var \App\DTOs\Vulnerability\VulnerabilityDashboardKpiDto $kpis
 * @var list<\App\Models\VulnerabilityFinding> $findings
 * @var int $totalFindings
 * @var \App\DTOs\Vulnerability\VulnerabilityFindingFilterDto $filter
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\VulnerabilityAdvisory> $advisories
 * @var list<\App\Enums\VulnerabilitySeverity> $severities
 * @var list<\App\Enums\VulnerabilityFindingStatus> $statuses
 * @var bool $canManage
 * @var bool $canTriage
 * @var bool $canReport
 */
?>
<div class="page-toolbar" id="vulnerability-cockpit-root">
    <div class="page-toolbar-left action-group">
        <span class="badge badge-neutral"><?= _e('vulnerabilities.index.count_badge', ['count' => $totalFindings]) ?></span>
        <a href="/vulnerabilities/triage" class="btn btn-outline btn-sm"><?= svg_icon('globe') ?> <?= _e('vulnerabilities.nav.triage') ?> (<?= (int) $kpis->pendingTriageAdvisories ?>)</a>
        <a href="/vulnerabilities/imports" class="btn btn-outline btn-sm"><?= svg_icon('upload') ?> <?= _e('vulnerabilities.nav.imports') ?></a>
        <a href="/vulnerabilities/shadow-it" class="btn btn-outline btn-sm"><?= svg_icon('server') ?> <?= _e('vulnerabilities.nav.shadow_it') ?> (<?= (int) $kpis->shadowItHosts ?>)</a>
        <a href="/vulnerabilities/campaigns" class="btn btn-outline btn-sm"><?= svg_icon('layers') ?> <?= _e('vulnerabilities.nav.campaigns') ?></a>
        <a href="/vulnerabilities/exceptions" class="btn btn-outline btn-sm"><?= svg_icon('clock') ?> <?= _e('vulnerabilities.nav.exceptions') ?></a>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canReport): ?>
            <a href="/vulnerabilities/reports" class="btn btn-outline btn-sm"><?= svg_icon('bar-chart') ?> <?= _e('vulnerabilities.nav.reports') ?></a>
        <?php endif; ?>
        <?php if ($canManage): ?>
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-finding">
                <?= svg_icon('plus') ?> <?= _e('vulnerabilities.index.btn_create_finding') ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="grid-stats mb-lg">
    <a href="/vulnerabilities?status=active" class="card card-kpi kpi-card-link kpi-accent-primary">
        <div class="stat-label"><?= _e('vulnerabilities.kpi.open_total') ?></div>
        <div class="kpi-stat-value"><?= e((string) $kpis->openTotal) ?></div>
        <div class="stat-meta"><?= _e('vulnerabilities.kpi.high_open', ['count' => $kpis->highOpen]) ?></div>
    </a>
    <a href="/vulnerabilities?status=active&amp;risk=critical" class="card card-kpi kpi-card-link kpi-accent-danger">
        <div class="stat-label"><?= _e('vulnerabilities.kpi.critical_open') ?></div>
        <div class="kpi-stat-value text-danger"><?= e((string) $kpis->criticalOpen) ?></div>
        <div class="stat-meta"><?= _e('vulnerabilities.kpi.kev_open', ['count' => $kpis->kevOpen]) ?></div>
    </a>
    <a href="/vulnerabilities?status=active&amp;sla_status=breached" class="card card-kpi kpi-card-link kpi-accent-warning">
        <div class="stat-label"><?= _e('vulnerabilities.kpi.sla_breached') ?></div>
        <div class="kpi-stat-value text-warning"><?= e((string) $kpis->slaBreached) ?></div>
        <div class="stat-meta"><?= _e('vulnerabilities.kpi.sla_warning', ['count' => $kpis->slaWarning]) ?></div>
    </a>
    <a href="/vulnerabilities/triage?triage_status=pending" class="card card-kpi kpi-card-link kpi-accent-primary">
        <div class="stat-label"><?= _e('vulnerabilities.kpi.pending_triage') ?></div>
        <div class="kpi-stat-value"><?= e((string) $kpis->pendingTriageAdvisories) ?></div>
        <div class="stat-meta"><?= _e('vulnerabilities.kpi.active_exceptions', ['count' => $kpis->pendingExceptions]) ?></div>
    </a>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/vulnerabilities" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="vuln-q"><?= _e('vulnerabilities.filter.search') ?></label>
            <input type="text" id="vuln-q" name="q" class="form-control form-control-sm" value="<?= e($filter->search ?? '') ?>" placeholder="<?= _e('vulnerabilities.filter.search_ph') ?>">
        </div>
        <div class="form-group filter-field">
            <label for="vuln-status"><?= _e('vulnerabilities.filter.status') ?></label>
            <select id="vuln-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="active" <?= ($filter->status ?? 'active') === 'active' ? 'selected' : '' ?>><?= _e('vulnerabilities.filter.status_active') ?></option>
                <option value="all" <?= $filter->status === 'all' ? 'selected' : '' ?>><?= _e('vulnerabilities.filter.status_all') ?></option>
                <?php foreach ($statuses as $st): ?>
                    <option value="<?= e($st->value) ?>" <?= $filter->status === $st->value ? 'selected' : '' ?>><?= e($st->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-field">
            <label for="vuln-risk"><?= _e('vulnerabilities.filter.risk') ?></label>
            <select id="vuln-risk" name="risk" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('vulnerabilities.filter.all') ?></option>
                <?php foreach ($severities as $sev): ?>
                    <option value="<?= e($sev->value) ?>" <?= $filter->effectiveRisk === $sev->value ? 'selected' : '' ?>><?= e($sev->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-field">
            <label for="vuln-sc"><?= _e('vulnerabilities.filter.service_center') ?></label>
            <select id="vuln-sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('vulnerabilities.filter.all') ?></option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= (int) $sc->id ?>" <?= $filter->serviceCenterId === $sc->id ? 'selected' : '' ?>><?= e($sc->name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group filter-field">
            <label for="vuln-sla"><?= _e('vulnerabilities.filter.sla_status') ?></label>
            <select id="vuln-sla" name="sla_status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('vulnerabilities.filter.all') ?></option>
                <option value="breached" <?= $filter->slaStatus === 'breached' ? 'selected' : '' ?>><?= _e('enums.vulnerability_sla_status.label.breached') ?></option>
                <option value="warning" <?= $filter->slaStatus === 'warning' ? 'selected' : '' ?>><?= _e('enums.vulnerability_sla_status.label.warning') ?></option>
                <option value="on_track" <?= $filter->slaStatus === 'on_track' ? 'selected' : '' ?>><?= _e('enums.vulnerability_sla_status.label.on_track') ?></option>
                <option value="paused" <?= $filter->slaStatus === 'paused' ? 'selected' : '' ?>><?= _e('enums.vulnerability_sla_status.label.paused') ?></option>
            </select>
        </div>
        <div class="form-group filter-field">
            <label class="checkbox-label">
                <input type="checkbox" name="only_kev" value="1" <?= $filter->onlyKev === true ? 'checked' : '' ?> data-submit-on-change="true">
                <?= _e('vulnerabilities.filter.only_kev') ?>
            </label>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('vulnerabilities.filter.btn_apply') ?></button>
            <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.filter.btn_reset') ?></a>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header flex-between">
        <h2><?= _e('vulnerabilities.index.table_heading', ['count' => $totalFindings]) ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.col.number') ?></th>
                    <th><?= _e('vulnerabilities.col.title') ?></th>
                    <th><?= _e('vulnerabilities.col.asset_host') ?></th>
                    <th><?= _e('vulnerabilities.col.risk') ?></th>
                    <th><?= _e('vulnerabilities.col.status') ?></th>
                    <th><?= _e('vulnerabilities.col.sla') ?></th>
                    <th><?= _e('vulnerabilities.col.service_center') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($findings)): ?>
                    <tr><td colspan="7" class="empty-cell"><?= _e('vulnerabilities.index.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($findings as $f): ?>
                        <tr>
                            <td class="text-mono fw-bold">
                                <a href="/vulnerabilities/findings/<?= (int) $f->id ?>"><?= e($f->findingNumber) ?></a>
                            </td>
                            <td>
                                <a href="/vulnerabilities/findings/<?= (int) $f->id ?>" class="fw-bold"><?= e($f->title) ?></a>
                                <div class="text-muted small text-mono">
                                    <?= e($f->cveId ?? $f->advisoryKey ?? '–') ?>
                                    <?php if ($f->isKev): ?>
                                        <span class="badge badge-danger">KEV</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($f->ciId !== null): ?>
                                    <a href="/cmdb/<?= (int) $f->ciId ?>"><?= e($f->ciName ?? ('CI #' . $f->ciId)) ?></a>
                                    <?php if ($f->ciNumber !== null): ?>
                                        <div class="text-muted small text-mono"><?= e($f->ciNumber) ?></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-mono"><?= e($f->hostIdentifier ?? '–') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($f->effectiveRisk->badgeClass()) ?>"><?= e($f->effectiveRisk->label()) ?></span>
                                <span class="text-muted small text-mono"><?= e(number_format($f->riskScore, 1)) ?></span>
                            </td>
                            <td><span class="badge <?= e($f->status->badgeClass()) ?>"><?= e($f->status->label()) ?></span></td>
                            <td>
                                <span class="badge <?= e($f->slaStatus->badgeClass()) ?>"><?= e($f->slaStatus->label()) ?></span>
                                <?php if ($f->slaDueAt !== null): ?>
                                    <div class="text-muted small"><?= e(format_datetime($f->slaDueAt)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($f->serviceCenterName ?? ('SC #' . $f->serviceCenterId)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
<div id="modal-create-finding" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 class="mt-0 mb-0"><?= _e('vulnerabilities.index.modal_create_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-finding" aria-label="<?= _e('vulnerabilities.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/vulnerabilities/findings" class="form-stack">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cf_title"><?= _e('vulnerabilities.form.title') ?> *</label>
                    <input type="text" id="cf_title" name="title" class="form-control" required>
                </div>
                <div class="form-group mb-0">
                    <label for="cf_sc"><?= _e('vulnerabilities.filter.service_center') ?> *</label>
                    <select id="cf_sc" name="service_center_id" class="form-control" required>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cf_advisory"><?= _e('vulnerabilities.form.existing_advisory') ?></label>
                    <select id="cf_advisory" name="advisory_id" class="form-control">
                        <option value=""><?= _e('vulnerabilities.form.new_advisory_option') ?></option>
                        <?php foreach ($advisories as $adv): ?>
                            <option value="<?= (int) $adv->id ?>"><?= e($adv->advisoryKey) ?> – <?= e($adv->title) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="cf_advisory_key"><?= _e('vulnerabilities.form.advisory_key') ?></label>
                    <input type="text" id="cf_advisory_key" name="advisory_key" class="form-control text-mono" placeholder="CVE-2026-12345">
                </div>
            </div>
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cf_ci"><?= _e('vulnerabilities.form.ci_asset') ?></label>
                    <select id="cf_ci" name="ci_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('vulnerabilities.form.no_ci_option') ?></option>
                        <?php foreach ($cis as $c): ?>
                            <option value="<?= (int) $c->id ?>"><?= e($c->ciNumber) ?> – <?= e($c->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="cf_host"><?= _e('vulnerabilities.form.host_identifier') ?></label>
                    <input type="text" id="cf_host" name="host_identifier" class="form-control text-mono" placeholder="app-01.corp.local">
                </div>
            </div>
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cf_severity"><?= _e('vulnerabilities.form.base_severity') ?></label>
                    <select id="cf_severity" name="base_severity" class="form-control">
                        <?php foreach ($severities as $sev): ?>
                            <option value="<?= e($sev->value) ?>" <?= $sev->value === 'high' ? 'selected' : '' ?>><?= e($sev->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="cf_cvss"><?= _e('vulnerabilities.form.cvss_score') ?></label>
                    <input type="number" step="0.1" min="0" max="10" id="cf_cvss" name="cvss_score" class="form-control" placeholder="7.5">
                </div>
            </div>
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="cf_pkg"><?= _e('vulnerabilities.form.package_name') ?></label>
                    <input type="text" id="cf_pkg" name="package_name" class="form-control" placeholder="openssl">
                </div>
                <div class="form-group mb-0">
                    <label for="cf_ver"><?= _e('vulnerabilities.form.package_version') ?></label>
                    <input type="text" id="cf_ver" name="package_version" class="form-control text-mono" placeholder="3.0.12">
                </div>
            </div>
            <div class="form-group mb-0">
                <label class="checkbox-label">
                    <input type="checkbox" name="is_kev" value="1">
                    <?= _e('vulnerabilities.form.is_kev_label') ?>
                </label>
            </div>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-finding"><?= _e('vulnerabilities.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('vulnerabilities.common.save') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
