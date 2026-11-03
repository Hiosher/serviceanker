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
        <div>
            <h2>Import-Assistent</h2>
        </div>
        <div class="actions">
            <a href="/data/templates/import" class="btn btn-outline btn-sm">Vorlagen verwalten</a>
        </div>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <?php if ($preview === null): ?>
            <!-- SCHRITT 1: UPLOAD & VORLAGE WÄHLEN -->
            <form method="post" action="/data/import/preview" enctype="multipart/form-data" class="form">
                <?= \App\Core\Csrf::fields() ?>

                <div class="form-group mb-md">
                    <label for="template_id" style="font-weight:600;">1. Import-Vorlage auswählen *</label>
                    <select id="template_id" name="template_id" class="form-control" required>
                        <option value="">– Bitte Vorlage wählen –</option>
                        <?php foreach ($templates as $tpl): ?>
                            <option value="<?= $tpl->id ?>" <?= ($selectedTplId === $tpl->id) ? 'selected' : '' ?>>
                                [<?= e($tpl->domain->label()) ?>] <?= e($tpl->name) ?> (<?= e(strtoupper($tpl->format->value)) ?>, <?= count($tpl->fieldMappings) ?> Spalten)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-md">
                    <label for="import_file" style="font-weight:600;">2. Datei hochladen (.csv, .json) *</label>
                    <input type="file" id="import_file" name="import_file" class="form-control" accept=".csv,.json" required>
                    <small style="color:var(--text-muted);display:block;margin-top:0.3rem;">
                        CSV-Dateien werden automatisch auf Trennzeichen (Semikolon, Komma, Tab) und UTF-8-Encoding geprüft.
                    </small>
                </div>

                <div class="grid-two-col mb-lg" style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-top:1.5rem;">
                    <div class="form-group mb-0">
                        <label for="mode" style="font-weight:600;">3. Import-Strategie</label>
                        <select id="mode" name="mode" class="form-control">
                            <?php foreach (ImportMode::cases() as $m): ?>
                                <option value="<?= e($m->value) ?>" <?= ($m === ImportMode::UPSERT) ? 'selected' : '' ?>>
                                    <?= e($m->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color:var(--text-muted);display:block;margin-top:0.35rem;">
                            Ermittelt anhand des in der Vorlage hinterlegten Identifikators.
                        </small>
                    </div>

                    <div class="form-group mb-0">
                        <label for="transaction_mode" style="font-weight:600;">4. Transaktions- &amp; Fehlerstrategie</label>
                        <select id="transaction_mode" name="transaction_mode" class="form-control">
                            <?php foreach (ImportTransactionMode::cases() as $tm): ?>
                                <option value="<?= e($tm->value) ?>" <?= ($tm === ImportTransactionMode::ROLLBACK_ON_ERROR) ? 'selected' : '' ?>>
                                    <?= e($tm->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color:var(--text-muted);display:block;margin-top:0.35rem;">
                            Standard: All-or-Nothing für 100% referenzielle Konsistenz.
                        </small>
                    </div>
                </div>

                <div class="form-actions mt-lg" style="margin-top:2rem;display:flex;gap:1rem;">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('search', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?>
                        Vorschau &amp; Validierung starten (Dry-Run)
                    </button>
                    <a href="/data/templates/import" class="btn btn-ghost">Abbrechen</a>
                </div>
            </form>

        <?php else: ?>
            <!-- SCHRITT 2 & 3: VALIDIERUNGS-PRÜFBERICHT & AUSFÜHRUNG -->
            <div class="preview-results mb-lg">
                <div class="flex-between mb-md" style="align-items:center;">
                    <div>
                        <h3 style="margin:0 0 0.25rem;">Prüfbericht: <?= e($preview->filename) ?></h3>
                        <div style="font-size:0.85rem;color:var(--text-muted);">
                            Vorlage: <strong><?= e($preview->templateName) ?></strong> (<?= e($preview->domain) ?> / <?= e($preview->entityType) ?>) |
                            Strategie: <strong><?= e($preview->mode->label()) ?></strong> |
                            Transaktion: <strong><?= e($preview->transactionMode->label()) ?></strong>
                        </div>
                    </div>
                    <a href="/data/import" class="btn btn-outline btn-sm">
                        &larr; Neue Datei wählen
                    </a>
                </div>

                <!-- KPI-Zusammenfassung -->
                <div class="grid-stats" style="display:grid;grid-template-columns:repeat(5, 1fr);gap:1rem;margin-bottom:1.5rem;">
                    <div class="stat-card" style="background:var(--bg-subtle,#f8fafc);padding:1rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);text-align:center;">
                        <div style="font-size:1.5rem;font-weight:700;"><?= $preview->totalRows ?></div>
                        <div style="font-size:0.8rem;color:var(--text-muted);">Gesamtzeilen</div>
                    </div>
                    <div class="stat-card" style="background:var(--bg-subtle,#f0fdf4);padding:1rem;border-radius:6px;border:1px solid var(--border-color,#bbf7d0);text-align:center;">
                        <div style="font-size:1.5rem;font-weight:700;color:var(--success);"><?= $preview->insertCount ?></div>
                        <div style="font-size:0.8rem;color:var(--success);">Neu (Insert)</div>
                    </div>
                    <div class="stat-card" style="background:var(--bg-subtle,#fefce8);padding:1rem;border-radius:6px;border:1px solid var(--border-color,#fef08a);text-align:center;">
                        <div style="font-size:1.5rem;font-weight:700;color:var(--warning);"><?= $preview->updateCount ?></div>
                        <div style="font-size:0.8rem;color:var(--warning);">Aktualisierung (Update)</div>
                    </div>
                    <div class="stat-card" style="background:var(--bg-subtle,#f8fafc);padding:1rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);text-align:center;">
                        <div style="font-size:1.5rem;font-weight:700;color:var(--text-muted);"><?= $preview->skipCount ?></div>
                        <div style="font-size:0.8rem;color:var(--text-muted);">Übersprungen</div>
                    </div>
                    <div class="stat-card" style="background:<?= $preview->errorCount > 0 ? 'var(--bg-subtle,#fef2f2)' : 'var(--bg-subtle,#f8fafc)' ?>;padding:1rem;border-radius:6px;border:1px solid <?= $preview->errorCount > 0 ? 'var(--danger,#fecaca)' : 'var(--border-color,#e2e8f0)' ?>;text-align:center;">
                        <div style="font-size:1.5rem;font-weight:700;color:<?= $preview->errorCount > 0 ? 'var(--danger)' : 'var(--text-muted)' ?>;"><?= $preview->errorCount ?></div>
                        <div style="font-size:0.8rem;color:<?= $preview->errorCount > 0 ? 'var(--danger)' : 'var(--text-muted)' ?>;">Fehlerhaft</div>
                    </div>
                </div>

                <?php if ($preview->errorCount > 0 && $preview->transactionMode === ImportTransactionMode::ROLLBACK_ON_ERROR): ?>
                    <div class="alert alert-danger" style="margin-bottom:1.5rem;display:flex;align-items:center;gap:0.75rem;">
                        <?= svg_icon('warning', ['style' => 'width:20px;height:20px;flex-shrink:0;']) ?>
                        <div>
                            <strong>Validierungsfehler festgestellt:</strong> Da der strikte Transaktionsmodus (All-or-Nothing) gewählt wurde, ist die Ausführung blockiert. Bitte korrigieren Sie die Quelldatei oder wählen Sie im vorherigen Schritt den Modus „Fehlerhafte Zeilen überspringen“.
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Vorschautabelle der Zeilen -->
                <h4 style="margin-bottom:0.5rem;">Zeilen-Prüfung (Auszug der ersten <?= count($preview->sampleRows) ?> Zeilen)</h4>
                <div style="max-height:350px;overflow-y:auto;border:1px solid var(--border-color,#e2e8f0);border-radius:6px;margin-bottom:1.5rem;">
                    <table class="table table-hover table-sm" style="margin-bottom:0;">
                        <thead>
                            <tr>
                                <th style="width:70px;">Zeile</th>
                                <th style="width:120px;">Aktion</th>
                                <th style="width:180px;">Identifikator</th>
                                <th>Status / Validierungshinweis</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($preview->sampleRows as $row): ?>
                                <tr>
                                    <td><strong>#<?= $row->rowNumber ?></strong></td>
                                    <td>
                                        <?php if ($row->action === 'insert'): ?>
                                            <span class="badge badge-success">Neu</span>
                                        <?php elseif ($row->action === 'update'): ?>
                                            <span class="badge badge-warning">Update</span>
                                        <?php elseif ($row->action === 'skip'): ?>
                                            <span class="badge badge-secondary">Skip</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Fehler</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <code><?= e($row->identifierValue ?: '–') ?></code>
                                    </td>
                                    <td>
                                        <?php if (!empty($row->errors)): ?>
                                            <div style="color:var(--danger,#dc2626);font-size:0.85rem;">
                                                <?= e(implode('; ', $row->errors)) ?>
                                            </div>
                                        <?php else: ?>
                                            <span style="color:#16a34a;font-size:0.85rem;">Valide</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Formular zur endgültigen Ausführung -->
                <form method="post" action="/data/import/execute" style="background:var(--bg-subtle,#f8fafc);padding:1.25rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;">
                    <?= \App\Core\Csrf::fields() ?>
                    <input type="hidden" name="staging_token" value="<?= e($preview->stagingToken) ?>">
                    <input type="hidden" name="template_id" value="<?= $preview->templateId ?>">
                    <input type="hidden" name="mode" value="<?= e($preview->mode->value) ?>">
                    <input type="hidden" name="transaction_mode" value="<?= e($preview->transactionMode->value) ?>">

                    <div>
                        <strong>Bereit zur Ausführung:</strong>
                        <?php if ($preview->canExecute): ?>
                            Es werden <?= ($preview->insertCount + $preview->updateCount) ?> Datensätze verarbeitet.
                        <?php else: ?>
                            Import kann aufgrund von Fehlern im gewählten Modus nicht gestartet werden.
                        <?php endif; ?>
                    </div>

                    <div style="display:flex;gap:0.75rem;">
                        <a href="/data/import" class="btn btn-ghost">Abbrechen</a>
                        <button type="submit" class="btn btn-primary" <?= !$preview->canExecute ? 'disabled' : '' ?>>
                            <?= svg_icon('check', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?>
                            Import jetzt verbindlich ausführen
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>
