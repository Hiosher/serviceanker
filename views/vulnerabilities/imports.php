<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\VulnerabilityScannerConnector> $connectors
 * @var list<\App\Models\VulnerabilityScanRun> $scanRuns
 * @var list<\App\Enums\ScanScope> $scanScopes
 * @var bool $canManage
 * @var \App\DTOs\Vulnerability\ScanIngestSummaryDto|null $preview
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
        <a href="/vulnerabilities/shadow-it" class="btn btn-outline btn-sm"><?= svg_icon('server') ?> <?= _e('vulnerabilities.nav.shadow_it') ?></a>
    </div>
</div>

<?php if ($preview !== null): ?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2><?= svg_icon('eye') ?> <?= _e('vulnerabilities.imports.preview_title') ?></h2>
        <span class="badge badge-info"><?= _e('vulnerabilities.imports.dry_run_badge') ?></span>
    </div>
    <div class="card-body">
        <div class="grid-stats mb-lg">
            <div class="card stat-card">
                <div class="stat-label"><?= _e('vulnerabilities.imports.kpi_hosts') ?></div>
                <div class="stat-value"><?= (int) $preview->scannedHostsCount ?></div>
            </div>
            <div class="card stat-card">
                <div class="stat-label"><?= _e('vulnerabilities.imports.kpi_received') ?></div>
                <div class="stat-value"><?= (int) $preview->findingsReceived ?></div>
            </div>
            <div class="card stat-card">
                <div class="stat-label"><?= _e('vulnerabilities.imports.kpi_created') ?></div>
                <div class="stat-value"><?= (int) $preview->findingsCreated ?></div>
            </div>
            <div class="card stat-card">
                <div class="stat-label"><?= _e('vulnerabilities.imports.kpi_unmatched') ?></div>
                <div class="stat-value text-warning"><?= (int) $preview->unmatchedHostsCount ?></div>
            </div>
        </div>
        <?php if (!empty($preview->previewRows)): ?>
            <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="vuln_import_preview" data-fs-title="<?= _e('vulnerabilities.imports.preview_title') ?>">
            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('vulnerabilities.col.asset_host') ?></th>
                            <th><?= _e('vulnerabilities.triage.col_key') ?></th>
                            <th><?= _e('vulnerabilities.col.title') ?></th>
                            <th><?= _e('vulnerabilities.triage.col_severity') ?></th>
                            <th><?= _e('vulnerabilities.imports.col_match') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($preview->previewRows as $row): ?>
                            <tr>
                                <td class="text-mono"><?= e((string) ($row['host'] ?? '–')) ?></td>
                                <td class="text-mono"><?= e((string) ($row['advisory'] ?? $row['cve_or_key'] ?? '–')) ?></td>
                                <td><?= e((string) ($row['title'] ?? '–')) ?></td>
                                <td><span class="badge badge-neutral"><?= e((string) ($row['severity'] ?? 'medium')) ?></span></td>
                                <td><span class="badge <?= !empty($row['matched_ci']) ? 'badge-success' : 'badge-warning' ?>"><?= e((string) ($row['matched_ci'] ?? __('vulnerabilities.imports.unmatched_label'))) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $tableFooterTotal = count($preview->previewRows);
            $tableFooterKey = 'vuln_import_preview';
            require __DIR__ . '/../partials/table_footer.php';
            ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($canManage): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h2><?= svg_icon('upload') ?> <?= _e('vulnerabilities.imports.upload_title') ?></h2>
    </div>
    <div class="card-body">
        <form method="post" action="/vulnerabilities/imports/commit" enctype="multipart/form-data" class="form-stack" id="vuln-import-form">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="imp_conn"><?= _e('vulnerabilities.imports.connector_label') ?> *</label>
                    <select id="imp_conn" name="connector_id" class="form-control" required>
                        <?php foreach ($connectors as $conn): ?>
                            <option value="<?= (int) $conn->id ?>"><?= e($conn->name) ?> (<?= e($conn->providerType->label()) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="imp_scope"><?= _e('vulnerabilities.imports.scope_label') ?></label>
                    <select id="imp_scope" name="scan_scope" class="form-control">
                        <?php foreach ($scanScopes as $sc): ?>
                            <option value="<?= e($sc->value) ?>"><?= e($sc->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group mb-none">
                <label for="imp_file"><?= _e('vulnerabilities.imports.file_label') ?> *</label>
                <input type="file" id="imp_file" name="report_file" class="form-control" accept=".xml,.nessus,.json,.sarif,.csv" required>
            </div>
            <div class="action-group">
                <button type="submit" formaction="/vulnerabilities/imports/preview" class="btn btn-outline btn-sm"><?= svg_icon('eye') ?> <?= _e('vulnerabilities.imports.btn_preview') ?></button>
                <button type="submit" formaction="/vulnerabilities/imports/commit" class="btn btn-primary btn-sm"><?= svg_icon('upload') ?> <?= _e('vulnerabilities.imports.btn_commit') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card<?= table_viewport_class($pagination ?? null, !$canManage && $preview === null) ?>"<?= table_viewport_attrs($pagination ?? null, !$canManage && $preview === null) ?> data-table-fullscreen-card="true" data-fs-key="vuln_imports">
    <div class="card-header">
        <h3><?= _e('vulnerabilities.imports.history_title') ?></h3>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.imports.col_connector') ?></th>
                    <th><?= _e('vulnerabilities.imports.col_trigger') ?></th>
                    <th><?= _e('vulnerabilities.imports.col_scope') ?></th>
                    <th><?= _e('vulnerabilities.imports.col_counts') ?></th>
                    <th><?= _e('vulnerabilities.col.status') ?></th>
                    <th><?= _e('vulnerabilities.imports.col_started') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($scanRuns)): ?>
                    <tr><td colspan="6" class="empty-cell"><?= _e('vulnerabilities.imports.history_empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($scanRuns as $run): ?>
                        <tr>
                            <td class="text-bold"><?= e($run->connectorName ?? ('#' . $run->connectorId)) ?></td>
                            <td><span class="badge badge-neutral"><?= e($run->triggerType) ?></span></td>
                            <td><span class="badge badge-info"><?= e($run->scanScope->label()) ?></span></td>
                            <td class="text-mono text-sm">
                                +<?= (int) $run->findingsCreated ?> / ~<?= (int) $run->findingsUpdated ?> / -<?= (int) $run->findingsAutoClosed ?>
                            </td>
                            <td><span class="badge <?= $run->status === 'success' ? 'badge-success' : ($run->status === 'failed' ? 'badge-danger' : 'badge-warning') ?>"><?= e($run->status) ?></span></td>
                            <td><?= e(format_datetime($run->startedAt)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($scanRuns); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
