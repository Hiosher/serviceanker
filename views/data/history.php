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
        <h2>Import-Verlauf &amp; Historie</h2>
        <div class="action-group">
            <a href="/data/import" class="btn btn-primary btn-sm">
                <?= svg_icon('upload') ?> Neuer Import
            </a>
        </div>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <form method="get" action="/data/history" class="data-filter-bar">
            <div class="form-group mb-0">
                <label for="filter_domain">Fachbereich</label>
                <select id="filter_domain" name="domain" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">– Alle Bereiche –</option>
                    <?php foreach ($domains as $d): ?>
                        <option value="<?= e($d->value) ?>" <?= ($selectedDomain === $d->value) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-sm btn-secondary">Filtern</button>
                <?php if ($selectedDomain !== ''): ?>
                    <a href="/data/history" class="btn btn-sm btn-outline">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (empty($jobs)): ?>
            <p class="text-muted mb-0">Bisher wurden keine Import-Aufträge durchgeführt.</p>
        <?php else: ?>
            <div class="table-responsive">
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
                            <th class="text-right">Dateien</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td>
                                    <strong><?= e(\App\Core\View::formatLocal($job->createdAt, 'd.m.Y H:i:s')) ?></strong>
                                </td>
                                <td>
                                    <?= e($job->userName ?: 'Benutzer #' . (int) $job->userId) ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral"><?= e(strtoupper($job->domain)) ?></span>
                                    <div class="fw-bold"><?= e($job->templateName ?: $job->entityType) ?></div>
                                </td>
                                <td>
                                    <div class="fw-bold"><?= e($job->sourceFilename) ?></div>
                                    <div class="text-muted text-mono" title="SHA-256: <?= e($job->fileHashSha256) ?>">
                                        <?= e(substr($job->fileHashSha256, 0, 12)) ?>…
                                    </div>
                                </td>
                                <td>
                                    <div><?= e($job->mode->label()) ?></div>
                                    <small class="text-muted"><?= e($job->transactionMode->label()) ?></small>
                                </td>
                                <td>
                                    <span class="badge <?= e($job->status->badgeClass()) ?>"><?= e($job->status->label()) ?></span>
                                </td>
                                <td>
                                    <div>
                                        <strong><?= (int) $job->totalRows ?></strong> Zeilen
                                    </div>
                                    <small class="text-muted">
                                        +<?= (int) $job->insertedRows ?> neu, <?= (int) $job->updatedRows ?> akt., <?= (int) $job->failedRows ?> Fehler
                                    </small>
                                </td>
                                <td class="text-right cell-nowrap">
                                    <a href="/data/history/<?= (int) $job->id ?>/source" class="btn btn-sm btn-ghost" title="Original-Importdatei herunterladen">
                                        <?= svg_icon('download') ?> Archiv
                                    </a>
                                    <?php if ($job->errorFilepath !== null): ?>
                                        <a href="/data/history/<?= (int) $job->id ?>/errors" class="btn btn-sm btn-outline text-danger" title="Fehler-CSV herunterladen">
                                            <?= svg_icon('warning') ?> Fehler-CSV
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
