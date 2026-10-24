<?php
/**
 * @var list<\App\Models\ImportJob> $jobs
 * @var string $selectedDomain
 * @var list<\App\Enums\ImportExportDomain> $domains
 * @var string $activeTab
 */
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Import-Verlauf &amp; Historie</h2>
        </div>
        <div class="actions">
            <a href="/data/import" class="btn btn-primary btn-sm">
                <?= svg_icon('upload', ['style' => 'width:14px;height:14px;margin-right:0.3rem;']) ?> Neuer Import
            </a>
        </div>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <!-- Filterleiste -->
        <form method="get" action="/data/history" class="filter-bar mb-lg" style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;background:var(--bg-subtle,#f8fafc);padding:0.75rem 1rem;border-radius:var(--radius-md,6px);border:1px solid var(--border-color,#e2e8f0);margin-bottom:1.5rem;">
            <div class="form-group mb-0" style="min-width:200px;">
                <label for="filter_domain" style="font-size:0.85rem;font-weight:600;">Bereich</label>
                <select id="filter_domain" name="domain" class="form-control form-control-sm">
                    <option value="">– Alle Bereiche –</option>
                    <?php foreach ($domains as $d): ?>
                        <option value="<?= e($d->value) ?>" <?= ($selectedDomain === $d->value) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions mb-0">
                <button type="submit" class="btn btn-sm btn-outline">Filtern</button>
                <?php if ($selectedDomain !== ''): ?>
                    <a href="/data/history" class="btn btn-sm btn-ghost">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (empty($jobs)): ?>
            <div class="alert alert-info">
                Bisher wurden keine Import-Aufträge durchgeführt.
            </div>
        <?php else: ?>
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Zeitpunkt</th>
                        <th>Benutzer</th>
                        <th>Bereich &amp; Vorlage</th>
                        <th>Quelldatei</th>
                        <th>Strategie</th>
                        <th>Status</th>
                        <th>Ergebnis</th>
                        <th style="text-align:right;">Dateien</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jobs as $job): ?>
                        <tr>
                            <td>
                                <strong><?= e(\App\Core\View::formatLocal($job->createdAt, 'd.m.Y H:i:s')) ?></strong>
                            </td>
                            <td>
                                <?= e($job->userName ?: "Benutzer #{$job->userId}") ?>
                            </td>
                            <td>
                                <span class="badge badge-secondary"><?= e(strtoupper($job->domain)) ?></span>
                                <div style="font-size:0.85rem;font-weight:600;margin-top:0.2rem;"><?= e($job->templateName ?: $job->entityType) ?></div>
                            </td>
                            <td>
                                <div style="font-weight:600;font-size:0.85rem;"><?= e($job->sourceFilename) ?></div>
                                <div style="font-size:0.75rem;color:var(--text-muted);font-family:monospace;" title="SHA-256: <?= e($job->fileHashSha256) ?>">
                                    <?= substr($job->fileHashSha256, 0, 12) ?>...
                                </div>
                            </td>
                            <td>
                                <div style="font-size:0.8rem;"><?= e($job->mode->label()) ?></div>
                                <div style="font-size:0.75rem;color:var(--text-muted);"><?= e($job->transactionMode->label()) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= e($job->status->badgeClass()) ?>"><?= e($job->status->label()) ?></span>
                            </td>
                            <td>
                                <div style="font-size:0.85rem;">
                                    <strong><?= $job->totalRows ?></strong> Zeilen
                                </div>
                                <div style="font-size:0.75rem;color:var(--text-muted);">
                                    +<?= $job->insertedRows ?> neu, <?= $job->updatedRows ?> akt., <?= $job->failedRows ?> Fehler
                                </div>
                            </td>
                            <td style="text-align:right;white-space:nowrap;">
                                <a href="/data/history/<?= $job->id ?>/source" class="btn btn-sm btn-ghost" title="Original-Importdatei herunterladen">
                                    <?= svg_icon('download', ['style' => 'width:14px;height:14px;margin-right:0.2rem;']) ?> Archiv
                                </a>
                                <?php if ($job->errorFilepath !== null): ?>
                                    <a href="/data/history/<?= $job->id ?>/errors" class="btn btn-sm btn-outline text-danger" title="Fehler-CSV herunterladen">
                                        <?= svg_icon('warning', ['style' => 'width:14px;height:14px;margin-right:0.2rem;']) ?> Fehler-CSV
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
