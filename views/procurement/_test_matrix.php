<?php
declare(strict_types=1);

/**
 * ServiceAnker – Test- & Qualitätssicherungs-Matrix (F-047)
 *
 * @var \App\Models\AppProcurementRequest $procurement
 * @var \App\Models\AppProcurementGateInstance $gate
 * @var list<\App\Models\AppProcurementTestCase> $testCases
 * @var array<int, \App\DTOs\Procurement\ProcurementTestSummaryDto> $testSummariesByGate
 * @var bool $canDecideThisGate
 * @var bool $canReassignThisGate
 */

$summary = $testSummariesByGate[$gate->id] ?? new \App\DTOs\Procurement\ProcurementTestSummaryDto(
    totalCount: 0,
    passedCount: 0,
    passedWithConditionsCount: 0,
    failedCount: 0,
    pendingCount: 0,
    isReadyForApproval: false,
    blockingReasons: ['Mindestens ein Testfall muss dokumentiert sein.'],
);
$isEditable = $canDecideThisGate && $gate->isActionable() && !$procurement->status->isTerminal();
?>

<div class="proc-test-matrix" data-test-matrix="1" id="test-matrix-<?= e((string) $gate->id) ?>">
    <div class="proc-toolbar" style="margin-bottom: 0.85rem;">
        <div>
            <h5 class="h6 mb-0" style="display: flex; align-items: center; gap: 0.4rem;">
                <?= svg_icon('check-square') ?>
                <span>Test-Dokumentation &amp; Nachweise</span>
            </h5>
        </div>
        <div class="proc-toolbar-actions">
            <span class="badge badge-neutral">Gesamt: <?= e((string) $summary->totalCount) ?></span>
            <span class="badge badge-success">Bestanden: <?= e((string) $summary->passedCount) ?></span>
            <?php if ($summary->passedWithConditionsCount > 0): ?>
                <span class="badge badge-warning">Mit Mängeln: <?= e((string) $summary->passedWithConditionsCount) ?></span>
            <?php endif; ?>
            <?php if ($summary->failedCount > 0): ?>
                <span class="badge badge-danger">Fehlgeschlagen: <?= e((string) $summary->failedCount) ?></span>
            <?php endif; ?>
            <?php if ($summary->pendingCount > 0): ?>
                <span class="badge badge-neutral">Offen: <?= e((string) $summary->pendingCount) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($summary->failedCount > 0): ?>
        <div class="alert alert-error mb-3 small" style="display: flex; align-items: flex-start; gap: 0.5rem;">
            <?= svg_icon('alert-circle') ?>
            <div>
                <strong>Freigabesperre aktiv:</strong> Mindestens ein Testfall hat den Status „Fehlgeschlagen“. Dieser Prüfschritt kann erst freigegeben werden, wenn die Fehler behoben sind oder eine begründete Ablehnung erfolgt.
            </div>
        </div>
    <?php elseif ($summary->totalCount === 0): ?>
        <div class="alert alert-warning mb-3 small" style="display: flex; align-items: flex-start; gap: 0.5rem;">
            <?= svg_icon('info') ?>
            <div>
                <strong>Testfälle erforderlich:</strong> Bitte dokumentiere mindestens eine getestete Funktion in der Tabelle, bevor du die Freigabe erteilst.
            </div>
        </div>
    <?php endif; ?>

    <div class="table-responsive mb-3">
        <table class="table mb-0">
            <thead>
                <tr>
                    <th class="text-right" style="width: 48px;">#</th>
                    <th>Funktionsbezeichnung / Testfall</th>
                    <th>Erwartetes Verhalten</th>
                    <th style="width: 170px;">Status</th>
                    <th>Festgestelltes Ergebnis</th>
                    <th>Nachweise</th>
                    <?php if ($isEditable): ?>
                        <th class="text-right" style="width: 64px;">Aktion</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody id="test-cases-body-<?= e((string) $gate->id) ?>">
                <?php if ($testCases === []): ?>
                    <tr id="no-test-cases-row-<?= e((string) $gate->id) ?>">
                        <td colspan="<?= $isEditable ? '7' : '6' ?>" class="text-center text-muted">
                            Noch keine Testfälle dokumentiert.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($testCases as $tc): ?>
                        <tr id="test-case-row-<?= e((string) $tc->id) ?>"
                            class="test-case-row"
                            data-case-id="<?= e((string) $tc->id) ?>"
                            data-proc-id="<?= e((string) $procurement->id) ?>"
                            tabindex="0">
                            <td class="text-right text-muted"><?= e((string) $tc->sortOrder) ?></td>
                            <td>
                                <strong data-case-title><?= e($tc->testCaseTitle) ?></strong>
                                <?php if ($tc->executedByName): ?>
                                    <div class="small text-muted">
                                        <?= e($tc->executedByName) ?><?= $tc->executedAt ? ' · <span class="text-mono">' . e($tc->executedAt->format('d.m.Y H:i')) . '</span>' : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-muted small">
                                <?= e($tc->expectedBehavior ?? '–') ?>
                            </td>
                            <td>
                                <?php if ($isEditable): ?>
                                    <select class="form-control form-control-sm"
                                            aria-label="Teststatus ändern"
                                            data-test-status-select="1"
                                            data-proc-id="<?= e((string) $procurement->id) ?>"
                                            data-gate-id="<?= e((string) $gate->id) ?>"
                                            data-case-id="<?= e((string) $tc->id) ?>">
                                        <option value="pending" <?= $tc->testStatus === \App\Enums\ProcurementTestStatus::PENDING ? 'selected' : '' ?>>Offen</option>
                                        <option value="passed" <?= $tc->testStatus === \App\Enums\ProcurementTestStatus::PASSED ? 'selected' : '' ?>>Bestanden</option>
                                        <option value="passed_with_conditions" <?= $tc->testStatus === \App\Enums\ProcurementTestStatus::PASSED_WITH_CONDITIONS ? 'selected' : '' ?>>Mit Mängeln</option>
                                        <option value="failed" <?= $tc->testStatus === \App\Enums\ProcurementTestStatus::FAILED ? 'selected' : '' ?>>Fehlgeschlagen</option>
                                    </select>
                                <?php else: ?>
                                    <span class="badge <?= e($tc->testStatus->badgeClass()) ?>">
                                        <?= e($tc->testStatus->label()) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($isEditable): ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.4rem;">
                                        <span id="actual-text-<?= e((string) $tc->id) ?>"><?= e($tc->actualResult ?? '–') ?></span>
                                        <button type="button"
                                                class="btn btn-outline btn-sm"
                                                title="Festgestelltes Ergebnis bearbeiten"
                                                aria-label="Festgestelltes Ergebnis bearbeiten"
                                                data-edit-actual-result="1"
                                                data-proc-id="<?= e((string) $procurement->id) ?>"
                                                data-gate-id="<?= e((string) $gate->id) ?>"
                                                data-case-id="<?= e((string) $tc->id) ?>"
                                                data-current-val="<?= e($tc->actualResult ?? '') ?>">
                                            <?= svg_icon('edit') ?>
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <?= e($tc->actualResult ?? '–') ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="screenshot-pool-<?= e((string) $tc->id) ?>" style="display: flex; flex-wrap: wrap; gap: 0.35rem; margin-bottom: 0.35rem;">
                                    <?php foreach ($tc->screenshots as $sc): ?>
                                        <a href="/app-procurement/<?= e((string) $procurement->id) ?>/attachments/<?= e((string) $sc->id) ?>/download?inline=1"
                                           target="_blank"
                                           rel="noopener"
                                           class="proc-shot-chip"
                                           title="<?= e($sc->originalFilename) ?> (SHA-256: <?= e(substr($sc->sha256Hash, 0, 16)) ?>...)">
                                            <?= svg_icon('image') ?>
                                            <span style="max-width: 120px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= e($sc->originalFilename) ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($isEditable): ?>
                                    <div class="proc-dropzone"
                                         tabindex="0"
                                         role="button"
                                         data-screenshot-trigger="1"
                                         data-proc-id="<?= e((string) $procurement->id) ?>"
                                         data-case-id="<?= e((string) $tc->id) ?>"
                                         title="Klicken zum Auswählen oder Bild per Strg+V einfügen">
                                        <?= svg_icon('camera') ?> Nachweis anfügen (<kbd>Strg+V</kbd>)
                                    </div>
                                    <input type="file"
                                           id="file-input-<?= e((string) $tc->id) ?>"
                                           data-screenshot-input="1"
                                           data-proc-id="<?= e((string) $procurement->id) ?>"
                                           data-case-id="<?= e((string) $tc->id) ?>"
                                           style="display: none;"
                                           accept="image/*,application/pdf">
                                <?php endif; ?>
                            </td>
                            <?php if ($isEditable): ?>
                                <td class="text-right">
                                    <form method="post"
                                          action="/app-procurement/<?= e((string) $procurement->id) ?>/test-cases/<?= e((string) $tc->id) ?>/delete"
                                          data-confirm="Möchtest du diesen Testfall wirklich löschen?"
                                          data-confirm-title="Testfall löschen"
                                          data-confirm-type="danger"
                                          data-confirm-btn="Löschen"
                                          style="display: inline;">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-outline btn-sm text-danger" title="Testfall löschen" aria-label="Testfall löschen">
                                            <?= svg_icon('trash') ?>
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

    <?php if ($isEditable): ?>
        <details class="proc-accordion">
            <summary>
                <span style="display: inline-flex; align-items: center; gap: 0.4rem;">
                    <?= svg_icon('plus') ?>
                    <span>Weiteren Testfall hinzufügen</span>
                </span>
            </summary>
            <div class="proc-accordion-body">
                <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/gates/<?= e((string) $gate->id) ?>/test-cases">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <div class="form-grid-3">
                        <div class="form-group">
                            <label for="tc_title_<?= e((string) $gate->id) ?>">Funktionsbezeichnung / Testfall *</label>
                            <input type="text" id="tc_title_<?= e((string) $gate->id) ?>" name="test_case_title" class="form-control form-control-sm" required placeholder="z. B. Export großer Datenmengen">
                        </div>
                        <div class="form-group">
                            <label for="tc_expected_<?= e((string) $gate->id) ?>">Erwartetes Verhalten</label>
                            <input type="text" id="tc_expected_<?= e((string) $gate->id) ?>" name="expected_behavior" class="form-control form-control-sm" placeholder="z. B. Datei wird fehlerfrei erzeugt">
                        </div>
                        <div class="form-group">
                            <label for="tc_status_<?= e((string) $gate->id) ?>">Erstes Ergebnis</label>
                            <select id="tc_status_<?= e((string) $gate->id) ?>" name="test_status" class="form-control form-control-sm">
                                <option value="pending">Offen</option>
                                <option value="passed">Bestanden</option>
                                <option value="passed_with_conditions">Mit Mängeln</option>
                                <option value="failed">Fehlgeschlagen</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="tc_actual_<?= e((string) $gate->id) ?>">Festgestelltes Verhalten (optional)</label>
                        <textarea id="tc_actual_<?= e((string) $gate->id) ?>" name="actual_result" class="form-control form-control-sm" rows="2" placeholder="Beobachtungen im Testlauf..."></textarea>
                    </div>
                    <div class="text-right">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <?= svg_icon('plus') ?> Testfall anlegen
                        </button>
                    </div>
                </form>
            </div>
        </details>
    <?php endif; ?>
</div>
