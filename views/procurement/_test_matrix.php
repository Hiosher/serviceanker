<?php
declare(strict_types=1);

/**
 * ServiceAnker – Test- & Qualitätssicherungs-Matrix (F-047)
 *
 * @var \App\Models\AppProcurementRequest $procurement
 * @var \App\Models\AppProcurementGateInstance $gate
 * @var list<\App\Models\AppProcurementTestCase> $testCases
 * @var \App\Services\AppProcurementTestService $testService
 * @var bool $canDecideThisGate
 * @var bool $canReassignThisGate
 * @var array<int, string> $userMap
 * @var array<string, string> $roleMap
 * @var array<int, string> $serviceCenterMap
 * @var array<int, string> $positionMap
 */

$summary = $testService->getTestSummary($gate->id);
$isEditable = $canDecideThisGate && $gate->isActionable() && !$procurement->status->isTerminal();
?>

<div class="test-matrix-container mt-3 mb-3 p-3" style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;" id="test-matrix-<?= (int) $gate->id ?>">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="h6 mb-1 font-weight-bold" style="color:#0f172a;">
                🧪 Test- & Qualitätssicherungs-Dokumentation
            </h5>
            <div class="small text-muted">
                Strukturierte Erfassung der getesteten Funktionen und Nachweise für dieses Gate
            </div>
        </div>
        <div class="d-flex align-items-center gap-1">
            <span class="badge badge-neutral" title="Gesamtzahl">Gesamt: <?= $summary->totalCount ?></span>
            <span class="badge badge-success" title="Bestanden">✅ <?= $summary->passedCount ?></span>
            <?php if ($summary->passedWithConditionsCount > 0): ?>
                <span class="badge badge-warning" title="Mit Mängeln">⚠️ <?= $summary->passedWithConditionsCount ?></span>
            <?php endif; ?>
            <?php if ($summary->failedCount > 0): ?>
                <span class="badge badge-error" title="Fehlgeschlagen">❌ <?= $summary->failedCount ?></span>
            <?php endif; ?>
            <?php if ($summary->pendingCount > 0): ?>
                <span class="badge badge-neutral" title="Offen">⏳ <?= $summary->pendingCount ?></span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($summary->failedCount > 0): ?>
        <div class="alert alert-danger p-2 mb-3 small d-flex align-items-center gap-2" style="background:#fef2f2;border:1px solid #f87171;color:#991b1b;border-radius:4px;">
            <span>🚫</span>
            <div>
                <strong>Freigabesperre aktiv:</strong> Mindestens ein Testfall ist im Status „Fehlgeschlagen“. Dieses Gate kann nicht freigegeben werden, bis die Fehler behoben sind oder ein begründetes Ablehnungsvotum erteilt wird.
            </div>
        </div>
    <?php elseif ($summary->totalCount === 0): ?>
        <div class="alert alert-warning p-2 mb-3 small d-flex align-items-center gap-2" style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;border-radius:4px;">
            <span>ℹ️</span>
            <div>
                <strong>Testfälle erforderlich:</strong> Bitte dokumentieren Sie mindestens eine getestete Funktion in der Tabelle, bevor Sie die Freigabe erteilen.
            </div>
        </div>
    <?php endif; ?>

    <!-- Testfall-Tabelle -->
    <div class="table-responsive mb-3" style="background:#ffffff;border:1px solid #e2e8f0;border-radius:4px;">
        <table class="table table-sm table-hover mb-0" style="font-size:0.875rem;">
            <thead class="thead-light" style="background:#f1f5f9;">
                <tr>
                    <th style="width:40px;">#</th>
                    <th style="width:24%;">Funktionsbezeichnung / Testfall</th>
                    <th style="width:22%;">Erwartetes Verhalten</th>
                    <th style="width:14%;">Status</th>
                    <th style="width:22%;">Festgestelltes Ergebnis</th>
                    <th style="width:18%;">Screenshots / Nachweise</th>
                    <?php if ($isEditable): ?>
                        <th style="width:60px;" class="text-right">Aktion</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody id="test-cases-body-<?= (int) $gate->id ?>">
                <?php if ($testCases === []): ?>
                    <tr id="no-test-cases-row-<?= (int) $gate->id ?>">
                        <td colspan="<?= $isEditable ? 7 : 6 ?>" class="text-center text-muted py-3">
                            <em>Noch keine Testfälle dokumentiert.</em>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($testCases as $tc): ?>
                        <tr id="test-case-row-<?= (int) $tc->id ?>" class="test-case-row" data-case-id="<?= (int) $tc->id ?>" tabindex="0">
                            <td class="text-muted font-weight-bold"><?= (int) $tc->sortOrder ?></td>
                            <td>
                                <strong><?= e($tc->testCaseTitle) ?></strong>
                                <?php if ($tc->executedByName): ?>
                                    <div class="small text-muted" style="font-size:0.75rem;">
                                        👤 <?= e($tc->executedByName) ?>
                                        <?= $tc->executedAt ? ' (' . e($tc->executedAt->format('d.m.Y H:i')) . ')' : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted small">
                                <?= e($tc->expectedBehavior ?? '–') ?>
                            </td>
                            <td>
                                <?php if ($isEditable): ?>
                                    <select class="form-control form-control-xs font-weight-bold"
                                            style="height:28px;padding:2px 6px;font-size:0.75rem;"
                                            onchange="updateTestCaseStatus(<?= (int) $procurement->id ?>, <?= (int) $gate->id ?>, <?= (int) $tc->id ?>, this.value)">
                                        <option value="pending" <?= $tc->testStatus === \App\Enums\ProcurementTestStatus::PENDING ? 'selected' : '' ?>>⏳ Offen</option>
                                        <option value="passed" <?= $tc->testStatus === \App\Enums\ProcurementTestStatus::PASSED ? 'selected' : '' ?>>✅ Bestanden</option>
                                        <option value="passed_with_conditions" <?= $tc->testStatus === \App\Enums\ProcurementTestStatus::PASSED_WITH_CONDITIONS ? 'selected' : '' ?>>⚠️ Mit Mängeln</option>
                                        <option value="failed" <?= $tc->testStatus === \App\Enums\ProcurementTestStatus::FAILED ? 'selected' : '' ?>>❌ Fehlgeschlagen</option>
                                    </select>
                                <?php else: ?>
                                    <span class="badge <?= e($tc->testStatus->badgeClass()) ?>">
                                        <?= e($tc->testStatus->label()) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($isEditable): ?>
                                    <div class="d-flex align-items-center gap-1">
                                        <span id="actual-text-<?= (int) $tc->id ?>"><?= e($tc->actualResult ?? '–') ?></span>
                                        <button type="button" class="btn btn-link btn-xs p-0 text-muted ml-1"
                                                title="Bemerkung bearbeiten"
                                                onclick="editActualResult(<?= (int) $procurement->id ?>, <?= (int) $gate->id ?>, <?= (int) $tc->id ?>, '<?= e(addslashes($tc->actualResult ?? '')) ?>')">
                                            ✏️
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <?= e($tc->actualResult ?? '–') ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="screenshot-pool-<?= (int) $tc->id ?> d-flex flex-wrap gap-1 align-items-center mb-1">
                                    <?php foreach ($tc->screenshots as $sc): ?>
                                        <a href="/app-procurement/<?= (int) $procurement->id ?>/attachments/<?= (int) $sc->id ?>/download?inline=1"
                                           target="_blank"
                                           class="badge badge-light p-1 d-inline-flex align-items-center gap-1"
                                           style="border:1px solid #cbd5e1;text-decoration:none;"
                                           title="<?= e($sc->originalFilename) ?> (SHA-256: <?= substr($sc->sha256Hash, 0, 16) ?>...)">
                                            📷 <span class="small" style="max-width:110px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($sc->originalFilename) ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($isEditable): ?>
                                    <div class="screenshot-dropzone-<?= (int) $tc->id ?> small text-muted p-1"
                                         style="border:1px dashed #cbd5e1;border-radius:4px;background:#f8fafc;cursor:pointer;font-size:0.75rem;"
                                         onclick="triggerScreenshotUpload(<?= (int) $procurement->id ?>, <?= (int) $tc->id ?>)"
                                         title="Klicken zum Auswählen oder Bild per Ctrl+V einfügen">
                                        ➕ Screenshot anfügen (oder <kbd>Ctrl+V</kbd>)
                                    </div>
                                    <input type="file"
                                           id="file-input-<?= (int) $tc->id ?>"
                                           style="display:none;"
                                           accept="image/*,application/pdf"
                                           onchange="handleScreenshotFileInput(<?= (int) $procurement->id ?>, <?= (int) $tc->id ?>, this)">
                                <?php endif; ?>
                            </td>
                            <?php if ($isEditable): ?>
                                <td class="text-right">
                                    <form method="post"
                                          action="/app-procurement/<?= (int) $procurement->id ?>/test-cases/<?= (int) $tc->id ?>/delete"
                                          onsubmit="return confirm('Möchten Sie diesen Testfall wirklich löschen?');"
                                          style="display:inline;">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-link btn-xs text-danger p-0" title="Testfall löschen">
                                            🗑️
                                        </button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Neuer Testfall hinzufügen (Inline) -->
    <?php if ($isEditable): ?>
        <details class="mb-2" style="background:#ffffff;border:1px solid #cbd5e1;border-radius:4px;padding:0.5rem;">
            <summary class="small font-weight-bold" style="cursor:pointer;color:#2563eb;">
                ➕ Weiteren Testfall manuell hinzufügen
            </summary>
            <form method="post" action="/app-procurement/<?= (int) $procurement->id ?>/gates/<?= (int) $gate->id ?>/test-cases" class="mt-2">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <div class="row">
                    <div class="col-md-5 form-group mb-2">
                        <label class="small font-weight-bold">Funktionsbezeichnung / Testfall *</label>
                        <input type="text" name="test_case_title" class="form-control form-control-sm" required placeholder="z. B. Excel-Export großer Datenmengen">
                    </div>
                    <div class="col-md-4 form-group mb-2">
                        <label class="small font-weight-bold">Erwartetes Verhalten</label>
                        <input type="text" name="expected_behavior" class="form-control form-control-sm" placeholder="z. B. Exportdatei wird innerhalb von 5s generiert">
                    </div>
                    <div class="col-md-3 form-group mb-2">
                        <label class="small font-weight-bold">Erstes Ergebnis</label>
                        <select name="test_status" class="form-control form-control-sm">
                            <option value="pending">Offen (Nicht ausgeführt)</option>
                            <option value="passed">Bestanden</option>
                            <option value="passed_with_conditions">Bestanden mit Mängeln</option>
                            <option value="failed">Fehlgeschlagen</option>
                        </select>
                    </div>
                </div>
                <div class="form-group mb-2">
                    <label class="small text-muted">Bemerkung / Festgestelltes Verhalten (optional):</label>
                    <textarea name="actual_result" class="form-control form-control-sm" rows="1" placeholder="Details zum Testverlauf..."></textarea>
                </div>
                <div class="text-right">
                    <button type="submit" class="btn btn-primary btn-sm">
                        Testfall anlegen
                    </button>
                </div>
            </form>
        </details>
    <?php endif; ?>
</div>

<script>
if (typeof window.testMatrixHandlersInitialized === 'undefined') {
    window.testMatrixHandlersInitialized = true;

    // Clipboard Paste Handler für Screenshots
    window.addEventListener('paste', function(e) {
        var activeCaseRow = document.activeElement ? document.activeElement.closest('.test-case-row') : null;
        if (!activeCaseRow) {
            // Falls keine Zeile aktiv fokussiert ist, die erste sichtbare Zeile prüfen
            var rows = document.querySelectorAll('.test-case-row');
            if (rows.length === 1) {
                activeCaseRow = rows[0];
            }
        }
        if (!activeCaseRow) return;

        var caseId = activeCaseRow.getAttribute('data-case-id');
        var items = (e.clipboardData || e.originalEvent.clipboardData).items;
        for (var i = 0; i < items.length; i++) {
            if (items[i].type.indexOf('image') === 0) {
                var blob = items[i].getAsFile();
                var reader = new FileReader();
                reader.onload = function(evt) {
                    uploadScreenshotBase64(caseId, evt.target.result);
                };
                reader.readAsDataURL(blob);
                e.preventDefault();
                break;
            }
        }
    });

    window.triggerScreenshotUpload = function(procId, caseId) {
        var input = document.getElementById('file-input-' + caseId);
        if (input) input.click();
    };

    window.handleScreenshotFileInput = function(procId, caseId, input) {
        if (!input.files || input.files.length === 0) return;
        var file = input.files[0];
        var reader = new FileReader();
        reader.onload = function(evt) {
            uploadScreenshotBase64(caseId, evt.target.result, file.name);
        };
        reader.readAsDataURL(file);
    };

    window.uploadScreenshotBase64 = function(caseId, dataUri, filename) {
        var row = document.getElementById('test-case-row-' + caseId);
        if (!row) return;

        var procId = <?= (int) $procurement->id ?>;
        var formData = new FormData();
        formData.append('data_uri', dataUri);
        formData.append('filename', filename || ('screenshot_' + Date.now() + '.png'));

        var csrfMeta = document.querySelector('input[name="_csrf_token"]');
        if (csrfMeta) formData.append('_csrf_token', csrfMeta.value);

        fetch('/app-procurement/' + procId + '/test-cases/' + caseId + '/screenshots', {
            method: 'POST',
            body: formData,
            headers: { 'Accept': 'application/json' }
        })
        .then(function(res) { return res.json(); })
        .then(function(json) {
            if (json.success && json.attachment) {
                var pool = document.querySelector('.screenshot-pool-' + caseId);
                if (pool) {
                    var badge = document.createElement('a');
                    badge.href = json.attachment.download_url;
                    badge.target = '_blank';
                    badge.className = 'badge badge-light p-1 d-inline-flex align-items-center gap-1';
                    badge.style.border = '1px solid #cbd5e1';
                    badge.style.textDecoration = 'none';
                    badge.innerHTML = '📷 <span class="small" style="max-width:110px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + (json.attachment.original_filename || 'screenshot.png') + '</span>';
                    pool.appendChild(badge);
                }
            } else {
                alert('Upload fehlgeschlagen: ' + (json.error || 'Unbekannter Fehler'));
            }
        })
        .catch(function(err) {
            alert('Netzwerkfehler beim Upload: ' + err.message);
        });
    };

    window.updateTestCaseStatus = function(procId, gateId, caseId, newStatus) {
        var formData = new FormData();
        formData.append('test_case_id', caseId);
        formData.append('test_status', newStatus);

        var row = document.getElementById('test-case-row-' + caseId);
        var titleEl = row ? row.querySelector('strong') : null;
        if (titleEl) formData.append('test_case_title', titleEl.innerText.trim());

        var csrfMeta = document.querySelector('input[name="_csrf_token"]');
        if (csrfMeta) formData.append('_csrf_token', csrfMeta.value);

        fetch('/app-procurement/' + procId + '/gates/' + gateId + '/test-cases', {
            method: 'POST',
            body: formData,
            headers: { 'Accept': 'application/json' }
        })
        .then(function(res) { return res.json(); })
        .then(function(json) {
            if (json.success) {
                // Seite aktualisieren um Freigabesperre-Badges und Summary zu refreshen
                window.location.reload();
            } else {
                alert('Fehler beim Aktualisieren: ' + (json.error || 'Fehler'));
            }
        })
        .catch(function(err) {
            alert('Netzwerkfehler: ' + err.message);
        });
    };

    window.editActualResult = function(procId, gateId, caseId, currentVal) {
        var newVal = prompt('Festgestelltes Ergebnis / Bemerkung:', currentVal);
        if (newVal === null) return;

        var formData = new FormData();
        formData.append('test_case_id', caseId);
        formData.append('actual_result', newVal);

        var row = document.getElementById('test-case-row-' + caseId);
        var titleEl = row ? row.querySelector('strong') : null;
        if (titleEl) formData.append('test_case_title', titleEl.innerText.trim());

        var csrfMeta = document.querySelector('input[name="_csrf_token"]');
        if (csrfMeta) formData.append('_csrf_token', csrfMeta.value);

        fetch('/app-procurement/' + procId + '/gates/' + gateId + '/test-cases', {
            method: 'POST',
            body: formData,
            headers: { 'Accept': 'application/json' }
        })
        .then(function(res) { return res.json(); })
        .then(function(json) {
            if (json.success) {
                var textEl = document.getElementById('actual-text-' + caseId);
                if (textEl) textEl.innerText = newVal || '–';
            } else {
                alert('Fehler beim Speichern: ' + (json.error || 'Fehler'));
            }
        });
    };
}
</script>
