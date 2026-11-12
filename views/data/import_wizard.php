<?php
/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var \App\DTOs\ImportPreviewResultDto|null $preview
 * @var string $activeTab
 */
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

$selectedTplId = (int) ($_GET['template_id'] ?? ($preview?->templateId ?? 0));
?>
<div class="card">
    <div class="card-header flex-between">
        <h2>Import-Assistent</h2>
        <div class="action-group">
            <a href="/data/templates/import" class="btn btn-outline btn-sm">Vorlagen verwalten</a>
        </div>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <?php if ($preview === null): ?>
            <form method="post" action="/data/import/preview" enctype="multipart/form-data" class="form-stack">
                <?= \App\Core\Csrf::fields() ?>

                <div class="form-group">
                    <label for="template_id">1. Import-Vorlage auswählen *</label>
                    <select id="template_id" name="template_id" class="form-control" required>
                        <option value="">– Bitte Vorlage wählen –</option>
                        <?php foreach ($templates as $tpl): ?>
                            <option value="<?= (int) $tpl->id ?>" <?= ($selectedTplId === $tpl->id) ? 'selected' : '' ?>>
                                [<?= e($tpl->domain->label()) ?>] <?= e($tpl->name) ?> (<?= e(strtoupper($tpl->format->value)) ?>, <?= (int) count($tpl->fieldMappings) ?> Spalten)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="import_file">2. Datei hochladen (.csv, .json) *</label>
                    <input type="file" id="import_file" name="import_file" class="form-control" accept=".csv,.json" required>
                    <small class="text-muted">CSV-Dateien werden automatisch auf Trennzeichen (Semikolon, Komma, Tab) und UTF-8-Kodierung geprüft.</small>
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-0">
                        <label for="mode">3. Import-Strategie</label>
                        <select id="mode" name="mode" class="form-control">
                            <?php foreach (ImportMode::cases() as $m): ?>
                                <option value="<?= e($m->value) ?>" <?= ($m === ImportMode::UPSERT) ? 'selected' : '' ?>>
                                    <?= e($m->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Abgleich anhand des in der Vorlage hinterlegten Identifikators.</small>
                    </div>

                    <div class="form-group mb-0">
                        <label for="transaction_mode">4. Transaktions- &amp; Fehlerstrategie</label>
                        <select id="transaction_mode" name="transaction_mode" class="form-control">
                            <?php foreach (ImportTransactionMode::cases() as $tm): ?>
                                <option value="<?= e($tm->value) ?>" <?= ($tm === ImportTransactionMode::ROLLBACK_ON_ERROR) ? 'selected' : '' ?>>
                                    <?= e($tm->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Standard: Gesamtabbruch bei Fehlern für konsistente Referenzen.</small>
                    </div>
                </div>

                <div class="form-actions-end">
                    <a href="/data/templates/import" class="btn btn-outline">Abbrechen</a>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('search') ?>
                        Vorschau &amp; Prüfung starten (Testlauf)
                    </button>
                </div>
            </form>

        <?php else: ?>
            <div>
                <div class="flex-between mb-lg">
                    <div>
                        <h3 class="mt-0 mb-0">Prüfbericht: <?= e($preview->filename) ?></h3>
                        <small class="text-muted">
                            Vorlage: <strong><?= e($preview->templateName) ?></strong> (<?= e($preview->domain) ?> / <?= e($preview->entityType) ?>) |
                            Strategie: <strong><?= e($preview->mode->label()) ?></strong> |
                            Transaktion: <strong><?= e($preview->transactionMode->label()) ?></strong>
                        </small>
                    </div>
                    <a href="/data/import" class="btn btn-outline btn-sm">
                        <?= svg_icon('arrow-left') ?> Neue Datei wählen
                    </a>
                </div>

                <div class="import-stats-grid">
                    <div class="import-stat-card">
                        <div class="import-stat-value"><?= (int) $preview->totalRows ?></div>
                        <div class="import-stat-label text-muted">Gesamtzeilen</div>
                    </div>
                    <div class="import-stat-card import-stat-success">
                        <div class="import-stat-value"><?= (int) $preview->insertCount ?></div>
                        <div class="import-stat-label">Neu (Neuanlage)</div>
                    </div>
                    <div class="import-stat-card import-stat-warning">
                        <div class="import-stat-value"><?= (int) $preview->updateCount ?></div>
                        <div class="import-stat-label">Aktualisierung</div>
                    </div>
                    <div class="import-stat-card">
                        <div class="import-stat-value text-muted"><?= (int) $preview->skipCount ?></div>
                        <div class="import-stat-label text-muted">Übersprungen</div>
                    </div>
                    <div class="import-stat-card <?= $preview->errorCount > 0 ? 'import-stat-danger' : '' ?>">
                        <div class="import-stat-value <?= $preview->errorCount === 0 ? 'text-muted' : '' ?>"><?= (int) $preview->errorCount ?></div>
                        <div class="import-stat-label <?= $preview->errorCount === 0 ? 'text-muted' : '' ?>">Fehlerhaft</div>
                    </div>
                </div>

                <?php if ($preview->errorCount > 0 && $preview->transactionMode === ImportTransactionMode::ROLLBACK_ON_ERROR): ?>
                    <div class="alert alert-error mb-lg">
                        <strong>Validierungsfehler festgestellt:</strong> Im strikten Transaktionsmodus ist die Ausführung blockiert. Bitte korrigiere die Quelldatei oder wähle im vorherigen Schritt den Modus „Fehlerhafte Zeilen überspringen“.
                    </div>
                <?php endif; ?>

                <h4>Zeilen-Prüfung (Auszug der ersten <?= (int) count($preview->sampleRows) ?> Zeilen)</h4>
                <div class="import-preview-scroll">
                    <table class="table table-hover table-sm mb-0">
                        <thead>
                            <tr>
                                <th>Zeile</th>
                                <th>Aktion</th>
                                <th>Identifikator</th>
                                <th>Status / Hinweis</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($preview->sampleRows as $row): ?>
                                <tr>
                                    <td><strong>#<?= (int) $row->rowNumber ?></strong></td>
                                    <td>
                                        <?php if ($row->action === 'insert'): ?>
                                            <span class="badge badge-success">Neu</span>
                                        <?php elseif ($row->action === 'update'): ?>
                                            <span class="badge badge-warning">Aktualisierung</span>
                                        <?php elseif ($row->action === 'skip'): ?>
                                            <span class="badge badge-neutral">Übersprungen</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Fehler</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <code><?= e($row->identifierValue ?: '–') ?></code>
                                    </td>
                                    <td>
                                        <?php if (!empty($row->errors)): ?>
                                            <span class="text-danger"><?= e(implode('; ', $row->errors)) ?></span>
                                        <?php else: ?>
                                            <span class="text-success">Gültig</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <form method="post" action="/data/import/execute" class="import-execute-bar">
                    <?= \App\Core\Csrf::fields() ?>
                    <input type="hidden" name="staging_token" value="<?= e($preview->stagingToken) ?>">
                    <input type="hidden" name="template_id" value="<?= (int) $preview->templateId ?>">
                    <input type="hidden" name="mode" value="<?= e($preview->mode->value) ?>">
                    <input type="hidden" name="transaction_mode" value="<?= e($preview->transactionMode->value) ?>">

                    <div>
                        <strong>Bereit zur Ausführung:</strong>
                        <?php if ($preview->canExecute): ?>
                            Es werden <?= (int) ($preview->insertCount + $preview->updateCount) ?> Datensätze verarbeitet.
                        <?php else: ?>
                            Import kann aufgrund von Fehlern im gewählten Modus nicht gestartet werden.
                        <?php endif; ?>
                    </div>

                    <div class="action-group">
                        <a href="/data/import" class="btn btn-outline">Abbrechen</a>
                        <button type="submit" class="btn btn-primary" <?= !$preview->canExecute ? 'disabled' : '' ?>>
                            <?= svg_icon('check') ?>
                            Import verbindlich ausführen
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>
